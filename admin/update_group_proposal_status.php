<?php
session_start();
header('Content-Type: application/json');

// Check if user is admin
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once '../db/database.php';
require_once '../includes/activity_logger.php';

// Check if request is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get and validate input
$group_id = isset($_POST['group_id']) ? intval($_POST['group_id']) : 0;
$proposal_status = isset($_POST['proposal_status']) ? trim($_POST['proposal_status']) : '';

// Validate inputs
if ($group_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid group ID']);
    exit;
}

if (!in_array($proposal_status, ['approved', 'rejected'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid proposal status']);
    exit;
}

try {
    // Start transaction
    $conn->beginTransaction();
    
    // Check if group exists
    $check_stmt = $conn->prepare("SELECT id, group_name FROM research_groups WHERE id = ?");
    $check_stmt->execute([$group_id]);
    $group = $check_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$group) {
        throw new Exception('Group not found');
    }
    
    // Check if proposal_status column exists, if not add it
    $column_check = $conn->query("SHOW COLUMNS FROM research_groups LIKE 'proposal_status'");
    if ($column_check->rowCount() == 0) {
        $conn->exec("ALTER TABLE research_groups ADD COLUMN proposal_status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending'");
    }
    
    // Update group proposal status
    $update_stmt = $conn->prepare("
        UPDATE research_groups 
        SET proposal_status = ? 
        WHERE id = ?
    ");
    
    $update_result = $update_stmt->execute([$proposal_status, $group_id]);
    
    if (!$update_result) {
        throw new Exception('Failed to update group proposal status');
    }
    
    // Log the activity
    if (isset($_SESSION['user_id'])) {
        $activity_logger = new ActivityLogger($conn);
        $activity_description = "Group proposal {$proposal_status}: {$group['group_name']}";
        $activity_logger->logActivity(
            $_SESSION['user_id'], 
            'group_proposal_update', 
            $activity_description,
            ['group_id' => $group_id, 'proposal_status' => $proposal_status]
        );
    }
    
    // If approved, you might want to update related records or trigger notifications
    if ($proposal_status === 'approved') {
        // Optional: Update group phase or status - COMMENTED OUT since current_phase column doesn't exist
        /*
        $phase_update = $conn->prepare("
            UPDATE research_groups 
            SET current_phase = 'proposal_approved' 
            WHERE id = ? AND (current_phase IS NULL OR current_phase = 'proposal_pending')
        ");
        $phase_update->execute([$group_id]);
        */
        
        // Optional: Create notification for group members
        $notification_stmt = $conn->prepare("
            INSERT INTO notifications (user_id, title, message, type, created_at) 
            SELECT gm.user_id, 
                   'Scanned Documents Approved', 
                   CONCAT('Your group \'', rg.group_name, '\' scanned documents have been approved by the admin and can proceed to the next phase.'),
                   'success',
                   NOW()
            FROM group_members gm 
            JOIN research_groups rg ON gm.group_id = rg.id 
            WHERE gm.group_id = ?
        ");
        $notification_stmt->execute([$group_id]);
    } elseif ($proposal_status === 'rejected') {
        // Optional: Create notification for group members about rejection
        $notification_stmt = $conn->prepare("
            INSERT INTO notifications (user_id, title, message, type, created_at) 
            SELECT gm.user_id, 
                   'Scanned Documents Rejected', 
                   CONCAT('Your group \'', rg.group_name, '\' scanned documents have been rejected by the admin. Please review and resubmit.'),
                   'warning',
                   NOW()
            FROM group_members gm 
            JOIN research_groups rg ON gm.group_id = rg.id 
            WHERE gm.group_id = ?
        ");
        $notification_stmt->execute([$group_id]);
    }
    
    // Commit transaction
    $conn->commit();
    
    echo json_encode([
        'success' => true, 
        'message' => "Group proposal {$proposal_status} successfully",
        'group_name' => $group['group_name'],
        'proposal_status' => $proposal_status
    ]);
    
} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    
    error_log("Error updating group proposal status: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>