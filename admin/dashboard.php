<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Update user activity on each page load
if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Include PageVisitTracker for navigation counts
require_once('../includes/page_visit_tracker.php');
$pageTracker = new PageVisitTracker($conn);
$admin_id = $_SESSION['user_id'];

// Get total count of research groups
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM research_groups WHERE status != 'deleted' OR status IS NULL");
$stmt->execute();
$research_groups_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Get total count of panelists
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'panelist'");
$stmt->execute();
$panelists_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Get upcoming defenses
$stmt = $conn->prepare("SELECT COUNT(*) as count 
                       FROM defense_schedules 
                      WHERE defense_date >= CURRENT_DATE
                        AND (status IS NULL OR status != 'completed')");
$stmt->execute();
$upcoming_defenses_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Get total submissions
$stmt = $conn->prepare("
    SELECT COUNT(DISTINCT d.id) as count 
    FROM documents d
    INNER JOIN research_groups rg ON d.group_id = rg.id
");
$stmt->execute();
$total_submissions = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Get pending documents count
$stmt = $conn->prepare("
    SELECT COUNT(DISTINCT d.id) as count 
    FROM documents d
    INNER JOIN research_groups rg ON d.group_id = rg.id
    WHERE COALESCE(d.status, 'pending') = 'pending'
");
$stmt->execute();
$pending_documents_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Get pending endorsements count
$stmt = $conn->prepare("
    SELECT COUNT(*) as count 
    FROM coordinator_assessments ca
    INNER JOIN research_groups rg ON ca.group_id = rg.id
    WHERE ca.endorsement_status = 'endorsed_to_admin'
");
$stmt->execute();
$pending_endorsements_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Get approved endorsements count
$stmt = $conn->prepare("
    SELECT COUNT(*) as count 
    FROM coordinator_assessments ca
    INNER JOIN research_groups rg ON ca.group_id = rg.id
    WHERE ca.endorsement_status = 'admin_approved'
");
$stmt->execute();
$approved_endorsements_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Calculate navigation counts for admin dashboard
// 1. Research Titles - Count groups with pending title submissions
$research_titles_count = $pageTracker->getUnviewedCount(
    $admin_id, 
    'research_titles', 
    "SELECT COUNT(DISTINCT group_id) as count FROM student_title_submissions WHERE approval_status = 'pending'",
    [],
    'admin'
);

// 2. View Documents - Count pending documents
$view_documents_count = $pageTracker->getUnviewedCount(
    $admin_id, 
    'view_documents', 
    "SELECT COUNT(*) as count FROM documents WHERE status = 'pending' OR status = 'admin_review'",
    [],
    'admin'
);

// 3. Scanned Documents - Count pending scanned documents
$scanned_documents_count = $pageTracker->getUnviewedCount(
    $admin_id, 
    'scanned_documents', 
    "SELECT COUNT(*) as count FROM documents WHERE submission_type = 'scanned' AND status = 'pending'",
    [],
    'admin'
);

// Get recent endorsements for display
$stmt = $conn->prepare("
    SELECT 
        rg.group_name,
        rg.research_title,
        d.name as department_name,
        COALESCE(ca.endorsement_date, ca.assessment_date) as endorsement_date,
        ca.endorsed_by,
        u.full_name as coordinator_name
    FROM coordinator_assessments ca
    INNER JOIN research_groups rg ON ca.group_id = rg.id
    INNER JOIN users u ON ca.endorsed_by = u.id
    LEFT JOIN departments d ON rg.department_id = d.id
    WHERE ca.endorsement_status = 'endorsed_to_admin'
    ORDER BY COALESCE(ca.endorsement_date, ca.assessment_date) DESC
    LIMIT 5
");
$stmt->execute();
$recent_endorsements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get upcoming schedules
$stmt = $conn->prepare("
    SELECT 
        ds.defense_date,
        ds.defense_time,
        ds.defense_type,
        ds.venue,
        rg.group_name,
        rg.research_title,
        GROUP_CONCAT(u.full_name) as panelists
    FROM defense_schedules ds
    JOIN research_groups rg ON ds.group_id = rg.id
    LEFT JOIN panel_assignments pa ON ds.id = pa.defense_id
    LEFT JOIN users u ON pa.panelist_id = u.id
    WHERE ds.defense_date >= CURRENT_DATE
        AND (ds.status IS NULL OR ds.status != 'completed')
    GROUP BY ds.id
    ORDER BY ds.defense_date ASC, ds.defense_time ASC
    LIMIT 5
");
$stmt->execute();
$upcoming_schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get pending meetings count
$stmt = $conn->prepare("
    SELECT COUNT(*) as count 
    FROM meeting_requests 
    WHERE status = 'pending'
");
$stmt->execute();
$pending_meetings_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Get unread messages count for admin
$stmt = $conn->prepare("
    SELECT COUNT(*) as count 
    FROM messages m
    INNER JOIN users u ON m.sender_id = u.id
    WHERE m.receiver_id = ? AND u.role = 'student' AND m.is_read = 0
");
$stmt->execute([$_SESSION['user_id']]);
$unread_messages_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Research Repository System</title>
    <!-- Favicon -->
    <link rel="icon" href="../assets/images/mmaci_logo.png" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #1E40AF;
            --light-blue: #1E40AF;
            --dark-blue: #1E40AF;
            --navy-blue: #1e293b;
            --gold: #fbbf24;
            --dark-gold: #d97706;
            --light-gold: #fef3c7;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-gray: #64748b;
            --success: #1E40AF;
            --warning: #1E40AF;
            --danger: #ef4444;
            --info: #1E40AF;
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
            margin: 0;
            padding: 0;
        }

        .sidebar {
            background: var(--white);
            border-right: 3px solid var(--gold);
            min-height: 100vh;
            max-height: 100vh;
            padding: 0;
            margin: 0;
            position: fixed;
            width: 280px;
            left: 0;
            top: 0;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            overflow-y: auto;
            overflow-x: hidden;
            z-index: 1000;
            scrollbar-width: thin;
            scrollbar-color: var(--gold) var(--light-gray);
        }

        /* Custom scrollbar styling */
        .sidebar::-webkit-scrollbar {
            width: 8px;
            background: transparent;
        }

        .sidebar::-webkit-scrollbar-track {
            background: var(--light-gray);
            border-radius: 4px;
            margin: 4px 0;
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: linear-gradient(180deg, var(--gold) 0%, var(--dark-gold) 100%);
            border-radius: 4px;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .sidebar::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(180deg, var(--dark-gold) 0%, #b45309 100%);
        }

        /* Logo section */
        .logo {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
            color: var(--white);
            padding: 2rem 1.5rem;
            text-align: center;
            border-bottom: 4px solid var(--gold);
            margin: 0;
            position: relative;
            overflow: hidden;
        }

        .logo::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(251, 191, 36, 0.1) 0%, transparent 70%);
            animation: pulse 3s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.1); opacity: 0.8; }
        }

        .logo i {
            color: var(--gold);
            margin-bottom: 0.5rem;
            position: relative;
            z-index: 2;
            filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.3));
        }

        .logo h5 {
            color: var(--white);
            margin: 0;
            font-weight: 700;
            font-size: 1.1rem;
            position: relative;
            z-index: 2;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
        }

        /* Navigation styling */
        .sidebar nav {
            padding: 1.5rem 1rem 2rem 1rem;
            margin: 0;
        }

        .nav-link {
            color: var(--text-dark) !important;
            border: none;
            margin: 0.2rem 0;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            padding: 1rem 1.2rem;
            border-radius: 12px;
            font-weight: 500;
            display: flex;
            align-items: center;
            text-decoration: none;
            position: relative;
            overflow: hidden;
            border-left: 4px solid transparent;
        }

        .nav-link::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(251, 191, 36, 0.1), transparent);
            transition: left 0.5s ease;
        }

        .nav-link:hover::before {
            left: 100%;
        }

        .nav-link i {
            width: 20px;
            margin-right: 1rem;
            color: var(--text-gray);
            transition: all 0.3s ease;
            font-size: 1.1rem;
        }

        .nav-link:hover {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
            color: var(--white) !important;
            transform: translateX(8px);
            border-left: 4px solid var(--gold);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }

        .nav-link:hover i {
            color: var(--gold);
            transform: scale(1.1);
        }

        .nav-link.active {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
            color: var(--white) !important;
            border-left: 4px solid var(--gold);
            box-shadow: 0 4px 15px rgba(0, 86, 179, 0.4);
            transform: translateX(4px);
        }

        .nav-link.active i {
            color: var(--gold);
            transform: scale(1.1);
        }

        .nav-link.text-danger:hover {
            background: linear-gradient(135deg, var(--danger) 0%, #dc2626 100%);
            color: var(--white) !important;
            border-left: 4px solid #fca5a5;
        }

        .nav-link.text-danger:hover i {
            color: #fca5a5;
        }

        /* Main content adjustments */
        .main-content {
            margin-left: 280px;
            padding: 2rem;
            min-height: 100vh;
            width: calc(100% - 280px);
            transition: all 0.3s ease;
        }

        /* Enhanced responsive design */
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                position: relative;
                min-height: auto;
                max-height: none;
                left: 0;
                top: 0;
                box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            }
            
            .main-content {
                margin-left: 0;
                padding: 1rem;
                width: 100%;
            }
            
            .nav-link {
                padding: 0.8rem 1rem;
            }
            
            .logo {
                padding: 1.5rem 1rem;
            }
            
            .sidebar nav {
                padding: 1rem;
            }
        }

        /* Add subtle animation for sidebar entrance */
        @keyframes slideInLeft {
            from {
                transform: translateX(-100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        .sidebar {
            animation: slideInLeft 0.3s ease-out;
        }
        .dashboard-header {
            background: var(--white);
            padding: 1.5rem 2rem;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            border-left: 4px solid var(--gold);
        }

        .dashboard-header h2 {
            color: var(--primary-blue);
            margin: 0;
            font-weight: 700;
        }

        .dashboard-date {
            background: var(--primary-blue);
            color: var(--white);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 500;
            font-size: 0.875rem;
        }

        .dashboard-date i {
            color: var(--gold);
            margin-right: 0.5rem;
        }

        .stats-card {
            background: var(--white);
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            margin-bottom: 1.5rem;
            overflow: hidden;
        }

        .stats-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .stats-card .card-body {
            padding: 1.5rem;
        }

        .stats-card.primary {
            border-left: 4px solid var(--primary-blue);
        }

        .stats-card.success {
            border-left: 4px solid var(--success);
        }

        .stats-card.warning {
            border-left: 4px solid var(--primary-blue);
            background: linear-gradient(135deg, rgba(30, 64, 175, 0.05), rgba(30, 64, 175, 0.1));
        }

        .stats-card.warning .card-text {
            color: var(--primary-blue);
        }

        .stats-card.warning i {
            color: var(--primary-blue);
        }

        .stats-card.info {
            border-left: 4px solid var(--info);
        }

        .stats-card .card-title {
            color: var(--text-gray);
            font-weight: 700;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 0.5rem;
        }

        .stats-card .card-text {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0;
            color: var(--text-dark);
        }

        .stats-card.primary .card-text {
            color: var(--primary-blue);
        }

        .stats-card.success .card-text {
            color: var(--success);
        }

        .stats-card.warning .card-text {
            color: var(--primary-blue);

        }

        .stats-card.info .card-text {
            color: var(--info);
        }

        .stats-card.danger {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            border-left: 4px solid var(--danger);
        }

        .stats-card.danger .card-title {
            color: var(--danger);
        }

        .stats-card.danger .card-text {
            color: var(--danger);
        }

        .stats-card.danger i {
            color: var(--danger);
        }

        .activity-card {
            background: var(--white);
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .activity-card .card-header {
            background: var(--primary-blue);
            color: var(--white);
            border: none;
            padding: 1.5rem 2rem;
        }

        .activity-card .card-header h4 {
            margin: 0;
            font-weight: 600;
            font-size: 1.125rem;
        }

        .activity-card .card-header i {
            color: var(--gold);
            margin-right: 0.5rem;
        }

        .activity-item {
            border-bottom: 1px solid var(--border-gray);
            padding: 1rem;
            transition: all 0.2s ease;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-item:hover {
            background: var(--light-gray);
            border-left: 4px solid var(--gold);
        }

        .activity-item h6 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .activity-item h6 i {
            color: var(--gold);
            margin-right: 0.5rem;
        }

        .activity-item p {
            color: var(--text-dark);
            margin-bottom: 0.5rem;
            font-weight: 500;
        }

        .activity-item strong {
            color: var(--primary-blue);
        }

        .activity-item small {
            color: var(--text-gray);
            display: block;
            margin-bottom: 0.25rem;
        }

        .activity-item small i {
            color: var(--gold);
            margin-right: 0.5rem;
        }

        .chart-container {
            position: relative;
            height: 350px;
            padding: 1rem;
        }

        .badge.bg-warning {
            background-color: var(--gold) !important;
            color: var(--text-dark) !important;
        }

        .nav-link .badge {
            font-size: 0.7rem;
            padding: 0.25rem 0.5rem;
        }

        /* Enhanced System Overview Styles */
        .system-overview-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
        }

        .system-overview-card .card-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
            border-bottom: 3px solid var(--gold);
        }

        .chart-title h5 {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 1.2rem;
        }

        .custom-bar-chart {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            height: 280px;
            padding: 20px 10px;
            background: linear-gradient(180deg, #f8fafc 0%, #ffffff 100%);
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            position: relative;
        }

        .custom-bar-chart::before {
            content: '';
            position: absolute;
            bottom: 60px;
            left: 10px;
            right: 10px;
            height: 1px;
            background: linear-gradient(90deg, transparent 0%, #e2e8f0 20%, #e2e8f0 80%, transparent 100%);
        }

        .bar-item {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            margin: 0 8px;
        }

        .bar-container {
            width: 100%;
            height: 200px;
            display: flex;
            align-items: flex-end;
            justify-content: center;
            margin-bottom: 15px;
            position: relative;
        }

        .bar {
            width: 60px;
            min-height: 20px;
            border-radius: 8px 8px 4px 4px;
            position: relative;
            transition: all 0.6s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            animation: barGrow 1.2s ease-out;
        }

        @keyframes barGrow {
            from {
                height: 0;
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }

        .bar:hover {
            transform: translateY(-4px) scale(1.05);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.2);
        }

        .bar-gold {
            background: linear-gradient(180deg, #fbbf24 0%, #f59e0b 100%);
            border: 2px solid #d97706;
        }

        .bar-blue {
            background: linear-gradient(180deg, #0ea5e9 0%, #0284c7 100%);
            border: 2px solid #0369a1;
        }

        .bar-primary {
            background: linear-gradient(180deg, #3b82f6 0%, #2563eb 100%);
            border: 2px solid #1d4ed8;
        }

        .bar-danger {
            background: linear-gradient(180deg, #ef4444 0%, #dc2626 100%);
            border: 2px solid #b91c1c;
        }

        .bar-warning {
            background: linear-gradient(135deg, var(--gold) 0%, var(--dark-gold) 100%);
        }

        .bar-value {
            color: white;
            font-weight: 700;
            font-size: 1.1rem;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }

        .bar-label {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-dark);
            text-align: center;
            line-height: 1.3;
            max-width: 80px;
            word-wrap: break-word;
            margin-top: 8px;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .custom-bar-chart {
                height: 240px;
                padding: 15px 5px;
            }
            
            .bar-container {
                height: 160px;
            }
            
            .bar {
                width: 45px;
            }
            
            .bar-label {
                font-size: 0.75rem;
                max-width: 60px;
            }
            
            .bar-value {
                font-size: 0.95rem;
            }
        }


        /* Update the mobile media query around line 195 */
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                position: relative;
                min-height: auto;
                max-height: none; /* Remove height restriction */
                overflow-y: visible; /* Allow natural scrolling */
            }
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
            
            /* Hide complex scrollbar styling on mobile */
            .sidebar::-webkit-scrollbar {
                display: block;
            }
        }
        .dashboard-header {
            padding: 1rem;
        }
        .stats-card .card-body {
            padding: 1rem;
        }
    

    .main-content::-webkit-scrollbar {
        width: 8px;
    }

    .main-content::-webkit-scrollbar-track {
        background: var(--light-gray);
    }

    .main-content::-webkit-scrollbar-thumb {
        background: var(--gold);
        border-radius: 4px;
    }
</style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <img src="../assets/images/mmaci_logo.png" alt="MMACI Logo" style="width: 80px; height: 80px; margin-bottom: 0.5rem; border-radius: 8px;">
            <h5>Research Admin</h5>
        </div>
        <nav class="mt-3">
            <a href="dashboard.php" class="nav-link active">
                <i class="fas fa-home"></i> Dashboard
            </a>
            
            <a href="manage_users.php" class="nav-link">
                <i class="fas fa-user-cog"></i> Manage Users
            </a>
            
            
            
            <a href="manage_final_titles_enhanced.php" class="nav-link">
                <i class="fas fa-trophy"></i> Research Titles
                <?php if ($research_titles_count > 0): ?>
                    <span class="badge bg-warning text-dark"><?php echo $research_titles_count; ?></span>
                <?php endif; ?>
            </a>
            
            <a class="nav-link" href="view_documents.php">
                <i class="fas fa-file-alt"></i> View Documents
                <?php if ($view_documents_count > 0): ?>
                    <span class="badge bg-warning text-dark"><?php echo $view_documents_count; ?></span>
                <?php endif; ?>
            </a>
            
            <a class="nav-link" href="view_scanned_documents.php">
                <i class="fas fa-file-pdf"></i> Scanned Documents
                <?php if ($scanned_documents_count > 0): ?>
                    <span class="badge bg-warning text-dark"><?php echo $scanned_documents_count; ?></span>
                <?php endif; ?>
            </a>
            
            
            <a href="manage_checklist.php" class="nav-link">
                <i class="fas fa-handshake"></i> Manage Checklist
            </a>
            
            <a href="scheduling.php" class="nav-link">
                <i class="fas fa-calendar"></i> Scheduling
            </a>
            
            <!-- Additional menu items -->
            
            
            <a href="ranking.php" class="nav-link">
                <i class="fas fa-chart-bar"></i> Ranking
            </a>
            <a href="forms-management.php" class="nav-link">
                <i class="fas fa-file-alt"></i> Forms Management
            </a>
           
            <a href="publish_pdf.php" class="nav-link">
                <i class="fas fa-file-pdf"></i> Publish PDFs
            </a>
            <a href="tech_based.php" class="nav-link">
                <i class="fas fa-microchip"></i> Tech-Based
            </a>
            <a href="group_assessment_results.php" class="nav-link">
                <i class="fas fa-clipboard-check"></i> Group Assessment Results
            </a>
            <a href="individual_assessment_results.php" class="nav-link">
                <i class="fas fa-user-check"></i> Individual Assessment Results
            </a>
            
            <a href="panelist_attendance.php" class="nav-link">
                <i class="fas fa-user-check"></i> Panelist Attendance
            </a>
            <a href="#" class="nav-link">
                <i class="fas fa-question-circle"></i> User Guide
            </a>
            <a href="../logout.php" class="nav-link mt-4 text-danger">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </nav>
    </div>

    <div class="main-content">
        <div class="container-fluid">
            <div class="dashboard-header d-flex justify-content-between align-items-center">
                <h2>Dashboard Overview</h2>
                <div class="dashboard-date">
                    <i class="far fa-calendar-alt"></i>
                    <?php echo date('l, F j, Y'); ?>
                </div>
            </div>
            
            <!-- Statistics Cards -->
            <div class="row">
                <div class="col-md-3">
                    <div class="stats-card primary">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title">Research Groups</h5>
                                    <h2 class="card-text"><?php echo $research_groups_count; ?></h2>
                                </div>
                                <i class="fas fa-users fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card success">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title">Panelists</h5>
                                    <h2 class="card-text"><?php echo $panelists_count; ?></h2>
                                </div>
                                <i class="fas fa-user-tie fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card warning">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title">Upcoming Defenses</h5>
                                    <h2 class="card-text"><?php echo $upcoming_defenses_count; ?></h2>
                                </div>
                                <i class="fas fa-calendar-alt fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card info">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 class="card-title">Total Submissions</h5>
                                    <h2 class="card-text"><?php echo $total_submissions; ?></h2>
                                </div>
                                <i class="fas fa-file-alt fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        

            <!-- Chart and Upcoming Schedule -->
            <div class="row">
                <div class="col-md-6">
                    <div class="activity-card system-overview-card">
                        <div class="card-header">
                            <h4><i class="fas fa-chart-bar"></i>System Overview</h4>
                        </div>
                        <div class="card-body p-4">
                            <div class="chart-title mb-4">
                                <h5 class="text-center mb-0">Live System Data Overview</h5>
                                <p class="text-center text-muted small mb-0">Real-time statistics dashboard</p>
                            </div>
                            
                            <!-- Custom Bar Chart -->
                            <div class="custom-bar-chart">
                                <div class="bar-item">
                                    <div class="bar-label">Upcoming Defenses</div>
                                    <div class="bar-container">
                                        <div class="bar bar-gold" style="height: <?php echo min(($upcoming_defenses_count / max($upcoming_defenses_count, $total_submissions, $research_groups_count, $pending_documents_count, 1)) * 100, 100); ?>%">
                                            <span class="bar-value"><?php echo $upcoming_defenses_count; ?></span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="bar-item">
                                    <div class="bar-label">Total Submissions</div>
                                    <div class="bar-container">
                                        <div class="bar bar-blue" style="height: <?php echo min(($total_submissions / max($upcoming_defenses_count, $total_submissions, $research_groups_count, $pending_documents_count, 1)) * 100, 100); ?>%">
                                            <span class="bar-value"><?php echo $total_submissions; ?></span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="bar-item">
                                    <div class="bar-label">Research Groups</div>
                                    <div class="bar-container">
                                        <div class="bar bar-primary" style="height: <?php echo min(($research_groups_count / max($upcoming_defenses_count, $total_submissions, $research_groups_count, $pending_documents_count, 1)) * 100, 100); ?>%">
                                            <span class="bar-value"><?php echo $research_groups_count; ?></span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="bar-item">
                                    <div class="bar-label">Pending Documents</div>
                                    <div class="bar-container">
                                        <div class="bar bar-danger" style="height: <?php echo min(($pending_documents_count / max($upcoming_defenses_count, $total_submissions, $research_groups_count, $pending_documents_count, 1)) * 100, 100); ?>%">
                                            <span class="bar-value"><?php echo $pending_documents_count; ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="activity-card">
                        <div class="card-header">
                            <h4><i class="fas fa-calendar-check"></i>Upcoming Schedule</h4>
                        </div>
                        <div class="card-body p-0">
                            <?php if (empty($upcoming_schedules)): ?>
                                <div class="activity-item text-center">
                                    <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">No upcoming defenses scheduled</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($upcoming_schedules as $schedule): ?>
                                    <div class="activity-item">
                                        <h6>
                                            <i class="fas fa-graduation-cap"></i>
                                            <?php echo htmlspecialchars($schedule['defense_type']); ?> Defense
                                        </h6>
                                        <p>
                                            <strong><?php echo htmlspecialchars($schedule['group_name']); ?></strong> - 
                                            <?php echo htmlspecialchars($schedule['research_title']); ?>
                                        </p>
                                        <small>
                                            <i class="far fa-calendar"></i>
                                            Date: <?php echo date('M d, Y', strtotime($schedule['defense_date'])); ?>
                                        </small>
                                        <?php if (!empty($schedule['defense_time'])): ?>
                                        <small>
                                            <i class="far fa-clock"></i>
                                            Time: <?php echo date('g:i A', strtotime($schedule['defense_time'])); ?>
                                        </small>
                                        <?php endif; ?>
                                        <?php if (!empty($schedule['venue'])): ?>
                                        <small>
                                            <i class="fas fa-map-marker-alt"></i>
                                            Venue: <?php echo htmlspecialchars($schedule['venue']); ?>
                                        </small>
                                        <?php endif; ?>
                                        <small>
                                            <i class="fas fa-users"></i>
                                            Panelists: <?php echo htmlspecialchars($schedule['panelists'] ?? 'Not assigned'); ?>
                                        </small>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Endorsements Section -->
            <?php if (!empty($recent_endorsements)): ?>
            <div class="row mt-4">
                <div class="col-12">
                    <div class="activity-card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h4><i class="fas fa-stamp"></i>Recent Coordinator Endorsements</h4>
                            <a href="endorsement_management.php" class="btn btn-sm btn-primary">
                                <i class="fas fa-eye"></i> View All
                            </a>
                        </div>
                        <div class="card-body p-0">
                            <?php foreach ($recent_endorsements as $endorsement): ?>
                                <div class="activity-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6>
                                                <i class="fas fa-users"></i>
                                                <?php echo htmlspecialchars($endorsement['group_name']); ?>
                                            </h6>
                                            <p class="mb-1">
                                                <strong>Research Title:</strong> 
                                                <?php echo htmlspecialchars($endorsement['research_title']); ?>
                                            </p>
                                            <small class="text-muted">
                                                <i class="fas fa-user"></i>
                                                Endorsed by: <?php echo htmlspecialchars($endorsement['coordinator_name']); ?>
                                                <span class="mx-2">|</span>
                                                <i class="fas fa-building"></i>
                                                Department: <?php echo htmlspecialchars($endorsement['department_name'] ?? 'Not specified'); ?>
                                                <span class="mx-2">|</span>
                                                <i class="far fa-calendar"></i>
                                                <?php echo date('M d, Y g:i A', strtotime($endorsement['endorsement_date'])); ?>
                                            </small>
                                        </div>
                                        <div>
                                            <span class="badge bg-warning">
                                                <i class="fas fa-clock"></i> Pending Review
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>