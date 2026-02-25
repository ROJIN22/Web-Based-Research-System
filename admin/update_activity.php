<?php
session_start();
require_once('../db/connection.php');

if (isset($_SESSION['user_id'])) {
    $userId = $_SESSION['user_id'];
    $sessionId = session_id();
    
    // Update or insert session activity
    $sql = "INSERT INTO sessions (user_id, session_id, last_activity) 
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE last_activity = NOW()";
            
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $userId, $sessionId);
    $stmt->execute();
}
?>