<?php
include_once 'config.php';
include_once 'bottom_nav.php';

// 检查是否登录且是管理员
if (!isset($_SESSION['user_id']) || !$_SESSION['is_admin']) {
    header("Location: login.php");
    exit();
}

// 处理各种管理操作
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'ban_user':
                if (isset($_POST['user_id'])) {
                    $stmt = $pdo->prepare("UPDATE chat_users SET is_banned = 1 WHERE id = ?");
                    $stmt->execute([$_POST['user_id']]);
                    $message = "用户封禁成功";
                }
                break;
                
            case 'unban_user':
                if (isset($_POST['user_id'])) {
                    $stmt = $pdo->prepare("UPDATE chat_users SET is_banned = 0 WHERE id = ?");
                    $stmt->execute([$_POST['user_id']]);
                    $message = "用户解封成功";
                }
                break;
                
            case 'update_display_name':
                if (isset($_POST['user_id']) && isset($_POST['display_name'])) {
                    $stmt = $pdo->prepare("UPDATE chat_users SET display_name = ? WHERE id = ?");
                    $stmt->execute([$_POST['display_name'], $_POST['user_id']]);
                    $message = "显示名称更新成功";
                }
                break;
                
            case 'add_announcement':
                if (isset($_POST['title']) && isset($_POST['content'])) {
                    $stmt = $pdo->prepare("INSERT INTO chat_announcements (title, content, created_by) VALUES (?, ?, ?)");
                    $stmt->execute([$_POST['title'], $_POST['content'], $_SESSION['user_id']]);
                    $message = "公告发布成功";
                }
                break;
                
            case 'delete_announcement':
                if (isset($_POST['announcement_id'])) {
                    $stmt = $pdo->prepare("UPDATE chat_announcements SET is_active = 0 WHERE id = ?");
                    $stmt->execute([$_POST['announcement_id']]);
                    $message = "公告删除成功";
                }
                break;
                
            case 'delete_message':
                if (isset($_POST['message_id'])) {
                    $stmt = $pdo->prepare("UPDATE chat_messages SET is_deleted = 1 WHERE id = ?");
                    $stmt->execute([$_POST['message_id']]);
                    $message = "消息删除成功";
                }
                break;
                
            case 'create_user':
                if (isset($_POST['new_username']) && isset($_POST['new_password']) && isset($_POST['user_role'])) {
                    $username = trim($_POST['new_username']);
                    $password = $_POST['new_password'];
                    $is_admin = ($_POST['user_role'] == 'admin') ? 1 : 0;
                    
                    // 检查用户名是否已存在
                    $check_stmt = $pdo->prepare("SELECT id FROM chat_users WHERE username = ?");
                    $check_stmt->execute([$username]);
                    
                    if ($check_stmt->rowCount() > 0) {
                        $error = "用户名已存在";
                    } else {
                        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("INSERT INTO chat_users (username, password, display_name, is_admin) VALUES (?, ?, ?, ?)");
                        $stmt->execute([$username, $hashed_password, $username, $is_admin]);
                        $message = "用户创建成功";
                    }
                }
                break;
                
            case 'change_password':
                if (isset($_POST['current_password']) && isset($_POST['new_password']) && isset($_POST['confirm_password'])) {
                    $current_password = $_POST['current_password'];
                    $new_password = $_POST['new_password'];
                    $confirm_password = $_POST['confirm_password'];
                    
                    // 验证当前密码
                    $stmt = $pdo->prepare("SELECT password FROM chat_users WHERE id = ?");
                    $stmt->execute([$_SESSION['user_id']]);
                    $user = $stmt->fetch();
                    
                    if ($user && password_verify($current_password, $user['password'])) {
                        if ($new_password === $confirm_password) {
                            if (strlen($new_password) >= 6) {
                                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                                $stmt = $pdo->prepare("UPDATE chat_users SET password = ? WHERE id = ?");
                                $stmt->execute([$hashed_password, $_SESSION['user_id']]);
                                $message = "密码修改成功";
                            } else {
                                $error = "新密码至少需要6个字符";
                            }
                        } else {
                            $error = "新密码和确认密码不一致";
                        }
                    } else {
                        $error = "当前密码错误";
                    }
                }
                break;
                
            case 'update_rules':
                if (isset($_POST['chat_rules'])) {
                    $stmt = $pdo->prepare("UPDATE chat_settings SET setting_value = ? WHERE setting_key = 'chat_rules'");
                    $stmt->execute([$_POST['chat_rules']]);
                    $message = "规则更新成功";
                }
                break;
                
            case 'update_background':
                if (isset($_POST['background_color'])) {
                    $stmt = $pdo->prepare("UPDATE chat_settings SET setting_value = ? WHERE setting_key = 'background_color'");
                    $stmt->execute([$_POST['background_color']]);
                    $message = "背景颜色更新成功";
                }
                if (isset($_FILES['background_image']) && $_FILES['background_image']['error'] == UPLOAD_ERR_OK) {
                    $upload_result = handleFileUpload($_FILES['background_image'], 'image');
                    if ($upload_result['success']) {
                        $stmt = $pdo->prepare("UPDATE chat_settings SET setting_value = ? WHERE setting_key = 'background_image'");
                        $stmt->execute([$upload_result['file_path']]);
                        $message = "背景图片更新成功";
                    } else {
                        $error = $upload_result['error'];
                    }
                }
                break;
                
            case 'update_welcome_message':
                if (isset($_POST['welcome_message'])) {
                    $stmt = $pdo->prepare("UPDATE chat_settings SET setting_value = ? WHERE setting_key = 'welcome_message'");
                    $stmt->execute([$_POST['welcome_message']]);
                    $message = "欢迎消息更新成功";
                }
                break;
        }
    }
}

// 分页设置
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 20;
$offset = ($page - 1) * $per_page;

// 获取所有用户（分页）
$total_users = $pdo->query("SELECT COUNT(*) FROM chat_users")->fetchColumn();
$total_pages = ceil($total_users / $per_page);

$users_stmt = $pdo->prepare("
    SELECT id, username, display_name, avatar, is_admin, is_banned, created_at, registration_ip 
    FROM chat_users 
    ORDER BY created_at DESC 
    LIMIT ? OFFSET ?
");
$users_stmt->bindValue(1, $per_page, PDO::PARAM_INT);
$users_stmt->bindValue(2, $offset, PDO::PARAM_INT);
$users_stmt->execute();
$users = $users_stmt->fetchAll();

// 获取所有公告
$announcements_stmt = $pdo->query("SELECT a.*, u.display_name FROM chat_announcements a JOIN chat_users u ON a.created_by = u.id WHERE a.is_active = 1 ORDER BY a.created_at DESC");
$announcements = $announcements_stmt->fetchAll();

// 获取所有消息（分页）
$messages_page = isset($_GET['messages_page']) ? max(1, intval($_GET['messages_page'])) : 1;
$messages_per_page = 15;
$messages_offset = ($messages_page - 1) * $messages_per_page;

$total_messages = $pdo->query("SELECT COUNT(*) FROM chat_messages WHERE is_deleted = FALSE")->fetchColumn();
$total_messages_pages = ceil($total_messages / $messages_per_page);

$messages_stmt = $pdo->prepare("
    SELECT m.*, u.username, u.display_name, u.avatar, u.is_admin
    FROM chat_messages m 
    JOIN chat_users u ON m.user_id = u.id 
    WHERE m.is_deleted = FALSE 
    ORDER BY m.created_at DESC 
    LIMIT ? OFFSET ?
");
$messages_stmt->bindValue(1, $messages_per_page, PDO::PARAM_INT);
$messages_stmt->bindValue(2, $messages_offset, PDO::PARAM_INT);
$messages_stmt->execute();
$messages = $messages_stmt->fetchAll();

// 获取当前设置
$chat_rules = getSetting($pdo, 'chat_rules');
$background_color = getSetting($pdo, 'background_color');
$background_image = getSetting($pdo, 'background_image');
$welcome_message = getSetting($pdo, 'welcome_message');

// 获取统计数据
$total_messages_count = $pdo->query("SELECT COUNT(*) FROM chat_messages WHERE is_deleted = FALSE")->fetchColumn();
$total_announcements_count = $pdo->query("SELECT COUNT(*) FROM chat_announcements WHERE is_active = 1")->fetchColumn();
$banned_users_count = $pdo->query("SELECT COUNT(*) FROM chat_users WHERE is_banned = 1")->fetchColumn();
$admin_users_count = $pdo->query("SELECT COUNT(*) FROM chat_users WHERE is_admin = 1")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理员后台 - KCHAT</title>
    <link rel="icon" type="image/png" href="1024x1024.png">
    <link rel="stylesheet" href="styles.css">
    <?php include 'notification_component.php'; ?>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            background: #f5f5f5;
            min-height: 100vh;
            padding-bottom: 80px;
        }
        .admin-container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            overflow: hidden;
        }
        .admin-header {
            background: #444;
            color: white;
            padding: 20px;
            text-align: center;
        }
        .admin-nav {
            background: #666;
            padding: 15px;
        }
        .admin-nav ul {
            list-style: none;
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
        }
        .admin-nav li {
            margin: 5px 10px;
        }
        .admin-nav a {
            color: white;
            text-decoration: none;
            padding: 10px 15px;
            border: 1px solid transparent;
            transition: all 0.2s;
            font-size: 14px;
            white-space: nowrap;
        }
        .admin-nav a:hover, .admin-nav a.active {
            background: #444;
            border-color: #444;
        }
        .admin-content {
            padding: 20px;
            min-height: 500px;
        }
        .section {
            display: none;
            margin-bottom: 30px;
        }
        .section.active {
            display: block;
        }
        h2 { 
            margin-bottom: 20px; 
            color: #444;
            border-bottom: 1px solid #e0e0e0;
            padding-bottom: 10px;
            font-size: 1.5rem;
            font-weight: 600;
        }
        h3 {
            margin: 20px 0 15px;
            color: #444;
            font-size: 1.2rem;
            font-weight: 600;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            font-size: 14px;
        }
        th, td {
            padding: 10px 12px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
            word-break: break-word;
        }
        th {
            background: #fafafa;
            font-weight: 600;
            color: #444;
        }
        tr:hover {
            background: #fafafa;
        }
        .form-group { 
            margin-bottom: 15px; 
        }
        label { 
            display: block; 
            margin-bottom: 6px; 
            color: #666;
            font-weight: 500;
            font-size: 14px;
        }
        input[type="text"], 
        input[type="password"],
        input[type="color"],
        textarea,
        select { 
            width: 100%; 
            padding: 10px 12px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            font-size: 14px;
            transition: all 0.2s;
        }
        textarea {
            min-height: 120px;
            resize: vertical;
        }
        input[type="text"]:focus, 
        textarea:focus,
        select:focus {
            border-color: #444;
            outline: none;
        }
        button { 
            background: white;
            color: #444; 
            padding: 10px 18px;
            border: 1px solid #444;
            border-radius: 4px;
            cursor: pointer; 
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s;
            margin-right: 8px;
            margin-bottom: 8px;
        }
        button:hover {
            background: #444;
            color: white;
        }
        .btn-danger {
            background: white;
            color: #444;
            border-color: #444;
        }
        .btn-danger:hover {
            background: #444;
            color: white;
        }
        .btn-success {
            background: white;
            color: #444;
            border-color: #444;
        }
        .btn-success:hover {
            background: #444;
            color: white;
        }
        .btn-warning {
            background: white;
            color: #444;
            border-color: #444;
        }
        .btn-warning:hover {
            background: #444;
            color: white;
        }
        .message { 
            padding: 14px;
            margin-bottom: 15px;
            border-left: 3px solid #444;
            font-size: 14px;
            background: #fafafa;
            color: #444;
        }
        .success {
            background: #fafafa;
            border-color: #444;
            color: #444;
        }
        .error {
            background: #fafafa;
            border-color: #444;
            color: #444;
        }
        .user-avatar {
            width: 35px;
            height: 35px;
            object-fit: cover;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .message-avatar {
            width: 25px;
            height: 25px;
            object-fit: cover;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .badge {
            display: inline-block;
            padding: 3px 6px;
            font-size: 11px;
            font-weight: 500;
            margin-left: 3px;
            background: #f5f5f5;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            color: #666;
        }
        .badge-admin {
            background: #f5f5f5;
            color: #666;
            border-color: #e0e0e0;
        }
        .badge-banned {
            background: #f5f5f5;
            color: #666;
            border-color: #e0e0e0;
        }
        .badge-message {
            background: #f5f5f5;
            color: #666;
            border-color: #e0e0e0;
        }
        .background-preview {
            width: 150px;
            height: 90px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            margin-top: 8px;
            background-size: cover;
            background-position: center;
        }
        .sakura {
            position: fixed;
            top: -10px;
            width: 10px;
            height: 10px;
            background-color: #ccc;
            pointer-events: none;
            animation: fall linear forwards;
            z-index: 1000;
        }
        @keyframes fall {
            to {
                transform: translateY(100vh) rotate(360deg);
                opacity: 0;
            }
        }
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        .stat-card {
            background: white;
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            text-align: center;
        }
        .stat-number {
            font-size: 1.5em;
            font-weight: 600;
            color: #444;
            margin-bottom: 8px;
        }
        .stat-label {
            color: #888;
            font-size: 0.8em;
        }
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-top: 20px;
            gap: 10px;
            flex-wrap: wrap;
        }
        .pagination a, .pagination span {
            padding: 8px 12px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            text-decoration: none;
            color: #444;
            font-size: 14px;
            transition: all 0.2s;
        }
        .pagination a:hover {
            background: #444;
            color: white;
            border-color: #444;
        }
        .pagination .current {
            background: #444;
            color: white;
            border-color: #444;
        }
        .mobile-optimized {
            overflow-x: auto;
        }
        .message-content {
            max-width: 300px;
            word-wrap: break-word;
        }
        .action-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
        }
        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 15px;
        }
        .form-col {
            flex: 1;
            min-width: 200px;
        }
        
        /* 手机端优化 */
        @media (max-width: 768px) {
            body { padding: 10px; }
            .admin-nav ul { flex-direction: column; }
            .admin-nav li { margin: 3px 0; }
            .admin-nav a { display: block; text-align: center; }
            .admin-content { padding: 15px; }
            table { font-size: 12px; }
            th, td { padding: 8px 6px; }
            h2 { font-size: 1.3rem; }
            h3 { font-size: 1.1rem; }
            .stats-cards { grid-template-columns: repeat(2, 1fr); }
            .form-row { flex-direction: column; }
            .form-col { min-width: 100%; }
            button { padding: 8px 12px; font-size: 12px; }
        }
        
        @media (max-width: 480px) {
            .stats-cards { grid-template-columns: 1fr; }
            table { font-size: 11px; }
            th, td { padding: 6px 4px; }
            .pagination { gap: 5px; }
            .pagination a, .pagination span { padding: 6px 8px; font-size: 12px; }
        }
    </style>
</head>
<body>
    <!-- 页面头部 -->
    <header class="page-header">
        <div style="display: flex; align-items: center; gap: 10px;">
            <a href="index.php" style="color: white; text-decoration: none; font-size: 20px;">←</a>
            <h1 style="font-size: 18px; margin: 0;">管理员后台</h1>
        </div>
        <div class="header-actions"></div>
    </header>

    <div class="admin-container">
        <div class="admin-nav">
            <ul>
                <li><a href="#dashboard" class="nav-link active">仪表盘</a></li>
                <li><a href="#users" class="nav-link">用户管理</a></li>
                <li><a href="#messages" class="nav-link">消息管理</a></li>
                <li><a href="#announcements" class="nav-link">公告管理</a></li>
                <li><a href="#settings" class="nav-link">系统设置</a></li>
                <li><a href="cleanup_users.php">删除用户</a></li>
            </ul>
        </div>
        
        <div class="admin-content">
            <?php if (isset($message)): ?>
                <div class="message success"><?php echo $message; ?></div>
            <?php endif; ?>
            <?php if (isset($error)): ?>
                <div class="message error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- 仪表盘 -->
            <div id="dashboard" class="section active">
                <h2>系统概览</h2>
                
                <div class="stats-cards">
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $total_users; ?></div>
                        <div class="stat-label">总用户数</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $total_messages_count; ?></div>
                        <div class="stat-label">总消息数</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $total_announcements_count; ?></div>
                        <div class="stat-label">活跃公告</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $banned_users_count; ?></div>
                        <div class="stat-label">封禁用户</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $admin_users_count; ?></div>
                        <div class="stat-label">管理员</div>
                    </div>
                </div>
                
                <h3>最近用户</h3>
                <div class="mobile-optimized">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>用户名</th>
                                <th>显示名称</th>
                                <th>注册时间</th>
                                <th>状态</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $recent_users = $pdo->query("SELECT id, username, display_name, created_at, is_banned FROM chat_users ORDER BY created_at DESC LIMIT 5")->fetchAll();
                            foreach ($recent_users as $user): 
                            ?>
                            <tr>
                                <td><?php echo $user['id']; ?></td>
                                <td><?php echo htmlspecialchars($user['username']); ?></td>
                                <td><?php echo htmlspecialchars($user['display_name'] ?: $user['username']); ?></td>
                                <td><?php echo date('m-d H:i', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <?php if ($user['is_banned']): ?>
                                        <span class="badge badge-banned">已封禁</span>
                                    <?php else: ?>
                                        <span style="color: #27ae60;">正常</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- 用户管理 -->
            <div id="users" class="section">
                <h2>用户管理</h2>
                
                <h3>创建新用户</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="create_user">
                    <div class="form-row">
                        <div class="form-col">
                            <label>用户名:</label>
                            <input type="text" name="new_username" required minlength="3" maxlength="20">
                        </div>
                        <div class="form-col">
                            <label>密码:</label>
                            <input type="password" name="new_password" required minlength="6">
                        </div>
                        <div class="form-col">
                            <label>用户角色:</label>
                            <select name="user_role" required>
                                <option value="user">普通用户</option>
                                <option value="admin">管理员</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn-success btn-shake">创建用户</button>
                </form>
                
                <h3>用户列表</h3>
                <div class="mobile-optimized">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>头像</th>
                                <th>用户名</th>
                                <th>显示名称</th>
                                <th>状态</th>
                                <th>注册时间</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?php echo $user['id']; ?></td>
                                <td>
                                    <?php if ($user['avatar']): ?>
                                        <img src="<?php echo $user['avatar']; ?>" alt="头像" class="user-avatar">
                                    <?php else: ?>
                                        <div class="user-avatar" style="background: #ddd; display: flex; align-items: center; justify-content: center; color: #666; font-size: 12px;">
                                            ？
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($user['username']); ?></td>
                                <td>
                                    <form method="POST" style="display: flex; align-items: center; flex-wrap: wrap;">
                                        <input type="hidden" name="action" value="update_display_name">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                        <input type="text" name="display_name" value="<?php echo htmlspecialchars($user['display_name'] ?: $user['username']); ?>" style="margin-right: 8px; min-width: 100px;">
                                        <button type="submit" class="btn-shake" style="margin-top: 5px;">更新</button>
                                    </form>
                                </td>
                                <td>
                                    <?php if ($user['is_admin']): ?>
                                        <span class="badge badge-admin">管理员</span>
                                    <?php endif; ?>
                                    <?php if ($user['is_banned']): ?>
                                        <span class="badge badge-banned">已封禁</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('m-d H:i', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <?php if (!$user['is_admin']): ?>
                                            <?php if ($user['is_banned']): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="action" value="unban_user">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                    <button type="submit" class="btn-success btn-shake">解封</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="action" value="ban_user">
                                                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                    <button type="submit" class="btn-danger btn-shake">封禁</button>
                                                </form>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="color: #999; font-size: 12px;">系统管理员</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- 用户分页 -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page - 1; ?>">上一页</a>
                    <?php endif; ?>
                    
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <?php if ($i == $page): ?>
                            <span class="current"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?php echo $page + 1; ?>">下一页</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- 消息管理 -->
            <div id="messages" class="section">
                <h2>消息管理</h2>
                
                <div class="mobile-optimized">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>用户</th>
                                <th>消息内容</th>
                                <th>类型</th>
                                <th>时间</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($messages as $msg): ?>
                            <tr>
                                <td><?php echo $msg['id']; ?></td>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 5px;">
                                        <?php if ($msg['avatar']): ?>
                                            <img src="<?php echo $msg['avatar']; ?>" alt="头像" class="message-avatar">
                                        <?php else: ?>
                                            <div class="message-avatar" style="background: #e0e0e0; display: flex; align-items: center; justify-content: center; color: #666; font-size: 10px;">
                                                U
                                            </div>
                                        <?php endif; ?>
                                        <span class="<?php echo $msg['is_admin'] ? 'badge badge-admin' : ''; ?>">
                                            <?php echo htmlspecialchars($msg['display_name'] ?: $msg['username']); ?>
                                        </span>
                                    </div>
                                </td>
                                <td class="message-content">
                                    <?php 
                                    if ($msg['message_type'] == 'image') {
                                        echo '[图片] ' . htmlspecialchars(basename($msg['file_path']));
                                    } elseif ($msg['message_type'] == 'video') {
                                        echo '[视频] ' . htmlspecialchars(basename($msg['file_path']));
                                    } elseif ($msg['message_type'] == 'file') {
                                        echo '[文件] ' . htmlspecialchars($msg['file_name']);
                                    } else {
                                        echo htmlspecialchars($msg['message']);
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php if ($msg['message_type'] != 'text'): ?>
                                        <span class="badge badge-message"><?php echo $msg['message_type']; ?></span>
                                    <?php else: ?>
                                        <span>文本</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('m-d H:i', strtotime($msg['created_at'])); ?></td>
                                <td>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="delete_message">
                                        <input type="hidden" name="message_id" value="<?php echo $msg['id']; ?>">
                                        <button type="submit" class="btn-danger btn-shake" onclick="return confirm('确定要删除这条消息吗？')">删除</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- 消息分页 -->
                <?php if ($total_messages_pages > 1): ?>
                <div class="pagination">
                    <?php if ($messages_page > 1): ?>
                        <a href="?messages_page=<?php echo $messages_page - 1; ?>">上一页</a>
                    <?php endif; ?>
                    
                    <?php for ($i = 1; $i <= $total_messages_pages; $i++): ?>
                        <?php if ($i == $messages_page): ?>
                            <span class="current"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="?messages_page=<?php echo $i; ?>"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if ($messages_page < $total_messages_pages): ?>
                        <a href="?messages_page=<?php echo $messages_page + 1; ?>">下一页</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- 公告管理 -->
            <div id="announcements" class="section">
                <h2>公告管理</h2>
                
                <h3>发布新公告</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="add_announcement">
                    <div class="form-group">
                        <label>公告标题:</label>
                        <input type="text" name="title" required>
                    </div>
                    <div class="form-group">
                        <label>公告内容:</label>
                        <textarea name="content" required></textarea>
                    </div>
                    <button type="submit" class="btn-success btn-shake">发布公告</button>
                </form>
                
                <h3>现有公告</h3>
                <div class="mobile-optimized">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>标题</th>
                                <th>内容</th>
                                <th>发布者</th>
                                <th>发布时间</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($announcements as $announcement): ?>
                            <tr>
                                <td><?php echo $announcement['id']; ?></td>
                                <td><?php echo htmlspecialchars($announcement['title']); ?></td>
                                <td class="message-content"><?php echo htmlspecialchars($announcement['content']); ?></td>
                                <td><?php echo htmlspecialchars($announcement['display_name']); ?></td>
                                <td><?php echo date('m-d H:i', strtotime($announcement['created_at'])); ?></td>
                                <td>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="delete_announcement">
                                        <input type="hidden" name="announcement_id" value="<?php echo $announcement['id']; ?>">
                                        <button type="submit" class="btn-danger btn-shake">删除</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- 系统设置 -->
            <div id="settings" class="section">
                <h2>系统设置</h2>
                
                <h3>修改密码</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="change_password">
                    <div class="form-row">
                        <div class="form-col">
                            <label>当前密码:</label>
                            <input type="password" name="current_password" required>
                        </div>
                        <div class="form-col">
                            <label>新密码:</label>
                            <input type="password" name="new_password" required minlength="6">
                        </div>
                        <div class="form-col">
                            <label>确认新密码:</label>
                            <input type="password" name="confirm_password" required>
                        </div>
                    </div>
                    <button type="submit" class="btn-warning btn-shake">修改密码</button>
                </form>
                
                <h3>欢迎消息</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="update_welcome_message">
                    <div class="form-group">
                        <label>欢迎消息:</label>
                        <textarea name="welcome_message" required><?php echo htmlspecialchars($welcome_message); ?></textarea>
                    </div>
                    <button type="submit" class="btn-success btn-shake">更新欢迎消息</button>
                </form>
                
                <h3>聊天室规则</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="update_rules">
                    <div class="form-group">
                        <label>规则内容:</label>
                        <textarea name="chat_rules" required><?php echo htmlspecialchars($chat_rules); ?></textarea>
                    </div>
                    <button type="submit" class="btn-success btn-shake">更新规则</button>
                </form>
                
                <h3>背景设置</h3>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_background">
                    <div class="form-row">
                        <div class="form-col">
                            <label>背景颜色:</label>
                            <input type="color" name="background_color" value="<?php echo htmlspecialchars($background_color); ?>">
                        </div>
                        <div class="form-col">
                            <label>背景图片:</label>
                            <input type="file" name="background_image" accept="image/*">
                            <?php if ($background_image): ?>
                                <div class="background-preview" style="background-image: url('<?php echo $background_image; ?>')"></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <button type="submit" class="btn-success btn-shake">更新背景</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        // 导航切换
        document.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                
                // 移除所有active类
                document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
                document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
                
                // 添加active类
                this.classList.add('active');
                const targetId = this.getAttribute('href').substring(1);
                document.getElementById(targetId).classList.add('active');
                
                // 更新URL哈希（可选）
                window.location.hash = this.getAttribute('href');
            });
        });
        
        // 处理URL哈希（页面刷新时保持当前标签页）
        window.addEventListener('load', function() {
            const hash = window.location.hash;
            if (hash) {
                const targetLink = document.querySelector(`.nav-link[href="${hash}"]`);
                if (targetLink) {
                    targetLink.click();
                }
            }
        });
        
        // 樱花飘落效果
        function createSakura() {
            const sakura = document.createElement('div');
            sakura.classList.add('sakura');
            sakura.style.left = Math.random() * 100 + 'vw';
            sakura.style.animationDuration = Math.random() * 3 + 2 + 's';
            sakura.style.opacity = Math.random();
            document.body.appendChild(sakura);
            setTimeout(() => {
                sakura.remove();
            }, 5000);
        }
        
        // 每隔一段时间创建一个樱花
        setInterval(createSakura, 300);
        
        // 按钮点击特效
        document.querySelectorAll('.btn-shake').forEach(button => {
            button.addEventListener('click', function() {
                createSakura();
                createSakura();
                createSakura();
            });
        });
        
        // 表单提交确认
        document.querySelectorAll('form').forEach(form => {
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn && !submitBtn.hasAttribute('data-confirmed')) {
                submitBtn.addEventListener('click', function(e) {
                    if (this.classList.contains('btn-danger')) {
                        if (!confirm('确定要执行此操作吗？此操作不可撤销。')) {
                            e.preventDefault();
                        }
                    }
                });
            }
        });
        
        // 自动隐藏消息提示
        setTimeout(() => {
            const messages = document.querySelectorAll('.message');
            messages.forEach(msg => {
                msg.style.opacity = '0';
                setTimeout(() => {
                    msg.remove();
                }, 1000);
            });
        }, 5000);
    </script>
    
    <?php echo get_bottom_nav('me'); ?>
</body>
</html>