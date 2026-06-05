<?php
include_once 'config.php';
include_once 'bottom_nav.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// 处理添加好友请求
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_friend'])) {
    $search_username = trim($_POST['search_username']);
    if (!empty($search_username)) {
        $stmt = $pdo->prepare("SELECT id, username, display_name, avatar FROM chat_users WHERE username = ? OR display_name = ?");
        $stmt->execute([$search_username, $search_username]);
        $target_user = $stmt->fetch();
        
        if ($target_user && $target_user['id'] != $user_id) {
            // 检查是否已经是好友
            $stmt = $pdo->prepare("SELECT id FROM friend_relations WHERE (user_id1 = ? AND user_id2 = ?) OR (user_id1 = ? AND user_id2 = ?)");
            $stmt->execute([$user_id, $target_user['id'], $target_user['id'], $user_id]);
            if ($stmt->fetch()) {
                $error = "已经是好友了";
            } else {
                // 检查是否已经发送过请求
                $stmt = $pdo->prepare("SELECT id FROM friend_requests WHERE from_user_id = ? AND to_user_id = ? AND status = 'pending'");
                $stmt->execute([$user_id, $target_user['id']]);
                if ($stmt->fetch()) {
                    $error = "好友请求已发送，等待对方接受";
                } else {
                    $stmt = $pdo->prepare("INSERT INTO friend_requests (from_user_id, to_user_id) VALUES (?, ?)");
                    $stmt->execute([$user_id, $target_user['id']]);
                    $success = "好友请求发送成功！";
                }
            }
        } elseif ($target_user && $target_user['id'] == $user_id) {
            $error = "不能添加自己为好友";
        } else {
            $error = "未找到该用户";
        }
    }
}

// 处理接受/拒绝好友请求
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $request_id = $_POST['request_id'];
    $stmt = $pdo->prepare("SELECT * FROM friend_requests WHERE id = ? AND to_user_id = ? AND status = 'pending'");
    $stmt->execute([$request_id, $user_id]);
    $request = $stmt->fetch();
    
    if ($request) {
        if ($_POST['action'] == 'accept') {
            // 更新请求状态
            $stmt = $pdo->prepare("UPDATE friend_requests SET status = 'accepted' WHERE id = ?");
            $stmt->execute([$request_id]);
            
            // 添加好友关系
            $stmt = $pdo->prepare("INSERT INTO friend_relations (user_id1, user_id2) VALUES (?, ?)");
            $stmt->execute([$request['from_user_id'], $user_id]);
            $success = "已接受好友请求";
        } elseif ($_POST['action'] == 'reject') {
            $stmt = $pdo->prepare("UPDATE friend_requests SET status = 'rejected' WHERE id = ?");
            $stmt->execute([$request_id]);
            $success = "已拒绝好友请求";
        }
    }
}

// 获取好友列表
$stmt = $pdo->prepare("
    SELECT u.id, u.username, u.display_name, u.avatar 
    FROM friend_relations fr
    JOIN chat_users u ON (fr.user_id1 = u.id OR fr.user_id2 = u.id)
    WHERE (fr.user_id1 = ? OR fr.user_id2 = ?) AND u.id != ?
    ORDER BY u.display_name ASC
");
$stmt->execute([$user_id, $user_id, $user_id]);
$friends = $stmt->fetchAll();

// 获取待处理的好友请求
$stmt = $pdo->prepare("
    SELECT fr.id, fr.from_user_id, u.username, u.display_name, u.avatar, fr.created_at
    FROM friend_requests fr
    JOIN chat_users u ON fr.from_user_id = u.id
    WHERE fr.to_user_id = ? AND fr.status = 'pending'
    ORDER BY fr.created_at DESC
");
$stmt->execute([$user_id]);
$pending_requests = $stmt->fetchAll();

// 获取我发送的请求
$stmt = $pdo->prepare("
    SELECT fr.id, fr.to_user_id, u.username, u.display_name, u.avatar, fr.created_at
    FROM friend_requests fr
    JOIN chat_users u ON fr.to_user_id = u.id
    WHERE fr.from_user_id = ? AND fr.status = 'pending'
    ORDER BY fr.created_at DESC
");
$stmt->execute([$user_id]);
$sent_requests = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>通讯录 - KCHAT</title>
    <link rel="icon" type="image/png" href="1024x1024.png">
    <link rel="stylesheet" href="styles.css">
    <?php include 'notification_component.php'; ?>
    <style>
        html, body {
            padding-bottom: 60px;
        }
        .page-header {
            position: sticky;
            top: 0;
        }
        .search-box {
            display: flex;
            gap: 10px;
            padding: 15px;
            border-bottom: 1px solid #e0e0e0;
        }
        .search-box input {
            flex: 1;
            padding: 12px 14px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            font-size: 14px;
        }
        .search-box input:focus {
            border-color: #444;
            outline: none;
        }
        .btn {
            padding: 10px 20px;
            border: 1px solid #444;
            border-radius: 4px;
            background: white;
            color: #444;
            cursor: pointer;
            font-weight: 500;
            font-size: 14px;
        }
        .btn:hover { background: #444; color: white; }
        
        .section-title {
            padding: 12px 15px;
            background: #fafafa;
            font-size: 14px;
            color: #888;
            font-weight: 500;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .user-item {
            display: flex;
            align-items: center;
            padding: 14px 15px;
            border-bottom: 1px solid #e0e0e0;
            transition: background 0.2s;
        }
        .user-item:hover { background: #fafafa; }
        .user-avatar {
            width: 48px;
            height: 48px;
            object-fit: cover;
            margin-right: 12px;
            border-radius: 4px;
            background: #f5f5f5;
        }
        .user-avatar-placeholder {
            width: 48px;
            height: 48px;
            background: #f5f5f5;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #666;
            font-size: 20px;
            margin-right: 12px;
            border-radius: 4px;
        }
        .user-info { flex: 1; }
        .user-name {
            font-weight: 600;
            color: #444;
            font-size: 15px;
        }
        .user-username {
            color: #888;
            font-size: 13px;
            margin-top: 4px;
        }
        .user-actions { display: flex; gap: 8px; }
        .user-actions .btn { padding: 6px 12px; font-size: 13px; }
        
        .alert {
            padding: 14px 15px;
            margin: 0;
            background: #fafafa;
            border-bottom: 1px solid #e0e0e0;
            color: #444;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 15px;
            color: #888;
        }
        .empty-state .icon { font-size: 48px; margin-bottom: 10px; }
        
        .request-time {
            font-size: 12px;
            color: #888;
            margin-top: 4px;
        }
    </style>
</head>
<body>
    <!-- 页面头部 -->
    <header class="page-header">
        <h1>通讯录</h1>
        <div class="header-actions"></div>
    </header>

    <?php if (isset($success)): ?>
        <div class="alert"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>
    <?php if (isset($error)): ?>
        <div class="alert"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <!-- 添加好友搜索框 -->
    <div class="search-box">
        <form method="POST" style="display: flex; gap: 10px; width: 100%;">
            <input type="text" name="search_username" placeholder="<?php echo t('search_username', '输入用户名或昵称搜索...'); ?>" required style="flex: 1;">
            <button type="submit" name="add_friend" class="btn"><?php echo t('search_add', '添加'); ?></button>
        </form>
    </div>

    <!-- 好友请求 -->
    <?php if (!empty($pending_requests)): ?>
        <div class="section-title"><?php echo t('friend_requests', '好友请求'); ?> (<?php echo count($pending_requests); ?>)</div>
        <?php foreach ($pending_requests as $req): ?>
            <div class="user-item">
                <?php if ($req['avatar']): ?>
                    <img src="<?php echo htmlspecialchars($req['avatar']); ?>" alt="头像" class="user-avatar">
                <?php else: ?>
                    <div class="user-avatar-placeholder">U</div>
                <?php endif; ?>
                <div class="user-info">
                    <div class="user-name"><?php echo htmlspecialchars($req['display_name'] ?: $req['username']); ?></div>
                    <div class="user-username">@<?php echo htmlspecialchars($req['username']); ?></div>
                    <div class="request-time"><?php echo $req['created_at']; ?></div>
                </div>
                <div class="user-actions">
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="request_id" value="<?php echo $req['id']; ?>">
                        <button type="submit" name="action" value="accept" class="btn" style="background: #444; color: white;">接受</button>
                    </form>
                    <form method="POST" style="display: inline;">
                        <input type="hidden" name="request_id" value="<?php echo $req['id']; ?>">
                        <button type="submit" name="action" value="reject" class="btn" style="border-color: #e0e0e0; color: #888;">拒绝</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <!-- 等待验证 -->
    <?php if (!empty($sent_requests)): ?>
        <div class="section-title"><?php echo t('waiting_verify', '等待验证'); ?></div>
        <?php foreach ($sent_requests as $req): ?>
            <div class="user-item">
                <?php if ($req['avatar']): ?>
                    <img src="<?php echo htmlspecialchars($req['avatar']); ?>" alt="头像" class="user-avatar">
                <?php else: ?>
                    <div class="user-avatar-placeholder">U</div>
                <?php endif; ?>
                <div class="user-info">
                    <div class="user-name"><?php echo htmlspecialchars($req['display_name'] ?: $req['username']); ?></div>
                    <div class="user-username">@<?php echo htmlspecialchars($req['username']); ?></div>
                    <div class="request-time">等待对方验证...</div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <!-- 好友列表 -->
    <div class="section-title"><?php echo t('my_friends', '我的好友'); ?> (<?php echo count($friends); ?>)</div>
    <?php if (empty($friends)): ?>
        <div class="empty-state">
            <p>还没有好友，快去添加吧！</p>
        </div>
    <?php else: ?>
        <?php foreach ($friends as $friend): ?>
            <a href="private_chat.php?user_id=<?php echo $friend['id']; ?>" class="user-item" style="text-decoration: none; color: inherit;">
                <?php if ($friend['avatar']): ?>
                    <img src="<?php echo htmlspecialchars($friend['avatar']); ?>" alt="头像" class="user-avatar">
                <?php else: ?>
                    <div class="user-avatar-placeholder">U</div>
                <?php endif; ?>
                <div class="user-info">
                    <div class="user-name"><?php echo htmlspecialchars($friend['display_name'] ?: $friend['username']); ?></div>
                    <div class="user-username">@<?php echo htmlspecialchars($friend['username']); ?></div>
                </div>
            </a>
        <?php endforeach; ?>
    <?php endif; ?>
    
    <?php echo get_bottom_nav('contacts'); ?>
</body>
</html>
