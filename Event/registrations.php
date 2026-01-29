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
    
    if ($action === 'register') {
        $event_id = intval($_POST['event_id'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        
        if ($event_id <= 0) {
            setFlashMessage('danger', 'Invalid event ID');
            header('Location: events.php');
            exit;
        }
        
        // Check if event exists and is available
        $event_stmt = $conn->prepare("SELECT id, max_participants, status FROM events WHERE id = ?");
        if ($event_stmt) {
            $event_stmt->bind_param("i", $event_id);
            $event_stmt->execute();
            $event_result = $event_stmt->get_result();
            
            if ($event_result->num_rows === 0) {
                setFlashMessage('danger', 'Event not found');
                $event_stmt->close();
                header('Location: events.php');
                exit;
            }
            
            $event = $event_result->fetch_assoc();
            if ($event['status'] !== 'published' && $event['status'] !== 'ongoing') {
                setFlashMessage('danger', 'Event is not available for registration');
                $event_stmt->close();
                header('Location: events.php');
                exit;
            }
            
            // Check if already registered
            $check_stmt = $conn->prepare("SELECT id FROM event_registrations WHERE event_id = ? AND participant_id = ?");
            if ($check_stmt) {
                $check_stmt->bind_param("ii", $event_id, $user_id);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                
                if ($check_result->num_rows > 0) {
                    setFlashMessage('danger', 'Already registered for this event');
                    $check_stmt->close();
                    $event_stmt->close();
                    header('Location: events.php');
                    exit;
                }
                $check_stmt->close();
            }
            
            // Check capacity
            if ($event['max_participants'] > 0) {
                $count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM event_registrations WHERE event_id = ? AND status = 'confirmed'");
                if ($count_stmt) {
                    $count_stmt->bind_param("i", $event_id);
                    $count_stmt->execute();
                    $count_result = $count_stmt->get_result();
                    $count = $count_result->fetch_assoc()['count'];
                    $count_stmt->close();
                    
                    if ($count >= $event['max_participants']) {
                        setFlashMessage('danger', 'Event is full');
                        $event_stmt->close();
                        header('Location: events.php');
                        exit;
                    }
                }
            }
            $event_stmt->close();
            
            // Create registration
            $stmt = $conn->prepare("INSERT INTO event_registrations (event_id, participant_id, notes, status) VALUES (?, ?, ?, 'confirmed')");
            if ($stmt) {
                $stmt->bind_param("iis", $event_id, $user_id, $notes);
                if ($stmt->execute()) {
                    // Get event details for notification
                    $event_detail_stmt = $conn->prepare("SELECT organizer_id, title FROM events WHERE id = ?");
                    if ($event_detail_stmt) {
                        $event_detail_stmt->bind_param("i", $event_id);
                        $event_detail_stmt->execute();
                        $event_detail_result = $event_detail_stmt->get_result();
                        if ($event_detail_result->num_rows > 0) {
                            $event_data = $event_detail_result->fetch_assoc();
                            
                            // Create notification for organizer
                            $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, event_id, title, message, type) VALUES (?, ?, ?, ?, 'success')");
                            if ($notif_stmt) {
                                $notif_title = "New Registration";
                                $notif_message = ($_SESSION['full_name'] ?? 'A user') . " registered for " . $event_data['title'];
                                $notif_stmt->bind_param("iiss", $event_data['organizer_id'], $event_id, $notif_title, $notif_message);
                                $notif_stmt->execute();
                                $notif_stmt->close();
                            }
                            
                            // Create notification for all admins
                            $admin_check = $conn->prepare("SELECT id FROM users WHERE role = 'admin'");
                            if ($admin_check) {
                                $admin_check->execute();
                                $admin_result = $admin_check->get_result();
                                while ($admin = $admin_result->fetch_assoc()) {
                                    // Don't notify admin if they are the organizer
                                    if ($admin['id'] != $event_data['organizer_id']) {
                                        $admin_notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, event_id, title, message, type) VALUES (?, ?, ?, ?, 'info')");
                                        if ($admin_notif_stmt) {
                                            $admin_notif_title = "New Event Registration";
                                            $admin_notif_message = ($_SESSION['full_name'] ?? 'A user') . " registered for event: " . $event_data['title'];
                                            $admin_notif_stmt->bind_param("iiss", $admin['id'], $event_id, $admin_notif_title, $admin_notif_message);
                                            $admin_notif_stmt->execute();
                                            $admin_notif_stmt->close();
                                        }
                                    }
                                }
                                $admin_check->close();
                            }
                            
                            // Create notification for the user who registered
                            $user_notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, event_id, title, message, type) VALUES (?, ?, ?, ?, 'success')");
                            if ($user_notif_stmt) {
                                $user_notif_title = "Registration Confirmed";
                                $user_notif_message = "You have successfully registered for " . $event_data['title'];
                                $user_notif_stmt->bind_param("iiss", $user_id, $event_id, $user_notif_title, $user_notif_message);
                                $user_notif_stmt->execute();
                                $user_notif_stmt->close();
                            }
                            
                            setFlashMessage('success', 'Registration successful');
                        }
                        $event_detail_stmt->close();
                    } else {
                        setFlashMessage('success', 'Registration successful');
                    }
                } else {
                    setFlashMessage('danger', 'Registration failed');
                }
                $stmt->close();
            }
        }
        header('Location: registrations.php');
        exit;
        
    } elseif ($action === 'cancel') {
        $registration_id = intval($_POST['id'] ?? 0);
        
        if ($registration_id <= 0) {
            setFlashMessage('danger', 'Invalid registration ID');
            header('Location: registrations.php');
            exit;
        }
        
        // Check if user owns this registration
        $check_stmt = $conn->prepare("SELECT participant_id FROM event_registrations WHERE id = ?");
        if ($check_stmt) {
            $check_stmt->bind_param("i", $registration_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                setFlashMessage('danger', 'Registration not found');
                $check_stmt->close();
                header('Location: registrations.php');
                exit;
            }
            
            $reg = $check_result->fetch_assoc();
            if ($role !== 'admin' && $role !== 'organizer' && $reg['participant_id'] != $user_id) {
                setFlashMessage('danger', 'Unauthorized');
                $check_stmt->close();
                header('Location: registrations.php');
                exit;
            }
            $check_stmt->close();
            
            $stmt = $conn->prepare("UPDATE event_registrations SET status = 'cancelled' WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $registration_id);
                if ($stmt->execute()) {
                    setFlashMessage('success', 'Registration cancelled');
                } else {
                    setFlashMessage('danger', 'Failed to cancel registration');
                }
                $stmt->close();
            }
        }
        header('Location: registrations.php');
        exit;
    }
}

// Get user's registrations
$sql = "SELECT er.*, e.title, e.start_date, e.end_date, e.location, e.status as event_status
        FROM event_registrations er
        JOIN events e ON er.event_id = e.id
        WHERE er.participant_id = ?
        ORDER BY er.registration_date DESC";
$stmt = $conn->prepare($sql);
$registrations = [];
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $registrations[] = $row;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Registrations - Event Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .registration-card { border: 1px solid #ddd; padding: 15px; margin-bottom: 15px; border-radius: 5px; }
        .alert { padding: 15px; margin-bottom: 20px; border-radius: 5px; }
        .alert-success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="container" style="max-width: 1200px; margin: 20px auto; padding: 20px;">
        <h1>My Registrations</h1>
        
        <?php displayFlashMessage(); ?>
        
        <?php if (empty($registrations)): ?>
            <p>You have no registrations.</p>
        <?php else: ?>
            <?php foreach ($registrations as $reg): ?>
                <div class="registration-card">
                    <h3><?php echo htmlspecialchars($reg['title']); ?></h3>
                    <p><strong>Status:</strong> <?php echo ucfirst($reg['status']); ?></p>
                    <p><strong>Event Status:</strong> <?php echo ucfirst($reg['event_status']); ?></p>
                    <p><strong>Location:</strong> <?php echo htmlspecialchars($reg['location'] ?? 'N/A'); ?></p>
                    <p><strong>Start:</strong> <?php echo date('Y-m-d H:i', strtotime($reg['start_date'])); ?></p>
                    <p><strong>End:</strong> <?php echo date('Y-m-d H:i', strtotime($reg['end_date'])); ?></p>
                    <p><strong>Registered:</strong> <?php echo date('Y-m-d H:i', strtotime($reg['registration_date'])); ?></p>
                    <?php if ($reg['notes']): ?>
                        <p><strong>Notes:</strong> <?php echo htmlspecialchars($reg['notes']); ?></p>
                    <?php endif; ?>
                    
                    <?php if ($reg['status'] === 'confirmed'): ?>
                        <form method="POST" action="registrations.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to cancel this registration?');">
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="id" value="<?php echo $reg['id']; ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Cancel Registration</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>

