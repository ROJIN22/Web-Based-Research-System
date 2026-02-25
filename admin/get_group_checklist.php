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

if (!$group_id) {
    echo json_encode(['success' => false, 'message' => 'Group ID is required']);
    exit;
}

try {
    // Get checklist headers and items
    $stmt = $conn->prepare("
        SELECT h.id, h.header_title, h.header_order,
               ci.id as item_id, ci.item_text, ci.is_completed, ci.completed_at
        FROM checklist_multiple_headers h
        LEFT JOIN checklist_items ci ON h.id = ci.header_id
        WHERE h.group_id = ?
        ORDER BY h.header_order, ci.id
    ");
    $stmt->execute([$group_id]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Group results by header
    $headers = [];
    $total_items = 0;
    $completed_items = 0;
    
    foreach ($results as $row) {
        $header_id = $row['id'];
        
        if (!isset($headers[$header_id])) {
            $headers[$header_id] = [
                'id' => $header_id,
                'title' => $row['header_title'],
                'order' => $row['header_order'],
                'items' => []
            ];
        }
        
        if ($row['item_id']) {
            $headers[$header_id]['items'][] = [
                'id' => $row['item_id'],
                'text' => $row['item_text'],
                'is_completed' => $row['is_completed'],
                'completed_at' => $row['completed_at']
            ];
            
            $total_items++;
            if ($row['is_completed']) {
                $completed_items++;
            }
        }
    }
    
    // If no custom headers, use default checklist
    if (empty($headers)) {
        $default_items = [
            
        ];
        
        $headers[0] = [
            'id' => 0,
            'title' => 'Research Progress',
            'order' => 1,
            'items' => []
        ];
        
        foreach ($default_items as $item_text) {
            $headers[0]['items'][] = [
                'id' => 0,
                'text' => $item_text,
                'is_completed' => 0,
                'completed_at' => null
            ];
            $total_items++;
        }
    }
    
    // Calculate progress
    $progress = [
        'total' => $total_items,
        'completed' => $completed_items,
        'percentage' => $total_items > 0 ? round(($completed_items / $total_items) * 100, 1) : 0
    ];
    
    echo json_encode([
        'success' => true,
        'headers' => array_values($headers),
        'progress' => $progress
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>