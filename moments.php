<?php
include_once 'config.php';
include_once 'bottom_nav.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// 处理发布朋友圈
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['post_moment'])) {
    $content = trim($_POST['content']);
    $images = [];
    
    // 处理图片上传
    if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
        foreach ($_FILES['images']['tmp_name'] as $key => $tmp_name) {
            if ($_FILES['images']['error'][$key] === UPLOAD_ERR_OK) {
                $file_ext = strtolower(pathinfo($_FILES['images']['name'][$key], PATHINFO_EXTENSION));
                if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                    $new_file_name = uniqid() . '_' . time() . '_' . $key . '.' . $file_ext;
                    $destination = UPLOAD_PATH . 'images/' . $new_file_name;
                    if (move_uploaded_file($tmp_name, $destination)) {
                        $images[] = $destination;
                    }
                }
            }
        }
    }
    
    if (!empty($content) || !empty($images)) {
        $image_urls = !empty($images) ? json_encode($images) : null;
        $stmt = $pdo->prepare("INSERT INTO moments (user_id, content, image_urls) VALUES (?, ?, ?)");
        $stmt->execute([$user_id, $content, $image_urls]);
        $success = "朋友圈发布成功！";
    }
}

// 处理点赞
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['like_moment'])) {
    $moment_id = (int)$_POST['moment_id'];
    $stmt = $pdo->prepare("SELECT id FROM moment_likes WHERE moment_id = ? AND user_id = ?");
    $stmt->execute([$moment_id, $user_id]);
    if ($stmt->fetch()) {
        $stmt = $pdo->prepare("DELETE FROM moment_likes WHERE moment_id = ? AND user_id = ?");
        $stmt->execute([$moment_id, $user_id]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO moment_likes (moment_id, user_id) VALUES (?, ?)");
        $stmt->execute([$moment_id, $user_id]);
    }
    header("Location: moments.php");
    exit();
}

// 处理评论
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['comment_moment'])) {
    $moment_id = (int)$_POST['moment_id'];
    $comment_content = trim($_POST['comment_content']);
    $reply_to = isset($_POST['reply_to']) ? (int)$_POST['reply_to'] : null;
    
    if (!empty($comment_content)) {
        $stmt = $pdo->prepare("INSERT INTO moment_comments (moment_id, user_id, content, reply_to_user_id) VALUES (?, ?, ?, ?)");
        $stmt->execute([$moment_id, $user_id, $comment_content, $reply_to]);
        header("Location: moments.php");
        exit();
    }
}

// 处理删除朋友圈
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_moment'])) {
    $moment_id = (int)$_POST['moment_id'];
    
    // 验证是否是发布者
    $stmt = $pdo->prepare("SELECT user_id FROM moments WHERE id = ?");
    $stmt->execute([$moment_id]);
    $moment = $stmt->fetch();
    
    if ($moment && $moment['user_id'] == $user_id) {
        try {
            $pdo->beginTransaction();
            
            // 删除点赞
            $pdo->prepare("DELETE FROM moment_likes WHERE moment_id = ?")->execute([$moment_id]);
            
            // 删除评论
            $pdo->prepare("DELETE FROM moment_comments WHERE moment_id = ?")->execute([$moment_id]);
            
            // 删除朋友圈
            $pdo->prepare("DELETE FROM moments WHERE id = ?")->execute([$moment_id]);
            
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
        }
    }
    header("Location: moments.php");
    exit();
}

// 获取朋友圈列表（自己和好友的）
$stmt = $pdo->prepare("
    SELECT DISTINCT u.id as user_id 
    FROM friend_relations fr
    JOIN chat_users u ON (fr.user_id1 = u.id OR fr.user_id2 = u.id)
    WHERE (fr.user_id1 = ? OR fr.user_id2 = ?) AND u.id != ?
");
$stmt->execute([$user_id, $user_id, $user_id]);
$friend_ids = array_column($stmt->fetchAll(), 'user_id');
$friend_ids[] = $user_id;

$placeholders = str_repeat('?,', count($friend_ids) - 1) . '?';
$stmt = $pdo->prepare("
    SELECT m.*, u.username, u.display_name, u.avatar 
    FROM moments m
    JOIN chat_users u ON m.user_id = u.id
    WHERE m.user_id IN ($placeholders)
    ORDER BY m.created_at DESC
    LIMIT 50
");
$stmt->execute($friend_ids);
$moments = $stmt->fetchAll();

// 获取每条朋友圈的点赞和评论
$moment_ids = array_column($moments, 'id');
$likes_data = [];
$comments_data = [];

if (!empty($moment_ids)) {
    $placeholders = str_repeat('?,', count($moment_ids) - 1) . '?';
    
    $stmt = $pdo->prepare("
        SELECT ml.*, u.username, u.display_name 
        FROM moment_likes ml
        JOIN chat_users u ON ml.user_id = u.id
        WHERE ml.moment_id IN ($placeholders)
    ");
    $stmt->execute($moment_ids);
    foreach ($stmt->fetchAll() as $like) {
        $likes_data[$like['moment_id']][] = $like;
    }
    
    $stmt = $pdo->prepare("
        SELECT mc.*, u.username, u.display_name, u.avatar,
               ru.username as reply_to_username, ru.display_name as reply_to_display_name
        FROM moment_comments mc
        JOIN chat_users u ON mc.user_id = u.id
        LEFT JOIN chat_users ru ON mc.reply_to_user_id = ru.id
        WHERE mc.moment_id IN ($placeholders)
        ORDER BY mc.created_at ASC
    ");
    $stmt->execute($moment_ids);
    foreach ($stmt->fetchAll() as $comment) {
        $comments_data[$comment['moment_id']][] = $comment;
    }
}
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>朋友圈 - KCHAT</title>
    <link rel="icon" type="image/png" href="1024x1024.png">
    <link rel="stylesheet" href="styles.css">
    <?php include 'notification_component.php'; ?>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html, body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            background: #f5f5f5;
            min-height: 100vh;
            padding-bottom: 60px;
        }
        .container { max-width: 600px; margin: 0 auto; padding-bottom: 20px; }
        .header {
            background: #444;
            color: white;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .header h1 { font-size: 20px; font-weight: 600; }
        .nav-links { display: flex; gap: 10px; }
        .nav-links a {
            color: white;
            text-decoration: none;
            padding: 6px 12px;
            background: rgba(255,255,255,0.15);
            font-size: 14px;
            transition: all 0.2s;
        }
        .nav-links a:hover { background: rgba(255,255,255,0.25); }
        
        .post-box {
            background: white;
            margin: 15px;
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .post-header { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
        .user-avatar {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .user-avatar-placeholder {
            width: 50px;
            height: 50px;
            background: #444;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 20px;
        }
        .post-textarea {
            width: 100%;
            min-height: 80px;
            padding: 12px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            font-size: 15px;
            resize: vertical;
            transition: all 0.2s;
        }
        .post-textarea:focus { border-color: #444; outline: none; }
        .post-footer { display: flex; justify-content: space-between; align-items: center; margin-top: 10px; }
        .upload-options { display: flex; gap: 10px; }
        .upload-btn {
            padding: 8px 16px;
            background: #f5f5f5;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s;
        }
        .upload-btn:hover { background: #e0e0e0; }
        .post-btn {
            padding: 10px 24px;
            background: white;
            color: #444;
            border: 1px solid #444;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
        }
        .post-btn:hover { background: #444; color: white; }
        .image-preview { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 10px; }
        .image-preview img { width: 80px; height: 80px; object-fit: cover; }
        
        .moment-card {
            background: white;
            margin: 15px;
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .moment-header { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; }
        .moment-user-info { flex: 1; }
        .moment-user-name { font-weight: 600; color: #444; font-size: 15px; }
        .moment-time { font-size: 12px; color: #888; margin-top: 2px; }
        .moment-content { line-height: 1.6; color: #444; margin-bottom: 12px; font-size: 15px; }
        .moment-images { display: grid; gap: 5px; margin-bottom: 12px; }
        .moment-images img { width: 100%; height: 200px; object-fit: cover; }
        .moment-images.single img { height: 300px; }
        .moment-images.double { grid-template-columns: repeat(2, 1fr); }
        .moment-images.triple, .moment-images.multiple { grid-template-columns: repeat(3, 1fr); }
        .moment-actions {
            display: flex;
            gap: 20px;
            padding-top: 10px;
            border-top: 1px solid #e0e0e0;
            margin-bottom: 10px;
        }
        .action-btn {
            display: flex;
            align-items: center;
            gap: 5px;
            color: #666;
            background: none;
            border: none;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s;
        }
        .action-btn:hover { color: #444; }
        .action-btn.liked { color: #444; }
        
        .likes-list {
            background: #fafafa;
            padding: 10px;
            margin-bottom: 10px;
            font-size: 13px;
            color: #666;
            border-left: 3px solid #444;
        }
        .comments-list { }
        .comment-item { padding: 5px 0; font-size: 14px; }
        .comment-user { font-weight: 600; color: #444; }
        .comment-content { color: #444; }
        .comment-reply { color: #888; }
        
        .comment-form { display: flex; gap: 10px; margin-top: 10px; }
        .comment-form input {
            flex: 1;
            padding: 8px 12px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            font-size: 14px;
            transition: all 0.2s;
        }
        .comment-form input:focus { border-color: #444; outline: none; }
        .comment-form button {
            padding: 8px 16px;
            background: white;
            color: #444;
            border: 1px solid #444;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .comment-form button:hover { background: #444; color: white; }
        
        .alert {
            margin: 15px;
            padding: 14px;
            background: #fafafa;
            color: #444;
            border-left: 3px solid #444;
        }
        .empty-state { text-align: center; padding: 60px 20px; color: #888; }
        .empty-state .icon { font-size: 64px; margin-bottom: 15px; }
    </style>
</head>
<body>
    <!-- 页面头部 -->
    <header class="page-header">
        <h1>朋友圈</h1>
        <div class="header-actions"></div>
    </header>

    <div class="container">
        <?php if (isset($success)): ?>
            <div class="alert"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <div class="post-box">
            <form method="POST" enctype="multipart/form-data">
                <div class="post-header">
                    <?php if ($_SESSION['avatar']): ?>
                        <img src="<?php echo $_SESSION['avatar']; ?>" alt="头像" class="user-avatar">
                    <?php else: ?>
                        <div class="user-avatar-placeholder"></div>
                    <?php endif; ?>
                    <span style="font-weight: bold; color: #333;"><?php echo htmlspecialchars($_SESSION['display_name'] ?: $_SESSION['username']); ?></span>
                </div>
                <textarea name="content" class="post-textarea" placeholder="说点什么..."></textarea>
                <div class="image-preview" id="imagePreview"></div>
                <div class="post-footer">
                    <div class="upload-options">
                        <input type="file" id="imageInput" name="images[]" accept="image/*" multiple style="display:none;">
                        <button type="button" class="upload-btn" onclick="document.getElementById('imageInput').click()">图片</button>
                    </div>
                    <button type="submit" name="post_moment" class="post-btn">发布</button>
                </div>
            </form>
        </div>

        <?php if (empty($moments)): ?>
            <div class="empty-state">
                <div class="icon">P</div>
                <p>还没有朋友圈，快去发布吧！</p>
            </div>
        <?php else: ?>
            <?php foreach ($moments as $moment): ?>
                <?php
                $moment_likes = isset($likes_data[$moment['id']]) ? $likes_data[$moment['id']] : [];
                $moment_comments = isset($comments_data[$moment['id']]) ? $comments_data[$moment['id']] : [];
                $is_liked = false;
                foreach ($moment_likes as $like) {
                    if ($like['user_id'] == $user_id) {
                        $is_liked = true;
                        break;
                    }
                }
                $images = !empty($moment['image_urls']) ? json_decode($moment['image_urls'], true) : [];
                $image_count = count($images);
                ?>
                <div class="moment-card">
                    <div class="moment-header">
                        <?php if ($moment['avatar']): ?>
                            <img src="<?php echo htmlspecialchars($moment['avatar']); ?>" alt="头像" class="user-avatar" style="width:45px;height:45px;">
                        <?php else: ?>
                            <div class="user-avatar-placeholder" style="width:45px;height:45px;font-size:18px;">U</div>
                        <?php endif; ?>
                        <div class="moment-user-info">
                            <div class="moment-user-name"><?php echo htmlspecialchars($moment['display_name'] ?: $moment['username']); ?></div>
                            <div class="moment-time"><?php echo $moment['created_at']; ?></div>
                        </div>
                        <?php if ($moment['user_id'] == $user_id): ?>
                            <form method="POST" style="margin-left: auto;">
                                <input type="hidden" name="moment_id" value="<?php echo $moment['id']; ?>">
                                <button type="submit" name="delete_moment" onclick="return confirm('确定要删除这条朋友圈吗？');" style="background: none; border: none; color: #888; cursor: pointer; font-size: 14px;">删除</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (!empty($moment['content'])): ?>
                        <div class="moment-content"><?php echo nl2br(htmlspecialchars($moment['content'])); ?></div>
                    <?php endif; ?>
                    
                    <?php if ($image_count > 0): ?>
                        <div class="moment-images <?php 
                            if ($image_count == 1) echo 'single';
                            elseif ($image_count == 2) echo 'double';
                            elseif ($image_count >= 3) echo 'multiple';
                        ?>">
                            <?php foreach ($images as $img): ?>
                                <img src="<?php echo htmlspecialchars($img); ?>" alt="图片">
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="moment-actions">
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="moment_id" value="<?php echo $moment['id']; ?>">
                            <button type="submit" name="like_moment" class="action-btn <?php echo $is_liked ? 'liked' : ''; ?>">
                                点赞 <?php echo count($moment_likes); ?>
                            </button>
                        </form>
                        <button type="button" class="action-btn" onclick="toggleComment(<?php echo $moment['id']; ?>)">
                            评论 <?php echo count($moment_comments); ?>
                        </button>
                    </div>
                    
                    <?php if (!empty($moment_likes)): ?>
                        <div class="likes-list">
                            <?php
                            $like_names = array_map(function($l) {
                                return htmlspecialchars($l['display_name'] ?: $l['username']);
                            }, $moment_likes);
                            echo implode(', ', $like_names);
                            ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($moment_comments)): ?>
                        <div class="comments-list">
                            <?php foreach ($moment_comments as $comment): ?>
                                <div class="comment-item">
                                    <span class="comment-user"><?php echo htmlspecialchars($comment['display_name'] ?: $comment['username']); ?></span>
                                    <?php if ($comment['reply_to_user_id']): ?>
                                        <span class="comment-reply"> 回复 <?php echo htmlspecialchars($comment['reply_to_display_name'] ?: $comment['reply_to_username']); ?></span>
                                    <?php endif; ?>
                                    : <span class="comment-content"><?php echo htmlspecialchars($comment['content']); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" class="comment-form" id="commentForm_<?php echo $moment['id']; ?>" style="display:none;">
                        <input type="hidden" name="moment_id" value="<?php echo $moment['id']; ?>">
                        <input type="text" name="comment_content" placeholder="评论..." required>
                        <button type="submit" name="comment_moment">发送</button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <script>
        document.getElementById('imageInput').addEventListener('change', function(e) {
            const preview = document.getElementById('imagePreview');
            preview.innerHTML = '';
            for (let i = 0; i < this.files.length; i++) {
                const file = this.files[i];
                const reader = new FileReader();
                reader.onload = function(e) {
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    preview.appendChild(img);
                };
                reader.readAsDataURL(file);
            }
        });
        
        function toggleComment(momentId) {
            const form = document.getElementById('commentForm_' + momentId);
            if (form.style.display === 'none') {
                form.style.display = 'flex';
                form.querySelector('input').focus();
            } else {
                form.style.display = 'none';
            }
        }
    </script>
    
    <?php echo get_bottom_nav('moments'); ?>
</body>
</html>
