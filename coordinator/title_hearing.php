<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/notification_handler.php');
require_once('../includes/session_tracker.php');
require_once('../includes/page_visit_tracker.php');

if (isset($_SESSION['user_id'])) {
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
    
    $visitTracker = new PageVisitTracker($conn);
    $visitTracker->markPageVisited($_SESSION['user_id'], 'title_hearing');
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

// Handle search and filter parameters
$search_query = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$sort_by = $_GET['sort_by'] ?? 'department';
$department_filter = $_GET['department'] ?? '';

// Build additional filters
$additional_filters = [];
$additional_params = [];

if (!empty($search_query)) {
    $additional_filters[] = "(rg.group_name LIKE ? OR u.full_name LIKE ?)";
    $additional_params[] = "%$search_query%";
    $additional_params[] = "%$search_query%";
}

if (!empty($status_filter)) {
    $additional_filters[] = "sts.approval_status = ?";
    $additional_params[] = $status_filter;
}

if (!empty($department_filter)) {
    $additional_filters[] = "d.id = ?";
    $additional_params[] = $department_filter;
}

$additional_filter_sql = !empty($additional_filters) ? " AND " . implode(" AND ", $additional_filters) : "";

// Handle sorting
$order_by = "ORDER BY d.name, c.course_code, sts.created_at DESC";
switch ($sort_by) {
    case 'date_asc':
        $order_by = "ORDER BY sts.created_at ASC";
        break;
    case 'date_desc':
        $order_by = "ORDER BY sts.created_at DESC";
        break;
    case 'group_name':
        $order_by = "ORDER BY rg.group_name ASC";
        break;
    case 'leader_name':
        $order_by = "ORDER BY u.full_name ASC";
        break;
    case 'status':
        $order_by = "ORDER BY sts.approval_status ASC";
        break;
    case 'department':
        $order_by = "ORDER BY d.name, c.course_code, sts.created_at DESC";
        break;
}

// Handle title approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $group_id = $_POST['group_id'];
    $action = $_POST['action'];
    $comments = trim($_POST['comments'] ?? '');
    
    try {
        $conn->beginTransaction();
        
        if ($action === 'approve') {
            $stmt = $conn->prepare("
                UPDATE student_title_submissions 
                SET approval_status = 'coordinator_approved', 
                    coordinator_comments = ?, 
                    coordinator_approval_date = NOW() 
                WHERE group_id = ?
            ");
            $stmt->execute([$comments, $group_id]);
            
            $stmt = $conn->prepare("
                UPDATE research_groups 
                SET stage = 'TITLE_APPROVED_PENDING_SCHEDULE' 
                WHERE id = ?
            ");
            $stmt->execute([$group_id]);
            
            $stmt_group = $conn->prepare("
                SELECT rg.group_name, u.full_name as student_name 
                FROM research_groups rg 
                JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
                JOIN users u ON gm.user_id = u.id   
                WHERE rg.id = ?
            ");
            $stmt_group->execute([$group_id]);
            $group_info = $stmt_group->fetch(PDO::FETCH_ASSOC);
            
            $stmt_admin = $conn->prepare("SELECT id FROM users WHERE role = 'admin'");
            $stmt_admin->execute();
            $admin_users = $stmt_admin->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($admin_users as $admin) {
                $message = "Title submissions from {$group_info['group_name']} have been endorsed by coordinator.";
                sendNotification($admin['id'], $message, 'admin', 'Title Hearing Ready for Scheduling');
            }
            
            $success_message = "Titles endorsed successfully!";
            
        } elseif ($action === 'reject') {
            $stmt = $conn->prepare("
                UPDATE student_title_submissions 
                SET approval_status = 'coordinator_rejected', 
                    coordinator_comments = ?, 
                    coordinator_approval_date = NOW() 
                WHERE group_id = ?
            ");
            $stmt->execute([$comments, $group_id]);
            
            $stmt_group = $conn->prepare("
                SELECT rg.group_name, u.id as student_id, u.full_name as student_name 
                FROM research_groups rg 
                JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
                JOIN users u ON gm.user_id = u.id 
                WHERE rg.id = ?
            ");
            $stmt_group->execute([$group_id]);
            $group_info = $stmt_group->fetch(PDO::FETCH_ASSOC);
            
            $message = "Your title submissions have been rejected by the Subject Teacher.";
            sendNotification($group_info['student_id'], $message, 'student', 'Titles Rejected');
            
            $success_message = "Titles rejected. Student has been notified.";
        }
        
        $conn->commit();
        $_SESSION['success_message'] = $success_message;
        header("Location: " . $_SERVER['PHP_SELF'] . "?" . http_build_query($_GET));
        exit;
        
    } catch (PDOException $e) {
        $conn->rollBack();
        $error_message = "Error processing titles: " . $e->getMessage();
    }
}

// MAIN QUERY: FIXED - Using course_id filter
$query = "
    SELECT 
        sts.group_id,
        rg.group_name,
        rg.stage,
        COUNT(sts.id) as title_count,
        MIN(sts.created_at) as submission_date,
        sts.approval_status,
        sts.coordinator_comments,
        sts.coordinator_approval_date,
        u.full_name as leader_name,
        c.course_name,
        c.course_code,
        c.id as course_id,
        d.id as department_id,
        d.name as department_name
    FROM student_title_submissions sts
    JOIN research_groups rg ON sts.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    JOIN departments d ON c.department_id = d.id
    WHERE sts.approval_status IN ('pending', 'coordinator_rejected')
    $course_filter
    $additional_filter_sql
    GROUP BY sts.group_id, rg.group_name, rg.stage, sts.approval_status, 
             sts.coordinator_comments, sts.coordinator_approval_date, u.full_name, 
             c.course_name, c.course_code, c.id, d.id, d.name
    $order_by
";

// Query for approved titles
$approved_query = "
    SELECT 
        sts.group_id,
        rg.group_name,
        rg.stage,
        COUNT(sts.id) as title_count,
        MIN(sts.created_at) as submission_date,
        sts.approval_status,
        sts.coordinator_comments,
        sts.coordinator_approval_date,
        u.full_name as leader_name,
        c.course_name,
        c.course_code,
        c.id as course_id,
        d.id as department_id,
        d.name as department_name
    FROM student_title_submissions sts
    JOIN research_groups rg ON sts.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    JOIN departments d ON c.department_id = d.id
    WHERE sts.approval_status = 'coordinator_approved'
    $course_filter
    GROUP BY sts.group_id, rg.group_name, rg.stage, sts.approval_status, 
             sts.coordinator_comments, sts.coordinator_approval_date, u.full_name, 
             c.course_name, c.course_code, c.id, d.id, d.name
    ORDER BY d.name, c.course_code, sts.coordinator_approval_date DESC
";

$all_params = array_merge($course_params, $additional_params);
$stmt = $conn->prepare($query);
$stmt->execute($all_params);
$title_submissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

$approved_stmt = $conn->prepare($approved_query);
$approved_stmt->execute($course_params);
$approved_submissions = $approved_stmt->fetchAll(PDO::FETCH_ASSOC);

// Organize submissions by department
$submissions_by_department = [];
foreach ($title_submissions as $submission) {
    $dept_id = $submission['department_id'];
    $course_code = $submission['course_code'];
    
    if (!isset($submissions_by_department[$dept_id])) {
        $submissions_by_department[$dept_id] = [
            'name' => $submission['department_name'],
            'courses' => []
        ];
    }
    
    if (!isset($submissions_by_department[$dept_id]['courses'][$course_code])) {
        $submissions_by_department[$dept_id]['courses'][$course_code] = [
            'name' => $submission['course_name'],
            'submissions' => []
        ];
    }
    
    $submissions_by_department[$dept_id]['courses'][$course_code]['submissions'][] = $submission;
}

// Organize approved submissions by department
$approved_by_department = [];
foreach ($approved_submissions as $submission) {
    $dept_id = $submission['department_id'];
    $course_code = $submission['course_code'];
    
    if (!isset($approved_by_department[$dept_id])) {
        $approved_by_department[$dept_id] = [
            'name' => $submission['department_name'],
            'courses' => []
        ];
    }
    
    if (!isset($approved_by_department[$dept_id]['courses'][$course_code])) {
        $approved_by_department[$dept_id]['courses'][$course_code] = [
            'name' => $submission['course_name'],
            'submissions' => []
        ];
    }
    
    $approved_by_department[$dept_id]['courses'][$course_code]['submissions'][] = $submission;
}

// Get individual titles for each group
$group_titles = [];
foreach (array_merge($title_submissions, $approved_submissions) as $submission) {
    if (!isset($group_titles[$submission['group_id']])) {
        $titles_query = "
            SELECT sts.title, sts.submission_order, sri.author_statements, 
                   sri.bibliographic_entries, sri.subject_topics
            FROM student_title_submissions sts
            LEFT JOIN student_research_info sri ON sts.group_id = sri.group_id 
                  AND sts.submission_order = sri.title_order
            WHERE sts.group_id = ?
            ORDER BY sts.submission_order ASC
        ";
        $titles_stmt = $conn->prepare($titles_query);
        $titles_stmt->execute([$submission['group_id']]);
        $group_titles[$submission['group_id']] = $titles_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Get statistics
$total_pending = 0;
$total_approved = count($approved_submissions);
$total_rejected = 0;

foreach ($title_submissions as $submission) {
    if ($submission['approval_status'] === 'pending') $total_pending++;
    elseif ($submission['approval_status'] === 'coordinator_rejected') $total_rejected++;
}

// Get department list for filter
$departments = [];
if (!empty($course_params)) {
    $dept_stmt = $conn->prepare("
        SELECT DISTINCT d.id, d.name 
        FROM departments d
        JOIN courses c ON d.id = c.department_id
        WHERE " . (is_numeric($coordinator_course_value) ? "c.id = ?" : "c.course_code = ?") . "
        ORDER BY d.name
    ");
    $dept_stmt->execute($course_params);
    $departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getStatusDisplayText($status) {
    switch ($status) {
        case 'coordinator_approved':
            return 'ENDORSED by Coordinator';
        case 'coordinator_rejected':
            return 'REJECTED';
        case 'pending':
            return 'PENDING';
        default:
            return strtoupper(str_replace('_', ' ', $status));
    }
}

function getStatusBadgeClass($status) {
    switch ($status) {
        case 'coordinator_approved':
            return 'status-endorsed';
        case 'coordinator_rejected':
            return 'status-rejected';
        case 'pending':
            return 'status-pending';
        default:
            return 'status-pending';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Title Hearing - Subject Teacher Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1E40AF;
            --light-blue: #1E40AF;
            --primary-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --border-color: #e2e8f0;
            --text-dark: #1f2937;
            --text-muted: #6b7280;
            --success-green: #10b981;
            --endorsed-color: #059669;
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
        .back-to-dashboard {
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1000;
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            color: var(--pure-white);
            padding: 12px 20px;
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            box-shadow: var(--shadow-medium);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-to-dashboard:hover {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-large);
        }

        /* Main Container */
        .container-fluid {
            padding: 80px 20px 20px;
        }

        .main-content {
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            color: var(--pure-white);
            padding: 30px;
            border-radius: 20px;
            margin-bottom: 30px;
            box-shadow: var(--shadow-medium);
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .page-subtitle {
            font-size: 1.1rem;
            margin: 10px 0 0;
            opacity: 0.9;
        }

        /* Statistics Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 25px;
            box-shadow: var(--shadow-light);
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-medium);
        }

        .stat-card.pending {
            border-left: 5px solid var(--primary-yellow);
        }

        .stat-card.endorsed {
            border-left: 5px solid var(--endorsed-color);
        }

        .stat-card.rejected {
            border-left: 5px solid #ef4444;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stat-label {
            color: var(--text-muted);
            font-weight: 500;
        }

        .stat-icon {
            float: right;
            font-size: 2rem;
            opacity: 0.3;
        }

        /* Search and Filter Section */
        .search-filter-section {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: var(--shadow-light);
            border: 1px solid var(--border-color);
        }

        .search-filter-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            color: var(--primary-blue);
        }

        .search-filter-header h5 {
            margin: 0;
            font-weight: 600;
        }

        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 8px;
            font-size: 0.9rem;
        }

        .search-input, .filter-select, .date-input {
            padding: 12px 15px;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            background: var(--pure-white);
        }

        .search-input:focus, .filter-select:focus, .date-input:focus {
            outline: none;
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
        }

        .filter-buttons {
            display: flex;
            gap: 10px;
        }

        .btn-filter, .btn-clear {
            padding: 12px 20px;
            border-radius: 10px;
            font-weight: 600;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
        }

        .btn-filter {
            background: var(--primary-blue);
            color: var(--pure-white);
        }

        .btn-filter:hover {
            background: var(--light-blue);
            color: var(--pure-white);
        }

        .btn-clear {
            background: #6b7280;
            color: var(--pure-white);
        }

        .btn-clear:hover {
            background: #4b5563;
            color: var(--pure-white);
        }

        /* Results Header */
        .results-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 20px;
            padding: 15px 20px;
            background: var(--pure-white);
            border-radius: 10px;
            box-shadow: var(--shadow-light);
        }

        .results-count {
            font-weight: 600;
            color: var(--text-dark);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: var(--pure-white);
            border-radius: 15px;
            box-shadow: var(--shadow-light);
        }

        .empty-state i {
            color: var(--text-muted);
            margin-bottom: 20px;
        }

        /* Title Cards */
        .title-card {
            background: var(--pure-white);
            border-radius: 15px;
            margin-bottom: 25px;
            box-shadow: var(--shadow-light);
            border: 1px solid var(--border-color);
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .title-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-medium);
        }

        .title-card.approved-card {
            border-color: var(--endorsed-color);
        }

        .title-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            color: var(--pure-white);
            padding: 20px;
        }

        .title-header h5 {
            margin: 0;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .group-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 10px;
            font-size: 0.9rem;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 5px;
            opacity: 0.9;
        }

        .status-badges {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 8px;
        }

        .status-badge {
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .status-badge.status-pending {
            background: var(--primary-yellow);
            color: var(--text-dark);
        }

        .status-badge.status-approved, .status-badge.approved {
            background: var(--endorsed-color);
            color: var(--pure-white);
        }

        .status-badge.status-rejected {
            background: #ef4444;
            color: var(--pure-white);
        }

        .title-count-badge {
            background: rgba(255, 255, 255, 0.2);
            color: var(--pure-white);
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .title-body {
            padding: 25px;
        }

        /* Individual Title Cards */
        .titles-grid {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .individual-title-card {
            border: 2px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .individual-title-card:hover {
            box-shadow: 0 8px 25px rgba(30, 64, 175, 0.15);
            border-color: var(--primary-blue);
        }

        .title-card-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            padding: 15px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .title-card-header:hover {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
        }

        .title-main-info {
            display: flex;
            align-items: center;
            gap: 15px;
            flex: 1;
        }

        .title-number-badge {
            background: var(--primary-yellow);
            color: var(--primary-blue);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.1rem;
            box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
            flex-shrink: 0;
        }

        .title-text {
            flex: 1;
        }

        .title-heading {
            color: var(--pure-white);
            margin: 0;
            font-size: 1rem;
            font-weight: 600;
            line-height: 1.4;
        }

        .dropdown-toggle {
            background: rgba(255, 255, 255, 0.2);
            border: 2px solid rgba(255, 255, 255, 0.3);
            color: var(--pure-white);
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .dropdown-toggle:hover {
            background: rgba(255, 255, 255, 0.3);
            border-color: rgba(255, 255, 255, 0.5);
        }

        .dropdown-toggle i {
            transition: transform 0.3s ease;
        }

        .dropdown-toggle.collapsed i {
            transform: rotate(-90deg);
        }

        .research-information {
            background: linear-gradient(135deg, var(--light-gray) 0%, var(--pure-white) 100%);
            border-top: 1px solid var(--border-color);
        }

        .research-content {
            padding: 20px;
        }

        .research-header {
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--primary-blue);
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border-color);
        }

        .research-header i {
            color: var(--primary-yellow);
        }

        .research-fields {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .research-field {
            background: var(--pure-white);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .research-field:hover {
            border-color: var(--primary-blue);
            box-shadow: 0 4px 15px rgba(30, 64, 175, 0.1);
        }

        .field-header {
            background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
            padding: 10px 15px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid var(--border-color);
        }

        .field-icon {
            background: var(--primary-blue);
            color: var(--pure-white);
            width: 28px;
            height: 28px;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
        }

        .field-title {
            font-weight: 600;
            color: var(--primary-blue);
            font-size: 0.9rem;
        }

        .field-content {
            padding: 15px;
            color: var(--text-dark);
            line-height: 1.6;
            font-size: 0.9rem;
            background: var(--pure-white);
        }

        .no-research-info {
            padding: 20px;
            text-align: center;
            color: var(--text-muted);
            font-style: italic;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-top: 1px solid var(--border-color);
        }

        .no-research-info i {
            color: var(--primary-yellow);
            font-size: 1.1rem;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 15px;
            margin-top: 20px;
        }

        .btn-approve, .btn-reject {
            padding: 12px 25px;
            border-radius: 10px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-approve {
            background: var(--success-green);
            color: var(--pure-white);
        }

        .btn-approve:hover {
            background: var(--endorsed-color);
            transform: translateY(-2px);
        }

        .btn-reject {
            background: #ef4444;
            color: var(--pure-white);
        }

        .btn-reject:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        /* Titles List for Approved Section */
        .titles-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .title-item {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            padding: 15px;
            background: var(--light-gray);
            border-radius: 10px;
            border: 1px solid var(--border-color);
        }

        .title-number .number-badge {
            background: var(--primary-blue);
            color: var(--pure-white);
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.9rem;
        }

        .title-content {
            flex: 1;
        }

        .title-text {
            margin: 0;
            font-weight: 600;
            color: var(--text-dark);
            line-height: 1.4;
        }

        .research-info-container {
            background: var(--pure-white);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 15px;
            margin-top: 10px;
        }

        /* Section Headers */
        .section-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--border-color);
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .filter-row {
                grid-template-columns: 1fr;
                gap: 20px;
            }

            .filter-buttons {
                justify-content: center;
            }
        }

        @media (max-width: 768px) {
            .container-fluid {
                padding: 80px 10px 20px;
            }

            .page-title {
                font-size: 2rem;
            }

            .stats-container {
                grid-template-columns: 1fr;
            }

            .group-meta {
                flex-direction: column;
                gap: 8px;
            }

            .status-badges {
                align-items: flex-start;
            }

            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>

<body>
    <a href="dashboard.php" class="back-to-dashboard">
        <i class="fas fa-arrow-left"></i>
        Back to Dashboard
    </a>

    <div class="container-fluid">
        <div class="main-content">
            <div class="page-header">
                <h1 class="page-title">
                    <i class="fas fa-gavel"></i>
                    Title Hearing Management
                </h1>
                <p class="page-subtitle">
                    Review and endorse research title submissions for <?php echo count($title_submissions); ?> Student<?php echo count($title_submissions) !== 1 ? 's' : ''; ?>
                </p>
                <p class="page-subtitle">
                    <strong>Subject Teacher:</strong> <?php echo htmlspecialchars($coordinator_name); ?>
                </p>
                <span class="coordinator-info">
                    <i class="fas fa-graduation-cap"></i>
                    Assigned Course: <?php echo htmlspecialchars($course_display_name); ?>
                </span>
            </div>

            <div class="stats-container">
                <div class="stat-card pending">
                    <i class="fas fa-clock stat-icon"></i>
                    <div class="stat-number"><?php echo $total_pending; ?></div>
                    <div class="stat-label">Pending Review</div>
                </div>
                <div class="stat-card endorsed">
                    <i class="fas fa-check-circle stat-icon"></i>
                    <div class="stat-number"><?php echo $total_approved; ?></div>
                    <div class="stat-label">Endorsed by Subject Teacher</div>
                </div>
                <div class="stat-card rejected">
                    <i class="fas fa-times-circle stat-icon"></i>
                    <div class="stat-number"><?php echo $total_rejected; ?></div>
                    <div class="stat-label">Rejected</div>
                </div>
            </div>


            <!-- Search and Filter Section -->
            <div class="search-filter-section">
                <div class="search-filter-header">
                    <i class="fas fa-search"></i>
                    <h5>Search & Filter Submissions</h5>
                </div>
                
                <form method="GET" action="" id="filterForm">
                    <div class="filter-row">
                        <div class="filter-group">
                            <label class="filter-label">Search by Group or Leader Name</label>
                            <input type="text" name="search" class="search-input" placeholder="Enter group name or leader name..." value="<?php echo htmlspecialchars($search_query); ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label class="filter-label">Status</label>
                            <select name="status" class="filter-select" id="statusFilter">
                                <option value="">All Status</option>
                                <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="coordinator_approved" <?php echo $status_filter === 'coordinator_approved' ? 'selected' : ''; ?>>Endorsed</option>
                                <option value="coordinator_rejected" <?php echo $status_filter === 'coordinator_rejected' ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label class="filter-label">Sort By</label>
                            <select name="sort_by" class="filter-select" id="sortByFilter">
                                <option value="date_desc" <?php echo $sort_by === 'date_desc' ? 'selected' : ''; ?>>Latest First</option>
                                <option value="date_asc" <?php echo $sort_by === 'date_asc' ? 'selected' : ''; ?>>Oldest First</option>
                                <option value="group_name" <?php echo $sort_by === 'group_name' ? 'selected' : ''; ?>>Group Name</option>
                                <option value="leader_name" <?php echo $sort_by === 'leader_name' ? 'selected' : ''; ?>>Leader Name</option>
                                <option value="status" <?php echo $sort_by === 'status' ? 'selected' : ''; ?>>Status</option>
                            </select>
                        </div>
                        
                        <div class="filter-buttons">
                            <a href="title_hearing.php" class="btn-clear">
                                <i class="fas fa-times"></i>
                                Clear
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Results Header -->
            <div class="results-header">
                <div class="results-count">
                    Showing <strong><?php echo count($title_submissions); ?></strong> submission(s)
                    <?php if (!empty($search_query) || !empty($status_filter) || !empty($date_from) || !empty($date_to)): ?>
                        with applied filters
                    <?php endif; ?>
                </div>
            </div>

            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success_message']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['success_message']); ?>
            <?php endif; ?>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (empty($title_submissions)): ?>
                <div class="empty-state">
                    <i class="fas fa-clipboard-list fa-5x"></i>
                    <h4 class="text-primary mb-3">No Title Submissions Found</h4>
                    <p class="text-muted">
                        <?php if (!empty($search_query) || !empty($status_filter) || !empty($date_from) || !empty($date_to)): ?>
                            No submissions match your current filters. Try adjusting your search criteria.
                        <?php else: ?>
                            There are currently no title submissions pending your review.
                        <?php endif; ?>
                    </p>
                </div>
            <?php else: ?>
                <?php foreach ($title_submissions as $submission): ?>
                    <div class="title-card">
                        <div class="title-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="mb-1 fw-bold"><?php echo htmlspecialchars($submission['group_name']); ?></h5>
                                    <small><i class="fas fa-user-graduate"></i> Leader: <?php echo htmlspecialchars($submission['leader_name']); ?></small>
                                </div>
                                <div class="text-end">
                                    <span class="status-badge status-<?php echo $submission['approval_status'] === 'pending' ? 'pending' : ($submission['approval_status'] === 'coordinator_approved' ? 'approved' : 'rejected'); ?>">
                                        <?php echo getStatusDisplayText($submission['approval_status']); ?>
                                    </span>
                                    <br>
                                    <small><i class="fas fa-graduation-cap"></i> Course: <?php echo htmlspecialchars($submission['course_code']); ?></small>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card-body p-4">
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <div class="d-flex align-items-center">
                                        <i class="fas fa-calendar-plus text-primary me-2"></i>
                                        <strong>Submission Date:</strong> 
                                        <span class="ms-2"><?php echo date('M j, Y g:i A', strtotime($submission['submission_date'])); ?></span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="d-flex align-items-center">
                                        <i class="fas fa-list-ol text-primary me-2"></i>
                                        <strong>Total Titles:</strong> 
                                        <span class="ms-2 badge bg-primary"><?php echo $submission['title_count']; ?></span>
                                    </div>
                                </div>
                            </div>

                            <?php if (isset($group_titles[$submission['group_id']])): ?>
                                <h6 class="mb-4 text-primary fw-bold section-header">
                                    <i class="fas fa-list-alt"></i> Research Title Submissions
                                    <span class="title-count-badge"><?php echo count($group_titles[$submission['group_id']]); ?> Titles</span>
                                </h6>
                                
                                <div class="titles-grid">
                                    <?php foreach ($group_titles[$submission['group_id']] as $index => $title): ?>
                                        <div class="individual-title-card">
                                            <div class="title-card-header" data-bs-toggle="collapse" data-bs-target="#research-info-<?php echo $submission['group_id']; ?>-<?php echo $index; ?>" aria-expanded="false">
                                                <div class="title-main-info">
                                                    <div class="title-number-badge">
                                                        <span class="title-number"><?php echo $index + 1; ?></span>
                                                    </div>
                                                    <div class="title-text">
                                                        <h6 class="title-heading"><?php echo htmlspecialchars($title['title']); ?></h6>
                                                    </div>
                                                </div>
                                                <div class="dropdown-toggle collapsed">
                                                    <span>Research Info</span>
                                                    <i class="fas fa-chevron-down"></i>
                                                </div>
                                            </div>
                                            
                                            <div class="collapse" id="research-info-<?php echo $submission['group_id']; ?>-<?php echo $index; ?>">
                                                <?php if (!empty($title['author_statements']) || !empty($title['bibliographic_entries']) || !empty($title['subject_topics'])): ?>
                                                    <div class="research-information">
                                                        <div class="research-content">
                                                            <div class="research-header">
                                                                <i class="fas fa-microscope"></i>
                                                                <span>Research Details</span>
                                                            </div>
                                                            
                                                            <div class="research-fields">
                                                                <?php if (!empty($title['author_statements'])): ?>
                                                                    <div class="research-field">
                                                                        <div class="field-header">
                                                                            <div class="field-icon">
                                                                                <i class="fas fa-quote-left"></i>
                                                                            </div>
                                                                            <div class="field-title">Author Statements</div>
                                                                        </div>
                                                                        <div class="field-content">
                                                                            <?php echo nl2br(htmlspecialchars($title['author_statements'])); ?>
                                                                        </div>
                                                                    </div>
                                                                <?php endif; ?>
                                                                
                                                                <?php if (!empty($title['bibliographic_entries'])): ?>
                                                                    <div class="research-field">
                                                                        <div class="field-header">
                                                                            <div class="field-icon">
                                                                                <i class="fas fa-book-open"></i>
                                                                            </div>
                                                                            <div class="field-title">Bibliographic Entries</div>
                                                                        </div>
                                                                        <div class="field-content">
                                                                            <?php echo nl2br(htmlspecialchars($title['bibliographic_entries'])); ?>
                                                                        </div>
                                                                    </div>
                                                                <?php endif; ?>
                                                                
                                                                <?php if (!empty($title['subject_topics'])): ?>
                                                                    <div class="research-field">
                                                                        <div class="field-header">
                                                                            <div class="field-icon">
                                                                                <i class="fas fa-tags"></i>
                                                                            </div>
                                                                            <div class="field-title">Subject Topics</div>
                                                                        </div>
                                                                        <div class="field-content">
                                                                            <?php echo nl2br(htmlspecialchars($title['subject_topics'])); ?>
                                                                        </div>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="no-research-info">
                                                        <i class="fas fa-info-circle"></i>
                                                        <span>No additional research information provided</span>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($submission['approval_status'] === 'pending'): ?>
                                <div class="mt-4">
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="group_id" value="<?php echo $submission['group_id']; ?>">
                                        <div class="mb-4">
                                            
                                        </div>
                                        <div class="action-buttons d-flex">
                                            <button type="submit" name="action" value="approve" class="btn btn-approve">
                                                <i class="fas fa-check"></i> Endorse Titles
                                            </button>
                                            <button type="submit" name="action" value="reject" class="btn btn-reject">
                                                <i class="fas fa-times"></i> Reject Titles
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            <?php else: ?>
                                <div class="mt-3">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle"></i>
                                        <strong>Status:</strong> <?php echo getStatusDisplayText($submission['approval_status']); ?>
                                        <?php if ($submission['coordinator_approval_date']): ?>
                                            on <?php echo date('M j, Y g:i A', strtotime($submission['coordinator_approval_date'])); ?>
                                        <?php endif; ?>
                                        <?php if ($submission['coordinator_comments']): ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Endorsed Titles History Section -->
    <div class="container-fluid">
        <div class="main-content">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3 class="text-primary">
                    <i class="fas fa-history"></i> Endorsed Titles History
                </h3>
                <button class="btn btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#endorsedTitlesSection" aria-expanded="false" aria-controls="endorsedTitlesSection">
                    <i class="fas fa-eye"></i> View Endorsed Titles
                </button>
            </div>

            <div class="collapse" id="endorsedTitlesSection">
                <div class="search-filter-section">
                    <div class="search-filter-header">
                        <i class="fas fa-check-circle"></i>
                        <h5>Endorsed Titles Backlog</h5>
                    </div>
                    
                    <div class="results-header">
                        <div class="results-count">
                            Showing <strong><?php echo count($approved_submissions); ?></strong> endorsed submission(s)
                        </div>
                    </div>

                    <?php if (empty($approved_submissions)): ?>
                        <div class="empty-state">
                            <i class="fas fa-clipboard-check fa-5x"></i>
                            <h4 class="text-success mb-3">No Endorsed Titles Yet</h4>
                            <p class="text-muted">
                                Endorsed titles will appear here for your reference.
                            </p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($approved_submissions as $approved): ?>
                            <div class="title-card approved-card">
                                <div class="title-header" style="background: linear-gradient(135deg, var(--endorsed-color) 0%, #047857 100%);">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h5 class="mb-1">
                                                <i class="fas fa-users"></i> <?php echo htmlspecialchars($approved['group_name']); ?>
                                            </h5>
                                            <div class="group-meta">
                                                <span class="meta-item">
                                                    <i class="fas fa-user-graduate"></i>
                                                    Leader: <?php echo htmlspecialchars($approved['leader_name']); ?>
                                                </span>
                                                <span class="meta-item">
                                                    <i class="fas fa-graduation-cap"></i>
                                                    <?php echo htmlspecialchars($approved['course_name']); ?>
                                                </span>
                                                <span class="meta-item">
                                                    <i class="fas fa-calendar-alt"></i>
                                                    Endorsed: <?php echo date('M j, Y', strtotime($approved['coordinator_approval_date'])); ?>
                                                </span>
                                            </div>
                                        </div>
                                        <div class="status-badges">
                                            <span class="status-badge approved">
                                                <i class="fas fa-check-circle"></i> ENDORSED by Subject Teacher
                                            </span>
                                            <span class="title-count-badge">
                                                <?php echo $approved['title_count']; ?> Title<?php echo $approved['title_count'] > 1 ? 's' : ''; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <div class="title-body">
                                    <!-- Show endorsed titles -->
                                    <?php 
                                    $approved_titles_query = "
                        SELECT sts.title, sts.submission_order, sri.author_statements, sri.bibliographic_entries, sri.subject_topics
                        FROM student_title_submissions sts
                        LEFT JOIN student_research_info sri ON sts.group_id = sri.group_id AND sts.submission_order = sri.title_order
                        WHERE sts.group_id = ? AND sts.approval_status = 'coordinator_approved'
                        ORDER BY sts.submission_order
                    ";
                                    $approved_titles_stmt = $conn->prepare($approved_titles_query);
                                    $approved_titles_stmt->execute([$approved['group_id']]);
                                    $approved_titles = $approved_titles_stmt->fetchAll(PDO::FETCH_ASSOC);
                                    ?>

                                    <?php if (!empty($approved_titles)): ?>
                                        <div class="titles-list">
                                            <?php foreach ($approved_titles as $index => $title): ?>
                                                <div class="title-item">
                                                    <div class="title-number">
                                                        <span class="number-badge"><?php echo $index + 1; ?></span>
                                                    </div>
                                                    <div class="title-content">
                                                        <h6 class="title-text"><?php echo htmlspecialchars($title['title']); ?></h6>
                                                        
                                                        <?php if (!empty($title['author_statements']) || !empty($title['bibliographic_entries']) || !empty($title['subject_topics'])): ?>
                                                            <button class="btn btn-sm btn-outline-info mt-2" type="button" data-bs-toggle="collapse" data-bs-target="#endorsedResearchInfo<?php echo $approved['group_id']; ?>_<?php echo $index; ?>" aria-expanded="false">
                                                                <i class="fas fa-info-circle"></i> Research Details
                                                            </button>
                                                            
                                                            <div class="collapse mt-3" id="endorsedResearchInfo<?php echo $approved['group_id']; ?>_<?php echo $index; ?>">
                                                                <div class="research-info-container">
                                                                    <?php if (!empty($title['author_statements'])): ?>
                                                                        <div class="research-field">
                                                                            <div class="field-header">
                                                                                <div class="field-icon">
                                                                                    <i class="fas fa-pen-fancy"></i>
                                                                                </div>
                                                                                <div class="field-title">Author Statements</div>
                                                                            </div>
                                                                            <div class="field-content">
                                                                                <?php echo nl2br(htmlspecialchars($title['author_statements'])); ?>
                                                                            </div>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                    
                                                                    <?php if (!empty($title['bibliographic_entries'])): ?>
                                                                        <div class="research-field">
                                                                            <div class="field-header">
                                                                                <div class="field-icon">
                                                                                    <i class="fas fa-book-open"></i>
                                                                                </div>
                                                                                <div class="field-title">Bibliographic Entries</div>
                                                                            </div>
                                                                            <div class="field-content">
                                                                                <?php echo nl2br(htmlspecialchars($title['bibliographic_entries'])); ?>
                                                                            </div>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                    
                                                                    <?php if (!empty($title['subject_topics'])): ?>
                                                                        <div class="research-field">
                                                                            <div class="field-header">
                                                                                <div class="field-icon">
                                                                                    <i class="fas fa-tags"></i>
                                                                                </div>
                                                                                <div class="field-title">Subject Topics</div>
                                                                            </div>
                                                                            <div class="field-content">
                                                                                <?php echo nl2br(htmlspecialchars($title['subject_topics'])); ?>
                                                                            </div>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Show endorsement details -->
                                    <div class="mt-3">
                                        <div class="alert alert-success">
                                            <i class="fas fa-check-circle"></i>
                                            <strong>Status:</strong> Endorsed by Subject Teacher
                                            on <?php echo date('M j, Y g:i A', strtotime($approved['coordinator_approval_date'])); ?>
                                            <?php if ($approved['coordinator_comments']): ?>
                                                <br><strong>Comments:</strong> <?php echo htmlspecialchars($approved['coordinator_comments']); ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Confirmation for actions
        document.querySelectorAll('button[name="action"]').forEach(button => {
            button.addEventListener('click', function(e) {
                const action = this.value;
                const groupName = this.closest('.title-card').querySelector('h5').textContent;
                const commentsField = this.closest('form').querySelector('textarea[name="comments"]');
                const comments = commentsField ? commentsField.value.trim() : '';
                
                let message;
                if (action === 'approve') {
                    message = `Are you sure you want to endorse the titles for ${groupName}?`;
                    if (comments) {
                        message += `\n\nYour comments: "${comments}"`;
                    }
                } else {
                    if (!comments) {
                        alert('Please provide comments when rejecting titles.');
                        commentsField.focus();
                        e.preventDefault();
                        return;
                    }
                    message = `Are you sure you want to reject the titles for ${groupName}?\n\nYour comments: "${comments}"`;
                }
                
                if (!confirm(message)) {
                    e.preventDefault();
                }
            });
        });

        // Handle dropdown toggle animation
        document.querySelectorAll('[data-bs-toggle="collapse"]').forEach(toggle => {
            toggle.addEventListener('click', function() {
                const icon = this.querySelector('i');
                if (icon) {
                    icon.classList.toggle('fa-chevron-down');
                    icon.classList.toggle('fa-chevron-up');
                }
            });
        });

        // Auto-hide alerts after 5 seconds
        document.querySelectorAll('.alert').forEach(alert => {
            setTimeout(() => {
                if (alert.classList.contains('show')) {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                }
            }, 5000);
        });

        // Auto-submit form when dropdown values change
        document.getElementById('statusFilter').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });
        
        document.getElementById('sortByFilter').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });
        
        // Auto-submit form when search input changes (with debounce)
        let searchTimeout;
        document.querySelector('input[name="search"]').addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                document.getElementById('filterForm').submit();
            }, 500); // 500ms delay to avoid too many requests while typing
        });

        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });
    </script>
</body>
</html>