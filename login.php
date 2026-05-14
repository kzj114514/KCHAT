<?php
include 'config.php';

// 如果已经登录，直接跳转到聊天室
if (isset($_SESSION['user_id'])) {
    header("Location: chat.php");
    exit();
}

session_start();

$error = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $captcha_input = isset($_POST['captcha']) ? trim($_POST['captcha']) : '';
    $remember_me = isset($_POST['remember_me']);
    
    // 验证码检查 - 不区分大小写
    if (empty($captcha_input)) {
        $error = "请输入验证码";
    } elseif (!isset($_SESSION['login_captcha'])) {
        $error = "验证码已过期，请刷新页面";
    } elseif (strtoupper($captcha_input) !== strtoupper($_SESSION['login_captcha'])) {
        $error = "验证码错误，请输入图片中的字符";
        // 清除验证码，强制刷新
        unset($_SESSION['login_captcha']);
    } else {
        // 验证码正确，继续验证用户名密码
        if (empty($username) || empty($password)) {
            $error = "用户名和密码不能为空";
        } else {
            try {
                $stmt = $pdo->prepare("SELECT * FROM chat_users WHERE username = ?");
                $stmt->execute([$username]);
                $user = $stmt->fetch();
                
                if ($user && password_verify($password, $user['password'])) {
                    if ($user['is_banned']) {
                        $error = "账号已被封禁，请联系管理员";
                    } else {
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['display_name'] = $user['display_name'];
                        $_SESSION['avatar'] = $user['avatar'];
                        $_SESSION['is_admin'] = $user['is_admin'];
                        
                        // 记住我功能
                        if ($remember_me) {
                            $token = bin2hex(random_bytes(32));
                            $expires = date('Y-m-d H:i:s', time() + 30 * 24 * 60 * 60);
                            
                            $stmt = $pdo->prepare("INSERT INTO user_tokens (user_id, token, expires) VALUES (?, ?, ?)");
                            $stmt->execute([$user['id'], $token, $expires]);
                            
                            setcookie('remember_token', $token, time() + 30 * 24 * 60 * 60, '/');
                        }
                        
                        // 清除验证码
                        unset($_SESSION['login_captcha']);
                        
                        // 登录成功后跳转到之前保存的页面，如果没有则跳转到聊天室
                        if (isset($_SESSION['return_url'])) {
                            $return_url = $_SESSION['return_url'];
                            unset($_SESSION['return_url']);
                            header("Location: " . $return_url);
                        } else {
                            header("Location: chat.php");
                        }
                        exit();
                    }
                } else {
                    $error = "用户名或密码错误";
                }
            } catch(PDOException $e) {
                $error = "登录失败: " . $e->getMessage();
            }
        }
    }
    
    // 清除验证码，无论成功或失败都需要刷新
    unset($_SESSION['login_captcha']);
}

// 如果是GET请求，确保有验证码session
if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    if (!isset($_SESSION['login_captcha'])) {
        // captcha.php会在被访问时自动生成
    }
}
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>登录 - 高级聊天室</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Arial', sans-serif; 
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .login-container {
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 450px;
            position: relative;
            overflow: hidden;
        }
        .login-container::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255,255,255,0.1), transparent);
            transform: rotate(45deg);
            animation: shine 3s infinite;
        }
        @keyframes shine {
            0% { transform: rotate(45deg) translateX(-100%); }
            100% { transform: rotate(45deg) translateX(100%); }
        }
        h2 { 
            text-align: center; 
            margin-bottom: 30px; 
            color: #333;
            font-size: 28px;
        }
        .form-group { 
            margin-bottom: 20px; 
            position: relative;
        }
        label { 
            display: block; 
            margin-bottom: 8px; 
            color: #555;
            font-weight: bold;
        }
        input[type="text"], 
        input[type="password"] { 
            width: 100%; 
            padding: 12px 15px;
            border: 2px solid #e1e1e1;
            border-radius: 8px;
            font-size: 16px;
            transition: all 0.3s ease;
        }
        input[type="text"]:focus, 
        input[type="password"]:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            outline: none;
        }
        .captcha-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .captcha-group input {
            flex: 1;
        }
        .captcha-img {
            height: 45px;
            border-radius: 6px;
            cursor: pointer;
            border: 1px solid #e1e1e1;
            background: #f8f9fa;
        }
        .checkbox-group {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
        }
        .checkbox-group input {
            margin-right: 10px;
            transform: scale(1.2);
        }
        .checkbox-group label {
            margin-bottom: 0;
            cursor: pointer;
        }
        button { 
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white; 
            padding: 14px 20px;
            border: none; 
            border-radius: 8px;
            cursor: pointer; 
            width: 100%;
            font-size: 16px;
            font-weight: bold;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        button:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        button:active {
            transform: translateY(0);
        }
        .error { 
            color: #e74c3c; 
            margin-bottom: 20px; 
            padding: 12px;
            background: #ffeaea;
            border-radius: 8px;
            border-left: 4px solid #e74c3c;
            animation: fadeIn 0.3s ease;
        }
        .register-link { 
            margin-top: 20px; 
            text-align: center; 
            color: #666;
        }
        .register-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: bold;
            transition: color 0.3s;
        }
        .register-link a:hover {
            color: #764ba2;
            text-decoration: underline;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .btn-shake {
            transition: all 0.3s;
        }
        .btn-shake:hover {
            animation: shake 0.5s;
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }
        .security-notice {
            background: #e8f4fd;
            border: 1px solid #b8daff;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 20px;
            font-size: 14px;
            color: #004085;
            animation: slideIn 0.5s ease;
        }
        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        .security-notice h4 {
            margin: 0 0 8px 0;
            color: #004085;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .captcha-help {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
            font-style: italic;
        }
        .loading {
            display: none;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: rgba(255,255,255,0.9);
            padding: 10px 20px;
            border-radius: 20px;
            font-size: 14px;
            z-index: 100;
        }
        
        /* 响应式设计 */
        @media (max-width: 480px) {
            .login-container {
                padding: 30px 20px;
            }
            h2 {
                font-size: 24px;
            }
            .captcha-group {
                flex-direction: column;
                align-items: stretch;
            }
            .captcha-group input {
                margin-bottom: 10px;
            }
            .captcha-img {
                align-self: center;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h2>🌸 登录聊天室</h2>
        
        <div class="security-notice">
            <h4>🔒 安全提示</h4>
            <p>为保护您的账户安全，我们启用了验证码保护系统。</p>
        </div>
        
        <?php if (isset($error)): ?>
            <div class="error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <form method="POST" id="loginForm">
            <div class="form-group">
                <label for="username">用户名:</label>
                <input type="text" id="username" name="username" required 
                       value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>"
                       placeholder="请输入您的用户名">
            </div>
            
            <div class="form-group">
                <label for="password">密码:</label>
                <input type="password" id="password" name="password" required 
                       placeholder="请输入您的密码">
            </div>
            
            <div class="form-group">
                <label for="captcha">验证码:</label>
                <div class="captcha-group">
                    <input type="text" id="captcha" name="captcha" required maxlength="4" 
                           placeholder="输入图片中的字符" autocomplete="off">
                    <img src="captcha.php?type=login&t=<?php echo time(); ?>" alt="验证码" class="captcha-img" 
                         onclick="refreshCaptcha()" 
                         title="点击刷新验证码"
                         id="captchaImage">
                </div>
                <div class="captcha-help">请输入图片中的4位字符（不区分大小写）</div>
            </div>
            
            <div class="checkbox-group">
                <input type="checkbox" name="remember_me" id="remember_me" <?php echo isset($_POST['remember_me']) ? 'checked' : ''; ?>>
                <label for="remember_me">记住我（30天内自动登录）</label>
            </div>
            
            <button type="submit" class="btn-shake" id="submitBtn">
                <span id="btnText">登录</span>
                <div class="loading" id="loading">登录中...</div>
            </button>
        </form>
        
        <div class="register-link">
            <p>还没有账号？ <a href="register.php">立即注册</a></p>
        </div>
    </div>

    <script>

        // 刷新验证码
        function refreshCaptcha() {
            const captchaImg = document.getElementById('captchaImage');
            const currentSrc = captchaImg.src.split('?')[0];
            captchaImg.src = currentSrc + '?type=login&t=' + new Date().getTime();
            
            // 添加点击反馈
            captchaImg.style.transform = 'scale(0.95)';
            setTimeout(() => {
                captchaImg.style.transform = 'scale(1)';
            }, 150);
        }
        
        // 自动刷新验证码（每2分钟）
        setInterval(refreshCaptcha, 120000);
        
        // 表单提交处理
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value;
            const captcha = document.getElementById('captcha').value.trim();
            
            if (!username) {
                e.preventDefault();
                showError('请输入用户名');
                document.getElementById('username').focus();
                return false;
            }
            
            if (!password) {
                e.preventDefault();
                showError('请输入密码');
                document.getElementById('password').focus();
                return false;
            }
            
            if (!captcha) {
                e.preventDefault();
                showError('请输入验证码');
                document.getElementById('captcha').focus();
                return false;
            }
            
            if (captcha.length !== 4) {
                e.preventDefault();
                showError('验证码必须是4位字符');
                document.getElementById('captcha').focus();
                return false;
            }
            
            // 显示加载状态
            const submitBtn = document.getElementById('submitBtn');
            const btnText = document.getElementById('btnText');
            const loading = document.getElementById('loading');
            
            btnText.style.opacity = '0';
            loading.style.display = 'block';
            
            return true;
        });
        
        // 显示错误提示
        function showError(message) {
            // 如果已有错误提示，先移除
            const existingError = document.querySelector('.error');
            if (existingError) {
                existingError.remove();
            }
            
            const errorDiv = document.createElement('div');
            errorDiv.className = 'error';
            errorDiv.textContent = message;
            
            const container = document.querySelector('.login-container');
            const securityNotice = document.querySelector('.security-notice');
            container.insertBefore(errorDiv, securityNotice.nextSibling);
            
            // 自动滚动到错误提示
            errorDiv.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        
        // 输入框动画效果
        const inputs = document.querySelectorAll('input[type="text"], input[type="password"]');
        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.style.transform = 'translateY(-2px)';
            });
            
            input.addEventListener('blur', function() {
                this.parentElement.style.transform = 'translateY(0)';
            });
        });
        
        // 验证码输入框特效
        const captchaInput = document.getElementById('captcha');
        if (captchaInput) {
            captchaInput.addEventListener('input', function() {
                if (this.value.length === 4) {
                    this.style.borderColor = '#27ae60';
                    this.style.boxShadow = '0 0 0 3px rgba(39, 174, 96, 0.1)';
                } else {
                    this.style.borderColor = '#e1e1e1';
                    this.style.boxShadow = 'none';
                }
            });
        }
        
        // 页面加载完成后的初始化
        window.addEventListener('load', function() {
            // 确保验证码图片加载
            setTimeout(refreshCaptcha, 1000);
            
            // 自动聚焦到用户名输入框
            document.getElementById('username').focus();
        });
        
        // 防止重复提交
        let isSubmitting = false;
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            if (isSubmitting) {
                e.preventDefault();
                return false;
            }
            isSubmitting = true;
            
            // 3秒后重置提交状态（防止网络问题导致的永久锁定）
            setTimeout(() => {
                isSubmitting = false;
                const btnText = document.getElementById('btnText');
                const loading = document.getElementById('loading');
                btnText.style.opacity = '1';
                loading.style.display = 'none';
            }, 3000);
        });
    </script>
</body>
</html>