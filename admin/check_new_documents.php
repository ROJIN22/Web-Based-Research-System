<?php
session_start();
require_once '../db/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$query = "SELECT COUNT(*) as count FROM documents 
          WHERE adviser_approved = 1 
          AND coordinator_approved = 1 
          AND admin_reviewed = 0
          AND document_type IN ('final_paper', 'research_paper', 'thesis')
          AND upload_date > DATE_SUB(NOW(), INTERVAL 1 HOUR)";

$stmt = $pdo->prepare($query);
$stmt->execute();
$result = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode(['new_documents' => $result['count']]);
?>