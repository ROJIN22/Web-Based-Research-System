<?php
session_start();
require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

try {
    // Validate input
    if (!isset($_POST['form_name']) || !isset($_POST['description']) || !isset($_POST['category'])) {
        throw new Exception('Missing required fields');
    }

    if (!isset($_FILES['form_file']) || $_FILES['form_file']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File upload error');
    }

    $form_name = trim($_POST['form_name']);
    $description = trim($_POST['description']);
    $category = trim($_POST['category']);
    $file = $_FILES['form_file'];

    // Validate file type
    $allowed_types = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    $file_type = mime_content_type($file['tmp_name']);
    
    if (!in_array($file_type, $allowed_types)) {
        throw new Exception('Invalid file type. Only PDF and DOC/DOCX files are allowed.');
    }

    // Generate unique filename
    $file_ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $new_filename = uniqid('form_') . '.' . $file_ext;
    $upload_path = '../uploads/forms/';

    // Create upload directory if it doesn't exist
    if (!file_exists($upload_path)) {
        mkdir($upload_path, 0777, true);
    }

    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $upload_path . $new_filename)) {
        throw new Exception('Failed to save file');
    }

    // Save to database
    $stmt = $conn->prepare("
        INSERT INTO forms (form_name, description, file_path, category, downloads, created_at)
        VALUES (?, ?, ?, ?, 0, NOW())
    ");

    $stmt->execute([$form_name, $description, $new_filename, $category]);

    echo json_encode(['success' => true]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>