<?php
session_start();
require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Check if user is admin
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

try {
    // Get online users (active within last 5 minutes)
    $stmt = $conn->prepare("
        SELECT u.id, u.username, u.full_name, u.role,
               CASE WHEN s.last_activity > DATE_SUB(NOW(), INTERVAL 5 MINUTE) 
                    THEN 'online' 
                    ELSE 'offline' 
               END as status
        FROM users u
        LEFT JOIN sessions s ON u.id = s.user_id
        ORDER BY u.full_name
    ");
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    header('Content-Type: application/json');
    echo json_encode($users);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
}
?>