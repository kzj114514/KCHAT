<?php
include_once 'config.php';

// 如果已经登录，直接跳转到聊天室
if (isset($_SESSION['user_id'])) {
    header("Location: chat.php");
    exit();
}

// 注册保护系统

// 获取客户端IP
$ip = $_SERVER['REMOTE_ADDR'];

// 频率限制：同一IP每小时最多注册5次
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM chat_users WHERE created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $stmt->execute();
    $hourly_registrations = $stmt->fetch()['count'];

    if ($hourly_registrations >= 5) {
        die("
            <!DOCTYPE html>
            <html>
            <head>
                <title>注册限制</title>
                <style>
                    body { font-family: Arial, sans-serif; text-align: center; padding: 50px; background: #f8f9fa; }
                    .error-box { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); max-width: 500px; margin: 0 auto; }
                </style>
            </head>
            <body>
                <div class='error-box'>
                    <h2 style='color: #e74c3c;'>注册过于频繁</h2>
                    <p>您的IP地址在1小时内注册次数过多，请1小时后再试。</p>
                    <p><a href='login.php'>返回登录页面</a></p>
                </div>
            </body>
            </html>
        ");
    }
} catch (Exception $e) {
    // 如果查询失败，继续注册流程
}

// 会话频率限制
if (!isset($_SESSION['register_attempts'])) {
    $_SESSION['register_attempts'] = 0;
    $_SESSION['first_attempt_time'] = time();
}

$_SESSION['register_attempts']++;

// 每分钟最多3次注册尝试
if ($_SESSION['register_attempts'] > 3 && (time() - $_SESSION['first_attempt_time']) < 60) {
    die("
        <!DOCTYPE html>
        <html>
        <head>
            <title>注册限制</title>
            <style>
                body { font-family: Arial, sans-serif; text-align: center; padding: 50px; background: #f8f9fa; }
                .error-box { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); max-width: 500px; margin: 0 auto; }
            </style>
        </head>
        <body>
            <div class='error-box'>
                <h2 style='color: #e74c3c;'>注册过于频繁</h2>
                <p>您尝试注册的次数过多，请1分钟后再试。</p>
                <p><a href='login.php'>返回登录页面</a></p>
            </div>
        </body>
        </html>
    ");
}

// 重置计数器（每分钟后）
if ((time() - $_SESSION['first_attempt_time']) >= 60) {
    $_SESSION['register_attempts'] = 1;
    $_SESSION['first_attempt_time'] = time();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $captcha_input = isset($_POST['captcha']) ? trim($_POST['captcha']) : '';
    
    // 验证码检查 - 不区分大小写
    if (empty($captcha_input) || !isset($_SESSION['captcha']) || strtoupper($captcha_input) !== strtoupper($_SESSION['captcha'])) {
        $error = "验证码错误";
        // 清除验证码，强制刷新
        unset($_SESSION['captcha']);
    } else {
        // 简单验证
        if (empty($username) || empty($password)) {
            $error = "用户名和密码不能为空";
        } elseif (strlen($username) < 3) {
            $error = "用户名至少需要3个字符";
        } elseif (strlen($username) > 20) {
            $error = "用户名不能超过20个字符";
        } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
            $error = "用户名只能包含字母、数字和下划线";
        } elseif (strlen($password) < 6) {
            $error = "密码至少需要6个字符";
        } elseif ($password !== $confirm_password) {
            $error = "两次输入的密码不一致";
        } else {
            try {
                // 检查用户名是否已存在
                $stmt = $pdo->prepare("SELECT id FROM chat_users WHERE username = ?");
                $stmt->execute([$username]);
                
                if ($stmt->rowCount() > 0) {
                    $error = "用户名已存在";
                } else {
                    // 插入新用户
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("INSERT INTO chat_users (username, password, display_name) VALUES (?, ?, ?)");
                    $stmt->execute([$username, $hashed_password, $username]);
                    
                    $user_id = $pdo->lastInsertId();
                    
                    // 设置会话
                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['username'] = $username;
                    $_SESSION['display_name'] = $username;
                    $_SESSION['is_admin'] = false;
                    
                    // 注册成功，重置尝试次数
                    $_SESSION['register_attempts'] = 0;
                    
                    header("Location: chat.php");
                    exit();
                }
            } catch(PDOException $e) {
                $error = "注册失败: " . $e->getMessage();
            }
        }
    }
    
    // 清除验证码，无论成功或失败都需要刷新
    unset($_SESSION['captcha']);
}
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>注册 - KCHAT聊天室</title>
    <link rel="icon" type="image/png" href="1024x1024.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            background: #f5f5f5;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .register-container {
            background: white;
            padding: 50px 40px;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            width: 100%;
            max-width: 450px;
        }
        h2 { 
            text-align: center; 
            margin-bottom: 40px; 
            color: #444;
            font-size: 28px;
            font-weight: 600;
            letter-spacing: 1px;
        }
        .form-group { 
            margin-bottom: 24px; 
        }
        label { 
            display: block; 
            margin-bottom: 10px; 
            color: #666;
            font-size: 14px;
            font-weight: 500;
        }
        input[type="text"], 
        input[type="password"] { 
            width: 100%; 
            padding: 14px 16px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            font-size: 15px;
            transition: all 0.2s;
        }
        input[type="text"]:focus, 
        input[type="password"]:focus {
            border-color: #444;
            outline: none;
        }
        input[type="text"]::placeholder,
        input[type="password"]::placeholder {
            color: #aaa;
        }
        .form-group small {
            display: block;
            margin-top: 8px;
            color: #888;
            font-size: 13px;
        }
        .captcha-group {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .captcha-group input {
            flex: 1;
        }
        .captcha-img {
            height: 48px;
            cursor: pointer;
            border: 1px solid #e0e0e0;
            background: #fafafa;
        }
        .checkbox-group {
            display: flex;
            align-items: center;
            margin-bottom: 30px;
        }
        .checkbox-group input {
            margin-right: 10px;
        }
        button { 
            background: white;
            color: #444; 
            padding: 14px 20px;
            border: 1px solid #444;
            cursor: pointer; 
            width: 100%;
            font-size: 15px;
            font-weight: 500;
            transition: all 0.2s;
        }
        button:hover {
            background: #444;
            color: white;
        }
        .error { 
            color: #444; 
            margin-bottom: 24px; 
            padding: 14px;
            background: #fafafa;
            border-left: 3px solid #444;
            font-size: 14px;
        }
        .login-link { 
            margin-top: 30px; 
            text-align: center; 
            color: #888;
            font-size: 14px;
        }
        .login-link a {
            color: #444;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.2s;
        }
        .login-link a:hover {
            text-decoration: underline;
        }
        .security-notice {
            background: #fafafa;
            border: 1px solid #e0e0e0;
            padding: 16px;
            margin-bottom: 30px;
            font-size: 14px;
            color: #666;
        }
        .security-notice h4 {
            margin: 0 0 10px 0;
            color: #444;
            font-size: 15px;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <h2><?php echo t('register', '注册账号'); ?></h2>
        

        
        <?php if (isset($error)): ?>
            <div class="error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="form-group">
                <label for="username">用户名:</label>
                <input type="text" id="username" name="username" required minlength="3" maxlength="20" value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                <small style="color: #666;">用户名只能包含字母、数字和下划线，长度3-20位</small>
            </div>
            
            <div class="form-group">
                <label for="password">密码:</label>
                <input type="password" id="password" name="password" required minlength="6">
            </div>
            
            <div class="form-group">
                <label for="confirm_password">确认密码:</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
            </div>
            
            <div class="form-group">
                <label for="captcha">验证码:</label>
                <div class="captcha-group">
                    <input type="text" id="captcha" name="captcha" required maxlength="4" placeholder="输入验证码">
                    <img src="captcha.php" alt="验证码" class="captcha-img" onclick="this.src='captcha.php?'+Math.random()" title="点击刷新验证码">
                </div>
            </div>
            

            
            <button type="submit" class="btn-shake"><?php echo t('register', '注册'); ?></button>
        </form>
        
        <div class="login-link">
            <a href="login.php">已有账号？点击<?php echo t('login', '登录'); ?></a>
        </div>
    </div>

    <script>

        // 自动刷新验证码（每2分钟）
        setInterval(() => {
            const captchaImg = document.querySelector('.captcha-img');
            if (captchaImg) {
                captchaImg.src = 'captcha.php?' + Math.random();
            }
        }, 120000);
        
        // 用户名实时验证
        const usernameInput = document.getElementById('username');
        if (usernameInput) {
            usernameInput.addEventListener('input', function() {
                const username = this.value;
                const regex = /^[a-zA-Z0-9_]*$/;
                
                if (!regex.test(username)) {
                    this.style.borderColor = '#e74c3c';
                    this.style.boxShadow = '0 0 0 3px rgba(231, 76, 60, 0.1)';
                } else {
                    this.style.borderColor = '#e1e1e1';
                    this.style.boxShadow = 'none';
                }
            });
        }
        
        // 密码强度检查
        const passwordInput = document.getElementById('password');
        if (passwordInput) {
            passwordInput.addEventListener('input', function() {
                const password = this.value;
                
                if (password.length < 6) {
                    this.style.borderColor = '#e74c3c';
                } else if (password.length < 8) {
                    this.style.borderColor = '#f39c12';
                } else {
                    this.style.borderColor = '#27ae60';
                }
            });
        }
    </script>
</body>
</html>