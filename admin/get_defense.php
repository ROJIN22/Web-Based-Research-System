<?php
// Prevent any output before JSON
ob_start();
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    ob_end_clean();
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

// Clear any output buffer and set JSON header
ob_end_clean();
header('Content-Type: application/json');

if (isset($_GET['id'])) {
    try {
        // Get defense details
        $stmt = $conn->prepare("
            SELECT s.*, rg.group_name 
            FROM defense_schedules s
            JOIN research_groups rg ON s.group_id = rg.id
            WHERE s.id = ?
        ");
        $stmt->execute([$_GET['id']]);
        $defense = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$defense) {
            echo json_encode(['success' => false, 'message' => 'Defense not found']);
            exit;
        }

        // Get assigned panelists
        $stmt = $conn->prepare("
            SELECT panelist_id 
            FROM panel_assignments 
            WHERE defense_id = ?
        ");
        $stmt->execute([$_GET['id']]);
        $defense['panelists'] = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'panelist_id');

        echo json_encode(['success' => true, 'defense' => $defense]);
    } catch (Exception $e) {
        error_log('Error in get_defense.php: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Error fetching defense details']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'No defense ID provided']);
}
?>