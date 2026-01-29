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

// Get tasks
if ($role === 'admin') {
    $sql = "SELECT t.*, e.title as event_title, u.full_name as assigned_to_name 
            FROM tasks t 
            LEFT JOIN events e ON t.event_id = e.id 
            LEFT JOIN users u ON t.assigned_to = u.id 
            ORDER BY t.created_at DESC";
    $stmt = $conn->prepare($sql);
} elseif ($role === 'organizer') {
    $sql = "SELECT t.*, e.title as event_title, u.full_name as assigned_to_name 
            FROM tasks t 
            LEFT JOIN events e ON t.event_id = e.id 
            LEFT JOIN users u ON t.assigned_to = u.id 
            WHERE e.organizer_id = ? OR t.assigned_to = ?
            ORDER BY t.created_at DESC";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("ii", $user_id, $user_id);
    }
} else {
    $sql = "SELECT t.*, e.title as event_title, u.full_name as assigned_to_name 
            FROM tasks t 
            LEFT JOIN events e ON t.event_id = e.id 
            LEFT JOIN users u ON t.assigned_to = u.id 
            WHERE t.assigned_to = ?
            ORDER BY t.created_at DESC";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
    }
}

$tasks = [];
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $tasks[] = $row;
    }
    $stmt->close();
}

// Get events for filter
$events_sql = "SELECT id, title FROM events ORDER BY title";
$events_stmt = $conn->prepare($events_sql);
$events_list = [];
if ($events_stmt) {
    $events_stmt->execute();
    $events_result = $events_stmt->get_result();
    while ($row = $events_result->fetch_assoc()) {
        $events_list[] = $row;
    }
    $events_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tasks - Event Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .task-card { border: 1px solid #ddd; padding: 15px; margin-bottom: 15px; border-radius: 5px; }
        .alert { padding: 15px; margin-bottom: 20px; border-radius: 5px; }
        .alert-success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="container" style="max-width: 1200px; margin: 20px auto; padding: 20px;">
        <h1>Tasks</h1>
        
        <?php displayFlashMessage(); ?>
        
        <?php if (empty($tasks)): ?>
            <p>No tasks found.</p>
        <?php else: ?>
            <?php foreach ($tasks as $task): ?>
                <div class="task-card">
                    <h3><?php echo htmlspecialchars($task['title']); ?></h3>
                    <p><strong>Event:</strong> <?php echo htmlspecialchars($task['event_title'] ?? 'N/A'); ?></p>
                    <p><strong>Status:</strong> <?php echo ucfirst(str_replace('_', ' ', $task['status'])); ?></p>
                    <p><strong>Priority:</strong> <?php echo ucfirst($task['priority']); ?></p>
                    <p><strong>Assigned To:</strong> <?php echo htmlspecialchars($task['assigned_to_name'] ?? 'Unassigned'); ?></p>
                    <?php if ($task['due_date']): ?>
                        <p><strong>Due Date:</strong> <?php echo date('Y-m-d H:i', strtotime($task['due_date'])); ?></p>
                    <?php endif; ?>
                    <?php if ($task['description']): ?>
                        <p><?php echo htmlspecialchars($task['description']); ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>

