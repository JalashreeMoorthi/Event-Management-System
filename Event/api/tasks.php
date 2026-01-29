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
                // Check if user has access to this event
                if ($role === 'admin' || $role === 'organizer') {
                    $stmt = $conn->prepare("SELECT t.*, u.full_name as assigned_to_name, e.title as event_title
                        FROM tasks t
                        LEFT JOIN users u ON t.assigned_to = u.id
                        JOIN events e ON t.event_id = e.id
                        WHERE t.event_id = ?
                        ORDER BY t.priority DESC, t.due_date ASC");
                    $stmt->bind_param("i", $event_id);
                } else {
                    $stmt = $conn->prepare("SELECT t.*, u.full_name as assigned_to_name, e.title as event_title
                        FROM tasks t
                        LEFT JOIN users u ON t.assigned_to = u.id
                        JOIN events e ON t.event_id = e.id
                        WHERE t.event_id = ? AND (t.assigned_to = ? OR e.organizer_id = ?)
                        ORDER BY t.priority DESC, t.due_date ASC");
                    $stmt->bind_param("iii", $event_id, $user_id, $user_id);
                }
            } else {
                // Get all tasks for user
                if ($role === 'admin') {
                    $stmt = $conn->prepare("SELECT t.*, u.full_name as assigned_to_name, e.title as event_title
                        FROM tasks t
                        LEFT JOIN users u ON t.assigned_to = u.id
                        JOIN events e ON t.event_id = e.id
                        ORDER BY t.priority DESC, t.due_date ASC");
                } else {
                    $stmt = $conn->prepare("SELECT t.*, u.full_name as assigned_to_name, e.title as event_title
                        FROM tasks t
                        LEFT JOIN users u ON t.assigned_to = u.id
                        JOIN events e ON t.event_id = e.id
                        WHERE t.assigned_to = ? OR e.organizer_id = ?
                        ORDER BY t.priority DESC, t.due_date ASC");
                    $stmt->bind_param("ii", $user_id, $user_id);
                }
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            $tasks = [];
            
            while ($row = $result->fetch_assoc()) {
                $tasks[] = $row;
            }
            
            echo json_encode(['success' => true, 'tasks' => $tasks]);
            $stmt->close();
        } elseif ($action === 'get') {
            $task_id = $_GET['id'] ?? 0;
            $stmt = $conn->prepare("SELECT t.*, u.full_name as assigned_to_name, e.title as event_title
                FROM tasks t
                LEFT JOIN users u ON t.assigned_to = u.id
                JOIN events e ON t.event_id = e.id
                WHERE t.id = ?");
            $stmt->bind_param("i", $task_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $task = $result->fetch_assoc();
                echo json_encode(['success' => true, 'task' => $task]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Task not found']);
            }
            $stmt->close();
        }
        break;
        
    case 'POST':
        if ($action === 'create') {
            $role = $_SESSION['role'];
            if ($role !== 'admin' && $role !== 'organizer') {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                exit;
            }
            
            $event_id = intval($_POST['event_id'] ?? 0);
            $title = $_POST['title'] ?? '';
            $description = $_POST['description'] ?? '';
            $assigned_to = !empty($_POST['assigned_to']) ? intval($_POST['assigned_to']) : null;
            $priority = $_POST['priority'] ?? 'medium';
            $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
            
            // Verify event exists and user is organizer
            $check_stmt = $conn->prepare("SELECT organizer_id FROM events WHERE id = ?");
            $check_stmt->bind_param("i", $event_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Event not found']);
                $check_stmt->close();
                exit;
            }
            
            $event = $check_result->fetch_assoc();
            if ($role !== 'admin' && $event['organizer_id'] != $_SESSION['user_id']) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                $check_stmt->close();
                exit;
            }
            $check_stmt->close();
            
            $stmt = $conn->prepare("INSERT INTO tasks (event_id, title, description, assigned_to, priority, due_date) 
                VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isssss", $event_id, $title, $description, $assigned_to, $priority, $due_date);
            
            if ($stmt->execute()) {
                $task_id = $conn->insert_id;
                
                // Create notification for assigned user
                if ($assigned_to) {
                    $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, event_id, title, message, type) 
                        VALUES (?, ?, ?, ?, 'info')");
                    $notif_title = "New Task Assigned";
                    $notif_message = "You have been assigned a new task: " . $title;
                    $notif_stmt->bind_param("iiss", $assigned_to, $event_id, $notif_title, $notif_message);
                    $notif_stmt->execute();
                    $notif_stmt->close();
                }
                
                echo json_encode(['success' => true, 'message' => 'Task created successfully', 'task_id' => $task_id]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to create task']);
            }
            $stmt->close();
        } elseif ($action === 'update') {
            $task_id = intval($_POST['id'] ?? 0);
            $title = $_POST['title'] ?? '';
            $description = $_POST['description'] ?? '';
            $assigned_to = !empty($_POST['assigned_to']) ? intval($_POST['assigned_to']) : null;
            $status = $_POST['status'] ?? 'pending';
            $priority = $_POST['priority'] ?? 'medium';
            $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
            
            // Check access
            $check_stmt = $conn->prepare("SELECT t.assigned_to, e.organizer_id 
                FROM tasks t 
                JOIN events e ON t.event_id = e.id 
                WHERE t.id = ?");
            $check_stmt->bind_param("i", $task_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Task not found']);
                $check_stmt->close();
                exit;
            }
            
            $task = $check_result->fetch_assoc();
            $role = $_SESSION['role'];
            $user_id = $_SESSION['user_id'];
            
            if ($role !== 'admin' && $task['organizer_id'] != $user_id && $task['assigned_to'] != $user_id) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                $check_stmt->close();
                exit;
            }
            $check_stmt->close();
            
            $stmt = $conn->prepare("UPDATE tasks SET title = ?, description = ?, assigned_to = ?, 
                status = ?, priority = ?, due_date = ? WHERE id = ?");
            $stmt->bind_param("ssisssi", $title, $description, $assigned_to, $status, $priority, $due_date, $task_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Task updated successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update task']);
            }
            $stmt->close();
        } elseif ($action === 'delete') {
            $role = $_SESSION['role'];
            if ($role !== 'admin' && $role !== 'organizer') {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                exit;
            }
            
            $task_id = intval($_POST['id'] ?? 0);
            
            // Check if user is the organizer or admin
            $check_stmt = $conn->prepare("SELECT e.organizer_id 
                FROM tasks t 
                JOIN events e ON t.event_id = e.id 
                WHERE t.id = ?");
            $check_stmt->bind_param("i", $task_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows === 0) {
                echo json_encode(['success' => false, 'message' => 'Task not found']);
                $check_stmt->close();
                exit;
            }
            
            $task = $check_result->fetch_assoc();
            if ($role !== 'admin' && $task['organizer_id'] != $_SESSION['user_id']) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                $check_stmt->close();
                exit;
            }
            $check_stmt->close();
            
            $stmt = $conn->prepare("DELETE FROM tasks WHERE id = ?");
            $stmt->bind_param("i", $task_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Task deleted successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to delete task']);
            }
            $stmt->close();
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid method']);
}
?>

