<?php
session_start();
require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Check if ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: forms-management.php");
    exit;
}

$form_id = (int)$_GET['id'];

try {
    // Get form details from database
    $stmt = $conn->prepare("SELECT * FROM forms WHERE id = ?");
    $stmt->execute([$form_id]);
    $form = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$form) {
        $_SESSION['error'] = "Form not found.";
        header("Location: forms-management.php");
        exit;
    }

    // Construct proper file path - try multiple path formats
    $file_path = null;
    $possible_paths = [
        '../uploads/forms/' . $form['file_path'],  // Relative path
        $form['file_path'],                        // Full path stored in DB
        'uploads/forms/' . $form['file_path'],     // Alternative relative
        '../uploads/forms/' . basename($form['file_path']) // Just filename
    ];

    foreach ($possible_paths as $path) {
        if (file_exists($path)) {
            $file_path = $path;
            break;
        }
    }

    if (!$file_path) {
        $_SESSION['error'] = "File not found. Checked paths: " . implode(', ', $possible_paths);
        header("Location: forms-management.php");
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
    $_SESSION['error'] = "Error downloading file: " . $e->getMessage();
    header("Location: forms-management.php");
    exit;
}
?>
