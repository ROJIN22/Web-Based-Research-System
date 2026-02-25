<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("HTTP/1.0 403 Forbidden");
    exit;
}

require_once('../db/database.php');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("HTTP/1.0 400 Bad Request");
    exit;
}

$document_id = (int)$_GET['id'];

// Get document information and verify access
$stmt = $conn->prepare("
    SELECT d.*, rg.group_name, u.full_name as student_name, c.course_code
    FROM documents d
    JOIN research_groups rg ON d.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    WHERE d.id = ?
");
$stmt->execute([$document_id]);
$document = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$document) {
    header("HTTP/1.0 404 Not Found");
    exit;
}

// Check if this is a Google Drive link
if (preg_match('/^https:\/\/(docs|drive)\.google\.com\/.+$/', $document['file_path'])) {
    // Handle Google Drive documents
    $drive_link = $document['file_path'];
    
    // Extract file ID and create preview URL if possible
    if (preg_match('/\/file\/d\/([a-zA-Z0-9-_]+)/', $drive_link, $matches)) {
        $file_id = $matches[1];
        $preview_url = "https://drive.google.com/file/d/{$file_id}/preview";
        
        // Redirect to Google Drive preview
        header("Location: " . $preview_url);
        exit;
    } else {
        // If we can't extract file ID, redirect to original link
        header("Location: " . $drive_link);
        exit;
    }
} else {
    // Handle local file uploads
    $file_path = '../uploads/' . $document['file_path'];
    
    if (!file_exists($file_path)) {
        header("HTTP/1.0 404 Not Found");
        echo "File not found.";
        exit;
    }
    
    // Get file extension to determine content type
    $file_extension = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
    $content_types = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'txt' => 'text/plain',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif'
    ];
    
    $content_type = $content_types[$file_extension] ?? 'application/octet-stream';
    
    // Set headers for file viewing
    header('Content-Type: ' . $content_type);
    header('Content-Disposition: inline; filename="' . basename($document['title']) . '.' . $file_extension . '"');
    header('Content-Length: ' . filesize($file_path));
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    
    // Output the file
    readfile($file_path);
    exit;
}
?>