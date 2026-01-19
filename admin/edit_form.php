<?php
// Prevent any output before JSON
ob_start();
error_reporting(0); // Suppress PHP warnings/notices
ini_set('display_errors', 0);

session_start();
require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    ob_clean(); // Clear any output
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

try {
    // Validate input
    if (!isset($_POST['form_id']) || !isset($_POST['form_name']) || !isset($_POST['description']) || !isset($_POST['category'])) {
        throw new Exception('All fields are required');
    }

    $formId = intval($_POST['form_id']);
    $formName = trim($_POST['form_name']);
    $description = trim($_POST['description']);
    $category = $_POST['category'];

    if (empty($formName) || empty($description) || empty($category)) {
        throw new Exception('All fields must be filled');
    }

    // Validate category
    $validCategories = ['proposal', 'defense', 'evaluation', 'redefense'];
    if (!in_array($category, $validCategories)) {
        throw new Exception('Invalid category');
    }

    // Check if form exists
    $stmt = $conn->prepare("SELECT * FROM forms WHERE id = ?");
    $stmt->execute([$formId]);
    $existingForm = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$existingForm) {
        throw new Exception('Form not found');
    }

    // Handle file upload if provided
    $fileName = $existingForm['file_name'];
    $filePath = $existingForm['file_path'];
    
    if (isset($_FILES['form_file']) && $_FILES['form_file']['error'] === UPLOAD_ERR_OK) {
        $uploadedFile = $_FILES['form_file'];
        $allowedTypes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
        
        if (!in_array($uploadedFile['type'], $allowedTypes)) {
            throw new Exception('Invalid file type. Only PDF, DOC, and DOCX files are allowed.');
        }
        
        if ($uploadedFile['size'] > 10 * 1024 * 1024) { // 10MB limit
            throw new Exception('File size too large. Maximum size is 10MB.');
        }
        
        // Delete old file
        if (file_exists($filePath)) {
            unlink($filePath);
        }
        
        // Generate new filename
        $fileExtension = pathinfo($uploadedFile['name'], PATHINFO_EXTENSION);
        $fileName = 'form_' . uniqid() . '.' . $fileExtension;
        $filePath = '../uploads/forms/' . $fileName;
        
        if (!move_uploaded_file($uploadedFile['tmp_name'], $filePath)) {
            throw new Exception('Failed to upload file');
        }
    }

    // Update form in database
    $stmt = $conn->prepare("UPDATE forms SET form_name = ?, description = ?, category = ?, file_name = ?, file_path = ? WHERE id = ?");
    $stmt->execute([$formName, $description, $category, $fileName, $filePath, $formId]);

    ob_clean(); // Clear any output
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'message' => 'Form updated successfully']);

} catch (Exception $e) {
    ob_clean(); // Clear any output
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>