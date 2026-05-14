<?php
// 在 session_start() 之前设置会话参数
ini_set('session.gc_maxlifetime', 30 * 24 * 60 * 60);
session_set_cookie_params(30 * 24 * 60 * 60);

// 现在启动会话
session_start();

// 数据库配置
define('DB_HOST', 'localhost');
define('DB_USER', 'chat_cubestudio_');
define('DB_PASS', 'JQmsf3Ae7re1PGT3');
define('DB_NAME', 'chat_cubestudio_');

// 文件上传配置
define('UPLOAD_PATH', 'uploads/');
define('MAX_IMAGE_SIZE', 5 * 1024 * 1024); // 5MB
define('MAX_VIDEO_SIZE', 20 * 1024 * 1024); // 20MB
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif', 'webp']);
define('ALLOWED_VIDEO_TYPES', ['mp4', 'webm', 'avi', 'mov', 'mkv']);
define('ALLOWED_FILE_TYPES', ['txt', 'pdf', 'doc', 'docx', 'zip', 'rar', '7z']);

// 创建数据库连接
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("数据库连接失败: " . $e->getMessage());
}

// 创建新的数据库表
try {
    // 好友关系表
    $pdo->exec("CREATE TABLE IF NOT EXISTS friends (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        friend_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_friendship (user_id, friend_id),
        FOREIGN KEY (user_id) REFERENCES chat_users(id) ON DELETE CASCADE,
        FOREIGN KEY (friend_id) REFERENCES chat_users(id) ON DELETE CASCADE
    )");

    // 好友申请表
    $pdo->exec("CREATE TABLE IF NOT EXISTS friend_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        from_user_id INT NOT NULL,
        to_user_id INT NOT NULL,
        status ENUM('pending', 'accepted', 'rejected') DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_request (from_user_id, to_user_id),
        FOREIGN KEY (from_user_id) REFERENCES chat_users(id) ON DELETE CASCADE,
        FOREIGN KEY (to_user_id) REFERENCES chat_users(id) ON DELETE CASCADE
    )");

    // 群组表
    $pdo->exec("CREATE TABLE IF NOT EXISTS chat_groups (
        id INT AUTO_INCREMENT PRIMARY KEY,
        group_name VARCHAR(100) NOT NULL,
        group_code VARCHAR(20) UNIQUE NOT NULL,
        creator_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (creator_id) REFERENCES chat_users(id) ON DELETE CASCADE
    )");

    // 群成员表
    $pdo->exec("CREATE TABLE IF NOT EXISTS group_members (
        id INT AUTO_INCREMENT PRIMARY KEY,
        group_id INT NOT NULL,
        user_id INT NOT NULL,
        joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        is_admin BOOLEAN DEFAULT FALSE,
        UNIQUE KEY unique_member (group_id, user_id),
        FOREIGN KEY (group_id) REFERENCES chat_groups(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES chat_users(id) ON DELETE CASCADE
    )");

    // 私聊消息表
    $pdo->exec("CREATE TABLE IF NOT EXISTS private_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        from_user_id INT NOT NULL,
        to_user_id INT NOT NULL,
        message TEXT NOT NULL,
        message_type ENUM('text', 'image', 'video', 'file') DEFAULT 'text',
        file_path VARCHAR(255),
        file_name VARCHAR(255),
        is_read BOOLEAN DEFAULT FALSE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (from_user_id) REFERENCES chat_users(id) ON DELETE CASCADE,
        FOREIGN KEY (to_user_id) REFERENCES chat_users(id) ON DELETE CASCADE
    )");

    // 群聊消息表
    $pdo->exec("CREATE TABLE IF NOT EXISTS group_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        group_id INT NOT NULL,
        user_id INT NOT NULL,
        message TEXT NOT NULL,
        message_type ENUM('text', 'image', 'video', 'file') DEFAULT 'text',
        file_path VARCHAR(255),
        file_name VARCHAR(255),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (group_id) REFERENCES chat_groups(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES chat_users(id) ON DELETE CASCADE
    )");
} catch(PDOException $e) {
    error_log("创建表失败: " . $e->getMessage());
}

// 自动登录检查（通过cookie）
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_token'])) {
    $token = $_COOKIE['remember_token'];
    try {
        // 确保user_tokens表存在
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token VARCHAR(64) NOT NULL,
            expires DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        $stmt = $pdo->prepare("SELECT u.* FROM chat_users u JOIN user_tokens ut ON u.id = ut.user_id WHERE ut.token = ? AND ut.expires > NOW()");
        $stmt->execute([$token]);
        $user = $stmt->fetch();
        
        if ($user && !$user['is_banned']) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['display_name'] = $user['display_name'];
            $_SESSION['avatar'] = $user['avatar'];
            $_SESSION['is_admin'] = $user['is_admin'];
        }
    } catch (PDOException $e) {
        // 忽略错误，继续正常流程
    }
}

// 获取网站设置
function getSetting($pdo, $key) {
    static $settings = null;
    if ($settings === null) {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM chat_settings");
        $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return isset($settings[$key]) ? $settings[$key] : null;
}

// 检查用户是否被封禁
function checkBanStatus($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT is_banned FROM chat_users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    return $user && $user['is_banned'];
}

// 文件上传函数
function handleFileUpload($file, $type) {
    $file_name = $file['name'];
    $file_tmp = $file['tmp_name'];
    $file_size = $file['size'];
    $file_error = $file['error'];
    
    // 检查上传错误
    if ($file_error !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => '文件上传错误: ' . $file_error];
    }
    
    // 获取文件扩展名
    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    
    // 根据文件类型检查
    switch ($type) {
        case 'image':
            if (!in_array($file_ext, ALLOWED_IMAGE_TYPES)) {
                return ['success' => false, 'error' => '不支持图片格式: ' . $file_ext . '，支持格式: ' . implode(', ', ALLOWED_IMAGE_TYPES)];
            }
            if ($file_size > MAX_IMAGE_SIZE) {
                return ['success' => false, 'error' => '图片大小不能超过5MB'];
            }
            $upload_dir = UPLOAD_PATH . 'images/';
            break;
            
        case 'video':
            if (!in_array($file_ext, ALLOWED_VIDEO_TYPES)) {
                return ['success' => false, 'error' => '不支持视频格式: ' . $file_ext . '，支持格式: ' . implode(', ', ALLOWED_VIDEO_TYPES)];
            }
            if ($file_size > MAX_VIDEO_SIZE) {
                return ['success' => false, 'error' => '视频大小不能超过20MB'];
            }
            $upload_dir = UPLOAD_PATH . 'videos/';
            break;
            
        case 'file':
            if ($file_size > MAX_FILE_SIZE) {
                return ['success' => false, 'error' => '文件大小不能超过10MB'];
            }
            $upload_dir = UPLOAD_PATH . 'files/';
            break;
            
        case 'avatar':
            if (!in_array($file_ext, ALLOWED_IMAGE_TYPES)) {
                return ['success' => false, 'error' => '不支持头像格式: ' . $file_ext . '，支持格式: ' . implode(', ', ALLOWED_IMAGE_TYPES)];
            }
            if ($file_size > MAX_IMAGE_SIZE) {
                return ['success' => false, 'error' => '头像大小不能超过5MB'];
            }
            $upload_dir = UPLOAD_PATH . 'avatars/';
            break;
            
        default:
            return ['success' => false, 'error' => '未知文件类型'];
    }
    
    // 创建上传目录
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    // 生成唯一文件名
    $new_file_name = uniqid() . '_' . time() . '.' . $file_ext;
    $destination = $upload_dir . $new_file_name;
    
    // 移动文件
    if (move_uploaded_file($file_tmp, $destination)) {
        return ['success' => true, 'file_path' => $destination, 'file_name' => $file_name];
    } else {
        return ['success' => false, 'error' => '文件保存失败'];
    }
}

// 创建上传目录
if (!file_exists(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0777, true);
    mkdir(UPLOAD_PATH . 'images/', 0777, true);
    mkdir(UPLOAD_PATH . 'videos/', 0777, true);
    mkdir(UPLOAD_PATH . 'files/', 0777, true);
    mkdir(UPLOAD_PATH . 'avatars/', 0777, true);
}

// 检查用户登录状态
$is_logged_in = isset($_SESSION['user_id']);
if ($is_logged_in) {
    // 更新会话中的用户信息
    $stmt = $pdo->prepare("SELECT username, display_name, avatar, is_admin, is_banned FROM chat_users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    
    if ($user) {
        $_SESSION['username'] = $user['username'];
        $_SESSION['display_name'] = $user['display_name'];
        $_SESSION['avatar'] = $user['avatar'];
        $_SESSION['is_admin'] = $user['is_admin'];
        
        // 检查用户是否被封禁
        if ($user['is_banned']) {
            session_destroy();
            setcookie('remember_token', '', time() - 3600, '/');
            header("Location: login.php?error=账号已被封禁");
            exit();
        }
    } else {
        // 用户不存在，清除会话
        session_destroy();
        setcookie('remember_token', '', time() - 3600, '/');
        header("Location: login.php");
        exit();
    }
}
?>