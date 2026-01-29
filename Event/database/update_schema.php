<?php
/**
 * Database Schema Update Script
 * Run this script to add missing columns to existing database
 * Usage: Open in browser: http://localhost/Event/database/update_schema.php
 */

require_once __DIR__ . '/../config/db.php';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Database Schema Update</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .success { color: green; }
        .error { color: red; }
        .info { color: blue; }
        pre { background: #f5f5f5; padding: 10px; border-radius: 5px; }
    </style>
</head>
<body>
    <h1>Event Management System - Database Schema Update</h1>
    
<?php
try {
    $db = new Database();
    $conn = $db->getConnection();
    
    echo "<h2>Checking database structure...</h2>";
    
    // Check current columns
    $result = $conn->query("DESCRIBE events");
    $columns = [];
    while ($row = $result->fetch_assoc()) {
        $columns[] = $row['Field'];
    }
    
    echo "<p><strong>Current columns:</strong> " . implode(', ', $columns) . "</p>";
    
    $updates = [];
    
    // Check and add event_type
    if (!in_array('event_type', $columns)) {
        $conn->query("ALTER TABLE events ADD COLUMN event_type VARCHAR(50) DEFAULT 'general' AFTER status");
        $updates[] = "Added 'event_type' column";
        echo "<p class='success'>✓ Added 'event_type' column</p>";
    } else {
        echo "<p class='info'>→ 'event_type' column already exists</p>";
    }
    
    // Check and add budget
    if (!in_array('budget', $columns)) {
        $conn->query("ALTER TABLE events ADD COLUMN budget DECIMAL(10,2) DEFAULT 0.00 AFTER event_type");
        $updates[] = "Added 'budget' column";
        echo "<p class='success'>✓ Added 'budget' column</p>";
    } else {
        echo "<p class='info'>→ 'budget' column already exists</p>";
    }
    
    // Check and add preferences
    if (!in_array('preferences', $columns)) {
        $conn->query("ALTER TABLE events ADD COLUMN preferences TEXT NULL AFTER budget");
        $updates[] = "Added 'preferences' column";
        echo "<p class='success'>✓ Added 'preferences' column</p>";
    } else {
        echo "<p class='info'>→ 'preferences' column already exists</p>";
    }
    
    if (empty($updates)) {
        echo "<h2 class='success'>✓ Database is up to date! No changes needed.</h2>";
    } else {
        echo "<h2 class='success'>✓ Database updated successfully!</h2>";
        echo "<p><strong>Changes made:</strong></p><ul>";
        foreach ($updates as $update) {
            echo "<li>$update</li>";
        }
        echo "</ul>";
    }
    
    // Verify final structure
    echo "<h2>Final structure:</h2>";
    $result = $conn->query("DESCRIBE events");
    echo "<table border='1' cellpadding='5' cellspacing='0'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['Field']}</td>";
        echo "<td>{$row['Type']}</td>";
        echo "<td>{$row['Null']}</td>";
        echo "<td>{$row['Key']}</td>";
        echo "<td>{$row['Default']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    $db->close();
    
} catch (Exception $e) {
    echo "<p class='error'>✗ Error: " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p>Please make sure:</p>";
    echo "<ul>";
    echo "<li>MySQL is running</li>";
    echo "<li>Database 'event_management' exists</li>";
    echo "<li>Database credentials in config/config.php are correct</li>";
    echo "</ul>";
}
?>

    <hr>
    <p><a href="../index.php">← Back to Dashboard</a></p>
</body>
</html>

