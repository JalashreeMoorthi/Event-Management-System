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

switch ($method) {
    case 'GET':
        if ($action === 'list') {
            $event_id = $_GET['event_id'] ?? 0;
            $user_id = $_SESSION['user_id'];
            $role = $_SESSION['role'];
            
            if ($event_id > 0) {
                // Get registrations for a specific event
                if ($role === 'admin' || $role === 'organizer') {
                    $stmt = $conn->prepare("SELECT er.*, u.full_name, u.email, e.title as event_title
                        FROM event_registrations er
                        JOIN users u ON er.participant_id = u.id
                        JOIN events e ON er.event_id = e.id
                        WHERE er.event_id = ?
                        ORDER BY er.registration_date DESC");
                    $stmt->bind_param("i", $event_id);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                    exit;
                }
            } else {
                // Get user's registrations
                $stmt = $conn->prepare("SELECT er.*, e.title, e.start_date, e.end_date, e.location, e.status as event_status
                    FROM event_registrations er
                    JOIN events e ON er.event_id = e.id
                    WHERE er.participant_id = ?
                    ORDER BY er.registration_date DESC");
                $stmt->bind_param("i", $user_id);
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            $registrations = [];
            
            while ($row = $result->fetch_assoc()) {
                $registrations[] = $row;
            }
            
            echo json_encode(['success' => true, 'registrations' => $registrations]);
            $stmt->close();
        }
        break;
        
    case 'POST':
        if ($action === 'register') {
            $event_id = intval($_POST['event_id'] ?? 0);
            $participant_id = $_SESSION['user_id'];
            $notes = $_POST['notes'] ?? '';
            
            // Check if event exists and is available
            $event_stmt = $conn->prepare("SELECT id, max_participants, status FROM events WHERE id = ?");
            $event_stmt->bind_param("i", $event_id);
            $event_stmt->execute();
            $event_result = $event_stmt->get_result();
            
            if ($event_result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Event not found']);
                $event_stmt->close();
                exit;
            }
            
            $event = $event_result->fetch_assoc();
            if ($event['status'] !== 'published' && $event['status'] !== 'ongoing') {
                echo json_encode(['success' => false, 'message' => 'Event is not available for registration']);
                $event_stmt->close();
                exit;
            }
            
            // Check if already registered
            $check_stmt = $conn->prepare("SELECT id FROM event_registrations WHERE event_id = ? AND participant_id = ?");
            $check_stmt->bind_param("ii", $event_id, $participant_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                echo json_encode(['success' => false, 'message' => 'Already registered for this event']);
                $check_stmt->close();
                $event_stmt->close();
                exit;
            }
            
            // Check capacity
            if ($event['max_participants'] > 0) {
                $count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM event_registrations 
                    WHERE event_id = ? AND status = 'confirmed'");
                $count_stmt->bind_param("i", $event_id);
                $count_stmt->execute();
                $count_result = $count_stmt->get_result();
                $count = $count_result->fetch_assoc()['count'];
                $count_stmt->close();
                
                if ($count >= $event['max_participants']) {
                    echo json_encode(['success' => false, 'message' => 'Event is full']);
                    $event_stmt->close();
                    exit;
                }
            }
            $event_stmt->close();
            
            // Create registration
            $stmt = $conn->prepare("INSERT INTO event_registrations (event_id, participant_id, notes, status) 
                VALUES (?, ?, ?, 'confirmed')");
            $stmt->bind_param("iis", $event_id, $participant_id, $notes);
            
            if ($stmt->execute()) {
                // Create notification for organizer
                $org_stmt = $conn->prepare("SELECT organizer_id, title FROM events WHERE id = ?");
                $org_stmt->bind_param("i", $event_id);
                $org_stmt->execute();
                $org_result = $org_stmt->get_result();
                $org_data = $org_result->fetch_assoc();
                $org_stmt->close();
                
                $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, event_id, title, message, type) 
                    VALUES (?, ?, ?, ?, 'success')");
                $notif_title = "New Registration";
                $notif_message = $_SESSION['full_name'] . " registered for " . $org_data['title'];
                $notif_stmt->bind_param("iiss", $org_data['organizer_id'], $event_id, $notif_title, $notif_message);
                $notif_stmt->execute();
                $notif_stmt->close();
                
                echo json_encode(['success' => true, 'message' => 'Registration successful']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Registration failed']);
            }
            $stmt->close();
        } elseif ($action === 'cancel') {
            $registration_id = intval($_POST['id'] ?? 0);
            $user_id = $_SESSION['user_id'];
            $role = $_SESSION['role'];
            
            // Check if user owns this registration or is admin/organizer
            $check_stmt = $conn->prepare("SELECT er.participant_id, er.event_id, e.organizer_id 
                FROM event_registrations er
                JOIN events e ON er.event_id = e.id
                WHERE er.id = ?");
            $check_stmt->bind_param("i", $registration_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Registration not found']);
                $check_stmt->close();
                exit;
            }
            
            $reg = $check_result->fetch_assoc();
            if ($role !== 'admin' && $role !== 'organizer' && $reg['participant_id'] != $user_id) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                $check_stmt->close();
                exit;
            }
            $check_stmt->close();
            
            $stmt = $conn->prepare("UPDATE event_registrations SET status = 'cancelled' WHERE id = ?");
            $stmt->bind_param("i", $registration_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Registration cancelled']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to cancel registration']);
            }
            $stmt->close();
        } elseif ($action === 'update_status') {
            $role = $_SESSION['role'];
            if ($role !== 'admin' && $role !== 'organizer') {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                exit;
            }
            
            $registration_id = intval($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? 'pending';
            
            $stmt = $conn->prepare("UPDATE event_registrations SET status = ? WHERE id = ?");
            $stmt->bind_param("si", $status, $registration_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Registration status updated']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update status']);
            }
            $stmt->close();
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid method']);
}
?>
