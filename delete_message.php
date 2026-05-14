<?php
include 'config.php';

header('Content-Type: application/json');

// 检查是否登录
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => '未登录']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['message_id'])) {
    $message_id = intval($_POST['message_id']);
    
    try {
        // 检查消息是否属于当前用户
        $stmt = $pdo->prepare("SELECT user_id FROM chat_messages WHERE id = ?");
        $stmt->execute([$message_id]);
        $message = $stmt->fetch();
        
        if (!$message) {
            echo json_encode(['success' => false, 'error' => '消息不存在']);
        } elseif ($message['user_id'] != $_SESSION['user_id']) {
            echo json_encode(['success' => false, 'error' => '只能撤回自己的消息']);
        } else {
            // 标记消息为已删除
            $stmt = $pdo->prepare("UPDATE chat_messages SET is_deleted = TRUE WHERE id = ?");
            $stmt->execute([$message_id]);
            echo json_encode(['success' => true]);
        }
    } catch(PDOException $e) {
        echo json_encode(['success' => false, 'error' => '数据库错误: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => '无效请求']);
}
?>