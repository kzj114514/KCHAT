<?php
header('Content-Type: application/json');
include 'config.php';

if (!$is_logged_in) {
    echo json_encode(['success' => false, 'error' => '未登录']);
    $perfLogger->log('notification_check_failed', ['reason' => 'not_logged_in']);
    exit();
}

$user_id = $_SESSION['user_id'];
$last_check = isset($_SESSION['last_message_check']) ? $_SESSION['last_message_check'] : date('Y-m-d H:i:s', time() - 300);
$_SESSION['last_message_check'] = date('Y-m-d H:i:s');

$perfLogger->startQuery('check_notifications');

// 使用复合索引优化查询
$stmt = $pdo->prepare("
    SELECT m.id, m.message, m.message_type, m.file_path, m.file_name, m.created_at, m.user_id,
           u.username, u.display_name, u.avatar
    FROM chat_messages m
    JOIN chat_users u ON m.user_id = u.id
    WHERE m.created_at > ? AND m.is_deleted = FALSE AND m.user_id != ?
    ORDER BY m.created_at DESC
    LIMIT 5
");
$stmt->execute([$last_check, $user_id]);
$messages = $stmt->fetchAll();

$perfLogger->endQuery('check_notifications');
$perfLogger->log('notification_check_completed', ['user_id' => $user_id, 'message_count' => count($messages)]);

echo json_encode([
    'success' => true,
    'messages' => $messages
]);
?>