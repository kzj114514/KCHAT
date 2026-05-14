<?php
session_start();

// 清除任何可能的输出缓冲
if (ob_get_level()) {
    ob_end_clean();
}

// 设置正确的header
header("Content-type: image/png");
header("Cache-Control: no-cache, must-revalidate");
header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
header("Pragma: no-cache");

// 创建图像
$width = 120;
$height = 40;
$image = imagecreate($width, $height);

// 设置颜色
$bg_color = imagecolorallocate($image, 255, 255, 255);
$text_color = imagecolorallocate($image, 0, 0, 0);
$line_color = imagecolorallocate($image, 200, 200, 200);
$pixel_color = imagecolorallocate($image, 150, 150, 150);

// 填充背景
imagefilledrectangle($image, 0, 0, $width, $height, $bg_color);

// 添加干扰线
for ($i = 0; $i < 5; $i++) {
    imageline($image, 0, rand() % $height, $width, rand() % $height, $line_color);
}

// 添加干扰点
for ($i = 0; $i < 100; $i++) {
    imagesetpixel($image, rand() % $width, rand() % $height, $pixel_color);
}

// 生成随机验证码
$chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz';
$captcha = '';
for ($i = 0; $i < 4; $i++) {
    $captcha .= $chars[rand(0, strlen($chars) - 1)];
}

// 存储验证码到session
if (isset($_GET['type']) && $_GET['type'] == 'login') {
    $_SESSION['login_captcha'] = $captcha;
} else {
    $_SESSION['captcha'] = $captcha;
}

// 添加文字 - 使用默认字体
$x = 10;
for ($i = 0; $i < strlen($captcha); $i++) {
    $char = $captcha[$i];
    $font_size = 5;
    $y = rand(15, 25);
    imagestring($image, $font_size, $x, $y, $char, $text_color);
    $x += 25;
}

// 输出图像
imagepng($image);
imagedestroy($image);
exit();
?>