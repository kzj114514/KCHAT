<?php
include_once 'config.php';
include_once 'bottom_nav.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$target_user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

// 获取目标用户信息
$stmt = $pdo->prepare("SELECT id, username, display_name, avatar FROM chat_users WHERE id = ?");
$stmt->execute([$target_user_id]);
$target_user = $stmt->fetch();

if (!$target_user || $target_user_id == $user_id) {
    header("Location: contacts.php");
    exit();
}

// 检查是否是好友
$stmt = $pdo->prepare("SELECT id FROM friend_relations WHERE (user_id1 = ? AND user_id2 = ?) OR (user_id1 = ? AND user_id2 = ?)");
$stmt->execute([$user_id, $target_user_id, $target_user_id, $user_id]);
$is_friend = $stmt->fetch() !== false;

// 获取用户可以邀请的群聊（自己是群主或管理员的群，排除已解散的）
$stmt = $pdo->prepare("
    SELECT g.id, g.name, g.avatar 
    FROM chat_groups g 
    JOIN group_members gm ON g.id = gm.group_id 
    WHERE gm.user_id = ? AND gm.role IN ('owner', 'admin') AND g.is_disbanded = FALSE
    ORDER BY g.created_at DESC
");
$stmt->execute([$user_id]);
$my_groups = $stmt->fetchAll();

// 处理邀请加入群聊
$invite_success = '';
$invite_error = '';
$invited_group = null;
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['invite_to_group'])) {
    $group_id = (int)$_POST['group_id'];
    
    try {
        // 获取群信息（检查是否已解散）
        $group_stmt = $pdo->prepare("SELECT id, name, avatar, is_disbanded FROM chat_groups WHERE id = ?");
        $group_stmt->execute([$group_id]);
        $invited_group = $group_stmt->fetch();
        
        if (!$invited_group) {
            $invite_error = "群聊不存在";
        } elseif ($invited_group['is_disbanded']) {
            $invite_error = "该群聊已解散";
        } else {
            // 检查用户是否有邀请权限
            $check_stmt = $pdo->prepare("
                SELECT gm.id FROM group_members gm 
                WHERE gm.group_id = ? AND gm.user_id = ? AND gm.role IN ('owner', 'admin')
            ");
            $check_stmt->execute([$group_id, $user_id]);
            $has_permission = $check_stmt->fetch() !== false;
            
            if ($has_permission) {
                // 检查目标用户是否已在群中
                $check_member_stmt = $pdo->prepare("
                    SELECT id FROM group_members WHERE group_id = ? AND user_id = ?
                ");
                $check_member_stmt->execute([$group_id, $target_user_id]);
                $is_in_group = $check_member_stmt->fetch() !== false;
                
                if (!$is_in_group) {
                    // 添加成员到群
                    $add_stmt = $pdo->prepare("
                        INSERT INTO group_members (group_id, user_id, role) VALUES (?, ?, 'member')
                    ");
                    $add_stmt->execute([$group_id, $target_user_id]);
                    
                    // 发送普通文本消息
                    $invite_text = "我邀请你加入群聊：" . $invited_group['name'] . "\n点击这里进入：group_chat.php?group_id=" . $group_id;
                    $add_msg_stmt = $pdo->prepare("
                        INSERT INTO private_messages (from_user_id, to_user_id, message, message_type, file_path, file_name) VALUES (?, ?, ?, 'text', NULL, NULL)
                    ");
                    $add_msg_stmt->execute([$user_id, $target_user_id, $invite_text]);
                    
                    // 成功后重定向
                    header("Location: private_chat.php?user_id=" . $target_user_id . "&invite_success=1");
                    exit();
                } else {
                    $invite_error = "用户已在该群中";
                }
            } else {
                $invite_error = "没有邀请权限";
            }
        }
    } catch (Exception $e) {
        $invite_error = "操作失败：" . $e->getMessage();
    }
}

// 检查URL参数中的成功标记
if (isset($_GET['invite_success']) && $_GET['invite_success'] == 1) {
    $invite_success = "已成功邀请加入群聊！";
}

// 处理发送消息
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['message'])) {
    $message = trim($_POST['message']);
    if (!empty($message)) {
        $message_type = 'text';
        $file_path = null;
        $file_name = null;
        
        if (preg_match('/\[图片:(.+?)\]/', $message, $matches)) {
            $message_type = 'image';
            $file_path = $matches[1];
            $file_name = basename($file_path);
            $message = "[图片]";
        } elseif (preg_match('/\[视频:(.+?)\]/', $message, $matches)) {
            $message_type = 'video';
            $file_path = $matches[1];
            $file_name = basename($file_path);
            $message = "[视频]";
        } elseif (preg_match('/\[文件:(.+?):(.+?)\]/', $message, $matches)) {
            $message_type = 'file';
            $file_name = $matches[1];
            $file_path = $matches[2];
            $message = "[文件: $file_name]";
        }
        
        $stmt = $pdo->prepare("INSERT INTO private_messages (from_user_id, to_user_id, message, message_type, file_path, file_name) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $target_user_id, $message, $message_type, $file_path, $file_name]);
        
        header("Location: private_chat.php?user_id=" . $target_user_id);
        exit();
    }
}

// 标记消息为已读
$stmt = $pdo->prepare("UPDATE private_messages SET is_read = TRUE WHERE from_user_id = ? AND to_user_id = ? AND is_read = FALSE");
$stmt->execute([$target_user_id, $user_id]);

// 获取所有聊天记录
$stmt = $pdo->prepare("
    SELECT pm.*, u1.username as from_username, u1.display_name as from_display_name, u1.avatar as from_avatar
    FROM private_messages pm
    JOIN chat_users u1 ON pm.from_user_id = u1.id
    WHERE ((pm.from_user_id = :user_id1 AND pm.to_user_id = :target_id1) OR (pm.from_user_id = :target_id2 AND pm.to_user_id = :user_id2))
    AND pm.is_deleted = FALSE
    ORDER BY pm.created_at ASC
");
$stmt->bindParam(':user_id1', $user_id, PDO::PARAM_INT);
$stmt->bindParam(':target_id1', $target_user_id, PDO::PARAM_INT);
$stmt->bindParam(':target_id2', $target_user_id, PDO::PARAM_INT);
$stmt->bindParam(':user_id2', $user_id, PDO::PARAM_INT);
$stmt->execute();
$messages = $stmt->fetchAll();
$total_messages = count($messages);
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>与 <?php echo htmlspecialchars($target_user['display_name'] ?: $target_user['username']); ?> - KCHAT聊天</title>
    <link rel="icon" type="image/png" href="1024x1024.png">
    <link rel="stylesheet" href="styles.css">
    <?php include 'notification_component.php'; ?>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html, body { 
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; 
            margin: 0;
            padding: 0;
            background: #fafafa;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        body { 
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        
        .chat-container { 
            flex: 1; 
            display: flex; 
            flex-direction: column; 
            background: #fafafa; 
            margin-bottom: 60px; /* 为底部导航留出空间 */
            overflow: hidden;
        }
        
        .chat-messages { 
            flex: 1; 
            overflow-y: auto; 
            padding: 24px; 
            padding-bottom: 20px; 
        }
        
        /* 邀请弹窗样式 */
        .invite-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }
        .invite-modal-content {
            background: white;
            padding: 24px;
            border-radius: 8px;
            max-width: 400px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .invite-modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .invite-modal-title {
            font-size: 18px;
            font-weight: 600;
            color: #444;
        }
        .invite-modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #888;
        }
        .invite-group-list {
            list-style: none;
        }
        .invite-group-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #f0f0f0;
        }
        .invite-group-item:last-child { border-bottom: none; }
        .invite-group-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .invite-group-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e0e0e0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #666;
            font-size: 16px;
            object-fit: cover;
        }
        .invite-group-name {
            font-weight: 500;
            color: #444;
        }
        .invite-btn {
            background: #444;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            transition: all 0.2s;
        }
        .invite-btn:hover {
            background: #000;
        }
        
        .message {
            margin-bottom: 20px;
            display: flex;
            align-items: flex-start;
        }
        .message.own { flex-direction: row-reverse; }
        .message-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            margin: 0 12px;
            flex-shrink: 0;
            border: 2px solid #444;
            background: #e0e0e0;
        }
        .message-avatar-placeholder {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #e0e0e0;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 12px;
            flex-shrink: 0;
            font-size: 18px;
            border: 2px solid #444;
            color: #666;
        }
        .message-bubble {
            max-width: 70%;
            padding: 14px 18px;
            border: 1px solid #e8e8e8;
            border-radius: 4px;
            background: white;
            position: relative;
            line-height: 1.6;
            color: #444;
            font-size: 15px;
        }
        .message.own .message-bubble {
            background: #fafafa;
            border-color: #e0e0e0;
        }
        .message-time {
            font-size: 12px;
            color: #888;
            margin-top: 6px;
            text-align: right;
        }
        .message.own .message-time { color: #666; }
        .message-file { margin-top: 10px; }
        .message-file img, .message-file video {
            max-width: 200px;
        }
        .message-file a { color: #444; text-decoration: underline; }
        .message.own .message-file a { color: #444; }
        
        .chat-input {
            background: #f8f8f8;
            padding: 16px 24px;
            border-top: 1px solid #e0e0e0;
            flex-shrink: 0;
            z-index: 10;
        }
        .file-upload-options {
            display: flex;
            gap: 10px;
            margin-bottom: 12px;
            flex-wrap: wrap;
        }
        .upload-btn {
            padding: 8px 14px;
            background: #fff;
            color: #444;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.2s;
        }
        .upload-btn:hover { background: #444; color: #fff; border-color: #444; transform: translateY(-1px); }
        .message-form { display: flex; gap: 12px; }
        .message-form textarea {
            flex: 1;
            padding: 12px 16px;
            border: 1px solid #d0d0d0;
            resize: none;
            font-size: 15px;
            font-family: inherit;
            transition: border-color 0.2s;
        }
        .message-form textarea:focus {
            border-color: #444;
            outline: none;
        }
        .message-form button {
            background: #444;
            color: white;
            border: none;
            padding: 12px 24px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
            font-size: 15px;
        }
        .message-form button:hover { background: #000; transform: translateY(-1px); }
        .pagination {
            padding: 14px;
            text-align: center;
            background: white;
            border-bottom: 1px solid #e0e0e0;
        }
        .pagination a, .pagination span {
            color: #444;
            text-decoration: none;
            padding: 8px 14px;
            margin: 0 4px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            display: inline-block;
            font-size: 13px;
            transition: all 0.2s;
        }
        .pagination a:hover { background: #444; color: #fff; border-color: #444; }

        @media (max-width: 768px) {
            body { overflow-x: hidden; }
            .header {
                flex-direction: column;
                gap: 14px;
                padding: 14px 16px;
            }
            .header-left {
                width: 100%;
                justify-content: flex-start;
            }
            .nav-links {
                width: 100%;
                justify-content: center;
                flex-wrap: wrap;
                gap: 8px;
            }
            .nav-links a {
                font-size: 13px;
                padding: 8px 12px;
            }
            .message-bubble {
                max-width: 85%;
            }
            .chat-messages { padding: 16px; }
            .chat-input { padding: 14px 16px; }
        }
    </style>
</head>
<body>
    <!-- 邀请弹窗 -->
    <div id="inviteModal" class="invite-modal">
        <div class="invite-modal-content">
            <div class="invite-modal-header">
                <div class="invite-modal-title">邀请加入群聊</div>
                <button type="button" class="invite-modal-close" onclick="closeInviteModal()">&times;</button>
            </div>
            <?php if (empty($my_groups)): ?>
                <p style="color: #888;">您暂无可邀请的群聊</p>
            <?php else: ?>
                <ul class="invite-group-list">
                    <?php foreach ($my_groups as $group): ?>
                        <li class="invite-group-item">
                            <div class="invite-group-info">
                                <?php if ($group['avatar']): ?>
                                    <img src="<?php echo htmlspecialchars($group['avatar']); ?>" alt="" class="invite-group-avatar">
                                <?php else: ?>
                                    <div class="invite-group-avatar">G</div>
                                <?php endif; ?>
                                <div class="invite-group-name"><?php echo htmlspecialchars($group['name']); ?></div>
                            </div>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="group_id" value="<?php echo $group['id']; ?>">
                                <button type="submit" name="invite_to_group" class="invite-btn">邀请</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- 页面头部 -->
    <header class="page-header" style="flex-shrink: 0;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <a href="index.php" style="color: white; text-decoration: none; font-size: 20px;">←</a>
            <h1 style="font-size: 18px; margin: 0;"><?php echo htmlspecialchars($target_user['display_name'] ?: $target_user['username']); ?></h1>
        </div>
        <div class="header-actions">
            <button type="button" style="color: white; background: none; border: none; cursor: pointer; font-size: 14px;" onclick="openInviteModal()">邀请</button>
        </div>
    </header>

    <!-- 成功/失败消息 -->
    <?php if ($invite_success): ?>
        <div style="padding: 12px 20px; background: #d4edda; color: #155724; text-align: center; border-bottom: 1px solid #c3e6cb;">
            <?php echo $invite_success; ?>
        </div>
    <?php endif; ?>
    <?php if ($invite_error): ?>
        <div style="padding: 12px 20px; background: #f8d7da; color: #721c24; text-align: center; border-bottom: 1px solid #f5c6cb;">
            <?php echo $invite_error; ?>
        </div>
    <?php endif; ?>

    <div class="chat-container" style="flex: 1; display: flex; flex-direction: column; overflow: hidden;">
        <!-- 聊天消息区域 -->
        <div class="chat-messages" id="messages" style="flex: 1; overflow-y: auto;">
            <?php foreach ($messages as $msg): ?>
                <?php $is_own = $msg['from_user_id'] == $user_id; ?>
                <div class="message <?php echo $is_own ? 'own' : ''; ?>">
                    <?php if ($is_own): ?>
                        <?php if ($_SESSION['avatar']): ?>
                            <img src="<?php echo $_SESSION['avatar']; ?>" alt="头像" class="message-avatar">
                        <?php else: ?>
                            <div class="message-avatar-placeholder">U</div>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if ($target_user['avatar']): ?>
                            <img src="<?php echo htmlspecialchars($target_user['avatar']); ?>" alt="头像" class="message-avatar">
                        <?php else: ?>
                            <div class="message-avatar-placeholder">U</div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <div class="message-bubble">
                        <?php if ($msg['message_type'] == 'image'): ?>
                            <div class="message-file">
                                <img src="<?php echo htmlspecialchars($msg['file_path']); ?>" alt="图片">
                            </div>
                        <?php elseif ($msg['message_type'] == 'video'): ?>
                            <div class="message-file">
                                <video controls>
                                    <source src="<?php echo htmlspecialchars($msg['file_path']); ?>" type="video/mp4">
                                您的浏览器不支持视频播放
                                </video>
                            </div>
                        <?php elseif ($msg['message_type'] == 'file'): ?>
                            <div class="message-file">
                                <a href="<?php echo htmlspecialchars($msg['file_path']); ?>" download="<?php echo htmlspecialchars($msg['file_name']); ?>">
                                    文件: <?php echo htmlspecialchars($msg['file_name']); ?>
                                </a>
                            </div>
                        <?php else: ?>
                            <?php echo nl2br(htmlspecialchars($msg['message'])); ?>
                        <?php endif; ?>
                        <div class="message-time"><?php echo $msg['created_at']; ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- 聊天输入区域 -->
        <div class="chat-input" style="flex-shrink: 0;">
            <div class="file-upload-options">
                <button type="button" id="uploadImageBtn" class="upload-btn">图片</button>
                <button type="button" id="uploadVideoBtn" class="upload-btn">视频</button>
                <button type="button" id="uploadFileBtn" class="upload-btn">文件</button>
            </div>
            <form method="POST" class="message-form">
                <textarea name="message" placeholder="输入消息..." rows="2" required></textarea>
                <button type="submit">发送</button>
            </form>
        </div>
    </div>

    <input type="file" id="fileInput" style="display: none;">
    <script>
        function scrollToBottom() {
            const messagesDiv = document.getElementById('messages');
            messagesDiv.scrollTop = messagesDiv.scrollHeight;
        }
        window.onload = scrollToBottom;
        
        // 邀请弹窗功能
        function openInviteModal() {
            document.getElementById('inviteModal').style.display = 'flex';
        }
        function closeInviteModal() {
            document.getElementById('inviteModal').style.display = 'none';
        }
        
        let currentUploadType = '';
        document.getElementById('uploadImageBtn').addEventListener('click', function() {
            document.getElementById('fileInput').setAttribute('accept', 'image/*');
            document.getElementById('fileInput').click();
            currentUploadType = 'image';
        });
        document.getElementById('uploadVideoBtn').addEventListener('click', function() {
            document.getElementById('fileInput').setAttribute('accept', 'video/*');
            document.getElementById('fileInput').click();
            currentUploadType = 'video';
        });
        document.getElementById('uploadFileBtn').addEventListener('click', function() {
            document.getElementById('fileInput').removeAttribute('accept');
            document.getElementById('fileInput').click();
            currentUploadType = 'file';
        });
        document.getElementById('fileInput').addEventListener('change', function(e) {
            if (this.files.length > 0) {
                uploadFile(this.files[0], currentUploadType);
            }
        });
        function uploadFile(file, type) {
            const formData = new FormData();
            formData.append('file', file);
            formData.append('file_type', type);
            fetch('upload.php', { method: 'POST', body: formData })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const messageInput = document.querySelector('textarea[name="message"]');
                        if (type === 'image') {
                            messageInput.value += ` [图片:${data.file_path}] `;
                        } else if (type === 'video') {
                            messageInput.value += ` [视频:${data.file_path}] `;
                        } else {
                            messageInput.value += ` [文件:${data.file_name}:${data.file_path}] `;
                        }
                    } else {
                        alert('上传失败: ' + data.error);
                    }
                });
        }
    </script>
    <?php echo get_bottom_nav('contacts'); ?>
</body>
</html>
