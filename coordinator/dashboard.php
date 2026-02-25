<?php
session_start();

// Enhanced security check
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

// Generate CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

try {
    require_once('../db/database.php');
    require_once('../includes/session_tracker.php');
    require_once('../includes/coordinator_groups.php'); // Add shared groups helper
    require_once('../includes/page_visit_tracker.php'); // Add this line
} catch (Exception $e) {
    error_log("Dashboard include error: " . $e->getMessage());
    die("System error. Please contact administrator.");
}

// Update user activity with error handling
if (isset($_SESSION['user_id'])) {
    try {
        $tracker = new SessionTracker($conn);
        $tracker->updateActivity($_SESSION['user_id']);
    } catch (Exception $e) {
        error_log("Session tracker error: " . $e->getMessage());
    }
}

// ... existing code ...

// Get current coordinator's information with enhanced error handling
try {
    $stmt = $conn->prepare("
        SELECT u.full_name, u.profile_picture,
        CASE 
            WHEN u.coordinator_course REGEXP '^[0-9]+$' THEN c.course_code
            ELSE u.coordinator_course
        END AS coordinator_course 
        FROM users u 
        LEFT JOIN courses c ON u.coordinator_course = c.id 
        WHERE u.id = ? AND u.role = 'coordinator'
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $coordinator_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$coordinator_data) {
        // If no coordinator data found, still try to get basic user info
        $stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $basic_data = $stmt->fetch(PDO::FETCH_ASSOC);
        $coordinator_name = $basic_data['full_name'] ?? 'Coordinator';
        $coordinator_course = null;
        $coordinator_profile_picture = null;
    } else {
        $coordinator_course = $coordinator_data['coordinator_course'] ?? null;
        $coordinator_name = $coordinator_data['full_name'] ?? 'Coordinator';
        $coordinator_profile_picture = $coordinator_data['profile_picture'] ?? null;
    }
    
} catch (Exception $e) {
    error_log("Coordinator data error: " . $e->getMessage());
    // Even on error, try to get the user's name
    try {
        $stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $basic_data = $stmt->fetch(PDO::FETCH_ASSOC);
        $coordinator_name = $basic_data['full_name'] ?? 'Coordinator';
    } catch (Exception $e2) {
        $coordinator_name = 'Coordinator';
    }
    $coordinator_course = null;
    $coordinator_profile_picture = null;
}

// Enhanced course-specific information mapping
$course_info = [
    'Basic Ed' => [
        'full_name' => 'Basic Education',
        'icon' => 'fas fa-chalkboard-teacher',
        'color' => '#1E40AF',
        'description' => 'Managing Basic Education research and academic programs'
    ],
    'BPED' => [
        'full_name' => 'Bachelor of Physical Education',
        'icon' => 'fas fa-running',
        'color' => '#1E40AF',
        'description' => 'Overseeing Physical Education research and development'
    ],
    'Psych' => [
        'full_name' => 'Bachelor of Psychology',
        'icon' => 'fas fa-brain',
        'color' => '#1E40AF',
        'description' => 'Managing Psychology research and behavioral studies'
    ],
        [
        'full_name' => 'Bachelor of Science in Marine Transportation',
        'icon' => 'fas fa-ship',
        'color' => '#1E40AF',
        'description' => 'Overseeing Marine Transportation research and development'
    ],
    'BSMarE' => [
        'full_name' => 'Bachelor of Science in Marine Engineering',
        'icon' => 'fas fa-cogs',
        'color' => '#1E40AF',
        'description' => 'Managing Marine Engineering research and technology'
    ],
    'CBTM' => [
        'full_name' => 'Bachelor of Business and Tourism Management',
        'icon' => 'fas fa-briefcase',
        'color' => '#1E40AF',
        'description' => 'Overseeing Business and Tourism Management research'
    ],
    'CJE' => [
        'full_name' => 'Criminal Justice Education',
        'icon' => 'fas fa-balance-scale',
        'color' => '#1E40AF',
        'description' => 'Managing Criminal Justice Education research and studies'
    ],
    'BSIS' => [
        'full_name' => 'Bachelor of Science in Information Systems',
        'icon' => 'fas fa-laptop-code',
        'color' => '#1E40AF',
        'description' => 'Managing Information Systems research and development'
    ],
    'BLIS' => [
        'full_name' => 'Bachelor of Library and Information Science',
        'icon' => 'fas fa-book',
        'color' => '#1E40AF',
        'description' => 'Managing Library and Information Science research'
    ]
];

$current_course_info = $course_info[$coordinator_course] ?? [
    'full_name' => 'Course Management',
    'icon' => 'fas fa-graduation-cap',
    'color' => '#1E40AF',
    'description' => 'Managing academic research and programs'
];

// Initialize coordinator groups helper
$groupsHelper = new CoordinatorGroups($conn);

// Initialize page visit tracker
$visitTracker = new PageVisitTracker($conn);

// Enhanced course mapping with validation - use shared mapping
$course_mapping = $groupsHelper->getCourseMapping();
$course_codes = $course_mapping[$coordinator_course] ?? [];
$course_filter = "";
$course_params = [];

if (!empty($course_codes)) {
    $placeholders = str_repeat('?,', count($course_codes) - 1) . '?';
    $course_filter = " AND c.course_code IN ($placeholders)";
    $course_params = $course_codes;
}

// Initialize arrays for error handling
$pending_documents = [];
$pending_assessments = [];
$pending_endorsements = [];
$pending_title_hearings = [];
$stats = ['pending_documents' => 0, 'pending_assessments' => 0, 'pending_endorsements' => 0, 'pending_title_hearings' => 0];

// ... existing database queries code ...

// Get pending title hearings for coordinator's course
try {
    $title_hearing_query = "
        SELECT 
            sts.group_id,
            rg.group_name,
            COUNT(sts.id) as title_count,
            MIN(sts.created_at) as submission_date,
            sts.approval_status,
            u.full_name as leader_name,
            c.course_name,
            c.course_code
        FROM student_title_submissions sts
        JOIN research_groups rg ON sts.group_id = rg.id
        JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
        JOIN users u ON gm.user_id = u.id
        JOIN courses c ON u.course_id = c.id
        WHERE sts.approval_status = 'pending'
        $course_filter
        GROUP BY sts.group_id, rg.group_name, sts.approval_status, u.full_name, c.course_name, c.course_code
        ORDER BY sts.created_at ASC
    ";
    
    $stmt = $conn->prepare($title_hearing_query);
    $stmt->execute($course_params);
    $pending_title_hearings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stats['pending_title_hearings'] = count($pending_title_hearings);
} catch (Exception $e) {
    error_log("Title hearing query error: " . $e->getMessage());
    $pending_title_hearings = [];
}

// Get document statistics for coordinator's course
try {
    // Get total regular documents (excluding scanned documents)
    $documents_query = "
        SELECT COUNT(*) as total_documents,
               SUM(CASE WHEN d.status = 'pending' THEN 1 ELSE 0 END) as pending_documents
        FROM documents d
        JOIN research_groups rg ON d.group_id = rg.id
        JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
        JOIN users u ON gm.user_id = u.id
        JOIN courses c ON u.course_id = c.id
        WHERE (d.submission_type != 'scanned' OR d.submission_type IS NULL)
        $course_filter
    ";
    
    $stmt = $conn->prepare($documents_query);
    $stmt->execute($course_params);
    $document_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get total scanned documents
    $scanned_documents_query = "
        SELECT COUNT(*) as total_scanned_documents,
               SUM(CASE WHEN d.status IN ('pending_advisor_review', 'pending_coordinator_review') THEN 1 ELSE 0 END) as pending_scanned_documents
        FROM documents d
        JOIN research_groups rg ON d.group_id = rg.id
        JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
        JOIN users u ON gm.user_id = u.id
        JOIN courses c ON u.course_id = c.id
        WHERE d.submission_type = 'scanned'
        $course_filter
    ";
    
    $stmt = $conn->prepare($scanned_documents_query);
    $stmt->execute($course_params);
    $scanned_document_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log("Document statistics query error: " . $e->getMessage());
    $document_stats = ['total_documents' => 0, 'pending_documents' => 0];
    $scanned_document_stats = ['total_scanned_documents' => 0, 'pending_scanned_documents' => 0];
}

// Get assigned groups using shared helper - THIS ENSURES CONSISTENCY
try {
    $assigned_groups = $groupsHelper->getCoordinatorGroupsWithMembers(
        $_SESSION['user_id'], 
        $coordinator_course, 
        true // Include research_title for dashboard
    );
    
} catch (Exception $e) {
    error_log("Assigned groups query error: " . $e->getMessage());
    $assigned_groups = [];
}

// Calculate statistics with unviewed counts
$stats = [
    'pending_documents' => $visitTracker->getUnviewedCount(
        $_SESSION['user_id'], 
        'documents', 
        "SELECT COUNT(*) as count FROM documents d
         JOIN research_groups rg ON d.group_id = rg.id
         JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
         JOIN users u ON gm.user_id = u.id
         JOIN courses c ON u.course_id = c.id
         WHERE (d.submission_type != 'scanned' OR d.submission_type IS NULL)
         $course_filter",
        $course_params
    ),
    'total_documents' => $document_stats['total_documents'] ?? 0,
    'pending_endorsements' => $visitTracker->getUnviewedCount(
        $_SESSION['user_id'], 
        'scanned_documents', 
        "SELECT COUNT(*) as count FROM documents d
         JOIN research_groups rg ON d.group_id = rg.id
         JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
         JOIN users u ON gm.user_id = u.id
         JOIN courses c ON u.course_id = c.id
         WHERE d.submission_type = 'scanned'
         $course_filter",
        $course_params
    ),
    'total_scanned_documents' => $scanned_document_stats['total_scanned_documents'] ?? 0,
    'pending_assessments' => count($pending_assessments),
    'pending_title_hearings' => count($pending_title_hearings),
    'assigned_groups' => count($assigned_groups)
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo $_SESSION['csrf_token']; ?>">
    <title><?php echo htmlspecialchars($current_course_info['full_name']); ?> - Subject Teacher Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --royal-blue: #1E40AF;
            --bright-yellow: #FBBF24;
            --crisp-white: #FFFFFF;
            --light-gray: #F8FAFC;
            --border-gray: #E5E7EB;
            --text-dark: #111827;
            --text-gray: #6B7280;
            --shadow-light: 0 1px 3px rgba(0, 0, 0, 0.1);
            --shadow-medium: 0 4px 6px rgba(0, 0, 0, 0.1);
            --shadow-large: 0 10px 15px rgba(0, 0, 0, 0.1);
            --transition-smooth: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background: var(--light-gray);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--text-dark);
            line-height: 1.6;
        }

        /* Enhanced Sidebar Design with Improved Scrollbar */
        .sidebar {
            background: var(--crisp-white);
            border-right: 1px solid var(--border-gray);
            min-height: 100vh;
            max-height: 100vh;
            position: fixed;
            width: 280px;
            left: 0;
            top: 0;
            box-shadow: var(--shadow-medium);
            overflow-y: auto;
            overflow-x: hidden;
            z-index: 1000;
            transition: var(--transition-smooth);
            scrollbar-width: thin;
            scrollbar-color: var(--bright-yellow) var(--light-gray);
        }

        /* Enhanced Webkit Scrollbar Styling */
        .sidebar::-webkit-scrollbar {
            width: 8px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: var(--light-gray);
            border-radius: 4px;
            margin: 4px 0;
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: var(--bright-yellow);
            border-radius: 4px;
            border: 1px solid var(--border-gray);
            transition: var(--transition-smooth);
        }

        .sidebar::-webkit-scrollbar-thumb:hover {
            background: #F59E0B;
            border-color: var(--royal-blue);
        }

        .sidebar::-webkit-scrollbar-thumb:active {
            background: #D97706;
        }

        /* Clean Logo Section */
        .logo {
            background: var(--royal-blue);
            color: var(--crisp-white);
            padding: 2rem 1.5rem;
            text-align: center;
            border-bottom: 3px solid var(--bright-yellow);
            position: relative;
        }

        .logo i {
            color: var(--bright-yellow);
            margin-bottom: 0.75rem;
            font-size: 2.5rem;
            transition: var(--transition-smooth);
        }

        .logo:hover i {
            transform: scale(1.1);
        }

        .logo h5 {
            color: var(--crisp-white);
            margin: 0;
            font-weight: 700;
            font-size: 1.2rem;
            letter-spacing: -0.025em;
        }

        .logo small {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.875rem;
            font-weight: 500;
        }

        /* Clean Navigation */
        .sidebar nav {
            padding: 1.5rem 1rem;
            flex: 1;
            overflow-y: auto;
        }

        .nav-link {
            color: var(--text-dark) !important;
            border: none;
            margin: 0.25rem 8px 0.25rem 0;
            transition: var(--transition-smooth);
            padding: 1rem 1.25rem;
            border-radius: 8px;
            font-weight: 500;
            display: flex;
            align-items: center;
            text-decoration: none;
            position: relative;
            background: transparent;
        }

        .nav-link i {
            width: 20px;
            margin-right: 1rem;
            color: var(--text-gray);
            transition: var(--transition-smooth);
            font-size: 1rem;
        }

        .nav-link:hover {
            background: var(--royal-blue);
            color: var(--crisp-white) !important;
            transform: translateX(4px);
            box-shadow: var(--shadow-medium);
        }

        .nav-link:hover i {
            color: var(--bright-yellow);
        }

        .nav-link.active {
            background: var(--royal-blue);
            color: var(--crisp-white) !important;
            box-shadow: var(--shadow-medium);
        }

        .nav-link.active i {
            color: var(--bright-yellow);
        }

        .nav-link.text-danger:hover {
            background: #EF4444;
            color: var(--crisp-white) !important;
        }

        .nav-link.text-danger:hover i {
            color: var(--crisp-white);
        }

        /* Badge Styling */
        .badge {
            background: var(--bright-yellow) !important;
            color: var(--text-dark) !important;
            font-weight: 600;
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
            border-radius: 12px;
            margin-left: auto;
        }

        /* Main Content Area */
        .main-content {
            margin-left: 280px;
            padding: 2rem;
            min-height: 100vh;
            width: calc(100% - 280px);
            transition: var(--transition-smooth);
        }

        /* Clean Dashboard Header */
        .dashboard-header {
            background: var(--crisp-white);
            padding: 2rem;
            border-radius: 12px;
            box-shadow: var(--shadow-light);
            margin-bottom: 2rem;
            border-left: 4px solid var(--bright-yellow);
            transition: var(--transition-smooth);
        }

        .dashboard-header:hover {
            box-shadow: var(--shadow-medium);
        }

        .dashboard-header h2 {
            color: var(--royal-blue);
            margin: 0;
            font-weight: 700;
            font-size: 1.75rem;
            letter-spacing: -0.025em;
        }

        .header-user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .header-profile-picture {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 4px solid rgba(30, 64, 175, 0.2);
            object-fit: cover;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }

        .default-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: var(--royal-blue);
            color: var(--crisp-white);
            display: flex;
            align-items: center;
            justify-content: center;
            border: 4px solid rgba(30, 64, 175, 0.2);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }

        .default-avatar i {
            font-size: 1.75rem;
        }

        .profile-link {
            display: inline-block;
            border-radius: 50%;
        }

        .dashboard-date {
            background: var(--royal-blue);
            color: var(--crisp-white);
            padding: 0.75rem 1.25rem;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: var(--transition-smooth);
        }

        .dashboard-date:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        .dashboard-date i {
            color: var(--bright-yellow);
        }

        /* Clean Activity Cards */
        .activity-card {
            background: var(--crisp-white);
            border: none;
            border-radius: 12px;
            box-shadow: var(--shadow-light);
            overflow: hidden;
            margin-bottom: 2rem;
            transition: var(--transition-smooth);
        }

        .activity-card:hover {
            box-shadow: var(--shadow-large);
            transform: translateY(-2px);
        }

        .activity-card .card-header {
            background: var(--royal-blue);
            color: var(--crisp-white);
            border: none;
            padding: 1.5rem 2rem;
            border-bottom: 3px solid var(--bright-yellow);
        }

        .activity-card .card-header h4 {
            margin: 0;
            font-weight: 700;
            font-size: 1.25rem;
        }

        .activity-card .card-header i {
            color: var(--bright-yellow);
            font-size: 1.5rem;
        }

        .activity-card .card-header .badge {
            background: var(--bright-yellow) !important;
            color: var(--royal-blue) !important;
            font-weight: 700;
            padding: 0.5rem 1rem;
            border-radius: 20px;
        }

        /* Clean Group Cards */
        .assigned-group-card {
            border-bottom: 1px solid var(--border-gray);
            padding: 2rem;
            transition: var(--transition-smooth);
            background: var(--crisp-white);
            position: relative;
        }

        .assigned-group-card:last-child {
            border-bottom: none;
        }

        .assigned-group-card:hover {
            background: var(--light-gray);
            transform: translateX(8px);
        }

        .assigned-group-card::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--bright-yellow);
            transform: scaleY(0);
            transition: var(--transition-smooth);
        }

        .assigned-group-card:hover::before {
            transform: scaleY(1);
        }

        .group-name {
            color: var(--royal-blue);
            font-weight: 700;
            font-size: 1.25rem;
            margin: 0;
            transition: var(--transition-smooth);
        }

        .group-icon {
            color: var(--royal-blue);
            font-size: 1.2rem;
            transition: var(--transition-smooth);
        }

        .assigned-group-card:hover .group-icon {
            color: var(--bright-yellow);
            transform: scale(1.1);
        }

        .detail-row {
            display: flex;
            align-items: center;
            margin-bottom: 0.75rem;
            font-size: 0.9rem;
        }

        .detail-label {
            color: var(--text-gray);
            font-weight: 500;
            min-width: 120px;
            display: flex;
            align-items: center;
        }

        .detail-label i {
            color: var(--royal-blue);
            width: 16px;
            margin-right: 0.5rem;
        }

        .detail-value {
            color: var(--text-dark);
            font-weight: 600;
        }

        .status-badge {
            background: var(--royal-blue);
            color: var(--crisp-white);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            transition: var(--transition-smooth);
        }

        .status-badge:hover {
            background: var(--bright-yellow);
            color: var(--royal-blue);
        }

        /* Clean Action Buttons */
        .group-actions {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            min-width: 200px;
        }

        .btn-action {
            padding: 0.875rem 1.5rem;
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-radius: 8px;
            border: none;
            transition: var(--transition-smooth);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            white-space: nowrap;
            cursor: pointer;
        }

        .btn-action:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        .btn-action.btn-primary {
            background: var(--royal-blue);
            color: var(--crisp-white);
        }

        .btn-action.btn-primary:hover {
            background: #1E3A8A;
        }

        .btn-action.btn-warning {
            background: var(--bright-yellow);
            color: var(--text-dark);
        }

        .btn-action.btn-warning:hover {
            background: #F59E0B;
        }

        /* Clean Group Members Section */
        .group-members {
            background: var(--light-gray);
            border-radius: 12px;
            padding: 1.5rem;
            margin-top: 1.5rem;
            border: 1px solid var(--border-gray);
            transition: var(--transition-smooth);
        }

        .group-members:hover {
            box-shadow: var(--shadow-light);
        }

        .members-header {
            display: flex;
            align-items: center;
            margin-bottom: 1rem;
            color: var(--royal-blue);
            font-weight: 600;
        }

        .members-header i {
            color: var(--bright-yellow);
            margin-right: 0.5rem;
        }

        .members-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }

        .member-card {
            background: var(--crisp-white);
            border-radius: 8px;
            padding: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            transition: var(--transition-smooth);
            border: 1px solid var(--border-gray);
            cursor: pointer;
        }

        .member-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
            border-color: var(--bright-yellow);
        }

        .member-avatar {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: var(--royal-blue);
            color: var(--crisp-white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            font-weight: 600;
            overflow: hidden;
            transition: var(--transition-smooth);
        }

        .member-card:hover .member-avatar {
            background: var(--bright-yellow);
            color: var(--royal-blue);
        }

        .member-avatar .profile-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .member-name {
            font-weight: 600;
            color: var(--text-dark);
            font-size: 0.9rem;
        }

        .leader-badge {
            background: var(--bright-yellow);
            color: var(--royal-blue);
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 700;
            margin-top: 4px;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .member-id {
            display: block;
            color: var(--text-gray);
            font-size: 0.75rem;
            margin-top: 2px;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--text-gray);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.3;
            color: var(--royal-blue);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                position: relative;
                min-height: auto;
            }
            
            .main-content {
                margin-left: 0;
                padding: 1rem;
                width: 100%;
            }
            
            .dashboard-header {
                padding: 1.5rem;
            }
            
            .assigned-group-card {
                padding: 1.5rem;
            }

            .group-header {
                flex-direction: column;
                gap: 1rem;
            }

            .group-actions {
                width: 100%;
                min-width: unset;
            }

            .members-grid {
                grid-template-columns: 1fr;
            }

            .detail-row {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.25rem;
            }

            .detail-label {
                min-width: unset;
            }
        }

        /* Animation Classes */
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

        .fade-in-up {
            animation: fadeInUp 0.6s ease-out;
        }

        @keyframes slideInLeft {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .slide-in-left {
            animation: slideInLeft 0.6s ease-out;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <img src="../assets/images/mmaci_logo.png" alt="MMACI Logo" style="width: 90px; height: 90px; margin-bottom: 0.2rem; border-radius: 8px;">
            <h5>Subject Teacher Portal</h5>
            <small><?php echo htmlspecialchars($coordinator_course ?? 'No Course Assigned'); ?></small>
        </div>
        <nav>
            <a href="dashboard.php" class="nav-link active">
                <i class="fas fa-home"></i> Dashboard
            </a>
            
            <a href="research-groups.php" class="nav-link">
                <i class="fas fa-users"></i> Research Groups
            </a>
            
            <a href="assign_group.php" class="nav-link">
                <i class="fas fa-user-plus"></i> Assign Groups
            </a>
            
            <a href="manage_group_leaders.php" class="nav-link">
                <i class="fas fa-crown"></i> Assign Leaders
            </a>
            
            <a href="title_hearing.php" class="nav-link">
                <i class="fas fa-gavel"></i> Title Hearing
                <?php if ($stats['pending_title_hearings'] > 0): ?>
                    <span class="badge"><?php echo $stats['pending_title_hearings']; ?></span>
                <?php endif; ?>
            </a>
            
            <a href="title_backlog.php" class="nav-link">
                <i class="fas fa-history"></i> Title Backlog
            </a>
            
            <a href="schedule.php" class="nav-link">
                <i class="fas fa-calendar-alt"></i> Defense Schedules
            </a>
            
            <a href="review_documents.php" class="nav-link">
                <i class="fas fa-file-alt"></i> Documents
                <?php if ($stats['pending_documents'] > 0): ?>
                    <span class="badge"><?php echo $stats['pending_documents']; ?></span>
                <?php endif; ?>
            </a>
            
            <a href="review_scanned_documents.php" class="nav-link">
                <i class="fas fa-stamp"></i> Scanned Documents
                <?php if ($stats['pending_endorsements'] > 0): ?>
                    <span class="badge"><?php echo $stats['pending_endorsements']; ?></span>
                <?php endif; ?>
            </a>
            
            <a href="profile.php" class="nav-link">
                <i class="fas fa-user-circle"></i> My Profile
            </a>
            
            <a href="../logout.php" class="nav-link mt-4 text-danger">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </nav>
    </div>

    <div class="main-content">
        <div class="container-fluid">
            <div class="dashboard-header d-flex justify-content-between align-items-center fade-in-up">
                <div class="header-user-info">
                    <a href="profile.php" class="profile-link" title="View Profile">
                        <?php if (!empty($coordinator_profile_picture) && file_exists('../uploads/profile_pictures/' . $coordinator_profile_picture)): ?>
                            <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($coordinator_profile_picture); ?>" 
                                 alt="<?php echo htmlspecialchars($coordinator_name); ?>" class="header-profile-picture">
                        <?php else: ?>
                            <div class="default-avatar"><i class="fas fa-user"></i></div>
                        <?php endif; ?>
                    </a>
                    <div>
                        <h2><?php echo htmlspecialchars($coordinator_name); ?></h2>
                        <p class="text-muted mb-0"><?php echo htmlspecialchars($current_course_info['description']); ?></p>
                    </div>
                </div>
                <div class="dashboard-date">
                    <i class="far fa-calendar-alt"></i>
                    <?php echo date('l, F j, Y'); ?>
                </div>
            </div>

            <!-- Dashboard Sections -->
            <div class="row">
                <!-- Assigned Groups Section -->
                <div class="activity-card slide-in-left">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <i class="fas fa-users me-3"></i>
                            <h4 class="mb-0">Assigned Groups</h4>
                        </div>
                        <span class="badge">
                            <?php echo count($assigned_groups); ?> Groups
                        </span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($assigned_groups)): ?>
                            <div class="empty-state">
                                <i class="fas fa-users"></i>
                                <p class="mb-0">No groups assigned yet</p>
                                <small>Groups will appear here when assigned to you</small>
                            </div>
                        <?php else: ?>
                            <?php foreach ($assigned_groups as $group): ?>
                                <div class="assigned-group-card">
                                    <div class="group-header">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div class="group-info">
                                                <div class="d-flex align-items-center mb-2">
                                                    <i class="fas fa-users group-icon me-2"></i>
                                                    <h5 class="group-name mb-0"><?php echo htmlspecialchars($group['group_name']); ?></h5>
                                                </div>
                                                <div class="group-details">
                                                    <div class="detail-row">
                                                        <span class="detail-label">
                                                            <i class="fas fa-user-tie"></i>Group Leader:
                                                        </span>
                                                        <span class="detail-value">
                                                            <?php echo htmlspecialchars($group['leader_name'] ?? 'Not assigned'); ?>
                                                        </span>
                                                    </div>
                                                    <div class="detail-row">
                                                        <span class="detail-label">
                                                            <i class="fas fa-chalkboard-teacher"></i>Advisor:
                                                        </span>
                                                        <span class="detail-value">
                                                            <?php echo htmlspecialchars($group['advisor_name'] ?? 'Not assigned'); ?>
                                                        </span>
                                                    </div>
                                                    <div class="detail-row">
                                                        <span class="detail-label">
                                                            <i class="fas fa-calendar"></i>Created:
                                                        </span>
                                                        <span class="detail-value">
                                                            <?php echo date('M d, Y', strtotime($group['created_at'])); ?>
                                                        </span>
                                                    </div>
                                                    <div class="detail-row">
                                                        <span class="detail-label">
                                                            <i class="fas fa-info-circle"></i>Status:
                                                        </span>
                                                        <span class="status-badge">
                                                            <?php
                                                            // Map stage values to research phase display names
                                                            $stage_display = [
                                                                'title_hearing' => 'TITLE HEARING',
                                                                'proposal_defense' => 'PROPOSAL',
                                                                'proposal' => 'PROPOSAL',
                                                                'methodology' => 'PROPOSAL',
                                                                'final_defense' => 'FINAL ORAL DEFENSE',
                                                                'implementation' => 'FINAL ORAL DEFENSE',
                                                                'completed' => 'COMPLETED'
                                                            ];
                                                            $current_stage = $group['stage'] ?? 'title_hearing';
                                                            $display_status = $stage_display[$current_stage] ?? 'TITLE HEARING';
                                                            ?>
                                                            <i class="fas fa-check-circle"></i><?php echo $display_status; ?>
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="group-actions">
                                                <button class="btn btn-primary btn-action" onclick="viewDocuments(<?php echo $group['id']; ?>)">
                                                    <i class="fab fa-google-drive"></i>VIEW DOCUMENTS
                                                </button>
                                                <button class="btn btn-warning btn-action" onclick="reviewScannedDocuments(<?php echo $group['id']; ?>)">
                                                    <i class="fas fa-scanner"></i>REVIEW SCANNED DOCS
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="group-members">
                                        <div class="members-header">
                                            <i class="fas fa-users"></i>
                                            <span class="members-title">Group Members</span>
                                        </div>
                                        <div class="members-grid">
                                            <?php 
                                            if (isset($group['detailed_members']) && !empty($group['detailed_members'])):
                                                foreach ($group['detailed_members'] as $member): 
                                            ?>
                                                <div class="member-card" onclick="viewMemberProfile(<?php echo $member['id']; ?>)">
                                                    <div class="member-avatar">
                                                        <?php if (!empty($member['profile_picture']) && file_exists('../uploads/profile_pictures/' . $member['profile_picture'])): ?>
                                                            <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($member['profile_picture']); ?>" 
                                                                 alt="<?php echo htmlspecialchars($member['full_name']); ?>" 
                                                                 class="profile-img">
                                                        <?php else: ?>
                                                            <i class="fas fa-user"></i>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="member-info">
                                                        <span class="member-name"><?php echo htmlspecialchars($member['full_name']); ?></span>
                                                        <?php if ($member['role'] === 'leader'): ?>
                                                            <span class="leader-badge">
                                                                <i class="fas fa-crown"></i> Leader
                                                            </span>
                                                        <?php endif; ?>
                                                        <small class="member-id"><?php echo htmlspecialchars($member['student_id']); ?></small>
                                                    </div>
                                                </div>
                                            <?php 
                                                endforeach;
                                            endif;
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Group action functions
        function viewDocuments(groupId) {
            fetch(`get_group_documents.php?group_id=${groupId}`)
                .then(r => r.json())
                .then(data => {
                    if (data.success && data.count > 0 && data.first_document_id) {
                        window.open(`view_document.php?id=${data.first_document_id}`, '_blank');
                    } else {
                        showNoDocsModal();
                    }
                })
                .catch(() => {
                    showNoDocsModal();
                });
        }

        function reviewGroup(groupId) {
            window.location.href = `review_documents.php?group_id=${groupId}`;
        }

        function assessGroup(groupId) {
            window.location.href = `assess_proposal.php?group_id=${groupId}`;
        }

        function viewMemberProfile(userId) {
            window.location.href = `view_user.php?id=${userId}`;
        }

        function reviewScannedDocuments(groupId) {
            window.location.href = `secure_scanned_document_selector.php?group_id=${groupId}`;
        }

        // Enhanced interactivity with smooth animations
        document.addEventListener('DOMContentLoaded', function() {
            // Add smooth hover effects to group cards
            const groupCards = document.querySelectorAll('.assigned-group-card');
            groupCards.forEach((card, index) => {
                // Stagger animation delays
                card.style.animationDelay = `${index * 0.1}s`;
                card.classList.add('fade-in-up');
                
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateX(8px)';
                    this.style.boxShadow = '0 10px 25px rgba(0, 0, 0, 0.1)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateX(0)';
                    this.style.boxShadow = 'none';
                });
            });

            // Add smooth transitions to navigation links
            const navLinks = document.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateX(4px)';
                });
                
                link.addEventListener('mouseleave', function() {
                    if (!this.classList.contains('active')) {
                        this.style.transform = 'translateX(0)';
                    }
                });
            });

            // Add smooth transitions to action buttons
            const actionButtons = document.querySelectorAll('.btn-action');
            actionButtons.forEach(button => {
                button.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-2px)';
                });
                
                button.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });

            const overlay = document.getElementById('noDocsOverlay');
            const modal = document.getElementById('noDocsModal');
            const okBtn = document.getElementById('noDocsOk');
            function hide() {
                overlay.classList.remove('show');
                modal.classList.remove('show');
                overlay.setAttribute('aria-hidden','true');
            }
            function showNoDocsModal() {
                overlay.classList.add('show');
                modal.classList.add('show');
                overlay.setAttribute('aria-hidden','false');
                okBtn.focus();
            }
            window.showNoDocsModal = showNoDocsModal;
            okBtn.addEventListener('click', hide);
            overlay.addEventListener('click', function(e){ if(e.target === overlay) hide(); });
            document.addEventListener('keydown', function(e){ if(e.key === 'Escape') hide(); });
            const focusables = modal.querySelectorAll('button');
            let idx = 0;
            modal.addEventListener('keydown', function(e){
                if(e.key === 'Tab'){
                    e.preventDefault();
                    idx = (idx + (e.shiftKey ? -1 : 1) + focusables.length) % focusables.length;
                    focusables[idx].focus();
                }
            });
        });
    </script>
    <div id="noDocsOverlay" class="nodocs-overlay" aria-hidden="true"></div>
    <div id="noDocsModal" class="nodocs-modal" role="dialog" aria-modal="true" aria-labelledby="nodocsTitle" aria-describedby="nodocsDesc">
        <div class="nodocs-content">
            <div class="nodocs-icon"><i class="fas fa-file-excel"></i></div>
            <h2 id="nodocsTitle" class="nodocs-title">NO DOCUMENTS FOUND</h2>
            <p id="nodocsDesc" class="nodocs-desc">There are no documents available for this group.</p>
            <button id="noDocsOk" class="nodocs-btn">OK</button>
        </div>
    </div>
    <style>
        .nodocs-overlay{position:fixed;inset:0;background:rgba(0,0,0,0.4);opacity:0;pointer-events:none;transition:opacity .2s ease}
        .nodocs-overlay.show{opacity:1;pointer-events:auto}
        .nodocs-modal{position:fixed;inset:0;display:flex;align-items:center;justify-content:center;opacity:0;transform:scale(.95);transition:opacity .2s ease,transform .2s ease;pointer-events:none}
        .nodocs-modal.show{opacity:1;transform:scale(1);pointer-events:auto}
        .nodocs-content{background:#fff;border-radius:16px;box-shadow:0 20px 50px rgba(30,64,175,.3);padding:24px 28px;max-width:420px;width:90%;text-align:center;border:3px solid #FFD700}
        .nodocs-icon{font-size:40px;color:#1E40AF;margin-bottom:8px}
        .nodocs-title{font-size:22px;color:#1E3A8A;margin:0 0 8px 0}
        .nodocs-desc{font-size:14px;color:#334155;margin:0 0 16px 0}
        .nodocs-btn{background:#1E40AF;color:#fff;border:none;border-radius:10px;padding:10px 20px;font-weight:600;transition:transform .15s ease,box-shadow .15s ease}
        .nodocs-btn:hover{transform:translateY(-1px);box-shadow:0 10px 20px rgba(30,64,175,.25)}
        @media (prefers-reduced-motion: reduce){.nodocs-overlay,.nodocs-modal{transition:none}}
    </style>
</body>
</html>