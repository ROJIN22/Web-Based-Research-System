<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error_message'] = "Invalid form ID.";
    header("Location: forms.php");
    exit;
}

$form_id = (int)$_GET['id'];

try {
    // Get form details from database
    $stmt = $conn->prepare("SELECT * FROM forms WHERE id = ?");
    $stmt->execute([$form_id]);
    $form = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$form) {
        $_SESSION['error_message'] = "Form not found.";
        header("Location: forms.php");
        exit;
    }

    // Construct file path
    $file_path = '../uploads/forms/' . $form['file_path'];
    
    // Check if file exists
    if (!file_exists($file_path)) {
        $_SESSION['error_message'] = "File not found on server.";
        header("Location: forms.php");
        exit;
    }

    // Update download count
    $update_stmt = $conn->prepare("UPDATE forms SET downloads = downloads + 1 WHERE id = ?");
    $update_stmt->execute([$form_id]);

    // Get file information
    $file_info = pathinfo($file_path);
    $file_name = $form['form_name'] . '.' . $file_info['extension'];

    // Set headers for download
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $file_name . '"');
    header('Content-Length: ' . filesize($file_path));
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Expires: 0');

    // Clear output buffer
    ob_clean();
    flush();

    // Read and output file
    readfile($file_path);
    exit;

} catch (PDOException $e) {
    $_SESSION['error_message'] = "Error downloading file: " . $e->getMessage();
    header("Location: forms.php");
    exit;
}
?>