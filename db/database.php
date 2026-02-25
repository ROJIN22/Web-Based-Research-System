<?php
// Database configuration
$host = 'localhost';
$dbname = 'wbrs';
$username = 'root';
$password = '';

try {
    // Create a new PDO instance
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    
    // Set PDO error mode to exception
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Set default fetch mode to associative array
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    // Log error details to a file
    error_log("Database Error: " . $e->getMessage(), 0);
    
    // Show user-friendly message
    die("We're experiencing technical difficulties. Please try again later.");
}
?>