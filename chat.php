<?php
include 'config.php';

// 检查用户是否被封禁
if (isset($_SESSION['user_id']) && checkBanStatus($pdo, $_SESSION['user_id'])) {
    session_destroy();
    setcookie('remember_token', '', time() - 3600, '/');
    header("Location: login.php?error=账号已被封禁");
    exit();
}

// 获取网站设置
$background_color = getSetting($pdo, 'background_color');
$background_image = getSetting($pdo, 'background_image');
$welcome_message = getSetting($pdo, 'welcome_message');
$chat_rules = getSetting($pdo, 'chat_rules');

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
            
            $stmt = $pdo->prepare("INSERT INTO chat_messages (user_id, message, message_type, file_path, file_name) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $message, $message_type, $file_path, $file_name]);
            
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
            $stmt = $pdo->prepare("UPDATE chat_users SET display_name = ? WHERE id = ?");
            $stmt->execute([$display_name, $_SESSION['user_id']]);
            $_SESSION['display_name'] = $display_name;
            
            // 重定向以避免重复提交
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        } catch (PDOException $e) {
            // 处理错误
            error_log("更新显示名称失败: " . $e->getMessage());
        }
    }
}



// 分页设置
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$messages_per_page = 50; // 每页消息数
$offset = ($page - 1) * $messages_per_page;

// 获取消息总数
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM chat_messages WHERE is_deleted = FALSE");
$count_stmt->execute();
$total_messages = $count_stmt->fetchColumn();
$total_pages = ceil($total_messages / $messages_per_page);

if ($is_logged_in) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM friend_requests WHERE to_user_id = ? AND status = 'pending'");
    $stmt->execute([$_SESSION['user_id']]);
    $pending_requests_count = $stmt->fetchColumn();
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM private_messages WHERE to_user_id = ? AND is_read = 0");
    $stmt->execute([$_SESSION['user_id']]);
    $unread_messages_count = $stmt->fetchColumn();
}

// 获取消息（按时间倒序，最新的在后面）
$stmt = $pdo->prepare("
    SELECT m.*, u.username, u.display_name, u.avatar, u.is_admin
    FROM chat_messages m 
    JOIN chat_users u ON m.user_id = u.id 
    WHERE m.is_deleted = FALSE 
    ORDER BY m.created_at ASC
    LIMIT :limit OFFSET :offset
");
$stmt->bindParam(':limit', $messages_per_page, PDO::PARAM_INT);
$stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$messages = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CC聊天室</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html, body { 
            font-family: 'Arial', sans-serif; 
            height: 100vh;
            margin: 0;
            padding: 0;
            transition: background 0.5s ease;
        }
        body { 
            display: flex;
            flex-direction: column;
        }
        
        /* 规则弹窗样式 */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }
        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 15px;
            max-width: 600px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }
        .modal h2 {
            color: #2c3e50;
            margin-bottom: 20px;
            text-align: center;
        }
        .rules-content {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            line-height: 1.6;
        }
        #agreeRules {
            background: #27ae60;
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 16px;
            display: block;
            margin: 0 auto;
            transition: all 0.3s;
        }
        #agreeRules:hover {
            background: #219a52;
            transform: translateY(-2px);
        }
        
        /* 聊天容器样式 */
        .chat-container {
            width: 100%;
            flex: 1;
            background: white;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        
        /* 头部样式 */
        .header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header h2 {
            margin: 0;
            font-size: 24px;
        }
        .header-buttons {
            display: flex;
            gap: 10px;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }
        .btn-login { background: #28a745; color: white; }
        .btn-register { background: #17a2b8; color: white; }
        .btn-logout { background: #dc3545; color: white; }
        .btn-admin { background: #ffc107; color: #212529; }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        /* 用户面板样式 */
        .user-panel {
            background: #f8f9fa;
            padding: 20px;
            border-bottom: 1px solid #e9ecef;
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        .user-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #fff;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .user-info {
            flex: 1;
        }
        .display-name-form {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .display-name-form input {
            padding: 8px 12px;
            border: 2px solid #e1e1e1;
            border-radius: 6px;
            font-size: 14px;
        }
        

        
        /* 聊天消息区域样式 */
        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
            background: #f8f9fa;
        }
        .message {
            margin-bottom: 20px;
            padding: 15px;
            border-radius: 12px;
            background: white;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            position: relative;
            animation: messageAppear 0.3s ease;
        }
        @keyframes messageAppear {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .message.own {
            background: #e3f2fd;
            margin-left: 50px;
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
            gap: 8px;
        }
        .message-avatar {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            object-fit: cover;
        }
        .message-name {
            font-weight: bold;
            color: #333;
        }
        .message-name.admin::after {
            content: "👑";
            margin-left: 5px;
        }
        .message-time {
            font-size: 0.8em;
            color: #999;
        }
        .message-content {
            line-height: 1.5;
            word-wrap: break-word;
        }
        .message-file {
            margin-top: 10px;
            padding: 10px;
            background: rgba(255,255,255,0.7);
            border-radius: 6px;
        }
        .message-file a {
            color: #007bff;
            text-decoration: none;
        }
        .message-file a:hover {
            text-decoration: underline;
        }
        .message-actions {
            margin-top: 10px;
            text-align: right;
        }
        .btn-delete {
            background: #e74c3c;
            color: white;
            padding: 5px 10px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
        }
        
        .emoji-item {
            font-size: 24px;
            text-align: center;
            cursor: pointer;
            padding: 5px;
            border-radius: 4px;
            transition: all 0.2s ease;
        }
        .emoji-item:hover {
            background: #f0f0f0;
            transform: scale(1.2);
        }
        
        /* 聊天输入区域样式 */
        .chat-input {
            padding: 10px 20px;
            background: white;
            border-top: 1px solid #e9ecef;
            min-height: 120px;
            flex-shrink: 0;
        }
        .file-upload-options {
            display: flex;
            gap: 8px;
            margin-bottom: 10px;
            flex-wrap: wrap;
        }
        .upload-btn {
            padding: 6px 12px;
            background: #6c757d;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 4px;
            font-size: 14px;
        }
        .upload-btn:hover {
            background: #5a6268;
            transform: translateY(-1px);
        }
        .login-prompt {
            text-align: center;
            padding: 10px;
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            margin-bottom: 10px;
            color: #856404;
            font-size: 14px;
        }
        .message-form {
            display: flex;
            gap: 8px;
        }
        .message-form textarea {
            flex: 1;
            padding: 10px;
            border: 2px solid #e1e1e1;
            border-radius: 8px;
            font-size: 14px;
            resize: vertical;
            min-height: 40px;
            max-height: 100px;
            transition: all 0.3s;
        }
        .message-form textarea:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            outline: none;
        }
        .message-form textarea:read-only {
            background: #f8f9fa;
            cursor: pointer;
        }
        .message-form button {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
            transition: all 0.3s;
            align-self: flex-end;
        }
        .message-form button:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 10px rgba(102, 126, 234, 0.4);
        }
        .message-form button:disabled {
            background: #6c757d;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        /* 按钮抖动特效 */
        .btn-shake {
            transition: all 0.3s;
        }
        .btn-shake:hover {
            animation: shake 0.5s;
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }
        
        @keyframes slideInRight {
            from {
                transform: translateX(400px);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        @keyframes slideOutRight {
            from {
                transform: translateX(0);
                opacity: 1;
            }
            to {
                transform: translateX(400px);
                opacity: 0;
            }
        }
        
        /* 响应式设计 */
        @media (max-width: 768px) {
            body { padding: 0; }
            .header { flex-direction: row; justify-content: space-between; align-items: center; gap: 10px; padding: 10px 15px; }
            .header h2 { font-size: 18px; margin: 0; }
            .header-buttons { width: auto; justify-content: flex-end; gap: 5px; }
            .header-buttons .btn { padding: 8px 12px; font-size: 14px; }
            .header-buttons a[href="settings.php"] { display: flex; align-items: center; justify-content: center; width: 48px; height: 48px; padding: 0; border-radius: 50%; font-size: 14px; font-weight: bold; }
            .header-buttons a[href="settings.php"]::before { content: "⚙️"; font-size: 20px; display: block; }
            .header-buttons a[href="settings.php"] span { display: none; }
            .user-panel { flex-direction: column; align-items: flex-start; padding: 10px 15px; }
            .chat-messages { padding: 15px; }
            .chat-input { padding: 10px 15px; min-height: 120px; }
            .message-form { flex-direction: column; }
            .file-upload-options { justify-content: center; flex-wrap: wrap; gap: 6px; }
            .upload-btn { padding: 5px 10px; font-size: 13px; }
            .message-form textarea { min-height: 60px; max-height: 80px; }
            .message-form button { align-self: stretch; padding: 10px; font-size: 14px; }
            .pagination { padding: 10px 15px; }
        }
    </style>
</head>
<body style="<?php echo $background_image ? "background: url('$background_image') no-repeat center center fixed; background-size: cover;" : "background-color: $background_color;"; ?>">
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

    <div class="chat-container">
        <!-- 头部 -->
        <div class="header">
            <h2>CC聊天室</h2>
            <div class="header-buttons">
                <?php if ($is_logged_in): ?>
                    <a href="friend.php" class="btn btn-shake" style="background: #28a745; color: white; position: relative;">
                        好友
                        <?php if ($pending_requests_count > 0): ?>
                            <span style="position: absolute; top: -5px; right: -5px; background: #dc3545; color: white; padding: 2px 6px; border-radius: 10px; font-size: 10px;"><?php echo $pending_requests_count; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="group.php" class="btn btn-shake" style="background: #ffc107; color: #212529;">群组</a>
                    <?php if ($_SESSION['is_admin']): ?>
                        <a href="admin.php" class="btn btn-admin btn-shake">管理员后台</a>
                    <?php endif; ?>
                    <a href="settings.php" class="btn" style="background: #17a2b8; color: white;" class="btn-shake">设置</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-login btn-shake">登录</a>
                    <a href="register.php" class="btn btn-register btn-shake">注册</a>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- 用户面板（仅登录用户可见） -->
        <?php if ($is_logged_in): ?>
        <div class="user-panel">
            <?php if ($_SESSION['avatar']): ?>
                <img src="<?php echo $_SESSION['avatar']; ?>" alt="头像" class="user-avatar">
            <?php else: ?>
                <div class="user-avatar" style="background: #ddd; display: flex; align-items: center; justify-content: center; color: #666; font-size: 20px;">
                    👤
                </div>
            <?php endif; ?>
            <div class="user-info">
                <?php if ($_SESSION['is_admin']): ?>
                    <div style="color: #e74c3c; font-weight: bold;">👑 管理员</div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        

        
        <!-- 聊天消息区域和分页 -->
        <div class="messages-container" style="flex: 1; display: flex; flex-direction: column; min-height: 0;">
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
                                        <div class="message-avatar" style="background: #ddd; display: flex; align-items: center; justify-content: center; color: #666; font-size: 12px;">
                                            👤
                                        </div>
                                    <?php endif; ?>
                                    <span class="message-name <?php echo $msg['is_admin'] ? 'admin' : ''; ?>"><?php echo htmlspecialchars($display_name); ?></span>
                                </div>
                                <span class="message-time"><?php echo $msg['created_at']; ?></span>
                            </div>
                            <div class="message-content">
                                <?php if ($msg['message_type'] == 'image'): ?>
                                    <div class="message-file">
                                        <img src="<?php echo $msg['file_path']; ?>" alt="图片" style="max-width: 300px; max-height: 200px; border-radius: 8px;">
                                    </div>
                                <?php elseif ($msg['message_type'] == 'video'): ?>
                                    <div class="message-file">
                                        <video controls style="max-width: 300px; max-height: 200px; border-radius: 8px;">
                                            <source src="<?php echo $msg['file_path']; ?>" type="video/mp4">
                                            您的浏览器不支持视频播放
                                        </video>
                                    </div>
                                <?php elseif ($msg['message_type'] == 'file'): ?>
                                    <div class="message-file">
                                        <a href="<?php echo $msg['file_path']; ?>" download="<?php echo htmlspecialchars($msg['file_name']); ?>">
                                            📎 下载文件: <?php echo htmlspecialchars($msg['file_name']); ?>
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <?php echo htmlspecialchars($msg['message']); ?>
                                <?php endif; ?>
                            </div>
                            <?php if ($is_own): ?>
                            <div class="message-actions">
                                <button class="btn-delete btn-shake" onclick="deleteMessage(<?php echo $msg['id']; ?>, this)">撤回</button>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <!-- 分页控制 -->
            <div class="pagination" style="padding: 15px; text-align: center; background: #f8f9fa; border-top: 1px solid #e9ecef;">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?>" class="btn" style="background: #6c757d; color: white; padding: 8px 16px; border-radius: 6px; text-decoration: none; margin: 0 5px;">加载更早的消息</a>
                <?php endif; ?>
                <?php if ($page < $total_pages): ?>
                    <a href="?page=<?php echo $page + 1; ?>" class="btn" style="background: #6c757d; color: white; padding: 8px 16px; border-radius: 6px; text-decoration: none; margin: 0 5px;">加载最新的消息</a>
                <?php else:
                    echo '<span style="color: #6c757d; font-style: italic;">已是最新消息</span>';
                endif; ?>
                <span style="margin-left: 20px; color: #666; font-size: 14px;">
                    共 <?php echo $total_messages; ?> 条消息
                </span>
            </div>
        </div>
        
        <!-- 聊天输入区域 -->
        <div class="chat-input">
            <?php if (!$is_logged_in): ?>
            <div class="login-prompt">
                您需要 <a href="login.php" style="color: #007bff; font-weight: bold;">登录</a> 后才能发送消息
            </div>
            <?php endif; ?>
            
            <!-- 文件上传选项 -->
            <?php if ($is_logged_in): ?>
            <div class="file-upload-options">
                <button type="button" id="emojiBtn" class="upload-btn btn-shake" title="表情符号">
                    表情
                </button>
                <button type="button" id="uploadImageBtn" class="upload-btn btn-shake" title="上传图片（最大5MB）">
                    图片
                </button>
                <button type="button" id="uploadVideoBtn" class="upload-btn btn-shake" title="上传视频（最大20MB）">
                    视频
                </button>
                <button type="button" id="uploadFileBtn" class="upload-btn btn-shake" title="上传文件（最大10MB）">
                    文件
                </button>

            </div>
            
            <!-- 表情符号选择器 -->
            <div id="emojiPicker" style="display: none; position: absolute; bottom: 180px; left: 20px; background: white; border-radius: 10px; box-shadow: 0 5px 20px rgba(0,0,0,0.2); padding: 15px; z-index: 2000; max-width: 300px;">
                <div style="display: grid; grid-template-columns: repeat(8, 1fr); gap: 10px;">
                    <!-- 常用表情符号 -->
                    <span class="emoji-item" onclick="insertEmoji('😀')">😀</span>
                    <span class="emoji-item" onclick="insertEmoji('😂')">😂</span>
                    <span class="emoji-item" onclick="insertEmoji('😍')">😍</span>
                    <span class="emoji-item" onclick="insertEmoji('🥺')">🥺</span>
                    <span class="emoji-item" onclick="insertEmoji('😢')">😢</span>
                    <span class="emoji-item" onclick="insertEmoji('😡')">😡</span>
                    <span class="emoji-item" onclick="insertEmoji('👍')">👍</span>
                    <span class="emoji-item" onclick="insertEmoji('👎')">👎</span>
                    <span class="emoji-item" onclick="insertEmoji('🎉')">🎉</span>
                    <span class="emoji-item" onclick="insertEmoji('🔥')">🔥</span>
                    <span class="emoji-item" onclick="insertEmoji('❤️')">❤️</span>
                    <span class="emoji-item" onclick="insertEmoji('💔')">💔</span>
                    <span class="emoji-item" onclick="insertEmoji('🤣')">🤣</span>
                    <span class="emoji-item" onclick="insertEmoji('😅')">😅</span>
                    <span class="emoji-item" onclick="insertEmoji('🤔')">🤔</span>
                    <span class="emoji-item" onclick="insertEmoji('🤩')">🤩</span>
                    <span class="emoji-item" onclick="insertEmoji('😎')">😎</span>
                    <span class="emoji-item" onclick="insertEmoji('😇')">😇</span>
                    <span class="emoji-item" onclick="insertEmoji('😈')">😈</span>
                    <span class="emoji-item" onclick="insertEmoji('👻')">👻</span>
                    <span class="emoji-item" onclick="insertEmoji('💯')">💯</span>
                    <span class="emoji-item" onclick="insertEmoji('✨')">✨</span>
                    <span class="emoji-item" onclick="insertEmoji('🌟')">🌟</span>
                    <span class="emoji-item" onclick="insertEmoji('⭐')">⭐</span>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- 消息发送表单 -->
            <form method="POST" class="message-form" id="messageForm">
                <textarea name="message" placeholder="<?php echo $is_logged_in ? '输入消息...（支持上传图片、视频、文件）' : '请先登录再发送消息'; ?>" rows="3" <?php echo $is_logged_in ? '' : 'readonly'; ?> required></textarea>
                <button type="submit" class="btn-shake" id="sendMessageBtn" <?php echo $is_logged_in ? '' : 'onclick="event.preventDefault(); location.href=\'login.php\';";'; ?>>
                    <?php echo $is_logged_in ? '发送' : '登录后发送'; ?>
                </button>
                <div id="messageStatus" style="margin-top: 10px; display: none; padding: 10px; border-radius: 6px;"></div>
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
                            // 添加淡出动画
                            messageElement.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                            messageElement.style.opacity = '0';
                            messageElement.style.transform = 'translateX(-20px)';
                            setTimeout(() => {
                                messageElement.remove();
                            }, 300);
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
                border-radius: 10px;
                box-shadow: 0 5px 20px rgba(0,0,0,0.3);
                z-index: 3000;
                min-width: 300px;
            `;
            
            const progressTitle = document.createElement('div');
            progressTitle.textContent = '上传中...';
            progressTitle.style.cssText = `
                margin-bottom: 10px;
                font-weight: bold;
                color: #333;
            `;
            
            const progressBar = document.createElement('div');
            progressBar.style.cssText = `
                width: 100%;
                height: 20px;
                background: #f0f0f0;
                border-radius: 10px;
                overflow: hidden;
                margin-bottom: 10px;
            `;
            
            const progressFill = document.createElement('div');
            progressFill.style.cssText = `
                width: 0%;
                height: 100%;
                background: linear-gradient(90deg, #667eea, #764ba2);
                transition: width 0.3s ease;
                border-radius: 10px;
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
                    this.container.style.opacity = '0';
                    this.container.style.transform = 'translate(-50%, -50%) scale(0.8)';
                    this.container.style.transition = 'all 0.3s ease';
                    setTimeout(() => {
                        if (this.container.parentNode) {
                            this.container.parentNode.removeChild(this.container);
                        }
                    }, 300);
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
        
        // 按钮点击特效
        document.querySelectorAll('.btn-shake').forEach(button => {
            button.addEventListener('click', function() {
                // 移除樱花效果，保留按钮点击事件
            });
        });
        
        // 实时消息更新（基于AJAX轮询）
        let lastMessageId = 0;
        
        // 获取最后一条消息的ID
        function getLastMessageId() {
            const messages = document.querySelectorAll('.message');
            if (messages.length > 0) {
                const lastMessage = messages[messages.length - 1];
                return parseInt(lastMessage.dataset.messageId) || 0;
            }
            return 0;
        }
        
        // 初始化最后消息ID
        lastMessageId = getLastMessageId();
        
        // 新消息通知功能
        let unreadCount = 0;
        const originalTitle = document.title;
        
        // 检查通知权限
        function checkNotificationPermission() {
            if ('Notification' in window) {
                if (Notification.permission === 'default') {
                    Notification.requestPermission();
                }
            }
        }
        
        // 显示桌面通知
        function showDesktopNotification(sender, message) {
            if ('Notification' in window && Notification.permission === 'granted') {
                new Notification('新消息', {
                    body: `${sender}: ${message}`,
                    icon: 'https://via.placeholder.com/64',
                    badge: 'https://via.placeholder.com/16'
                });
            }
        }
        
        // 显示页面通知
        function showPageNotification(sender, message) {
            // 检查是否已存在通知
            const existingNotification = document.querySelector('.new-message-notification');
            if (existingNotification) {
                existingNotification.remove();
            }
            
            const notification = document.createElement('div');
            notification.className = 'new-message-notification';
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: #667eea;
                color: white;
                padding: 15px 20px;
                border-radius: 8px;
                box-shadow: 0 5px 15px rgba(0,0,0,0.3);
                z-index: 4000;
                max-width: 300px;
                animation: slideInRight 0.3s ease;
                cursor: pointer;
            `;
            
            const notificationContent = document.createElement('div');
            notificationContent.innerHTML = `
                <strong>${sender}</strong>
                <p style="margin: 5px 0 0 0; font-size: 14px;">${message}</p>
            `;
            
            notification.appendChild(notificationContent);
            document.body.appendChild(notification);
            
            // 点击通知滚动到消息区域
            notification.addEventListener('click', function() {
                document.getElementById('messages').scrollIntoView({ behavior: 'smooth' });
                this.remove();
                unreadCount = 0;
                document.title = originalTitle;
            });
            
            // 5秒后自动消失
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.style.animation = 'slideOutRight 0.3s ease';
                    setTimeout(() => {
                        notification.remove();
                    }, 300);
                }
            }, 5000);
        }
        
        // 更新页面标题
        function updatePageTitle() {
            if (unreadCount > 0) {
                document.title = `(${unreadCount}) ${originalTitle}`;
            } else {
                document.title = originalTitle;
            }
        }
        
        // 渲染消息元素
        function renderMessage(msg, highlightKeyword = '') {
            const is_own = <?php echo $is_logged_in ? 'true' : 'false'; ?> && msg.user_id == <?php echo $is_logged_in ? $_SESSION['user_id'] : 'null'; ?>;
            const display_name = msg.display_name || msg.username;
            
            const messageElement = document.createElement('div');
            messageElement.className = 'message ' + (is_own ? 'own' : '');
            messageElement.dataset.messageId = msg.id;
            messageElement.style.opacity = '0';
            messageElement.style.transform = 'translateY(20px)';
            messageElement.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
            
            let messageContent = '';
            if (msg.message_type === 'image') {
                messageContent = `
                    <div class="message-file">
                        <img src="${msg.file_path}" alt="图片" style="max-width: 300px; max-height: 200px; border-radius: 8px;">
                    </div>
                `;
            } else if (msg.message_type === 'video') {
                messageContent = `
                    <div class="message-file">
                        <video controls style="max-width: 300px; max-height: 200px; border-radius: 8px;">
                            <source src="${msg.file_path}" type="video/mp4">
                            您的浏览器不支持视频播放
                        </video>
                    </div>
                `;
            } else if (msg.message_type === 'file') {
                messageContent = `
                    <div class="message-file">
                        <a href="${msg.file_path}" download="${msg.file_name}">
                            📎 下载文件: ${msg.file_name}
                        </a>
                    </div>
                `;
            } else {
                // 高亮搜索关键词
                if (highlightKeyword) {
                    messageContent = msg.message.replace(new RegExp('(' + highlightKeyword + ')', 'gi'), '<mark style="background: yellow; padding: 2px;">$1</mark>');
                } else {
                    messageContent = msg.message;
                }
            }
            
            messageElement.innerHTML = `
                <div class="message-header">
                    <div class="message-user">
                        ${msg.avatar ? `<img src="${msg.avatar}" alt="头像" class="message-avatar">` : `
                            <div class="message-avatar" style="background: #ddd; display: flex; align-items: center; justify-content: center; color: #666; font-size: 12px;">
                                👤
                            </div>
                        `}

                    </div>
                    <span class="message-time">${msg.created_at}</span>
                </div>
                <div class="message-content">
                    ${messageContent}
                </div>
                ${is_own ? `
                <div class="message-actions">
                    <button class="btn-delete btn-shake" onclick="deleteMessage(${msg.id}, this)">撤回</button>
                </div>
                ` : ''}
            `;
            
            return messageElement;
        }
        
        // 获取通知消息文本
        function getNotificationMessage(msg) {
            if (msg.message_type === 'image') {
                return '[图片]';
            } else if (msg.message_type === 'video') {
                return '[视频]';
            } else if (msg.message_type === 'file') {
                return `[文件: ${msg.file_name}]`;
            } else {
                return msg.message.length > 20 ? msg.message.substring(0, 20) + '...' : msg.message;
            }
        }
        
        // 轮询新消息
        function checkForNewMessages() {
            // 添加防抖，避免频繁请求
            if (window.isCheckingMessages) return;
            window.isCheckingMessages = true;
            
            fetch('get_new_messages.php?last_id=' + lastMessageId)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.messages.length > 0) {
                        const messagesContainer = document.getElementById('messages');
                        const isScrolledToBottom = messagesContainer.scrollTop + messagesContainer.clientHeight >= messagesContainer.scrollHeight - 100;
                        
                        // 批量添加消息，减少DOM操作
                        const fragment = document.createDocumentFragment();
                        
                        // 添加新消息
                        data.messages.forEach(msg => {
                            const is_own = <?php echo $is_logged_in ? 'true' : 'false'; ?> && msg.user_id == <?php echo $is_logged_in ? $_SESSION['user_id'] : 'null'; ?>;
                            const display_name = msg.display_name || msg.username;
                            
                            // 渲染消息
                            const messageElement = renderMessage(msg);
                            fragment.appendChild(messageElement);
                            
                            // 触发动画
                            setTimeout(() => {
                                messageElement.style.opacity = '1';
                                messageElement.style.transform = 'translateY(0)';
                            }, 10);
                            
                            // 更新最后消息ID
                            lastMessageId = Math.max(lastMessageId, msg.id);
                            
                            // 如果不是自己的消息，显示通知
                            if (!is_own) {
                                unreadCount++;
                                updatePageTitle();
                                
                                // 检查是否在当前页面
                                if (document.hidden) {
                                    // 页面不可见，显示桌面通知
                                    showDesktopNotification(display_name, getNotificationMessage(msg));
                                } else if (!isScrolledToBottom) {
                                    // 页面可见但不在底部，显示页面通知
                                    showPageNotification(display_name, getNotificationMessage(msg));
                                }
                            }
                        });
                        
                        // 一次性添加所有消息
                        messagesContainer.appendChild(fragment);
                        
                        // 如果用户在底部，自动滚动
                        if (isScrolledToBottom) {
                            scrollToBottom();
                            unreadCount = 0;
                            updatePageTitle();
                        }
                    }
                })
                .catch(error => {
                    console.error('获取新消息失败:', error);
                })
                .finally(() => {
                    // 重置检查状态
                    window.isCheckingMessages = false;
                });
        }
        
        // 添加滚动事件监听，当用户滚动到消息区域底部时，重置未读计数
        document.getElementById('messages').addEventListener('scroll', function() {
            const messagesContainer = this;
            if (messagesContainer.scrollTop + messagesContainer.clientHeight >= messagesContainer.scrollHeight - 10) {
                unreadCount = 0;
                updatePageTitle();
            }
        });
        
        // 初始化通知权限
        checkNotificationPermission();
        
        // 每3秒检查一次新消息
        setInterval(checkForNewMessages, 3000);
        
        // 初始检查
        setTimeout(checkForNewMessages, 1000);
        
        // 表情符号功能
        const emojiBtn = document.getElementById('emojiBtn');
        const emojiPicker = document.getElementById('emojiPicker');
        
        if (emojiBtn && emojiPicker) {
            // 切换表情选择器显示/隐藏
            emojiBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                emojiPicker.style.display = emojiPicker.style.display === 'none' ? 'block' : 'none';
            });
            
            // 点击其他地方关闭表情选择器
            document.addEventListener('click', function(e) {
                if (!emojiBtn.contains(e.target) && !emojiPicker.contains(e.target)) {
                    emojiPicker.style.display = 'none';
                }
            });
        }
        
        // 插入表情符号
        function insertEmoji(emoji) {
            const messageInput = document.querySelector('textarea[name="message"]');
            if (messageInput) {
                const start = messageInput.selectionStart;
                const end = messageInput.selectionEnd;
                const text = messageInput.value;
                messageInput.value = text.substring(0, start) + emoji + text.substring(end);
                messageInput.focus();
                messageInput.setSelectionRange(start + emoji.length, start + emoji.length);
                // 关闭表情选择器
                if (emojiPicker) {
                    emojiPicker.style.display = 'none';
                }
            }
        }
        
        // AJAX发送消息
        document.getElementById('messageForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            if (!<?php echo $is_logged_in ? 'true' : 'false'; ?>) {
                location.href = 'login.php';
                return;
            }
            
            const messageInput = this.querySelector('textarea[name="message"]');
            const message = messageInput.value.trim();
            
            if (!message) {
                return;
            }
            
            const sendButton = document.getElementById('sendMessageBtn');
            const messageStatus = document.getElementById('messageStatus');
            
            // 显示加载状态
            sendButton.disabled = true;
            sendButton.textContent = '发送中...';
            
            // 发送AJAX请求
            fetch('send_message.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: 'message=' + encodeURIComponent(message)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // 清空输入框
                    messageInput.value = '';
                    
                    // 显示成功消息
                    messageStatus.textContent = '消息发送成功';
                    messageStatus.style.display = 'block';
                    messageStatus.style.background = '#d4edda';
                    messageStatus.style.color = '#155724';
                    
                    // 重新加载消息
                    window.location.reload();
                } else {
                    // 显示错误消息
                    messageStatus.textContent = '消息发送失败: ' + (data.error || '未知错误');
                    messageStatus.style.display = 'block';
                    messageStatus.style.background = '#f8d7da';
                    messageStatus.style.color = '#721c24';
                }
            })
            .catch(error => {
                // 显示错误消息
                messageStatus.textContent = '消息发送失败: ' + error.message;
                messageStatus.style.display = 'block';
                messageStatus.style.background = '#f8d7da';
                messageStatus.style.color = '#721c24';
            })
            .finally(() => {
                // 恢复按钮状态
                sendButton.disabled = false;
                sendButton.textContent = '发送';
                
                // 3秒后隐藏状态消息
                setTimeout(() => {
                    messageStatus.style.display = 'none';
                }, 3000);
            });
        });

    </script>
</body>
</html>