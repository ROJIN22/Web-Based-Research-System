<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $panelist_id = $_POST['id'];
    
    try {
        // Begin transaction
        $conn->beginTransaction();
        
        // First check if panelist exists and is actually a panelist
        $check_stmt = $conn->prepare("SELECT role FROM users WHERE id = ? AND role = 'panelist'");
        $check_stmt->execute([$panelist_id]);
        
        if ($check_stmt->rowCount() === 0) {
            throw new Exception("Invalid panelist ID or user is not a panelist");
        }
        
        // Delete panel assignments
        $delete_assignments = $conn->prepare("DELETE FROM panel_assignments WHERE panelist_id = ?");
        $delete_assignments->execute([$panelist_id]);
        
        // Delete the panelist from users table
        $delete_panelist = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'panelist'");
        $delete_panelist->execute([$panelist_id]);
        
        // Commit transaction
        $conn->commit();
        
        $_SESSION['success_message'] = "Panelist deleted successfully";
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollBack();
        $_SESSION['error_message'] = "Error deleting panelist: " . $e->getMessage();
    }
} else {
    $_SESSION['error_message'] = "Invalid request";
}

// Redirect back to panelists page
header("Location: panelists.php");
exit;
?>