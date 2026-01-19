<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get student's group_id and check if they're a group leader
$stmt = $conn->prepare("
    SELECT gm.group_id, gm.role, rg.group_name 
    FROM group_members gm
    LEFT JOIN research_groups rg ON gm.group_id = rg.id
    WHERE gm.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$result) {
    $error = "You are not assigned to any research group.";
    $group_id = null;
    $group_name = null;
    $is_group_leader = false;
} else {
    $group_id = $result['group_id'];
    $group_name = $result['group_name'];
    
    // Check if user is group leader for certain document types
    $is_group_leader = ($result['role'] === 'leader');
}

$error = '';
$success = '';

// Handle scanned document uploads - Only for group leaders
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_scanned']) && $group_id && $is_group_leader) {
    // Auto-set document type to 'SCANNED DOCUMENT' if not provided
    $document_type = trim($_POST['scanned_doc_type'] ?? 'SCANNED DOCUMENT');
    
    if (isset($_FILES['scanned_files']) && !empty($_FILES['scanned_files']['name'][0])) {
        $upload_dir = '../uploads/scanned_documents/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $uploaded_files = [];
        $files = $_FILES['scanned_files'];
        
        for ($i = 0; $i < count($files['name']); $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK) {
                $file_name = $files['name'][$i];
                $file_tmp = $files['tmp_name'][$i];
                $file_size = $files['size'][$i];
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                
                // Validate file type and size
                if ($file_ext === 'pdf' && $file_size <= 10 * 1024 * 1024) { // 10MB limit
                    $new_file_name = uniqid('scanned_') . '.pdf';
                    $destination = $upload_dir . $new_file_name;
                    
                    if (move_uploaded_file($file_tmp, $destination)) {
                        $uploaded_files[] = [
                            'original_name' => $file_name,
                            'file_path' => $destination,
                            'file_size' => $file_size
                        ];
                    }
                }
            }
        }
        
        if (!empty($uploaded_files)) {
            try {
                $conn->beginTransaction();
                
                foreach ($uploaded_files as $file) {
                    $stmt = $conn->prepare("
                        INSERT INTO documents (group_id, user_id, title, document_type, file_path, 
                                             original_filename, file_size, submission_type, submission_date, status, submitted_by) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'scanned', CURRENT_TIMESTAMP, 'pending_coordinator_review', ?)
                    ");
                    $stmt->execute([
                        $group_id,
                        $_SESSION['user_id'],
                        $file['original_name'],
                        $document_type,
                        $file['file_path'],
                        $file['original_name'],
                        $file['file_size'],
                        $_SESSION['user_id']
                    ]);
                }
                
                $conn->commit();
                $success = "Scanned documents uploaded successfully! " . count($uploaded_files) . " file(s) submitted for review.";
                
                // Log activity
                require_once('../includes/activity_logger.php');
                $logger = new ActivityLogger($conn);
                $logger->logActivity($_SESSION['user_id'], 'document_submission', 
                    "Uploaded " . count($uploaded_files) . " scanned document(s) for group: $group_name");
                
            } catch (Exception $e) {
                $conn->rollBack();
                $error = "Error uploading documents: " . $e->getMessage();
            }
        } else {
            $error = "No valid PDF files were uploaded";
        }
    } else {
        $error = "Please select files to upload";
    }
} else if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_scanned']) && (!$group_id || !$is_group_leader)) {
    $error = "Only group leaders can upload scanned documents.";
}

// Handle regular document submissions - Only for group leaders
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $group_id && !isset($_POST['upload_scanned']) && $is_group_leader) {
    $document_type = trim($_POST['document_type'] ?? '');
    
    if (!$document_type) {
        $error = "Please select a document type";
    } else if ($document_type === 'TITLE HEARING') {
        // Handle multiple title submissions with research info for each title
        $titles = [];
        $research_info = [];
        
        for ($i = 1; $i <= 5; $i++) {
            $title = trim($_POST["title_$i"] ?? '');
            if (!empty($title)) {
                $titles[] = $title;
                
                // Get research information for each title
                $research_info[] = [
                    'research_title' => trim($_POST["research_title_$i"] ?? ''),
                    'author_statements' => trim($_POST["author_statements_$i"] ?? ''),
                    'bibliographic_entries' => trim($_POST["bibliographic_entries_$i"] ?? ''),
                    'subject_topics' => trim($_POST["subject_topics_$i"] ?? ''),
                    'title_order' => $i
                ];
            }
        }
        
        if (count($titles) < 1) {
            $error = "Please provide at least 1 title for panelist voting";
        } elseif (count($titles) > 5) {
            $error = "Please provide no more than 5 titles for panelist voting";
        } else {
            try {
                $conn->beginTransaction();
                
                // Delete existing title suggestions for this group
                $stmt = $conn->prepare("DELETE FROM student_title_submissions WHERE group_id = ?");
                $stmt->execute([$group_id]);
                
                // Delete existing research info for this group
                $stmt = $conn->prepare("DELETE FROM student_research_info WHERE group_id = ?");
                $stmt->execute([$group_id]);
                
                // Insert new title submissions
                $stmt = $conn->prepare("
                    INSERT INTO student_title_submissions 
                    (group_id, title, submission_order, submitted_by, approval_status, created_at) 
                    VALUES (?, ?, ?, ?, 'pending', NOW())
                ");
                
                foreach ($titles as $index => $title) {
                    $stmt->execute([$group_id, $title, $index + 1, $_SESSION['user_id']]);
                }
                
                // Insert research information for each title
                $stmt = $conn->prepare("
                    INSERT INTO student_research_info 
                    (group_id, research_title, author_statements, bibliographic_entries, subject_topics, title_order, submitted_by, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                
                foreach ($research_info as $info) {
                    $stmt->execute([
                        $group_id, 
                        $info['research_title'], 
                        $info['author_statements'], 
                        $info['bibliographic_entries'], 
                        $info['subject_topics'], 
                        $info['title_order'], 
                        $_SESSION['user_id']
                    ]);
                }
                
                // Log the activity
                $title_count = count($titles);
                $activity = "Submitted {$title_count} title(s) for voting with research information: " . implode(', ', $titles);
                $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, activity, timestamp) VALUES (?, ?, NOW())");
                $stmt->execute([$_SESSION['user_id'], $activity]);
                
                // Send notification to advisor first (new workflow)
                require_once('../includes/notification_handler.php');
                
                // Get student name
                $stmt_student = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
                $stmt_student->execute([$_SESSION['user_id']]);
                $student_name = $stmt_student->fetchColumn();
                
                // Get the advisor for this group
                $stmt_advisor = $conn->prepare("SELECT advisor_id FROM research_groups WHERE id = ?");
                $stmt_advisor->execute([$group_id]);
                $advisor_id = $stmt_advisor->fetchColumn();
                
                if ($advisor_id) {
                    $advisor_message = "New title submissions for voting by {$student_name} from {$group_name}. Titles: " . implode(', ', $titles) . ". Please review and endorse to coordinator.";
                    sendNotification($advisor_id, $advisor_message, 'advisor', 'Title Submissions for Review');
                }
                
                $conn->commit();
                header("Location: documents.php?success=titles_submitted");
                exit;
            } catch (PDOException $e) {
                $conn->rollBack();
                $error = "An error occurred while saving the titles: " . $e->getMessage();
            }
        }
    } else {
        // Handle regular document submission with research info
        $title = trim($_POST['title'] ?? '');
        $drive_link = trim($_POST['drive_link'] ?? '');
        $research_title = trim($_POST['research_title'] ?? '');
        $author_statements = trim($_POST['author_statements'] ?? '');
        $bibliographic_entries = trim($_POST['bibliographic_entries'] ?? '');
        $subject_topics = trim($_POST['subject_topics'] ?? '');
        
        if (!$title || !$drive_link) {
            $error = "All fields are required";
        } else if (!filter_var($drive_link, FILTER_VALIDATE_URL) || 
                  !preg_match('/^https:\/\/(?:docs|drive)\.google\.com\/.+$/', $drive_link)) {
            $error = "Please enter a valid Google Drive link";
        } else {
            try {
                $conn->beginTransaction();
                
                // Get defense date for this group to calculate review deadline
                $stmt_defense = $conn->prepare("
                    SELECT defense_date 
                    FROM defense_schedules 
                    WHERE group_id = ? 
                    ORDER BY defense_date ASC 
                    LIMIT 1
                ");
                $stmt_defense->execute([$group_id]);
                $defense_date = $stmt_defense->fetchColumn();
                
                // Set review deadline to 3 days before defense date, or 7 days from now if no defense scheduled
                if ($defense_date) {
                    $review_deadline = date('Y-m-d H:i:s', strtotime($defense_date . ' -3 days'));
                } else {
                    $review_deadline = date('Y-m-d H:i:s', strtotime('+7 days'));
                }
                
                $stmt = $conn->prepare("
                    INSERT INTO documents 
                    (group_id, user_id, title, file_path, document_type, submission_date, review_deadline, status, submitted_by) 
                    VALUES (?, ?, ?, ?, ?, NOW(), ?, 'pending_advisor_review', ?)
                ");
                $stmt->execute([$group_id, $_SESSION['user_id'], $title, $drive_link, $document_type, $review_deadline, $_SESSION['user_id']]);
                
                // Insert or update research information
                $stmt = $conn->prepare("DELETE FROM student_research_info WHERE group_id = ?");
                $stmt->execute([$group_id]);
                
                $stmt = $conn->prepare("
                    INSERT INTO student_research_info 
                    (group_id, research_title, author_statements, bibliographic_entries, subject_topics, title_order, submitted_by, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([$group_id, $research_title, $author_statements, $bibliographic_entries, $subject_topics, 1, $_SESSION['user_id']]);
                
                // Log the activity
                $activity = "Submitted document: " . $title;
                $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, activity, timestamp) VALUES (?, ?, NOW())");
                $stmt->execute([$_SESSION['user_id'], $activity]);
                
                // Send notification to advisor first
                require_once('../includes/notification_handler.php');
                
                // Get student name
                $stmt_student = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
                $stmt_student->execute([$_SESSION['user_id']]);
                $student_name = $stmt_student->fetchColumn();
                
                // Get the advisor for this group
                $stmt_advisor = $conn->prepare("SELECT advisor_id FROM research_groups WHERE id = ?");
                $stmt_advisor->execute([$group_id]);
                $advisor_id = $stmt_advisor->fetchColumn();
                
                if ($advisor_id) {
                    $advisor_message = "New document '{$title}' submitted by {$student_name} from {$group_name}. Document Type: {$document_type}. Please review and endorse to coordinator.";
                    sendNotification($advisor_id, $advisor_message, 'advisor', 'Document Submitted for Review');
                }
                
                $conn->commit();
                header("Location: documents.php?success=1");
                exit;
            } catch (PDOException $e) {
                $conn->rollBack();
                $error = "An error occurred while saving the document: " . $e->getMessage();
            }
        }
    }
} else if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['upload_scanned']) && (!$group_id || !$is_group_leader)) {
    $error = "Only group leaders can submit documents.";
}

// Get document types
$document_types = ['TITLE HEARING', 'PROPOSAL', 'FINAL ORAL DEFENSE'];

// Get checklist items for dropdown
$checklist_dropdown_items = [];
if ($group_id) {
    $stmt = $conn->prepare("
        SELECT h.header_title, ci.item_text
        FROM checklist_multiple_headers h
        LEFT JOIN checklist_items ci ON h.id = ci.header_id
        WHERE h.group_id = ? AND h.header_title != 'Phase 2: Pre-Proposal (PREPARATION)'
        ORDER BY h.header_order ASC, ci.id ASC
    ");
    $stmt->execute([$group_id]);
    $checklist_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Define steps to exclude from Phase 4: Post-Proposal
    $excluded_steps = [
        'Step 1 - Submission of the Revised Proposal Manuscript to the Adviser',
        'Step 2 - Submission of the Revised Proposal Manuscript to the Department Research Coordinator',
        'Step 3 - Ethics Compliance (Research Ethics Committee)',
        'Step 4 - Literature Compliance (Head Library Services)',
        'Step 5 - Submission of the Revised Proposal Manuscript to the Panelists',
        'Step 6 - Submission of the Revised Proposal Manuscript to the Dean/Principal',
        'Step 7 - Submission of the Revised Proposal Manuscript to the VPAA',
        'Step 8 - Submission of the Revised Proposal Manuscript to the School President',
        'Step 9 - Submission of the Revised Proposal Manuscript for Technology-Based Quality Assurance Test (RENID)',
        'Step 10 - Submission of:',
        'Certificates (Original)',
        'Forms (Original)',
        'Approved Proposal Manuscript',
        'Step 11 - Submission of the Approved Proposal Manuscript to the Research Teacher/ Instructor'
    ];
    
    // Group items by phase
    foreach ($checklist_results as $row) {
        if ($row['item_text']) {
            $phase = $row['header_title'];
            $item_text = trim($row['item_text']);
            
            // Additional safety check to exclude Phase 2: Pre-Proposal (PREPARATION)
            if ($phase !== 'Phase 2: Pre-Proposal (PREPARATION)') {
                // For Phase 4: Post-Proposal, exclude specific steps
                if ($phase === 'Phase 4: Post-Proposal') {
                    $should_exclude = false;
                    foreach ($excluded_steps as $excluded_step) {
                        if (strpos($item_text, $excluded_step) !== false || $item_text === $excluded_step) {
                            $should_exclude = true;
                            break;
                        }
                    }
                    if ($should_exclude) {
                        continue; // Skip this item
                    }
                }
                
                if (!isset($checklist_dropdown_items[$phase])) {
                    $checklist_dropdown_items[$phase] = [];
                }
                $checklist_dropdown_items[$phase][] = $row['item_text'];
            }
        }
    }
}

// Check if titles have already been submitted for this group
$existing_titles = [];
$existing_research_info = [];
if ($group_id) {
    $stmt = $conn->prepare("SELECT title, submission_order FROM student_title_submissions WHERE group_id = ? ORDER BY submission_order");
    $stmt->execute([$group_id]);
    $existing_titles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get existing research information
    $stmt = $conn->prepare("SELECT * FROM student_research_info WHERE group_id = ? ORDER BY title_order");
    $stmt->execute([$group_id]);
    $existing_research_info = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Document</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow:rgb(255, 255, 255);
            --pure-white: #ffffff;
            --text-dark: #1e293b;
            --border-color: #e2e8f0;
            --success-green: #10b981;
            --danger-red: #ef4444;
        }
        
        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--light-yellow) 100%);
            min-height: 100vh;
            padding: 0;
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Main Container */
        .main-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
            position: relative;
        }

        /* Enhanced Back Button */
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 2rem;
            background: var(--pure-white);
            color: var(--primary-blue);
            text-decoration: none;
            border-radius: 50px;
            font-weight: 600;
            font-size: 1rem;
            box-shadow: 0 8px 25px rgba(37, 99, 235, 0.15);
            border: 2px solid var(--primary-blue);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            margin-bottom: 2rem;
            position: sticky;
            top: 2rem;
            z-index: 100;
            backdrop-filter: blur(10px);
            background: rgba(255, 255, 255, 0.95);
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            transform: translateY(-3px) scale(1.02);
            box-shadow: 0 15px 35px rgba(37, 99, 235, 0.25);
        }

        .back-button:active {
            transform: translateY(-1px) scale(1.01);
        }

        .back-button i {
            font-size: 1.1rem;
            transition: transform 0.3s ease;
        }

        .back-button:hover i {
            transform: translateX(-3px);
        }

        /* Responsive Back Button */
        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }
            
            .back-button {
                padding: 0.875rem 1.5rem;
                font-size: 0.95rem;
                margin-bottom: 1.5rem;
                position: fixed;
                top: 1rem;
                left: 1rem;
                right: auto;
                z-index: 1000;
                box-shadow: 0 4px 15px rgba(37, 99, 235, 0.2);
            }
            
            .container {
                margin-top: 4rem;
                padding-top: 1rem;
            }
        }

        @media (max-width: 480px) {
            .back-button {
                padding: 0.75rem 1.25rem;
                font-size: 0.9rem;
                gap: 0.5rem;
            }
            
            .back-button span {
                display: none;
            }
            
            .back-button::after {
                content: "Dashboard";
                margin-left: 0.25rem;
            }
        }
        
        .container {
            max-width: 98%;
            margin: 2rem auto;
            padding: 0 1rem;
        }
        
        .card {
            border: none;
            box-shadow: 0 15px 35px rgba(37, 99, 235, 0.1);
            margin-top: 1rem;
            border-radius: 20px;
            overflow: hidden;
            background: var(--pure-white);
            transition: all 0.3s ease;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(37, 99, 235, 0.15);
        }
        
        .card-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: white;
            padding: 2rem;
            border: none;
            position: relative;
            overflow: hidden;
        }
        
        .card-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><pattern id="grain" width="100" height="100" patternUnits="userSpaceOnUse"><circle cx="50" cy="50" r="1" fill="%23ffffff" opacity="0.1"/></pattern></defs><rect width="100" height="100" fill="url(%23grain)"/></svg>') repeat;
            opacity: 0.1;
        }
        
        .card-header.scanned-header {
            background: linear-gradient(135deg, var(--accent-yellow), #f59e0b);
            color: var(--text-dark);
        }
        
        .card-body {
            padding: 2.5rem;
        }
        
        .form-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
        }
        
        .form-control, .form-select {
            border: 2px solid var(--border-color);
            border-radius: 12px;
            padding: 1rem;
            transition: all 0.3s ease;
            font-size: 1rem;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.25rem rgba(37, 99, 235, 0.15);
            transform: translateY(-2px);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            border: none;
            padding: 1rem 2.5rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(37, 99, 235, 0.3);
        }
        
        .btn-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s;
        }
        
        .btn-primary:hover::before {
            left: 100%;
        }
        
        .upload-btn {
            background: linear-gradient(135deg, var(--accent-yellow), #f59e0b);
            color: var(--text-dark);
            border: none;
            padding: 1rem 2.5rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .upload-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(251, 191, 36, 0.3);
            color: var(--text-dark);
        }
        
        .upload-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .alert {
            border: none;
            border-radius: 12px;
            padding: 1.25rem;
            margin-bottom: 2rem;
            border-left: 4px solid;
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            color: var(--danger-red);
            border-left-color: var(--danger-red);
        }
        
        .alert-success {
            background: linear-gradient(135deg, #dcfce7, #bbf7d0);
            color: var(--success-green);
            border-left-color: var(--success-green);
        }
        
        .upload-area {
            border: 3px dashed var(--accent-yellow) !important;
            background: linear-gradient(135deg, var(--pure-white) 0%, var(--light-blue) 30%, var(--light-yellow) 100%);
            border-radius: 20px;
            padding: 3rem;
            text-align: center;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .upload-area::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: radial-gradient(circle at 50% 50%, rgba(37, 99, 235, 0.05) 0%, transparent 70%);
            opacity: 0;
            transition: opacity 0.3s ease;
        }
        
        .upload-area:hover {
            border-color: var(--primary-blue) !important;
            background: linear-gradient(135deg, var(--light-yellow) 0%, var(--light-blue) 50%, var(--pure-white) 100%);
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(37, 99, 235, 0.1);
        }
        
        .upload-area:hover::before {
            opacity: 1;
        }
        
        .file-item {
            background: linear-gradient(135deg, var(--pure-white) 0%, var(--light-blue) 100%);
            border: 2px solid var(--accent-yellow) !important;
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            transition: all 0.3s ease;
        }
        
        .file-item:hover {
            background: linear-gradient(135deg, var(--light-yellow) 0%, var(--light-blue) 100%);
            transform: translateX(5px);
            box-shadow: 0 5px 15px rgba(251, 191, 36, 0.2);
        }
        
        .title-input-group {
            margin-bottom: 2rem;
            padding: 1.5rem;
            border: 2px solid var(--border-color);
            border-radius: 15px;
            background: linear-gradient(135deg, #f8fafc 0%, var(--light-blue) 100%);
            transition: all 0.3s ease;
        }
        
        .title-input-group:hover {
            border-color: var(--primary-blue);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.1);
        }
        
        .title-number {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 1rem;
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.3);
        }
        
        .field-number {
            background: linear-gradient(135deg, var(--accent-yellow), #f59e0b);
            color: var(--text-dark);
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: bold;
            margin-right: 1rem;
            box-shadow: 0 2px 8px rgba(251, 191, 36, 0.3);
        }
        
        .research-info-section {
            border: 2px solid var(--border-color);
            border-radius: 15px;
            padding: 0;
            background: var(--pure-white);
            margin-bottom: 1.5rem;
            overflow: hidden;
            transition: all 0.3s ease;
        }
        
        .research-info-section:hover {
            border-color: var(--primary-blue);
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.1);
        }
        
        .research-dropdown {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: white;
            border: none;
            padding: 1.25rem 1.5rem;
            font-weight: 600;
            width: 100%;
            text-align: left;
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .research-dropdown:hover {
            background: linear-gradient(135deg, var(--secondary-blue), #1d4ed8);
        }
        
        .research-dropdown.collapsed .fa-chevron-down {
            transform: rotate(-90deg);
        }
        
        .research-content {
            padding: 2rem;
            background: linear-gradient(135deg, #f8fafc 0%, var(--light-blue) 100%);
        }
        
        .back-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            text-decoration: none;
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            transition: all 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .back-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            color: white;
            text-decoration: none;
            transform: translateY(-2px);
        }
        
        .icon-pulse {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        
        .form-text {
            color: #6b7280;
            font-size: 0.9rem;
            margin-top: 0.5rem;
        }
        
        .btn-outline-secondary {
            border: 2px solid var(--border-color);
            color: var(--text-dark);
            border-radius: 12px;
            padding: 1rem 2rem;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-outline-secondary:hover {
            background: var(--accent-yellow);
            border-color: var(--accent-yellow);
            color: var(--text-dark);
            transform: translateY(-2px);
        }
        
        .view-docs-btn {
            background: var(--pure-white);
            color: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            border-radius: 12px;
            padding: 1rem 2rem;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .view-docs-btn:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.2);
        }

        /* Navigation Header */
        .navigation-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding: 0 0.5rem;
        }

        /* Enhanced Visual Hierarchy */
        .card {
            border: none;
            box-shadow: 0 15px 35px rgba(37, 99, 235, 0.1);
            margin-top: 1rem;
            border-radius: 20px;
            overflow: hidden;
            background: var(--pure-white);
            transition: all 0.3s ease;
            position: relative;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 25px 50px rgba(37, 99, 235, 0.15);
        }

        /* Improved Focus States for Accessibility */
        .back-button:focus {
            outline: 3px solid var(--accent-yellow);
            outline-offset: 2px;
        }

        /* Loading State for Back Button */
        .back-button.loading {
            pointer-events: none;
            opacity: 0.7;
        }

        .back-button.loading::after {
            content: "";
            position: absolute;
            width: 16px;
            height: 16px;
            margin: auto;
            border: 2px solid transparent;
            border-top-color: var(--primary-blue);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Enhanced Responsive Design */
        @media (max-width: 1200px) {
            .main-container {
                max-width: 100%;
                padding: 1.5rem;
            }
        }

        @media (max-width: 992px) {
            .container {
                max-width: 100%;
            }
            
            .col-lg-6 {
                max-width: 100%;
            }
        }

        @media (max-width: 576px) {
            .navigation-header {
                margin-bottom: 1rem;
                padding: 0;
            }
            
            .card-body {
                padding: 1.5rem;
            }
            
            .card-header {
                padding: 1.5rem;
            }
        }

        /* Smooth Scroll Behavior */
        html {
            scroll-behavior: smooth;
        }

        /* Print Styles */
        @media print {
            .back-button,
            .navigation-header {
                display: none;
            }
            
            .main-container {
                padding: 0;
                max-width: 100%;
            }
        }

        /* Floating Back Button Enhancement */
        .back-button.floating {
            position: fixed;
            top: 1rem;
            left: 1rem;
            z-index: 1001;
            box-shadow: 0 8px 25px rgba(37, 99, 235, 0.25);
            backdrop-filter: blur(15px);
            background: rgba(255, 255, 255, 0.95);
        }

        .back-button.floating:hover {
            box-shadow: 0 12px 35px rgba(37, 99, 235, 0.35);
        }
    
    </style>
</head>
<body>
    <div class="main-container">
        <!-- Enhanced Dashboard Navigation -->
        <div class="navigation-header">
            <a href="dashboard.php" class="back-button">
                <i class="fas fa-arrow-left"></i>
                <span>Back to Dashboard</span>
            </a>
        </div>

        <div class="container">
        <div class="row justify-content-center">
            <!-- Submit Document Container -->
            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-header">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="mb-0">
                                    <i class="fas fa-cloud-upload-alt me-2 icon-pulse"></i>
                                    Submit Document
                                </h4>
                                <p class="mb-0 opacity-75">Upload your research documents and information</p>
                            </div>
                           
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <?php if (!$group_id): ?>
                            <div class="alert alert-warning" role="alert">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                You are not assigned to any research group. Please contact your administrator.
                            </div>
                        <?php elseif (!$is_group_leader): ?>
                            <div class="alert alert-info" role="alert">
                                <i class="fas fa-info-circle me-2"></i>
                                Only group leaders can submit documents. Please contact your group leader.
                            </div>
                        <?php else: ?>
                            <?php if ($error && !isset($_POST['upload_scanned'])): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <?php echo htmlspecialchars($error); ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <?php if ($success && !isset($_POST['upload_scanned'])): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <i class="fas fa-check-circle me-2"></i>
                                    <?php echo htmlspecialchars($success); ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <form method="POST" class="needs-validation" novalidate>
                            <div class="mb-4">
                                <label for="document_type" class="form-label">
                                    <i class="fas fa-file-alt me-2" style="color: var(--primary-blue);"></i>Document Type
                                </label>
                                <select class="form-select" id="document_type" name="document_type" required>
                                    <option value="">Select document type...</option>
                                    <?php foreach ($document_types as $type): ?>
                                        <option value="<?php echo htmlspecialchars($type); ?>">
                                            <?php echo htmlspecialchars($type); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <!-- Regular Document Fields -->
                            <div id="regularFields" style="display: none;">
                                <div class="mb-4">
                                    <label for="title" class="form-label">
                                        <i class="fas fa-heading me-2" style="color: var(--accent-yellow);"></i>Document Title
                                    </label>
                                    <input type="text" class="form-control" id="title" name="title" 
                                           placeholder="Enter document title...">
                                    <div class="form-text">
                                        <i class="fas fa-info-circle me-1"></i>
                                        Enter a descriptive title for your document
                                    </div>
                                </div>
                                
                                <div class="mb-4">
                                    <label for="drive_link" class="form-label">
                                        <i class="fab fa-google-drive me-2" style="color: var(--primary-blue);"></i>Google Drive Link
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fab fa-google-drive"></i></span>
                                        <input type="url" class="form-control" id="drive_link" name="drive_link" 
                                               placeholder="https://drive.google.com/...">
                                    </div>
                                    <div class="form-text">
                                        <i class="fas fa-share-alt me-1"></i>
                                        Make sure the link is accessible to viewers (set sharing permissions)
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Title Hearing Fields -->
                            <div id="titleFields" style="display: none;">
                                <div class="titles-container">
                                    <h6 class="mb-3">
                                        <i class="fas fa-vote-yea me-2" style="color: var(--accent-yellow);"></i>
                                        Submit 1-5 Titles for Panelist Voting
                                    </h6>
                                    <p class="text-muted mb-4">
                                        <i class="fas fa-info-circle me-1"></i>
                                        Please provide between 1 to 5 different research titles. You can submit any quantity within this range. Panelists will vote on these titles to select the best one.
                                    </p>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">
                                            <i class="fas fa-list-ol me-2"></i>
                                            Number of titles to submit:
                                        </label>
                                        <select class="form-select" id="titleCount" onchange="updateTitleFields()">
                                            <option value="">Select number of titles...</option>
                                            <option value="1">1 Title</option>
                                            <option value="2">2 Titles</option>
                                            <option value="3">3 Titles</option>
                                            <option value="4">4 Titles</option>
                                            <option value="5">5 Titles</option>
                                        </select>
                                    </div>
                                    
                                    <div id="dynamicTitleFields">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <div class="title-input-group" id="titleGroup_<?php echo $i; ?>" style="display: none;">
                                                <label for="title_<?php echo $i; ?>" class="form-label">
                                                    <div class="d-flex align-items-center">
                                                        <span class="title-number"><?php echo $i; ?></span>
                                                        <span>Title <?php echo $i; ?></span>
                                                    </div>
                                                </label>
                                                <input type="text" class="form-control" id="title_<?php echo $i; ?>" 
                                                       name="title_<?php echo $i; ?>" maxlength="255" 
                                                       placeholder="Enter research title <?php echo $i; ?>..."
                                                       value="<?php echo isset($existing_titles[$i-1]) ? htmlspecialchars($existing_titles[$i-1]['title']) : ''; ?>">
                                            </div>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                                
                                <!-- Research Information for Each Title -->
                                <div class="research-info-container mt-4" id="researchInfoContainer" style="display: none;">
                                    <h6 class="mb-3">
                                        <i class="fas fa-clipboard-list me-2" style="color: var(--primary-blue);"></i>
                                        RESEARCH TITLE JUSTIFICATION FORM
                                    </h6>
                                    <p class="text-muted mb-4">
                                        <i class="fas fa-info-circle me-1"></i>
                                        Please provide research information for each of your selected titles.
                                    </p>
                                    
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <div class="research-info-section mb-3" id="researchSection_<?php echo $i; ?>" style="display: none;">
                                            <button type="button" class="research-dropdown collapsed" 
                                                    data-bs-toggle="collapse" data-bs-target="#researchInfo<?php echo $i; ?>" 
                                                    aria-expanded="false">
                                                <span>
                                                    <i class="fas fa-clipboard-list me-2"></i>
                                                    Research Information for Title <?php echo $i; ?>
                                                </span>
                                                <i class="fas fa-chevron-down"></i>
                                            </button>
                                            
                                            <div class="collapse" id="researchInfo<?php echo $i; ?>">
                                                <div class="research-content">
                                                    <div class="mb-3">
                                                        <label for="research_title_<?php echo $i; ?>" class="form-label">
                                                            <span class="field-number">1.</span> Research Title
                                                        </label>
                                                        <textarea class="form-control" id="research_title_<?php echo $i; ?>" 
                                                                      name="research_title_<?php echo $i; ?>" rows="3" 
                                                                      placeholder="Enter your research title..."><?php echo isset($existing_research_info[$i-1]) ? htmlspecialchars($existing_research_info[$i-1]['research_title']) : ''; ?></textarea>
                                                    </div>
                                                    
                                                    <div class="mb-3">
                                                        <label for="author_statements_<?php echo $i; ?>" class="form-label">
                                                            <span class="field-number">2.</span> Briefly cite authors and their statements to support your problem which are your compelling reasons for the study
                                                        </label>
                                                        <textarea class="form-control" id="author_statements_<?php echo $i; ?>" 
                                                                      name="author_statements_<?php echo $i; ?>" rows="4" 
                                                                      placeholder="Cite authors and their statements..."><?php echo isset($existing_research_info[$i-1]) ? htmlspecialchars($existing_research_info[$i-1]['author_statements']) : ''; ?></textarea>
                                                    </div>
                                                    
                                                    <div class="mb-3">
                                                        <label for="bibliographic_entries_<?php echo $i; ?>" class="form-label">
                                                            <span class="field-number">3.</span> List bibliographic entries of scientific articles that support on your title
                                                        </label>
                                                        <textarea class="form-control" id="bibliographic_entries_<?php echo $i; ?>" 
                                                                      name="bibliographic_entries_<?php echo $i; ?>" rows="4" 
                                                                      placeholder="List bibliographic entries..."><?php echo isset($existing_research_info[$i-1]) ? htmlspecialchars($existing_research_info[$i-1]['bibliographic_entries']) : ''; ?></textarea>
                                                    </div>
                                                    
                                                    <div class="mb-3">
                                                        <label for="subject_topics_<?php echo $i; ?>" class="form-label">
                                                            <span class="field-number">4.</span> Mention subjects/topics in your major field where your proposed title belongs
                                                        </label>
                                                        <textarea class="form-control" id="subject_topics_<?php echo $i; ?>" 
                                                                      name="subject_topics_<?php echo $i; ?>" rows="3" 
                                                                      placeholder="Mention subjects/topics in your major field..."><?php echo isset($existing_research_info[$i-1]) ? htmlspecialchars($existing_research_info[$i-1]['subject_topics']) : ''; ?></textarea>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            
                            <div class="d-grid gap-3">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-cloud-upload-alt me-2"></i>
                                    <span id="submitText">Submit Document</span>
                                </button>
                               
                            </div>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Submit Scanned Documents Container -->
            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-header scanned-header">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h4 class="mb-0">
                                    <i class="fas fa-scanner me-2 icon-pulse"></i>
                                    Upload Scanned Documents
                                </h4>
                                <p class="mb-0 opacity-75">Upload scanned physical documents instantly</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <?php if (!$group_id): ?>
                            <div class="alert alert-warning" role="alert">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                You are not assigned to any research group. Please contact your administrator.
                            </div>
                        <?php elseif (!$is_group_leader): ?>
                            <div class="alert alert-info" role="alert">
                                <i class="fas fa-info-circle me-2"></i>
                                Only group leaders can upload scanned documents. Please contact your group leader.
                            </div>
                        <?php else: ?>
                            <?php if ($error && isset($_POST['upload_scanned'])): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <?php echo htmlspecialchars($error); ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <?php if ($success && isset($_POST['upload_scanned'])): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <i class="fas fa-check-circle me-2"></i>
                                    <?php echo htmlspecialchars($success); ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <form method="POST" enctype="multipart/form-data" id="scannedDocForm">
                                <input type="hidden" name="upload_scanned" value="1">
                                
                                <div class="text-center py-4">
                                    <i class="fas fa-scanner fa-4x mb-3 icon-pulse" style="color: var(--accent-yellow);"></i>
                                    <h5 class="mb-3" style="color: var(--primary-blue);">Quick Scanned Document Upload</h5>
                                    <p class="text-muted mb-4">
                                        <i class="fas fa-bolt me-1" style="color: var(--accent-yellow);"></i>
                                        Upload scanned copies instantly - no document type selection required!
                                    </p>
                                    
                                    <div class="upload-area border border-dashed border-3 p-4 rounded mb-4">
                                        <i class="fas fa-cloud-upload-alt fa-3x mb-3" style="color: var(--primary-blue);"></i>
                                        <h6 class="mb-2" style="color: var(--text-dark);">Drag and drop files here or</h6>
                                        <input type="file" name="scanned_files[]" id="scannedFiles" multiple accept=".pdf" style="display: none;">
                                        <button type="button" class="btn btn-primary mb-3" onclick="document.getElementById('scannedFiles').click()">
                                            <i class="fas fa-folder-open me-2"></i>Browse Files
                                        </button>
                                        <div class="form-text">
                                            <i class="fas fa-info-circle me-1" style="color: var(--accent-yellow);"></i>
                                            Supported: PDF only (Max 10MB per file)
                                        </div>
                                    </div>
                                    
                                    <div id="fileList" class="mb-4" style="display: none;">
                                        <h6 style="color: var(--primary-blue);">Selected Files:</h6>
                                        <div id="selectedFiles"></div>
                                    </div>
                                    
                                    <!-- Dynamic Document Type Selection -->
                                    <div class="mb-4">
                                        <label for="scanned_doc_type" class="form-label">
                                            <i class="fas fa-list-alt me-2" style="color: var(--primary-blue);"></i>
                                            Select Document Type
                                        </label>
                                        <select class="form-select" id="scanned_doc_type" name="scanned_doc_type" required>
                                            <option value="">Choose document type...</option>
                                            <?php if (!empty($checklist_dropdown_items)): ?>
                                                <?php foreach ($checklist_dropdown_items as $phase => $items): ?>
                                                    <optgroup label="<?php echo htmlspecialchars($phase); ?>">
                                                        <?php foreach ($items as $item): ?>
                                                            <option value="<?php echo htmlspecialchars($item); ?>">
                                                                <?php echo htmlspecialchars($item); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </optgroup>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </select>
                                        <div class="form-text">
                                            <?php if (!empty($checklist_dropdown_items)): ?>
                                                <i class="fas fa-info-circle me-1" style="color: var(--accent-yellow);"></i>
                                                Select the document type that matches your checklist item
                                            <?php else: ?>
                                                <i class="fas fa-exclamation-triangle me-1" style="color: var(--danger-red);"></i>
                                                No checklist available. Document types are based on your assigned checklist. Please contact the admin.
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="d-grid gap-3">
                                        <button type="submit" class="upload-btn" id="uploadScannedBtn" disabled>
                                            <i class="fas fa-upload me-2"></i>
                                            Upload Scanned Documents
                                        </button>
                                        <button type="button" class="view-docs-btn" onclick="window.location.href='documents.php'">
                                            <i class="fas fa-eye me-2"></i>View My Documents
                                        </button>
                                    </div>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Enhanced Dashboard Button Functionality
    document.addEventListener('DOMContentLoaded', function() {
        const backButton = document.querySelector('.back-button');
        
        // Add loading state on click
        if (backButton) {
            backButton.addEventListener('click', function(e) {
                this.classList.add('loading');
                
                // Remove loading state if navigation fails
                setTimeout(() => {
                    this.classList.remove('loading');
                }, 3000);
            });
            
            // Add keyboard navigation
            backButton.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    this.click();
                }
            });
        }
        
        // Smooth scroll to top when back button is clicked
        function smoothScrollToTop() {
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        }
        
        // Add intersection observer for sticky behavior enhancement
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    backButton?.classList.remove('floating');
                } else {
                    backButton?.classList.add('floating');
                }
            });
        }, { threshold: 0.1 });
        
        const navigationHeader = document.querySelector('.navigation-header');
        if (navigationHeader) {
            observer.observe(navigationHeader);
        }
    });
    
    // Form validation
    (function () {
        'use strict'
        var forms = document.querySelectorAll('.needs-validation')
        Array.prototype.slice.call(forms).forEach(function (form) {
            form.addEventListener('submit', function (event) {
                const documentType = document.getElementById('document_type')?.value;
                
                if (documentType === 'TITLE HEARING') {
                    // Validate title fields
                    let filledTitleCount = 0;
                    for (let i = 1; i <= 5; i++) {
                        const titleField = document.getElementById(`title_${i}`);
                        if (titleField && titleField.value.trim()) {
                            filledTitleCount++;
                            titleField.classList.remove('is-invalid'); // Remove invalid class if now filled
                        } else if (titleField) {
                            // Only add invalid class if the field is visible and empty
                            titleField.classList.add('is-invalid'); 
                        }
                    }
                    
                    if (filledTitleCount === 0) {
                        event.preventDefault();
                        event.stopPropagation();
                        alert('Please fill in at least one title field.');
                        return;
                    }
                } else if (documentType && documentType !== 'TITLE HEARING') {
                    // Validate regular fields
                    const title = document.getElementById('title').value.trim();
                    const driveLink = document.getElementById('drive_link').value.trim();
                    
                    if (!title || !driveLink) {
                        event.preventDefault();
                        event.stopPropagation();
                        alert('Please fill in all required fields.');
                        return;
                    }
                }
                
                if (!form.checkValidity()) {
                    event.preventDefault()
                    event.stopPropagation()
                }
                form.classList.add('was-validated')
            }, false)
        })
    })()
    
    // Scanned document form validation
    const scannedForm = document.getElementById('scannedDocForm');
    if (scannedForm) {
        scannedForm.addEventListener('submit', function(event) {
            const docType = document.getElementById('scanned_doc_type').value;
            const fileInput = document.getElementById('scannedFiles');
            
            if (!docType) {
                event.preventDefault();
                event.stopPropagation();
                document.getElementById('scanned_doc_type').classList.add('is-invalid');
                alert('Please select a document type');
                return false;
            }
            
            if (!fileInput.files.length) {
                event.preventDefault();
                event.stopPropagation();
                alert('Please select files to upload');
                return false;
            }
        });
    }
    
    // Function to update title fields based on selected count
    function updateTitleFields() {
        const titleCount = parseInt(document.getElementById('titleCount').value);
        const researchInfoContainer = document.getElementById('researchInfoContainer');
        
        // Hide all title groups and research sections first
        for (let i = 1; i <= 5; i++) {
            const titleGroup = document.getElementById(`titleGroup_${i}`);
            const researchSection = document.getElementById(`researchSection_${i}`);
            const titleInput = document.getElementById(`title_${i}`);
            
            if (titleGroup) titleGroup.style.display = 'none';
            if (researchSection) researchSection.style.display = 'none';
            if (titleInput) titleInput.required = false;
        }
        
        if (titleCount && titleCount >= 1 && titleCount <= 5) {
            // Show selected number of title fields
            for (let i = 1; i <= titleCount; i++) {
                const titleGroup = document.getElementById(`titleGroup_${i}`);
                const researchSection = document.getElementById(`researchSection_${i}`);
                const titleInput = document.getElementById(`title_${i}`);
                
                if (titleGroup) titleGroup.style.display = 'block';
                if (researchSection) researchSection.style.display = 'block';
                if (titleInput) titleInput.required = true;
            }
            
            // Show research info container
            researchInfoContainer.style.display = 'block';
            
            // Update submit button text
            const submitText = document.getElementById('submitText');
            if (submitText) {
                submitText.textContent = `Submit ${titleCount} Title${titleCount > 1 ? 's' : ''} with Research Information`;
            }
        } else {
            // Hide research info container
            researchInfoContainer.style.display = 'none';
        }
    }
    
    // Handle document type change
    document.getElementById('document_type').addEventListener('change', function() {
        const documentType = this.value;
        const titleFields = document.getElementById('titleFields');
        const regularFields = document.getElementById('regularFields');
        const submitText = document.getElementById('submitText');
        
        if (documentType === 'TITLE HEARING') {
            titleFields.style.display = 'block';
            regularFields.style.display = 'none';
            submitText.textContent = 'Submit Titles with Research Information';
            
            // Remove required from regular fields
            document.getElementById('title').required = false;
            document.getElementById('drive_link').required = false;
            
            // Initialize title fields based on existing selection
            updateTitleFields();
        } else if (documentType) {
            titleFields.style.display = 'none';
            regularFields.style.display = 'block';
            submitText.textContent = 'Submit Document';
            
            // Remove required from title fields
            for (let i = 1; i <= 5; i++) {
                const titleInput = document.getElementById(`title_${i}`);
                if (titleInput) titleInput.required = false;
            }
            
            // Make regular fields required
            document.getElementById('title').required = true;
            document.getElementById('drive_link').required = true;
        } else {
            titleFields.style.display = 'none';
            regularFields.style.display = 'none';
            submitText.textContent = 'Submit Document';
        }
    });
    
    // Handle dropdown arrow rotation
    document.querySelectorAll('.research-dropdown').forEach(function(dropdown) {
        dropdown.addEventListener('click', function() {
            this.classList.toggle('collapsed');
        });
    });
    
    // FIXED: Scanned Documents File Handling - No document type selection required
    const scannedFilesInput = document.getElementById('scannedFiles');
    const fileListDiv = document.getElementById('fileList');
    const selectedFilesDiv = document.getElementById('selectedFiles');
    const uploadBtn = document.getElementById('uploadScannedBtn');
    let selectedFiles = [];
    
    // Handle file selection with immediate upload capability
    scannedFilesInput.addEventListener('change', function(e) {
        const files = Array.from(e.target.files);
        selectedFiles = [...selectedFiles, ...files];
        displaySelectedFiles();
        updateUploadButton();
        
        // Show success message when files are selected
        if (files.length > 0) {
            const fileNames = files.map(f => f.name).join(', ');
            console.log(`Selected ${files.length} file(s): ${fileNames}`);
        }
    });
    
    // Display selected files
    function displaySelectedFiles() {
        if (selectedFiles.length > 0) {
            fileListDiv.style.display = 'block';
            selectedFilesDiv.innerHTML = '';
            
            selectedFiles.forEach((file, index) => {
                const fileItem = document.createElement('div');
                fileItem.className = 'file-item d-flex justify-content-between align-items-center p-3 mb-2 border rounded';
                fileItem.innerHTML = `
                    <div class="d-flex align-items-center">
                        <i class="fas fa-file-pdf text-danger me-3 fa-lg"></i>
                        <div>
                            <div class="fw-bold">${file.name}</div>
                            <small class="text-muted">(${(file.size / 1024 / 1024).toFixed(2)} MB)</small>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeFile(${index})">
                        <i class="fas fa-times"></i>
                    </button>
                `;
                selectedFilesDiv.appendChild(fileItem);
            });
        } else {
            fileListDiv.style.display = 'none';
        }
    }
    
    // Remove file function
    function removeFile(index) {
        selectedFiles.splice(index, 1);
        displaySelectedFiles();
        updateUploadButton();
    }
    
    // Update upload button state - requires both files and document type
    function updateUploadButton() {
        const hasFiles = selectedFiles.length > 0;
        const hasDocType = document.getElementById('scanned_doc_type').value !== '';
        const canUpload = hasFiles && hasDocType;
        
        uploadBtn.disabled = !canUpload;
        
        if (canUpload) {
            uploadBtn.style.opacity = '1';
            uploadBtn.style.cursor = 'pointer';
            uploadBtn.innerHTML = '<i class="fas fa-upload me-2"></i>Upload ' + selectedFiles.length + ' File(s)';
        } else {
            uploadBtn.style.opacity = '0.6';
            uploadBtn.style.cursor = 'not-allowed';
            uploadBtn.innerHTML = '<i class="fas fa-upload me-2"></i>Upload Scanned Documents';
        }
    }
    
    // Enhanced drag and drop functionality
    const uploadArea = document.querySelector('.upload-area');
    
    uploadArea.addEventListener('dragover', function(e) {
        e.preventDefault();
        this.style.borderColor = 'var(--primary-blue)';
        this.style.backgroundColor = 'var(--light-blue)';
    });
    
    uploadArea.addEventListener('dragleave', function(e) {
        e.preventDefault();
        this.style.borderColor = 'var(--accent-yellow)';
        this.style.backgroundColor = '';
    });
    
    uploadArea.addEventListener('drop', function(e) {
        e.preventDefault();
        this.style.borderColor = 'var(--accent-yellow)';
        this.style.backgroundColor = '';
        
        const files = Array.from(e.dataTransfer.files).filter(file => file.type === 'application/pdf');
        if (files.length > 0) {
            selectedFiles = [...selectedFiles, ...files];
            displaySelectedFiles();
            updateUploadButton();
            
            // Show notification
            console.log(`Added ${files.length} file(s) via drag and drop`);
        }
    });
    
    // FIXED: Handle upload button click - simplified form submission
    uploadBtn.addEventListener('click', function(e) {
        e.preventDefault();
        if (selectedFiles.length > 0) {
            // Clear the file input and add our selected files
            const fileInput = document.getElementById('scannedFiles');
            const dt = new DataTransfer();
            selectedFiles.forEach(file => dt.items.add(file));
            fileInput.files = dt.files;
            
            // Submit the form
            document.getElementById('scannedDocForm').submit();
        }
    });
    
    // Document type change handler for scanned documents
    document.getElementById('scanned_doc_type').addEventListener('change', function() {
        updateUploadButton();
        this.classList.remove('is-invalid');
    });
    
    // Initialize upload button state
    updateUploadButton();
    </script>
</body>
</html>