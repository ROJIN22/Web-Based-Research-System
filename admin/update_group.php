<?php
session_start();
require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? null;
    $groupName = $_POST['groupName'] ?? '';
    $advisor_id = $_POST['advisor_id'] ?? null;
    $coordinator_id = $_POST['coordinator_id'] ?? null; // Add coordinator_id
    $department_id = $_POST['department_id'] ?? null;
    $stage = $_POST['stage'] ?? '';

    // Modified validation to remove research title requirement
    $isValid = $id && $groupName && $department_id && $stage;
    
    // Only require advisor_id for stages other than 'title_hearing' (TITLE HEARING PHASE)
    if ($stage !== 'title_hearing' && !$advisor_id) {
        $isValid = false;
    }
    
    if ($isValid) {
        // Update SQL to include coordinator_id
        $stmt = $conn->prepare("UPDATE research_groups SET group_name = ?, advisor_id = ?, coordinator_id = ?, department_id = ?, stage = ? WHERE id = ?");
        $success = $stmt->execute([$groupName, $advisor_id, $coordinator_id, $department_id, $stage, $id]);
        
        if ($success) {
            echo json_encode(['success' => true, 'message' => 'Group updated successfully']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to update group in database']);
        }
    } else {
        if ($stage === 'title_hearing') {
            echo json_encode(['success' => false, 'error' => 'Group name, department, and stage are required.']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Group name, advisor, department, and stage are required.']);
        }
    }
}
?>