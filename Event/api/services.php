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
$role = $_SESSION['role'];
$userId = $_SESSION['user_id'];

// Only admin/organizer can use smart allocation
if ($role !== 'admin' && $role !== 'organizer') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

switch ($method) {
    case 'GET':
        if ($action === 'vendors') {
            $category = $_GET['category'] ?? '';
            if ($category) {
                $stmt = $conn->prepare("SELECT * FROM vendors WHERE category = ? ORDER BY rating DESC");
                $stmt->bind_param("s", $category);
            } else {
                $stmt = $conn->prepare("SELECT * FROM vendors ORDER BY category, rating DESC");
            }
            $stmt->execute();
            $result = $stmt->get_result();
            $vendors = [];
            while ($row = $result->fetch_assoc()) {
                $vendors[] = $row;
            }
            echo json_encode(['success' => true, 'vendors' => $vendors]);
            $stmt->close();
        } elseif ($action === 'allocations') {
            $eventId = intval($_GET['event_id'] ?? 0);
            if ($eventId <= 0) {
                echo json_encode(['success' => false, 'message' => 'event_id is required']);
                exit;
            }
            // Ensure organizer owns event unless admin
            if ($role !== 'admin') {
                $ownerStmt = $conn->prepare("SELECT organizer_id FROM events WHERE id = ?");
                $ownerStmt->bind_param("i", $eventId);
                $ownerStmt->execute();
                $ownerRes = $ownerStmt->get_result();
                $owner = $ownerRes->fetch_assoc();
                $ownerStmt->close();
                if (!$owner || intval($owner['organizer_id']) !== $userId) {
                    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                    exit;
                }
            }

            $stmt = $conn->prepare("SELECT sa.*, v.name as vendor_name, v.rating, v.category, v.notes, v.coverage
                FROM service_allocations sa
                JOIN vendors v ON sa.vendor_id = v.id
                WHERE sa.event_id = ?
                ORDER BY sa.category");
            $stmt->bind_param("i", $eventId);
            $stmt->execute();
            $result = $stmt->get_result();
            $allocations = [];
            while ($row = $result->fetch_assoc()) {
                $allocations[] = $row;
            }
            echo json_encode(['success' => true, 'allocations' => $allocations]);
            $stmt->close();
        }
        break;

    case 'POST':
        if ($action === 'allocate') {
            $eventId = intval($_POST['event_id'] ?? 0);
            $eventType = $_POST['event_type'] ?? 'general';
            $budget = floatval($_POST['budget'] ?? 0);
            $preferredServices = $_POST['preferred_services'] ?? '';
            $preferredServices = implode(',', array_filter(array_map('trim', explode(',', $preferredServices))));
            $notes = $_POST['notes'] ?? '';

            if ($eventId <= 0 || $budget <= 0) {
                echo json_encode(['success' => false, 'message' => 'Event and budget are required']);
                exit;
            }

            // Validate ownership
            if ($role !== 'admin') {
                $ownerStmt = $conn->prepare("SELECT organizer_id FROM events WHERE id = ?");
                $ownerStmt->bind_param("i", $eventId);
                $ownerStmt->execute();
                $ownerRes = $ownerStmt->get_result();
                $owner = $ownerRes->fetch_assoc();
                $ownerStmt->close();
                if (!$owner || intval($owner['organizer_id']) !== $userId) {
                    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                    exit;
                }
            }

            // Persist event AI metadata
            $prefsJson = $preferredServices ? json_encode(explode(',', $preferredServices)) : json_encode([]);
            $updateEvent = $conn->prepare("UPDATE events SET event_type = ?, budget = ?, preferences = ? WHERE id = ?");
            $updateEvent->bind_param("sdsi", $eventType, $budget, $prefsJson, $eventId);
            $updateEvent->execute();
            $updateEvent->close();

            $categories = !empty($preferredServices) ? explode(',', $preferredServices) : ['catering','decoration','photography','music','venue','logistics'];
            $weights = getCategoryWeights($eventType, $categories);
            $allocations = [];

            // Remove previous proposals to keep latest
            $deleteStmt = $conn->prepare("DELETE FROM service_allocations WHERE event_id = ?");
            $deleteStmt->bind_param("i", $eventId);
            $deleteStmt->execute();
            $deleteStmt->close();

            foreach ($categories as $category) {
                $categoryBudget = isset($weights[$category]) ? $budget * $weights[$category] : $budget * (1 / max(count($categories), 1));
                $vendor = pickVendor($conn, $category, $categoryBudget);
                if ($vendor) {
                    $confidence = calculateConfidence($vendor, $categoryBudget);
                    $insertStmt = $conn->prepare("INSERT INTO service_allocations (event_id, category, vendor_id, confidence, status, notes) VALUES (?, ?, ?, ?, 'proposed', ?)");
                    $insertStmt->bind_param("isids", $eventId, $category, $vendor['id'], $confidence, $notes);
                    $insertStmt->execute();
                    $insertStmt->close();
                    $vendor['confidence'] = $confidence;
                    $vendor['suggested_budget'] = $categoryBudget;
                    $allocations[] = $vendor;
                }
            }

            echo json_encode([
                'success' => true,
                'message' => 'Smart allocation generated',
                'allocations' => $allocations,
                'budget_split' => $weights
            ]);
        }
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid method']);
}

function pickVendor($conn, $category, $budget)
{
    $stmt = $conn->prepare("SELECT * FROM vendors WHERE category = ? ORDER BY rating DESC");
    $stmt->bind_param("s", $category);
    $stmt->execute();
    $result = $stmt->get_result();
    $candidates = [];
    while ($row = $result->fetch_assoc()) {
        $candidates[] = $row;
    }
    $stmt->close();

    if (empty($candidates)) {
        return null;
    }

    $best = null;
    $bestScore = -INF;
    foreach ($candidates as $vendor) {
        $fit = 1 - abs((($vendor['min_budget'] + $vendor['max_budget']) / 2) - $budget) / max($budget, 1);
        $fit = max(0, min(1, $fit));
        $score = ($vendor['rating'] / 5) * 0.7 + $fit * 0.3;
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $vendor;
        }
    }
    return $best;
}

function calculateConfidence($vendor, $budget)
{
    $mid = ($vendor['min_budget'] + $vendor['max_budget']) / 2;
    $fit = 1 - abs($mid - $budget) / max($budget, 1);
    $fit = max(0, min(1, $fit));
    $ratingFactor = ($vendor['rating'] / 5);
    return round(($ratingFactor * 0.7 + $fit * 0.3), 3);
}

function getCategoryWeights($eventType, $categories)
{
    $presets = [
        'wedding' => [
            'venue' => 0.32,
            'catering' => 0.25,
            'decoration' => 0.16,
            'photography' => 0.12,
            'music' => 0.1,
            'logistics' => 0.05,
        ],
        'conference' => [
            'venue' => 0.3,
            'catering' => 0.24,
            'logistics' => 0.16,
            'decoration' => 0.08,
            'photography' => 0.1,
            'music' => 0.12,
        ],
        'party' => [
            'venue' => 0.25,
            'catering' => 0.25,
            'music' => 0.2,
            'decoration' => 0.15,
            'photography' => 0.1,
            'logistics' => 0.05,
        ],
    ];

    $weights = $presets[$eventType] ?? [];
    // Normalize to requested categories
    $filtered = [];
    $total = 0;
    foreach ($categories as $category) {
        $value = $weights[$category] ?? 0;
        $filtered[$category] = $value;
        $total += $value;
    }

    if ($total <= 0) {
        $even = 1 / max(count($categories), 1);
        foreach ($categories as $category) {
            $filtered[$category] = $even;
        }
    } else {
        foreach ($filtered as $category => $value) {
            $filtered[$category] = round($value / $total, 3);
        }
    }

    return $filtered;
}
?>
