<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $group_id = $_POST['group_id'];
    $title = $_POST['title'];
    
    // Verify user is the group leader
    $stmt = $conn->prepare("
        SELECT role FROM group_members 
        WHERE group_id = ? AND user_id = ?
    ");
    $stmt->execute([$group_id, $_SESSION['user_id']]);
    $member = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$member) {
        header("Location: research_group.php?error=Unauthorized+access");
        exit;
    }
    
    if ($member['role'] !== 'leader') {
        header("Location: research_group.php?error=Only+group+leaders+can+upload+documents");
        exit;
    }
    
    // Verify user belongs to this group
    $stmt = $conn->prepare("
        SELECT COUNT(*) FROM group_members 
        WHERE group_id = ? AND user_id = ?
    ");
    $stmt->execute([$group_id, $_SESSION['user_id']]);
    if ($stmt->fetchColumn() == 0) {
        header("Location: research_group.php?error=Unauthorized+access");
        exit;
    }
    
    // Handle file upload
    if (isset($_FILES['document']) && $_FILES['document']['error'] == 0) {
        $file = $_FILES['document'];
        $file_name = $file['name'];
        $file_tmp = $file['tmp_name'];
        $file_size = $file['size'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        // Allowed file types
        $allowed = array('pdf', 'doc', 'docx');
        
        if (in_array($file_ext, $allowed)) {
            // Create uploads directory if it doesn't exist
            $upload_dir = '../uploads/research_documents/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            // Generate unique filename
            $new_file_name = uniqid('doc_') . '.' . $file_ext;
            $destination = $upload_dir . $new_file_name;
            
            // Add file locking mechanism
            $lock_file = '../uploads/locks/group_' . $group_id . '.lock';
            $lock_handle = fopen($lock_file, 'w');
            
            if (flock($lock_handle, LOCK_EX)) {
                // Perform upload operations
                if (move_uploaded_file($file_tmp, $destination)) {
                    try {
                        $stmt = $conn->prepare("
                            INSERT INTO research_documents 
                            (group_id, title, file_name, uploaded_by, uploaded_at) 
                            VALUES (?, ?, ?, ?, NOW())
                        ");
                        $stmt->execute([
                            $group_id,
                            $title,
                            $new_file_name,
                            $_SESSION['user_id']
                        ]);
                        
                        header("Location: research_group.php?success=Document+uploaded+successfully");
                        exit;
                    } catch (PDOException $e) {
                        unlink($destination); // Remove uploaded file if database insert fails
                        header("Location: research_group.php?error=Database+error:+" . urlencode($e->getMessage()));
                        exit;
                    }
                } else {
                    header("Location: research_group.php?error=Error+uploading+file");
                    exit;
                }
                flock($lock_handle, LOCK_UN);
            }
            fclose($lock_handle);
        } else {
            header("Location: research_group.php?error=Invalid+file+type.+Allowed:+PDF,+DOC,+DOCX");
            exit;
        }
    } else {
        header("Location: research_group.php?error=No+file+uploaded+or+file+too+large");
        exit;
    }
}

// If not POST request, redirect back
header("Location: research_group.php");
exit;