<?php
session_start();
require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if (isset($_GET['id'])) {
    $id = $_GET['id'];
    
    // Get group information
    $stmt = $conn->prepare("SELECT * FROM research_groups WHERE id = ?");
    $stmt->execute([$id]);
    $group = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($group) {
        // Get group members
        $stmt = $conn->prepare("
            SELECT u.id, u.full_name, gm.role 
            FROM group_members gm 
            JOIN users u ON gm.user_id = u.id 
            WHERE gm.group_id = ? 
            ORDER BY 
                CASE WHEN gm.role = 'leader' THEN 0 ELSE 1 END,
                u.full_name
        ");
        $stmt->execute([$id]);
        $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true, 
            'group' => $group,
            'members' => $members
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Group not found']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Group ID is required']);
}
?>