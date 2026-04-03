<?php
session_start();
$host = 'localhost';   // your InfinityFree MySQL host
$db   = 'maintenance_system';    // your database name
$user = 'root';                // your DB username
$pass = '';             // your DB password
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
    //echo "Database connection successful!";
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Simple admin protection (change password!)
define('ADMIN_PASSWORD', 'admin123');
if (!isset($_SESSION['admin_logged'])) {
    if (isset($_POST['admin_pass']) && $_POST['admin_pass'] === ADMIN_PASSWORD) {
        $_SESSION['admin_logged'] = true;
    } elseif (
        basename($_SERVER['PHP_SELF']) !== 'index.php' &&
        basename($_SERVER['PHP_SELF']) !== 'maintenance_form.php' &&
        basename($_SERVER['PHP_SELF']) !== 'save_logs.php'
    ) {
        // Redirect to index for login
        header('Location: index.php?login_required=1');
        exit;
    }
}
