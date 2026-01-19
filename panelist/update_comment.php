<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once('../db/database.php');

$response = ['success' => false, 'message' => 'Invalid request'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $comment_id = $_POST['comment_id'] ?? '';

    // Verify comment belongs to the current panelist
    $stmt = $conn->prepare("SELECT panelist_id FROM comments WHERE id = ?");
    $stmt->execute([$comment_id]);
    $comment = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($comment && $comment['panelist_id'] == $_SESSION['user_id']) {
        try {
            if ($action === 'edit') {
                $stmt = $conn->prepare("
                    UPDATE comments 
                    SET comment_text = ?, comment_type = ?
                    WHERE id = ? AND panelist_id = ?
                ");
                $stmt->execute([
                    $_POST['comment_text'],
                    $_POST['comment_type'],
                    $comment_id,
                    $_SESSION['user_id']
                ]);
                $response = ['success' => true, 'message' => 'Comment updated successfully'];
            }
            elseif ($action === 'delete') {
                $stmt = $conn->prepare("DELETE FROM comments WHERE id = ? AND panelist_id = ?");
                $stmt->execute([$comment_id, $_SESSION['user_id']]);
                $response = ['success' => true, 'message' => 'Comment deleted successfully'];
            }
        } catch (PDOException $e) {
            $response = ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
        }
    } else {
        $response = ['success' => false, 'message' => 'Unauthorized to modify this comment'];
    }
}

header('Content-Type: application/json');
echo json_encode($response);