<?php
include 'config.php';

$last_id = isset($_GET['last_id']) ? (int)$_GET['last_id'] : 0;

if ($last_id > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT m.*, u.username, u.display_name, u.avatar, u.is_admin
            FROM chat_messages m 
            JOIN chat_users u ON m.user_id = u.id 
            WHERE m.is_deleted = FALSE AND m.id > ?
            ORDER BY m.created_at ASC
        ");
        $stmt->execute([$last_id]);
        $messages = $stmt->fetchAll();
        
        // 转换消息数据，确保所有字段都存在
        $formatted_messages = [];
        foreach ($messages as $msg) {
            $formatted_messages[] = [
                'id' => $msg['id'],
                'user_id' => $msg['user_id'],
                'message' => $msg['message'],
                'message_type' => $msg['message_type'],
                'file_path' => $msg['file_path'],
                'file_name' => $msg['file_name'],
                'created_at' => $msg['created_at'],
                'username' => $msg['username'],
                'display_name' => $msg['display_name'],
                'avatar' => $msg['avatar'],
                'is_admin' => $msg['is_admin']
            ];
        }
        
        echo json_encode([
            'success' => true,
            'messages' => $formatted_messages
        ]);
    } catch (PDOException $e) {
        echo json_encode([
            'success' => false,
            'error' => '数据库错误: ' . $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'success' => true,
        'messages' => []
    ]);
}
?>