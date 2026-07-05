<?php
/**
 * KCHAT 安全与性能优化初始化文件
 * 在所有 PHP 文件的第一行引入此文件
 */

// 安全配置
define('SECURITY_ENABLED', true);
define('CSRF_TOKEN_NAME', 'kchat_csrf_token');

// 性能配置
define('OUTPUT_BUFFERING', true);
define('GZIP_ENABLED', true);

// 会话安全配置
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_secure', (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? '1' : '0');
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

// 错误报告配置 - 生产环境应关闭错误显示
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/logs/php_errors.log');

// 性能优化配置
ini_set('memory_limit', '256M');
ini_set('max_execution_time', '30');
ini_set('post_max_size', '10M');
ini_set('upload_max_filesize', '10M');
ini_set('realpath_cache_size', '4096k');
ini_set('realpath_cache_ttl', '120');

// 输出缓冲
if (OUTPUT_BUFFERING) {
    ob_start('ob_gzhandler');
}

// 安全头
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// CSRF 令牌生成
function generate_csrf_token() {
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

// CSRF 令牌验证
function validate_csrf_token($token) {
    return isset($_SESSION[CSRF_TOKEN_NAME]) && hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
}

// 安全的 HTML 输出
function h($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

// 清理输入
function clean_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

// 速率限制（使用APCu或文件缓存作为备选）
function rate_limit($action, $max_attempts = 5, $time_window = 60) {
    $key = 'rate_limit_' . $action . '_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    
    if (function_exists('apcu_fetch') && function_exists('apcu_store')) {
        $attempts = apcu_fetch($key);
        if ($attempts === false) {
            $attempts = 0;
        }
        $attempts++;
        apcu_store($key, $attempts, $time_window);
        return $attempts <= $max_attempts;
    }
    
    $cacheFile = __DIR__ . '/cache/' . md5($key) . '.rl';
    $current = time();
    $attempts = 0;
    
    if (file_exists($cacheFile)) {
        $data = @json_decode(file_get_contents($cacheFile), true);
        if ($data && isset($data['expires']) && $data['expires'] > $current) {
            $attempts = (int)($data['count'] ?? 0);
        }
    }
    
    $attempts++;
    $data = [
        'count' => $attempts,
        'expires' => $current + $time_window
    ];
    @file_put_contents($cacheFile, json_encode($data), LOCK_EX);
    
    return $attempts <= $max_attempts;
}

// 自动加载缓存和日志目录
$directories = [
    __DIR__ . '/cache',
    __DIR__ . '/logs'
];

foreach ($directories as $dir) {
    if (!file_exists($dir)) {
        mkdir($dir, 0755, true);
        // 创建 index.html 防止目录列表
        file_put_contents($dir . '/index.html', '');
    }
}
