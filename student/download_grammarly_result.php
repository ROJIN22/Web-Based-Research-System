<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (!isset($_GET['id'])) {
    $_SESSION['error_message'] = "Invalid file ID.";
    header("Location: grammarly_results.php");
    exit;
}

$file_id = (int)$_GET['id'];

// Get student's group ID
$stmt = $conn->prepare("SELECT group_id FROM group_members WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$group_member = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group_member) {
    $_SESSION['error_message'] = "You are not assigned to any research group.";
    header("Location: grammarly_results.php");
    exit;
}

// Get file details and verify access
$stmt = $conn->prepare("
    SELECT gr.*, rg.group_name 
    FROM grammarly_results gr
    JOIN research_groups rg ON gr.group_id = rg.id
    WHERE gr.id = ? AND gr.group_id = ?
");
$stmt->execute([$file_id, $group_member['group_id']]);
$file = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$file) {
    $_SESSION['error_message'] = "File not found or access denied.";
    header("Location: grammarly_results.php");
    exit;
}

$file_path = $file['file_path'];

if (!file_exists($file_path)) {
    $_SESSION['error_message'] = "File not found on server.";
    header("Location: grammarly_results.php");
    exit;
}

// Set headers for file download
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $file['original_filename'] . '"');
header('Content-Length: ' . filesize($file_path));
header('Cache-Control: must-revalidate');
header('Pragma: public');

// Output file
readfile($file_path);
exit;
?>