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
$action = $_GET['action'] ?? '';

if ($action === 'list') {
    $role = $_SESSION['role'];
    if ($role !== 'admin' && $role !== 'organizer') {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
    
    $role_filter = $_GET['role'] ?? '';
    $event_id = intval($_GET['event_id'] ?? 0);
    
    if ($event_id > 0) {
        // Get users registered for an event
        $stmt = $conn->prepare("SELECT DISTINCT u.id, u.username, u.email, u.full_name, u.role
            FROM users u
            JOIN event_registrations er ON u.id = er.participant_id
            WHERE er.event_id = ? AND er.status = 'confirmed'
            ORDER BY u.full_name");
        $stmt->bind_param("i", $event_id);
    } else {
        // Get all users or filtered by role
        if (!empty($role_filter)) {
            $stmt = $conn->prepare("SELECT id, username, email, full_name, role FROM users WHERE role = ? ORDER BY full_name");
            $stmt->bind_param("s", $role_filter);
        } else {
            $stmt = $conn->prepare("SELECT id, username, email, full_name, role FROM users ORDER BY full_name");
        }
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $users = [];
    
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    
    echo json_encode(['success' => true, 'users' => $users]);
    $stmt->close();
}
?>


