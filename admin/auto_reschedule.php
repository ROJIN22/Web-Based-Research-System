<?php
// Function to automatically create reschedule notification when defense fails
function createRescheduleNotification($group_id, $failed_defense_id, $conn) {
    // Get group members
    $stmt = $conn->prepare("
        SELECT gm.user_id, u.full_name, u.email
        FROM group_members gm
        JOIN users u ON gm.user_id = u.id
        WHERE gm.group_id = ?
    ");
    $stmt->execute([$group_id]);
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Create notifications for each member
    foreach ($members as $member) {
        $stmt = $conn->prepare("
            INSERT INTO notifications (user_id, message, type, defense_id, created_at)
            VALUES (?, ?, 'defense_reschedule', ?, NOW())
        ");
        $message = "Your defense has failed. Please contact your advisor to schedule a new defense attempt.";
        $stmt->execute([$member['user_id'], $message, $failed_defense_id]);
    }
    
    // Log the reschedule requirement
    require_once('../includes/activity_logger.php');
    $logger = new ActivityLogger($conn);
    $logger->logActivity(0, 'defense_failed', "Group ID {$group_id} requires rescheduling after failed defense");
}
?>