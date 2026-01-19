<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/page_visit_tracker.php');

// Initialize page visit tracker
$pageTracker = new PageVisitTracker($conn);

// Get student's information and group details
$stmt = $conn->prepare("
    SELECT u.*, 
           u.display_name,
           rg.group_name,
           rg.research_title,
           gm.role as group_role,
           gft.final_title,
           gft.submitted_at as final_title_date,
           d.name as department_name,
           COUNT(doc.id) as total_documents
    FROM users u
    LEFT JOIN group_members gm ON u.id = gm.user_id
    LEFT JOIN research_groups rg ON gm.group_id = rg.id
    LEFT JOIN group_final_titles gft ON rg.id = gft.group_id
    LEFT JOIN departments d ON rg.department_id = d.id
    LEFT JOIN documents doc ON gm.group_id = doc.group_id
    WHERE u.id = ?
    GROUP BY u.id
");
$stmt->execute([$_SESSION['user_id']]);
$user_data = $stmt->fetch(PDO::FETCH_ASSOC);

$is_leader = $user_data && $user_data['group_role'] === 'leader';

// Get group information with final title
$stmt = $conn->prepare("
    SELECT 
        rg.*,
        gft.final_title
    FROM research_groups rg 
    LEFT JOIN group_final_titles gft ON rg.id = gft.group_id
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    WHERE gm.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);

// Get student's group ID for statistics
$stmt = $conn->prepare("SELECT group_id FROM group_members WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$group_member = $stmt->fetch(PDO::FETCH_ASSOC);
$group_id = $group_member ? $group_member['group_id'] : null;

// Calculate navigation statistics with unviewed counts
$stats = [];

if ($group_id) {
    // Tech-Base Results (Grammarly Results) count
    $grammarly_query = "SELECT COUNT(*) as count FROM grammarly_results WHERE group_id = ?";
    $stats['grammarly_results'] = $pageTracker->getUnviewedCount($_SESSION['user_id'], 'grammarly_results', $grammarly_query, [$group_id], 'student');
    
    // Minutes count
    $minutes_query = "SELECT COUNT(*) as count FROM minutes WHERE group_id = ? OR defense_id IN (SELECT id FROM defense_schedules WHERE group_id = ?)";
    $stats['minutes'] = $pageTracker->getUnviewedCount($_SESSION['user_id'], 'minutes', $minutes_query, [$group_id, $group_id], 'student');
    
    // Checklist count (incomplete items)
    $checklist_query = "SELECT COUNT(*) as count FROM checklist_items WHERE group_id = ? AND is_completed = 0";
    $stats['checklist'] = $pageTracker->getUnviewedCount($_SESSION['user_id'], 'checklist', $checklist_query, [$group_id], 'student');
    
    // Research Monitoring count
    $monitoring_query = "SELECT COUNT(*) as count FROM research_monitoring WHERE group_id = ?";
    $stats['research_monitoring'] = $pageTracker->getUnviewedCount($_SESSION['user_id'], 'research_monitoring', $monitoring_query, [$group_id], 'student');
} else {
    // Default to 0 if no group
    $stats['grammarly_results'] = 0;
    $stats['minutes'] = 0;
    $stats['checklist'] = 0;
    $stats['research_monitoring'] = 0;
}

// Get group members
$group_members = [];
if ($user_data && $user_data['group_name']) {
    $stmt = $conn->prepare("
        SELECT u.full_name, u.profile_picture, gm.role
        FROM group_members gm
        INNER JOIN users u ON gm.user_id = u.id
        WHERE gm.group_id = (
            SELECT group_id FROM group_members WHERE user_id = ?
        )
        ORDER BY 
            CASE WHEN gm.role = 'leader' THEN 0 ELSE 1 END,
            u.full_name
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $group_members = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Store display_name in session
if ($user_data && isset($user_data['display_name'])) {
    $_SESSION['display_name'] = $user_data['display_name'];
}

// Get recent documents
$stmt = $conn->prepare("
    SELECT d.*, u.full_name as uploaded_by, d.document_type as type
    FROM documents d
    LEFT JOIN users u ON d.user_id = u.id
    WHERE d.group_id = (
        SELECT group_id FROM group_members WHERE user_id = ?
    )
    ORDER BY COALESCE(d.submission_date, d.uploaded_at, d.created_at) DESC
    LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$recent_documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get upcoming schedules - Modified to exclude schedules if already passed
$stmt = $conn->prepare("
    SELECT ds.*, ds.submission_deadline, d.name as department_name 
    FROM defense_schedules ds
    LEFT JOIN research_groups rg ON ds.group_id = rg.id
    LEFT JOIN departments d ON rg.department_id = d.id
    WHERE ds.group_id = (
        SELECT group_id FROM group_members WHERE user_id = ?
    )
    AND ds.defense_date >= CURRENT_DATE
    AND (ds.defense_result IS NULL OR ds.defense_result != 'Passed')
    AND ds.status != 'completed'
    ORDER BY ds.defense_date ASC
    LIMIT 3
");
$stmt->execute([$_SESSION['user_id']]);
$upcoming_schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get individual evaluation results
$stmt = $conn->prepare("
    SELECT ie.*, u.full_name as panelist_name, ds.defense_date, ds.defense_type
    FROM individual_evaluations ie
    INNER JOIN users u ON ie.panelist_id = u.id
    INNER JOIN defense_schedules ds ON ie.defense_id = ds.id
    WHERE ie.student_id = ?
    ORDER BY ie.evaluation_date DESC
");
$stmt->execute([$_SESSION['user_id']]);
$individual_evaluations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get unread messages count for student
$stmt = $conn->prepare("
    SELECT COUNT(*) as count 
    FROM messages m
    INNER JOIN users u ON m.sender_id = u.id
    WHERE m.receiver_id = ? AND u.role = 'admin' AND m.is_read = 0
");
$stmt->execute([$_SESSION['user_id']]);
$unread_messages_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - Research System</title>
    <meta property="og:image" content="assets/images/mmaci-social-preview.jpg">
    <!-- Favicon -->
    <link rel="icon" href="../assets/images/mmaci_logo.png" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1E40AF;
            --secondary-blue: #1E40AF;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --dark-yellow: #f59e0b;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-light: #e5e7eb;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            --gradient-primary: linear-gradient(135deg, #1e40af 0%, #1E40AF 100%);
            --gradient-accent: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            --gradient-bg: linear-gradient(135deg, #dbeafe 0%, #ffffff 50%, #dbeafe 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: var(--gradient-bg);
            font-family: 'Inter', sans-serif;
            color: var(--text-dark);
            min-height: 100vh;
            overflow-x: hidden;
        }

        .feedback-text {
            color: var(--text-dark);
            font-size: 0.95rem;
            line-height: 1.6;
            margin: 0;
        }

        /* Enhanced Defense Minutes Section */
        .defense-minutes-section {
            background: var(--white);
            border: 2px solid var(--primary-blue);
            border-radius: 16px;
            padding: 0;
            overflow: hidden;
            box-shadow: var(--shadow-md);
            transition: all 0.3s ease;
        }

        .defense-minutes-section:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .defense-minutes-section h6 {
            background: var(--blue-gradient);
            color: var(--white);
            margin: 0;
            padding: 1rem 1.5rem;
            font-weight: 600;
            font-size: 1.1rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        }

        .minutes-card {
            padding: 1.5rem;
        }

        .minutes-header {
            background: var(--light-blue);
            margin: -1.5rem -1.5rem 1.5rem -1.5rem;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--primary-blue);
        }

        .minutes-content {
            background: var(--white);
            border-radius: 12px;
            padding: 1.5rem;
            border: 1px solid var(--gray-200);
            margin-bottom: 1rem;
        }

        .minutes-text {
            color: var(--gray-800);
            font-size: 1rem;
            line-height: 1.7;
            white-space: pre-wrap;
            word-wrap: break-word;
            background: var(--gray-50);
            padding: 1.25rem;
            border-radius: 10px;
            border-left: 4px solid var(--primary-blue);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        .recommendations-section {
            background: var(--light-yellow);
            border-radius: 12px;
            padding: 1.25rem;
            border: 1px solid var(--accent-yellow);
            border-left: 4px solid var(--accent-yellow);
        }

        .recommendations-title {
            color: var(--primary-blue);
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
        }

        .recommendations-title i {
            color: var(--accent-yellow);
            margin-right: 0.5rem;
        }

        .recommendations-text {
            color: var(--gray-800);
            font-size: 0.95rem;
            line-height: 1.6;
            white-space: pre-wrap;
            word-wrap: break-word;
            background: var(--white);
            padding: 1rem;
            border-radius: 8px;
            border: 1px solid rgba(251, 191, 36, 0.3);
        }

        .minutes-footer {
            background: var(--gray-50);
            margin: 1rem -1.5rem -1.5rem -1.5rem;
            padding: 1rem 1.5rem;
            border-top: 1px solid var(--gray-200);
            text-align: center;
        }

        .minutes-footer small {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-weight: 500;
        }

        /* Enhanced responsive design for minutes */
        @media (max-width: 768px) {
            .defense-minutes-section {
                border-radius: 12px;
            }
            
            .minutes-card {
                padding: 1rem;
            }
            
            .minutes-header {
                margin: -1rem -1rem 1rem -1rem;
                padding: 0.75rem 1rem;
            }
            
            .minutes-content {
                padding: 1rem;
            }
            
            .minutes-text {
                padding: 1rem;
                font-size: 0.9rem;
            }
            
            .recommendations-section {
                padding: 1rem;
            }
            
            .minutes-footer {
                margin: 1rem -1rem -1rem -1rem;
                padding: 0.75rem 1rem;
            }
        }
        /* Mobile Menu Button */
        .mobile-menu-btn {
            position: fixed;
            top: 1rem;
            left: 1rem;
            z-index: 1003;
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: var(--gradient-primary);
            border: none;
            color: var(--white);
            font-size: 1.2rem;
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: var(--shadow-lg);
            transition: all 0.3s ease;
        }

        .mobile-menu-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-xl);
        }

        /* Sidebar Overlay for Mobile */
        .sidebar-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1001;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }

        .sidebar-overlay.show {
            opacity: 1;
            visibility: visible;
        }

        /* Sidebar Styling */
         .sidebar {
            background: var(--white);
            border-right: 1px solid var(--border-light);
            box-shadow: var(--shadow-lg);
            min-height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            width: 280px;
            z-index: 1002;
            overflow-y: auto;
            overflow-x: hidden;
            transition: transform 0.3s ease;
        }

        /* Enhanced Scrollbar for Sidebar */
        .sidebar::-webkit-scrollbar {
            width: 8px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: var(--light-gray);
            border-radius: 4px;
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: var(--gradient-primary);
            border-radius: 4px;
            transition: all 0.3s ease;
        }

        .sidebar::-webkit-scrollbar-thumb:hover {
            background: var(--gradient-accent);
        }

        .sidebar::-webkit-scrollbar-thumb:active {
            background: var(--primary-blue);
        }

        /* Firefox scrollbar styling */
        .sidebar {
            scrollbar-width: thin;
            scrollbar-color: var(--secondary-blue) var(--light-gray);
        }

        .sidebar-header {
            padding: 1.5rem;
            background: var(--gradient-primary);
            color: var(--white);
            text-align: center;
            border-bottom: 1px solid var(--border-light);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .sidebar-header .logo {
            width: 60px;
            height: 60px;
            margin: 0 auto 1rem;
            border-radius: 50%;
            background: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }

        .sidebar-header .logo img {
            width: 80px;
            height: 200px;
            object-fit: contain;
        }

        .sidebar-header h5 {
            font-weight: 700;
            margin: 0;
            font-size: 1.1rem;
            line-height: 1.3;
        }

        .sidebar-nav {
            padding: 1rem 0;
            display: flex;
            flex-direction: column;
            min-height: calc(100vh - 200px);
        }

        .nav-link {
            color: var(--text-dark);
            padding: 1rem 1.5rem;
            transition: all 0.3s ease;
            border: none;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 500;
            position: relative;
            overflow: hidden;
            text-decoration: none;
        }

        .nav-link::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--primary-blue);
            transform: scaleY(0);
            transition: transform 0.3s ease;
        }

        .nav-link:hover,
        .nav-link.active {
            background: var(--light-blue);
            color: var(--primary-blue);
            transform: translateX(8px);
            text-decoration: none;
        }

        .nav-link:hover::before,
        .nav-link.active::before {
            transform: scaleY(1);
        }

        .nav-link i {
            color: var(--accent-yellow);
            font-size: 1.1rem;
            width: 20px;
            text-align: center;
        }

        .nav-link.text-danger {
            color: #dc3545 !important;
            margin-top: auto;
        }

        .nav-link.text-danger:hover {
            background: rgba(220, 53, 69, 0.1);
            color: #dc3545 !important;
        }


        /* Main Content */
        .main-content {
            margin-left: 280px;
            padding: 2rem;
            min-height: 100vh;
            transition: margin-left 0.3s ease;
        }

        /* Dashboard Cards */
        .dashboard-card {
            background: var(--white);
            border-radius: 20px;
            box-shadow: var(--shadow-md);
            padding: 2rem;
            margin-bottom: 2rem;
            border: 1px solid var(--border-light);
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .dashboard-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: var(--gradient-primary);
        }

        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-xl);
        }

        .dashboard-card h4 {
            color: var(--primary-blue);
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .dashboard-card h4 i {
            color: var(--accent-yellow);
        }

        /* Stat Cards */
        .stat-card {
            background: linear-gradient(135deg, var(--white) 0%, var(--light-gray) 100%);
            border: 2px solid var(--border-light);
            border-radius: 16px;
            padding: 2rem 1.5rem;
            text-align: center;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            height: 100%;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(30, 64, 175, 0.1) 0%, transparent 70%);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-blue);
        }

        .stat-card:hover::before {
            opacity: 1;
        }

        .stat-card i {
            font-size: 2.5rem;
            color: var(--accent-yellow);
            margin-bottom: 1rem;
            position: relative;
            z-index: 2;
        }

        .stat-card h5 {
            color: var(--primary-blue);
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            position: relative;
            z-index: 2;
        }

        .stat-card p {
            color: var(--text-dark);
            font-size: 1.1rem;
            font-weight: 500;
            margin: 0;
            position: relative;
            z-index: 2;
        }

        /* Table Styling */
        .table {
            color: var(--text-dark);
            margin-bottom: 0;
        }

        .table thead th {
            background: var(--light-blue);
            color: var(--primary-blue);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid var(--primary-blue);
            padding: 1rem;
        }

        .table tbody tr {
            transition: all 0.3s ease;
            border-bottom: 1px solid var(--border-light);
        }

        .table tbody tr:hover {
            background: var(--light-blue);
            transform: translateX(5px);
        }

        .table tbody td {
            padding: 1rem;
            vertical-align: middle;
        }

        /* Badge Styling */
        .badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 500;
            letter-spacing: 0.5px;
            font-size: 0.85rem;
        }

        .bg-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important;
            color: var(--white) !important;
        }

        .bg-warning {
            background: var(--gradient-accent) !important;
            color: var(--text-dark) !important;
        }

        .bg-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%) !important;
            color: var(--white) !important;
        }

        /* Button Styling */
        .btn {
            border-radius: 12px;
            font-weight: 600;
            padding: 0.75rem 1.5rem;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .btn-primary {
            background: var(--gradient-primary);
            border: none;
            color: var(--white);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            background: var(--gradient-accent);
            color: var(--text-dark);
        }

        .btn-outline-primary {
            border: 2px solid var(--primary-blue);
            color: var(--primary-blue);
            background: transparent;
        }

        .btn-outline-primary:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .btn i {
            transition: transform 0.3s ease;
        }

        .btn:hover i {
            transform: translateX(3px);
        }

        /* Notification Bell */
        .notification-bell {
            position: fixed;
            top: 2rem;
            right: 2rem;
            background: var(--white);
            border: 2px solid var(--primary-blue);
            border-radius: 50%;
            width: 60px;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            z-index: 1001;
            box-shadow: var(--shadow-lg);
        }

        .notification-bell:hover {
            transform: translateY(-3px) scale(1.05);
            box-shadow: var(--shadow-xl);
            background: var(--primary-blue);
        }

        .notification-bell i {
            color: var(--primary-blue);
            font-size: 1.5rem;
            transition: all 0.3s ease;
        }

        .notification-bell:hover i {
            color: var(--white);
            transform: rotate(15deg);
        }

        /* Chat Icon */
        .chat-icon {
            position: fixed;
            bottom: 2rem;
            right: 3rem;
            background: var(--white);
            border: 2px solid var(--accent-yellow);
            border-radius: 50%;
            width: 50px;
            height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            z-index: 1001;
            box-shadow: var(--shadow-lg);
            text-decoration: none;
        }

        .chat-icon:hover {
            transform: translateY(-3px) scale(1.05);
            box-shadow: var(--shadow-xl);
            background: var(--accent-yellow);
            text-decoration: none;
        }

        .chat-icon i {
            color: var(--accent-yellow);
            font-size: 1.2rem;
            transition: all 0.3s ease;
        }

        .chat-icon:hover i {
            color: var(--text-dark);
            transform: scale(1.1);
        }

        .chat-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #dc3545;
            color: var(--white);
            border: 2px solid var(--white);
            border-radius: 50%;
            min-width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            font-weight: 700;
        }

        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: var(--accent-yellow);
            color: var(--text-dark);
            border: 2px solid var(--white);
            border-radius: 50%;
            min-width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            font-weight: 700;
        }

        .notification-dropdown {
            position: fixed;
            top: 90px;
            right: 2rem;
            width: 380px;
            background: var(--white);
            border: 1px solid var(--border-light);
            border-radius: 16px;
            box-shadow: var(--shadow-xl);
            display: none;
            z-index: 1000;
            max-height: 500px;
            overflow-y: auto;
        }

        .notification-item {
            padding: 1.25rem;
            border-bottom: 1px solid var(--border-light);
            transition: all 0.3s ease;
        }

        .notification-item:hover {
            background: var(--light-blue);
        }

        .notification-item.unread {
            background: var(--light-yellow);
            border-left: 4px solid var(--accent-yellow);
        }

        .notification-text {
            color: var(--text-dark);
            font-size: 0.95rem;
            margin-bottom: 0.5rem;
            line-height: 1.5;
        }

        .time {
            color: var(--text-light);
            font-size: 0.8rem;
        }

        /* Schedule Items */
        .schedule-item {
            background: var(--light-gray);
            border: 1px solid var(--border-light);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .schedule-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--gradient-accent);
        }

        .schedule-item:hover {
            transform: translateX(8px);
            box-shadow: var(--shadow-md);
            background: var(--light-blue);
        }

        .schedule-title {
            color: var(--primary-blue);
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 0.75rem;
        }

        .schedule-department,
        .schedule-date,
        .schedule-venue {
            color: var(--text-light);
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .schedule-department i,
        .schedule-date i,
        .schedule-venue i {
            color: var(--accent-yellow);
            width: 16px;
        }

        /* Defense Results */
        .defense-result-card {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--white) 100%);
            border: 2px solid var(--primary-blue);
            border-radius: 16px;
            padding: 1.5rem;
            transition: all 0.3s ease;
        }

        .defense-result-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .minutes-section {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            border-left: 4px solid var(--primary-blue);
        }

        .minutes-preview {
            background: white;
            padding: 0.75rem;
            border-radius: 6px;
            border: 1px solid #dee2e6;
            font-size: 0.9rem;
            line-height: 1.5;
            max-height: 150px;
            overflow-y: auto;
        }

        .feedback-section {
            background: #fff3cd;
            border-radius: 8px;
            padding: 1rem;
            border-left: 4px solid var(--accent-yellow);
            margin-top: 1rem;
        }

        .feedback-text {
            background: white;
            padding: 0.75rem;
            border-radius: 6px;
            border: 1px solid #ffeaa7;
            margin-top: 0.5rem;
            font-size: 0.9rem;
            line-height: 1.5;
        }


        /* Attempt History */
        .attempt-history {
            background: var(--light-gray);
            border: 1px solid var(--border-light);
            border-radius: 12px;
            padding: 1.25rem;
            border-left: 4px solid var(--primary-blue);
        }

        .attempt-details {
            color: var(--text-dark);
            font-size: 0.95rem;
            line-height: 1.6;
            margin-bottom: 0.75rem;
        }

        /* Welcome Section */
        .welcome-section {
            background: var(--gradient-primary);
            color: var(--white);
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        /* Date Display Styling */
        .date-display {
            margin-left: auto;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 0.75rem;
        }

        .date-card {
            background: var(--primary-blue);
            color: white;
            padding: 1rem 1.5rem;
            border-radius: 12px;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            box-shadow: var(--shadow-md);
            border: 2px solid rgba(255, 255, 255, 0.1);
        }

        .date-card i {
            color: #fbbf24;
            font-size: 1.5rem;
        }

        .date-info {
            display: flex;
            flex-direction: column;
        }

        .current-date {
            font-weight: 600;
            font-size: 1rem;
            color: white;
            margin: 0;
        }

        /* ORCID Card Styling */
        .orcid-card {
            background: transparent;
            color: var(--primary-blue);
            padding: 0rem 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }

        .orcid-card i {
            color: #fbbf24;
            font-size: 1.2rem;
        }

        .orcid-info {
            display: flex;
            align-items: center;
        }

        .orcid-info a {
            color: white !important;
            text-decoration: none;
            font-weight: 500;
        }

        .orcid-info a:hover {
            color: #f0f0f0 !important;
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .date-display {
                margin-left: 0;
                margin-top: 1rem;
                align-items: center;
            }
            
            .date-card {
                padding: 0.75rem 1rem;
                font-size: 0.9rem;
            }

            .orcid-card {
                padding: 0.4rem 0;
                font-size: 0.85rem;
            }
        }

        .welcome-section::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: float 6s ease-in-out infinite;
        }

        .welcome-profile-picture {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 3px solid var(--white);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            position: relative;
            z-index: 2;
            flex-shrink: 0;
        }

        .welcome-profile-picture img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }

        .welcome-profile-picture .default-avatar {
            width: 100%;
            height: 100%;
            background: var(--gradient-accent);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: var(--white);
        }

        .welcome-content {
            flex: 1;
            position: relative;
            z-index: 2;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(180deg); }
        }

        .welcome-section h2 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .welcome-section p {
            font-size: 1.1rem;
            opacity: 0.9;
            margin: 0;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .sidebar {
                width: 250px;
            }
            
            .main-content {
                margin-left: 250px;
            }
        }

        @media (max-width: 992px) {
            .mobile-menu-btn {
                display: flex;
            }

            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.show {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
                padding: 1rem;
                transition: none;
            }
            
            .notification-bell {
                top: 1rem;
                right: 1rem;
                width: 50px;
                height: 50px;
            }
            
            .chat-icon {
                top: 1rem;
                right: 4rem;
                width: 45px;
                height: 45px;
            }
            
            .notification-dropdown {
                right: 1rem;
                width: calc(100vw - 2rem);
                max-width: 350px;
            }
        }

        @media (max-width: 768px) {
            .dashboard-card {
                padding: 1.5rem;
            }
            
            .stat-card {
                margin-bottom: 1rem;
            }
            
            .welcome-section {
                padding: 1.5rem;
            }
            
            .welcome-section h2 {
                font-size: 1.5rem;
            }

            .main-content {
                padding: 1rem 0.5rem;
            }
            
            .chat-icon {
                top: 1rem;
                right: 3.5rem;
                width: 40px;
                height: 40px;
            }
            
            .chat-icon i {
                font-size: 1rem;
            }
        }

        /* Custom Scrollbar for main content */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--light-gray);
        }

        ::-webkit-scrollbar-thumb {
            background: var(--primary-blue);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--accent-yellow);
        }

        /* Message count badge styling */
.nav-link .badge {
    font-size: 0.75rem;
    padding: 0.25rem 0.5rem;
    border-radius: 50px;
    font-weight: 600;
    min-width: 20px;
    text-align: center;
    animation: pulse-badge 2s infinite;
}

@keyframes pulse-badge {
    0% { transform: scale(1); }
    50% { transform: scale(1.1); }
    100% { transform: scale(1); }
}

.nav-link:hover .badge {
    animation: none;
    transform: scale(1.05);
}

        /* Member Profile Picture Styles */
        .member-profile-container {
            position: relative;
            display: inline-block;
        }

        .member-profile-pic {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--primary-blue);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .member-profile-pic:hover {
            transform: scale(1.1);
            border-color: var(--accent-yellow);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        .member-default-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: var(--gradient-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 18px;
            border: 3px solid var(--primary-blue);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .member-default-avatar:hover {
            transform: scale(1.1);
            border-color: var(--accent-yellow);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        .leader-crown-indicator {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--accent-yellow);
            color: var(--text-dark);
            border-radius: 50%;
            width: 22px;
            height: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            border: 2px solid var(--white);
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }

        .member-info {
            flex: 1;
        }

        .member-name {
            font-weight: 600;
            color: var(--text-dark);
            font-size: 0.95rem;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .member-profile-pic,
            .member-default-avatar {
                width: 40px;
                height: 40px;
            }
            
            .leader-crown-indicator {
                width: 20px;
                height: 20px;
                font-size: 10px;
            }
            
            .member-name {
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <!-- Mobile Menu Button -->
    <button class="mobile-menu-btn" id="mobileMenuBtn">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="logo">
                <img src="../assets/images/mmaci_logo.png" alt="MMACI Logo">
            </div>
            <h5>Student Portal</h5>
        </div>
        <div class="sidebar-nav">
            <a href="dashboard.php" class="nav-link active">
                <i class="fas fa-home"></i> Dashboard
            </a>
            <a href="documents.php" class="nav-link">
                <i class="fas fa-file-alt"></i> Documents
            </a>
            <a href="search_documents.php" class="nav-link">
                <i class="fas fa-search"></i> Search Documents
            </a>
            <a href="grammarly_results.php" class="nav-link">
                <i class="fas fa-spell-check"></i> Tech-Base Results
                <?php if ($stats['grammarly_results'] > 0): ?>
                    <span class="badge bg-warning ms-auto"><?php echo $stats['grammarly_results']; ?></span>
                <?php endif; ?>
            </a>
            <a href="schedule.php" class="nav-link">
                <i class="fas fa-calendar"></i> Schedule
            </a>
            <a href="minutes.php" class="nav-link">
                <i class="fas fa-clipboard"></i> Minutes
                <?php if ($stats['minutes'] > 0): ?>
                    <span class="badge bg-warning ms-auto"><?php echo $stats['minutes']; ?></span>
                <?php endif; ?>
            </a>
            <a href="forms.php" class="nav-link">
                <i class="fas fa-file-signature"></i> Forms
            </a>
            
            <a href="checklist_wizard.php" class="nav-link">
                <i class="fas fa-tasks"></i> Checklist
                <?php if ($stats['checklist'] > 0): ?>
                    <span class="badge bg-warning ms-auto"><?php echo $stats['checklist']; ?></span>
                <?php endif; ?>
            </a>
            <a href="research_monitoring.php" class="nav-link">
                <i class="fas fa-clipboard-list"></i> Research Monitoring
                <?php if ($stats['research_monitoring'] > 0): ?>
                    <span class="badge bg-warning ms-auto"><?php echo $stats['research_monitoring']; ?></span>
                <?php endif; ?>
            </a>
            <a href="profile.php" class="nav-link">
                <i class="fas fa-user"></i> Profile
            </a>
           
            <a href="#" class="nav-link">
                <i class="fas fa-question-circle"></i>User Guide
            </a>
            <a href="../logout.php" class="nav-link text-danger">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Chat Icon -->
       
        
        <!-- Notification Bell -->
        <div class="notification-bell">
            <i class="fas fa-bell"></i>
            <?php
            // Get unread notifications count
            $stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$_SESSION['user_id']]);
            $unread_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
            if ($unread_count > 0): ?>
                <span class="notification-badge"><?php echo $unread_count; ?></span>
            <?php endif; ?>
            
            <!-- Notification Dropdown -->
            <div class="notification-dropdown">
                <?php
                $stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
                $stmt->execute([$_SESSION['user_id']]);
                $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                if (!empty($notifications)): 
                    foreach ($notifications as $notification): ?>
                        <div class="notification-item <?php echo $notification['is_read'] ? '' : 'unread'; ?>" 
                 data-notification-id="<?php echo $notification['id']; ?>"
                 data-notification-type="<?php echo htmlspecialchars($notification['type'] ?? 'system'); ?>"
                 data-notification-data="<?php echo htmlspecialchars($notification['data'] ?? ''); ?>"
                 style="cursor: pointer;" 
                 onclick="handleNotificationClick(<?php echo $notification['id']; ?>, '<?php echo htmlspecialchars($notification['type'] ?? 'system'); ?>', '<?php echo htmlspecialchars($notification['data'] ?? ''); ?>', this)">
                            <div class="d-flex align-items-start">
                                <i class="fas fa-info-circle me-3 mt-1" style="color: var(--primary-blue);"></i>
                                <div>
                                    <div class="notification-text"><?php echo htmlspecialchars($notification['message']); ?></div>
                                    <small class="time"><?php echo date('M j, Y g:i A', strtotime($notification['created_at'])); ?></small>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="p-3 text-center border-top">
                        <a href="notifications.php" class="btn btn-sm btn-primary">View All Notifications</a>
                    </div>
                <?php else: ?>
                    <div class="p-4 text-center text-muted">
                        <i class="fas fa-bell-slash mb-2" style="font-size: 2rem; opacity: 0.5;"></i>
                        <p class="mb-0">No notifications</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Welcome Section -->
        <div class="welcome-section">
            <div class="welcome-profile-picture">
                <?php if (!empty($user_data['profile_picture']) && file_exists('../uploads/profile_pictures/' . $user_data['profile_picture'])): ?>
                    <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($user_data['profile_picture']); ?>" 
                         alt="<?php echo htmlspecialchars(strtoupper($_SESSION['full_name'] ?? 'STUDENT')); ?>">
                <?php else: ?>
                    <div class="default-avatar">
                        <i class="fas fa-user"></i>
                    </div>
                <?php endif; ?>
            </div>
            <div class="welcome-content">
                <h2><?php echo htmlspecialchars(strtoupper($_SESSION['full_name'] ?? 'STUDENT')); ?></h2>
                <?php 
                // Use research_title from research_groups table or final_title from submissions
                $display_title = $user_data['research_title'] ?? $user_data['final_title_from_submission'] ?? null;
                $title_date = $user_data['final_title_date'] ?? $user_data['submission_date'] ?? null;
                
                if (!empty($display_title)): ?>
                    <div class="final-title-display mb-2">
                        <i class="fas fa-bookmark" style="color: var(--accent-yellow);"></i>
                        <span class="fw-bold text-white"><?php echo htmlspecialchars($display_title); ?></span>
                        <br>
                        <?php if ($title_date): ?>
                            <small class="text-white-50 ms-4">
                                Finalized on <?php echo date('M j, Y', strtotime($title_date)); ?>
                            </small>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            <!-- Date and ORCID Display -->
            <div class="date-display">
                <!-- Date Card -->
                <div class="date-card">
                    <i class="fas fa-calendar-alt"></i>
                    <div class="date-info">
                        <div class="current-date"><?php echo date('l, F j, Y'); ?></div>
                    </div>
                </div>
                
                <!-- ORCID Card (separate from date) -->
                <?php if (!empty($user_data['orcid'])): ?>
                <div class="orcid-card">
                    <i class="fa-solid fa-id-card"></i>
                    <div class="orcid-info">
                        <a href="https://orcid.org/<?php echo htmlspecialchars($user_data['orcid']); ?>" 
                           target="_blank">
                            <?php echo htmlspecialchars($user_data['orcid']); ?>
                        </a>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-8">
                <!-- Stats Overview -->
                <div class="dashboard-card">
                    <h4><i class="fas fa-chart-line"></i>Overview</h4>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="stat-card">
                                <i class="fas fa-building"></i>
                                <h5>Department</h5>
                                <p><?php echo htmlspecialchars($user_data['department_name'] ?? 'Not Assigned'); ?></p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-card">
                                <i class="fas fa-users"></i>
                                <h5>Research Group</h5>
                                <p><?php echo htmlspecialchars($user_data['group_name'] ?? 'Not Assigned'); ?></p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-card">
                                <i class="fas fa-file-alt"></i>
                                <h5>Total Documents</h5>
                                <p><?php echo $user_data['total_documents']; ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Research Group Information -->
                <?php if ($user_data && $user_data['group_name']): ?>
                <div class="dashboard-card">
                    <div class="info-header d-flex align-items-center mb-3">
                        <i class="fas fa-users me-3" style="color: var(--accent-yellow); font-size: 1.5rem;"></i>
                        <h4 class="mb-0" style="color: var(--primary-blue);">Research Group</h4>
                        <?php if ($is_leader): ?>
                            <span class="badge bg-warning ms-2">
                                <i class="fas fa-crown me-1"></i>Leader
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="info-content">
                        <p><strong>Group:</strong> <?php echo htmlspecialchars($user_data['group_name']); ?></p>
                        <p><strong>Group of members:</strong>
                            <?php if (!empty($group_members)): ?>
                                <ul class="list-unstyled mb-0 mt-2">
                                    <?php foreach ($group_members as $member): ?>
                        <li class="mb-2 d-flex align-items-center">
                            <div class="member-profile-container me-3">
                                <?php if (!empty($member['profile_picture']) && file_exists('../uploads/profile_pictures/' . $member['profile_picture'])): ?>
                                    <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($member['profile_picture']); ?>" 
                                         alt="<?php echo htmlspecialchars($member['full_name']); ?>" 
                                         class="member-profile-pic"
                                         title="<?php echo htmlspecialchars($member['full_name']); ?>">
                                <?php else: ?>
                                    <div class="member-default-avatar" title="<?php echo htmlspecialchars($member['full_name']); ?>">
                                        <i class="fas fa-user"></i>
                                    </div>
                                <?php endif; ?>
                                <?php if ($member['role'] === 'leader'): ?>
                                    <div class="leader-crown-indicator">
                                        <i class="fas fa-crown"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="member-info">
                                <span class="member-name"><?php echo htmlspecialchars(strtoupper($member['full_name'])); ?></span>
                                <?php if ($member['role'] === 'leader'): ?>
                                    <span class="badge bg-warning ms-2">
                                        <i class="fas fa-crown me-1"></i>Leader
                                    </span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <span class="text-muted">No members found</span>
                            <?php endif; ?>
                        </p>
                        <?php if ($is_leader): ?>
                            <div class="alert alert-info mt-2">
                                <i class="fas fa-info-circle me-2"></i>
                                As group leader, you can upload documents & 5 titles for your team.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Recent Documents -->
                <div class="dashboard-card">
                    <h4><i class="fas fa-file-text"></i>Recent Documents</h4>
                    <div class="table-responsive" style="max-height: 300px; overflow-y: auto;">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Type</th>
                                    <th>Status</th>
                                    <th>Submitted</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($recent_documents)): ?>
                                    <?php foreach ($recent_documents as $doc): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($doc['title']); ?></td>
                                        <td><?php echo htmlspecialchars($doc['document_type']); ?></td>
                                        <td>
                                            <?php
                                            $status = $doc['status'] ?? 'pending';
                                            $status_class = '';
                                            $status_text = '';
                                            
                                            switch ($status) {
                                                case 'approved':
                                                    $status_class = 'success';
                                                    $status_text = 'Approved';
                                                    break;
                                                case 'rejected':
                                                    $status_class = 'danger';
                                                    $status_text = 'Rejected';
                                                    break;
                                                case 'pending_advisor_review':
                                                    $status_class = 'info';
                                                    $status_text = 'Pending Advisor Review';
                                                    break;
                                                case 'pending_coordinator_review':
                                                    $status_class = 'warning';
                                                    $status_text = 'Pending Coordinator Review';
                                                    break;
                                                case 'advisor_approved':
                                                    $status_class = 'primary';
                                                    $status_text = 'Advisor Approved';
                                                    break;
                                                default:
                                                    $status_class = 'warning';
                                                    $status_text = 'Pending';
                                                    break;
                                            }
                                            ?>
                                            <span class="badge bg-<?php echo $status_class; ?>">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php 
                                            $date = $doc['submission_date'] ?? $doc['uploaded_at'] ?? $doc['created_at'];
                                            echo $date ? date('M j, Y', strtotime($date)) : 'N/A';
                                            ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-4">
                                            <i class="fas fa-file-alt mb-2" style="font-size: 2rem; opacity: 0.5;"></i>
                                            <p class="mb-0">No documents submitted yet</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-end mt-3">
                        <a href="documents.php" class="btn btn-primary">
                            <i class="fas fa-eye me-2"></i>View All Documents
                        </a>
                    </div>
                </div>

                <!-- Individual Oral Defense Results -->
                <?php if (!empty($individual_evaluations)): ?>
                <div class="dashboard-card">
                    <h4><i class="fas fa-user-graduate"></i>Individual Oral Defense Results</h4>
                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Defense Type</th>
                                    <th>Date</th>
                                    <th>Panelist</th>
                                    <th>Content</th>
                                    <th>Methodology</th>
                                    <th>Presentation</th>
                                    <th>Communication</th>
                                    <th>Defense</th>
                                    <th>Total Score</th>
                                    <th>Scaled Score</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($individual_evaluations as $eval): ?>
                                <tr>
                                    <td><span class="badge bg-primary"><?php echo ucfirst($eval['defense_type']); ?></span></td>
                                    <td><?php echo date('M j, Y', strtotime($eval['defense_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($eval['panelist_name']); ?></td>
                                    <td><?php echo number_format($eval['content_score'], 2); ?></td>
                                    <td><?php echo number_format($eval['methodology_score'], 2); ?></td>
                                    <td><?php echo number_format($eval['presentation_score'], 2); ?></td>
                                    <td><?php echo number_format($eval['communication_score'], 2); ?></td>
                                    <td><?php echo number_format($eval['defense_score'], 2); ?></td>
                                    <td><strong><?php echo number_format($eval['total_score'], 2); ?></strong></td>
                                    <td>
                                        <span class="badge <?php echo $eval['scaled_score'] >= 75 ? 'bg-success' : 'bg-warning'; ?>">
                                            <?php echo number_format($eval['scaled_score'], 2); ?>%
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Defense Results -->
                <div class="dashboard-card">
                    <h4><i class="fas fa-graduation-cap"></i>Defense Results</h4>
                    <?php
                    // Check if admin_minutes column exists
                    $admin_minutes_exists = false;
                    try {
                        $stmt = $conn->prepare("SHOW COLUMNS FROM defense_schedules LIKE 'admin_minutes'");
                        $stmt->execute();
                        $admin_minutes_exists = ($stmt->rowCount() > 0);
                    } catch (Exception $e) {
                        // Column doesn't exist, continue with fallback
                    }
                    
                    // Get defense results for the student's group - handle admin_minutes column existence
                    if ($admin_minutes_exists) {
                        $stmt = $conn->prepare("
                            SELECT ds.*, rg.group_name, rg.research_title, ds.admin_minutes
                            FROM defense_schedules ds
                            JOIN research_groups rg ON ds.group_id = rg.id
                            JOIN group_members gm ON gm.group_id = rg.id
                            WHERE gm.user_id = ? 
                            AND ds.defense_result IS NOT NULL
                            ORDER BY ds.defense_date DESC, ds.result_date DESC
                            LIMIT 1
                        ");
                    } else {
                        $stmt = $conn->prepare("
                            SELECT ds.*, rg.group_name, rg.research_title
                            FROM defense_schedules ds
                            JOIN research_groups rg ON ds.group_id = rg.id
                            JOIN group_members gm ON gm.group_id = rg.id
                            WHERE gm.user_id = ? 
                            AND ds.defense_result IS NOT NULL
                            ORDER BY ds.defense_date DESC, ds.result_date DESC
                            LIMIT 1
                        ");
                    }
                    $stmt->execute([$_SESSION['user_id']]);
                    $defense_result = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    // Get defense attempt history
                    $stmt = $conn->prepare("
                        SELECT 
                            COUNT(*) as total_attempts,
                            GROUP_CONCAT(CONCAT('Attempt ', attempt_number, ': ', defense_result) ORDER BY attempt_number SEPARATOR '<br>') as attempt_history
                        FROM defense_attempts da
                        JOIN group_members gm ON da.group_id = gm.group_id
                        WHERE gm.user_id = ?
                    ");
                    $stmt->execute([$_SESSION['user_id']]);
                    $attempt_data = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($defense_result): ?>
                        <div class="defense-result-card">
                            <h5 class="mb-3"><i class="fas fa-trophy me-2" style="color: var(--accent-yellow);"></i>Latest Defense Result</h5>
                            <div class="result-info">
                                <p><strong>Defense Type:</strong> 
                                    <span class="badge bg-info">
                                        <?php 
                                        $defense_type_display = match(strtoupper($defense_result['defense_type'])) {
                                            'TITLE_HEARING' => 'Title Hearing',
                                            'PROPOSAL' => 'Proposal Defense',
                                            'FINAL' => 'Final Defense',
                                            default => ucfirst(str_replace('_', ' ', $defense_result['defense_type']))
                                        };
                                        echo htmlspecialchars($defense_type_display);
                                        ?>
                                    </span>
                                </p>
                                <p><strong>Defense Date:</strong> <?php echo date('F d, Y', strtotime($defense_result['defense_date'])); ?></p>
                                <p><strong>Status:</strong> 
                                    <span class="badge <?php 
                                        echo match($defense_result['defense_result']) {
                                            'Passed' => 'bg-success',
                                            'Failed' => 'bg-danger',
                                            'Revision Required' => 'bg-warning text-dark',
                                            default => 'bg-secondary'
                                        };
                                    ?>">
                                        <?php echo htmlspecialchars($defense_result['defense_result']); ?>
                                    </span>
                                </p>
                                <?php if ($defense_result['feedback']): ?>
                                    <div class="feedback-section">
                                        <h6><i class="fas fa-comment-alt me-2"></i>Administrator Feedback:</h6>
                                        <p class="feedback-text"><?php echo nl2br(htmlspecialchars($defense_result['feedback'])); ?></p>
                                    </div>
                                <?php endif; ?>
                                <?php if ($admin_minutes_exists && !empty($defense_result['admin_minutes'])): ?>
                                    <div class="minutes-section mt-3">
                                        <h6><i class="fas fa-file-alt me-2"></i>Defense Minutes:</h6>
                                        <div class="minutes-preview">
                                            <?php 
                                            $preview = substr($defense_result['admin_minutes'], 0, 200);
                                            echo nl2br(htmlspecialchars($preview));
                                            if (strlen($defense_result['admin_minutes']) > 200) echo '...';
                                            ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <div class="mt-3">
                                    <a href="minutes.php" class="btn btn-primary btn-sm">
                                        <i class="fas fa-eye me-2"></i>View All Minutes
                                    </a>
                                </div>
                            </div>
                            <?php if ($attempt_data && $attempt_data['total_attempts'] > 0): ?>
                                <div class="attempt-history mt-3">
                                    <h6><i class="fas fa-history me-2"></i>Defense Attempt History</h6>
                                    <div class="attempt-details">
                                        <?php echo $attempt_data['attempt_history']; ?>
                                    </div>
                                    <small class="text-muted">Total Attempts: <?php echo $attempt_data['total_attempts']; ?></small>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-clipboard-list mb-3" style="font-size: 3rem; color: var(--text-light); opacity: 0.5;"></i>
                            <p class="text-muted mb-0">No defense results available yet.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-4">
                <!-- Quick Actions -->
                <div class="dashboard-card">
                    <h4><i class="fas fa-bolt"></i>Quick Actions</h4>
                    <div class="d-grid gap-3">
                        <a href="submit_document.php" class="btn btn-primary">
                            <i class="fas fa-upload me-2"></i>Submit Document
                        </a>
                        <a href="forms.php" class="btn btn-outline-primary">
                            <i class="fas fa-file-alt me-2"></i>View Forms
                        </a>
                        <a href="checklist_wizard.php" class="btn btn-outline-primary">
                            <i class="fas fa-tasks me-2"></i>View Checklist
                        </a>
                    </div>
                </div>

                <!-- Upcoming Schedules -->
                <div class="dashboard-card">
                    <h4><i class="fas fa-calendar-alt"></i>Upcoming Schedules</h4>
                    <?php if (empty($upcoming_schedules)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-calendar-times mb-3" style="font-size: 3rem; color: var(--text-light); opacity: 0.5;"></i>
                            <p class="text-muted mb-0">No upcoming schedules</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($upcoming_schedules as $schedule): ?>
                            <div class="schedule-item">
                                <div class="schedule-title">
                                    <?php echo htmlspecialchars($schedule['title'] ?? 'Defense Schedule'); ?>
                                </div>
                                <div class="schedule-department">
                                    <i class="fas fa-building"></i>
                                    <?php echo htmlspecialchars($schedule['department_name'] ?? 'Department Not Set'); ?>
                                </div>
                                <div class="schedule-date">
                                    <i class="fas fa-calendar-alt"></i>
                                    <?php echo date('M j, Y', strtotime($schedule['defense_date'])); ?>
                                </div>
                                <div class="schedule-date">
                                    <i class="fas fa-clock"></i>
                                    <?php echo date('g:i A', strtotime($schedule['defense_time'])); ?>
                                </div>
                                <?php if (!empty($schedule['venue'])): ?>
                                    <div class="schedule-venue">
                                        <i class="fas fa-map-marker-alt"></i>
                                        <?php echo htmlspecialchars($schedule['venue']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <div class="text-end mt-3">
                            <a href="schedule.php" class="btn btn-primary btn-sm">
                                <i class="fas fa-calendar me-2"></i>View All Schedules
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Function to handle notification click with intelligent navigation
        function handleNotificationClick(notificationId, notificationType, notificationData, notificationElement) {
            // First mark as read
            markNotificationAsRead(notificationId, notificationElement);
            
            // Then navigate to appropriate destination
            setTimeout(() => {
                const destination = getNotificationDestination(notificationType, notificationData, notificationElement);
                if (destination) {
                    window.location.href = destination;
                }
            }, 300); // Small delay to allow mark as read to complete
        }
        
        // Enhanced function to determine destination based on notification content
        function getNotificationDestination(type, data, notificationElement) {
            // Get the notification message text
            const messageElement = notificationElement.querySelector('.notification-text');
            const messageText = messageElement ? messageElement.textContent.toLowerCase() : '';
            
            let parsedData = {};
            try {
                if (data && data.trim() !== '') {
                    parsedData = JSON.parse(data);
                }
            } catch (e) {
                console.log('Could not parse notification data:', data);
            }
            
            // Check message content for specific keywords first
            if (messageText.includes('message from admin') || 
                messageText.includes('new message') || 
                messageText.includes('message from') ||
                type === 'message') {
                return 'chat.php';
            }
            
            if (messageText.includes('grammarly result') || 
                messageText.includes('grammarly') ||
                messageText.includes('grammar check') ||
                type === 'grammarly_result') {
                return 'grammarly_results.php';
            }
            
            if (messageText.includes('defense') && 
                (messageText.includes('scheduled') || messageText.includes('hearing'))) {
                return 'schedule.php';
            }
            
            if (messageText.includes('form') || 
                messageText.includes('document') && messageText.includes('available')) {
                return 'forms.php';
            }
            
            if (messageText.includes('document') && 
                (messageText.includes('approved') || messageText.includes('rejected') || messageText.includes('status'))) {
                return 'documents.php';
            }
            
            if (messageText.includes('assigned to group') || 
                messageText.includes('group')) {
                return 'notifications.php';
            }
            
            if (messageText.includes('minutes') || 
                messageText.includes('meeting')) {
                return 'minutes.php';
            }
            
            if (messageText.includes('checklist')) {
                return 'checklist.php';
            }
            
            // Fallback to type-based navigation
            switch (type) {
                case 'schedule':
                case 'defense':
                    return 'schedule.php';
                
                case 'form':
                    return 'forms.php';
                
                case 'document':
                case 'document_status':
                    return 'documents.php';
                
                case 'grade':
                case 'grammarly_result':
                    return 'grammarly_results.php';
                
                case 'message':
                    return 'chat.php';
                
                case 'minutes_submitted':
                    return 'minutes.php';
                
                case 'meeting':
                    return 'schedule.php';
                
                case 'group':
                    return 'research_group.php';
                
                case 'checklist':
                    return 'checklist.php';
                
                case 'system':
                default:
                    // For system notifications or unknown types, go to notifications page
                    return 'notifications.php';
            }
        }

        // Function to mark notification as read (existing function with minor updates)
        function markNotificationAsRead(notificationId, notificationElement) {
            // Only mark as read if it's unread
            if (!notificationElement.classList.contains('unread')) {
                return;
            }

            fetch('mark_notification_read.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'notification_id=' + encodeURIComponent(notificationId)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Remove unread class
                    notificationElement.classList.remove('unread');
                    
                    // Update notification badge
                    const notificationBadge = document.querySelector('.notification-badge');
                    if (data.unread_count > 0) {
                        if (notificationBadge) {
                            notificationBadge.textContent = data.unread_count;
                        }
                    } else {
                        // Remove badge if no unread notifications
                        if (notificationBadge) {
                            notificationBadge.remove();
                        }
                    }
                    
                    // Add visual feedback
                    notificationElement.style.opacity = '0.7';
                    setTimeout(() => {
                        notificationElement.style.opacity = '1';
                    }, 200);
                } else {
                    console.error('Failed to mark notification as read:', data.message);
                }
            })
            .catch(error => {
                console.error('Error marking notification as read:', error);
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            const notificationBell = document.querySelector('.notification-bell');
            const notificationDropdown = document.querySelector('.notification-dropdown');
            const sidebar = document.querySelector('.sidebar');
            const sidebarOverlay = document.querySelector('.sidebar-overlay');
            const mobileMenuBtn = document.querySelector('.mobile-menu-btn');

            // Notification functionality
            if (notificationBell && notificationDropdown) {
                notificationBell.addEventListener('click', function(e) {
                    e.stopPropagation();
                    notificationDropdown.style.display = notificationDropdown.style.display === 'block' ? 'none' : 'block';
                });

                document.addEventListener('click', function(e) {
                    if (!notificationDropdown.contains(e.target)) {
                        notificationDropdown.style.display = 'none';
                    }
                });
            }

            // Mobile menu functionality
            if (mobileMenuBtn && sidebar && sidebarOverlay) {
                mobileMenuBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    sidebar.classList.toggle('show');
                    sidebarOverlay.classList.toggle('show');
                });
                
                sidebarOverlay.addEventListener('click', function() {
                    sidebar.classList.remove('show');
                    sidebarOverlay.classList.remove('show');
                });
                
                // Close sidebar when clicking outside on mobile
                document.addEventListener('click', function(e) {
                    if (window.innerWidth <= 992 && 
                        !sidebar.contains(e.target) && 
                        !mobileMenuBtn.contains(e.target)) {
                        sidebar.classList.remove('show');
                        sidebarOverlay.classList.remove('show');
                    }
                });
            }
            
            // Force scrollbar visibility
            if (sidebar) {
                sidebar.style.overflowY = 'auto';
                sidebar.style.overflowX = 'hidden';
                
                // Add content to test scrollbar if needed
                const navLinks = sidebar.querySelectorAll('.nav-link');
                if (navLinks.length > 0) {
                    // Force recalculation of scrollbar
                    setTimeout(() => {
                        sidebar.style.height = '100vh';
                        sidebar.scrollTop = 0;
                    }, 100);
                }
            }
        });

        // Additional fix for scrollbar visibility
        window.addEventListener('resize', function() {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar) {
                sidebar.style.overflowY = 'auto';
            }
        });
    </script>
</body>
</html>