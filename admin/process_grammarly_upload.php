<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Validate inputs
        if (!isset($_FILES['grammarly_file']) || !isset($_POST['group_id'])) {
            throw new Exception('Missing required fields');
        }

        $group_id = (int)$_POST['group_id'];
        $file = $_FILES['grammarly_file'];

        // Validate file
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('File upload error');
        }

        // Check file size (max 10MB)
        if ($file['size'] > 10 * 1024 * 1024) {
            throw new Exception('File size too large. Maximum 10MB allowed.');
        }

        // Check file type
        $allowed_types = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'text/plain'];
        $file_info = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($file_info, $file['tmp_name']);
        finfo_close($file_info);

        if (!in_array($mime_type, $allowed_types)) {
            throw new Exception('Invalid file type. Only PDF, DOC, DOCX, and TXT files are allowed.');
        }

        // Verify group exists
        $stmt = $conn->prepare("SELECT group_name FROM research_groups WHERE id = ? AND status = 'active'");
        $stmt->execute([$group_id]);
        $group = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$group) {
            throw new Exception('Invalid research group selected');
        }

        // Create upload directory if it doesn't exist
        $upload_dir = '../uploads/grammarly_results/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        // Generate unique filename
        $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $unique_filename = uniqid('grammarly_') . '.' . $file_extension;
        $file_path = $upload_dir . $unique_filename;

        // Move uploaded file
        if (!move_uploaded_file($file['tmp_name'], $file_path)) {
            throw new Exception('Failed to save uploaded file');
        }

        // Save to database
        $stmt = $conn->prepare("
            INSERT INTO grammarly_results (group_id, original_filename, stored_filename, file_path, uploaded_by, uploaded_at) 
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        
        $stmt->execute([
            $group_id,
            $file['name'],
            $unique_filename,
            $file_path,
            $_SESSION['user_id']
        ]);

        // Create notifications for group members
        $stmt = $conn->prepare("
            INSERT INTO notifications (user_id, title, message, type, created_at)
            SELECT gm.user_id, 
                   'Grammarly Results Available', 
                   CONCAT('Grammarly results have been uploaded for your group: ', rg.group_name),
                   'grammarly_result',
                   NOW()
            FROM group_members gm
            JOIN research_groups rg ON gm.group_id = rg.id
            WHERE gm.group_id = ?
        ");
        $stmt->execute([$group_id]);

        $_SESSION['success_message'] = 'Grammarly results uploaded successfully and notifications sent to group members!';
        header('Location: tech_based.php');
        exit;

    } catch (Exception $e) {
        $_SESSION['error_message'] = 'Error: ' . $e->getMessage();
        header('Location: tech_based.php');
        exit;
    }
} else {
    header('Location: tech_based.php');
    exit;
}
?>