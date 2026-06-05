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

// 验证请求方法
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => '无效请求方法']);
    exit();
}

// 验证文件是否存在
if (!isset($_FILES['file']) || !isset($_POST['file_type'])) {
    echo json_encode(['success' => false, 'error' => '文件或文件类型未指定']);
    exit();
}

// 验证文件类型白名单
$allowed_file_types = ['image', 'video', 'file', 'avatar'];
$file_type = $_POST['file_type'];
if (!in_array($file_type, $allowed_file_types)) {
    echo json_encode(['success' => false, 'error' => '不支持的文件类型']);
    exit();
}

// 检查上传错误
$file = $_FILES['file'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    $error_messages = [
        UPLOAD_ERR_INI_SIZE => '文件超过php.ini限制',
        UPLOAD_ERR_FORM_SIZE => '文件超过表单限制',
        UPLOAD_ERR_PARTIAL => '文件只有部分上传',
        UPLOAD_ERR_NO_FILE => '没有文件被上传',
        UPLOAD_ERR_NO_TMP_DIR => '找不到临时文件夹',
        UPLOAD_ERR_CANT_WRITE => '文件写入失败',
        UPLOAD_ERR_EXTENSION => 'PHP扩展停止了文件上传'
    ];
    $error_msg = isset($error_messages[$file['error']]) ?? '未知上传错误';
    echo json_encode(['success' => false, 'error' => $error_msg]);
    exit();
}

// 文件大小安全检查（双重验证）
$max_sizes = [
    'image' => 5 * 1024 * 1024,     // 5MB
    'video' => 20 * 1024 * 1024,   // 20MB
    'file' => 10 * 1024 * 1024,   // 10MB
    'avatar' => 5 * 1024 * 1024     // 5MB
];
if ($file['size'] > $max_sizes[$file_type]) {
    echo json_encode(['success' => false, 'error' => '文件大小超出限制']);
    exit();
}

// 处理文件上传
$upload_result = handleFileUpload($file, $file_type);

if ($upload_result['success']) {
    // 对上传的图片进行安全检查（如果是图片）
    if (in_array($file_type, ['image', 'avatar'])) {
        $image_info = getimagesize($upload_result['file_path']);
        if ($image_info === false) {
            @unlink($upload_result['file_path']);
            echo json_encode(['success' => false, 'error' => '无效的图片文件']);
            exit();
        }
        
        // 验证图片类型
        $allowed_image_types = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
        if (!in_array($image_info[2], $allowed_image_types)) {
            @unlink($upload_result['file_path']);
            echo json_encode(['success' => false, 'error' => '不支持的图片格式']);
            exit();
        }
    }
    
    // 如果是头像上传，更新用户头像
    if ($file_type == 'avatar') {
        try {
            // 删除旧头像
            $stmt = $pdo->prepare("SELECT avatar FROM chat_users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch();
            
            if ($user['avatar'] && file_exists($user['avatar']) && is_file($user['avatar'])) {
                @unlink($user['avatar']);
            }
            
            // 更新数据库
            $stmt = $pdo->prepare("UPDATE chat_users SET avatar = ? WHERE id = ?");
            $stmt->execute([$upload_result['file_path'], $_SESSION['user_id']]);
            $_SESSION['avatar'] = $upload_result['file_path'];
            
            // 清除用户缓存
            clearUserCache($cache, $_SESSION['user_id']);
            
            echo json_encode([
                'success' => true, 
                'file_path' => $upload_result['file_path'],
                'message' => '头像上传成功'
            ]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'error' => '数据库更新失败']);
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
?>