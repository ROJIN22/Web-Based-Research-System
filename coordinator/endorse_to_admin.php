<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/notification_handler.php');
require_once('../includes/session_tracker.php');

if (isset($_SESSION['user_id'])) {
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get current coordinator's information and course assignment
$stmt = $conn->prepare("SELECT full_name, coordinator_course FROM users WHERE id = ? AND role = 'coordinator'");
$stmt->execute([$_SESSION['user_id']]);
$coordinator_data = $stmt->fetch(PDO::FETCH_ASSOC);
$coordinator_course = $coordinator_data['coordinator_course'] ?? null;
$coordinator_name = $coordinator_data['full_name'] ?? 'Coordinator';

// Course mapping for filtering
$course_mapping = [
    'Basic Ed' => ['BSED'],
    'BPED' => ['BPED'],
    'Psych' => ['BSPSYCH'],
    'Education' => ['BEED'],
    'BSMT' => ['BSMT'],
    'BSMarE' => ['BSMarE'],
    'CBTM' => ['BSTM'],
    'CJE' => ['BSCJE'],
    'BSIS' => ['BSIS'],
    'BLIS' => ['BLIS']
];

$course_codes = $course_mapping[$coordinator_course] ?? [];
$course_filter = "";
$course_params = [];

if (!empty($course_codes)) {
    $placeholders = str_repeat('?,', count($course_codes) - 1) . '?';
    $course_filter = " AND c.course_code IN ($placeholders)";
    $course_params = $course_codes;
}

// Handle endorsement to admin - ADD NEW HANDLER FOR DOCUMENT ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'endorse_to_admin') {
    $document_id = $_POST['document_id'];
    
    try {
        $conn->beginTransaction();
        
        // First, check the current document status for debugging
        $check_stmt = $conn->prepare("SELECT status, advisor_endorsed_at FROM documents WHERE id = ?");
        $check_stmt->execute([$document_id]);
        $current_doc = $check_stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$current_doc) {
            throw new Exception("Document not found");
        }
        
        // Update document status to admin_review - Handle both coordinator_approved and advisor-endorsed documents
        $stmt = $conn->prepare("UPDATE documents SET status = 'admin_review', coordinator_endorsed_at = NOW() WHERE id = ? AND (status = 'coordinator_approved' OR (status = 'approved' AND advisor_endorsed_at IS NOT NULL))");
        $result = $stmt->execute([$document_id]);
        
        if ($result && $stmt->rowCount() > 0) {
            // Get document info for notification
            $stmt_doc = $conn->prepare("
                SELECT d.document_type, d.title, rg.group_name, rg.stage, u.full_name as student_name
                FROM documents d
                JOIN research_groups rg ON d.group_id = rg.id
                JOIN users u ON d.user_id = u.id
                WHERE d.id = ?
            ");
            $stmt_doc->execute([$document_id]);
            $doc_info = $stmt_doc->fetch(PDO::FETCH_ASSOC);
            
            if ($doc_info) {
                $phase_type = '';
                if (strpos($doc_info['stage'], 'PROPOSAL') !== false) {
                    $phase_type = 'Proposal Phase';
                } elseif (strpos($doc_info['stage'], 'FINAL') !== false) {
                    $phase_type = 'Final Oral Defense Phase';
                }
                
                $notification_message = "Document '{$doc_info['title']}' ({$doc_info['document_type']}) from {$doc_info['group_name']} has been endorsed by coordinator for final admin approval. Status: Ready for Admin Review.";
                
                // Send notification to all admin users
                $stmt_admin = $conn->prepare("SELECT id FROM users WHERE role = 'admin'");
                $stmt_admin->execute();
                $admin_users = $stmt_admin->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($admin_users as $admin) {
                    sendNotification($admin['id'], $notification_message, 'admin', 'Document Ready for Final Approval');
                }
                
                $conn->commit();
                $_SESSION['success_message'] = "Document successfully endorsed to Admin for final approval!";
            } else {
                throw new Exception("Document not found");
            }
        } else {
            // Enhanced debugging - check what the actual issue is
            $debug_info = [
                "Document ID: " . $document_id,
                "Current status: '" . $current_doc['status'] . "'",
                "Advisor endorsed at: " . ($current_doc['advisor_endorsed_at'] ? $current_doc['advisor_endorsed_at'] : 'NULL'),
                "Rows affected: " . $stmt->rowCount()
            ];
            
            // Check specific conditions
            $condition_checks = [];
            if ($current_doc['status'] === 'coordinator_approved') {
                $condition_checks[] = "✓ Status is 'coordinator_approved'";
            } else {
                $condition_checks[] = "✗ Status is NOT 'coordinator_approved' (it's '" . $current_doc['status'] . "')";
            }
            
            if ($current_doc['status'] === 'approved' && $current_doc['advisor_endorsed_at']) {
                $condition_checks[] = "✓ Status is 'approved' AND advisor_endorsed_at is set";
            } else {
                $condition_checks[] = "✗ Status is NOT 'approved' with advisor endorsement";
            }
            
            $debug_message = "Endorsement failed. Debug info:\n" . 
                           implode("\n", $debug_info) . "\n\nCondition checks:\n" . 
                           implode("\n", $condition_checks) . 
                           "\n\nExpected: Document must have status 'coordinator_approved' OR (status 'approved' AND advisor_endorsed_at set)";
            
            throw new Exception($debug_message);
        }
        
    } catch (Exception $e) {
        $conn->rollBack();
        $_SESSION['error_message'] = "Error endorsing document to admin: " . $e->getMessage();
    }
    
    // Redirect back to review documents
    header("Location: review_documents.php");
    exit;
}

// Handle endorsement to admin - EXISTING HANDLER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['endorse_to_admin'])) {
    $item_type = $_POST['item_type']; // 'title' or 'document'
    $item_id = $_POST['item_id'];
    $endorsement_comments = trim($_POST['endorsement_comments'] ?? '');
    
    try {
        $conn->beginTransaction();
        
        if ($item_type === 'title') {
            // Endorse approved titles to admin
            $stmt = $conn->prepare("UPDATE student_title_submissions SET endorsement_status = 'endorsed_to_admin', endorsement_comments = ?, endorsed_to_admin_date = NOW() WHERE group_id = ? AND approval_status = 'coordinator_approved'");
            $stmt->execute([$endorsement_comments, $item_id]);
            
            // Update group stage
            $stmt = $conn->prepare("UPDATE research_groups SET stage = 'TITLE_ENDORSED_TO_ADMIN' WHERE id = ?");
            $stmt->execute([$item_id]);
            
            // Get group info for notification
            $stmt_group = $conn->prepare("
                SELECT rg.group_name, u.full_name as student_name 
                FROM research_groups rg 
                JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
                JOIN users u ON gm.user_id = u.id   
                WHERE rg.id = ?
            ");
            $stmt_group->execute([$item_id]);
            $group_info = $stmt_group->fetch(PDO::FETCH_ASSOC);
            
            $notification_message = "Title submissions from {$group_info['group_name']} have been endorsed by coordinator for Title Hearing scheduling. Status: Endorsed by Coordinator.";
            $success_message = "Titles successfully endorsed to Admin for Title Hearing scheduling!";
            
        } elseif ($item_type === 'document') {
            // Endorse approved documents to admin - use 'admin_review' status
            $stmt = $conn->prepare("UPDATE documents SET status = 'admin_review', endorsement_comments = ?, coordinator_endorsed_at = NOW() WHERE id = ? AND status = 'coordinator_approved'");
            $stmt->execute([$endorsement_comments, $item_id]);
            
            // Get document info for notification
            $stmt_doc = $conn->prepare("
                SELECT d.document_type, rg.group_name, rg.stage
                FROM documents d
                JOIN research_groups rg ON d.group_id = rg.id
                WHERE d.id = ?
            ");
            $stmt_doc->execute([$item_id]);
            $doc_info = $stmt_doc->fetch(PDO::FETCH_ASSOC);
            
            $phase_type = '';
            if (strpos($doc_info['stage'], 'PROPOSAL') !== false) {
                $phase_type = 'Proposal Phase';
            } elseif (strpos($doc_info['stage'], 'FINAL') !== false) {
                $phase_type = 'Final Oral Defense Phase';
            }
            
            $notification_message = "Document ({$doc_info['document_type']}) from {$doc_info['group_name']} has been endorsed by coordinator for {$phase_type} scheduling. Status: Endorsed by Coordinator.";
            $success_message = "Document successfully endorsed to Admin for scheduling!";
        }
        
        // Send notification to admin
        $stmt_admin = $conn->prepare("SELECT id FROM users WHERE role = 'admin'");
        $stmt_admin->execute();
        $admin_users = $stmt_admin->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($admin_users as $admin) {
            sendNotification($admin['id'], $notification_message, 'admin', 'Coordinator Endorsement');
        }
        
        $conn->commit();
        $_SESSION['success_message'] = $success_message;
        
    } catch (PDOException $e) {
        $conn->rollBack();
        $error_message = "Error endorsing to admin: " . $e->getMessage();
    }
}

// Get approved titles ready for endorsement
$approved_titles_query = "
    SELECT 
        sts.group_id,
        rg.group_name,
        rg.stage,
        COUNT(sts.id) as title_count,
        sts.coordinator_approval_date,
        sts.coordinator_comments,
        sts.approval_status,
        u.full_name as leader_name,
        c.course_name,
        c.course_code
    FROM student_title_submissions sts
    JOIN research_groups rg ON sts.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    WHERE sts.approval_status = 'coordinator_approved'
    $course_filter
    GROUP BY sts.group_id, rg.group_name, rg.stage, sts.coordinator_approval_date, sts.coordinator_comments, sts.approval_status, u.full_name, c.course_name, c.course_code
    ORDER BY sts.coordinator_approval_date ASC
";

// Get approved documents ready for endorsement
$approved_documents_query = "
    SELECT d.*, rg.group_name, rg.stage,
           u.full_name as student_name, u.student_id,
           c.course_code, c.course_name
    FROM documents d
    JOIN research_groups rg ON d.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    WHERE d.status = 'coordinator_approved'
    $course_filter
    ORDER BY d.coordinator_approval_date ASC
";

$stmt = $conn->prepare($approved_titles_query);
$stmt->execute($course_params);
$approved_titles = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $conn->prepare($approved_documents_query);
$stmt->execute($course_params);
$approved_documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_approved,
        COUNT(CASE WHEN d.document_type = 'proposal' THEN 1 END) as approved_proposals,
        COUNT(CASE WHEN d.document_type = 'manuscript' THEN 1 END) as approved_manuscripts,
        COUNT(CASE WHEN d.document_type = 'final' THEN 1 END) as approved_finals
    FROM documents d
    JOIN research_groups rg ON d.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    WHERE d.status = 'approved' $course_filter
";

$stmt = $conn->prepare($stats_query);
$stmt->execute($course_params);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Approved Documents - Coordinator Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --light-blue: #3b82f6;
            --primary-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --border-color: #e2e8f0;
            --text-dark: #1f2937;
            --text-muted: #6b7280;
            --success-green: #10b981;
            --shadow-light: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-medium: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --shadow-large: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: var(--light-gray);
            font-family: 'Inter', sans-serif;
            color: var(--text-dark);
            line-height: 1.6;
        }

        /* Back to Dashboard Button */
        .back-button {
            background: var(--primary-blue);
            color: var(--pure-white);
            border: none;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-light);
            margin: 20px;
            position: fixed;
            top: 0;
            left: 0;
            z-index: 1000;
        }

        .back-button:hover {
            background: var(--light-blue);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        /* Page Header */
        .page-header {
            background: var(--pure-white);
            padding: 80px 0 40px;
            margin-bottom: 30px;
            border-bottom: 3px solid var(--primary-yellow);
            box-shadow: var(--shadow-light);
            animation: slideDown 0.6s ease-out;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
            animation: fadeInUp 0.8s ease-out 0.2s both;
        }

        .page-subtitle {
            font-size: 1.1rem;
            color: var(--text-muted);
            margin-bottom: 1rem;
            animation: fadeInUp 0.8s ease-out 0.4s both;
        }

        .course-badge {
            background: var(--primary-yellow);
            color: var(--primary-blue);
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            animation: fadeInUp 0.8s ease-out 0.6s both;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Statistics Cards */
        .stats-container {
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: var(--shadow-light);
            transition: all 0.3s ease;
            border: 2px solid transparent;
            animation: fadeInScale 0.6s ease-out;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-large);
            border-color: var(--primary-yellow);
        }

        @keyframes fadeInScale {
            from {
                opacity: 0;
                transform: scale(0.9);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            background: var(--primary-blue);
            color: var(--pure-white);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: var(--text-muted);
            font-weight: 500;
            text-transform: uppercase;
            font-size: 0.875rem;
            letter-spacing: 0.5px;
        }

        /* Content Section */
        .content-section {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 2rem;
            box-shadow: var(--shadow-light);
            margin-bottom: 2rem;
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Document Cards */
        .document-card {
            background: var(--pure-white);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            box-shadow: var(--shadow-light);
            transition: all 0.3s ease;
            border-left: 4px solid var(--success-green);
            animation: slideInLeft 0.6s ease-out;
        }

        .document-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
            border-left-color: var(--primary-yellow);
        }

        @keyframes slideInLeft {
            from {
                opacity: 0;
                transform: translateX(-30px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .document-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }

        .document-meta {
            color: var(--text-muted);
            font-size: 0.875rem;
            margin-bottom: 1rem;
            line-height: 1.5;
        }

        .document-meta strong {
            color: var(--text-dark);
        }

        /* Status Badge */
        .status-badge {
            background: var(--success-green);
            color: var(--pure-white);
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        /* Buttons */
        .btn-download {
            background: var(--primary-blue);
            border: none;
            color: var(--pure-white);
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .btn-download:hover {
            background: var(--light-blue);
            color: var(--pure-white);
            transform: translateY(-1px);
        }

        .btn-primary {
            background: var(--primary-blue);
            border: none;
            color: var(--pure-white);
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            background: var(--light-blue);
            color: var(--pure-white);
            transform: translateY(-1px);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--text-muted);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: var(--primary-yellow);
            opacity: 0.7;
        }

        .empty-state h5 {
            color: var(--primary-blue);
            margin-bottom: 1rem;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .back-button {
                position: relative;
                margin: 10px;
                width: calc(100% - 20px);
                justify-content: center;
            }

            .page-header {
                padding: 60px 0 30px;
            }

            .page-title {
                font-size: 2rem;
            }

            .content-section {
                padding: 1rem;
            }

            .document-card {
                padding: 1rem;
            }

            .stat-card {
                margin-bottom: 1rem;
            }
        }

        /* Animation delays for staggered effect */
        .stat-card:nth-child(1) { animation-delay: 0.1s; }
        .stat-card:nth-child(2) { animation-delay: 0.2s; }
        .stat-card:nth-child(3) { animation-delay: 0.3s; }
        .stat-card:nth-child(4) { animation-delay: 0.4s; }

        .document-card:nth-child(1) { animation-delay: 0.1s; }
        .document-card:nth-child(2) { animation-delay: 0.2s; }
        .document-card:nth-child(3) { animation-delay: 0.3s; }
        .document-card:nth-child(4) { animation-delay: 0.4s; }
        .document-card:nth-child(5) { animation-delay: 0.5s; }
    </style>
</head>
<body>
    <!-- Back to Dashboard Button -->
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i>
        Back to Dashboard
    </a>

    <!-- Page Header -->
    <div class="page-header">
        <div class="container">
            <h1 class="page-title">
                <i class="fas fa-check-circle me-3"></i>
                Approved Documents & Manuscripts
            </h1>
            <p class="page-subtitle">View all documents and manuscripts you have approved for <?php echo htmlspecialchars($coordinator_course ?? 'your assigned course'); ?></p>
            
            <?php if ($coordinator_course): ?>
            <div class="course-badge">
                <i class="fas fa-filter"></i>
                Showing approved documents from: <strong><?php echo htmlspecialchars($coordinator_course ?? 'No Course Assigned'); ?></strong> students only
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="container">
        <!-- Statistics -->
        <div class="stats-container">
            <div class="row">
                <div class="col-md-3 mb-4">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-number"><?php echo $stats['total_approved']; ?></div>
                        <div class="stat-label">Total Approved</div>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-file-alt"></i>
                        </div>
                        <div class="stat-number"><?php echo $stats['approved_proposals']; ?></div>
                        <div class="stat-label">Proposals</div>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-book"></i>
                        </div>
                        <div class="stat-number"><?php echo $stats['approved_manuscripts']; ?></div>
                        <div class="stat-label">Manuscripts</div>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-graduation-cap"></i>
                        </div>
                        <div class="stat-number"><?php echo $stats['approved_finals']; ?></div>
                        <div class="stat-label">Final Documents</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Approved Documents List -->
        <div class="content-section">
            <h3 class="section-title">
                <i class="fas fa-list text-success"></i>
                Approved Documents (<?php echo count($approved_documents); ?>)
            </h3>
            
            <?php if (empty($approved_documents)): ?>
            <div class="empty-state">
                <i class="fas fa-check-circle"></i>
                <h5>No Approved Documents</h5>
                <p>You haven't approved any documents yet for your assigned course.</p>
                <a href="review_documents.php" class="btn btn-primary mt-3">
                    <i class="fas fa-file-alt me-2"></i>Review Pending Documents
                </a>
            </div>
            <?php else: ?>
            
            <?php foreach ($approved_documents as $document): ?>
            <div class="document-card">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <div class="document-title">
                            <?php echo htmlspecialchars($document['title'] ?? 'Document'); ?>
                        </div>
                        <div class="document-meta">
                            <i class="fas fa-users me-1"></i>
                            <strong>Group:</strong> <?php echo htmlspecialchars($document['group_name']); ?> |
                            <i class="fas fa-user me-1"></i>
                            <strong>Leader:</strong> <?php echo htmlspecialchars($document['student_name']); ?> (<?php echo htmlspecialchars($document['student_id']); ?>) |
                            <i class="fas fa-graduation-cap me-1"></i>
                            <strong>Course:</strong> <?php echo htmlspecialchars($document['course_code']); ?> |
                            <i class="fas fa-file-alt me-1"></i>
                            <strong>Type:</strong> <?php echo htmlspecialchars($document['document_type'] ?? 'Document'); ?>
                        </div>
                        <div class="document-meta">
                            <i class="fas fa-calendar me-1"></i>
                            <strong>Submitted:</strong> <?php echo date('M j, Y g:i A', strtotime($document['submission_date'])); ?>
                        </div>
                        <?php if ($document['coordinator_comments']): ?>
                        <div class="mt-2">
                            <small class="text-muted">
                                <i class="fas fa-comment me-1"></i>
                                <strong>Your Comments:</strong> <?php echo htmlspecialchars($document['coordinator_comments']); ?>
                            </small>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="mb-2">
                            <span class="status-badge">
                                <i class="fas fa-check"></i>Approved
                            </span>
                        </div>
                        <?php if ($document['file_path']): ?>
                        <a href="../<?php echo htmlspecialchars($document['file_path']); ?>" 
                           class="btn-download" 
                           target="_blank"
                           title="Download Document">
                            <i class="fas fa-download"></i>Download
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>