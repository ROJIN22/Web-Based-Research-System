<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

require_once('../db/database.php');

header('Content-Type: application/json');

$group_id = $_GET['group_id'] ?? null;
$defense_type = $_GET['defense_type'] ?? null;

if (!$group_id) {
    echo json_encode(['success' => false, 'message' => 'Group ID is required']);
    exit;
}

try {
    $validation_results = [];
    $all_phases_completed = true;
    $blocking_phases = [];
    
    // Define phase requirements based on defense type
    $required_phases = [];
    
    if ($defense_type === 'title_hearing') {
        $required_phases = ['Phase 1%Title Hearing%'];
    } elseif ($defense_type === 'proposal_defense') {
        $required_phases = ['Phase 1%Title Hearing%', 'Phase 3%Proposal%'];
    } elseif ($defense_type === 'proposal_defense') {
        $required_phases = ['Phase 1%Title Hearing%', 'Phase 3%Proposal%', 'Phase 4%Final Oral Defense%'];
    } else {
        // For backward compatibility, check Phase 1 by default
        $required_phases = ['Phase 1%Title Hearing%'];
    }
    
    // Check each required phase
    foreach ($required_phases as $phase_pattern) {
        $stmt = $conn->prepare("
            SELECT h.id, h.header_title,
                   COUNT(ci.id) as total_items,
                   COUNT(CASE WHEN ci.is_completed = 1 THEN 1 END) as completed_items
            FROM checklist_multiple_headers h
            LEFT JOIN checklist_items ci ON h.id = ci.header_id
            WHERE h.group_id = ? AND h.header_title LIKE ?
            GROUP BY h.id, h.header_title
        ");
        $stmt->execute([$group_id, $phase_pattern]);
        $phase_data = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($phase_data) {
            $total_items = (int)$phase_data['total_items'];
            $completed_items = (int)$phase_data['completed_items'];
            $phase_completed = ($total_items > 0 && $completed_items === $total_items);
            
            $validation_results[] = [
                'phase' => $phase_data['header_title'],
                'total_items' => $total_items,
                'completed_items' => $completed_items,
                'completed' => $phase_completed
            ];
            
            if (!$phase_completed) {
                $all_phases_completed = false;
                $blocking_phases[] = $phase_data['header_title'] . " ({$completed_items}/{$total_items} items completed)";
            }
        }
    }
    
    // Generate appropriate message
    $message = '';
    if ($all_phases_completed) {
        $message = 'All required phases are fully completed - Ready for scheduling';
    } else {
        $phase_list = implode(', ', $blocking_phases);
        $message = "Scheduling blocked - Incomplete phases: {$phase_list}";
    }
    
    echo json_encode([
        'success' => true,
        'all_phases_completed' => $all_phases_completed,
        'validation_results' => $validation_results,
        'blocking_phases' => $blocking_phases,
        'defense_type' => $defense_type,
        'message' => $message
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>