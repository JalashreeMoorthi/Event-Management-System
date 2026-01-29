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
                // Get feedback for a specific event
                if ($role === 'admin' || $role === 'organizer') {
                    $stmt = $conn->prepare("SELECT f.*, u.full_name, u.email, e.title as event_title
                        FROM event_feedback f
                        JOIN users u ON f.participant_id = u.id
                        JOIN events e ON f.event_id = e.id
                        WHERE f.event_id = ?
                        ORDER BY f.created_at DESC");
                    $stmt->bind_param("i", $event_id);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                    exit;
                }
            } else {
                // Get user's feedback
                $stmt = $conn->prepare("SELECT f.*, e.title, e.start_date, e.end_date
                    FROM event_feedback f
                    JOIN events e ON f.event_id = e.id
                    WHERE f.participant_id = ?
                    ORDER BY f.created_at DESC");
                $stmt->bind_param("i", $user_id);
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            $feedback = [];
            
            while ($row = $result->fetch_assoc()) {
                $feedback[] = $row;
            }
            
            echo json_encode(['success' => true, 'feedback' => $feedback]);
            $stmt->close();
        } elseif ($action === 'get') {
            $event_id = intval($_GET['event_id'] ?? 0);
            $user_id = $_SESSION['user_id'];
            
            $stmt = $conn->prepare("SELECT * FROM event_feedback WHERE event_id = ? AND participant_id = ?");
            $stmt->bind_param("ii", $event_id, $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $feedback = $result->fetch_assoc();
                echo json_encode(['success' => true, 'feedback' => $feedback]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Feedback not found']);
            }
            $stmt->close();
        } elseif ($action === 'check') {
            // Check if user can provide feedback for an event
            $event_id = intval($_GET['event_id'] ?? 0);
            $user_id = $_SESSION['user_id'];
            
            // Check if user is registered and event is completed
            $stmt = $conn->prepare("SELECT er.id as registration_id, e.status as event_status, e.end_date,
                (SELECT COUNT(*) FROM event_feedback WHERE event_id = e.id AND participant_id = ?) as has_feedback
                FROM event_registrations er
                JOIN events e ON er.event_id = e.id
                WHERE er.event_id = ? AND er.participant_id = ? AND er.status = 'confirmed'");
            $stmt->bind_param("iii", $user_id, $event_id, $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $data = $result->fetch_assoc();
                $can_provide = ($data['event_status'] === 'completed' || new DateTime($data['end_date']) < new DateTime());
                echo json_encode([
                    'success' => true,
                    'can_provide' => $can_provide,
                    'has_feedback' => $data['has_feedback'] > 0
                ]);
            } else {
                echo json_encode(['success' => false, 'can_provide' => false, 'message' => 'Not registered or event not completed']);
            }
            $stmt->close();
        }
        break;
        
    case 'POST':
        if ($action === 'submit') {
            $event_id = intval($_POST['event_id'] ?? 0);
            $participant_id = $_SESSION['user_id'];
            $rating = intval($_POST['rating'] ?? 5);
            $feedback_text = trim($_POST['feedback_text'] ?? '');
            
            // Validate rating
            if ($rating < 1 || $rating > 5) {
                echo json_encode(['success' => false, 'message' => 'Rating must be between 1 and 5']);
                exit;
            }
            
            // Validate feedback text
            if (empty($feedback_text)) {
                echo json_encode(['success' => false, 'message' => 'Feedback text is required']);
                exit;
            }
            
            // Check if user is registered for this event
            $check_stmt = $conn->prepare("SELECT er.id, e.status as event_status, e.end_date
                FROM event_registrations er
                JOIN events e ON er.event_id = e.id
                WHERE er.event_id = ? AND er.participant_id = ? AND er.status = 'confirmed'");
            $check_stmt->bind_param("ii", $event_id, $participant_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'You are not registered for this event']);
                $check_stmt->close();
                exit;
            }
            
            $reg_data = $check_result->fetch_assoc();
            $can_provide = ($reg_data['event_status'] === 'completed' || new DateTime($reg_data['end_date']) < new DateTime());
            
            if (!$can_provide) {
                echo json_encode(['success' => false, 'message' => 'Feedback can only be provided for completed events']);
                $check_stmt->close();
                exit;
            }
            $check_stmt->close();
            
            // Check if feedback already exists
            $existing_stmt = $conn->prepare("SELECT id FROM event_feedback WHERE event_id = ? AND participant_id = ?");
            $existing_stmt->bind_param("ii", $event_id, $participant_id);
            $existing_stmt->execute();
            $existing_result = $existing_stmt->get_result();
            
            if ($existing_result->num_rows > 0) {
                // Update existing feedback
                $existing_feedback = $existing_result->fetch_assoc();
                $update_stmt = $conn->prepare("UPDATE event_feedback SET rating = ?, feedback_text = ? WHERE id = ?");
                $update_stmt->bind_param("isi", $rating, $feedback_text, $existing_feedback['id']);
                
                if ($update_stmt->execute()) {
                    // Create notification for organizer
                    $org_stmt = $conn->prepare("SELECT organizer_id, title FROM events WHERE id = ?");
                    $org_stmt->bind_param("i", $event_id);
                    $org_stmt->execute();
                    $org_result = $org_stmt->get_result();
                    $org_data = $org_result->fetch_assoc();
                    $org_stmt->close();
                    
                    $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, event_id, title, message, type) 
                        VALUES (?, ?, ?, ?, 'info')");
                    $notif_title = "Feedback Updated";
                    $notif_message = $_SESSION['full_name'] . " updated feedback for " . $org_data['title'];
                    $notif_stmt->bind_param("iiss", $org_data['organizer_id'], $event_id, $notif_title, $notif_message);
                    $notif_stmt->execute();
                    $notif_stmt->close();
                    
                    echo json_encode(['success' => true, 'message' => 'Feedback updated successfully']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Failed to update feedback']);
                }
                $update_stmt->close();
            } else {
                // Insert new feedback
                $stmt = $conn->prepare("INSERT INTO event_feedback (event_id, participant_id, rating, feedback_text) 
                    VALUES (?, ?, ?, ?)");
                $stmt->bind_param("iiis", $event_id, $participant_id, $rating, $feedback_text);
                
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
                    $notif_title = "New Feedback Received";
                    $notif_message = $_SESSION['full_name'] . " provided feedback for " . $org_data['title'];
                    $notif_stmt->bind_param("iiss", $org_data['organizer_id'], $event_id, $notif_title, $notif_message);
                    $notif_stmt->execute();
                    $notif_stmt->close();
                    
                    echo json_encode(['success' => true, 'message' => 'Feedback submitted successfully']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Failed to submit feedback']);
                }
                $stmt->close();
            }
            $existing_stmt->close();
        } elseif ($action === 'delete') {
            $feedback_id = intval($_POST['id'] ?? 0);
            $user_id = $_SESSION['user_id'];
            $role = $_SESSION['role'];
            
            // Check if user owns this feedback or is admin/organizer
            $check_stmt = $conn->prepare("SELECT f.participant_id, f.event_id, e.organizer_id 
                FROM event_feedback f
                JOIN events e ON f.event_id = e.id
                WHERE f.id = ?");
            $check_stmt->bind_param("i", $feedback_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Feedback not found']);
                $check_stmt->close();
                exit;
            }
            
            $feedback = $check_result->fetch_assoc();
            if ($role !== 'admin' && $role !== 'organizer' && $feedback['participant_id'] != $user_id) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                $check_stmt->close();
                exit;
            }
            $check_stmt->close();
            
            $stmt = $conn->prepare("DELETE FROM event_feedback WHERE id = ?");
            $stmt->bind_param("i", $feedback_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Feedback deleted']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to delete feedback']);
            }
            $stmt->close();
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid method']);
}
?>

