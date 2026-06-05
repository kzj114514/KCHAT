<?php
include_once 'config.php';
include_once 'bottom_nav.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;

// 获取群信息
$stmt = $pdo->prepare("SELECT * FROM chat_groups WHERE id = ? AND is_disbanded = FALSE");
$stmt->execute([$group_id]);
$group = $stmt->fetch();

if (!$group) {
    header("Location: index.php");
    exit();
}

// 检查是否是群成员
$stmt = $pdo->prepare("SELECT * FROM group_members WHERE group_id = ? AND user_id = ?");
$stmt->execute([$group_id, $user_id]);
$member = $stmt->fetch();

if (!$member) {
    header("Location: groups.php");
    exit();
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
        
        $stmt = $pdo->prepare("INSERT INTO group_messages (group_id, user_id, message, message_type, file_path, file_name) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$group_id, $user_id, $message, $message_type, $file_path, $file_name]);
        
        header("Location: group_chat.php?group_id=" . $group_id);
        exit();
    }
}

// 获取群成员列表
$stmt = $pdo->prepare("
    SELECT gm.*, u.username, u.display_name, u.avatar 
    FROM group_members gm
    JOIN chat_users u ON gm.user_id = u.id
    WHERE gm.group_id = ?
    ORDER BY gm.role DESC, u.display_name ASC
");
$stmt->execute([$group_id]);
$group_members = $stmt->fetchAll();

// 获取所有聊天记录
$stmt = $pdo->prepare("
    SELECT gm.*, u.username, u.display_name, u.avatar, u.is_admin
    FROM group_messages gm
    JOIN chat_users u ON gm.user_id = u.id
    WHERE gm.group_id = :group_id AND gm.is_deleted = FALSE
    ORDER BY gm.created_at ASC
");
$stmt->bindParam(':group_id', $group_id, PDO::PARAM_INT);
$stmt->execute();
$messages = $stmt->fetchAll();
$total_messages = count($messages);
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($group['name']); ?> - KCHAT</title>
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
        .header {
            background: #444;
            color: white;
            padding: 16px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #000;
        }
        .header h2 {
            margin: 0;
            font-size: 20px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
            letter-spacing: -0.3px;
        }
        .header-buttons {
            display: flex;
            gap: 10px;
        }
        .btn {
            padding: 9px 18px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            background: #fff;
            color: #444;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            font-size: 14px;
        }
        .btn:hover {
            background: #444;
            color: #fff;
            border-color: #444;
            transform: translateY(-1px);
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
        .message {
            margin-bottom: 16px;
            padding: 16px;
            background: white;
            border: 1px solid #e8e8e8;
            border-radius: 4px;
        }
        .message.own { background: #fafafa; border-color: #e0e0e0; }
        .message-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }
        .message-user { display: flex; align-items: center; gap: 10px; }
        .message-avatar {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #444;
            background: #e0e0e0;
        }
        .message-avatar-placeholder {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #e0e0e0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            color: #666;
            border: 2px solid #444;
        }
        .message-name { font-weight: 600; color: #444; font-size: 14px; }
        .message-name.admin::after { content: " [管理员]"; margin-left: 5px; font-size: 12px; color: #666; font-weight: normal; }
        .message-role {
            font-size: 11px;
            padding: 3px 8px;
            margin-left: 8px;
            border: 1px solid #ddd;
            color: #666;
            font-weight: 500;
        }
        .role-owner { border-color: #444; color: #444; }
        .role-admin { border-color: #888; color: #444; }
        .message-time { font-size: 12px; color: #888; }
        .message-content { line-height: 1.6; word-wrap: break-word; color: #444; font-size: 15px; }
        .message-file {
            margin-top: 12px;
            padding: 12px;
            background: #fafafa;
            border: 1px solid #e8e8e8;
            border-radius: 4px;
        }
        .message-file img, .message-file video { max-width: 300px; }
        .message-file a { color: #444; text-decoration: underline; }
        
        .chat-input {
            background: #f8f8f8;
            padding: 16px 24px;
            border-top: 1px solid #e0e0e0;
            flex-shrink: 0; /* 不收缩 */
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
            resize: vertical;
            font-size: 15px;
            transition: border-color 0.2s;
            font-family: inherit;
        }
        .message-form textarea:focus { border-color: #444; outline: none; }
        .message-form button {
            background: #444;
            color: white;
            padding: 12px 24px;
            border: none;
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
            transition: all 0.2s;
            display: inline-block;
            font-size: 13px;
        }
        .pagination a:hover { background: #444; color: #fff; border-color: #444; }
        .members-bar {
            background: #f8f8f8;
            padding: 14px 24px;
            border-bottom: 1px solid #e0e0e0;
            display: flex;
            align-items: center;
            gap: 14px;
            overflow-x: auto;
        }
        .members-title { font-weight: 600; color: #444; flex-shrink: 0; font-size: 14px; }
        .member-list { display: flex; gap: 16px; }
        .member-item {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }
        .member-avatar {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #444;
            background: #e0e0e0;
        }
        .member-avatar-placeholder {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: #e0e0e0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            color: #666;
            border: 2px solid #444;
        }
        .member-name { font-size: 13px; color: #444; }
        
        @media (max-width: 768px) {
            .header { 
                flex-direction: row; 
                gap: 10px; 
                padding: 12px 15px; 
                align-items: center;
                justify-content: space-between;
            }
            .header h2 { 
                font-size: 18px; 
                margin: 0; 
                text-align: left;
                flex-shrink: 0;
            }
            .header-buttons { 
                width: auto; 
                justify-content: flex-end; 
                gap: 6px; 
                flex-wrap: wrap;
                flex: 1;
            }
            .header-buttons .btn { 
                padding: 8px 12px; 
                font-size: 12px; 
                line-height: 1.1;
            }
            .members-bar {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
                padding: 14px 16px;
            }
            .members-title {
                font-size: 14px;
            }
            .member-list {
                width: 100%;
                flex-wrap: wrap;
                gap: 12px;
            }
            .member-avatar, .member-avatar-placeholder {
                width: 30px;
                height: 30px;
            }
            .member-name {
                font-size: 13px;
            }
            .chat-messages { padding: 16px; }
            .chat-input { padding: 14px 16px; }
        }
    </style>
</head>
<body>
    <!-- 页面头部 -->
    <header class="page-header" style="flex-shrink: 0;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <a href="index.php" style="color: white; text-decoration: none; font-size: 20px;">←</a>
            <h1 style="font-size: 18px; margin: 0;"><?php echo htmlspecialchars($group['name']); ?></h1>
        </div>
        <div class="header-actions">
            <a href="group_settings.php?group_id=<?php echo $group_id; ?>" style="color: white; text-decoration: none; font-size: 14px; padding: 6px 12px; border-radius: 4px; background: rgba(255,255,255,0.15);">设置</a>
        </div>
    </header>

    <div class="chat-container" style="flex: 1; display: flex; flex-direction: column; overflow: hidden;">
        <div class="members-bar" style="flex-shrink: 0;">
            <span class="members-title">群成员 (<?php echo count($group_members); ?>):</span>
            <div class="member-list">
                <?php foreach ($group_members as $m): ?>
                    <div class="member-item">
                        <?php if ($m['avatar']): ?>
                            <img src="<?php echo htmlspecialchars($m['avatar']); ?>" alt="头像" class="member-avatar">
                        <?php else: ?>
                            <div class="member-avatar-placeholder"></div>
                        <?php endif; ?>
                        <span class="member-name"><?php echo htmlspecialchars($m['display_name'] ?: $m['username']); ?></span>
                        <?php if ($m['role'] == 'owner'): ?>
                            <span class="message-role role-owner">群主</span>
                        <?php elseif ($m['role'] == 'admin'): ?>
                            <span class="message-role role-admin">管理</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- 聊天消息区域 -->
        <div class="chat-messages" id="messages" style="flex: 1; overflow-y: auto;">
            <?php foreach ($messages as $msg): ?>
                <?php
                $is_own = $msg['user_id'] == $user_id;
                $display_name = $msg['display_name'] ?: $msg['username'];
                ?>
                <div class="message <?php echo $is_own ? 'own' : ''; ?>">
                    <div class="message-header">
                        <div class="message-user">
                            <?php if ($msg['avatar']): ?>
                                <img src="<?php echo htmlspecialchars($msg['avatar']); ?>" alt="头像" class="message-avatar">
                            <?php else: ?>
                                <div class="message-avatar-placeholder">U</div>
                            <?php endif; ?>
                            <span class="message-name <?php echo $msg['is_admin'] ? 'admin' : ''; ?>">
                                <?php echo htmlspecialchars($display_name); ?>
                            </span>
                            <?php
                            $member_role = '';
                            foreach ($group_members as $gm) {
                                if ($gm['user_id'] == $msg['user_id']) {
                                    $member_role = $gm['role'];
                                    break;
                                }
                            }
                            if ($member_role == 'owner'): ?>
                                <span class="message-role role-owner">群主</span>
                            <?php elseif ($member_role == 'admin'): ?>
                                <span class="message-role role-admin">管理</span>
                            <?php endif; ?>
                        </div>
                        <span class="message-time"><?php echo $msg['created_at']; ?></span>
                    </div>
                    <div class="message-content">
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
                            <?php echo htmlspecialchars($msg['message']); ?>
                        <?php endif; ?>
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
                <textarea name="message" placeholder="输入消息..." rows="3" required></textarea>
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
    
    <?php echo get_bottom_nav('me'); ?>
</body>
</html>
