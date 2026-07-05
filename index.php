<?php
include_once 'config.php';
include_once 'bottom_nav.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// 获取好友列表及其最新消息（优化：使用LEFT JOIN和GROUP BY替代子查询）
$perfLogger->startQuery('get_friends_with_last_message');
$stmt = $pdo->prepare("
    SELECT 
        u.id, 
        u.username, 
        u.display_name, 
        u.avatar,
        pm_last.message as last_message,
        pm_last.created_at as last_message_time,
        COUNT(pm_unread.id) as unread_count
    FROM friend_relations fr
    JOIN chat_users u ON (fr.user_id1 = u.id OR fr.user_id2 = u.id)
    LEFT JOIN private_messages pm_last ON pm_last.id = (
        SELECT pm.id FROM private_messages pm
        WHERE ((pm.from_user_id = u.id AND pm.to_user_id = ?) OR (pm.from_user_id = ? AND pm.to_user_id = u.id))
        AND pm.is_deleted = FALSE
        ORDER BY pm.created_at DESC LIMIT 1
    )
    LEFT JOIN private_messages pm_unread 
        ON pm_unread.from_user_id = u.id 
        AND pm_unread.to_user_id = ? 
        AND pm_unread.is_deleted = FALSE 
        AND pm_unread.is_read = FALSE
    WHERE (fr.user_id1 = ? OR fr.user_id2 = ?) AND u.id != ?
    GROUP BY u.id
    ORDER BY pm_last.created_at DESC
");
$stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id, $user_id]);
$friends = $stmt->fetchAll();
$perfLogger->endQuery('get_friends_with_last_message');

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
$perfLogger->startQuery('get_user_groups');
$stmt = $pdo->prepare("
    SELECT 
        g.id, g.name, g.avatar, gm.role,
        gm_last.message as last_message,
        gm_last.created_at as last_message_time,
        u_last.display_name as last_sender,
        COUNT(gm_msg.id) as message_count
    FROM chat_groups g
    JOIN group_members gm ON g.id = gm.group_id
    LEFT JOIN group_messages gm_last ON gm_last.id = (
        SELECT id FROM group_messages 
        WHERE group_id = g.id AND is_deleted = FALSE 
        ORDER BY created_at DESC LIMIT 1
    )
    LEFT JOIN chat_users u_last ON gm_last.user_id = u_last.id
    LEFT JOIN group_messages gm_msg ON gm_msg.group_id = g.id AND gm_msg.is_deleted = FALSE
    WHERE gm.user_id = ? AND g.is_disbanded = FALSE
    GROUP BY g.id
    ORDER BY gm_last.created_at DESC
");
$stmt->execute([$user_id]);
$my_groups = $stmt->fetchAll();
$perfLogger->endQuery('get_user_groups');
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
