<?php
header('Content-Type: application/json');
require_once '../db/connection.php';

try {
    // Get POST data
    $data = json_decode(file_get_contents('php://input'), true);
    
    // Insert into research_groups
    $stmt = $conn->prepare("INSERT INTO research_groups (group_name, research_title, members, advisor, stage) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssss", 
        $data['groupName'],
        $data['researchTitle'],
        $data['members'],
        $data['advisor'],
        $data['stage']
    );
    $stmt->execute();
    $group_id = $conn->insert_id;
    
    // Log activity
    $stmt = $conn->prepare("INSERT INTO group_activities (group_id, activity_type, description, created_by) VALUES (?, 'creation', 'Group created', 'admin')");
    $stmt->bind_param("i", $group_id);
    $stmt->execute();
    
    echo json_encode(['success' => true, 'message' => 'Group added successfully']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>