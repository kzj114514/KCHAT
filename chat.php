<?php
include_once 'config.php';
include_once 'bottom_nav.php';

// 检查用户是否被封禁
if (isset($_SESSION['user_id']) && checkBanStatus($pdo, $_SESSION['user_id'])) {
    session_destroy();
    setcookie('remember_token', '', time() - 3600, '/');
    header("Location: login.php?error=账号已被封禁");
    exit();
}

// 获取网站设置（带缓存）
$background_color = getSetting($pdo, $cache, 'background_color');
$background_image = getSetting($pdo, $cache, 'background_image');
$welcome_message = getSetting($pdo, $cache, 'welcome_message');
$chat_rules = getSetting($pdo, $cache, 'chat_rules');

// 处理发送消息
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['message'])) {
    if (!$is_logged_in) {
        // 未登录用户尝试发送消息，跳转到登录页面
        $_SESSION['return_url'] = $_SERVER['REQUEST_URI'];
        header("Location: login.php");
        exit();
    }
    
    $message = trim($_POST['message']);
    if (!empty($message)) {
        try {
            // 检查消息类型
            $message_type = 'text';
            $file_path = null;
            $file_name = null;
            
            // 解析消息中的文件标记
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
            
            $perfLogger->startQuery('insert_message');
            $stmt = $pdo->prepare("INSERT INTO chat_messages (user_id, message, message_type, file_path, file_name) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $message, $message_type, $file_path, $file_name]);
            $perfLogger->endQuery('insert_message');
            
            // 清除消息缓存
            $cache->delete('message_count');
            
            $perfLogger->log('message_sent', [
                'user_id' => $_SESSION['user_id'],
                'message_type' => $message_type
            ]);
            
            // 重定向以避免重复提交
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        } catch (PDOException $e) {
            // 处理错误
            error_log("发送消息失败: " . $e->getMessage());
        }
    }
}

// 处理更改显示名称
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['display_name'])) {
    if (!$is_logged_in) {
        header("Location: login.php");
        exit();
    }
    
    $display_name = trim($_POST['display_name']);
    if (!empty($display_name)) {
        try {
            $perfLogger->startQuery('update_display_name');
            $stmt = $pdo->prepare("UPDATE chat_users SET display_name = ? WHERE id = ?");
            $stmt->execute([$display_name, $_SESSION['user_id']]);
            $perfLogger->endQuery('update_display_name');
            
            $_SESSION['display_name'] = $display_name;
            
            // 清除用户缓存
            clearUserCache($cache, $_SESSION['user_id']);
            
            $perfLogger->log('display_name_updated', ['user_id' => $_SESSION['user_id']]);
            
            // 重定向以避免重复提交
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        } catch (PDOException $e) {
            // 处理错误
            error_log("更新显示名称失败: " . $e->getMessage());
        }
    }
}



// 获取最新消息（分页加载，默认只加载最新50条）
$per_page = 50;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

$perfLogger->startQuery('get_message_count');
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM chat_messages WHERE is_deleted = FALSE");
$stmt->execute();
$total_messages = $stmt->fetch()['total'];
$perfLogger->endQuery('get_message_count');

$total_pages = ceil($total_messages / $per_page);
$offset = max(0, ($page - 1) * $per_page);

$perfLogger->startQuery('get_messages');
$stmt = $pdo->prepare("
    SELECT m.id, m.message, m.message_type, m.file_path, m.file_name, m.created_at, m.user_id,
           u.username, u.display_name, u.avatar, u.is_admin
    FROM chat_messages m 
    JOIN chat_users u ON m.user_id = u.id 
    WHERE m.is_deleted = FALSE 
    ORDER BY m.created_at ASC
    LIMIT ? OFFSET ?
");
$stmt->bindValue(1, $per_page, PDO::PARAM_INT);
$stmt->bindValue(2, $offset, PDO::PARAM_INT);
$stmt->execute();
$messages = $stmt->fetchAll();
$perfLogger->endQuery('get_messages');

$perfLogger->log('chat_page_loaded', [
    'message_count' => count($messages),
    'total_messages' => $total_messages,
    'page' => $page
]);
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>总群 - KCHAT</title>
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
            color: #444;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        body { 
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        
        /* 规则弹窗样式 */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.6);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(4px);
        }
        .modal-content {
            background: white;
            padding: 32px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            max-width: 500px;
            width: 92%;
            max-height: 85vh;
            overflow-y: auto;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
        }
        .modal h2 {
            color: #444;
            margin-bottom: 20px;
            text-align: center;
            font-size: 22px;
            font-weight: 600;
        }
        .rules-content {
            background: #fafafa;
            padding: 20px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            margin-bottom: 24px;
            line-height: 1.7;
            color: #333;
        }
        #agreeRules {
            background: #444;
            color: #fff;
            padding: 12px 32px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 15px;
            font-weight: 500;
            display: block;
            margin: 0 auto;
            transition: all 0.2s;
        }
        #agreeRules:hover {
            background: #000;
            transform: translateY(-1px);
        }
        
        /* 聊天容器样式 */
        .chat-container {
            width: 100%;
            flex: 1;
            background: #fff;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        
        /* 头部样式 */
        .header {
            background: #444;
            color: #fff;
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
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s;
        }
        .btn:hover {
            background: #444;
            color: #fff;
            border-color: #444;
            transform: translateY(-1px);
        }
        .btn-login, .btn-register, .btn-logout, .btn-admin {
            background: #fff;
            color: #444;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        
        /* 用户面板样式 */
        .user-panel {
            background: #f8f8f8;
            padding: 16px 24px;
            border-bottom: 1px solid #e0e0e0;
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }
        .user-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #444;
            background: #e0e0e0;
        }
        .user-info {
            flex: 1;
        }
        .display-name-form {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .display-name-form input {
            padding: 8px 14px;
            border: 1px solid #d0d0d0;
            border-radius: 4px;
            font-size: 14px;
            transition: border-color 0.2s;
        }
        .display-name-form input:focus {
            outline: none;
            border-color: #444;
        }
        
        /* 聊天消息区域样式 */
        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 24px;
            padding-bottom: 20px; /* 减少底部padding，因为不再需要为fixed的input留空间 */
            background: #fafafa;
        }
        .message {
            margin-bottom: 16px;
            padding: 16px;
            background: #fff;
            border: 1px solid #e8e8e8;
            border-radius: 4px;
            position: relative;
            max-width: 100%;
        }
        .message.own {
            background: #fafafa;
            border-color: #e0e0e0;
        }
        .message-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }
        .message-user {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .message-avatar {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #444;
            background: #e0e0e0;
        }
        .message-name {
            font-weight: 600;
            color: #444;
            font-size: 14px;
        }
        .message-time {
            font-size: 12px;
            color: #888;
        }
        .message-content-wrapper {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
        }
        .message-content {
            line-height: 1.6;
            word-wrap: break-word;
            flex: 1;
            font-size: 15px;
            color: #444;
        }
        .message-actions {
            margin-top: 0;
            text-align: right;
            flex-shrink: 0;
        }
        .btn-delete {
            background: #fff;
            color: #666;
            padding: 4px 10px;
            border: 1px solid #ddd;
            cursor: pointer;
            font-size: 12px;
            transition: all 0.2s;
        }
        .btn-delete:hover {
            background: #444;
            color: #fff;
            border-color: #444;
        }
        
        /* 聊天容器样式 */
        .chat-container {
            width: 100%;
            flex: 1;
            background: #fff;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            margin-bottom: 60px; /* 为底部导航留出空间 */
        }
        
        /* 聊天输入区域样式 */
        .chat-input {
            padding: 16px 24px;
            background: #f8f8f8;
            border-top: 1px solid #e0e0e0;
            min-height: 100px;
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
        .upload-btn:hover {
            background: #444;
            color: #fff;
            border-color: #444;
            transform: translateY(-1px);
        }
        .login-prompt {
            text-align: center;
            padding: 14px;
            background: #fff;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            margin-bottom: 12px;
            color: #444;
            font-size: 14px;
        }
        .message-form {
            display: flex;
            gap: 12px;
        }
        .message-form textarea {
            flex: 1;
            padding: 12px 16px;
            border: 1px solid #d0d0d0;
            border-radius: 4px;
            font-size: 15px;
            resize: vertical;
            min-height: 50px;
            max-height: 100px;
            transition: border-color 0.2s;
            font-family: inherit;
        }
        .message-form textarea:focus {
            outline: none;
            border-color: #444;
        }
        .message-form button {
            background: #444;
            color: #fff;
            padding: 12px 24px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 15px;
            font-weight: 500;
            align-self: flex-end;
            transition: all 0.2s;
        }
        .message-form button:hover {
            background: #000;
            transform: translateY(-1px);
        }
        .message-form button:disabled {
            background: #ccc;
            border-color: #ccc;
            cursor: not-allowed;
            transform: none;
        }
        
        /* 响应式设计 */
        @media (max-width: 768px) {
            body { padding: 0; }
            .header { 
                flex-direction: row; 
                gap: 10px; 
                padding: 10px 15px; 
                align-items: center;
                justify-content: space-between;
            }
            .header h2 { 
                font-size: 16px; 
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
                padding: 6px 10px; 
                font-size: 12px; 
            }
            .user-panel { flex-direction: column; align-items: flex-start; padding: 10px 15px; }
            .chat-messages { padding: 12px; }
            .chat-input { padding: 10px 12px; min-height: 100px; }
            .message-form { flex-direction: column; }
            .file-upload-options { justify-content: center; flex-wrap: wrap; gap: 6px; }
            .upload-btn { padding: 5px 10px; font-size: 12px; }
            .message-form textarea { min-height: 50px; max-height: 70px; }
            .message-form button { align-self: stretch; padding: 10px; font-size: 14px; }
            .pagination { padding: 8px 12px; }
        }
    </style>
</head>
<body>
    <!-- 规则弹窗 -->
    <div id="rulesModal" class="modal" style="display: <?php echo !isset($_COOKIE['rulesAgreed']) ? 'flex' : 'none'; ?>;">
        <div class="modal-content">
            <h2>聊天室规则</h2>
            <div class="rules-content">
                <?php echo nl2br(htmlspecialchars($chat_rules)); ?>
            </div>
            <button id="agreeRules">同意并进入</button>
        </div>
    </div>

    <!-- 页面头部 -->
    <header class="page-header" style="flex-shrink: 0;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <a href="index.php" style="color: white; text-decoration: none; font-size: 20px;">←</a>
            <h1 style="font-size: 18px; margin: 0;">总群</h1>
        </div>
        <div class="header-actions">
            <?php if ($is_logged_in && $_SESSION['is_admin']): ?>
                <a href="admin.php" class="header-btn">管理</a>
            <?php endif; ?>
        </div>
    </header>

    <!-- 聊天容器（不包含底部导航） -->
    <div class="chat-container" style="flex: 1; display: flex; flex-direction: column; overflow: hidden;">
        
        <!-- 用户面板（仅登录用户可见） -->
        <?php if ($is_logged_in): ?>
        <div class="user-panel" style="flex-shrink: 0;">
            <?php if ($_SESSION['avatar']): ?>
                <img src="<?php echo $_SESSION['avatar']; ?>" alt="头像" class="user-avatar">
            <?php else: ?>
                <div class="user-avatar" style="background: #ddd; display: flex; align-items: center; justify-content: center; color: #666; font-size: 16px;">
                    U
                </div>
            <?php endif; ?>
            <div class="user-info">
                <?php if ($_SESSION['is_admin']): ?>
                    <div style="color: #000; font-weight: bold;">管理员</div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- 聊天消息区域 -->
        <div class="chat-messages" id="messages" style="flex: 1; overflow-y: auto;">
            <?php if (empty($messages)): ?>
                <div class="message" style="text-align: center; color: #666;">
                    <?php echo htmlspecialchars($welcome_message); ?>
                </div>
            <?php else: ?>
                <?php foreach ($messages as $msg): ?>
                    <?php
                    $is_own = $is_logged_in && $msg['user_id'] == $_SESSION['user_id'];
                    $display_name = $msg['display_name'] ?: $msg['username'];
                    ?>
                    <div class="message <?php echo $is_own ? 'own' : ''; ?>">
                        <div class="message-header">
                            <div class="message-user">
                                <?php if ($msg['avatar']): ?>
                                    <img src="<?php echo $msg['avatar']; ?>" alt="头像" class="message-avatar">
                                <?php else: ?>
                                    <div class="message-avatar" style="background: #ddd; display: flex; align-items: center; justify-content: center; color: #666; font-size: 10px;">
                                        U
                                    </div>
                                <?php endif; ?>
                                <span class="message-name"><?php echo htmlspecialchars($display_name); ?></span>
                            </div>
                            <span class="message-time"><?php echo $msg['created_at']; ?></span>
                        </div>
                        <div class="message-content-wrapper">
                            <div class="message-content">
                                <?php if ($msg['message_type'] == 'image'): ?>
                                    <div class="message-file">
                                        <img src="<?php echo $msg['file_path']; ?>" alt="图片" style="max-width: 250px; max-height: 180px;">
                                    </div>
                                <?php elseif ($msg['message_type'] == 'video'): ?>
                                    <div class="message-file">
                                        <video controls style="max-width: 250px; max-height: 180px;">
                                            <source src="<?php echo $msg['file_path']; ?>" type="video/mp4">
                                            您的浏览器不支持视频播放
                                        </video>
                                    </div>
                                <?php elseif ($msg['message_type'] == 'file'): ?>
                                    <div class="message-file">
                                        <a href="<?php echo $msg['file_path']; ?>" download="<?php echo htmlspecialchars($msg['file_name']); ?>">
                                            下载: <?php echo htmlspecialchars($msg['file_name']); ?>
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <?php echo htmlspecialchars($msg['message']); ?>
                                <?php endif; ?>
                            </div>
                            <?php if ($is_own): ?>
                            <div class="message-actions">
                                <button class="btn-delete" onclick="deleteMessage(<?php echo $msg['id']; ?>, this)">撤回</button>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <!-- 聊天输入区域 -->
        <div class="chat-input" style="flex-shrink: 0;">
            <?php if (!$is_logged_in): ?>
            <div class="login-prompt">
                您需要 <a href="login.php" style="color: #000; font-weight: bold;">登录</a> 后才能发送消息
            </div>
            <?php endif; ?>
            
            <!-- 文件上传选项 -->
            <?php if ($is_logged_in): ?>
            <div class="file-upload-options">
                <button type="button" id="uploadImageBtn" class="upload-btn" title="上传图片（最大5MB）">
                    图片
                </button>
                <button type="button" id="uploadVideoBtn" class="upload-btn" title="上传视频（最大20MB）">
                    视频
                </button>
                <button type="button" id="uploadFileBtn" class="upload-btn" title="上传文件（最大10MB）">
                    文件
                </button>
            </div>
            <?php endif; ?>
            
            <!-- 消息发送表单 -->
            <form method="POST" class="message-form" id="messageForm">
                <textarea name="message" placeholder="<?php echo $is_logged_in ? '输入消息...（支持上传图片、视频、文件）' : '请先登录再发送消息'; ?>" rows="3" <?php echo $is_logged_in ? '' : 'readonly'; ?> required></textarea>
                <button type="submit" id="sendMessageBtn" <?php echo $is_logged_in ? '' : 'onclick="event.preventDefault(); location.href=\'login.php\';";'; ?>>
                    <?php echo $is_logged_in ? '发送' : '登录后发送'; ?>
                </button>
                <div id="messageStatus" style="margin-top: 10px; display: none; padding: 10px;"></div>
            </form>
        </div>
    </div>

    <!-- 隐藏的文件上传输入 -->
    <input type="file" id="fileInput" style="display: none;" accept="*/*">

    <script>
        // 规则弹窗处理
        document.getElementById('agreeRules').addEventListener('click', function() {
            document.getElementById('rulesModal').style.display = 'none';
            // 设置cookie，30天内不再显示
            const date = new Date();
            date.setTime(date.getTime() + (30 * 24 * 60 * 60 * 1000));
            document.cookie = `rulesAgreed=true; expires=${date.toUTCString()}; path=/`;
        });

        // 自动滚动到底部
        function scrollToBottom() {
            const messagesDiv = document.getElementById('messages');
            messagesDiv.scrollTop = messagesDiv.scrollHeight;
        }
        
        // 页面加载完成后滚动到底部
        window.onload = function() {
            scrollToBottom();
            
            // 为未登录用户的输入框添加点击跳转登录功能
            if (!<?php echo $is_logged_in ? 'true' : 'false'; ?>) {
                document.querySelector('textarea').addEventListener('click', function() {
                    location.href = 'login.php';
                });
            }
        };
        
        // 撤回消息
        function deleteMessage(messageId, button) {
            if (confirm('确定要撤回这条消息吗？')) {
                fetch('delete_message.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'message_id=' + messageId
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // 即时从DOM中删除消息
                        const messageElement = button.closest('.message');
                        if (messageElement) {
                            messageElement.remove();
                        }
                    } else {
                        alert('撤回失败: ' + data.error);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('撤回过程中发生错误');
                });
            }
        }
        
        // 文件上传功能
        let currentUploadType = '';
        
        // 创建上传进度条
        function createUploadProgress() {
            const progressContainer = document.createElement('div');
            progressContainer.className = 'upload-progress';
            progressContainer.style.cssText = `
                position: fixed;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                background: white;
                padding: 20px;
                border: 1px solid #000;
                z-index: 3000;
                min-width: 300px;
            `;
            
            const progressTitle = document.createElement('div');
            progressTitle.textContent = '上传中...';
            progressTitle.style.cssText = `
                margin-bottom: 10px;
                font-weight: bold;
                color: #000;
            `;
            
            const progressBar = document.createElement('div');
            progressBar.style.cssText = `
                width: 100%;
                height: 20px;
                background: #f0f0f0;
                overflow: hidden;
                margin-bottom: 10px;
            `;
            
            const progressFill = document.createElement('div');
            progressFill.style.cssText = `
                width: 0%;
                height: 100%;
                background: #000;
            `;
            
            const progressText = document.createElement('div');
            progressText.textContent = '0%';
            progressText.style.cssText = `
                text-align: center;
                font-size: 14px;
                color: #666;
            `;
            
            progressBar.appendChild(progressFill);
            progressContainer.appendChild(progressTitle);
            progressContainer.appendChild(progressBar);
            progressContainer.appendChild(progressText);
            
            document.body.appendChild(progressContainer);
            
            return {
                container: progressContainer,
                fill: progressFill,
                text: progressText,
                title: progressTitle,
                update: function(percent, status) {
                    this.fill.style.width = percent + '%';
                    this.text.textContent = percent + '%';
                    if (status) {
                        this.title.textContent = status;
                    }
                },
                close: function() {
                    if (this.container.parentNode) {
                        this.container.parentNode.removeChild(this.container);
                    }
                }
            };
        }
        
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
            const progress = createUploadProgress();
            
            const formData = new FormData();
            formData.append('file', file);
            formData.append('file_type', type);
            
            const xhr = new XMLHttpRequest();
            
            // 监听上传进度
            xhr.upload.addEventListener('progress', function(event) {
                if (event.lengthComputable) {
                    const percent = Math.round((event.loaded / event.total) * 100);
                    progress.update(percent);
                }
            });
            
            // 监听完成
            xhr.addEventListener('load', function() {
                try {
                    const data = JSON.parse(xhr.responseText);
                    if (data.success) {
                        progress.update(100, '上传完成');
                        setTimeout(() => {
                            progress.close();
                            if (type === 'avatar') {
                                alert('头像上传成功！');
                                location.reload();
                            } else {
                                // 将文件路径插入消息输入框
                                const messageInput = document.querySelector('textarea[name="message"]');
                                if (type === 'image') {
                                    messageInput.value += ` [图片:${data.file_path}] `;
                                } else if (type === 'video') {
                                    messageInput.value += ` [视频:${data.file_path}] `;
                                } else {
                                    messageInput.value += ` [文件:${data.file_name}:${data.file_path}] `;
                                }
                                messageInput.focus();
                            }
                        }, 500);
                    } else {
                        progress.update(0, '上传失败');
                        setTimeout(() => {
                            progress.close();
                            alert('上传失败: ' + data.error);
                        }, 500);
                    }
                } catch (error) {
                    progress.update(0, '上传错误');
                    setTimeout(() => {
                        progress.close();
                        alert('上传过程中发生错误');
                    }, 500);
                }
            });
            
            // 监听错误
            xhr.addEventListener('error', function() {
                progress.update(0, '上传错误');
                setTimeout(() => {
                    progress.close();
                    alert('上传过程中发生错误');
                }, 500);
            });
            
            // 发送请求
            xhr.open('POST', 'upload.php');
            xhr.send(formData);
        }
    </script>
    
    <?php if ($is_logged_in): ?>
        <?php echo get_bottom_nav('index'); ?>
    <?php endif; ?>
</body>
</html>
