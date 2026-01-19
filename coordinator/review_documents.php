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
    $visitTracker->markPageVisited($_SESSION['user_id'], 'documents');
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

// Handle status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $document_id = $_POST['document_id'] ?? 0;
    $action = $_POST['action'] ?? '';
    $rejection_reason = $_POST['rejection_reason'] ?? '';
    
    if (!$document_id) {
        $error_message = "Missing document ID.";
    } else {
        try {
            // Validate document exists
            $stmt_check = $conn->prepare("SELECT id FROM documents WHERE id = ?");
            $stmt_check->execute([$document_id]);
            if (!$stmt_check->fetchColumn()) {
                throw new PDOException("Document not found.");
            }
            
            // Handle direct approve/reject actions
            if ($action === 'approve') {
                $stmt = $conn->prepare("
                    UPDATE documents 
                    SET status = 'approved', 
                        coordinator_comments = NULL, 
                        rejection_reason = NULL, 
                        approved_by = ?, 
                        approved_date = NOW() 
                    WHERE id = ?
                ");
                $stmt->execute([$_SESSION['user_id'], $document_id]);
                $success_message = "Document approved successfully.";
                $activity = "Approved document ID: $document_id";
                
            } elseif ($action === 'reject') {
                if (empty($rejection_reason)) {
                    $error_message = "Rejection reason is required.";
                } else {
                    $stmt = $conn->prepare("
                        UPDATE documents 
                        SET status = 'rejected', 
                            coordinator_comments = NULL, 
                            rejection_reason = ?, 
                            approved_by = ?, 
                            approved_date = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$rejection_reason, $_SESSION['user_id'], $document_id]);
                    $success_message = "Document rejected successfully.";
                    $activity = "Rejected document ID: $document_id";
                }
                
            } elseif (isset($_POST['update_status'])) {
                // Legacy review modal handling
                $new_status = $_POST['status'] ?? 'pending';
                $comments = $_POST['comments'] ?? '';
                
                if ($new_status === 'approved') {
                    $stmt = $conn->prepare("
                        UPDATE documents 
                        SET status = ?, 
                            coordinator_comments = ?, 
                            rejection_reason = NULL, 
                            approved_by = ?, 
                            approved_date = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$new_status, $comments, $_SESSION['user_id'], $document_id]);
                } elseif ($new_status === 'rejected') {
                    $stmt = $conn->prepare("
                        UPDATE documents 
                        SET status = ?, 
                            coordinator_comments = NULL, 
                            rejection_reason = ?, 
                            approved_by = ?, 
                            approved_date = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$new_status, $rejection_reason, $_SESSION['user_id'], $document_id]);
                } else {
                    $stmt = $conn->prepare("
                        UPDATE documents 
                        SET status = ?, 
                            coordinator_comments = ?, 
                            rejection_reason = NULL 
                        WHERE id = ?
                    ");
                    $stmt->execute([$new_status, $comments, $document_id]);
                }
                
                $activity = "Updated document status to: $new_status";
            }
            
            // Log activity if action was performed
            if (isset($activity)) {
                $stmt_log = $conn->prepare("INSERT INTO activity_logs (user_id, activity, timestamp) VALUES (?, ?, NOW())");
                $stmt_log->execute([$_SESSION['user_id'], $activity]);
            }
            
            // Redirect to prevent form resubmission
            if (!isset($error_message)) {
                header("Location: " . $_SERVER['REQUEST_URI']);
                exit;
            }
            
        } catch (PDOException $e) {
            $error_message = "Error updating document status: " . $e->getMessage();
        }
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$document_type_filter = $_GET['document_type'] ?? 'all';
$search_query = $_GET['search'] ?? '';
$sort_by = $_GET['sort_by'] ?? 'submission_date';
$sort_order = $_GET['sort_order'] ?? 'DESC';

// Validate sort parameters
$valid_sort_columns = ['submission_date', 'title', 'status', 'document_type', 'group_name', 'student_name'];
$valid_sort_orders = ['ASC', 'DESC'];

if (!in_array($sort_by, $valid_sort_columns)) {
    $sort_by = 'submission_date';
}
if (!in_array($sort_order, $valid_sort_orders)) {
    $sort_order = 'DESC';
}

// Build additional filters
$additional_filters = [];
$additional_params = [];

if ($status_filter !== 'all') {
    $additional_filters[] = "d.status = ?";
    $additional_params[] = $status_filter;
}

if ($document_type_filter !== 'all') {
    $additional_filters[] = "d.document_type = ?";
    $additional_params[] = $document_type_filter;
}

if (!empty($search_query)) {
    $additional_filters[] = "(d.title LIKE ? OR rg.group_name LIKE ? OR u.full_name LIKE ?)";
    $search_param = "%$search_query%";
    $additional_params[] = $search_param;
    $additional_params[] = $search_param;
    $additional_params[] = $search_param;
}

$where_clause = "WHERE 1=1" . $course_filter . " AND (d.submission_type != 'scanned' OR d.submission_type IS NULL)";
if (!empty($additional_filters)) {
    $where_clause .= " AND " . implode(" AND ", $additional_filters);
}

// Build ORDER BY clause
$order_clause = "ORDER BY ";
switch ($sort_by) {
    case 'title':
        $order_clause .= "d.title $sort_order";
        break;
    case 'status':
        $order_clause .= "d.status $sort_order";
        break;
    case 'document_type':
        $order_clause .= "d.document_type $sort_order";
        break;
    case 'group_name':
        $order_clause .= "rg.group_name $sort_order";
        break;
    case 'student_name':
        $order_clause .= "u.full_name $sort_order";
        break;
    default:
        $order_clause .= "d.submission_date $sort_order";
        break;
}

// FIXED: Get documents with correct JOIN
$documents_query = "
    SELECT 
        d.*,
        rg.group_name,
        rg.id as group_id,
        u.full_name as student_name,
        u.student_id,
        u.email as student_email,
        c.course_code,
        c.course_name,
        advisor.full_name as advisor_name,
        d.advisor_endorsed_at
    FROM documents d
    JOIN research_groups rg ON d.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    LEFT JOIN users advisor ON rg.advisor_id = advisor.id
    $where_clause
    $order_clause
";

$all_params = array_merge($course_params, $additional_params);
$stmt = $conn->prepare($documents_query);
$stmt->execute($all_params);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get document types for filter
$types_query = "
    SELECT DISTINCT d.document_type 
    FROM documents d
    JOIN research_groups rg ON d.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    WHERE 1=1 $course_filter
    ORDER BY d.document_type
";

$stmt_types = $conn->prepare($types_query);
$stmt_types->execute($course_params);
$document_types = $stmt_types->fetchAll(PDO::FETCH_COLUMN);

// Get statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_documents,
        SUM(CASE WHEN d.status = 'pending' THEN 1 ELSE 0 END) as pending_count,
        SUM(CASE WHEN d.status = 'approved' THEN 1 ELSE 0 END) as approved_count,
        SUM(CASE WHEN d.status = 'rejected' THEN 1 ELSE 0 END) as rejected_count
    FROM documents d
    JOIN research_groups rg ON d.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    WHERE 1=1 $course_filter
";

$stmt_stats = $conn->prepare($stats_query);
$stmt_stats->execute($course_params);
$stats = $stmt_stats->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Documents - Subject Teacher Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1E40AF;
            --light-blue: #e6f3ff;
            --yellow: #ffd700;
            --light-yellow: rgba(255, 255, 255);
            --white: #ffffff;
            --text-dark: #333333;
            --text-muted: #666666;
            --border-color: rgba(255, 255, 255);
            --shadow: 0 2px 10px rgba(0, 102, 204, 0.1);
            --danger-red: #dc3545;
            --light-red: rgba(255, 255, 255);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--white);
            color: var(--text-dark);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Animations */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes slideInLeft {
            from {
                opacity: 0;
                transform: translateX(-50px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes slideInRight {
            from {
                opacity: 0;
                transform: translateX(50px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
            40% { transform: translateY(-10px); }
            60% { transform: translateY(-5px); }
        }

        .animate-fade-up {
            animation: fadeInUp 0.8s ease-out;
        }

        .animate-slide-left {
            animation: slideInLeft 0.8s ease-out;
        }

        .animate-slide-right {
            animation: slideInRight 0.8s ease-out;
        }

        .animate-pulse:hover {
            animation: pulse 0.6s ease-in-out;
        }

        .animate-bounce {
            animation: bounce 2s infinite;
        }

        /* Header Section */
        .header-section {
            background: var(--primary-blue);
            color: var(--white);
            padding: 2rem 0;
            position: relative;
            overflow: hidden;
        }

        .header-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1000 100' fill='rgba(255,215,0,0.1)'%3E%3Cpolygon points='0,0 1000,0 1000,100 0,80'/%3E%3C/svg%3E");
            background-size: cover;
        }

        .header-content {
            position: relative;
            z-index: 2;
        }

        .back-button {
            background: var(--yellow);
            color: var(--text-dark);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            margin-bottom: 1rem;
        }

        .back-button:hover {
            background: var(--white);
            color: var(--primary-blue);
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
        }

        .page-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        .course-badge {
            background: var(--yellow);
            color: var(--text-dark);
            padding: 0.5rem 1rem;
            border-radius: 50px;
            font-weight: 600;
            display: inline-block;
            margin-top: 1rem;
        }

        /* Stats Cards */
        .stats-container {
            margin-top: -3rem;
            position: relative;
            z-index: 10;
        }

        .stat-card {
            background: var(--white);
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            border: 2px solid var(--border-color);
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: var(--primary-blue);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 1.5rem;
            color: var(--white);
        }

        .stat-icon.total {
            background: var(--primary-blue);
        }

        .stat-icon.pending {
            background: var(--yellow);
            color: var(--text-dark);
        }

        .stat-icon.approved {
            background: #28a745;
        }

        .stat-icon.rejected {
            background: #dc3545;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
            color: var(--text-dark);
        }

        .stat-label {
            color: var(--text-muted);
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.875rem;
        }

        /* Content Section */
        .content-section {
            background: var(--white);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            border: 2px solid var(--border-color);
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
        }

        .content-section:hover {
            border-color: var(--primary-blue);
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .section-title i {
            color: var(--primary-blue);
        }

        /* Filter Section */
        .filter-section {
            background: var(--light-blue);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            border: 2px solid var(--primary-blue);
        }

        /* Document Cards */
        .document-card {
            background: var(--white);
            border: 2px solid var(--border-color);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .document-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: var(--primary-blue);
            transform: scaleY(0);
            transition: transform 0.3s ease;
        }

        .document-card:hover {
            border-color: var(--primary-blue);
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .document-card:hover::before {
            transform: scaleY(1);
        }

        .document-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
        }

        .document-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }

        .document-meta {
            color: var(--text-muted);
            font-size: 0.875rem;
        }

        .endorsed-badge {
            background: var(--light-yellow);
            border: 2px solid var(--yellow);
            color: var(--text-dark);
            padding: 0.5rem 1rem;
            border-radius: 50px;
            font-size: 0.875rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .endorsed-badge i {
            color: var(--yellow);
        }

        /* Status Badges */
        .status-badge {
            padding: 0.375rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 2px solid;
        }

        .status-pending {
            background: var(--light-yellow);
            color: #856404;
            border-color: var(--yellow);
        }

        .status-approved {
            background: #d4edda;
            color: #155724;
            border-color: #28a745;
        }

        .status-rejected {
            background: #f8d7da;
            color: #721c24;
            border-color: #dc3545;
        }

        .document-type-badge {
            background: var(--primary-blue);
            color: var(--white);
            padding: 0.25rem 0.5rem;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 500;
        }

        /* Buttons */
        .btn-primary {
            background: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            color: var(--white);
            border-radius: 50px;
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            background: var(--white);
            color: var(--primary-blue);
            transform: translateY(-2px);
        }

        .btn-outline-primary {
            border: 2px solid var(--primary-blue);
            color: var(--primary-blue);
            background: var(--white);
            border-radius: 50px;
            padding: 0.5rem 1rem;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-outline-primary:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-2px);
        }

        .btn-warning {
            background: var(--yellow);
            border: 2px solid var(--yellow);
            color: var(--text-dark);
            border-radius: 50px;
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-warning:hover {
            background: var(--white);
            color: var(--text-dark);
            transform: translateY(-2px);
        }

        /* Form Controls */
        .form-control, .form-select {
            border: 2px solid var(--border-color);
            border-radius: 10px;
            padding: 0.75rem 1rem;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 102, 204, 0.25);
        }

        /* Modal */
        .modal-content {
            border-radius: 15px;
            border: 2px solid var(--primary-blue);
            box-shadow: var(--shadow);
        }

        .modal-header {
            background: var(--primary-blue);
            color: var(--white);
            border-radius: 15px 15px 0 0;
        }

        /* Rejection Reason Field */
        .rejection-reason-field {
            display: none;
            animation: fadeInUp 0.3s ease-out;
        }

        .rejection-reason-field.show {
            display: block;
        }

        .rejection-reason-field .form-control {
            border-color: var(--danger-red);
            background-color: var(--light-red);
        }

        .rejection-reason-field .form-control:focus {
            border-color: var(--danger-red);
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
        }

        .rejection-reason-field .form-label {
            color: var(--danger-red);
            font-weight: 600;
        }

        .rejection-reason-field .form-label i {
            color: var(--danger-red);
        }

        /* Comments Field */
        .comments-field {
            animation: fadeInUp 0.3s ease-out;
        }

        .comments-field.hide {
            display: none;
        }

        /* No Documents */
        .no-documents {
            text-align: center;
            padding: 3rem;
            color: var(--text-muted);
        }

        .no-documents i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.5;
            color: var(--primary-blue);
        }

        /* Sort Button Styles */
        .sort-controls {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .sort-button {
            background: var(--white);
            border: 2px solid var(--primary-blue);
            color: var(--primary-blue);
            padding: 0.75rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .sort-button:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .sort-button.active {
            background: var(--primary-blue);
            color: var(--white);
        }

        .sort-arrow {
            font-size: 0.875rem;
            transition: transform 0.3s ease;
        }

        .sort-button.desc .sort-arrow {
            transform: rotate(180deg);
        }

        .sort-select {
            min-width: 200px;
        }

        /* Auto-search indicator */
        .search-indicator {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--primary-blue);
            font-size: 0.875rem;
        }

        .search-container {
            position: relative;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .page-title {
                font-size: 2rem;
            }

            .stat-card {
                margin-bottom: 1rem;
            }

            .document-header {
                flex-direction: column;
                gap: 1rem;
            }
        }

        /* Staggered animations */
        .animate-delay-1 { animation-delay: 0.1s; }
        .animate-delay-2 { animation-delay: 0.2s; }
        .animate-delay-3 { animation-delay: 0.3s; }
        .animate-delay-4 { animation-delay: 0.4s; }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header-section">
        <div class="container">
            <div class="header-content animate-fade-up">
                <a href="dashboard.php" class="back-button animate-pulse">
                    <i class="fas fa-arrow-left"></i>
                    Back to Dashboard
                </a>
                <h1 class="page-title">
                    <i class="fas fa-file-alt me-3 animate-bounce"></i>
                    Document Review
                </h1>
                <p class="page-subtitle">Review and manage document submissions from <?php echo htmlspecialchars($course_display_name); ?> students</p>
                <div class="course-badge animate-slide-right">
                    <i class="fas fa-graduation-cap me-2"></i>
                    <?php echo htmlspecialchars($course_display_name); ?> Students
                </div>
            </div>
        </div>
    </div>

    <div class="container mt-4">
        <!-- Success/Error Messages -->
        <?php if (isset($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show animate-fade-up" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($success_message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show animate-fade-up" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo htmlspecialchars($error_message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-container">
            <div class="row">
                <div class="col-md-3 mb-4">
                    <div class="stat-card animate-fade-up animate-delay-1">
                        <div class="stat-icon total">
                            <i class="fas fa-file-alt"></i>
                        </div>
                        <div class="stat-number"><?php echo $stats['total_documents']; ?></div>
                        <div class="stat-label">Total Documents</div>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="stat-card animate-fade-up animate-delay-2">
                        <div class="stat-icon pending">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-number"><?php echo $stats['pending_count']; ?></div>
                        <div class="stat-label">Pending Review</div>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="stat-card animate-fade-up animate-delay-3">
                        <div class="stat-icon approved">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-number"><?php echo $stats['approved_count']; ?></div>
                        <div class="stat-label">Approved</div>
                    </div>
                </div>
                <div class="col-md-3 mb-4">
                    <div class="stat-card animate-fade-up animate-delay-4">
                        <div class="stat-icon rejected">
                            <i class="fas fa-times-circle"></i>
                        </div>
                        <div class="stat-number"><?php echo $stats['rejected_count']; ?></div>
                        <div class="stat-label">Rejected</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="content-section animate-slide-left">
            <div class="section-title">
                <i class="fas fa-filter"></i>
                Filter Documents
            </div>
            <div class="filter-section">
                <form method="GET" id="filterForm" class="row g-3">
                    <input type="hidden" name="sort_by" id="sort_by" value="<?php echo htmlspecialchars($sort_by); ?>">
                    <input type="hidden" name="sort_order" id="sort_order" value="<?php echo htmlspecialchars($sort_order); ?>">
                    
                    <div class="col-md-2">
                        <label for="status" class="form-label fw-bold">Status</label>
                        <select name="status" id="status" class="form-select auto-filter">
                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label for="document_type" class="form-label fw-bold">Document Type</label>
                        <select name="document_type" id="document_type" class="form-select auto-filter">
                            <option value="all">All Types</option>
                            <?php foreach ($document_types as $type): ?>
                                <option value="<?php echo htmlspecialchars($type); ?>" 
                                    <?php echo $document_type_filter === $type ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($type); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label for="search" class="form-label fw-bold">Search</label>
                        <div class="search-container">
                            <input type="text" name="search" id="search" class="form-control auto-search" 
                                   placeholder="Search by title, group, or student name..." 
                                   value="<?php echo htmlspecialchars($search_query); ?>">
                            <div class="search-indicator" id="searchIndicator" style="display: none;">
                                <i class="fas fa-search"></i>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <label for="sort_column" class="form-label fw-bold">Sort By</label>
                        <select name="sort_column" id="sort_column" class="form-select sort-select">
                            <option value="submission_date" <?php echo $sort_by === 'submission_date' ? 'selected' : ''; ?>>Submission Date</option>
                            <option value="title" <?php echo $sort_by === 'title' ? 'selected' : ''; ?>>Title</option>
                            <option value="status" <?php echo $sort_by === 'status' ? 'selected' : ''; ?>>Status</option>
                            <option value="document_type" <?php echo $sort_by === 'document_type' ? 'selected' : ''; ?>>Document Type</option>
                            <option value="group_name" <?php echo $sort_by === 'group_name' ? 'selected' : ''; ?>>Group Name</option>
                            <option value="student_name" <?php echo $sort_by === 'student_name' ? 'selected' : ''; ?>>Student Name</option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label fw-bold">Sort Order</label>
                        <div>
                            <button type="button" id="sortToggle" class="sort-button <?php echo $sort_order === 'DESC' ? 'desc active' : 'asc'; ?>" 
                                    data-current-order="<?php echo $sort_order; ?>">
                                <span id="sortText"><?php echo $sort_order === 'DESC' ? 'Newest First' : 'Oldest First'; ?></span>
                                <i class="fas fa-arrow-up sort-arrow"></i>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Documents -->
        <div class="content-section animate-slide-right">
            <div class="section-title">
                <i class="fas fa-file-text"></i>
                Document Submissions
                <span class="badge bg-primary ms-2"><?php echo count($documents); ?></span>
                <?php if (!empty($search_query) || $status_filter !== 'all' || $document_type_filter !== 'all'): ?>
                    <small class="text-muted ms-2"></small>
                <?php endif; ?>
            </div>

            <?php if (!empty($documents)): ?>
                <?php foreach ($documents as $document): ?>
                    <div class="document-card animate-fade-up">
                        <div class="document-header">
                            <div>
                                <h5 class="document-title"><?php echo htmlspecialchars($document['title']); ?></h5>
                                <div class="document-meta">
                                    <span class="document-type-badge"><?php echo htmlspecialchars($document['document_type']); ?></span>
                                    <span class="ms-2">
                                        <i class="fas fa-users me-1"></i>
                                        <?php echo htmlspecialchars($document['group_name']); ?>
                                    </span>
                                    <span class="ms-3">
                                        <i class="fas fa-user me-1"></i>
                                        <?php echo htmlspecialchars($document['student_name']); ?>
                                        (<?php echo htmlspecialchars($document['student_id']); ?>)
                                    </span>
                                    <span class="ms-3">
                                        <i class="fas fa-calendar me-1"></i>
                                        <?php echo date('M j, Y', strtotime($document['submission_date'])); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="text-end">
                                <span class="status-badge status-<?php echo $document['status']; ?>">
                                    <?php echo ucfirst($document['status']); ?>
                                </span>
                            </div>
                        </div>

                        <?php if ($document['advisor_name'] && $document['advisor_endorsed_at']): ?>
                            <div class="endorsed-badge">
                                <i class="fas fa-user-check"></i>
                                ENDORSED by Advisor: <?php echo htmlspecialchars($document['advisor_name']); ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($document['description']): ?>
                            <div class="mb-3">
                                <strong>Description:</strong>
                                <p class="mb-0 text-muted"><?php echo htmlspecialchars($document['description']); ?></p>
                            </div>
                        <?php endif; ?>

                        <?php if ($document['coordinator_comments']): ?>
                            <div class="mb-3">
                                <strong>Coordinator Comments:</strong>
                                <p class="mb-0 text-muted"><?php echo htmlspecialchars($document['coordinator_comments']); ?></p>
                            </div>
                        <?php endif; ?>

                        <?php if ($document['rejection_reason']): ?>
                            <div class="mb-3">
                                <strong class="text-danger">Rejection Reason:</strong>
                                <p class="mb-0 text-danger"><?php echo htmlspecialchars($document['rejection_reason']); ?></p>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex gap-2 flex-wrap">
                            <?php if ($document['file_path']): ?>
                                <a href="<?php echo htmlspecialchars($document['file_path']); ?>" 
                                   class="btn btn-outline-primary btn-sm" target="_blank">
                                    <i class="fas fa-folder me-1"></i>
                                    View Document
                                </a>
                            <?php endif; ?>

                            <?php if ($document['status'] !== 'approved' && $document['status'] !== 'rejected'): ?>
                                <div class="action-buttons">
                                    <form method="POST" style="display: inline-block; margin-right: 10px;">
                                        <input type="hidden" name="document_id" value="<?php echo $document['id']; ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <button type="submit" class="btn btn-success btn-sm" 
                                                onclick="return confirm('Are you sure you want to approve this document?');">
                                            <i class="fas fa-check me-1"></i>
                                            APPROVE
                                        </button>
                                    </form>

                                    <button type="button" class="btn btn-danger btn-sm" 
                                            onclick="showRejectModal(<?php echo $document['id']; ?>)">
                                        <i class="fas fa-times me-1"></i>
                                        REJECT
                                    </button>
                                </div>
                            <?php elseif ($document['status'] === 'approved'): ?>
                                <div class="approved-status">
                                    <span class="badge bg-success fs-6 px-3 py-2">
                                        <i class="fas fa-check-circle me-2"></i>Document Approved
                                    </span>
                                </div>
                            <?php elseif ($document['status'] === 'rejected'): ?>
                                <div class="rejected-status">
                                    <span class="badge bg-danger fs-6 px-3 py-2">
                                        <i class="fas fa-times-circle me-2"></i>Document Rejected
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-documents">
                    <i class="fas fa-inbox"></i>
                    <h3>No Documents Found</h3>
                    <p>No documents match your current filter criteria.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Reject Modal -->
    <div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="rejectModalLabel">
                        <i class="fas fa-times text-danger me-2"></i>Reject Document
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="document_id" id="rejectDocumentId">
                        <input type="hidden" name="action" value="reject">
                        
                        <div class="mb-3">
                            <label for="rejectReason" class="form-label">
                                Rejection Reason <span class="text-danger">*</span>
                            </label>
                            <textarea class="form-control" id="rejectReason" name="rejection_reason" 
                                      rows="4" placeholder="Please provide a clear reason for rejecting this document..." 
                                      required></textarea>
                            <div class="form-text">This reason will be visible to the student who submitted the document.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-times me-1"></i>
                            Reject Document
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-filter functionality
        let searchTimeout;

        // Auto-submit form when filters change
        document.querySelectorAll('.auto-filter').forEach(element => {
            element.addEventListener('change', function() {
                document.getElementById('filterForm').submit();
            });
        });

        // Auto-search with debounce
        document.getElementById('search').addEventListener('input', function() {
            const searchIndicator = document.getElementById('searchIndicator');
            searchIndicator.style.display = 'block';
            
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                document.getElementById('filterForm').submit();
            }, 500); // 500ms delay
        });

        // Sort functionality
        document.getElementById('sortToggle').addEventListener('click', function() {
            const currentOrder = this.getAttribute('data-current-order');
            const newOrder = currentOrder === 'ASC' ? 'DESC' : 'ASC';
            
            // Update hidden inputs
            document.getElementById('sort_order').value = newOrder;
            
            // Update button appearance
            this.setAttribute('data-current-order', newOrder);
            this.classList.toggle('desc', newOrder === 'DESC');
            this.classList.toggle('asc', newOrder === 'ASC');
            
            // Update text
            const sortText = document.getElementById('sortText');
            const sortColumn = document.getElementById('sort_column').value;
            
            if (newOrder === 'DESC') {
                switch(sortColumn) {
                    case 'submission_date':
                        sortText.textContent = 'Newest First';
                        break;
                    case 'title':
                    case 'group_name':
                    case 'student_name':
                        sortText.textContent = 'Z to A';
                        break;
                    default:
                        sortText.textContent = 'Descending';
                }
            } else {
                switch(sortColumn) {
                    case 'submission_date':
                        sortText.textContent = 'Oldest First';
                        break;
                    case 'title':
                    case 'group_name':
                    case 'student_name':
                        sortText.textContent = 'A to Z';
                        break;
                    default:
                        sortText.textContent = 'Ascending';
                }
            }
            
            // Submit form
            document.getElementById('filterForm').submit();
        });

        // Update sort column
        document.getElementById('sort_column').addEventListener('change', function() {
            document.getElementById('sort_by').value = this.value;
            
            // Update sort button text based on column
            const sortOrder = document.getElementById('sort_order').value;
            const sortText = document.getElementById('sortText');
            
            if (sortOrder === 'DESC') {
                switch(this.value) {
                    case 'submission_date':
                        sortText.textContent = 'Newest First';
                        break;
                    case 'title':
                    case 'group_name':
                    case 'student_name':
                        sortText.textContent = 'Z to A';
                        break;
                    default:
                        sortText.textContent = 'Descending';
                }
            } else {
                switch(this.value) {
                    case 'submission_date':
                        sortText.textContent = 'Oldest First';
                        break;
                    case 'title':
                    case 'group_name':
                    case 'student_name':
                        sortText.textContent = 'A to Z';
                        break;
                    default:
                        sortText.textContent = 'Ascending';
                }
            }
            
            document.getElementById('filterForm').submit();
        });

        // Show reject modal with document ID
        function showRejectModal(documentId) {
            document.getElementById('rejectDocumentId').value = documentId;
            const rejectModal = new bootstrap.Modal(document.getElementById('rejectModal'));
            rejectModal.show();
        }

        // Auto-hide alerts
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-20px)';
                setTimeout(() => alert.remove(), 300);
            });
        }, 5000);
    </script>
</body>
</html>
