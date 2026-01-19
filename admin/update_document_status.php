<?php
session_start();
// Fix session variable check - support both possible session variable names
if (!isset($_SESSION['user_role']) && !isset($_SESSION['role'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

$user_role = $_SESSION['user_role'] ?? $_SESSION['role'] ?? '';
if ($user_role !== 'admin') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get POST data
$document_id = isset($_POST['document_id']) ? intval($_POST['document_id']) : 0;
$status = isset($_POST['status']) ? $_POST['status'] : '';

// Validate input
if (!$document_id || !in_array($status, ['approved', 'rejected'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid input parameters']);
    exit;
}

try {
    // Check if this is a scanned document that was coordinator-approved
    $check_stmt = $conn->prepare("SELECT submission_type, status FROM documents WHERE id = ?");
    $check_stmt->execute([$document_id]);
    $doc_check = $check_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($doc_check && $doc_check['submission_type'] === 'scanned' && $doc_check['status'] !== 'coordinator_approved') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Scanned documents must be approved by coordinator first']);
        exit;
    }

    // Update document status with approval/rejection tracking
    if ($status === 'approved') {
        $final_status = ($doc_check['submission_type'] === 'scanned') ? 'admin_approved' : 'approved';
    } else {
        // FIXED: If rejecting a document that was endorsed by coordinator (admin_review status),
        // revert it back to coordinator_approved so coordinator can re-endorse without requiring advisor re-endorsement
        if ($doc_check['status'] === 'admin_review') {
            $final_status = 'coordinator_approved';
        } else {
            $final_status = 'rejected';
        }
    }
    
    $stmt = $conn->prepare("
        UPDATE documents 
        SET status = ?, approved_by = ?, approved_date = CURRENT_TIMESTAMP 
        WHERE id = ?
    ");
    $result = $stmt->execute([$final_status, $_SESSION['user_id'], $document_id]);

    if ($result) {
        // Get group information for notification
        $stmt = $conn->prepare("
            SELECT d.title, u.id as user_id, rg.group_name 
            FROM documents d
            JOIN research_groups rg ON d.group_id = rg.id
            JOIN users u ON d.user_id = u.id
            WHERE d.id = ?
        ");
        $stmt->execute([$document_id]);
        $doc_info = $stmt->fetch(PDO::FETCH_ASSOC);

        // Add notification for the student
        if ($doc_info) {
            $title = "Document " . ucfirst($status);
            $message = "Your document '{$doc_info['title']}' has been " 
                      . ($status === 'approved' ? 'approved' : 'rejected');
            
            $stmt = $conn->prepare("
                INSERT INTO notifications (user_id, title, message, type, is_read, created_at)
                VALUES (?, ?, ?, 'document_status', 0, CURRENT_TIMESTAMP)
            ");
            $stmt->execute([$doc_info['user_id'], $title, $message]);
        }

        // NEW: Auto-approve corresponding checklist item if document is approved
        if ($status === 'approved') {
            // Get document details
            $doc_stmt = $conn->prepare("
                SELECT d.document_type, d.group_id, d.title
                FROM documents d
                WHERE d.id = ?
            ");
            $doc_stmt->execute([$document_id]);
            $document = $doc_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($document && $document['group_id']) {
                // Find matching checklist item
                $checklist_stmt = $conn->prepare("
                    UPDATE checklist_items 
                    SET is_completed = 1, completed_at = CURRENT_TIMESTAMP
                    WHERE group_id = ? AND item_text = ? AND is_completed = 0
                ");
                $checklist_stmt->execute([$document['group_id'], $document['document_type']]);
                
                // Log the automatic approval
                if ($checklist_stmt->rowCount() > 0) {
                    require_once('../includes/activity_logger.php');
                    $logger = new ActivityLogger($conn);
                    $logger->logActivity($_SESSION['user_id'], 'checklist_auto_approval', 
                        "Automatically approved checklist item '{$document['document_type']}' for group ID {$document['group_id']} upon document approval");
                }
            }
        }
        
        // Send notification to student
        require_once('../includes/notification_handler.php');
        
        // Get student info
        $stmt = $conn->prepare("
            SELECT d.user_id, d.title, d.document_type, u.full_name as student_name
            FROM documents d
            JOIN users u ON d.user_id = u.id
            WHERE d.id = ?
        ");
        $stmt->execute([$document_id]);
        $doc_info = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($doc_info) {
            $status_text = ($status === 'approved') ? 'approved' : 'rejected';
            $checklist_update = ($status === 'approved') ? " Your checklist item '{$doc_info['document_type']}' has been automatically marked as completed." : "";
            
            $message = "Your document '{$doc_info['title']}' has been {$status_text} by the administrator.{$checklist_update}";
            sendNotification($doc_info['user_id'], $message, 'student', 'Document Status Update');
        }
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
    } else {
        throw new Exception('Failed to update document status');
    }
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Database error']);
}
?>