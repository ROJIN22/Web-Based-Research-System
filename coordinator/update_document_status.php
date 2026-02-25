<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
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
    if ($status === 'approved') {
        // Update document status to coordinator_approved
        $stmt = $conn->prepare("
            UPDATE documents 
            SET status = 'coordinator_approved', 
                approved_by = ?, 
                approved_date = CURRENT_TIMESTAMP, 
                coordinator_approval_date = CURRENT_TIMESTAMP
            WHERE id = ? AND submission_type = 'scanned'
        ");
        $result = $stmt->execute([$_SESSION['user_id'], $document_id]);
        
        // Debug: Check if the update actually worked
        if ($result && $stmt->rowCount() > 0) {
            // Get document details for checklist management
            $doc_stmt = $conn->prepare("
                SELECT d.document_type, d.group_id, d.title, d.user_id, d.status
                FROM documents d
                WHERE d.id = ?
            ");
            $doc_stmt->execute([$document_id]);
            $document = $doc_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($document && $document['group_id']) {
                // Auto-approve corresponding checklist item
                $checklist_stmt = $conn->prepare("
                    UPDATE checklist_items 
                    SET is_completed = 1, completed_at = CURRENT_TIMESTAMP
                    WHERE group_id = ? AND item_text = ? AND is_completed = 0
                ");
                $checklist_stmt->execute([$document['group_id'], $document['document_type']]);
                
                // Log the automatic approval
                if ($checklist_stmt->rowCount() > 0) {
                    $stmt_log = $conn->prepare("INSERT INTO activity_logs (user_id, activity, timestamp) VALUES (?, ?, NOW())");
                    $activity = "Automatically approved checklist item '{$document['document_type']}' for group ID {$document['group_id']} upon scanned document approval";
                    $stmt_log->execute([$_SESSION['user_id'], $activity]);
                }
                
                // Send notification to student about approval and checklist update
                $notification_stmt = $conn->prepare("
                    INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                    VALUES (?, 'Scanned Document Approved', 'Your scanned document has been approved by the coordinator. The corresponding checklist item has been automatically marked as completed.', 'scanned_document_approved', ?, NOW())
                ");
                $notification_stmt->execute([$document['user_id'], $document_id]);
            }
            
            // Notify admin about coordinator-approved scanned document
            $admin_stmt = $conn->prepare("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
            $admin_stmt->execute();
            $admin = $admin_stmt->fetch();
            
            if ($admin) {
                $notification_stmt = $conn->prepare("
                    INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                    VALUES (?, 'Scanned Document Ready for Review', 'A scanned document has been approved by the coordinator and is now available for admin review.', 'scanned_document_coordinator_approved', ?, NOW())
                ");
                $notification_stmt->execute([$admin['id'], $document_id]);
            }
            
            // Log activity
            $stmt_log = $conn->prepare("INSERT INTO activity_logs (user_id, activity, timestamp) VALUES (?, ?, NOW())");
            $activity = "Updated scanned document status to: coordinator_approved";
            $stmt_log->execute([$_SESSION['user_id'], $activity]);
            
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true, 
                'message' => 'Document approved successfully',
                'new_status' => 'coordinator_approved'
            ]);
        } else {
            throw new Exception('No document was updated. Document may not exist or may not be a scanned document.');
        }
        
    } elseif ($status === 'rejected') {
        // Update document status to coordinator_rejected
        $stmt = $conn->prepare("
            UPDATE documents 
            SET status = 'coordinator_rejected', approved_by = ?, approved_date = CURRENT_TIMESTAMP
            WHERE id = ? AND submission_type = 'scanned'
        ");
        $result = $stmt->execute([$_SESSION['user_id'], $document_id]);
        
        if ($result && $stmt->rowCount() > 0) {
            // Get document details for notification
            $doc_stmt = $conn->prepare("
                SELECT d.user_id, d.title
                FROM documents d
                WHERE d.id = ?
            ");
            $doc_stmt->execute([$document_id]);
            $document = $doc_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($document) {
                // Send notification to student about rejection
                $notification_stmt = $conn->prepare("
                    INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                    VALUES (?, 'Scanned Document Rejected', 'Your scanned document has been rejected by the Subject Teacher. Please review and resubmit if necessary.', 'scanned_document_rejected', ?, NOW())
                ");
                $notification_stmt->execute([$document['user_id'], $document_id]);
            }
            
            // Log activity
            $stmt_log = $conn->prepare("INSERT INTO activity_logs (user_id, activity, timestamp) VALUES (?, ?, NOW())");
            $activity = "Updated scanned document status to: coordinator_rejected";
            $stmt_log->execute([$_SESSION['user_id'], $activity]);
            
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true, 
                'message' => 'Document rejected successfully',
                'new_status' => 'coordinator_rejected'
            ]);
        } else {
            throw new Exception('No document was updated. Document may not exist or may not be a scanned document.');
        }
    }
    
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>