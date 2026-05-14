<?php
include 'config.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

if (!isset($_GET['user_id'])) {
    header("Location: friend.php");
    exit();
}

$friend_id = (int)$_GET['user_id'];

$stmt = $pdo->prepare("SELECT id, username, display_name, avatar FROM chat_users WHERE id = ?");
$stmt->execute([$friend_id]);
$friend = $stmt->fetch();

if (!$friend) {
    header("Location: friend.php");
    exit();
}

$stmt = $pdo->prepare("SELECT id FROM friends WHERE user_id = ? AND friend_id = ?");
$stmt->execute([$user_id, $friend_id]);
$is_friend = $stmt->fetch();

if (!$is_friend) {
    header("Location: friend.php?error=不是好友关系");
    exit();
}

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
        $stmt->execute([$user_id, $friend_id, $message, $message_type, $file_path, $file_name]);
        
        header("Location: private_chat.php?user_id=$friend_id");
        exit();
    }
}

$stmt = $pdo->prepare("UPDATE private_messages SET is_read = 1 WHERE from_user_id = ? AND to_user_id = ?");
$stmt->execute([$friend_id, $user_id]);

$stmt = $pdo->prepare("
    SELECT pm.*, 
           from_user.username as from_username, from_user.display_name as from_display_name, from_user.avatar as from_avatar,
           to_user.username as to_username, to_user.display_name as to_display_name, to_user.avatar as to_avatar
    FROM private_messages pm
    JOIN chat_users from_user ON pm.from_user_id = from_user.id
    JOIN chat_users to_user ON pm.to_user_id = to_user.id
    WHERE (pm.from_user_id = ? AND pm.to_user_id = ?) OR (pm.from_user_id = ? AND pm.to_user_id = ?)
    ORDER BY pm.created_at ASC
");
$stmt->execute([$user_id, $friend_id, $friend_id, $user_id]);
$messages = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>与 <?php echo htmlspecialchars($friend['display_name'] ?: $friend['username']); ?> - 私聊</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html, body { font-family: Arial, sans-serif; height: 100vh; display: flex; flex-direction: column; }
        .header { background: linear-gradient(135deg, #667eea, #764ba2); color: white; padding: 15px 20px; display: flex; align-items: center; gap: 15px; }
        .header-avatar { width: 40px; height: 40px; border-radius: 50%; background: rgba(255,255,255,0.3); display: flex; align-items: center; justify-content: center; }
        .header-avatar img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
        .header-info h2 { font-size: 18px; }
        .btn { padding: 8px 16px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; text-decoration: none; display: inline-block; transition: all 0.3s; }
        .btn-secondary { background: rgba(255,255,255,0.2); color: white; }
        .btn:hover { transform: translateY(-2px); }
        .chat-container { flex: 1; display: flex; flex-direction: column; overflow: hidden; }
        .messages { flex: 1; overflow-y: auto; padding: 20px; background: #f8f9fa; }
        .message { margin-bottom: 15px; display: flex; gap: 10px; }
        .message.own { flex-direction: row-reverse; }
        .message-avatar { width: 40px; height: 40px; border-radius: 50%; background: #ddd; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .message-avatar img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
        .message-content { max-width: 70%; }
        .message-bubble { padding: 12px 16px; border-radius: 15px; background: white; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .message.own .message-bubble { background: #667eea; color: white; }
        .message-time { font-size: 12px; color: #999; margin-top: 5px; }
        .message.own .message-time { text-align: right; }
        .message-file a { color: #007bff; text-decoration: none; }
        .message-file img, .message-file video { max-width: 100%; border-radius: 8px; }
        .input-area { padding: 15px 20px; background: white; border-top: 1px solid #e9ecef; }
        .upload-options { display: flex; gap: 10px; margin-bottom: 10px; }
        .upload-btn { padding: 8px 12px; background: #6c757d; color: white; border: none; border-radius: 6px; cursor: pointer; }
        .message-form { display: flex; gap: 10px; }
        .message-form textarea { flex: 1; padding: 10px; border: 2px solid #e1e1e1; border-radius: 8px; resize: none; height: 60px; }
        .message-form textarea:focus { border-color: #667eea; outline: none; }
        .message-form button { padding: 0 20px; background: linear-gradient(135deg, #667eea, #764ba2); color: white; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <a href="friend.php" class="btn btn-secondary">← 返回</a>
        <div class="header-avatar">
            <?php if ($friend['avatar']): ?>
                <img src="<?php echo htmlspecialchars($friend['avatar']); ?>">
            <?php else: ?>
                👤
            <?php endif; ?>
        </div>
        <div class="header-info">
            <h2><?php echo htmlspecialchars($friend['display_name'] ?: $friend['username']); ?></h2>
        </div>
    </div>

    <div class="chat-container">
        <div class="messages" id="messages">
            <?php foreach ($messages as $msg): ?>
                <?php $is_own = $msg['from_user_id'] == $user_id; ?>
                <div class="message <?php echo $is_own ? 'own' : ''; ?>">
                    <div class="message-avatar">
                        <?php $avatar = $is_own ? $_SESSION['avatar'] : $friend['avatar']; ?>
                        <?php if ($avatar): ?>
                            <img src="<?php echo htmlspecialchars($avatar); ?>">
                        <?php else: ?>
                            👤
                        <?php endif; ?>
                    </div>
                    <div class="message-content">
                        <div class="message-bubble">
                            <?php if ($msg['message_type'] == 'image'): ?>
                                <div class="message-file">
                                    <img src="<?php echo htmlspecialchars($msg['file_path']); ?>">
                                </div>
                            <?php elseif ($msg['message_type'] == 'video'): ?>
                                <div class="message-file">
                                    <video controls>
                                        <source src="<?php echo htmlspecialchars($msg['file_path']); ?>" type="video/mp4">
                                    </video>
                                </div>
                            <?php elseif ($msg['message_type'] == 'file'): ?>
                                <div class="message-file">
                                    <a href="<?php echo htmlspecialchars($msg['file_path']); ?>" download="<?php echo htmlspecialchars($msg['file_name']); ?>">
                                        📎 <?php echo htmlspecialchars($msg['file_name']); ?>
                                    </a>
                                </div>
                            <?php else: ?>
                                <?php echo htmlspecialchars($msg['message']); ?>
                            <?php endif; ?>
                        </div>
                        <div class="message-time"><?php echo $msg['created_at']; ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="input-area">
            <div class="upload-options">
                <button class="upload-btn" onclick="document.getElementById('fileInput').setAttribute('accept', 'image/*'); currentUploadType='image'; document.getElementById('fileInput').click();">图片</button>
                <button class="upload-btn" onclick="document.getElementById('fileInput').setAttribute('accept', 'video/*'); currentUploadType='video'; document.getElementById('fileInput').click();">视频</button>
                <button class="upload-btn" onclick="document.getElementById('fileInput').removeAttribute('accept'); currentUploadType='file'; document.getElementById('fileInput').click();">文件</button>
            </div>
            <form method="POST" class="message-form">
                <textarea name="message" id="messageInput" placeholder="输入消息..." required></textarea>
                <button type="submit">发送</button>
            </form>
        </div>
    </div>

    <input type="file" id="fileInput" style="display: none;">

    <script>
        let currentUploadType = '';
        document.getElementById('fileInput').addEventListener('change', function(e) {
            if (this.files.length > 0) {
                const file = this.files[0];
                const formData = new FormData();
                formData.append('file', file);
                formData.append('file_type', currentUploadType);
                fetch('upload.php', { method: 'POST', body: formData })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            const input = document.getElementById('messageInput');
                            if (currentUploadType === 'image') {
                                input.value += ` [图片:${data.file_path}] `;
                            } else if (currentUploadType === 'video') {
                                input.value += ` [视频:${data.file_path}] `;
                            } else {
                                input.value += ` [文件:${data.file_name}:${data.file_path}] `;
                            }
                        } else {
                            alert('上传失败: ' + data.error);
                        }
                    });
            }
        });
        window.onload = function() {
            const m = document.getElementById('messages');
            m.scrollTop = m.scrollHeight;
        };
    </script>
</body>
</html>
