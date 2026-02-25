<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

require_once('../db/database.php');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid group ID']);
    exit;
}

$group_id = $_GET['id'];

try {
    // Fetch group data - ensure it belongs to the current coordinator
    $stmt = $conn->prepare("
        SELECT id, group_name, department_id, advisor_id, stage, status
        FROM research_groups 
        WHERE id = ? AND coordinator_id = ?
    ");
    $stmt->execute([$group_id, $_SESSION['user_id']]);
    $group = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$group) {
        echo json_encode(['success' => false, 'message' => 'Group not found or access denied']);
        exit;
    }
    
    echo json_encode(['success' => true, 'group' => $group]);
    
} catch (Exception $e) {
    error_log("Error fetching group data: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error']);
}
?>