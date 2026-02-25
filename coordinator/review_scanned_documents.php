<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/session_tracker.php');
require_once('../includes/page_visit_tracker.php');

if (isset($_SESSION['user_id'])) {
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
    
    $visitTracker = new PageVisitTracker($conn);
    $visitTracker->markPageVisited($_SESSION['user_id'], 'scanned_documents');
}

// Get current coordinator's information and course assignment
$stmt = $conn->prepare("SELECT full_name, coordinator_course FROM users WHERE id = ? AND role = 'coordinator'");
$stmt->execute([$_SESSION['user_id']]);
$coordinator_data = $stmt->fetch(PDO::FETCH_ASSOC);
$coordinator_course_value = $coordinator_data['coordinator_course'] ?? null;
$coordinator_name = $coordinator_data['full_name'] ?? 'Coordinator';

// FIXED: Check if coordinator_course is a course ID (number) or course code (text)
$course_filter = "";
$course_params = [];
$course_display_name = "";

if (!empty($coordinator_course_value)) {
    // Check if it's numeric (course ID) or text (course code)
    if (is_numeric($coordinator_course_value)) {
        // It's a course ID - get the course code
        $course_stmt = $conn->prepare("SELECT course_code, course_name FROM courses WHERE id = ?");
        $course_stmt->execute([$coordinator_course_value]);
        $course_info = $course_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($course_info) {
            $course_display_name = $course_info['course_code'];
            $course_filter = " AND c.id = ?";
            $course_params = [$coordinator_course_value];
        }
    } else {
        // It's a course code - use it directly
        $course_display_name = $coordinator_course_value;
        $course_filter = " AND c.course_code = ?";
        $course_params = [$coordinator_course_value];
    }
}

// Handle status updates for scanned documents
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $document_id = $_POST['document_id'];
    $new_status = $_POST['status'];
    $comments = $_POST['comments'] ?? '';
    
    try {
        if ($new_status === 'approved') {
            // Get document details for checklist management
            $doc_stmt = $conn->prepare("SELECT d.document_type, d.group_id, d.title, d.submitted_by FROM documents d WHERE d.id = ?");
            $doc_stmt->execute([$document_id]);
            $document = $doc_stmt->fetch(PDO::FETCH_ASSOC);
            
            // When coordinator approves scanned document, set status to 'approved'
            $stmt = $conn->prepare("UPDATE documents SET status = 'approved', coordinator_comments = ?, approved_by = ?, approved_date = NOW() WHERE id = ?");
            $stmt->execute([$comments, $_SESSION['user_id'], $document_id]);
            
            // Auto-approve corresponding checklist item if document
            if ($document && $document['group_id'] && $document['document_type']) {
                $checklist_stmt = $conn->prepare("
                    UPDATE checklist_items 
                    SET is_completed = 1, 
                        completed_at = CURRENT_TIMESTAMP 
                    WHERE group_id = ? 
                    AND item_text = ? 
                    AND is_completed = 0
                ");
                $checklist_stmt->execute([$document['group_id'], $document['document_type']]);
                
                // Log the automatic checklist approval
                if ($checklist_stmt->rowCount() > 0) {
                    $stmt_log_checklist = $conn->prepare("INSERT INTO activity_logs (user_id, activity, timestamp) VALUES (?, ?, NOW())");
                    $activity_checklist = "Automatically approved checklist item '{$document['document_type']}' for group ID {$document['group_id']} upon scanned document approval";
                    $stmt_log_checklist->execute([$_SESSION['user_id'], $activity_checklist]);
                }
                
                // Send notification to student about approved document and checklist update
                if ($document['submitted_by']) {
                    $notification_stmt = $conn->prepare("
                        INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                        VALUES (?, 'Document Approved & Checklist Updated', 'Your scanned document has been approved by the Subject Teacher. The corresponding checklist item has been automatically marked as completed.', 'document_approved_checklist', ?, NOW())
                    ");
                    $notification_stmt->execute([$document['submitted_by'], $document_id]);
                }
                
                // Send notification to admin about approved scanned document
                $admin_stmt = $conn->prepare("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
                $admin_stmt->execute();
                $admin = $admin_stmt->fetch();
                if ($admin) {
                    $notification_stmt = $conn->prepare("
                        INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                        VALUES (?, 'Scanned Document Approved by Coordinator', 'A scanned document has been approved by the coordinator.', 'scanned_document_approved', ?, NOW())
                    ");
                    $notification_stmt->execute([$admin['id'], $document_id]);
                }
                
                // Set session variable for modal display
                $_SESSION['show_checklist_modal'] = true;
                $_SESSION['approved_document'] = [
                    'title' => $document['title'],
                    'document_type' => $document['document_type']
                ];
            }
            
        } elseif ($new_status === 'rejected') {
            $stmt = $conn->prepare("UPDATE documents SET status = 'rejected', coordinator_comments = ? WHERE id = ?");
            $stmt->execute([$comments, $document_id]);
            
            // Send notification to student about rejected scanned document
            $doc_stmt = $conn->prepare("SELECT submitted_by FROM documents WHERE id = ?");
            $doc_stmt->execute([$document_id]);
            $doc_info = $doc_stmt->fetch();
            if ($doc_info) {
                $notification_stmt = $conn->prepare("
                    INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                    VALUES (?, 'Scanned Document Rejected', 'Your scanned document has been rejected by the Subject Teacher. Please review the comments and resubmit if necessary.', 'scanned_document_rejected', ?, NOW())
                ");
                $notification_stmt->execute([$doc_info['submitted_by'], $document_id]);
            }
        }
        
        // Log activity
        $stmt_log = $conn->prepare("INSERT INTO activity_logs (user_id, activity, timestamp) VALUES (?, ?, NOW())");
        $activity = "Updated scanned document status to: $new_status";
        $stmt_log->execute([$_SESSION['user_id'], $activity]);
        
        $success_message = "Scanned document status updated successfully!";
        
    } catch (PDOException $e) {
        $error_message = "Error updating document status: " . $e->getMessage();
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$search_query = $_GET['search'] ?? '';

// Build additional filters
$additional_filters = [];
$additional_params = [];

if ($status_filter !== 'all') {
    $additional_filters[] = "d.status = ?";
    $additional_params[] = $status_filter;
}

if (!empty($search_query)) {
    $additional_filters[] = "(rg.group_name LIKE ? OR rg.research_title LIKE ? OR d.document_type LIKE ? OR leader.first_name LIKE ? OR leader.last_name LIKE ?)";
    $search_param = "%$search_query%";
    $additional_params = array_merge($additional_params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
}

$where_clause = "WHERE d.submission_type = 'scanned'" . $course_filter;
if (!empty($additional_filters)) {
    $where_clause .= " AND " . implode(" AND ", $additional_filters);
}

// FIXED: Query to get scanned documents for coordinator review
$documents_query = "
    SELECT DISTINCT
        d.*,
        rg.group_name,
        rg.research_title,
        rg.id as group_id,
        CONCAT(leader.first_name, ' ', leader.last_name) as group_leader_name,
        leader.email as group_leader_email,
        leader.id as group_leader_id,
        COALESCE(d.status, 'pending_advisor_review') as status,
        c.course_code,
        c.course_name
    FROM documents d
    INNER JOIN research_groups rg ON d.group_id = rg.id
    INNER JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    INNER JOIN users leader ON gm.user_id = leader.id
    INNER JOIN courses c ON leader.course_id = c.id
    $where_clause
    ORDER BY 
        CASE 
            WHEN d.status = 'pending_advisor_review' THEN 1
            WHEN d.status = 'pending_coordinator_review' THEN 2
            WHEN d.status = 'approved' THEN 3
            ELSE 4 
        END,
        d.submission_date DESC
";

$all_params = array_merge($course_params, $additional_params);
$stmt = $conn->prepare($documents_query);
$stmt->execute($all_params);
$all_documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group documents by research group
$grouped_documents = [];
foreach ($all_documents as $doc) {
    $group_id = $doc['group_id'];
    if (!isset($grouped_documents[$group_id])) {
        $grouped_documents[$group_id] = [
            'group_info' => [
                'id' => $group_id,
                'name' => $doc['group_name'],
                'research_title' => $doc['research_title'],
                'leader_name' => $doc['group_leader_name'],
                'leader_email' => $doc['group_leader_email'],
                'course_code' => $doc['course_code'],
                'course_name' => $doc['course_name']
            ],
            'documents' => []
        ];
    }
    $grouped_documents[$group_id]['documents'][] = $doc;
}

// Calculate statistics
$total_documents = count($all_documents);
$pending_docs = count(array_filter($all_documents, fn($d) => in_array($d['status'], ['pending_advisor_review', 'pending_coordinator_review'])));
$approved_docs = count(array_filter($all_documents, fn($d) => $d['status'] === 'approved'));
$rejected_docs = count(array_filter($all_documents, fn($d) => $d['status'] === 'rejected'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Scanned Documents - Coordinator</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            background: #F8FAFC;
            min-height: 100vh;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            color: #1E293B;
        }

        .main-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: #1E40AF;
            text-decoration: none;
            background: #FFFFFF;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            border: 1px solid #E2E8F0;
            font-weight: 500;
            transition: all 0.3s ease;
            margin-bottom: 2rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .back-button:hover {
            background: #F1F5F9;
            color: #1E40AF;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        .header-section {
            background: #FFFFFF;
            border-radius: 20px;
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
            border: 1px solid #E2E8F0;
        }

        .header-title {
            color: #1E40AF;
            font-weight: 700;
            font-size: 2rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .scanned-badge {
            background: #F59E0B;
            color: #FFFFFF;
            padding: 0.5rem 1rem;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.5rem;
            margin-top: 2rem;
        }

        .stat-card {
            background: #1E40AF;
            color: #FFFFFF;
            padding: 1.75rem;
            border-radius: 16px;
            text-align: center;
            box-shadow: 0 8px 20px rgba(30, 64, 175, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.2);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 30px rgba(30, 64, 175, 0.2);
        }

        .stat-card.pending {
            background: #F59E0B;
            box-shadow: 0 8px 20px rgba(245, 158, 11, 0.15);
        }

        .stat-card.approved {
            background: #10B981;
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.15);
        }

        .stat-card.rejected {
            background: #EF4444;
            box-shadow: 0 8px 20px rgba(239, 68, 68, 0.15);
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            font-size: 0.875rem;
            opacity: 0.9;
            font-weight: 500;
        }

        .filter-container {
            display: flex;
            gap: 1rem;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            background: #FFFFFF;
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            border: 1px solid #E2E8F0;
        }

        .search-input-group {
            position: relative;
            flex: 1;
            min-width: 300px;
        }

        .search-input {
            width: 100%;
            padding: 0.875rem 1rem 0.875rem 3.5rem;
            border: 2px solid #E2E8F0;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 400;
            transition: all 0.3s ease;
            background: #F8FAFC;
        }

        .search-input:focus {
            outline: none;
            border-color: #1E40AF;
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
            background: #FFFFFF;
        }

        .search-icon {
            position: absolute;
            left: 1.25rem;
            top: 50%;
            transform: translateY(-50%);
            color: #64748B;
            font-size: 1rem;
        }

        .filter-select {
            padding: 0.875rem 1rem;
            border: 2px solid #E2E8F0;
            border-radius: 12px;
            background: #FFFFFF;
            min-width: 180px;
            font-weight: 500;
            color: #1E293B;
        }

        .filter-select:focus {
            outline: none;
            border-color: #1E40AF;
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
        }

        .btn-filter {
            background: #1E40AF;
            color: #FFFFFF;
            border: none;
            padding: 0.875rem 1.75rem;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(30, 64, 175, 0.2);
        }

        .btn-filter:hover {
            background: #1E3A8A;
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(30, 64, 175, 0.25);
        }

        .group-container {
            background: #FFFFFF;
            border-radius: 20px;
            margin-bottom: 2rem;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
            border: 1px solid #E2E8F0;
            transition: all 0.3s ease;
        }

        .group-container:hover {
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
        }

        .group-header {
            background: #1E40AF;
            color: #FFFFFF;
            padding: 2.5rem;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .group-title {
            font-size: 1.75rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .group-subtitle {
            opacity: 0.95;
            margin-bottom: 1rem;
            font-weight: 400;
        }

        .course-info {
            background: #F59E0B;
            color: #FFFFFF;
            padding: 0.625rem 1.25rem;
            border-radius: 50px;
            font-size: 0.875rem;
            font-weight: 600;
            display: inline-block;
        }

        .group-leader-info {
            text-align: right;
        }

        .leader-name {
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .leader-email {
            opacity: 0.9;
            font-size: 0.875rem;
            font-weight: 400;
        }

        .documents-grid {
            padding: 2.5rem;
            display: grid;
            gap: 2rem;
        }

        .document-card {
            background: #FFFFFF;
            border-radius: 16px;
            padding: 2rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            border: 1px solid #F1F5F9;
        }

        .document-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
            border-color: #E2E8F0;
        }

        .document-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1.5rem;
        }

        .document-title {
            font-weight: 600;
            color: #1E40AF;
            font-size: 1.125rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .status-badge {
            padding: 0.625rem 1.25rem;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-pending_advisor_review {
            background: #FEF3C7;
            color: #92400E;
        }

        .status-pending_coordinator_review {
            background: #DBEAFE;
            color: #1E40AF;
        }

        .status-approved {
            background: #D1FAE5;
            color: #065F46;
        }

        .status-rejected {
            background: #FEE2E2;
            color: #991B1B;
        }

        .document-body {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 2rem;
            align-items: start;
        }

        .document-info {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .info-row {
            display: flex;
            gap: 0.75rem;
            align-items: center;
        }

        .info-label {
            font-weight: 600;
            color: #475569;
            min-width: 140px;
            font-size: 0.875rem;
        }

        .action-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.875rem 1.5rem;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            margin-bottom: 0.75rem;
            width: 100%;
            justify-content: center;
            font-size: 0.875rem;
            box-shadow: 0 4px 12px rgba(30, 64, 175, 0.2);
        }

        .action-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(30, 64, 175, 0.25);
        }

        .action-btn {
            background: #1E40AF;
            color: #FFFFFF;
        }

        .btn-approve {
            background: #10B981;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.2);
        }

        .btn-approve:hover {
            background: #059669;
            box-shadow: 0 6px 16px rgba(16, 185, 129, 0.25);
        }

        .btn-reject {
            background: #EF4444;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.2);
        }

        .btn-reject:hover {
            background: #DC2626;
            box-shadow: 0 6px 16px rgba(239, 68, 68, 0.25);
        }

        .empty-state {
            text-align: center;
            padding: 5rem 2rem;
            color: #64748B;
        }

        .empty-state i {
            margin-bottom: 1.5rem;
            opacity: 0.5;
            font-size: 4rem;
            color: #CBD5E1;
        }

        .alert {
            border-radius: 12px;
            border: none;
            margin-bottom: 1.5rem;
            padding: 1rem 1.25rem;
            font-weight: 500;
        }

        .course-badge {
            background: #F59E0B;
            color: #FFFFFF;
            padding: 0.625rem 1.25rem;
            border-radius: 50px;
            font-size: 0.875rem;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 1rem;
        }

        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }

            .header-section {
                padding: 2rem;
            }

            .group-header {
                flex-direction: column;
                gap: 1.5rem;
                text-align: center;
            }

            .group-leader-info {
                text-align: center;
            }

            .document-body {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .stats-container {
                grid-template-columns: repeat(2, 1fr);
                gap: 1rem;
            }

            .filter-container {
                flex-direction: column;
                align-items: stretch;
                padding: 1rem;
            }

            .search-input-group {
                min-width: auto;
            }

            .header-title {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="main-container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <div class="header-section">
            <h1 class="header-title">
                <i class="fas fa-scanner"></i>
                Review Scanned Documents
                <span class="scanned-badge">Subject Teacher REVIEW</span>
            </h1>
            <p class="text-muted mb-0" style="font-size: 1.125rem; color: #64748B;">Review and approve scanned documents submitted by <?php echo htmlspecialchars($course_display_name); ?> research groups</p>
            
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-number"><?php echo $total_documents; ?></div>
                    <div class="stat-label">Total Documents</div>
                </div>

                <div class="stat-card pending">
                    <div class="stat-number"><?php echo $pending_docs; ?></div>
                    <div class="stat-label">Pending Review</div>
                </div>

                <div class="stat-card approved">
                    <div class="stat-number"><?php echo $approved_docs; ?></div>
                    <div class="stat-label">Approved</div>
                </div>

                <div class="stat-card rejected">
                    <div class="stat-number"><?php echo $rejected_docs; ?></div>
                    <div class="stat-label">Rejected</div>
                </div>
            </div>
        </div>

        <?php if (isset($success_message)): ?>
            <div class="alert alert-success" style="background: #D1FAE5; color: #065F46; border-left: 4px solid #10B981;">
                <i class="fas fa-check-circle me-2"></i><?php echo $success_message; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger" style="background: #FEE2E2; color: #991B1B; border-left: 4px solid #EF4444;">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_message; ?>
            </div>
        <?php endif; ?>

        <!-- Filter Form -->
        <form method="GET" class="filter-container">
            <div class="search-input-group">
                <i class="fas fa-search search-icon"></i>
                <input type="text" name="search" class="search-input" 
                       placeholder="Search by group name, research title, document type..." 
                       value="<?php echo htmlspecialchars($search_query); ?>">
            </div>

            <select name="status" class="filter-select">
                <option value="all">All Status</option>
                <option value="pending_advisor_review" <?php echo $status_filter === 'pending_advisor_review' ? 'selected' : ''; ?>>Pending Advisor</option>
                <option value="pending_coordinator_review" <?php echo $status_filter === 'pending_coordinator_review' ? 'selected' : ''; ?>>Pending Review</option>
                <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
            </select>

            <button type="submit" class="btn-filter">
                <i class="fas fa-filter me-2"></i>Filter
            </button>
        </form>

        <!-- Documents by Groups -->
        <?php if (!empty($grouped_documents)): ?>
            <?php foreach ($grouped_documents as $group_id => $group_data): ?>
                <div class="group-container">
                    <div class="group-header">
                        <div>
                            <h2 class="group-title"><?php echo htmlspecialchars($group_data['group_info']['name']); ?></h2>
                            <p class="group-subtitle"><?php echo htmlspecialchars($group_data['group_info']['research_title']); ?></p>
                            <?php if (!empty($group_data['group_info']['course_code'])): ?>
                                <div class="course-info">
                                    <i class="fas fa-graduation-cap me-1"></i>
                                    <?php echo htmlspecialchars($group_data['group_info']['course_code']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="group-leader-info">
                            <div class="leader-name">
                                <i class="fas fa-user-tie me-1"></i>
                                <?php echo htmlspecialchars($group_data['group_info']['leader_name'] ?? ''); ?>
                            </div>
                            <div class="leader-email"><?php echo htmlspecialchars($group_data['group_info']['leader_email'] ?? ''); ?></div>
                        </div>
                    </div>

                    <div class="documents-grid">
                        <?php foreach ($group_data['documents'] as $doc): ?>
                            <div class="document-card">
                                <div class="document-header">
                                    <div class="document-title">
                                        <i class="fas fa-file-pdf"></i>
                                        <?php echo htmlspecialchars($doc['title'] ?? 'Scanned Document'); ?>
                                    </div>
                                    <span class="status-badge status-<?php echo $doc['status']; ?>">
                                        <?php 
                                            switch($doc['status']) {
                                                case 'pending_advisor_review':
                                                    echo 'Pending Advisor Review';
                                                    break;
                                                case 'pending_coordinator_review':
                                                    echo 'Pending Your Review';
                                                    break;
                                                case 'approved':
                                                    echo 'Approved by You';
                                                    break;
                                                case 'rejected':
                                                    echo 'Rejected by You';
                                                    break;
                                                default:
                                                    echo ucfirst($doc['status']);
                                            }
                                        ?>
                                    </span>
                                </div>

                                <div class="document-body">
                                    <div class="document-info">
                                        <div class="info-row">
                                            <span class="info-label">Document Type</span>
                                            <span style="color: #475569;"><?php echo htmlspecialchars($doc['document_type'] ?? 'Scanned Document'); ?></span>
                                        </div>

                                        <div class="info-row">
                                            <span class="info-label">Date Submitted</span>
                                            <span style="color: #475569;">
                                                <?php echo $doc['submission_date'] ? date('M d, Y', strtotime($doc['submission_date'])) : 'N/A'; ?>
                                            </span>
                                        </div>

                                        <?php if (!empty($doc['original_filename'])): ?>
                                            <div class="info-row">
                                                <span class="info-label">Original Filename</span>
                                                <span style="color: #475569;"><?php echo htmlspecialchars($doc['original_filename']); ?></span>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($doc['file_size'])): ?>
                                            <div class="info-row">
                                                <span class="info-label">File Size</span>
                                                <span style="color: #475569;"><?php echo number_format($doc['file_size'] / 1024 / 1024, 2); ?> MB</span>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($doc['coordinator_comments']) && in_array($doc['status'], ['approved', 'rejected'])): ?>
                                            <div class="info-row">
                                                <span class="info-label">Your Comments</span>
                                                <span style="color: #475569;"><?php echo htmlspecialchars($doc['coordinator_comments']); ?></span>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($doc['approved_date']) && $doc['status'] === 'approved'): ?>
                                            <div class="info-row">
                                                <span class="info-label">Approved Date</span>
                                                <span style="color: #475569;"><?php echo date('M d, Y', strtotime($doc['approved_date'])); ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div>
                                        <?php if (!empty($doc['file_path']) && file_exists($doc['file_path'])): ?>
                                            <a href="../<?php echo htmlspecialchars($doc['file_path']); ?>" 
                                               class="action-btn" target="_blank">
                                                <i class="fas fa-file-pdf me-2"></i>View Document
                                            </a>
                                        <?php else: ?>
                                            <div class="action-btn" style="background: #F1F5F9; color: #64748B; cursor: not-allowed; box-shadow: none;">
                                                <i class="fas fa-exclamation-triangle me-2"></i>File not available
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!in_array($doc['status'], ['approved', 'rejected', 'admin_approved'])): ?>
                                            <div class="d-flex gap-2 mt-3">
                                                <button class="action-btn btn-approve" style="flex: 1;" 
                                                        onclick="updateDocumentStatus(<?php echo $doc['id']; ?>, 'approved')">
                                                    <i class="fas fa-check me-2"></i>Approve
                                                </button>
                                                <button class="action-btn btn-reject" style="flex: 1;" 
                                                        onclick="updateDocumentStatus(<?php echo $doc['id']; ?>, 'rejected')">
                                                    <i class="fas fa-times me-2"></i>Reject
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="group-container">
                <div class="empty-state">
                    <i class="fas fa-scanner"></i>
                    <h3 style="font-weight: 600; color: #1E293B; margin-bottom: 1rem;">No Scanned Documents Found</h3>
                    <p style="font-size: 1.125rem; color: #64748B;">No scanned documents have been submitted by <?php echo htmlspecialchars($course_display_name); ?> research groups yet.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Status Update Modal -->
    <div class="modal fade" id="statusModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);">
                <div class="modal-header" style="border-bottom: 1px solid #E2E8F0; padding: 1.5rem;">
                    <h5 class="modal-title" id="statusModalTitle" style="font-weight: 600; color: #1E293B;">Update Document Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body" style="padding: 1.5rem;">
                        <input type="hidden" name="update_status" value="1">
                        <input type="hidden" name="document_id" id="modalDocumentId">
                        <input type="hidden" name="status" id="modalStatus">
                        
                        <div class="alert alert-info" style="background: #DBEAFE; color: #1E40AF; border: 1px solid #BFDBFE; border-radius: 8px; margin-bottom: 0;">
                            <i class="fas fa-info-circle me-2"></i>
                            <span id="statusMessage"></span>
                        </div>
                        
                        <div class="mt-3">
                            <label class="form-label">Comments (Optional)</label>
                            <textarea name="comments" class="form-control" rows="3" placeholder="Add any comments or feedback..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer" style="border-top: 1px solid #E2E8F0; padding: 1.5rem;">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius: 8px; padding: 0.75rem 1.5rem;">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="confirmButton" style="border-radius: 8px; padding: 0.75rem 1.5rem; font-weight: 600;">Confirm</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Checklist Approval Modal -->
    <div class="modal fade" id="checklistApprovalModal" tabindex="-1" aria-labelledby="checklistApprovalModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);">
                <div class="modal-header" style="background: linear-gradient(135deg, #10B981, #22c55e); color: white; border-radius: 16px 16px 0 0;">
                    <h5 class="modal-title" id="checklistApprovalModalLabel">
                        <i class="fas fa-check-circle me-2"></i>Document & Checklist Approved
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="padding: 2rem;">
                    <div class="text-center mb-3">
                        <div class="success-icon" style="width: 80px; height: 80px; background: linear-gradient(135deg, #10B981, #22c55e); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1rem;">
                            <i class="fas fa-check" style="font-size: 2rem; color: white;"></i>
                        </div>
                        <h4 style="color: #10B981; margin-bottom: 1rem;">Approval Successful!</h4>
                    </div>

                    <div class="approval-details" style="background: #F8FAFC; padding: 1.5rem; border-radius: 12px; margin-bottom: 1rem;">
                        <h6 style="color: #475569; margin-bottom: 1rem;">
                            <i class="fas fa-file-pdf me-2"></i>Document Approved
                        </h6>
                        <p id="approvedDocumentTitle" style="font-weight: 600; color: #1E40AF; margin-bottom: 1rem;"></p>

                        <h6 style="color: #475569; margin-bottom: 1rem;">
                            <i class="fas fa-tasks me-2"></i>Checklist Item Automatically Approved
                        </h6>
                        <div class="checklist-item" style="background: white; padding: 1rem; border-radius: 8px; border-left: 4px solid #10B981;">
                            <i class="fas fa-check-circle text-success me-2"></i>
                            <span id="approvedChecklistItem" style="font-weight: 500;"></span>
                        </div>
                    </div>

                    <div class="alert alert-info" style="border-radius: 12px; border: none; background: #DBEAFE; color: #1E40AF;">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Note:</strong> The corresponding checklist item has been automatically marked as completed for this research group.
                    </div>
                </div>
                <div class="modal-footer" style="border-top: 1px solid #E2E8F0; padding: 1rem 2rem;">
                    <button type="button" class="btn" data-bs-dismiss="modal" style="background: linear-gradient(135deg, #1E40AF, #3B82F6); color: white; padding: 0.75rem 2rem; border-radius: 12px; border: none; font-weight: 600;">
                        <i class="fas fa-thumbs-up me-2"></i>Great!
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Show checklist approval modal if document was just approved
        <?php if (isset($_SESSION['show_checklist_modal']) && $_SESSION['show_checklist_modal']): ?>
            document.addEventListener('DOMContentLoaded', function() {
                const titleElement = document.getElementById('approvedDocumentTitle');
                const typeElement = document.getElementById('approvedChecklistItem');
                
                if (titleElement) {
                    titleElement.textContent = <?php echo json_encode($_SESSION['approved_document']['title'] ?? ''); ?>;
                }
                if (typeElement) {
                    typeElement.textContent = <?php echo json_encode($_SESSION['approved_document']['document_type'] ?? ''); ?>;
                }
                
                const modalElement = document.getElementById('checklistApprovalModal');
                if (modalElement) {
                    const modal = new bootstrap.Modal(modalElement);
                    modal.show();
                }
            });
            <?php 
                // Clear the session variables
                unset($_SESSION['show_checklist_modal']);
                unset($_SESSION['approved_document']);
            ?>
        <?php endif; ?>

        function updateDocumentStatus(documentId, status) {
            const modal = new bootstrap.Modal(document.getElementById('statusModal'));
            document.getElementById('modalDocumentId').value = documentId;
            document.getElementById('modalStatus').value = status;
            
            const title = status === 'approved' ? 'Approve Document' : 'Reject Document';
            const message = status === 'approved' 
                ? 'This document will be approved and the corresponding checklist item will be automatically marked as completed.' 
                : 'This document will be rejected and the student will be notified.';
            
            document.getElementById('statusModalTitle').textContent = title;
            document.getElementById('statusMessage').textContent = message;
            document.getElementById('confirmButton').textContent = status === 'approved' ? 'Approve' : 'Reject';
            document.getElementById('confirmButton').className = status === 'approved' ? 'btn btn-success' : 'btn btn-danger';
            
            modal.show();
        }

        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>
