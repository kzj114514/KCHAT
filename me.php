<?php
include_once 'config.php';
include_once 'bottom_nav.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['display_name'] ?? $_SESSION['username'];
$avatar = $_SESSION['avatar'] ?? null;

// 获取用户的统计信息
try {
    // 好友数量
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM friend_relations WHERE user_id1 = ? OR user_id2 = ?");
    $stmt->execute([$user_id, $user_id]);
    $friends_count = $stmt->fetch()['count'];
    
    // 群聊数量
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM group_members WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $groups_count = $stmt->fetch()['count'];
} catch (Exception $e) {
    $friends_count = 0;
    $groups_count = 0;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>我 - KCHAT</title>
    <link rel="icon" type="image/png" href="1024x1024.png">
    <link rel="stylesheet" href="styles.css">
    <?php include 'notification_component.php'; ?>
    <style>
        .profile-header {
            background: white;
            padding: 20px;
            display: flex;
            align-items: center;
            border-bottom: 1px solid #e0e0e0;
        }
        .profile-avatar {
            width: 70px;
            height: 70px;
            border-radius: 8px;
            background: #e0e0e0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #666;
            font-size: 28px;
            margin-right: 15px;
            object-fit: cover;
        }
        .profile-info {
            flex: 1;
        }
        .profile-name {
            font-size: 20px;
            font-weight: 600;
            color: #444;
            margin-bottom: 5px;
        }
        .profile-username {
            font-size: 14px;
            color: #888;
        }
        .profile-arrow {
            color: #ccc;
            font-size: 18px;
        }
        .menu-section {
            background: white;
            margin-top: 15px;
        }
        .menu-item {
            display: flex;
            align-items: center;
            padding: 16px 20px;
            border-bottom: 1px solid #f0f0f0;
            text-decoration: none;
            color: inherit;
        }
        .menu-item:last-child {
            border-bottom: none;
        }
        .menu-icon {
            width: 30px;
            height: 30px;
            background: #f0f0f0;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            border-radius: 4px;
            font-size: 14px;
            color: #444;
        }
        .menu-text {
            flex: 1;
            font-size: 15px;
            color: #444;
        }
        .menu-arrow {
            color: #ccc;
            font-size: 16px;
        }
        .stats-bar {
            display: flex;
            justify-content: space-around;
            padding: 20px;
            background: white;
            border-bottom: 1px solid #e0e0e0;
        }
        .stat-item {
            text-align: center;
        }
        .stat-number {
            font-size: 20px;
            font-weight: 600;
            color: #444;
        }
        .stat-label {
            font-size: 13px;
            color: #888;
            margin-top: 3px;
        }
        .logout-btn {
            margin: 20px;
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 15px;
            text-align: center;
            text-decoration: none;
            display: block;
            color: #444;
        }
    </style>
</head>
<body>
    <header class="page-header">
        <h1>我</h1>
        <div class="header-actions"></div>
    </header>

    <div class="profile-header">
        <div class="profile-avatar">
            <?php if ($avatar): ?>
                <img src="<?php echo htmlspecialchars($avatar); ?>" alt="头像" style="width:100%;height:100%;border-radius:8px;object-fit:cover;">
            <?php else: ?>
                U
            <?php endif; ?>
        </div>
        <div class="profile-info">
            <div class="profile-name"><?php echo htmlspecialchars($user_name); ?></div>
            <div class="profile-username">@<?php echo htmlspecialchars($_SESSION['username']); ?></div>
        </div>
        <div class="profile-arrow">&gt;</div>
    </div>

    <div class="stats-bar">
        <div class="stat-item">
            <div class="stat-number"><?php echo $friends_count; ?></div>
            <div class="stat-label"><?php echo t('friends', '好友'); ?></div>
        </div>
        <div class="stat-item">
            <div class="stat-number"><?php echo $groups_count; ?></div>
            <div class="stat-label"><?php echo t('groups', '群聊'); ?></div>
        </div>
    </div>

    <div class="menu-section">
        <a href="settings.php" class="menu-item">
            <div class="menu-icon">S</div>
            <div class="menu-text"><?php echo t('settings', '设置'); ?></div>
            <div class="menu-arrow">›</div>
        </a>
        <a href="groups.php" class="menu-item">
            <div class="menu-icon">G</div>
            <div class="menu-text"><?php echo t('my_groups', '我的群聊'); ?></div>
            <div class="menu-arrow">›</div>
        </a>
    </div>
    
    <?php if ($_SESSION['is_admin']): ?>
    <div class="menu-section" style="margin-top:15px;">
        <a href="admin.php" class="menu-item">
            <div class="menu-icon">A</div>
            <div class="menu-text"><?php echo t('admin_backend', '管理后台'); ?></div>
            <div class="menu-arrow">›</div>
        </a>
    </div>
    <?php endif; ?>
    
    <a href="logout.php" class="logout-btn"><?php echo t('logout', '退出登录'); ?></a>

    <?php echo get_bottom_nav('me'); ?>
</body>
</html>