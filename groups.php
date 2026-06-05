<?php
include_once 'config.php';
include_once 'bottom_nav.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// 处理创建群聊
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_group'])) {
    $group_name = trim($_POST['group_name']);
    $group_description = trim($_POST['group_description']);
    $selected_members = isset($_POST['members']) ? $_POST['members'] : [];
    $group_avatar = null;
    
    // 处理头像上传
    if (isset($_FILES['group_avatar']) && $_FILES['group_avatar']['error'] == UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        $file_type = $_FILES['group_avatar']['type'];
        
        if (in_array($file_type, $allowed_types)) {
            $upload_dir = 'uploads/group_avatars/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_ext = pathinfo($_FILES['group_avatar']['name'], PATHINFO_EXTENSION);
            $file_name = 'group_temp_' . time() . '.' . $file_ext;
            $file_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['group_avatar']['tmp_name'], $file_path)) {
                $group_avatar = $file_path;
            }
        }
    }
    
    if (!empty($group_name)) {
        try {
            $pdo->beginTransaction();
            
            // 创建群
            $stmt = $pdo->prepare("INSERT INTO chat_groups (name, description, avatar, owner_id) VALUES (?, ?, ?, ?)");
            $stmt->execute([$group_name, $group_description, $group_avatar, $user_id]);
            $group_id = $pdo->lastInsertId();
            
            // 如果上传了头像，更新文件名包含群ID
            if ($group_avatar) {
                $file_ext = pathinfo($group_avatar, PATHINFO_EXTENSION);
                $new_file_name = 'group_' . $group_id . '_' . time() . '.' . $file_ext;
                $new_file_path = $upload_dir . $new_file_name;
                rename($group_avatar, $new_file_path);
                
                $stmt = $pdo->prepare("UPDATE chat_groups SET avatar = ? WHERE id = ?");
                $stmt->execute([$new_file_path, $group_id]);
            }
            
            // 添加创建者为群主
            $stmt = $pdo->prepare("INSERT INTO group_members (group_id, user_id, role) VALUES (?, ?, 'owner')");
            $stmt->execute([$group_id, $user_id]);
            
            // 添加选中的成员
            foreach ($selected_members as $member_id) {
                $stmt = $pdo->prepare("INSERT INTO group_members (group_id, user_id, role) VALUES (?, ?, 'member')");
                $stmt->execute([$group_id, $member_id]);
            }
            
            $pdo->commit();
            $success = "群聊创建成功！";
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "创建失败: " . $e->getMessage();
        }
    }
}

// 处理解散群聊
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['disband_group'])) {
    $group_id = (int)$_POST['group_id'];
    
    $stmt = $pdo->prepare("SELECT * FROM chat_groups WHERE id = ? AND is_disbanded = FALSE");
    $stmt->execute([$group_id]);
    $group = $stmt->fetch();
    
    if ($group) {
        $stmt = $pdo->prepare("SELECT * FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$group_id, $user_id]);
        $member = $stmt->fetch();
        
        if ($member && $member['role'] == 'owner') {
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
                $success = "群聊已解散";
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "解散失败: " . $e->getMessage();
            }
        }
    }
}

// 处理加入群聊
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['join_group'])) {
    $group_id = (int)$_POST['group_id'];
    
    try {
        $pdo->beginTransaction();
        
        // 检查是否已经是群成员
        $stmt = $pdo->prepare("SELECT * FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$group_id, $user_id]);
        if ($stmt->fetch()) {
            $error = "你已经是这个群的成员了";
        } else {
            // 添加成员
            $stmt = $pdo->prepare("INSERT INTO group_members (group_id, user_id, role) VALUES (?, ?, 'member')");
            $stmt->execute([$group_id, $user_id]);
            $success = "成功加入群聊！";
        }
        
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = "加入失败: " . $e->getMessage();
    }
}

// 获取用户加入的群聊列表
$stmt = $pdo->prepare("
    SELECT g.*, gm.role, (
        SELECT COUNT(*) FROM group_messages 
        WHERE group_id = g.id AND is_deleted = FALSE
    ) as message_count
    FROM chat_groups g
    JOIN group_members gm ON g.id = gm.group_id
    WHERE gm.user_id = ? AND g.is_disbanded = FALSE
    ORDER BY g.created_at DESC
");
$stmt->execute([$user_id]);
$my_groups = $stmt->fetchAll();

// 获取用户的好友列表（用于创建群时选择成员）
$stmt = $pdo->prepare("
    SELECT u.id, u.username, u.display_name, u.avatar 
    FROM friend_relations fr
    JOIN chat_users u ON (fr.user_id1 = u.id OR fr.user_id2 = u.id)
    WHERE (fr.user_id1 = ? OR fr.user_id2 = ?) AND u.id != ?
");
$stmt->execute([$user_id, $user_id, $user_id]);
$friends = $stmt->fetchAll();

// 获取用户未加入的群聊列表
$stmt = $pdo->prepare("
    SELECT g.*, 
        (SELECT COUNT(*) FROM group_members WHERE group_id = g.id) as member_count,
        (SELECT COUNT(*) FROM group_messages WHERE group_id = g.id AND is_deleted = FALSE) as message_count
    FROM chat_groups g
    WHERE g.is_disbanded = FALSE 
    AND g.id NOT IN (
        SELECT group_id FROM group_members WHERE user_id = ?
    )
    ORDER BY g.created_at DESC
");
$stmt->execute([$user_id]);
$available_groups = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>群聊 - KCHAT</title>
    <link rel="icon" type="image/png" href="1024x1024.png">
    <link rel="stylesheet" href="styles.css">
    <?php include 'notification_component.php'; ?>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html, body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            background: #f5f5f5;
            min-height: 100vh;
            padding-bottom: 60px;
        }
        .container { max-width: 800px; margin: 0 auto; padding: 20px; }
        .header {
            background: #444;
            color: white;
            padding: 20px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header h1 { font-size: 24px; font-weight: 600; }
        .nav-links { display: flex; gap: 10px; }
        .nav-links a {
            color: white;
            text-decoration: none;
            padding: 8px 16px;
            background: rgba(255,255,255,0.15);
            transition: all 0.2s;
        }
        .nav-links a:hover { background: rgba(255,255,255,0.25); }
        .card {
            background: white;
            padding: 24px;
            margin-bottom: 20px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .card h2 {
            color: #444;
            margin-bottom: 20px;
            font-size: 18px;
            font-weight: 600;
            border-bottom: 1px solid #e0e0e0;
            padding-bottom: 10px;
        }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 500; color: #666; font-size: 14px; }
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
        .member-select {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 8px;
            max-height: 200px;
            overflow-y: auto;
            padding: 10px;
            background: #fafafa;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .member-option {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all 0.2s;
        }
        .member-option:hover { background: #f5f5f5; }
        .member-option.selected { background: #fafafa; border-color: #444; }
        .member-option input { width: auto; }
        .btn {
            padding: 10px 20px;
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
        .btn:hover { background: #444; color: white; }
        .btn-danger { border-color: #444; }
        .group-item {
            display: flex;
            align-items: center;
            padding: 16px;
            margin-bottom: 10px;
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            transition: all 0.2s;
        }
        .group-item:hover { background: #fafafa; }
        .group-avatar {
            width: 50px;
            height: 50px;
            background: #444;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 24px;
            margin-right: 15px;
            object-fit: cover;
        }
        .group-info { flex: 1; }
        .group-name { font-weight: 600; color: #444; font-size: 15px; }
        .group-meta { color: #888; font-size: 13px; margin-top: 5px; }
        .group-actions { display: flex; gap: 10px; }
        .group-actions .btn { padding: 8px 14px; font-size: 13px; }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            font-size: 12px;
            font-weight: 500;
            background: #f5f5f5;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            color: #666;
        }
        .alert { padding: 14px; margin-bottom: 20px; background: #fafafa; border-left: 3px solid #444; }
        .alert-success { color: #444; }
        .alert-error { color: #444; }
        .empty-state { text-align: center; padding: 40px; color: #888; }
        .empty-state .icon { font-size: 48px; margin-bottom: 10px; }
    </style>
</head>
<body>
    <!-- 页面头部 -->
    <header class="page-header">
        <h1>群聊</h1>
        <div class="header-actions"></div>
    </header>

    <div class="container">
        <?php if (isset($success)): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="card">
            <h2><?php echo t('create_group', '创建新群聊'); ?></h2>
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label>群头像（可选）</label>
                    <input type="file" name="group_avatar" accept="image/*" style="padding: 8px;">
                </div>
                <div class="form-group">
                    <label>群名称 *</label>
                    <input type="text" name="group_name" required placeholder="输入群名称">
                </div>
                <div class="form-group">
                    <label>群描述</label>
                    <textarea name="group_description" rows="2" placeholder="输入群描述（可选）"></textarea>
                </div>
                <?php if (!empty($friends)): ?>
                    <div class="form-group">
                        <label>选择群成员（从好友中选择）</label>
                        <div class="member-select">
                            <?php foreach ($friends as $friend): ?>
                                <label class="member-option">
                                    <input type="checkbox" name="members[]" value="<?php echo $friend['id']; ?>">
                                    <?php if ($friend['avatar']): ?>
                                        <img src="<?php echo htmlspecialchars($friend['avatar']); ?>" alt="头像" style="width:30px;height:30px;border-radius:50%;">
                                    <?php else: ?>
                                        <div style="width:30px;height:30px;background:#e0e0e0;display:flex;align-items:center;justify-content:center;border:1px solid #ccc;">U</div>
                                    <?php endif; ?>
                                    <span><?php echo htmlspecialchars($friend['display_name'] ?: $friend['username']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
                <button type="submit" name="create_group" class="btn btn-primary"><?php echo t('create_group', '创建群聊'); ?></button>
            </form>
        </div>
    </div>
    
    <?php echo get_bottom_nav('me'); ?>
</body>
</html>
