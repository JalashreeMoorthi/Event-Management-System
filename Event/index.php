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

// Get dashboard statistics
$stats = [];

// Total events
if ($role === 'admin') {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM events");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        $stats['total_events'] = $result->fetch_assoc()['count'];
        $stmt->close();
    }
} elseif ($role === 'organizer') {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM events WHERE organizer_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $stats['total_events'] = $result->fetch_assoc()['count'];
        $stmt->close();
    }
} else {
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM events WHERE status IN ('published', 'ongoing')");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        $stats['total_events'] = $result->fetch_assoc()['count'];
        $stmt->close();
    }
}

// My registrations
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM event_registrations WHERE participant_id = ? AND status = 'confirmed'");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['my_registrations'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

// My tasks
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM tasks WHERE assigned_to = ? AND status != 'completed'");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['my_tasks'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

// Unread notifications
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $stats['unread_notifications'] = $result->fetch_assoc()['count'];
    $stmt->close();
}

// Get upcoming events
if ($role === 'admin') {
    $sql = "SELECT e.* FROM events e WHERE e.start_date >= NOW() ORDER BY e.start_date ASC LIMIT 5";
    $stmt = $conn->prepare($sql);
} elseif ($role === 'organizer') {
    $sql = "SELECT e.* FROM events e WHERE e.organizer_id = ? AND e.start_date >= NOW() ORDER BY e.start_date ASC LIMIT 5";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
    }
} else {
    $sql = "SELECT e.* FROM events e WHERE e.status IN ('published', 'ongoing') AND e.start_date >= NOW() ORDER BY e.start_date ASC LIMIT 5";
    $stmt = $conn->prepare($sql);
}

$upcoming_events = [];
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $upcoming_events[] = $row;
    }
    $stmt->close();
}

// Get recent tasks
$sql = "SELECT t.*, e.title as event_title FROM tasks t 
        LEFT JOIN events e ON t.event_id = e.id 
        WHERE t.assigned_to = ? 
        ORDER BY t.created_at DESC LIMIT 5";
$stmt = $conn->prepare($sql);
$recent_tasks = [];
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $recent_tasks[] = $row;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Event Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: #f8f9fa; padding: 20px; border-radius: 5px; text-align: center; }
        .stat-card h3 { font-size: 36px; margin: 0; color: #007bff; }
        .stat-card p { margin: 10px 0 0 0; color: #666; }
        .dashboard-sections { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .section { background: #f8f9fa; padding: 20px; border-radius: 5px; }
        .section h3 { margin-top: 0; }
        .event-list, .task-list { margin-top: 15px; }
        .event-item, .task-item { padding: 10px; margin-bottom: 10px; background: white; border-radius: 3px; border-left: 3px solid #007bff; }
        .alert { padding: 15px; margin-bottom: 20px; border-radius: 5px; }
        .alert-success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .btn-close { float: right; background: none; border: none; font-size: 20px; cursor: pointer; }
    </style>
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="container" style="max-width: 1200px; margin: 20px auto; padding: 20px;">
        <h1>Dashboard</h1>
        
        <?php displayFlashMessage(); ?>
        
        <div class="stats-grid">
            <div class="stat-card">
                <h3><?php echo $stats['total_events'] ?? 0; ?></h3>
                <p>Total Events</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $stats['my_registrations'] ?? 0; ?></h3>
                <p>My Registrations</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $stats['my_tasks'] ?? 0; ?></h3>
                <p>My Tasks</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $stats['unread_notifications'] ?? 0; ?></h3>
                <p>Unread Notifications</p>
            </div>
        </div>
        
        <div class="dashboard-sections">
            <div class="section">
                <h3>Upcoming Events</h3>
                <div class="event-list">
                    <?php if (empty($upcoming_events)): ?>
                        <p>No upcoming events.</p>
                    <?php else: ?>
                        <?php foreach ($upcoming_events as $event): ?>
                            <div class="event-item">
                                <strong><?php echo htmlspecialchars($event['title']); ?></strong><br>
                                <small><?php echo date('Y-m-d H:i', strtotime($event['start_date'])); ?> - <?php echo htmlspecialchars($event['location'] ?? 'N/A'); ?></small>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="section">
                <h3>Recent Tasks</h3>
                <div class="task-list">
                    <?php if (empty($recent_tasks)): ?>
                        <p>No recent tasks.</p>
                    <?php else: ?>
                        <?php foreach ($recent_tasks as $task): ?>
                            <div class="task-item">
                                <strong><?php echo htmlspecialchars($task['title']); ?></strong><br>
                                <small>Event: <?php echo htmlspecialchars($task['event_title'] ?? 'N/A'); ?> | Status: <?php echo ucfirst($task['status']); ?></small>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>
