<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once('../db/database.php');
require_once('../includes/notification_handler.php');
require_once('../includes/activity_logger.php');

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['group_id']) || !isset($input['action'])) {
        throw new Exception('Missing required parameters');
    }
    
    $group_id = (int)$input['group_id'];
    $action = $input['action'];
    $admin_id = $_SESSION['user_id'];
    
    // Validate action
    if (!in_array($action, ['admin_approved', 'admin_rejected'])) {
        throw new Exception('Invalid action');
    }
    
    // Get group and coordinator information
    $stmt = $conn->prepare("
        SELECT 
            rg.group_name,
            rg.research_title,
            rg.leader_id,
            rg.member_ids,
            ca.endorsed_by,
            u_leader.full_name as leader_name,
            u_leader.email as leader_email,
            u_coord.full_name as coordinator_name
        FROM research_groups rg
        LEFT JOIN coordinator_assessments ca ON rg.id = ca.group_id
        LEFT JOIN users u_leader ON rg.leader_id = u_leader.id
        LEFT JOIN users u_coord ON ca.endorsed_by = u_coord.id
        WHERE rg.id = ? AND ca.endorsement_status = 'endorsed_to_admin'
    ");
    $stmt->execute([$group_id]);
    $group = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$group) {
        throw new Exception('Group not found or not eligible for processing');
    }
    
    // Begin transaction
    $conn->beginTransaction();
    
    // Update endorsement status
    $stmt = $conn->prepare("
        UPDATE coordinator_assessments 
        SET endorsement_status = ?,
            admin_approval_date = NOW(),
            approved_by_admin = ?
        WHERE group_id = ?
    ");
    $stmt->execute([$action, $admin_id, $group_id]);
    
    // If approved, update research group status
    if ($action === 'admin_approved') {
        $stmt = $conn->prepare("
            UPDATE research_groups 
            SET status = 'admin_approved',
                approval_date = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$group_id]);
    }
    
    // Send notifications
    $action_text = $action === 'admin_approved' ? 'approved' : 'rejected';
    $status_class = $action === 'admin_approved' ? 'success' : 'warning';
    
    // Notify group leader
    $leader_message = "Your research group '{$group['group_name']}' has been {$action_text} by the admin. Research Title: {$group['research_title']}";
    sendNotification($group['leader_id'], $leader_message, 'student', "Admin Decision - " . ucfirst($action_text));
    
    // Notify coordinator
    $coord_message = "Research group '{$group['group_name']}' that you endorsed has been {$action_text} by the admin.";
    sendNotification($group['endorsed_by'], $coord_message, 'coordinator', "Admin Decision - " . ucfirst($action_text));
    
    // Notify group members if any
    if (!empty($group['member_ids'])) {
        $member_ids = explode(',', $group['member_ids']);
        foreach ($member_ids as $member_id) {
            if (!empty(trim($member_id)) && $member_id != $group['leader_id']) {
                sendNotification(trim($member_id), $leader_message, 'student', "Admin Decision - " . ucfirst($action_text));
            }
        }
    }
    
    // Log the activity
    $stmt = $conn->prepare("
        INSERT INTO activity_logs (user_id, activity_type, description, created_at)
        VALUES (?, 'admin_endorsement', ?, NOW())
    ");
    $description = ucfirst($action_text) . " research group '{$group['group_name']}' endorsement";
    $stmt->execute([$admin_id, $description]);
    
    // Commit transaction
    $conn->commit();
    
    echo json_encode([
        'success' => true,
        'message' => "Endorsement successfully {$action_text}!"
    ]);
    
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>