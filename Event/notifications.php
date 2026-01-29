<?php
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/flash.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.html');
    exit;
}

$db = new Database();
$conn = $db->getConnection();
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'mark_read') {
        $notification_id = intval($_POST['id'] ?? 0);
        
        if ($notification_id > 0) {
            $stmt = $conn->prepare("UPDATE notifications SET is_read = TRUE WHERE id = ? AND user_id = ?");
            if ($stmt) {
                $stmt->bind_param("ii", $notification_id, $user_id);
                if ($stmt->execute()) {
                    setFlashMessage('success', 'Notification marked as read');
                }
                $stmt->close();
            }
        } else {
            // Mark all as read
            $stmt = $conn->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $user_id);
                if ($stmt->execute()) {
                    setFlashMessage('success', 'All notifications marked as read');
                }
                $stmt->close();
            }
        }
        header('Location: notifications.php');
        exit;
        
    } elseif ($action === 'delete') {
        $notification_id = intval($_POST['id'] ?? 0);
        
        if ($notification_id > 0) {
            $stmt = $conn->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
            if ($stmt) {
                $stmt->bind_param("ii", $notification_id, $user_id);
                if ($stmt->execute()) {
                    setFlashMessage('success', 'Notification deleted');
                }
                $stmt->close();
            }
        }
        header('Location: notifications.php');
        exit;
    }
}

// Get notifications
$sql = "SELECT n.*, e.title as event_title 
        FROM notifications n
        LEFT JOIN events e ON n.event_id = e.id
        WHERE n.user_id = ?
        ORDER BY n.created_at DESC
        LIMIT 100";
$stmt = $conn->prepare($sql);
$notifications = [];
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $notifications[] = $row;
    }
    $stmt->close();
}

// Get unread count
$count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
$unread_count = 0;
if ($count_stmt) {
    $count_stmt->bind_param("i", $user_id);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $unread_count = $count_result->fetch_assoc()['count'];
    $count_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - Event Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .notification-card { 
            border: 1px solid #ddd; 
            padding: 15px; 
            margin-bottom: 15px; 
            border-radius: 5px; 
            background: #fff;
        }
        .notification-card.unread { 
            background: #e7f3ff; 
            border-left: 4px solid #007bff; 
        }
        .notification-card.read { 
            background: #f8f9fa; 
            opacity: 0.8; 
        }
        .notification-header { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 10px; 
        }
        .notification-title { 
            font-weight: bold; 
            font-size: 16px; 
            margin: 0; 
        }
        .notification-type { 
            padding: 3px 8px; 
            border-radius: 3px; 
            font-size: 12px; 
            font-weight: bold; 
        }
        .type-success { background: #d4edda; color: #155724; }
        .type-info { background: #d1ecf1; color: #0c5460; }
        .type-warning { background: #fff3cd; color: #856404; }
        .type-error { background: #f8d7da; color: #721c24; }
        .notification-message { 
            color: #666; 
            margin: 10px 0; 
        }
        .notification-meta { 
            font-size: 12px; 
            color: #999; 
        }
        .notification-actions { 
            margin-top: 10px; 
        }
        .notification-actions button, .notification-actions a { 
            margin-right: 5px; 
        }
        .alert { padding: 15px; margin-bottom: 20px; border-radius: 5px; }
        .alert-success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .page-header { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 20px; 
        }
    </style>
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="container" style="max-width: 1200px; margin: 20px auto; padding: 20px;">
        <div class="page-header">
            <div>
                <h1>Notifications</h1>
                <p style="color: #666; margin: 5px 0;">You have <strong><?php echo $unread_count; ?></strong> unread notification<?php echo $unread_count != 1 ? 's' : ''; ?></p>
            </div>
            <?php if ($unread_count > 0): ?>
                <form method="POST" action="notifications.php" style="display: inline;">
                    <input type="hidden" name="action" value="mark_read">
                    <input type="hidden" name="id" value="0">
                    <button type="submit" class="btn btn-secondary">Mark All as Read</button>
                </form>
            <?php endif; ?>
        </div>
        
        <?php displayFlashMessage(); ?>
        
        <?php if (empty($notifications)): ?>
            <div style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 5px;">
                <p style="font-size: 18px; color: #666;">No notifications yet.</p>
            </div>
        <?php else: ?>
            <?php foreach ($notifications as $notif): ?>
                <div class="notification-card <?php echo $notif['is_read'] ? 'read' : 'unread'; ?>">
                    <div class="notification-header">
                        <h3 class="notification-title"><?php echo htmlspecialchars($notif['title']); ?></h3>
                        <span class="notification-type type-<?php echo $notif['type']; ?>">
                            <?php echo ucfirst($notif['type']); ?>
                        </span>
                    </div>
                    <div class="notification-message">
                        <?php echo htmlspecialchars($notif['message']); ?>
                    </div>
                    <?php if ($notif['event_title']): ?>
                        <div class="notification-meta">
                            <strong>Event:</strong> <?php echo htmlspecialchars($notif['event_title']); ?>
                        </div>
                    <?php endif; ?>
                    <div class="notification-meta">
                        <strong>Date:</strong> <?php echo date('Y-m-d H:i:s', strtotime($notif['created_at'])); ?>
                    </div>
                    <div class="notification-actions">
                        <?php if (!$notif['is_read']): ?>
                            <form method="POST" action="notifications.php" style="display: inline;">
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="id" value="<?php echo $notif['id']; ?>">
                                <button type="submit" class="btn btn-primary btn-sm">Mark as Read</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" action="notifications.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this notification?');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo $notif['id']; ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>

