<?php
include 'config.php';

if (!$is_logged_in) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

$success = '';
$error = '';

function generateGroupCode() {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 8; $i++) {
        $code .= $chars[rand(0, strlen($chars) - 1)];
    }
    return $code;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['create_group'])) {
        $group_name = trim($_POST['group_name']);
        if (!empty($group_name)) {
            try {
                $pdo->beginTransaction();
                
                $group_code = generateGroupCode();
                $stmt = $pdo->prepare("INSERT INTO chat_groups (group_name, group_code, creator_id) VALUES (?, ?, ?)");
                $stmt->execute([$group_name, $group_code, $user_id]);
                $group_id = $pdo->lastInsertId();
                
                $stmt = $pdo->prepare("INSERT INTO group_members (group_id, user_id, is_admin) VALUES (?, ?, TRUE)");
                $stmt->execute([$group_id, $user_id]);
                
                $pdo->commit();
                $success = "群组创建成功！群码：$group_code";
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "创建失败";
            }
        }
    } elseif (isset($_POST['join_group'])) {
        $group_code = strtoupper(trim($_POST['group_code']));
        if (!empty($group_code)) {
            $stmt = $pdo->prepare("SELECT id FROM chat_groups WHERE group_code = ?");
            $stmt->execute([$group_code]);
            $group = $stmt->fetch();
            
            if ($group) {
                $group_id = $group['id'];
                try {
                    $stmt = $pdo->prepare("INSERT INTO group_members (group_id, user_id) VALUES (?, ?)");
                    $stmt->execute([$group_id, $user_id]);
                    $success = "成功加入群组！";
                } catch (PDOException $e) {
                    $error = "您已经在该群中了";
                }
            } else {
                $error = "群码无效";
            }
        }
    } elseif (isset($_POST['leave_group'])) {
        $group_id = (int)$_POST['leave_group'];
        $stmt = $pdo->prepare("SELECT creator_id FROM chat_groups WHERE id = ?");
        $stmt->execute([$group_id]);
        $group = $stmt->fetch();
        
        if ($group && $group['creator_id'] == $user_id) {
            $error = "群主不能退出群组，请先转让或解散";
        } else {
            $stmt = $pdo->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ?");
            $stmt->execute([$group_id, $user_id]);
            $success = "已退出群组";
        }
    }
}

$stmt = $pdo->prepare("
    SELECT g.*, 
           (SELECT COUNT(*) FROM group_members WHERE group_id = g.id) as member_count,
           gm.is_admin
    FROM chat_groups g
    JOIN group_members gm ON g.id = gm.group_id
    WHERE gm.user_id = ?
    ORDER BY g.created_at DESC
");
$stmt->execute([$user_id]);
$my_groups = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>群组 - CC聊天室</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; padding: 20px; }
        .container { max-width: 900px; margin: 0 auto; }
        .header { background: white; padding: 20px; border-radius: 15px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        .header h1 { color: #333; }
        .btn { padding: 10px 20px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; text-decoration: none; display: inline-block; transition: all 0.3s; }
        .btn-primary { background: linear-gradient(135deg, #667eea, #764ba2); color: white; }
        .btn-success { background: #28a745; color: white; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(0,0,0,0.2); }
        .card { background: white; padding: 20px; border-radius: 15px; margin-bottom: 20px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        .card h2 { color: #333; margin-bottom: 15px; border-bottom: 2px solid #667eea; padding-bottom: 10px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; color: #333; }
        .form-group input { width: 100%; padding: 12px 15px; border: 2px solid #e1e1e1; border-radius: 8px; font-size: 14px; }
        .form-group input:focus { border-color: #667eea; outline: none; }
        .form-inline { display: flex; gap: 10px; }
        .form-inline input { flex: 1; }
        .group-list { display: grid; gap: 15px; }
        .group-item { display: flex; align-items: center; padding: 15px; background: #f8f9fa; border-radius: 10px; gap: 15px; }
        .group-icon { width: 50px; height: 50px; border-radius: 10px; background: linear-gradient(135deg, #667eea, #764ba2); display: flex; align-items: center; justify-content: center; color: white; font-size: 24px; }
        .group-info { flex: 1; }
        .group-name { font-weight: bold; color: #333; font-size: 16px; }
        .group-meta { color: #666; font-size: 14px; margin-top: 5px; }
        .group-code { background: #e9ecef; padding: 2px 8px; border-radius: 4px; font-family: monospace; margin-left: 10px; }
        .group-actions { display: flex; gap: 10px; }
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .empty-state { text-align: center; color: #666; padding: 40px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>👥 群组管理</h1>
            <a href="chat.php" class="btn btn-secondary">返回聊天室</a>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="card">
            <h2>➕ 创建新群组</h2>
            <form method="POST">
                <div class="form-group">
                    <label>群组名称</label>
                    <input type="text" name="group_name" placeholder="输入群组名称" required>
                </div>
                <button type="submit" name="create_group" class="btn btn-primary">创建群组</button>
            </form>
        </div>

        <div class="card">
            <h2>🔗 加入群组</h2>
            <form method="POST">
                <div class="form-inline">
                    <input type="text" name="group_code" placeholder="输入8位群码" maxlength="8" required style="text-transform: uppercase;">
                    <button type="submit" name="join_group" class="btn btn-success">加入</button>
                </div>
            </form>
        </div>

        <div class="card">
            <h2>📋 我的群组 (<?php echo count($my_groups); ?>)</h2>
            <?php if (empty($my_groups)): ?>
                <div class="empty-state">还没有加入任何群组，创建或加入一个吧！</div>
            <?php else: ?>
                <div class="group-list">
                    <?php foreach ($my_groups as $group): ?>
                        <div class="group-item">
                            <div class="group-icon">👥</div>
                            <div class="group-info">
                                <div class="group-name">
                                    <?php echo htmlspecialchars($group['group_name']); ?>
                                    <?php if ($group['is_admin']): ?><span style="color: #ffc107; margin-left: 8px;">👑 管理员</span><?php endif; ?>
                                </div>
                                <div class="group-meta">
                                    <?php echo $group['member_count']; ?> 成员 · 
                                    群码：<span class="group-code"><?php echo htmlspecialchars($group['group_code']); ?></span>
                                </div>
                            </div>
                            <div class="group-actions">
                                <a href="group_chat.php?group_id=<?php echo $group['id']; ?>" class="btn btn-primary">进入群聊</a>
                                <form method="POST">
                                    <input type="hidden" name="leave_group" value="<?php echo $group['id']; ?>">
                                    <button type="submit" class="btn btn-danger" onclick="return confirm('确定要退出群组吗？');">退出</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
