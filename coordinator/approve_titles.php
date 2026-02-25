<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/notification_handler.php');
require_once('../includes/coordinator_assignment.php');

// Handle title approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $group_id = $_POST['group_id'];
    $action = $_POST['action'];
    $comments = trim($_POST['comments'] ?? '');
    
    try {
        $conn->beginTransaction();
        
        if ($action === 'approve') {
            // Update title submissions status to coordinator_approved
            $stmt = $conn->prepare("UPDATE student_title_submissions SET approval_status = 'coordinator_approved', coordinator_comments = ?, coordinator_approval_date = NOW() WHERE group_id = ?");
            $stmt->execute([$comments, $group_id]);
            
            // Send notification to admin
            $stmt_group = $conn->prepare("
                SELECT rg.group_name, u.full_name as student_name 
                FROM research_groups rg 
                JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
                JOIN users u ON gm.user_id = u.id   
                WHERE rg.id = ?
            ");
            $stmt_group->execute([$group_id]);
            $group_info = $stmt_group->fetch(PDO::FETCH_ASSOC);
            
            // Get admin users
            $stmt_admin = $conn->prepare("SELECT id FROM users WHERE role = 'admin'");
            $stmt_admin->execute();
            $admin_users = $stmt_admin->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($admin_users as $admin) {
                $message = "Title submissions from {$group_info['group_name']} have been approved by coordinator and are ready for admin review and scheduling.";
                sendNotification($admin['id'], $message, 'admin', 'Titles Coordinator Approved');
            }
            
            $success_message = "Titles approved successfully! Admin has been notified for scheduling.";
            
        } elseif ($action === 'reject') {
            // Update title submissions status to coordinator_rejected
            $stmt = $conn->prepare("UPDATE student_title_submissions SET approval_status = 'coordinator_rejected', coordinator_comments = ?, coordinator_approval_date = NOW() WHERE group_id = ?");
            $stmt->execute([$comments, $group_id]);
            
            // Send notification to student group leader
            $stmt_group = $conn->prepare("
                SELECT rg.group_name, u.id as student_id, u.full_name as student_name 
                FROM research_groups rg 
                JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
                JOIN users u ON gm.user_id = u.id 
                WHERE rg.id = ?
            ");
            $stmt_group->execute([$group_id]);
            $group_info = $stmt_group->fetch(PDO::FETCH_ASSOC);
            
            $message = "Your title submissions have been rejected by the Subject Teacher. Please resubmit.";
            sendNotification($group_info['student_id'], $message, 'student', 'Titles Rejected');
            
            $success_message = "Titles rejected. Student has been notified.";
        }
        
        $conn->commit();
        $_SESSION['success_message'] = $success_message;
        header("Location: review_documents.php");
        exit;
        
    } catch (PDOException $e) {
        $conn->rollBack();
        $error_message = "Error processing titles: " . $e->getMessage();
    }
}

// Redirect back to review documents if accessed directly
header("Location: review_documents.php");
exit;
?>