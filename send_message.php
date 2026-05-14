<?php
include 'config.php';

// 检查用户是否登录
if (!$is_logged_in) {
    echo json_encode(['success' => false, 'error' => '请先登录']);
    exit();
}

// 处理发送消息
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['message'])) {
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
            
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            // 处理错误
            error_log("发送消息失败: " . $e->getMessage());
            echo json_encode(['success' => false, 'error' => '发送消息失败']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => '消息不能为空']);
    }
} else {
    echo json_encode(['success' => false, 'error' => '无效的请求']);
}
?>