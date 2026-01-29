<?php
// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'event_management');

// Application Configuration
define('BASE_URL', 'http://localhost/Event/');

define('SESSION_LIFETIME', 3600); // 1 hour

// Error Reporting (set to 0 in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>

