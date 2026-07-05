<?php
// 首先引入安全初始化文件
require_once __DIR__ . '/security_init.php';

// 引入语言系统
require_once __DIR__ . '/i18n.php';

// 加载环境配置
if (file_exists(__DIR__ . '/env.php')) {
    require_once __DIR__ . '/env.php';
}

// 设置会话过期时间（10年）
ini_set('session.gc_maxlifetime', 3650 * 24 * 60 * 60);
if (!defined('SESSION_STARTED')) {
    session_set_cookie_params([
        'lifetime' => 3650 * 24 * 60 * 60,
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on'
    ]);
    session_start();
    define('SESSION_STARTED', true);
}

// 数据库配置 - 优先使用环境配置
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DB_USER') ?: 'chat_cubestudio_');
define('DB_PASS', getenv('DB_PASS') ?: 'JQmsf3Ae7re1PGT3');
define('DB_NAME', getenv('DB_NAME') ?: 'chat_cubestudio_');

// 性能配置
define('PERFORMANCE_LOGGING', true);
define('CACHE_ENABLED', true);
define('CACHE_TTL_SETTINGS', 3600);
define('CACHE_TTL_USER', 60);
define('CACHE_TTL_MESSAGES', 5);

// 文件上传配置
define('UPLOAD_PATH', 'uploads/');
define('MAX_IMAGE_SIZE', 5 * 1024 * 1024); // 5MB
define('MAX_VIDEO_SIZE', 20 * 1024 * 1024); // 20MB
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif', 'webp']);
define('ALLOWED_VIDEO_TYPES', ['mp4', 'webm', 'avi', 'mov', 'mkv']);
define('ALLOWED_FILE_TYPES', ['txt', 'pdf', 'doc', 'docx', 'zip', 'rar', '7z']);

// 包含性能工具类
require_once __DIR__ . '/Cache.php';
require_once __DIR__ . '/PerformanceLogger.php';

// 初始化性能日志和缓存
$perfLogger = new PerformanceLogger('logs/performance.log', PERFORMANCE_LOGGING);
$cache = new Cache('cache/', 300);

// 创建数据库连接
try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
} catch(PDOException $e) {
    die("数据库连接失败: " . $e->getMessage());
}



// 获取网站设置（带缓存）
function getSetting($pdo, $cache, $key) {
    static $settings = null;
    if ($settings === null) {
        $cacheKey = 'settings_all';
        $settings = $cache->get($cacheKey);
        if ($settings === null) {
            global $perfLogger;
            $perfLogger->startQuery('get_settings');
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM chat_settings");
            $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            $perfLogger->endQuery('get_settings');
            $cache->set($cacheKey, $settings, CACHE_TTL_SETTINGS);
        }
    }
    return isset($settings[$key]) ? $settings[$key] : null;
}

// 获取单个用户信息（带缓存）
function getUserById($pdo, $cache, $user_id) {
    $cacheKey = 'user_' . $user_id;
    $user = $cache->get($cacheKey);
    if ($user === null) {
        global $perfLogger;
        $perfLogger->startQuery('get_user_by_id');
        $stmt = $pdo->prepare("SELECT id, username, display_name, avatar, is_admin, is_banned, created_at FROM chat_users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        $perfLogger->endQuery('get_user_by_id');
        if ($user) {
            $cache->set($cacheKey, $user, CACHE_TTL_USER);
        }
    }
    return $user;
}

// 清除用户缓存
function clearUserCache($cache, $user_id) {
    $cache->delete('user_' . $user_id);
    $cache->delete('session_user_' . $user_id);
}

// 检查用户是否被封禁
function checkBanStatus($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT is_banned FROM chat_users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    return $user && $user['is_banned'];
}

// 解析消息中的文件标记
function parseMessageFile($message) {
    $result = [
        'message_type' => 'text',
        'file_path' => null,
        'file_name' => null,
        'display_text' => $message
    ];
    
    if (preg_match('/\[图片:(.+?)\]/', $message, $matches)) {
        $result['message_type'] = 'image';
        $result['file_path'] = $matches[1];
        $result['file_name'] = basename($matches[1]);
        $result['display_text'] = '[图片]';
    } elseif (preg_match('/\[视频:(.+?)\]/', $message, $matches)) {
        $result['message_type'] = 'video';
        $result['file_path'] = $matches[1];
        $result['file_name'] = basename($matches[1]);
        $result['display_text'] = '[视频]';
    } elseif (preg_match('/\[文件:(.+?):(.+?)\]/', $message, $matches)) {
        $result['message_type'] = 'file';
        $result['file_name'] = $matches[1];
        $result['file_path'] = $matches[2];
        $result['display_text'] = '[文件: ' . $matches[1] . ']';
    }
    
    return $result;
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
    
    // 检查是否是上传的文件
    if (!is_uploaded_file($file_tmp)) {
        return ['success' => false, 'error' => '非法的文件上传'];
    }
    
    // 获取文件扩展名
    $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
    
    // MIME类型映射
    $mime_map = [
        'image' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        'video' => ['video/mp4', 'video/webm', 'video/avi', 'video/quicktime', 'video/x-matroska'],
    ];
    
    // 根据文件类型检查
    switch ($type) {
        case 'image':
            if (!in_array($file_ext, ALLOWED_IMAGE_TYPES)) {
                return ['success' => false, 'error' => '不支持图片格式: ' . $file_ext . '，支持格式: ' . implode(', ', ALLOWED_IMAGE_TYPES)];
            }
            if ($file_size > MAX_IMAGE_SIZE) {
                return ['success' => false, 'error' => '图片大小不能超过5MB'];
            }
            // 验证图片内容
            $image_info = getimagesize($file_tmp);
            if ($image_info === false) {
                return ['success' => false, 'error' => '无效的图片文件'];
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
            // 禁止上传危险文件类型
            $dangerous_ext = ['php', 'php5', 'php7', 'phtml', 'html', 'htm', 'js', 'exe', 'sh', 'bash', 'sql'];
            if (in_array($file_ext, $dangerous_ext)) {
                return ['success' => false, 'error' => '不支持的文件类型'];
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
            // 验证图片内容
            $image_info = getimagesize($file_tmp);
            if ($image_info === false) {
                return ['success' => false, 'error' => '无效的图片文件'];
            }
            $upload_dir = UPLOAD_PATH . 'avatars/';
            break;
            
        default:
            return ['success' => false, 'error' => '未知文件类型'];
    }
    
    // 创建上传目录
    if (!file_exists($upload_dir)) {
        if (!mkdir($upload_dir, 0755, true)) {
            return ['success' => false, 'error' => '创建上传目录失败'];
        }
    }
    
    // 生成唯一文件名
    $new_file_name = uniqid() . '_' . time() . '.' . $file_ext;
    $destination = $upload_dir . $new_file_name;
    
    // 移动文件
    if (move_uploaded_file($file_tmp, $destination)) {
        // 设置安全的文件权限
        chmod($destination, 0644);
        return ['success' => true, 'file_path' => $destination, 'file_name' => $file_name];
    } else {
        return ['success' => false, 'error' => '文件保存失败'];
    }
}

// 创建上传目录
if (!file_exists(UPLOAD_PATH)) {
    mkdir(UPLOAD_PATH, 0755, true);
    mkdir(UPLOAD_PATH . 'images/', 0755, true);
    mkdir(UPLOAD_PATH . 'videos/', 0755, true);
    mkdir(UPLOAD_PATH . 'files/', 0755, true);
    mkdir(UPLOAD_PATH . 'avatars/', 0755, true);
    
    // 创建index.html防止目录列表
    $dirs = [UPLOAD_PATH, UPLOAD_PATH . 'images/', UPLOAD_PATH . 'videos/', UPLOAD_PATH . 'files/', UPLOAD_PATH . 'avatars/'];
    foreach ($dirs as $dir) {
        file_put_contents($dir . 'index.html', '');
    }
}

// 检查用户登录状态
$is_logged_in = isset($_SESSION['user_id']);
if ($is_logged_in) {
    // 使用缓存的用户信息，只在缓存过期或不存在时查询数据库
    $user_cache_key = 'session_user_' . $_SESSION['user_id'];
    $cached_user = $cache->get($user_cache_key);
    
    if ($cached_user === null) {
        $stmt = $pdo->prepare("SELECT username, display_name, avatar, is_admin, is_banned FROM chat_users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        if ($user) {
            $_SESSION['username'] = $user['username'];
            $_SESSION['display_name'] = $user['display_name'];
            $_SESSION['avatar'] = $user['avatar'];
            $_SESSION['is_admin'] = $user['is_admin'];
            
            if ($user['is_banned']) {
                session_destroy();
                header("Location: login.php?error=账号已被封禁");
                exit();
            }
            
            $cache->set($user_cache_key, $user, CACHE_TTL_USER);
        } else {
            session_destroy();
            header("Location: login.php");
            exit();
        }
    } else {
        if ($cached_user['is_banned']) {
            session_destroy();
            header("Location: login.php?error=账号已被封禁");
            exit();
        }
    }
}
?>