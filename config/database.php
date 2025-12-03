<?php
// db/database.php
// Database configuration
$host = 'localhost';
$dbname = 'ashesi_attendance_system';
$username = 'root'; // Change this to your database username
$password = '';     // Change this to your database password

// Create connection
$conn = new mysqli($host, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die(json_encode([
        'success' => false, 
        'message' => 'Database connection failed: ' . $conn->connect_error
    ]));
}

// Set charset to utf8mb4
$conn->set_charset("utf8mb4");
?>