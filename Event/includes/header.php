<?php
// Get unread notification count for header
$notification_count = 0;
if (isset($_SESSION['user_id'])) {
    try {
        if (!isset($conn)) {
            require_once __DIR__ . '/../config/db.php';
            $db = new Database();
            $conn = $db->getConnection();
        }
        $count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
        if ($count_stmt) {
            $count_stmt->bind_param("i", $_SESSION['user_id']);
            $count_stmt->execute();
            $count_result = $count_stmt->get_result();
            $notification_count = $count_result->fetch_assoc()['count'];
            $count_stmt->close();
        }
    } catch (Exception $e) {
        // Silently fail if database connection fails
        $notification_count = 0;
    }
}
?>
<nav class="navbar" style="background: #333; color: white; padding: 15px 20px; margin-bottom: 20px;">
    <div style="display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto;">
        <div>
            <h1 style="margin: 0; font-size: 24px;">Event Management System</h1>
        </div>
        <div style="display: flex; gap: 20px; align-items: center;">
            <a href="index.php" style="color: white; text-decoration: none;">Dashboard</a>
            <a href="events.php" style="color: white; text-decoration: none;">Events</a>
            <a href="tasks.php" style="color: white; text-decoration: none;">Tasks</a>
            <a href="registrations.php" style="color: white; text-decoration: none;">My Registrations</a>
            <a href="notifications.php" style="color: white; text-decoration: none; position: relative;">
                Notifications
                <?php if ($notification_count > 0): ?>
                    <span style="background: #dc3545; color: white; border-radius: 50%; padding: 2px 6px; font-size: 12px; margin-left: 5px; position: absolute; top: -8px; right: -15px;"><?php echo $notification_count; ?></span>
                <?php endif; ?>
            </a>
            <span style="color: #ccc;"><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'User'); ?> (<?php echo htmlspecialchars($_SESSION['role'] ?? 'participant'); ?>)</span>
            <a href="logout.php" style="color: white; text-decoration: none; padding: 5px 15px; background: #dc3545; border-radius: 3px;">Logout</a>
        </div>
    </div>
</nav>

