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
            $user_id = $_SESSION['user_id'];
            $limit = intval($_GET['limit'] ?? 50);
            
            $stmt = $conn->prepare("SELECT n.*, e.title as event_title 
                FROM notifications n
                LEFT JOIN events e ON n.event_id = e.id
                WHERE n.user_id = ?
                ORDER BY n.created_at DESC
                LIMIT ?");
            $stmt->bind_param("ii", $user_id, $limit);
            $stmt->execute();
            $result = $stmt->get_result();
            $notifications = [];
            
            while ($row = $result->fetch_assoc()) {
                $notifications[] = $row;
            }
            
            // Get unread count
            $count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = FALSE");
            $count_stmt->bind_param("i", $user_id);
            $count_stmt->execute();
            $count_result = $count_stmt->get_result();
            $unread_count = $count_result->fetch_assoc()['count'];
            $count_stmt->close();
            
            echo json_encode([
                'success' => true, 
                'notifications' => $notifications,
                'unread_count' => $unread_count
            ]);
            $stmt->close();
        } elseif ($action === 'unread_count') {
            $user_id = $_SESSION['user_id'];
            $stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = FALSE");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $count = $result->fetch_assoc()['count'];
            
            echo json_encode(['success' => true, 'count' => $count]);
            $stmt->close();
        }
        break;
        
    case 'POST':
        if ($action === 'mark_read') {
            $user_id = $_SESSION['user_id'];
            $notification_id = intval($_POST['id'] ?? 0);
            
            if ($notification_id > 0) {
                $stmt = $conn->prepare("UPDATE notifications SET is_read = TRUE WHERE id = ? AND user_id = ?");
                $stmt->bind_param("ii", $notification_id, $user_id);
            } else {
                // Mark all as read
                $stmt = $conn->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = ?");
                $stmt->bind_param("i", $user_id);
            }
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Notification marked as read']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update notification']);
            }
            $stmt->close();
        } elseif ($action === 'delete') {
            $user_id = $_SESSION['user_id'];
            $notification_id = intval($_POST['id'] ?? 0);
            
            $stmt = $conn->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $notification_id, $user_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Notification deleted']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to delete notification']);
            }
            $stmt->close();
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid method']);
}
?>

