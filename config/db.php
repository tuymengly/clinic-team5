<?php
// config/db.php
// Database connection using PDO
//
// 🔧 FOR YOUR TEAMMATES:
// 1. Import sql.sql into your MySQL database first
// 2. Update these settings if your MySQL credentials differ
// 3. Default: root user with no password on localhost

$host = 'localhost';
$dbname = 'clinic-team5';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}
