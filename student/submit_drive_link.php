<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Validate POST data
$group_id = $_POST['group_id'] ?? null;
$title = trim($_POST['title'] ?? '');
$drive_link = trim($_POST['drive_link'] ?? '');

if (!$group_id || !$title || !$drive_link) {
    header("Location: research_group.php?error=missing");
    exit;
}

// Optional: Validate Google Drive link pattern
if (!preg_match('/^https:\/\/drive\.google\.com\/.+$/', $drive_link)) {
    header("Location: research_group.php?error=invalidlink");
    exit;
}

// Insert into research_documents table
try {
    $stmt = $conn->prepare("INSERT INTO research_documents (group_id, title, drive_link, uploaded_by, uploaded_at) VALUES (?, ?, ?, ?, NOW())");
    $stmt->execute([
        $group_id,
        $title,
        $drive_link,
        $_SESSION['user_id']
    ]);
    header("Location: research_group.php?success=1");
    exit;
} catch (Exception $e) {
    header("Location: research_group.php?error=dberror");
    exit;
}
?>