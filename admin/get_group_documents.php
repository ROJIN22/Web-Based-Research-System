<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

require_once('../db/database.php');

header('Content-Type: application/json');

if (!isset($_GET['group_id']) || !is_numeric($_GET['group_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid group ID']);
    exit;
}

$group_id = intval($_GET['group_id']);

try {
    // Get approved documents for the group
    $stmt = $conn->prepare("
        SELECT 
            d.id,
            d.title,
            d.document_type,
            d.file_path,
            d.submission_date,
            d.coordinator_comments,
            d.status,
            u.full_name as submitted_by_name
        FROM documents d
        LEFT JOIN users u ON d.submitted_by = u.id
        WHERE d.group_id = ? AND d.status = 'approved'
        ORDER BY d.submission_date DESC
    ");
    
    $stmt->execute([$group_id]);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'documents' => $documents
    ]);
    
} catch (Exception $e) {
    error_log("Error fetching group documents: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Error fetching documents'
    ]);
}
?>