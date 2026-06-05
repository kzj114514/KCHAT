<?php
include_once 'config.php';
include_once 'bottom_nav.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$group_id = isset($_GET['group_id']) ? (int)$_GET['group_id'] : 0;

// 获取群信息
$stmt = $pdo->prepare("SELECT * FROM chat_groups WHERE id = ? AND is_disbanded = FALSE");
$stmt->execute([$group_id]);
$group = $stmt->fetch();

if (!$group) {
    header("Location: groups.php");
    exit();
}

// 检查是否是群主
$stmt = $pdo->prepare("SELECT * FROM group_members WHERE group_id = ? AND user_id = ?");
$stmt->execute([$group_id, $user_id]);
$member = $stmt->fetch();

if (!$member || $member['role'] != 'owner') {
    header("Location: group_chat.php?group_id=" . $group_id);
    exit();
}

$success = '';
$error = '';

// 处理上传头像
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['upload_avatar'])) {
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] == UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        $file_type = $_FILES['avatar']['type'];
        
        if (in_array($file_type, $allowed_types)) {
            $upload_dir = 'uploads/group_avatars/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_ext = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
            $file_name = 'group_' . $group_id . '_' . time() . '.' . $file_ext;
            $file_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['avatar']['tmp_name'], $file_path)) {
                $stmt = $pdo->prepare("UPDATE chat_groups SET avatar = ? WHERE id = ?");
                $stmt->execute([$file_path, $group_id]);
                $success = "群头像更新成功！";
            } else {
                $error = "文件上传失败";
            }
        } else {
            $error = "只允许上传 JPG、PNG 或 GIF 图片";
        }
    } else {
        $error = "请选择要上传的图片";
    }
}

// 处理更新群信息
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_group'])) {
    $group_name = trim($_POST['group_name']);
    $group_description = trim($_POST['group_description']);
    
    if (!empty($group_name)) {
        $stmt = $pdo->prepare("UPDATE chat_groups SET name = ?, description = ? WHERE id = ?");
        $stmt->execute([$group_name, $group_description, $group_id]);
        $success = "群信息更新成功！";
        
        $stmt = $pdo->prepare("SELECT * FROM chat_groups WHERE id = ?");
        $stmt->execute([$group_id]);
        $group = $stmt->fetch();
    } else {
        $error = "群名称不能为空";
    }
}

// 处理解散群聊
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['disband_group'])) {
    // 只有群主可以解散群聊
    if ($member['role'] == 'owner') {
        try {
            $pdo->beginTransaction();
            
            // 标记所有群消息为已删除
            $stmt = $pdo->prepare("UPDATE group_messages SET is_deleted = TRUE WHERE group_id = ?");
            $stmt->execute([$group_id]);
            
            // 删除所有群成员记录
            $stmt = $pdo->prepare("DELETE FROM group_members WHERE group_id = ?");
            $stmt->execute([$group_id]);
            
            // 标记群为已解散
            $stmt = $pdo->prepare("UPDATE chat_groups SET is_disbanded = TRUE WHERE id = ?");
            $stmt->execute([$group_id]);
            
            $pdo->commit();
            header("Location: index.php");
            exit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "解散失败: " . $e->getMessage();
        }
    } else {
        $error = "只有群主可以解散群聊";
    }
}
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>群设置 - <?php echo htmlspecialchars($group['name']); ?></title>
    <link rel="icon" type="image/png" href="1024x1024.png">
    <link rel="stylesheet" href="styles.css">
    <?php include 'notification_component.php'; ?>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            background: #f5f5f5;
            min-height: 100vh;
            padding-bottom: 80px;
        }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header {
            background: #444;
            color: white;
            padding: 20px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header h1 { font-size: 20px; font-weight: 600; }
        .back-btn {
            color: white;
            text-decoration: none;
            padding: 8px 16px;
            background: rgba(255,255,255,0.15);
            transition: all 0.2s;
        }
        .back-btn:hover { background: rgba(255,255,255,0.25); }
        .card {
            background: white;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .card h2 {
            color: #444;
            margin-bottom: 15px;
            font-size: 16px;
            font-weight: 600;
            border-bottom: 1px solid #e0e0e0;
            padding-bottom: 10px;
        }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 500; color: #666; font-size: 14px; }
        .form-group input, .form-group textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            font-size: 14px;
            transition: all 0.2s;
        }
        .form-group input:focus, .form-group textarea:focus {
            border-color: #444;
            outline: none;
        }
        .btn {
            padding: 12px 24px;
            border: 1px solid #444;
            border-radius: 4px;
            background: white;
            color: #444;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-block;
            font-size: 14px;
        }
        .btn-primary { background: white; color: #444; border-color: #444; }
        .btn:hover { background: #444; color: white; }
        .avatar-section { text-align: center; }
        .group-avatar {
            width: 120px;
            height: 120px;
            object-fit: cover;
            margin-bottom: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .group-avatar-placeholder {
            width: 120px;
            height: 120px;
            background: #444;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 48px;
            margin: 0 auto 15px;
        }
        .file-input-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
        }
        .file-input-wrapper input[type=file] {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            cursor: pointer;
            width: 100%;
            height: 100%;
        }
        .alert { padding: 14px; margin-bottom: 20px; background: #fafafa; color: #444; border-left: 3px solid #444; }
        .alert-success { background: #fafafa; color: #444; border-left-color: #444; border: none; }
        .alert-error { background: #fafafa; color: #444; border-left-color: #444; border: none; }
        
        @media (max-width: 768px) {
            .header { 
                flex-direction: row; 
                gap: 10px; 
                padding: 12px 15px; 
                align-items: center;
                justify-content: space-between;
            }
            .header h2 { 
                font-size: 18px; 
                margin: 0; 
                text-align: left;
                flex-shrink: 0;
            }
            .header-buttons { 
                width: auto; 
                justify-content: flex-end; 
                gap: 6px; 
                flex-wrap: wrap;
                flex: 1;
            }
            .header-buttons .btn { 
                padding: 8px 10px; 
                font-size: 12px; 
                line-height: 1.1;
            }
            .container {
                padding: 15px;
            }
            .card {
                padding: 15px;
            }
            .group-avatar, .group-avatar-placeholder {
                width: 100px;
                height: 100px;
            }
        }
    </style>
</head>
<body>
    <!-- 页面头部 -->
    <header class="page-header">
        <div style="display: flex; align-items: center; gap: 10px;">
            <a href="group_chat.php?group_id=<?php echo $group_id; ?>" style="color: white; text-decoration: none; font-size: 20px;">←</a>
            <h1 style="font-size: 18px; margin: 0;">群设置</h1>
        </div>
        <div class="header-actions"></div>
    </header>
    
    <div class="container">

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="card avatar-section">
            <h2>群头像</h2>
            <?php if ($group['avatar']): ?>
                <img src="<?php echo htmlspecialchars($group['avatar']); ?>" alt="群头像" class="group-avatar">
            <?php else: ?>
                <div class="group-avatar-placeholder">G</div>
            <?php endif; ?>
            <form method="POST" enctype="multipart/form-data">
                <div class="file-input-wrapper">
                    <button type="button" class="btn btn-primary">选择图片</button>
                    <input type="file" name="avatar" accept="image/*" onchange="this.form.submit()">
                </div>
                <input type="hidden" name="upload_avatar" value="1">
            </form>
        </div>

        <div class="card">
            <h2>群信息</h2>
            <form method="POST">
                <div class="form-group">
                    <label>群名称</label>
                    <input type="text" name="group_name" value="<?php echo htmlspecialchars($group['name']); ?>" required>
                </div>
                <div class="form-group">
                    <label>群描述</label>
                    <textarea name="group_description" rows="3"><?php echo htmlspecialchars($group['description']); ?></textarea>
                </div>
                <button type="submit" name="update_group" class="btn btn-primary">保存修改</button>
            </form>
        </div>

        <div class="card" style="border-color: #e0e0e0;">
            <h2 style="color: #444;">危险操作</h2>
            <p style="color: #666; margin-bottom: 15px; font-size: 14px;">解散群聊后，所有成员将无法继续使用该群，此操作不可撤销！</p>
            <form method="POST" onsubmit="return confirm('确定要解散这个群聊吗？此操作不可撤销！');">
                <button type="submit" name="disband_group" class="btn" style="background: #444; color: white; border-color: #444;">解散群聊</button>
            </form>
        </div>
    </div>
    
    <?php echo get_bottom_nav('me'); ?>
</body>
</html>
