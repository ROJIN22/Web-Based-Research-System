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

// Get the JSON payload
$data = json_decode(file_get_contents('php://input'), true);
$id = isset($data['id']) ? (int)$data['id'] : 0;

try {
    // Begin transaction
    $conn->beginTransaction();

    // First delete panel assignments
    $stmt = $conn->prepare("DELETE FROM panel_assignments WHERE defense_id = ?");
    $stmt->execute([$id]);

    // Then delete the defense schedule
    $stmt = $conn->prepare("DELETE FROM defense_schedules WHERE id = ?");
    $stmt->execute([$id]);

    // Commit transaction
    $conn->commit();

    echo json_encode(['success' => true, 'message' => 'Defense schedule deleted successfully']);
} catch (PDOException $e) {
    // Rollback transaction on error
    $conn->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error deleting defense schedule: ' . $e->getMessage()]);
}
?>