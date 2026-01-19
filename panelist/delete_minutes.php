<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/activity_logger.php');

if (!isset($_GET['id'])) {
    header("Location: minutes.php");
    exit;
}

$minutes_id = $_GET['id'];

// Verify ownership before deletion
$stmt = $conn->prepare("
    SELECT m.id
    FROM minutes m
    INNER JOIN defense_schedules ds ON m.defense_id = ds.id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    WHERE m.id = ? AND pa.panelist_id = ?
");
$stmt->execute([$minutes_id, $_SESSION['user_id']]);
$minute = $stmt->fetch(PDO::FETCH_ASSOC);

if ($minute) {
    try {
        // Start transaction
        $conn->beginTransaction();
        
        // Delete the minutes
        $stmt = $conn->prepare("DELETE FROM minutes WHERE id = ?");
        $stmt->execute([$minutes_id]);
        
        // Log the activity
        require_once '../includes/activity_logger.php';
        $activityLogger = new ActivityLogger($conn);
        $activityLogger->logActivity($_SESSION['user_id'], 'Deleted defense minutes', 'minutes', $minutes_id);
        
        // Commit transaction
        $conn->commit();
        
        header("Location: minutes.php?success=1");
    } catch (PDOException $e) {
        // Rollback transaction on error
        $conn->rollBack();
        header("Location: minutes.php?error=1");
    }
} else {
    header("Location: minutes.php?error=2");
}

exit;