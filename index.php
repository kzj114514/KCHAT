<?php
include_once 'config.php';
include_once 'bottom_nav.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// 获取所有好友
$stmt = $pdo->prepare("
    SELECT 
        u.id, 
        u.username, 
        u.display_name, 
        u.avatar,
        (SELECT pm.message FROM private_messages pm 
         WHERE ((pm.from_user_id = u.id AND pm.to_user_id = ?) OR (pm.from_user_id = ? AND pm.to_user_id = u.id))
         AND pm.is_deleted = FALSE
         ORDER BY pm.created_at DESC LIMIT 1) as last_message,
        (SELECT pm.created_at FROM private_messages pm 
         WHERE ((pm.from_user_id = u.id AND pm.to_user_id = ?) OR (pm.from_user_id = ? AND pm.to_user_id = u.id))
         AND pm.is_deleted = FALSE
         ORDER BY pm.created_at DESC LIMIT 1) as last_message_time,
        (SELECT COUNT(*) FROM private_messages pm 
         WHERE pm.from_user_id = u.id AND pm.to_user_id = ? AND pm.is_deleted = FALSE AND pm.is_read = FALSE) as unread_count
    FROM friend_relations fr
    JOIN chat_users u ON (fr.user_id1 = u.id OR fr.user_id2 = u.id)
    WHERE (fr.user_id1 = ? OR fr.user_id2 = ?) AND u.id != ?
    ORDER BY last_message_time DESC
");
$stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id]);
$friends = $stmt->fetchAll();

// 把总群也加在会话列表里（可选）
$has_total_group = true;
$total_group_unread = 0;

// 获取总群的最新消息（用于显示）
$stmt = $pdo->prepare("
    SELECT m.message, m.created_at, u.display_name, u.username
    FROM chat_messages m
    JOIN chat_users u ON m.user_id = u.id
    WHERE m.is_deleted = FALSE
    ORDER BY m.created_at DESC
    LIMIT 1
");
$stmt->execute();
$total_group_last = $stmt->fetch();

// 获取用户所在的群聊列表（排除已解散的群聊）
$stmt = $pdo->prepare("
    SELECT 
        g.id, g.name, g.avatar, gm.role,
        (SELECT COUNT(*) FROM group_messages gm WHERE gm.group_id = g.id AND gm.is_deleted = FALSE) as message_count,
        (SELECT gm.message FROM group_messages gm WHERE gm.group_id = g.id AND gm.is_deleted = FALSE ORDER BY gm.created_at DESC LIMIT 1) as last_message,
        (SELECT gm.created_at FROM group_messages gm WHERE gm.group_id = g.id AND gm.is_deleted = FALSE ORDER BY gm.created_at DESC LIMIT 1) as last_message_time,
        (SELECT u.display_name FROM group_messages gm JOIN chat_users u ON gm.user_id = u.id WHERE gm.group_id = g.id AND gm.is_deleted = FALSE ORDER BY gm.created_at DESC LIMIT 1) as last_sender
    FROM chat_groups g
    JOIN group_members gm ON g.id = gm.group_id
    WHERE gm.user_id = ? AND g.is_disbanded = FALSE
    ORDER BY last_message_time DESC
");
$stmt->execute([$user_id]);
$my_groups = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KCHAT</title>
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
    </style>
</head>
<body>
    <header class="page-header">
        <h1>KCHAT</h1>
        <div class="header-actions">
            <?php if ($_SESSION['is_admin']): ?>
                <a href="admin.php" class="header-btn">管理</a>
            <?php endif; ?>
        </div>
    </header>

    <div class="conversation-list">
        <!-- 总群会话 -->
        <a href="chat.php" class="conversation-item">
            <div class="conversation-avatar">
                G
            </div>
            <div class="conversation-info">
                <div class="conversation-name"><?php echo t('total_chat', '总群'); ?></div>
                <div class="conversation-preview">
                    <?php if ($total_group_last): ?>
                        <?php echo htmlspecialchars($total_group_last['display_name'] ?: $total_group_last['username']); ?>: <?php echo htmlspecialchars(mb_substr($total_group_last['message'], 0, 30)); ?>
                    <?php else: ?>
                        暂无消息
                    <?php endif; ?>
                </div>
            </div>
            <div class="conversation-meta">
                <?php if ($total_group_last): ?>
                    <div class="conversation-time">
                        <?php echo date('H:i', strtotime($total_group_last['created_at'])); ?>
                    </div>
                <?php endif; ?>
            </div>
        </a>

        <!-- 我的群聊会话列表 -->
        <?php foreach ($my_groups as $group): ?>
            <a href="group_chat.php?group_id=<?php echo $group['id']; ?>" class="conversation-item">
                <div class="conversation-avatar">
                    <?php if ($group['avatar']): ?>
                        <img src="<?php echo htmlspecialchars($group['avatar']); ?>" alt="群头像">
                    <?php else: ?>
                        G
                    <?php endif; ?>
                </div>
                <div class="conversation-info">
                    <div class="conversation-name">
                        <?php echo htmlspecialchars($group['name']); ?>
                        <?php if ($group['role'] == 'owner'): ?>
                            <span style="font-size:12px;color:#888;margin-left:5px;">(群主)</span>
                        <?php elseif ($group['role'] == 'admin'): ?>
                            <span style="font-size:12px;color:#888;margin-left:5px;">(管理员)</span>
                        <?php endif; ?>
                    </div>
                    <div class="conversation-preview">
                        <?php if ($group['last_message']): ?>
                            <?php if ($group['last_sender']): ?>
                                <?php echo htmlspecialchars($group['last_sender']); ?>: 
                            <?php endif; ?>
                            <?php echo htmlspecialchars(mb_substr($group['last_message'], 0, 35)); ?>
                        <?php else: ?>
                            暂无消息
                        <?php endif; ?>
                    </div>
                </div>
                <div class="conversation-meta">
                    <?php if ($group['last_message_time']): ?>
                        <div class="conversation-time">
                            <?php echo date('H:i', strtotime($group['last_message_time'])); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </a>
        <?php endforeach; ?>

        <!-- 好友会话列表 -->
        <?php if (empty($friends)): ?>
            <div class="empty-state">
                <div class="empty-state-text">暂无好友会话</div>
                <div style="margin-top: 15px;">
                    <a href="contacts.php" class="btn"><?php echo t('add_friend', '去添加好友'); ?></a>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($friends as $friend): ?>
                <a href="private_chat.php?user_id=<?php echo $friend['id']; ?>" class="conversation-item">
                    <div class="conversation-avatar">
                        <?php if ($friend['avatar']): ?>
                            <img src="<?php echo htmlspecialchars($friend['avatar']); ?>" alt="头像">
                        <?php else: ?>
                            U
                        <?php endif; ?>
                    </div>
                    <div class="conversation-info">
                        <div class="conversation-name">
                            <?php echo htmlspecialchars($friend['display_name'] ?: $friend['username']); ?>
                        </div>
                        <div class="conversation-preview">
                            <?php if ($friend['last_message']): ?>
                                <?php echo htmlspecialchars(mb_substr($friend['last_message'], 0, 35)); ?>
                            <?php else: ?>
                                暂无消息
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="conversation-meta">
                        <?php if ($friend['last_message_time']): ?>
                            <div class="conversation-time">
                                <?php echo date('H:i', strtotime($friend['last_message_time'])); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($friend['unread_count'] > 0): ?>
                            <div class="unread-badge">
                                <?php echo $friend['unread_count']; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php echo get_bottom_nav('index'); ?>
</body>
</html>
