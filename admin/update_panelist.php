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
    $name = $_POST['name'];
    $position = $_POST['position'];
    $contact = $_POST['contact'];
    
    try {
        // Begin transaction
        $conn->beginTransaction();
        
        // First check if panelist exists and is actually a panelist
        $check_stmt = $conn->prepare("SELECT role FROM users WHERE id = ? AND role = 'panelist'");
        $check_stmt->execute([$panelist_id]);
        
        if ($check_stmt->rowCount() === 0) {
            throw new Exception("Invalid panelist ID or user is not a panelist");
        }
        
        // Update the panelist information
        $update_stmt = $conn->prepare("
            UPDATE users 
            SET full_name = ?, 
                position = ?, 
                contact = ?
            WHERE id = ? AND role = 'panelist'
        ");
        
        $update_stmt->execute([$name, $position, $contact, $panelist_id]);
        
        // Commit transaction
        $conn->commit();
        
        $_SESSION['success_message'] = "Panelist information updated successfully";
    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollBack();
        $_SESSION['error_message'] = "Error updating panelist: " . $e->getMessage();
    }
} else {
    $_SESSION['error_message'] = "Invalid request";
}

// Redirect back to panelists page
header("Location: panelists.php");
exit;
?>