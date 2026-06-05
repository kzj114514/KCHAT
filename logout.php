<?php
include 'config.php';

// 清除会话
session_destroy();

// 跳转到登录页面
header("Location: login.php");
exit();
?>