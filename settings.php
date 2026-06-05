<?php
// 错误报告 - 部署时可以看到具体的错误信息
error_reporting(E_ALL);
ini_set('display_errors', 1);

include_once 'config.php';
include_once 'bottom_nav.php';

// 检查用户是否登录
if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

// 处理语言切换
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_language'])) {
    $new_lang = $_POST['language'];
    // 更新 session 和 cookie
    $_SESSION['lang'] = $new_lang;
    setcookie('lang', $new_lang, time() + 365 * 24 * 60 * 60, '/');
    header("Location: settings.php");
    exit();
}

// 处理修改密码
$password_error = '';
$password_success = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $old_password = $_POST['old_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // 验证密码
    if (empty($old_password) || empty($new_password) || empty($confirm_password)) {
        $password_error = "所有密码字段不能为空";
    } elseif ($new_password !== $confirm_password) {
        $password_error = "两次输入的新密码不一致";
    } elseif (strlen($new_password) < 6) {
        $password_error = "新密码至少需要6个字符";
    } else {
        // 验证旧密码
        $stmt = $pdo->prepare("SELECT password FROM chat_users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        if (password_verify($old_password, $user['password'])) {
            // 更新密码
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE chat_users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed_password, $_SESSION['user_id']]);
            $password_success = "密码修改成功";
        } else {
            $password_error = "旧密码错误";
        }
    }
}

// 处理修改显示名称
$name_error = '';
$name_success = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_name'])) {
    $display_name = trim($_POST['display_name']);
    
    if (empty($display_name)) {
        $name_error = "显示名称不能为空";
    } else {
        $stmt = $pdo->prepare("UPDATE chat_users SET display_name = ? WHERE id = ?");
        $stmt->execute([$display_name, $_SESSION['user_id']]);
        $_SESSION['display_name'] = $display_name;
        $name_success = "显示名称修改成功";
    }
}

// 处理修改头像
$avatar_error = '';
$avatar_success = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_avatar'])) {
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] == 0) {
        $file = $_FILES['avatar'];
        $file_name = $file['name'];
        $file_size = $file['size'];
        $file_tmp = $file['tmp_name'];
        $file_type = $file['type'];
        
        // 验证文件
        $allowed_extensions = array('jpg', 'jpeg', 'png', 'gif');
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        if (!in_array($file_ext, $allowed_extensions)) {
            $avatar_error = "只允许上传 JPG, JPEG, PNG, GIF 格式的图片";
        } elseif ($file_size > 5 * 1024 * 1024) {
            $avatar_error = "图片大小不能超过5MB";
        } else {
            // 生成唯一文件名
            $new_file_name = "avatar_" . $_SESSION['user_id'] . "_" . time() . "." . $file_ext;
            $upload_path = "uploads/avatars/" . $new_file_name;
            
            // 确保目录存在
            if (!file_exists("uploads/avatars")) {
                mkdir("uploads/avatars", 0755, true);
            }
            
            if (move_uploaded_file($file_tmp, $upload_path)) {
                // 更新数据库
                $stmt = $pdo->prepare("UPDATE chat_users SET avatar = ? WHERE id = ?");
                $stmt->execute([$upload_path, $_SESSION['user_id']]);
                $_SESSION['avatar'] = $upload_path;
                $avatar_success = "头像修改成功";
            } else {
                $avatar_error = "上传失败，请重试";
            }
        }
    } else {
        $avatar_error = "请选择一个文件";
    }
}
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>设置 - KCHAT</title>
    <link rel="icon" type="image/png" href="1024x1024.png">
    <link rel="stylesheet" href="styles.css">
    <?php include 'notification_component.php'; ?>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html, body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            background-color: #f5f5f5;
            min-height: 100vh;
            padding-bottom: 60px;
        }
        
        /* 头部 */
        .header {
            background: #444;
            padding: 15px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .header h1 {
            font-size: 18px;
            font-weight: 600;
            color: white;
        }
        .back-btn {
            background: none;
            border: none;
            font-size: 16px;
            color: white;
            cursor: pointer;
            padding: 5px;
        }
        
        /* 设置容器 */
        .settings-container {
            background: #fff;
            margin: 10px 0;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            overflow: hidden;
        }
        
        /* 设置项 */
        .setting-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px 20px;
            border-bottom: 1px solid #e0e0e0;
        }
        .setting-item:last-child {
            border-bottom: none;
        }
        .setting-item .left {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .setting-item .icon {
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }
        .setting-item .text {
            font-size: 15px;
            color: #444;
            font-weight: 500;
        }
        .setting-item .right {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .setting-item .value {
            font-size: 14px;
            color: #888;
        }
        .setting-item .arrow {
            font-size: 14px;
            color: #888;
        }
        
        /* 头像设置 */
        .avatar-section {
            text-align: center;
            padding: 30px 20px;
            background: #fff;
            margin: 10px 0;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .avatar-preview {
            position: relative;
            display: inline-block;
            margin-bottom: 15px;
        }
        .avatar-img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .avatar-placeholder {
            width: 80px;
            height: 80px;
            background: #444;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            color: white;
        }
        .change-avatar-btn {
            background: white;
            color: #444;
            border: 1px solid #444;
            border-radius: 4px;
            padding: 8px 20px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .change-avatar-btn:hover {
            background: #444;
            color: white;
        }
        
        /* 表单样式 */
        .form-section {
            background: #fff;
            margin: 10px 0;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            padding: 20px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            color: #666;
        }
        .form-group input {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            font-size: 15px;
            transition: all 0.2s;
        }
        .form-group input:focus {
            outline: none;
            border-color: #444;
        }
        .form-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        .btn {
            flex: 1;
            padding: 10px;
            border: 1px solid #444;
            border-radius: 4px;
            background: white;
            color: #444;
            font-size: 15px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
        }
        .btn-primary {
            background: white;
            color: #444;
        }
        .btn-primary:hover {
            background: #444;
            color: white;
        }
        .btn-secondary {
            background: white;
            color: #444;
        }
        .btn-secondary:hover {
            background: #444;
            color: white;
        }
        
        /* 错误和成功消息 */
        .error {
            background: #fafafa;
            color: #444;
            padding: 14px 15px;
            margin-bottom: 15px;
            font-size: 14px;
            border-left: 3px solid #444;
        }
        .success {
            background: #fafafa;
            color: #444;
            padding: 14px 15px;
            margin-bottom: 15px;
            font-size: 14px;
            border-left: 3px solid #444;
        }
        
        /* 退出登录按钮 */
        .logout-btn {
            background: #fff;
            border: 1px solid #444;
            border-radius: 4px;
            width: 100%;
            padding: 15px;
            font-size: 15px;
            color: #444;
            cursor: pointer;
            margin-top: 20px;
            font-weight: 500;
            transition: all 0.2s;
        }
        .logout-btn:hover {
            background: #444;
            color: white;
        }
        
        /* 微信风格的分割线 */
        .divider {
            height: 10px;
            background: #f5f5f5;
        }

        /* 手机端优化 */
        @media (max-width: 768px) {
            .setting-item {
                padding: 18px 20px;
            }
            .setting-item .left {
                gap: 20px;
            }
            .setting-item .icon {
                width: 32px;
                height: 32px;
                font-size: 24px;
            }
            .setting-item .text {
                font-size: 17px;
            }
            .avatar-img, .avatar-placeholder {
                width: 90px;
                height: 90px;
            }
            .change-avatar-btn {
                padding: 10px 24px;
                font-size: 15px;
            }
            .form-section {
                padding: 25px;
            }
            .form-group {
                margin-bottom: 25px;
            }
            .form-group label {
                font-size: 15px;
                margin-bottom: 12px;
            }
            .form-group input {
                padding: 14px 18px;
                font-size: 17px;
            }
            .btn {
                padding: 14px;
                font-size: 17px;
            }
            .logout-btn {
                padding: 18px;
                font-size: 17px;
                margin-top: 25px;
            }
            .header {
                padding: 18px 20px;
            }
            .header h1 {
                font-size: 20px;
            }
            .back-btn {
                font-size: 20px;
                padding: 8px;
            }
        }
    </style>
</head>
<body>
    <!-- 页面头部 -->
    <header class="page-header">
        <div style="display: flex; align-items: center; gap: 10px;">
            <a href="index.php" style="color: white; text-decoration: none; font-size: 20px;">←</a>
            <h1 style="font-size: 18px; margin: 0;">设置</h1>
        </div>
        <div class="header-actions"></div>
    </header>
    
    <!-- 头像设置 -->
    <div class="avatar-section">
        <div class="avatar-preview" id="avatarPreview">
            <?php if (isset($_SESSION['avatar']) && $_SESSION['avatar']): ?>
                <img src="<?php echo $_SESSION['avatar']; ?>" alt="头像" class="avatar-img">
            <?php else: ?>
                <div class="avatar-placeholder" style="display:flex;align-items:center;justify-content:center;font-size:40px;color:white;">U</div>
            <?php endif; ?>
        </div>
        <form method="POST" enctype="multipart/form-data" id="avatarForm">
            <input type="file" id="avatarInput" name="avatar" accept="image/*" style="display: none;">
            <button type="button" class="change-avatar-btn" onclick="document.getElementById('avatarInput').click()">更换头像</button>
            <div style="margin-top: 15px;" id="avatarButtons" style="display: none;">
                <?php if ($avatar_error): ?>
                    <div class="error"><?php echo $avatar_error; ?></div>
                <?php elseif ($avatar_success): ?>
                    <div class="success"><?php echo $avatar_success; ?></div>
                <?php endif; ?>
            </div>
        </form>
    </div>
    
    <div class="divider"></div>
    
    <!-- 账户设置 -->
    <div class="settings-container">
        <div class="setting-item">
            <div class="left">
                <div class="icon"></div>
                <div class="text">用户名</div>
            </div>
            <div class="right">
                <div class="value"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                <div class="arrow">›</div>
            </div>
        </div>
        
        <div class="setting-item">
            <div class="left">
                <div class="icon"></div>
                <div class="text">显示名称</div>
            </div>
            <div class="right">
                <div class="value"><?php echo htmlspecialchars($_SESSION['display_name']); ?></div>
                <div class="arrow">›</div>
            </div>
        </div>
        
        <!-- 语言选择 -->
        <div class="setting-item">
            <div class="left">
                <div class="icon"></div>
                <div class="text"><?php echo t('language', '语言'); ?></div>
            </div>
            <div class="right">
                <div class="value">
                    <form method="POST" style="margin: 0; padding: 0; display: inline;">
                        <select name="language" id="languageSelect" style="
                            border: none;
                            background: transparent;
                            color: #888;
                            font-size: 14px;
                            cursor: pointer;
                            outline: none;
                        " onchange="this.form.submit()">
                            <?php foreach (get_available_languages() as $lang_code => $lang): ?>
                                <option value="<?php echo $lang_code; ?>" 
                                    <?php echo get_current_language() === $lang_code ? 'selected' : ''; ?>>
                                    <?php echo $lang['name']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" name="change_language" value="1">
                    </form>
                </div>
                <div class="arrow">›</div>
            </div>
        </div>
    </div>
    
    <div class="divider"></div>
    
    <!-- 修改显示名称 -->
    <div class="form-section">
        <h3 style="margin-bottom: 20px; font-size: 16px; color: #333;">修改显示名称</h3>
        <?php if ($name_error): ?>
            <div class="error"><?php echo $name_error; ?></div>
        <?php elseif ($name_success): ?>
            <div class="success"><?php echo $name_success; ?></div>
        <?php endif; ?>
        <form method="POST">
            <div class="form-group">
                <label for="display_name">新显示名称</label>
                <input type="text" id="display_name" name="display_name" value="<?php echo htmlspecialchars($_SESSION['display_name']); ?>" required>
            </div>
            <div class="form-actions">
                <button type="button" class="btn btn-secondary" onclick="location.href='settings.php'">取消</button>
                <button type="submit" name="change_name" class="btn btn-primary">保存</button>
            </div>
        </form>
    </div>
    
    <div class="divider"></div>
    
    <!-- 修改密码 -->
    <div class="form-section">
        <h3 style="margin-bottom: 20px; font-size: 16px; color: #333;">修改密码</h3>
        <?php if ($password_error): ?>
            <div class="error"><?php echo $password_error; ?></div>
        <?php elseif ($password_success): ?>
            <div class="success"><?php echo $password_success; ?></div>
        <?php endif; ?>
        <form method="POST">
            <div class="form-group">
                <label for="old_password">旧密码</label>
                <input type="password" id="old_password" name="old_password" required>
            </div>
            <div class="form-group">
                <label for="new_password">新密码</label>
                <input type="password" id="new_password" name="new_password" required>
            </div>
            <div class="form-group">
                <label for="confirm_password">确认新密码</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
            </div>
            <div class="form-actions">
                <button type="button" class="btn btn-secondary" onclick="location.href='settings.php'">取消</button>
                <button type="submit" name="change_password" class="btn btn-primary">保存</button>
            </div>
        </form>
    </div>
    
    <div class="divider"></div>
    
    <!-- 退出登录 -->
    <button class="logout-btn" onclick="if(confirm('确定要退出登录吗？')) location.href='logout.php'">退出登录</button>
    
    <script>
        // 头像选择预览和自动提交
        document.getElementById('avatarInput').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const avatarPreview = document.getElementById('avatarPreview');
                    avatarPreview.innerHTML = `<img src="${e.target.result}" alt="头像" class="avatar-img">`;
                };
                reader.readAsDataURL(file);
                
                // 创建隐藏的提交按钮，添加到表单中并提交
                const form = document.getElementById('avatarForm');
                const submitBtn = document.createElement('button');
                submitBtn.type = 'submit';
                submitBtn.name = 'change_avatar';
                submitBtn.style.display = 'none';
                form.appendChild(submitBtn);
                submitBtn.click();
            }
        });
    </script>
    
    <?php echo get_bottom_nav('me'); ?>
</body>
</html>