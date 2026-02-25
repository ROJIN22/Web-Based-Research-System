<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Unauthorized access']);
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

$data = json_decode(file_get_contents('php://input'), true);
$id = $data['id'] ?? null;

if ($id) {
    try {
        $conn->beginTransaction();
        
        // First, get the group members before deletion
        $stmt = $conn->prepare("
            SELECT gm.user_id, u.full_name, rg.group_name 
            FROM group_members gm 
            JOIN users u ON gm.user_id = u.id 
            JOIN research_groups rg ON gm.group_id = rg.id 
            WHERE gm.group_id = ?
        ");
        $stmt->execute([$id]);
        $group_members = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Store the unassigned members in session for highlighting in assign_group.php
        if (!empty($group_members)) {
            $group_name = $group_members[0]['group_name'];
            $member_ids = array_column($group_members, 'user_id');
            $member_names = array_column($group_members, 'full_name');
            
            $_SESSION['recently_unassigned'] = [
                'member_ids' => $member_ids,
                'member_names' => $member_names,
                'group_name' => $group_name,
                'timestamp' => time()
            ];
        }
        
        // Delete group members first
        $stmt = $conn->prepare("DELETE FROM group_members WHERE group_id = ?");
        $stmt->execute([$id]);
        
        // Then delete the research group
        $stmt = $conn->prepare("DELETE FROM research_groups WHERE id = ?");
        $success = $stmt->execute([$id]);
        
        $conn->commit();
        
        $message = $success ? 'Group deleted successfully!' : 'Failed to delete group.';
        if ($success && !empty($group_members)) {
            $message .= ' ' . count($group_members) . ' member(s) are now available for reassignment.';
        }
        
        echo json_encode([
            'success' => $success, 
            'message' => $message,
            'unassigned_count' => count($group_members)
        ]);
        
    } catch (Exception $e) {
        $conn->rollBack();
        echo json_encode(['success' => false, 'error' => 'Error deleting group: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid group ID.']);
}
?>
