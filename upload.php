<?php
include 'config.php';

// 检查是否登录
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => '未登录']);
    exit();
}

// 检查用户是否被封禁
if (checkBanStatus($pdo, $_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => '账号已被封禁']);
    exit();
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_FILES['file']) && isset($_POST['file_type'])) {
        $file_type = $_POST['file_type'];
        $upload_result = handleFileUpload($_FILES['file'], $file_type);
        
        if ($upload_result['success']) {
            // 如果是头像上传，更新用户头像
            if ($file_type == 'avatar') {
                try {
                    // 删除旧头像
                    $stmt = $pdo->prepare("SELECT avatar FROM chat_users WHERE id = ?");
                    $stmt->execute([$_SESSION['user_id']]);
                    $user = $stmt->fetch();
                    
                    if ($user['avatar'] && file_exists($user['avatar'])) {
                        unlink($user['avatar']);
                    }
                    
                    // 更新数据库
                    $stmt = $pdo->prepare("UPDATE chat_users SET avatar = ? WHERE id = ?");
                    $stmt->execute([$upload_result['file_path'], $_SESSION['user_id']]);
                    $_SESSION['avatar'] = $upload_result['file_path'];
                    
                    echo json_encode([
                        'success' => true, 
                        'file_path' => $upload_result['file_path'],
                        'message' => '头像上传成功'
                    ]);
                } catch (PDOException $e) {
                    echo json_encode(['success' => false, 'error' => '数据库更新失败: ' . $e->getMessage()]);
                }
            } else {
                // 其他文件类型，返回文件路径供消息发送使用
                echo json_encode([
                    'success' => true, 
                    'file_path' => $upload_result['file_path'],
                    'file_name' => $upload_result['file_name']
                ]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => $upload_result['error']]);
        }
    } else {
        echo json_encode(['success' => false, 'error' => '文件或文件类型未指定']);
    }
} else {
    echo json_encode(['success' => false, 'error' => '无效请求']);
}
?>