<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once('../db/database.php');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pdf_id'])) {
    $pdf_id = intval($_POST['pdf_id']);
    
    try {
        // Get file path before deletion
        $stmt = $conn->prepare("SELECT file_path FROM published_pdfs WHERE id = ?");
        $stmt->execute([$pdf_id]);
        $pdf = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$pdf) {
            echo json_encode(['success' => false, 'message' => 'PDF not found']);
            exit;
        }
        
        // Delete from database
        $stmt = $conn->prepare("DELETE FROM published_pdfs WHERE id = ?");
        $result = $stmt->execute([$pdf_id]);
        
        if ($result) {
            // Delete physical file
            // Add after line 30 (before unlink)
            if (file_exists($pdf['file_path'])) {
                if (!unlink($pdf['file_path'])) {
                    error_log("Failed to delete file: " . $pdf['file_path']);
                    echo json_encode(['success' => false, 'message' => 'Failed to delete physical file']);
                    exit;
                }
            } else {
                error_log("File not found: " . $pdf['file_path']);
            }
            
            echo json_encode(['success' => true, 'message' => 'PDF deleted successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to delete PDF from database']);
        }
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>