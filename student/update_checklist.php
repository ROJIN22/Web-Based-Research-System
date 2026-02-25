<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once('../db/database.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item_id = $_POST['item_id'];
    $is_completed = $_POST['is_completed'] === 'true' ? 1 : 0;
    $completed_at = $is_completed ? date('Y-m-d H:i:s') : null;
    
    try {
        $stmt = $conn->prepare("
            UPDATE checklist_items 
            SET is_completed = ?, 
                completed_at = ?
            WHERE id = ? AND group_id = (
                SELECT group_id 
                FROM group_members 
                WHERE user_id = ?
            )
        ");
        
        $success = $stmt->execute([$is_completed, $completed_at, $item_id, $_SESSION['user_id']]);
        
        header('Content-Type: application/json');
        echo json_encode(['success' => $success]);
    } catch (Exception $e) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
?>