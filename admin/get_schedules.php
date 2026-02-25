<?php
require_once('../db/database.php');

// Function to format defense type for display
function formatDefenseType($defense_type) {
    switch($defense_type) {
        case 'TITLE_HEARING':
            return 'TITLE HEARING';
        case 'PROPOSAL':
            return 'PROPOSAL';
        case 'FINAL':
            return 'FINAL ORAL DEFENSE';
        default:
            return strtoupper(str_replace('_', ' ', $defense_type));
    }
}

try {
    $stmt = $conn->query("
        SELECT 
            ds.*,
            rg.group_name,
            rg.research_title
        FROM defense_schedules ds
        JOIN research_groups rg ON ds.group_id = rg.id
        WHERE ds.status IN ('active', 'pending')
    ");
    
    $events = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $events[] = [
            'title' => $row['group_name'] . ' - ' . formatDefenseType($row['defense_type']) . 
                      ($row['status'] === 'pending' ? ' (Pending)' : ''),
            'start' => $row['defense_date'] . 'T' . $row['defense_time'],
            'end' => $row['defense_date'] . 'T' . date('g:i A', strtotime($row['defense_time'] . ' +2 hours')),
            'id' => $row['id'],
            'className' => $row['status'] === 'pending' ? 'pending-event' : 'active-event'
        ];
    }
    
    echo json_encode($events);
} catch (PDOException $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>