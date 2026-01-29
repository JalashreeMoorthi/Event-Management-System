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
    
    if ($action === 'create' || $action === 'update') {
        // Only admin and organizer can create/update events
        if ($role !== 'admin' && $role !== 'organizer') {
            setFlashMessage('danger', 'Unauthorized');
            header('Location: events.php');
            exit;
        }
        
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $start_date = $_POST['start_date'] ?? '';
        $end_date = $_POST['end_date'] ?? '';
        $location = trim($_POST['location'] ?? '');
        $max_participants = intval($_POST['max_participants'] ?? 0);
        $status = $_POST['status'] ?? 'draft';
        $event_type = $_POST['event_type'] ?? 'general';
        $budget = floatval($_POST['budget'] ?? 0);
        $preferences = trim($_POST['preferences'] ?? '');
        $event_id = intval($_POST['id'] ?? 0);
        
        // Validation
        if (empty($title)) {
            setFlashMessage('danger', 'Title is required');
            header('Location: events.php');
            exit;
        }
        
        if (empty($start_date) || empty($end_date)) {
            setFlashMessage('danger', 'Start and end dates are required');
            header('Location: events.php');
            exit;
        }
        
        // Convert preferences to JSON
        $preferences_json = null;
        if (!empty($preferences)) {
            $prefs_array = array_map('trim', explode(',', $preferences));
            $prefs_array = array_filter($prefs_array);
            $preferences_json = json_encode($prefs_array);
        }
        
        $organizer_id = ($role === 'admin' && isset($_POST['organizer_id'])) ? intval($_POST['organizer_id']) : $user_id;
        
        if ($action === 'update' && $event_id > 0) {
            // Check permission
            $check_sql = "SELECT organizer_id FROM events WHERE id = ?";
            $check_stmt = $conn->prepare($check_sql);
            if ($check_stmt) {
                $check_stmt->bind_param("i", $event_id);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                if ($check_result->num_rows > 0) {
                    $event = $check_result->fetch_assoc();
                    if ($role === 'organizer' && $event['organizer_id'] != $user_id) {
                        setFlashMessage('danger', 'Unauthorized');
                        header('Location: events.php');
                        exit;
                    }
                }
                $check_stmt->close();
            }
            
            // Try with all columns
            $sql = "UPDATE events SET title = ?, description = ?, start_date = ?, end_date = ?, location = ?, 
                    max_participants = ?, status = ?, event_type = ?, budget = ?, preferences = ? 
                    WHERE id = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                // Fallback without optional columns
                $sql = "UPDATE events SET title = ?, description = ?, start_date = ?, end_date = ?, location = ?, 
                        max_participants = ?, status = ? WHERE id = ?";
                $stmt = $conn->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param("sssssissi", $title, $description, $start_date, $end_date, $location, $max_participants, $status, $event_id);
                }
            } else {
                $stmt->bind_param("sssssissdsi", $title, $description, $start_date, $end_date, $location, $max_participants, $status, $event_type, $budget, $preferences_json, $event_id);
            }
            
            if ($stmt && $stmt->execute()) {
                setFlashMessage('success', 'Event updated successfully');
            } else {
                setFlashMessage('danger', 'Failed to update event');
            }
            if ($stmt) $stmt->close();
        } else {
            // Create new event
            $sql = "INSERT INTO events (title, description, start_date, end_date, location, max_participants, status, organizer_id, event_type, budget, preferences) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                // Fallback without optional columns
                $sql = "INSERT INTO events (title, description, start_date, end_date, location, max_participants, status, organizer_id) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param("sssssiss", $title, $description, $start_date, $end_date, $location, $max_participants, $status, $organizer_id);
                }
            } else {
                $stmt->bind_param("sssssissdss", $title, $description, $start_date, $end_date, $location, $max_participants, $status, $organizer_id, $event_type, $budget, $preferences_json);
            }
            
            if ($stmt && $stmt->execute()) {
                setFlashMessage('success', 'Event created successfully');
            } else {
                setFlashMessage('danger', 'Failed to create event');
            }
            if ($stmt) $stmt->close();
        }
        
        header('Location: events.php');
        exit;
    } elseif ($action === 'delete') {
        if ($role !== 'admin' && $role !== 'organizer') {
            setFlashMessage('danger', 'Unauthorized');
            header('Location: events.php');
            exit;
        }
        
        $event_id = intval($_POST['id'] ?? 0);
        if ($event_id > 0) {
            // Check permission
            $check_sql = "SELECT organizer_id FROM events WHERE id = ?";
            $check_stmt = $conn->prepare($check_sql);
            if ($check_stmt) {
                $check_stmt->bind_param("i", $event_id);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                if ($check_result->num_rows > 0) {
                    $event = $check_result->fetch_assoc();
                    if ($role === 'organizer' && $event['organizer_id'] != $user_id) {
                        setFlashMessage('danger', 'Unauthorized');
                        header('Location: events.php');
                        exit;
                    }
                    
                    $delete_sql = "DELETE FROM events WHERE id = ?";
                    $delete_stmt = $conn->prepare($delete_sql);
                    if ($delete_stmt) {
                        $delete_stmt->bind_param("i", $event_id);
                        if ($delete_stmt->execute()) {
                            setFlashMessage('success', 'Event deleted successfully');
                        } else {
                            setFlashMessage('danger', 'Failed to delete event');
                        }
                        $delete_stmt->close();
                    }
                }
                $check_stmt->close();
            }
        }
        header('Location: events.php');
        exit;
    }
}

// Get events list
if ($role === 'admin') {
    $sql = "SELECT e.*, u.full_name as organizer_name,
            (SELECT status FROM event_registrations WHERE event_id = e.id AND participant_id = ?) as registration_status
            FROM events e
            LEFT JOIN users u ON e.organizer_id = u.id
            ORDER BY e.start_date DESC";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
    }
} elseif ($role === 'organizer') {
    $sql = "SELECT e.*, u.full_name as organizer_name,
            (SELECT status FROM event_registrations WHERE event_id = e.id AND participant_id = ?) as registration_status
            FROM events e
            LEFT JOIN users u ON e.organizer_id = u.id
            WHERE e.organizer_id = ?
            ORDER BY e.start_date DESC";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("ii", $user_id, $user_id);
    }
} else {
    $sql = "SELECT e.*, u.full_name as organizer_name,
            (SELECT status FROM event_registrations WHERE event_id = e.id AND participant_id = ?) as registration_status
            FROM events e
            LEFT JOIN users u ON e.organizer_id = u.id
            WHERE e.status IN ('published', 'ongoing')
            ORDER BY e.start_date DESC";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
    }
}

$events = [];
if ($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        if (isset($row['preferences']) && $row['preferences']) {
            $prefs = $row['preferences'];
            if (is_string($prefs)) {
                $decoded = json_decode($prefs, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $row['preferences'] = $decoded;
                }
            }
        }
        $events[] = $row;
    }
    $stmt->close();
}

// Get event for editing if requested
$edit_event = null;
if (isset($_GET['edit']) && ($role === 'admin' || $role === 'organizer')) {
    $edit_id = intval($_GET['edit']);
    $edit_sql = "SELECT * FROM events WHERE id = ?";
    $edit_stmt = $conn->prepare($edit_sql);
    if ($edit_stmt) {
        $edit_stmt->bind_param("i", $edit_id);
        $edit_stmt->execute();
        $edit_result = $edit_stmt->get_result();
        if ($edit_result->num_rows > 0) {
            $edit_event = $edit_result->fetch_assoc();
            if ($role === 'organizer' && $edit_event['organizer_id'] != $user_id) {
                $edit_event = null;
            }
        }
        $edit_stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events - Event Management System</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .alert { padding: 15px; margin-bottom: 20px; border-radius: 5px; }
        .alert-success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .btn-close { float: right; background: none; border: none; font-size: 20px; cursor: pointer; }
        .event-card { border: 1px solid #ddd; padding: 15px; margin-bottom: 15px; border-radius: 5px; }
        .event-actions { margin-top: 10px; }
        .event-actions a, .event-actions button { margin-right: 5px; }
    </style>
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="container" style="max-width: 1200px; margin: 20px auto; padding: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h1>Events</h1>
            <?php if ($role === 'admin' || $role === 'organizer'): ?>
                <a href="events.php?create=1" class="btn btn-primary">Create Event</a>
            <?php endif; ?>
        </div>
        
        <?php displayFlashMessage(); ?>
        
        <?php if (isset($_GET['create']) || $edit_event): ?>
            <div style="background: #f9f9f9; padding: 20px; border-radius: 5px; margin-bottom: 20px;">
                <h2><?php echo $edit_event ? 'Edit Event' : 'Create Event'; ?></h2>
                <form method="POST" action="events.php">
                    <input type="hidden" name="action" value="<?php echo $edit_event ? 'update' : 'create'; ?>">
                    <?php if ($edit_event): ?>
                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($edit_event['id']); ?>">
                    <?php endif; ?>
                    
                    <div style="margin-bottom: 15px;">
                        <label>Title *</label>
                        <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($edit_event['title'] ?? ''); ?>" required>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="4"><?php echo htmlspecialchars($edit_event['description'] ?? ''); ?></textarea>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                        <div>
                            <label>Start Date *</label>
                            <input type="datetime-local" name="start_date" class="form-control" value="<?php echo $edit_event ? date('Y-m-d\TH:i', strtotime($edit_event['start_date'])) : ''; ?>" required>
                        </div>
                        <div>
                            <label>End Date *</label>
                            <input type="datetime-local" name="end_date" class="form-control" value="<?php echo $edit_event ? date('Y-m-d\TH:i', strtotime($edit_event['end_date'])) : ''; ?>" required>
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label>Location</label>
                        <input type="text" name="location" class="form-control" value="<?php echo htmlspecialchars($edit_event['location'] ?? ''); ?>">
                    </div>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                        <div>
                            <label>Max Participants</label>
                            <input type="number" name="max_participants" class="form-control" value="<?php echo htmlspecialchars($edit_event['max_participants'] ?? '0'); ?>">
                        </div>
                        <div>
                            <label>Event Type</label>
                            <select name="event_type" class="form-control">
                                <option value="general" <?php echo ($edit_event['event_type'] ?? 'general') === 'general' ? 'selected' : ''; ?>>General</option>
                                <option value="wedding" <?php echo ($edit_event['event_type'] ?? '') === 'wedding' ? 'selected' : ''; ?>>Wedding</option>
                                <option value="conference" <?php echo ($edit_event['event_type'] ?? '') === 'conference' ? 'selected' : ''; ?>>Conference</option>
                                <option value="party" <?php echo ($edit_event['event_type'] ?? '') === 'party' ? 'selected' : ''; ?>>Party</option>
                            </select>
                        </div>
                        <div>
                            <label>Budget (USD)</label>
                            <input type="number" name="budget" class="form-control" step="0.01" value="<?php echo htmlspecialchars($edit_event['budget'] ?? '0'); ?>">
                        </div>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label>Preferred Services (comma separated)</label>
                        <input type="text" name="preferences" class="form-control" value="<?php 
                            if ($edit_event && isset($edit_event['preferences'])) {
                                $prefs = $edit_event['preferences'];
                                if (is_array($prefs)) {
                                    echo htmlspecialchars(implode(', ', $prefs));
                                } else {
                                    echo htmlspecialchars($prefs);
                                }
                            }
                        ?>" placeholder="e.g., catering, decoration, music">
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label>Status *</label>
                        <select name="status" class="form-control" required>
                            <option value="draft" <?php echo ($edit_event['status'] ?? '') === 'draft' ? 'selected' : ''; ?>>Draft</option>
                            <option value="published" <?php echo ($edit_event['status'] ?? 'published') === 'published' ? 'selected' : ''; ?>>Published</option>
                            <option value="ongoing" <?php echo ($edit_event['status'] ?? '') === 'ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                            <option value="completed" <?php echo ($edit_event['status'] ?? '') === 'completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="cancelled" <?php echo ($edit_event['status'] ?? '') === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>
                    
                    <div>
                        <button type="submit" class="btn btn-primary">Save</button>
                        <a href="events.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        
        <div class="events-grid">
            <?php if (empty($events)): ?>
                <p>No events found.</p>
            <?php else: ?>
                <?php foreach ($events as $event): ?>
                    <div class="event-card">
                        <h3><?php echo htmlspecialchars($event['title']); ?></h3>
                        <p><strong>Organizer:</strong> <?php echo htmlspecialchars($event['organizer_name'] ?? 'N/A'); ?></p>
                        <p><strong>Location:</strong> <?php echo htmlspecialchars($event['location'] ?? 'N/A'); ?></p>
                        <p><strong>Start:</strong> <?php echo date('Y-m-d H:i', strtotime($event['start_date'])); ?></p>
                        <p><strong>End:</strong> <?php echo date('Y-m-d H:i', strtotime($event['end_date'])); ?></p>
                        <p><strong>Status:</strong> <?php echo ucfirst($event['status']); ?></p>
                        <?php if ($event['description']): ?>
                            <p><?php echo htmlspecialchars($event['description']); ?></p>
                        <?php endif; ?>
                        
                        <div class="event-actions">
                            <?php if ($role === 'admin' || ($role === 'organizer' && $event['organizer_id'] == $user_id)): ?>
                                <a href="events.php?edit=<?php echo $event['id']; ?>" class="btn btn-primary btn-sm">Edit</a>
                                <form method="POST" action="events.php" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this event?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $event['id']; ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            <?php endif; ?>
                            
                            <?php if ($role === 'participant'): ?>
                                <?php if (!$event['registration_status'] || $event['registration_status'] === 'cancelled'): ?>
                                    <form method="POST" action="registrations.php" style="display: inline;">
                                        <input type="hidden" name="action" value="register">
                                        <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                        <button type="submit" class="btn btn-success btn-sm">Register</button>
                                    </form>
                                <?php elseif ($event['registration_status'] === 'confirmed'): ?>
                                    <?php
                                    // Get registration ID
                                    $reg_stmt = $conn->prepare("SELECT id FROM event_registrations WHERE event_id = ? AND participant_id = ?");
                                    $reg_id = null;
                                    if ($reg_stmt) {
                                        $reg_stmt->bind_param("ii", $event['id'], $user_id);
                                        $reg_stmt->execute();
                                        $reg_result = $reg_stmt->get_result();
                                        if ($reg_result->num_rows > 0) {
                                            $reg_id = $reg_result->fetch_assoc()['id'];
                                        }
                                        $reg_stmt->close();
                                    }
                                    ?>
                                    <span class="btn btn-outline-success btn-sm" style="cursor: default;">Registered</span>
                                    <?php if ($reg_id): ?>
                                        <form method="POST" action="registrations.php" style="display: inline;">
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="id" value="<?php echo $reg_id; ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm">Cancel</button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>

