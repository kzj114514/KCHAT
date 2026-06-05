<?php
include 'config.php';
include 'bottom_nav.php';

// 检查管理员权限
if (!isset($_SESSION['user_id']) || !$_SESSION['is_admin']) {
    die("无权访问");
}

// 分页设置
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 50; // 每页显示50条
$offset = ($page - 1) * $per_page;

// 获取用户总数
$total_users = $pdo->query("SELECT COUNT(*) FROM chat_users")->fetchColumn();
$total_pages = ceil($total_users / $per_page);

// 获取分页用户数据
$users_stmt = $pdo->prepare("
    SELECT id, username, display_name, avatar, is_admin, is_banned, created_at, registration_ip 
    FROM chat_users 
    ORDER BY created_at DESC 
    LIMIT ? OFFSET ?
");
$users_stmt->bindValue(1, $per_page, PDO::PARAM_INT);
$users_stmt->bindValue(2, $offset, PDO::PARAM_INT);
$users_stmt->execute();
$users = $users_stmt->fetchAll();

// 处理批量删除
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'batch_delete':
                if (isset($_POST['user_ids']) && is_array($_POST['user_ids'])) {
                    $user_ids = array_map('intval', $_POST['user_ids']);
                    $placeholders = str_repeat('?,', count($user_ids) - 1) . '?';
                    
                    // 只删除非管理员用户
                    $stmt = $pdo->prepare("DELETE FROM chat_users WHERE id IN ($placeholders) AND is_admin = 0");
                    $stmt->execute($user_ids);
                    $deleted_count = $stmt->rowCount();
                    
                    $message = "成功删除 {$deleted_count} 个用户";
                    
                    // 重新获取用户数据
                    $users_stmt->execute();
                    $users = $users_stmt->fetchAll();
                } else {
                    $error = "请选择要删除的用户";
                }
                break;
                
            case 'cleanup_recent':
                $hours = intval($_POST['hours']);
                if ($hours > 0) {
                    $stmt = $pdo->prepare("DELETE FROM chat_users WHERE created_at > DATE_SUB(NOW(), INTERVAL ? HOUR) AND is_admin = 0");
                    $stmt->execute([$hours]);
                    $deleted_count = $stmt->rowCount();
                    
                    $message = "成功删除 {$deleted_count} 个最近{$hours}小时内注册的非管理员用户";
                    
                    // 重新获取用户数据
                    $users_stmt->execute();
                    $users = $users_stmt->fetchAll();
                }
                break;
                
            case 'delete_all_non_admin':
                $stmt = $pdo->prepare("DELETE FROM chat_users WHERE is_admin = 0");
                $stmt->execute();
                $deleted_count = $stmt->rowCount();
                
                $message = "成功删除 {$deleted_count} 个非管理员用户";
                
                // 重新获取用户数据
                $users_stmt->execute();
                $users = $users_stmt->fetchAll();
                break;
        }
    }
}

// 获取统计数据
$total_non_admin = $pdo->query("SELECT COUNT(*) FROM chat_users WHERE is_admin = 0")->fetchColumn();
$total_admins = $pdo->query("SELECT COUNT(*) FROM chat_users WHERE is_admin = 1")->fetchColumn();
$banned_users = $pdo->query("SELECT COUNT(*) FROM chat_users WHERE is_banned = 1")->fetchColumn();
$recent_24h = $pdo->query("SELECT COUNT(*) FROM chat_users WHERE created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>批量用户清理 - 管理员工具</title>
    <link rel="stylesheet" href="styles.css">
    <?php include 'notification_component.php'; ?>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            background: #f5f5f5;
            padding: 0;
            padding-bottom: 80px;
            line-height: 1.4;
        }
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            overflow: hidden;
        }
        .header {
            background: #444;
            color: white;
            padding: 20px;
        }
        .header h1 {
            margin: 0;
            font-size: 24px;
            font-weight: 600;
        }
        .nav {
            background: #666;
            padding: 10px 20px;
        }
        .nav a {
            color: white;
            text-decoration: none;
            margin-right: 20px;
            padding: 5px 10px;
            transition: all 0.2s;
        }
        .nav a:hover {
            background: #444;
        }
        .content {
            padding: 20px;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: #fafafa;
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .stat-number {
            font-size: 24px;
            font-weight: 600;
            color: #444;
        }
        .stat-label {
            color: #888;
            font-size: 14px;
        }
        .actions {
            background: #fafafa;
            padding: 20px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            margin-bottom: 20px;
        }
        .action-group {
            margin-bottom: 15px;
        }
        .action-group h3 {
            margin-bottom: 10px;
            color: #444;
            font-weight: 600;
        }
        .btn {
            padding: 8px 16px;
            border: 1px solid #444;
            border-radius: 4px;
            background: white;
            color: #444;
            cursor: pointer;
            margin-right: 10px;
            margin-bottom: 10px;
            font-size: 14px;
            transition: all 0.2s;
        }
        .btn:hover {
            background: #444;
            color: white;
        }
        .message {
            padding: 14px;
            margin-bottom: 15px;
            background: #fafafa;
            color: #444;
            border-left: 3px solid #444;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            font-size: 14px;
        }
        th, td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }
        th {
            background: #fafafa;
            font-weight: 600;
            color: #444;
        }
        tr:hover {
            background: #fafafa;
        }
        .checkbox-cell {
            width: 30px;
            text-align: center;
        }
        .user-avatar {
            width: 30px;
            height: 30px;
            object-fit: cover;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
        }
        .badge {
            display: inline-block;
            padding: 2px 6px;
            font-size: 11px;
            font-weight: 500;
            background: #f5f5f5;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            color: #666;
        }
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-top: 20px;
        }
        .pagination a, .pagination span {
            padding: 8px 12px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            text-decoration: none;
            color: #444;
            transition: all 0.2s;
        }
        .pagination a:hover {
            background: #444;
            color: white;
            border-color: #444;
        }
        .pagination .current {
            background: #444;
            color: white;
            border-color: #444;
        }
        .batch-actions {
            background: #fafafa;
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            margin-bottom: 15px;
        }
        .form-inline {
            display: inline-block;
            margin-right: 10px;
        }
        select, input[type="number"] {
            padding: 6px 10px;
            border: 1px solid #e0e0e0;
            border-radius: 4px;
            margin-right: 10px;
        }
        .mobile-optimized {
            overflow-x: auto;
        }
    </style>
</head>
<body>
    <!-- 页面头部 -->
    <header class="page-header">
        <div style="display: flex; align-items: center; gap: 10px;">
            <a href="admin.php" style="color: white; text-decoration: none; font-size: 20px;">←</a>
            <h1 style="font-size: 18px; margin: 0;">批量用户清理工具</h1>
        </div>
        <div class="header-actions"></div>
    </header>
    
    <div class="container">
        
        <div class="content">
            <?php if (isset($message)): ?>
                <div class="message"><?php echo $message; ?></div>
            <?php endif; ?>
            <?php if (isset($error)): ?>
                <div class="message"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- 统计信息 -->
            <div class="stats">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $total_users; ?></div>
                    <div class="stat-label">总用户数</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $total_non_admin; ?></div>
                    <div class="stat-label">普通用户</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $total_admins; ?></div>
                    <div class="stat-label">管理员</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $banned_users; ?></div>
                    <div class="stat-label">封禁用户</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $recent_24h; ?></div>
                    <div class="stat-label">24小时内注册</div>
                </div>
            </div>
            
            <!-- 批量操作 -->
            <div class="actions">
                <div class="action-group">
                    <h3>快速清理</h3>
                    <form method="POST" class="form-inline" onsubmit="return confirm('确定要删除最近指定时间内注册的非管理员用户吗？')">
                        <input type="hidden" name="action" value="cleanup_recent">
                        删除最近
                        <select name="hours" required>
                            <option value="1">1小时</option>
                            <option value="6">6小时</option>
                            <option value="24" selected>24小时</option>
                            <option value="72">72小时</option>
                            <option value="168">7天</option>
                        </select>
                        内注册的非管理员用户
                        <button type="submit" class="btn">执行清理</button>
                    </form>
                </div>
                
                <div class="action-group">
                    <h3>危险操作</h3>
                    <form method="POST" class="form-inline" onsubmit="return confirm('确定要删除所有非管理员用户吗？此操作不可撤销！')">
                        <input type="hidden" name="action" value="delete_all_non_admin">
                        <button type="submit" class="btn">删除所有非管理员用户</button>
                    </form>
                </div>
            </div>
            
            <!-- 批量选择操作 -->
            <div class="batch-actions">
                <form method="POST" id="batchForm">
                    <input type="hidden" name="action" value="batch_delete">
                    <button type="button" class="btn" onclick="selectAll()">全选</button>
                    <button type="button" class="btn" onclick="selectAllNonAdmin()">全选非管理员</button>
                    <button type="button" class="btn" onclick="deselectAll()">取消全选</button>
                    <button type="submit" class="btn" onclick="return confirmBatchDelete()">删除选中用户</button>
                    <span id="selectedCount" style="margin-left: 15px; color: #666;">已选择 0 个用户</span>
                </form>
            </div>
            
            <!-- 用户列表 -->
            <div class="mobile-optimized">
                <table>
                    <thead>
                        <tr>
                            <th class="checkbox-cell">
                                <input type="checkbox" id="selectAllCheckbox" onchange="toggleAll()">
                            </th>
                            <th>ID</th>
                            <th>用户名</th>
                            <th>显示名称</th>
                            <th>状态</th>
                            <th>注册时间</th>
                            <th>注册IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td class="checkbox-cell">
                                <input type="checkbox" name="user_ids[]" value="<?php echo $user['id']; ?>" 
                                       class="user-checkbox" 
                                       <?php echo $user['is_admin'] ? 'disabled' : ''; ?>
                                       onchange="updateSelectedCount()">
                            </td>
                            <td><?php echo $user['id']; ?></td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <?php if ($user['avatar']): ?>
                                        <img src="<?php echo $user['avatar']; ?>" alt="头像" class="user-avatar">
                                    <?php else: ?>
                                        <div class="user-avatar" style="background: #e0e0e0; display: flex; align-items: center; justify-content: center; color: #666; font-size: 12px;">
                                            U
                                        </div>
                                    <?php endif; ?>
                                    <?php echo htmlspecialchars($user['username']); ?>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($user['display_name'] ?: $user['username']); ?></td>
                            <td>
                                <?php if ($user['is_admin']): ?>
                                    <span class="badge">管理员</span>
                                <?php endif; ?>
                                <?php if ($user['is_banned']): ?>
                                    <span class="badge">已封禁</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $user['created_at']; ?></td>
                            <td><?php echo htmlspecialchars($user['registration_ip'] ?: 'N/A'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- 分页 -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?>">上一页</a>
                <?php endif; ?>
                
                <?php 
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);
                
                if ($start_page > 1) {
                    echo '<a href="?page=1">1</a>';
                    if ($start_page > 2) echo '<span>...</span>';
                }
                
                for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <?php if ($i == $page): ?>
                        <span class="current"><?php echo $i; ?></span>
                    <?php else: ?>
                        <a href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                
                <?php if ($end_page < $total_pages): ?>
                    if ($end_page < $total_pages - 1) echo '<span>...</span>';
                    echo '<a href="?page=' . $total_pages . '">' . $total_pages . '</a>';
                <?php endif; ?>
                
                <?php if ($page < $total_pages): ?>
                    <a href="?page=<?php echo $page + 1; ?>">下一页</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // 全选/取消全选
        function toggleAll() {
            const selectAll = document.getElementById('selectAllCheckbox');
            const checkboxes = document.querySelectorAll('.user-checkbox:not(:disabled)');
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
            });
            updateSelectedCount();
        }
        
        // 全选非管理员
        function selectAllNonAdmin() {
            const checkboxes = document.querySelectorAll('.user-checkbox:not(:disabled)');
            checkboxes.forEach(checkbox => {
                checkbox.checked = true;
            });
            document.getElementById('selectAllCheckbox').checked = true;
            updateSelectedCount();
        }
        
        // 全选
        function selectAll() {
            const checkboxes = document.querySelectorAll('.user-checkbox');
            checkboxes.forEach(checkbox => {
                if (!checkbox.disabled) {
                    checkbox.checked = true;
                }
            });
            document.getElementById('selectAllCheckbox').checked = true;
            updateSelectedCount();
        }
        
        // 取消全选
        function deselectAll() {
            const checkboxes = document.querySelectorAll('.user-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = false;
            });
            document.getElementById('selectAllCheckbox').checked = false;
            updateSelectedCount();
        }
        
        // 更新选中数量
        function updateSelectedCount() {
            const selected = document.querySelectorAll('.user-checkbox:checked').length;
            document.getElementById('selectedCount').textContent = `已选择 ${selected} 个用户`;
            
            // 更新全选checkbox状态
            const total = document.querySelectorAll('.user-checkbox:not(:disabled)').length;
            const selectedAll = document.querySelectorAll('.user-checkbox:not(:disabled):checked').length;
            document.getElementById('selectAllCheckbox').checked = selectedAll === total && total > 0;
            document.getElementById('selectAllCheckbox').indeterminate = selectedAll > 0 && selectedAll < total;
        }
        
        // 确认批量删除
        function confirmBatchDelete() {
            const selected = document.querySelectorAll('.user-checkbox:checked').length;
            if (selected === 0) {
                alert('请选择要删除的用户');
                return false;
            }
            return confirm(`确定要删除选中的 ${selected} 个用户吗？此操作不可撤销！`);
        }
        
        // 页面加载时初始化
        document.addEventListener('DOMContentLoaded', function() {
            updateSelectedCount();
        });
    </script>
    
    <?php echo get_bottom_nav('me'); ?>
</body>
</html>
