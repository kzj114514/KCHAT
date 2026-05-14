<?php
include 'config.php';

// 清除会话
session_destroy();

// 清除记住我的cookie
if (isset($_COOKIE['remember_token'])) {
    // 从数据库删除token
    try {
        $stmt = $pdo->prepare("DELETE FROM user_tokens WHERE token = ?");
        $stmt->execute([$_COOKIE['remember_token']]);
    } catch (PDOException $e) {
        // 忽略错误
    }
    setcookie('remember_token', '', time() - 3600, '/');
}

// 跳转到登录页面
header("Location: login.php");
exit();
?>