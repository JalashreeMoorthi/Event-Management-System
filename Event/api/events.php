<?php
session_start();
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

switch ($method) {
    case 'GET':
        if ($action === 'list') {
            // Build query based on user role
            if ($role === 'admin') {
                // Admin sees all events
                $sql = "SELECT e.*, u.full_name as organizer_name,
                        (SELECT status FROM event_registrations WHERE event_id = e.id AND participant_id = ?) as registration_status
                        FROM events e
                        LEFT JOIN users u ON e.organizer_id = u.id
                        ORDER BY e.start_date DESC";
                $stmt = $conn->prepare($sql);
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("i", $user_id);
            } elseif ($role === 'organizer') {
                // Organizer sees their own events
                $sql = "SELECT e.*, u.full_name as organizer_name,
                        (SELECT status FROM event_registrations WHERE event_id = e.id AND participant_id = ?) as registration_status
                        FROM events e
                        LEFT JOIN users u ON e.organizer_id = u.id
                        WHERE e.organizer_id = ?
                        ORDER BY e.start_date DESC";
                $stmt = $conn->prepare($sql);
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("ii", $user_id, $user_id);
            } else {
                // Participant sees only published/ongoing events
                $sql = "SELECT e.*, u.full_name as organizer_name,
                        (SELECT status FROM event_registrations WHERE event_id = e.id AND participant_id = ?) as registration_status
                        FROM events e
                        LEFT JOIN users u ON e.organizer_id = u.id
                        WHERE e.status IN ('published', 'ongoing')
                        ORDER BY e.start_date DESC";
                $stmt = $conn->prepare($sql);
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("i", $user_id);
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            $events = [];
            
            while ($row = $result->fetch_assoc()) {
                // Parse preferences if it's JSON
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
            
            echo json_encode(['success' => true, 'events' => $events]);
            $stmt->close();
        } elseif ($action === 'get') {
            $event_id = intval($_GET['id'] ?? 0);
            
            if ($event_id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid event ID']);
                exit;
            }
            
            // Check permissions
            $sql = "SELECT e.*, u.full_name as organizer_name FROM events e
                    LEFT JOIN users u ON e.organizer_id = u.id
                    WHERE e.id = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                exit;
            }
            $stmt->bind_param("i", $event_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Event not found']);
                $stmt->close();
                exit;
            }
            
            $event = $result->fetch_assoc();
            
            // Check if user has permission to view this event
            if ($role === 'participant' && !in_array($event['status'], ['published', 'ongoing'])) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                $stmt->close();
                exit;
            }
            
            if ($role === 'organizer' && $event['organizer_id'] != $user_id) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                $stmt->close();
                exit;
            }
            
            // Parse preferences if it's JSON
            if (isset($event['preferences']) && $event['preferences']) {
                $prefs = $event['preferences'];
                if (is_string($prefs)) {
                    $decoded = json_decode($prefs, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $event['preferences'] = $decoded;
                    }
                }
            }
            
            echo json_encode(['success' => true, 'event' => $event]);
            $stmt->close();
        }
        break;
        
    case 'POST':
        if ($action === 'create') {
            // Only admin and organizer can create events
            if ($role !== 'admin' && $role !== 'organizer') {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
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
            
            // Validation
            if (empty($title)) {
                echo json_encode(['success' => false, 'message' => 'Title is required']);
                exit;
            }
            
            if (empty($start_date) || empty($end_date)) {
                echo json_encode(['success' => false, 'message' => 'Start and end dates are required']);
                exit;
            }
            
            // Convert preferences to JSON array
            $preferences_json = null;
            if (!empty($preferences)) {
                $prefs_array = array_map('trim', explode(',', $preferences));
                $prefs_array = array_filter($prefs_array);
                $preferences_json = json_encode($prefs_array);
            }
            
            $organizer_id = ($role === 'admin' && isset($_POST['organizer_id'])) ? intval($_POST['organizer_id']) : $user_id;
            
            // Check if columns exist, if not use NULL
            $sql = "INSERT INTO events (title, description, start_date, end_date, location, max_participants, status, organizer_id, event_type, budget, preferences) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                // Try without optional columns if they don't exist
                $sql = "INSERT INTO events (title, description, start_date, end_date, location, max_participants, status, organizer_id) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($sql);
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("sssssiss", $title, $description, $start_date, $end_date, $location, $max_participants, $status, $organizer_id);
            } else {
                $stmt->bind_param("sssssissds", $title, $description, $start_date, $end_date, $location, $max_participants, $status, $organizer_id, $event_type, $budget, $preferences_json);
            }
            
            if ($stmt->execute()) {
                $event_id = $conn->insert_id;
                echo json_encode(['success' => true, 'message' => 'Event created successfully', 'event_id' => $event_id]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to create event: ' . $stmt->error]);
            }
            $stmt->close();
            
        } elseif ($action === 'update') {
            // Only admin and organizer can update events
            if ($role !== 'admin' && $role !== 'organizer') {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                exit;
            }
            
            $event_id = intval($_POST['id'] ?? 0);
            
            if ($event_id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid event ID']);
                exit;
            }
            
            // Check if event exists and user has permission
            $check_sql = "SELECT organizer_id FROM events WHERE id = ?";
            $check_stmt = $conn->prepare($check_sql);
            if (!$check_stmt) {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                exit;
            }
            $check_stmt->bind_param("i", $event_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Event not found']);
                $check_stmt->close();
                exit;
            }
            
            $event = $check_result->fetch_assoc();
            if ($role === 'organizer' && $event['organizer_id'] != $user_id) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                $check_stmt->close();
                exit;
            }
            $check_stmt->close();
            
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
            
            // Validation
            if (empty($title)) {
                echo json_encode(['success' => false, 'message' => 'Title is required']);
                exit;
            }
            
            if (empty($start_date) || empty($end_date)) {
                echo json_encode(['success' => false, 'message' => 'Start and end dates are required']);
                exit;
            }
            
            // Convert preferences to JSON array
            $preferences_json = null;
            if (!empty($preferences)) {
                $prefs_array = array_map('trim', explode(',', $preferences));
                $prefs_array = array_filter($prefs_array);
                $preferences_json = json_encode($prefs_array);
            }
            
            // Try with all columns first
            $sql = "UPDATE events SET title = ?, description = ?, start_date = ?, end_date = ?, location = ?, 
                    max_participants = ?, status = ?, event_type = ?, budget = ?, preferences = ? 
                    WHERE id = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                // Try without optional columns if they don't exist
                $sql = "UPDATE events SET title = ?, description = ?, start_date = ?, end_date = ?, location = ?, 
                        max_participants = ?, status = ? 
                        WHERE id = ?";
                $stmt = $conn->prepare($sql);
                if (!$stmt) {
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                    exit;
                }
                $stmt->bind_param("sssssissi", $title, $description, $start_date, $end_date, $location, $max_participants, $status, $event_id);
            } else {
                $stmt->bind_param("sssssissdsi", $title, $description, $start_date, $end_date, $location, $max_participants, $status, $event_type, $budget, $preferences_json, $event_id);
            }
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Event updated successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update event: ' . $stmt->error]);
            }
            $stmt->close();
            
        } elseif ($action === 'delete') {
            // Only admin and organizer can delete events
            if ($role !== 'admin' && $role !== 'organizer') {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                exit;
            }
            
            $event_id = intval($_POST['id'] ?? 0);
            
            if ($event_id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid event ID']);
                exit;
            }
            
            // Check if event exists and user has permission
            $check_sql = "SELECT organizer_id FROM events WHERE id = ?";
            $check_stmt = $conn->prepare($check_sql);
            if (!$check_stmt) {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                exit;
            }
            $check_stmt->bind_param("i", $event_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Event not found']);
                $check_stmt->close();
                exit;
            }
            
            $event = $check_result->fetch_assoc();
            if ($role === 'organizer' && $event['organizer_id'] != $user_id) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                $check_stmt->close();
                exit;
            }
            $check_stmt->close();
            
            $sql = "DELETE FROM events WHERE id = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
                exit;
            }
            $stmt->bind_param("i", $event_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Event deleted successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to delete event: ' . $stmt->error]);
            }
            $stmt->close();
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid method']);
}
?>
