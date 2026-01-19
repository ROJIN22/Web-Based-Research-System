<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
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
    $stmt = $conn->prepare("SELECT id, title, document_type, file_path, submission_date, status FROM documents WHERE group_id = ? AND status = 'approved' ORDER BY submission_date DESC");
    $stmt->execute([$group_id]);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $first_id = null;
    if (!empty($documents)) {
        $first_id = $documents[0]['id'] ?? null;
    }

    echo json_encode([
        'success' => true,
        'count' => count($documents),
        'first_document_id' => $first_id,
        'documents' => $documents
    ]);
} catch (Exception $e) {
    error_log('Coordinator get_group_documents error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error fetching documents']);
}
?>