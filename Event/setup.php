<?php
/**
 * Setup script to generate admin password hash
 * Run this once to get the correct password hash for admin123
 */

require_once __DIR__ . '/config/db.php';

// Generate password hash for admin123
$password = 'admin123';
$hash = password_hash($password, PASSWORD_DEFAULT);

echo "Password Hash for 'admin123':\n";
echo $hash . "\n\n";

// Test the hash
if (password_verify($password, $hash)) {
    echo "✓ Hash verification successful!\n\n";
} else {
    echo "✗ Hash verification failed!\n\n";
}

// Update database if connection is available
try {
    $db = new Database();
    $conn = $db->getConnection();
    
    // Check if admin exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = 'admin'");
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Update existing admin password
        $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE username = 'admin'");
        $update_stmt->bind_param("s", $hash);
        if ($update_stmt->execute()) {
            echo "✓ Admin password updated in database!\n";
        } else {
            echo "✗ Failed to update admin password in database.\n";
        }
        $update_stmt->close();
    } else {
        // Insert new admin user
        $insert_stmt = $conn->prepare("INSERT INTO users (username, email, password, full_name, role) VALUES (?, ?, ?, ?, ?)");
        $username = 'admin';
        $email = 'admin@event.com';
        $full_name = 'Administrator';
        $role = 'admin';
        $insert_stmt->bind_param("sssss", $username, $email, $hash, $full_name, $role);
        if ($insert_stmt->execute()) {
            echo "✓ Admin user created in database!\n";
        } else {
            echo "✗ Failed to create admin user in database.\n";
        }
        $insert_stmt->close();
    }
    
    $stmt->close();
    $db->close();
} catch (Exception $e) {
    echo "Database connection error: " . $e->getMessage() . "\n";
    echo "Please make sure:\n";
    echo "1. MySQL is running\n";
    echo "2. Database 'event_management' exists\n";
    echo "3. Database credentials in config/config.php are correct\n\n";
    echo "You can manually update the database with this hash:\n";
    echo "UPDATE users SET password = '" . $hash . "' WHERE username = 'admin';\n";
}
?>


