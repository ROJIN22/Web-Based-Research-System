<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get user's name if not already in session
if (!isset($_SESSION['first_name']) || !isset($_SESSION['last_name'])) {
    $stmt = $conn->prepare("
        SELECT first_name, last_name, profile_picture 
        FROM users 
        WHERE id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        $_SESSION['first_name'] = $user['first_name'];
        $_SESSION['last_name'] = $user['last_name'];
        $_SESSION['profile_picture'] = $user['profile_picture'];
    }
}

// Pagination settings
$items_per_page = 5;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $items_per_page;

// Get total count of assigned groups (excluding successfully defended and approved groups)
$count_stmt = $conn->prepare("
    SELECT COUNT(DISTINCT rg.id) as total
    FROM research_groups rg
    INNER JOIN defense_schedules ds ON rg.id = ds.group_id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    LEFT JOIN departments d ON rg.department_id = d.id
    WHERE pa.panelist_id = ?
    AND NOT (ds.defense_result = 'Passed' AND ds.status = 'completed')
");
$count_stmt->execute([$_SESSION['user_id']]);
$total_groups = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_groups / $items_per_page);

// Get assigned groups - Enhanced query with urgency calculation and pagination (excluding successfully defended groups)
$stmt = $conn->prepare("
    SELECT rg.id, rg.group_name, rg.research_title, 
           COALESCE(ds.defense_type, rg.stage) as stage,
           ds.defense_date, ds.defense_time,
           d.name as department_name,
           DATEDIFF(ds.defense_date, CURRENT_DATE) as days_until_defense,
           CASE 
               WHEN ds.defense_date = CURRENT_DATE THEN 'today'
               WHEN ds.defense_date BETWEEN CURRENT_DATE AND DATE_ADD(CURRENT_DATE, INTERVAL 3 DAY) THEN 'urgent'
               WHEN ds.defense_date BETWEEN CURRENT_DATE AND DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY) THEN 'soon'
               ELSE 'normal'
           END as urgency_level
    FROM research_groups rg
    INNER JOIN defense_schedules ds ON rg.id = ds.group_id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    LEFT JOIN departments d ON rg.department_id = d.id
    WHERE pa.panelist_id = ?
    AND NOT (ds.defense_result = 'Passed' AND ds.status = 'completed')
    ORDER BY ds.defense_date ASC, ds.defense_time ASC
    LIMIT $items_per_page OFFSET $offset
");
$stmt->execute([$_SESSION['user_id']]);
$assigned_groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get pending reviews - Add d.id to the SELECT statement (excluding successfully defended groups)
$stmt = $conn->prepare("
    SELECT d.id, d.title as document_title, rg.group_name as group_name,
           d.submission_date, d.review_deadline as deadline
    FROM documents d
    INNER JOIN research_groups rg ON d.group_id = rg.id
    INNER JOIN defense_schedules ds ON rg.id = ds.group_id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    WHERE pa.panelist_id = ? AND d.status = 'pending_review'
    AND NOT (ds.defense_result = 'Passed' AND ds.status = 'completed')
    ORDER BY d.review_deadline ASC
");
$stmt->execute([$_SESSION['user_id']]);
$pending_reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get completed defenses count
$stmt = $conn->prepare("
    SELECT COUNT(*) as completed_count
    FROM defense_schedules ds
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    WHERE pa.panelist_id = ? 
    AND ds.status = 'completed'
    AND ds.defense_date < CURRENT_DATE
");
$stmt->execute([$_SESSION['user_id']]);
$completed_defenses = $stmt->fetch(PDO::FETCH_ASSOC);

// Get upcoming schedule (excluding successfully defended groups)
$stmt = $conn->prepare("
    SELECT ds.id, ds.defense_type as event, rg.group_name as group_name,
           ds.defense_date as date, ds.defense_time as time,
           ds.venue
    FROM defense_schedules ds
    INNER JOIN research_groups rg ON ds.group_id = rg.id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    WHERE pa.panelist_id = ? AND ds.defense_date >= CURRENT_DATE
    AND NOT (ds.defense_result = 'Passed' AND ds.status = 'completed')
    ORDER BY ds.defense_date ASC, ds.defense_time ASC
    LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$upcoming_schedule = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get notifications
$stmt = $conn->prepare("SELECT n.*, 
    COALESCE(ds.defense_date, '') as defense_date,
    COALESCE(ds.defense_time, '') as defense_time,
    COALESCE(ds.venue, '') as venue,
    COALESCE(rg.group_name, '') as group_name,
    COALESCE(rg.research_title, '') as research_title,
    COALESCE(ds.defense_type, '') as defense_type
    FROM notifications n
    LEFT JOIN defense_schedules ds ON n.defense_id = ds.id
    LEFT JOIN research_groups rg ON ds.group_id = rg.id
    WHERE n.user_id = ? 
    ORDER BY n.created_at DESC 
    LIMIT 5");
$stmt->execute([$_SESSION['user_id']]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get unread count for the notification bell
$stmt = $conn->prepare("SELECT COUNT(*) as unread_count FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$_SESSION['user_id']]);
$unread_count = $stmt->fetch(PDO::FETCH_ASSOC)['unread_count'];

// Function to check panelist attendance status
function getPanelistAttendanceStatus($conn, $panelist_id, $defense_id) {
    $stmt = $conn->prepare("
        SELECT status 
        FROM panelist_attendance 
        WHERE panelist_id = ? AND defense_id = ?
    ");
    $stmt->execute([$panelist_id, $defense_id]);
    $result = $stmt->fetchColumn();
    return $result ? $result : 'Absent'; // Default to 'Absent' if no record found
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panelist Dashboard - Research System</title>
    <meta property="og:image" content="assets/images/mmaci-social-preview.jpg">
    <!-- Favicon -->
    <link rel="icon" href="../assets/images/mmaci_logo.png" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --accent-blue: #60a5fa;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --dark-yellow: #f59e0b;
            --light-yellow: #f8fafc;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-secondary: #64748b;
            --text-light: #ffffff;
            --bg-primary: #f8fafc;
            --bg-secondary: #edf2f7;
            --bg-card: #ffffff;
            --border-color: #e2e8f0;
            --border-light: #f1f5f9;
            --shadow-sm: 0 2px 8px rgba(30, 64, 175, 0.08);
            --shadow-md: 0 8px 25px rgba(30, 64, 175, 0.12);
            --shadow-lg: 0 15px 35px rgba(30, 64, 175, 0.15);
            --shadow-xl: 0 25px 50px rgba(30, 64, 175, 0.2);
            --gradient-primary: linear-gradient(135deg, #0056b3 0%, #0056b3 100%);
            --gradient-secondary: linear-gradient(135deg, #0056b3 0%, #0056b3 100%);
            --gradient-yellow: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            --gradient-light: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            --gradient-card: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            --gradient-blue-light: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
            overflow-x: hidden;
        }

        .panelist-dashboard {
            display: flex;
            min-height: 100vh;
            width: 100%;
        }

        /* Enhanced Sidebar with Blue Theme */
        .sidebar {
            background: var(--gradient-primary);
            position: fixed;
            height: 100vh;
            width: 280px;
            padding: 2rem 1.5rem;
            box-shadow: var(--shadow-xl);
            overflow-y: auto;
            z-index: 1000;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-right: 1px solid rgba(255, 255, 255, 0.1);
        }

        .sidebar h2 {
            color: var(--text-light);
            font-size: 1.5rem;
            font-weight: 800;
            margin-bottom: 2.5rem;
            text-align: center;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding-bottom: 1rem;
            border-bottom: 2px solid rgba(255, 255, 255, 0.2);
            position: relative;
        }

        .sidebar h2::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 25%;
            width: 50%;
            height: 3px;
            background: var(--gradient-yellow);
            border-radius: 2px;
        }

        .nav-link {
            color: var(--text-light) !important;
            font-size: 1rem;
            font-weight: 500;
            padding: 1rem 1.25rem;
            border-radius: 12px;
            margin: 0.75rem 0;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            align-items: center;
            border: 1px solid transparent;
            text-decoration: none;
            position: relative;
            overflow: hidden;
            backdrop-filter: blur(10px);
        }

        .nav-link i {
            color: rgba(255, 255, 255, 0.8);
            width: 24px;
            margin-right: 12px;
            text-align: center;
            font-size: 1.1rem;
            transition: all 0.3s ease;
        }

        .nav-link::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            transition: left 0.5s ease;
        }

        .nav-link:hover::before {
            left: 100%;
        }

        .nav-link:hover, .nav-link.active {
            background: var(--gradient-yellow);
            color: var(--text-dark) !important;
            border-color: rgba(255, 255, 255, 0.3);
            transform: translateX(8px);
            box-shadow: 0 8px 25px rgba(251, 191, 36, 0.3);
        }

        .nav-link:hover i, .nav-link.active i {
            color: var(--text-dark);
            transform: scale(1.1);
        }

        /* Enhanced Content Area */
        .content {
            flex: 1;
            margin-left: 250px;
            padding: 2rem;
            min-height: 100vh;
            width: calc(100% - 280px);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            overflow: visible; /* Ensure dropdowns can extend beyond content */
        }

        /* Enhanced Header with Blue and Yellow */
        .header {
            background: var(--gradient-primary);
            padding: 3rem 2.5rem;
            border-radius: 24px;
            margin-bottom: 2.5rem;
            box-shadow: var(--shadow-lg);
            position: relative;
            overflow: visible; /* Changed from hidden to visible */
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid rgba(255, 255, 255, 0.1);
            z-index: 1040; /* Lower than dropdown */
        }

        .header-user-info {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .header-profile-picture {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 4px solid rgba(255, 255, 255, 0.3);
            object-fit: cover;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            transition: all 0.3s ease;
        }

        .header-profile-picture:hover {
            transform: scale(1.05);
            border-color: var(--accent-yellow);
        }

        .default-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            border: 4px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            transition: all 0.3s ease;
        }

        .default-avatar i {
            font-size: 2rem;
            color: rgba(255, 255, 255, 0.8);
        }

        .default-avatar:hover {
            transform: scale(1.05);
            border-color: var(--accent-yellow);
            background: rgba(255, 255, 255, 0.3);
        }

        .header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 400px;
            height: 400px;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.2) 0%, transparent 70%);
            border-radius: 50%;
        }

        .header::after {
            content: '';
            position: absolute;
            bottom: -30%;
            left: -20%;
            width: 300px;
            height: 300px;
            background: radial-gradient(circle, rgba(96, 165, 250, 0.2) 0%, transparent 70%);
            border-radius: 50%;
        }

        .header h1 {
            color: var(--text-light);
            font-size: 2.5rem;
            font-weight: 800;
            margin: 0;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            position: relative;
            z-index: 1;
            background: linear-gradient(135deg, #ffffff 0%,rgb(255, 255, 255) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .header-date {
            color: white; /* Changed text color to white */
            font-size: 1.1rem;
            font-weight: 600;
            text-align: right;
            position: relative;
            z-index: 1;
            background: rgba(255, 255, 255, 0.1);
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .header-date i {
            color: #FFD700; /* Yellow color for the calendar icon */
        }

        /* Enhanced Stat Cards */
        .stat-card {
            background: var(--gradient-card);
            border-radius: 20px;
            padding: 2.5rem 2rem;
            border: 1px solid var(--border-light);
            box-shadow: var(--shadow-md);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            height: 100%;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-yellow);
        }

        .stat-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: var(--shadow-lg);
            border-color: var(--accent-yellow);
        }

        .stat-card h3 {
            color: var(--text-dark);
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .stat-card h3 i {
            color: var(--accent-yellow);
            font-size: 1.3rem;
            padding: 0.5rem;
            background: var(--light-yellow);
            border-radius: 10px;
        }

        .stat-card .display-5 {
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            font-weight: 800;
            font-size: 2.8rem;
            line-height: 1;
        }

        /* Enhanced Section Headers */
        .section-header {
            background: var(--gradient-blue-light);
            padding: 2rem 2.5rem;
            border-radius: 20px;
            border-left: 6px solid var(--primary-blue);
            margin-bottom: 2.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-light);
        }

        .section-header h2 {
            color: var(--primary-blue);
            font-weight: 800;
            font-size: 1.6rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin: 0;
        }

        .section-header i {
            font-size: 1.8rem;
            color: var(--accent-yellow);
            padding: 0.75rem;
            background: var(--white);
            border-radius: 12px;
            box-shadow: var(--shadow-sm);
        }

        /* Enhanced Schedule Cards */
        .schedule-card {
            background: var(--gradient-card);
            border-radius: 20px;
            padding: 2.5rem;
            border: 1px solid var(--border-light);
            box-shadow: var(--shadow-md);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        .schedule-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-secondary);
        }

        .schedule-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
            border-color: var(--secondary-blue);
        }

        .schedule-card h4 {
            color: var(--primary-blue);
            font-size: 1.3rem;
            font-weight: 800;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .schedule-card h4 i {
            color: var(--accent-yellow);
            background: var(--light-yellow);
            padding: 0.5rem;
            border-radius: 10px;
        }

        .schedule-card div {
            margin-bottom: 1rem;
            font-size: 1rem;
            line-height: 1.6;
            padding: 0.75rem 1rem;
            background: rgba(30, 64, 175, 0.05);
            border-radius: 10px;
            border-left: 3px solid var(--accent-yellow);
        }

        .schedule-card strong {
            color: var(--primary-blue);
            font-weight: 700;
            display: inline-block;
            min-width: 90px;
        }

        /* Enhanced Group Cards */
        .group-card {
            background: var(--gradient-card);
            border-radius: 20px;
            padding: 2.5rem;
            border: 1px solid var(--border-light);
            box-shadow: var(--shadow-md);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            height: 100%;
            display: flex;
            flex-direction: column;
            position: relative;
            overflow: hidden;
        }

        .group-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: var(--gradient-primary);
            transition: width 0.3s ease;
        }

        .group-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-blue);
        }

        .group-card:hover::before {
            width: 8px;
        }

        /* Urgency-based card styling */
        .group-card.urgent-today {
            border-color: #dc3545;
            box-shadow: 0 0 20px rgba(220, 53, 69, 0.3);
        }

        .group-card.urgent-today::before {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
            width: 6px;
        }

        .group-card.urgent-soon {
            border-color: #ffc107;
            box-shadow: 0 0 15px rgba(255, 193, 7, 0.2);
        }

        .group-card.urgent-soon::before {
            background: linear-gradient(135deg, #ffc107 0%, #e0a800 100%);
            width: 5px;
        }

        .group-card.defense-soon {
            border-color: #17a2b8;
            box-shadow: 0 0 10px rgba(23, 162, 184, 0.2);
        }

        .group-card.defense-soon::before {
            background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
        }

        .group-card h4 {
            color: var(--primary-blue);
            font-weight: 800;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 1.3rem;
        }

        .group-card h4 i {
            color: var(--accent-yellow);
            background: var(--light-yellow);
            padding: 0.5rem;
            border-radius: 10px;
        }

        .group-card strong {
            color: var(--primary-blue);
            font-weight: 700;
        }

        .group-card p {
            background: rgba(30, 64, 175, 0.05);
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            border-left: 3px solid var(--accent-yellow);
        }

        /* Enhanced Table */
        .table-responsive {
            border-radius: 20px;
            overflow: hidden;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
            transition: all 0.3s ease;
            background: var(--white);
            margin: 0;
            padding: 0;
        }

        .table-responsive:hover {
            box-shadow: var(--shadow-lg);
        }

        /* Section container with exact margins */
        section.mb-5 {
            margin-bottom: 2rem !important;
            padding: 0;
        }

        .section-header {
            margin-bottom: 1rem !important;
            padding: 0 0.5rem;
        }

        .table {
            margin-bottom: 0;
            background: var(--bg-card);
        }

        .table-gold th {
            background: var(--gradient-primary);
            color: var(--text-light);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 1.5rem 1.25rem;
            border: none;
            font-size: 0.9rem;
            position: relative;
        }

        .table-gold th::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 2px;
            background: var(--gradient-yellow);
        }

        .table tbody tr {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-bottom: 1px solid var(--border-light);
        }

        .table tbody tr:hover {
            background: var(--gradient-blue-light);
            transform: scale(1.01);
        }

        .table td {
            padding: 1.5rem 1.25rem;
            vertical-align: middle;
            color: var(--text-dark);
            font-weight: 500;
        }

        /* Enhanced Buttons */
        .btn-gold {
            background: var(--gradient-yellow);
            color: var(--text-dark);
            border: none;
            font-weight: 700;
            padding: 1rem 2rem;
            border-radius: 12px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: var(--shadow-sm);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            position: relative;
            overflow: hidden;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 1rem;
            min-height: 50px;
            justify-content: center;
        }

        .btn-gold::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            transition: left 0.5s ease;
        }

        .btn-gold:hover::before {
            left: 100%;
        }

        .btn-gold:hover {
            color: var(--text-dark);
            transform: translateY(-3px) scale(1.05);
            box-shadow: 0 8px 25px rgba(251, 191, 36, 0.4);
        }

        .btn-outline-gold {
            background: transparent;
            color: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            font-weight: 700;
            padding: 1rem 2rem;
            border-radius: 12px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            position: relative;
            overflow: hidden;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 1rem;
            min-height: 50px;
            justify-content: center;
        }

        .btn-outline-gold::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: var(--gradient-primary);
            transition: left 0.3s ease;
            z-index: -1;
        }

        .btn-outline-gold:hover::before {
            left: 0;
        }

        .btn-outline-gold:hover {
            color: var(--white);
            border-color: var(--primary-blue);
            transform: translateY(-3px) scale(1.05);
            box-shadow: var(--shadow-md);
        }

        /* Improved small button styles */
        .btn-gold.btn-sm, .btn-outline-gold.btn-sm {
            padding: 0.875rem 1.25rem;
            font-size: 0.875rem;
            min-height: 45px;
            font-weight: 600;
            letter-spacing: 0.25px;
            border-radius: 10px;
            text-transform: none;
            white-space: nowrap;
        }

        .btn-gold.btn-sm {
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            color: #1f2937;
            border: 1px solid #f59e0b;
        }

        .btn-outline-gold.btn-sm {
            background: rgba(37, 99, 235, 0.1);
            color: #1e40af;
            border: 2px solid #2563eb;
        }

        .btn-gold.btn-sm:hover {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: #ffffff;
            transform: translateY(-2px) scale(1.03);
            box-shadow: 0 6px 20px rgba(251, 191, 36, 0.4);
        }

        .btn-outline-gold.btn-sm:hover {
            background: #2563eb;
            color: #ffffff;
            border-color: #1e40af;
            transform: translateY(-2px) scale(1.03);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.3);
        }

        /* Button container improvements */
        .d-flex.gap-2.mt-auto {
            margin-top: 1.5rem !important;
            gap: 0.75rem !important;
            align-items: stretch;
        }

        .btn-gold.btn-sm.flex-fill, .btn-outline-gold.btn-sm.flex-fill {
            flex: 1;
            min-width: 120px;
            text-align: center;
        }

        /* Disabled button styles for absent panelists */
        .btn-gold.disabled, .btn-outline-gold.disabled {
            opacity: 0.6;
            cursor: not-allowed;
            background: #6c757d !important;
            border-color: #6c757d !important;
            color: #ffffff !important;
            pointer-events: none;
        }

        .btn-gold.disabled:hover, .btn-outline-gold.disabled:hover {
            transform: none;
            box-shadow: none;
        }

        /* Enhanced Alert */
        .alert-secondary {
            background: var(--gradient-blue-light);
            border: 1px solid var(--border-light);
            border-radius: 20px;
            color: var(--text-dark);
            font-weight: 500;
            padding: 3rem 2rem;
            text-align: center;
            border-left: 6px solid var(--primary-blue);
        }

        .alert-secondary i {
            font-size: 3rem;
            margin-bottom: 1.5rem;
            display: block;
            color: var(--accent-yellow);
            background: var(--white);
            width: 80px;
            height: 80px;
            line-height: 80px;
            border-radius: 50%;
            margin: 0 auto 1.5rem;
            box-shadow: var(--shadow-sm);
        }

        /* Enhanced Dropdown */
        .dropdown-menu {
            border-radius: 16px;
            border: 1px solid var(--border-light);
            box-shadow: var(--shadow-lg);
            padding: 1rem;
            min-width: 300px;
            background: var(--white);
        }

        .dropdown-item {
            padding: 1rem 1.25rem;
            transition: all 0.3s ease;
            border-radius: 10px;
            margin: 0.25rem 0;
            font-weight: 500;
        }

        .dropdown-item:hover {
            background: var(--gradient-blue-light);
            color: var(--primary-blue);
            transform: translateX(5px);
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

        @keyframes slideInRight {
            from {
                opacity: 0;
                transform: translateX(30px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
        }

        /* Urgency Badge Animations */
        .pulse-animation {
            animation: pulse 1.5s infinite;
        }

        @keyframes urgentGlow {
            0%, 100% {
                box-shadow: 0 0 5px rgba(255, 193, 7, 0.5);
            }
            50% {
                box-shadow: 0 0 20px rgba(255, 193, 7, 0.8);
            }
        }

        .badge.bg-warning {
            animation: urgentGlow 2s infinite;
        }

        .badge.bg-danger {
            animation: pulse 1s infinite;
        }

        .stat-card {
            animation: fadeInUp 0.6s ease-out;
        }

        .group-card {
            animation: slideInRight 0.6s ease-out;
        }

        .schedule-card {
            animation: fadeInUp 0.8s ease-out;
        }

        .stat-card:nth-child(1) { animation-delay: 0.1s; }
        .stat-card:nth-child(2) { animation-delay: 0.2s; }
        .stat-card:nth-child(3) { animation-delay: 0.3s; }
        .stat-card:nth-child(4) { animation-delay: 0.4s; }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .sidebar {
                width: 250px;
            }
            
            .content {
                margin-left: 250px;
                width: calc(100% - 250px);
            }
        }

        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
                width: 280px;
            }
            
            .content {
                margin-left: 0;
                width: 100%;
                padding: 1rem;
            }
            
            .header {
                padding: 2rem 1.5rem;
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
            
            .header h1 {
                font-size: 2rem;
            }
        }

        @media (max-width: 576px) {
            .btn-gold.btn-sm, .btn-outline-gold.btn-sm {
                padding: 0.625rem 0.875rem;
                font-size: 0.75rem;
                min-height: 36px;
            }
            
            .d-flex.gap-2.mt-auto {
                flex-direction: column;
                gap: 0.5rem !important;
            }
        }

        /* Mobile Menu Toggle Button */
        .mobile-menu-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1100;
            background: var(--primary-blue);
            color: white;
            border: none;
            padding: 12px;
            border-radius: 8px;
            font-size: 18px;
            box-shadow: var(--shadow-md);
            transition: all 0.3s ease;
        }

        .mobile-menu-toggle:hover {
            background: var(--secondary-blue);
            transform: scale(1.05);
        }

        /* Mobile Sidebar Overlay */
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 999;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .sidebar-overlay.active {
            opacity: 1;
        }

        /* Mobile Responsive Styles */
        @media (max-width: 768px) {
            .mobile-menu-toggle {
                display: block;
            }

            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
                z-index: 1000;
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .sidebar-overlay {
                display: block;
            }

            .content {
                margin-left: 0;
                padding: 80px 1rem 2rem;
                width: 100%;
            }

            .header {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
            }

            .header-content {
                justify-content: center;
                text-align: center;
            }

            .header-date {
                font-size: 0.9rem;
                padding: 0.5rem 1rem;
                text-align: center;
            }

            .notification-dropdown-menu {
                width: 280px;
                right: -50px !important;
            }

            .stat-card {
                padding: 1.5rem;
            }

            .group-card, .schedule-card {
                padding: 1.5rem;
            }

            .section-header {
                padding: 1.5rem;
                flex-direction: column;
                text-align: center;
                gap: 0.5rem;
            }

            .section-header h2 {
                font-size: 1.3rem;
            }
        }

        @media (max-width: 480px) {
            .content {
                padding: 70px 0.5rem 1rem;
            }

            .header {
                padding: 0.5rem;
            }

            .notification-dropdown-menu {
                width: 260px;
                right: -80px !important;
            }

            .stat-card, .group-card, .schedule-card {
                padding: 1rem;
            }

            .section-header {
                padding: 1rem;
            }

            .btn-gold.btn-sm, .btn-outline-gold.btn-sm {
                padding: 0.75rem 1rem;
                font-size: 0.8rem;
                min-height: 40px;
            }
        }

        /* Enhanced Notification Dropdown Styles */
        .notification-dropdown {
            position: relative;
            z-index: 1050; /* Higher than Bootstrap's default */
        }
        
        .notification-dropdown .btn-notification {
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            border: none;
            color: white;
            padding: 12px 16px;
            border-radius: 12px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(30, 64, 175, 0.3);
            position: relative;
            z-index: 1051;
        }

        .notification-dropdown .btn-notification:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(30, 64, 175, 0.4);
            background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%);
        }

        .notification-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            font-weight: 600;
            animation: pulse 2s infinite;
            border: 2px solid white;
            box-shadow: 0 2px 8px rgba(239, 68, 68, 0.4);
            z-index: 1052;
        }

        .notification-dropdown-menu {
            width: 400px;
            max-width: 90vw; /* Responsive width */
            max-height: 500px;
            overflow-y: auto;
            border: none;
            border-radius: 16px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
            padding: 0;
            margin-top: 8px;
            background: white;
            z-index: 1055; /* Highest z-index */
            position: absolute !important;
            transform: none !important;
            /* Ensure dropdown is positioned correctly */
            right: 0 !important;
            left: auto !important;
            top: 100% !important;
        }
        
        /* Fix for dropdown positioning on smaller screens */
        @media (max-width: 768px) {
            .notification-dropdown-menu {
                width: 320px;
                right: -50px !important;
            } 
        }
        
        @media (max-width: 480px) {
            .notification-dropdown-menu {
                width: 280px;
                right: -80px !important;
            }
        }

        .notification-dropdown-menu .dropdown-header {
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            color: white;
            padding: 16px 20px;
            margin: 0;
            border-radius: 16px 16px 0 0;
            font-weight: 600;
            border-bottom: none;
            position: sticky;
            top: 0;
            z-index: 1056;
        }

        .notification-item-dropdown {
            padding: 16px 20px;
            border-bottom: 1px solid #f1f5f9;
            transition: all 0.2s ease;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            position: relative;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .notification-item-dropdown:hover {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            transform: translateX(4px);
        }

        .notification-item-dropdown.unread {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border-left: 4px solid #f59e0b;
        }

        .notification-icon-small {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #3b82f6 0%, #1e40af 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 16px;
            flex-shrink: 0;
        }

        .notification-content-small {
            flex: 1;
            min-width: 0;
            overflow: hidden;
        }

        .notification-text {
            font-size: 0.9rem;
            font-weight: 500;
            color: #1f2937;
            line-height: 1.4;
            margin-bottom: 4px;
            display: -webkit-box;
            -webkit-line-clamp: 3; /* Show up to 3 lines */
            line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
            word-break: break-word;
            hyphens: auto;
        }

        .notification-time-small {
            font-size: 0.8rem;
            color: #6b7280;
            display: flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }

        .notification-dot {
            position: absolute;
            top: 16px;
            right: 16px;
            width: 8px;
            height: 8px;
            background: #ef4444;
            border-radius: 50%;
            animation: pulse 2s infinite;
        }

        .view-all-btn {
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            color: white !important;
            text-align: center;
            padding: 12px 20px;
            font-weight: 600;
            border-radius: 0 0 16px 16px;
            transition: all 0.2s ease;
            position: sticky;
            bottom: 0;
            z-index: 1056;
        }

        .view-all-btn:hover {
            background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%);
            transform: translateY(-1px);
            color: white !important;
        }

        /* Scrollbar for dropdown */
        .notification-dropdown-menu::-webkit-scrollbar {
            width: 6px;
        }

        .notification-dropdown-menu::-webkit-scrollbar-track {
            background: #f1f5f9;
        }

        .notification-dropdown-menu::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 3px;
        }

        .notification-dropdown-menu::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        /* Enhanced Upcoming Schedule Section */
        .upcoming-schedule-container {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            border-radius: 24px;
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-light);
            position: relative;
            overflow: hidden;
        }

        .upcoming-schedule-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-yellow);
        }

        .schedule-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--accent-yellow);
        }

        .schedule-header h2 {
            color: var(--primary-blue);
            font-weight: 800;
            font-size: 1.8rem;
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .schedule-header .schedule-icon {
            background: var(--gradient-yellow);
            color: var(--text-dark);
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            box-shadow: var(--shadow-md);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        .schedule-grid {
            display: grid;
            gap: 1.5rem;
        }

        .schedule-item {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            border: 1px solid var(--border-light);
            box-shadow: var(--shadow-sm);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            display: grid;
            grid-template-columns: auto 1fr auto;
            gap: 1.5rem;
            align-items: center;
        }

        .schedule-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background: var(--gradient-primary);
            transition: width 0.3s ease;
        }

        .schedule-item:hover {
            transform: translateY(-5px) translateX(8px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-blue);
        }

        .schedule-item:hover::before {
            width: 8px;
        }

        .schedule-type {
            background: var(--gradient-yellow);
            color: var(--text-dark);
            padding: 0.75rem 1.25rem;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
            box-shadow: var(--shadow-sm);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .schedule-type i {
            font-size: 1rem;
        }

        .schedule-details {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .schedule-group {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 1.2rem;
            margin-bottom: 0.25rem;
        }

        .schedule-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            color: var(--text-secondary);
            font-size: 0.95rem;
        }

        .schedule-meta-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(30, 64, 175, 0.05);
            padding: 0.5rem 0.75rem;
            border-radius: 8px;
            border-left: 3px solid var(--accent-yellow);
        }

        .schedule-meta-item i {
            color: var(--accent-yellow);
            font-size: 0.9rem;
        }

        .schedule-time {
            background: var(--gradient-primary);
            color: var(--white);
            padding: 1rem 1.5rem;
            border-radius: 12px;
            text-align: center;
            font-weight: 700;
            font-size: 1.1rem;
            box-shadow: var(--shadow-md);
            min-width: 120px;
        }

        .schedule-date {
            font-size: 0.9rem;
            opacity: 0.9;
            margin-bottom: 0.25rem;
        }

        .schedule-time-value {
            font-size: 1.2rem;
            font-weight: 800;
        }

        .no-schedule {
            text-align: center;
            padding: 3rem 2rem;
            color: var(--text-secondary);
            background: rgba(30, 64, 175, 0.05);
            border-radius: 16px;
            border: 2px dashed var(--border-gray);
        }

        .no-schedule i {
            font-size: 3rem;
            color: var(--accent-yellow);
            margin-bottom: 1rem;
            opacity: 0.7;
        }

        .no-schedule h4 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .schedule-item {
                grid-template-columns: 1fr;
                text-align: center;
                gap: 1rem;
            }
            
            .schedule-meta {
                justify-content: center;
            }
            
            .schedule-time {
                min-width: auto;
            }
        }

        /* Enhanced Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--light-gray);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb {
            background: var(--accent-yellow);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--gradient-secondary);
        }

        /* Enhanced Pagination Styles */
        .pagination {
            margin: 0;
            gap: 0.5rem;
        }

        .pagination .page-link {
            background: var(--white);
            border: 2px solid var(--border-light);
            color: var(--primary-blue);
            padding: 0.75rem 1rem;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            min-width: 45px;
            justify-content: center;
        }

        .pagination .page-link:hover {
            background: var(--gradient-yellow);
            border-color: var(--accent-yellow);
            color: var(--text-dark);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .pagination .page-item.active .page-link {
            background: var(--gradient-primary);
            border-color: var(--primary-blue);
            color: var(--white);
            box-shadow: var(--shadow-md);
        }

        .pagination .page-item.active .page-link:hover {
            background: var(--gradient-secondary);
            border-color: var(--secondary-blue);
            color: var(--white);
        }

        .pagination .page-item.disabled .page-link {
            background: var(--bg-secondary);
            border-color: var(--border-gray);
            color: var(--text-secondary);
            cursor: not-allowed;
            opacity: 0.6;
        }

        .pagination .page-item.disabled .page-link:hover {
            background: var(--bg-secondary);
            border-color: var(--border-gray);
            color: var(--text-secondary);
            transform: none;
            box-shadow: none;
        }

        /* Results info styling */
        .text-muted {
            color: var(--text-secondary) !important;
            font-weight: 500;
        }

        /* Responsive pagination */
        @media (max-width: 576px) {
            .pagination {
                gap: 0.25rem;
            }
            
            .pagination .page-link {
                padding: 0.5rem 0.75rem;
                font-size: 0.875rem;
                min-width: 40px;
            }
            
            /* Hide page numbers on very small screens, keep only prev/next */
            .pagination .page-item:not(:first-child):not(:last-child) {
                display: none;
            }
            
            .pagination .page-item:nth-child(2),
            .pagination .page-item:nth-last-child(2) {
                display: block;
            }
        }

        /* Groups Table Styles - Fixed Layout */
        .groups-table {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            border: 1px solid #e0e6ed;
            table-layout: fixed;
            width: 100%;
            margin: 0;
            font-size: 0.9rem;
        }

        .groups-table thead {
            background: linear-gradient(135deg, #4f7cff 0%, #6366f1 100%);
            color: white;
        }

        .groups-table thead th {
            border: none;
            padding: 0.8rem 0.6rem;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
            position: relative;
            background: transparent;
            color: white;
            border-right: 1px solid rgba(255, 255, 255, 0.2);
            text-align: center;
            vertical-align: middle;
            line-height: 1.2;
        }

        /* Optimized column widths for better fit */
        .groups-table thead th:first-child {
            width: 12%;
            text-align: left;
        }

        .groups-table thead th:nth-child(2) {
            width: 28%;
            text-align: left;
        }

        .groups-table thead th:nth-child(3) {
            width: 18%;
        }

        .groups-table thead th:nth-child(4) {
            width: 12%;
        }

        .groups-table thead th:nth-child(5) {
            width: 12%;
        }

        .groups-table thead th:nth-child(6) {
            width: 10%;
        }

        .groups-table thead th:last-child {
            border-right: none;
            width: 8%;
        }

        .groups-table thead th i {
            color: white;
            margin-right: 0.3rem;
            font-size: 0.8rem;
        }

        .groups-table tbody tr {
            transition: all 0.2s ease;
            border: none;
            background: white !important;
        }

        .groups-table tbody tr:hover {
            background: #f8fafc !important;
            transform: none;
        }

        .groups-table tbody td {
            padding: 0.8rem 0.6rem;
            border: none;
            border-bottom: 1px solid #f1f3f4;
            vertical-align: middle;
            background: white !important;
            color: #374151;
            font-size: 0.85rem;
            line-height: 1.3;
        }

        .groups-table tbody td:first-child {
            text-align: left;
        }

        .groups-table tbody td:nth-child(2) {
            text-align: left;
        }

        .groups-table tbody td:nth-child(3),
        .groups-table tbody td:nth-child(4),
        .groups-table tbody td:nth-child(5),
        .groups-table tbody td:nth-child(6) {
            text-align: center;
        }

        .groups-table tbody td:last-child {
            border-right: none;
            text-align: center;
        }

        .group-info .group-name {
            color: #1f2937 !important;
            font-size: 0.9rem;
            margin-bottom: 0.2rem;
            font-weight: 600;
            line-height: 1.2;
        }

        .research-title {
            font-weight: 500;
            color: #374151 !important;
            line-height: 1.3;
            font-size: 0.85rem;
        }

        .department-badge {
            color: #1f2937;
            font-size: 0.9rem;
            font-weight: 700;
            white-space: normal;
            word-wrap: break-word;
            overflow-wrap: break-word;
            hyphens: auto;
            line-height: 1.5;
            display: inline-block;
            margin-bottom: 0.25rem;
            text-transform: capitalize;
            letter-spacing: 0.025em;
            max-width: 100%;
        }

        .stage-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 6px;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.7rem;
            letter-spacing: 0.3px;
            background: #dbeafe;
            color: #1e40af !important;
            border: 1px solid #93c5fd;
            display: inline-block;
        }

        .datetime-info {
            font-weight: 500;
            color: #374151 !important;
            font-size: 0.8rem;
            line-height: 1.2;
        }

        .action-buttons {
            display: flex;
            gap: 0.3rem;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
        }

        .action-buttons .btn {
            padding: 0.3rem 0.5rem;
            font-size: 0.7rem;
            border-radius: 4px;
            min-width: auto;
        }

        /* Container adjustments */
        .table-responsive {
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            border: 1px solid #e5e7eb;
            margin: 0;
            padding: 0;
        }

        /* Section spacing */
        section.mb-5 {
            margin-bottom: 2rem !important;
            padding: 0;
        }

        .section-header {
            margin-bottom: 1rem !important;
            padding: 0 0.5rem;
        }

        /* Responsive adjustments */
        @media (max-width: 1200px) {
            .groups-table {
                font-size: 0.8rem;
            }
            
            .groups-table thead th {
                padding: 0.6rem 0.4rem;
                font-size: 0.7rem;
            }
            
            .groups-table tbody td {
                padding: 0.6rem 0.4rem;
                font-size: 0.8rem;
            }
        }

        @media (max-width: 768px) {
            .groups-table thead th:nth-child(3),
            .groups-table tbody td:nth-child(3) {
                display: none;
            }
            
            .groups-table thead th:nth-child(2) {
                width: 35%;
            }
        }
    </style>
</head>
<body>
    <div class="panelist-dashboard">
        <!-- Mobile Menu Toggle Button -->
        <button class="mobile-menu-toggle" id="mobileMenuToggle">
            <i class="fas fa-bars"></i>
        </button>

        <!-- Sidebar Overlay for Mobile -->
        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        <aside class="sidebar" id="sidebar">
            <h2>Research System</h2>
            <nav>
                <ul style="list-style: none; padding: 0; margin: 0;">
                    <li><a href="dashboard.php" class="nav-link active"><i class="fas fa-home"></i>Dashboard</a></li>
                    <li><a href="assigned_groups.php" class="nav-link"><i class="fas fa-users"></i>Assigned Groups</a></li>
                    <li><a href="review_documents.php" class="nav-link"><i class="fas fa-file-alt"></i>Review Documents</a></li>
                    <li><a href="schedule.php" class="nav-link"><i class="fas fa-calendar"></i>Schedule</a></li>
                    <li><a href="minutes.php" class="nav-link"><i class="fas fa-clipboard"></i>Minutes</a></li>
                    <li><a href="profile.php" class="nav-link"><i class="fas fa-user"></i>Profile</a></li>
                    <li><a href="../logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i>Logout</a></li>
                </ul>
            </nav>
        </aside>

        <main class="content">
            <header class="header mb-4">
                <div class="header-content">
                    <div class="header-user-info">
                        <?php if (!empty($_SESSION['profile_picture']) && file_exists('../uploads/profile_pictures/' . $_SESSION['profile_picture'])): ?>
                            <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($_SESSION['profile_picture']); ?>" 
                                 alt="Profile Picture" 
                                 class="header-profile-picture">
                        <?php else: ?>
                            <div class="default-avatar">
                                <i class="fas fa-user"></i>
                            </div>
                        <?php endif; ?>
                        <h1>
                            <i class=""></i>
                            <?php echo isset($_SESSION['full_name']) ? htmlspecialchars($_SESSION['full_name']) . ' ' : 'Panelist'; ?>
                        </h1>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-4">
                    <div class="dropdown notification-dropdown">
                        <button class="btn btn-notification position-relative" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fas fa-bell"></i>
                            <?php if($unread_count > 0): ?>
                                <span class="notification-count">
                                    <?php echo $unread_count; ?>
                                </span>
                            <?php endif; ?>
                        </button>
                        
                        <ul class="dropdown-menu dropdown-menu-end notification-dropdown-menu">
                            <li class="dropdown-header">
                                <i class="fas fa-bell me-2"></i>Recent Notifications
                            </li>
                            
                            <?php if (!empty($notifications)): ?>
                                <?php foreach(array_slice($notifications, 0, 5) as $notification): ?>
                                <li>
                                    <a class="dropdown-item notification-item-dropdown <?php echo !$notification['is_read'] ? 'unread' : ''; ?>" 
                                       href="#" 
                                       data-notification-id="<?php echo $notification['id']; ?>"
                                       data-notification-type="<?php echo htmlspecialchars($notification['type'] ?? 'system'); ?>"
                                       data-notification-data="<?php echo htmlspecialchars($notification['data'] ?? ''); ?>"
                                       style="cursor: pointer;">
                                        <div class="notification-icon-small">
                                            <i class="fas fa-info-circle"></i>
                                        </div>
                                        <div class="notification-content-small">
                                            <div class="notification-text">
                                                <?php echo htmlspecialchars($notification['message']); ?>
                                            </div>
                                            <div class="notification-time-small">
                                                <i class="fas fa-clock"></i>
                                                <?php echo date('M j, g:i A', strtotime($notification['created_at'])); ?>
                                            </div>
                                        </div>
                                        <?php if(!$notification['is_read']): ?>
                                            <div class="notification-dot"></div>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                            <?php else: ?>
                                <li>
                                    <div class="dropdown-item text-center text-muted py-3">
                                        <i class="fas fa-bell-slash mb-2"></i><br>
                                        No new notifications
                                    </div>
                                </li>
                            <?php endif; ?>
                            
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item view-all-btn" href="notifications.php">
                                    <i class="fas fa-list me-2"></i>View All Notifications
                                </a>
                            </li>
                        </ul>
                    </div>
                    <div class="header-date">
                        <i class="far fa-calendar-alt me-2"></i>
                        <?php echo date('l, F j, Y'); ?>
                    </div>
                </div>
            </header>

            <div class="row g-4 mb-5">
                <div class="col-md-6">
                    <a href="assigned_groups.php" class="text-decoration-none">
                        <div class="stat-card shadow-sm clickable-card">
                            <h3><i class="fas fa-users me-2"></i>Assigned Groups</h3>
                            <div class="display-5 fw-bold"><?php echo $total_groups; ?></div>
                            <p class="text-muted mt-2 mb-0">Active research groups under your supervision</p>
                        </div>
                    </a>
                </div>
                <div class="col-md-6">
                    <a href="schedule.php" class="text-decoration-none">
                        <div class="stat-card shadow-sm clickable-card">
                            <h3><i class="fas fa-calendar me-2"></i>Upcoming Defenses</h3>
                            <div class="display-5 fw-bold"><?php echo count($upcoming_schedule); ?></div>
                            <p class="text-muted mt-2 mb-0">Scheduled defense sessions in your calendar</p>
                        </div>
                    </a>
                </div>
            </div>

            <section class="mb-5">
                <div class="section-header d-flex align-items-center mb-4">
                    <i class="fas fa-users fa-lg"></i>
                    <h2 class="mb-0">Assigned Research Groups</h2>
                </div>
                
                <?php if (!empty($assigned_groups)): ?>
                    <div class="table-responsive">
                        <table class="table table-hover groups-table">
                            <thead>
                                <tr>
                                    <th><i class="fas fa-users me-2"></i>Group</th>
                                    <th><i class="fas fa-book me-2"></i>Research Title</th>
                                    <th><i class="fas fa-building me-2"></i>Department</th>
                                    <th><i class="fas fa-flag me-2"></i>Stage</th>
                                    <th><i class="fas fa-calendar me-2"></i>Defense Date</th>
                                    <th><i class="fas fa-clock me-2"></i>Defense Time</th>
                                    <th><i class="fas fa-cogs me-2"></i>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($assigned_groups as $group): ?>
                                    <tr class="group-row <?php 
                                        echo $group['urgency_level'] === 'today' ? 'table-danger' : 
                                            ($group['urgency_level'] === 'urgent' ? 'table-warning' : 
                                            ($group['urgency_level'] === 'soon' ? 'table-info' : '')); 
                                    ?>">
                                        <td>
                                            <div class="group-info">
                                                <div class="group-name fw-bold">
                                                    <?php echo htmlspecialchars($group['group_name']); ?>
                                                    <?php if ($group['urgency_level'] === 'today'): ?>
                                                        
                                                    <?php elseif ($group['urgency_level'] === 'urgent'): ?>
                                                        <span class="badge bg-warning ms-2">URGENT</span>
                                                    <?php elseif ($group['urgency_level'] === 'soon'): ?>
                                                        <span class="badge bg-info ms-2">SOON</span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($group['urgency_level'] === 'today'): ?>

                                                <?php elseif ($group['urgency_level'] === 'urgent'): ?>
                                                    <small class="text-warning fw-bold">
                                                        <i class="fas fa-clock"></i> Defense in <?php echo $group['days_until_defense']; ?> day(s)
                                                    </small>
                                                <?php elseif ($group['urgency_level'] === 'soon'): ?>
                                                    <small class="text-info fw-bold">
                                                        <i class="fas fa-calendar-check"></i> Upcoming in <?php echo $group['days_until_defense']; ?> day(s)
                                                    </small>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="research-title">
                                                <?php echo htmlspecialchars($group['research_title']); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="department-badge">
                                                <?php echo htmlspecialchars($group['department_name'] ?? 'Not Set'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-info text-white stage-badge">
                                                <?php echo htmlspecialchars($group['stage']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="datetime-info">
                                                <span class="<?php 
                                                    echo $group['urgency_level'] === 'today' ? 'text-danger fw-bold' : 
                                                        ($group['urgency_level'] === 'urgent' ? 'text-warning fw-bold' : 
                                                        ($group['urgency_level'] === 'soon' ? 'text-info fw-bold' : 'text-primary')); 
                                                ?>">
                                                    <?php echo htmlspecialchars($group['defense_date']); ?>
                                                </span>
                                                <?php if ($group['days_until_defense'] >= 0): ?>
                                                    <small class="d-block text-muted">
                                                        <?php echo $group['days_until_defense'] == 0 ? 'Today' : 'in ' . $group['days_until_defense'] . ' day(s)'; ?>
                                                    </small>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="<?php 
                                                echo $group['urgency_level'] === 'today' ? 'text-danger fw-bold' : 
                                                    ($group['urgency_level'] === 'urgent' ? 'text-warning fw-bold' : 'text-primary'); 
                                            ?>">
                                                <?php echo $group['defense_time'] ? date('g:i A', strtotime($group['defense_time'])) : 'Not Set'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <?php 
                                                // Get defense_id for attendance check
                                                $defense_stmt = $conn->prepare("SELECT id FROM defense_schedules WHERE group_id = ?");
                                                $defense_stmt->execute([$group['id']]);
                                                $defense_id = $defense_stmt->fetchColumn();
                                                
                                                // Check panelist attendance status
                                                $attendance_status = getPanelistAttendanceStatus($conn, $_SESSION['user_id'], $defense_id);
                                                $is_not_present = ($attendance_status !== 'Present');
                                                ?>
                                                
                                                <!-- View Details Button -->
                                                <a href="group_details.php?id=<?php echo $group['id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary me-1 <?php echo $is_not_present ? 'disabled' : ''; ?>" 
                                                   <?php echo $is_not_present ? 'onclick="return false;" title="Access restricted - You must be marked as PRESENT to access defense materials"' : ''; ?>>
                                                    <i class="fas fa-<?php echo $is_not_present ? 'lock' : 'eye'; ?>"></i>
                                                </a>
                                                
                                                <?php if (strtolower($group['stage']) === 'proposal'): ?>
                                                    <!-- Evaluation Button for Proposal -->
                                                    <a href="proposal_assessment.php?group=<?php echo $group['id']; ?>" 
                                                       class="btn btn-sm btn-outline-success <?php echo $is_not_present ? 'disabled' : ''; ?>" 
                                                       <?php echo $is_not_present ? 'onclick="return false;" title="Access restricted - You must be marked as PRESENT to access evaluation"' : ''; ?>>
                                                        <i class="fas fa-<?php echo $is_not_present ? 'lock' : 'clipboard-check'; ?>"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <!-- Disabled Evaluation Button for Non-Proposal -->
                                                    <button class="btn btn-sm btn-outline-secondary" disabled title="Evaluation only available during proposal stage">
                                                        <i class="fas fa-lock"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination Controls -->
                    <?php if ($total_pages > 1): ?>
                        <nav aria-label="Groups pagination" class="mt-4">
                            <ul class="pagination justify-content-center">
                                <!-- Previous Button -->
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>">
                                            <i class="fas fa-chevron-left"></i> Previous
                                        </a>
                                    </li>
                                <?php else: ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">
                                            <i class="fas fa-chevron-left"></i> Previous
                                        </span>
                                    </li>
                                <?php endif; ?>
                                
                                <!-- Page Numbers -->
                                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                    </li>
                                <?php endfor; ?>
                                
                                <!-- Next Button -->
                                <?php if ($page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>">
                                            Next <i class="fas fa-chevron-right"></i>
                                        </a>
                                    </li>
                                <?php else: ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">
                                            Next <i class="fas fa-chevron-right"></i>
                                        </span>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                        
                        <!-- Results Info -->
                        <div class="text-center mt-3">
                            <small class="text-muted">
                                Showing <?php echo min($offset + 1, $total_groups); ?> to <?php echo min($offset + $items_per_page, $total_groups); ?> of <?php echo $total_groups; ?> groups
                            </small>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-icon">
                            <i class="fas fa-user-friends"></i>
                        </div>
                        <h4 class="fw-bold mb-2">No Assigned Groups</h4>
                        <p class="mb-0">You haven't been assigned to any research groups yet. Please contact the administrator if you believe this is an error.</p>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Enhanced Upcoming Schedule Section -->
            <div class="upcoming-schedule-container">
                <div class="schedule-header">
                    <div class="schedule-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <h2>Upcoming Schedule</h2                </div>
                
                <div class="schedule-grid">
                    <?php if (empty($upcoming_schedule)): ?>
                        <div class="no-schedule">
                            <i class="fas fa-calendar-check"></i>
                            <h4>No Upcoming Defenses</h4>
                            <p>You have no scheduled defenses at the moment. Check back later for updates.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($upcoming_schedule as $schedule): ?>
                            <div class="schedule-item">
                                <div class="schedule-type">
                                    <i class="fas fa-graduation-cap"></i>
                                    <?php echo htmlspecialchars($schedule['event']); ?>
                                </div>
                                
                                <div class="schedule-details">
                                    <div class="schedule-group">
                                        <?php echo htmlspecialchars($schedule['group_name']); ?>
                                    </div>
                                    <div class="schedule-meta">
                                        <div class="schedule-meta-item">
                                            <i class="fas fa-calendar-alt"></i>
                                            <span class="schedule-date-text"><?php echo date('M d, Y', strtotime($schedule['date'])); ?></span>
                                        </div>
                                        <div class="schedule-meta-item">
                                            <i class="fas fa-map-marker-alt"></i>
                                            <span><?php echo htmlspecialchars($schedule['venue']); ?></span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="schedule-time">
                                    <div class="schedule-date">
                                        <?php echo date('D', strtotime($schedule['date'])); ?>
                                    </div>
                                    <div class="schedule-time-value" data-time="<?php echo $schedule['time']; ?>">
                                        <?php echo $schedule['time']; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Mobile menu functionality
            const mobileMenuToggle = document.getElementById('mobileMenuToggle');
            const sidebar = document.getElementById('sidebar');
            const sidebarOverlay = document.getElementById('sidebarOverlay');

            function toggleSidebar() {
                sidebar.classList.toggle('active');
                sidebarOverlay.classList.toggle('active');
                document.body.style.overflow = sidebar.classList.contains('active') ? 'hidden' : '';
                
                // Update toggle icon
                const icon = mobileMenuToggle.querySelector('i');
                if (sidebar.classList.contains('active')) {
                    icon.className = 'fas fa-times';
                } else {
                    icon.className = 'fas fa-bars';
                }
            }

            function closeSidebar() {
                sidebar.classList.remove('active');
                sidebarOverlay.classList.remove('active');
                document.body.style.overflow = '';
                
                // Reset toggle icon
                const icon = mobileMenuToggle.querySelector('i');
                icon.className = 'fas fa-bars';
            }

            if (mobileMenuToggle) {
                mobileMenuToggle.addEventListener('click', toggleSidebar);
            }
            
            if (sidebarOverlay) {
                sidebarOverlay.addEventListener('click', closeSidebar);
            }

            // Close sidebar when clicking on nav links (mobile)
            const navLinks = document.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.addEventListener('click', () => {
                    if (window.innerWidth <= 768) {
                        closeSidebar();
                    }
                });
            });

            // Handle window resize
            window.addEventListener('resize', () => {
                if (window.innerWidth > 768) {
                    closeSidebar();
                }
            });

            // Add active class to current page in sidebar
            const currentPage = window.location.pathname.split('/').pop();
            navLinks.forEach(link => {
                if (link.getAttribute('href') === currentPage) {
                    link.classList.add('active');
                }
            });

            // Initialize tooltips
            const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
            
            // Add staggered animation to cards
            const cards = document.querySelectorAll('.group-card, .schedule-card');
            cards.forEach((card, index) => {
                card.style.animationDelay = `${0.1 * (index % 3)}s`;
            });
            
            // Add loading states for buttons
            document.querySelectorAll('.btn-gold, .btn-outline-gold').forEach(button => {
                button.addEventListener('click', function() {
                    if (!this.getAttribute('onclick')) return; // Skip for buttons with onclick handlers
                    
                    const originalText = this.innerHTML;
                    this.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Loading...';
                    this.disabled = true;
                    
                    // Reset after a short delay (in case the page doesn't navigate)
                    setTimeout(() => {
                        this.innerHTML = originalText;
                        this.disabled = false;
                    }, 3000);
                });
            });
            
            // Add click effects for stat cards
            document.querySelectorAll('.clickable-card').forEach(card => {
                card.addEventListener('click', function(e) {
                    // Add ripple effect
                    const ripple = document.createElement('div');
                    ripple.classList.add('ripple');
                    
                    const rect = this.getBoundingClientRect();
                    const size = Math.max(rect.width, rect.height);
                    const x = e.clientX - rect.left - size / 2;
                    const y = e.clientY - rect.top - size / 2;
                    
                    ripple.style.width = ripple.style.height = size + 'px';
                    ripple.style.left = x + 'px';
                    ripple.style.top = y + 'px';
                    
                    this.appendChild(ripple);
                    
                    setTimeout(() => {
                        ripple.remove();
                    }, 600);
                });
            });
            
            // Enhanced Notification System
            // Auto-refresh notifications every 30 seconds
            setInterval(function() {
                refreshNotifications();
            }, 30000);
            
            // Mark notification as read when clicked
            document.querySelectorAll('.notification-item-dropdown').forEach(item => {
                item.addEventListener('click', function(e) {
                    e.preventDefault();
                    const notificationId = this.dataset.notificationId;
                    const notificationType = this.dataset.notificationType;
                    const notificationData = this.dataset.notificationData;
                    const notificationMessage = this.querySelector('.notification-text').textContent;
                    
                    if (notificationId && this.classList.contains('unread')) {
                        handleNotificationClick(notificationId, notificationType, notificationData, notificationMessage, this);
                    } else {
                        // Navigate even if already read
                        const destination = getNotificationDestination(notificationType, notificationData, notificationMessage);
                        if (destination) {
                            window.location.href = destination;
                        }
                    }
                });
            });
            
            function handleNotificationClick(notificationId, type, data, message, element) {
                // First mark as read
                markAsRead(notificationId, element);
                
                // Then navigate to appropriate page
                const destination = getNotificationDestination(type, data, message);
                if (destination) {
                    setTimeout(() => {
                        window.location.href = destination;
                    }, 300); // Small delay to allow mark as read to complete
                }
            }
            
            function getNotificationDestination(type, data, message) {
                let destination = '';
                const messageText = message.toLowerCase();
                
                try {
                    const parsedData = data ? JSON.parse(data) : {};
                    
                    // Check message content first for more specific routing
                    if (messageText.includes('message from admin') || messageText.includes('new message')) {
                        destination = 'notifications.php'; // Panelists don't have chat, redirect to notifications
                    } else if (messageText.includes('grammarly result') || messageText.includes('grammarly')) {
                        destination = 'notifications.php'; // Panelists view grammarly results in notifications
                    } else if (messageText.includes('defense scheduled') || messageText.includes('schedule')) {
                        destination = 'schedule.php';
                    } else if (messageText.includes('group assigned') || messageText.includes('assigned')) {
                        destination = 'assigned_groups.php';
                    } else if (messageText.includes('evaluation') || messageText.includes('assessment')) {
                        destination = 'assigned_groups.php';
                    } else {
                        // Fall back to type-based navigation
                        switch (type) {
                            case 'schedule':
                                destination = 'schedule.php';
                                break;
                            case 'group':
                            case 'assignment':
                                destination = 'assigned_groups.php';
                                break;
                            case 'evaluation':
                            case 'assessment':
                                destination = 'assigned_groups.php';
                                break;
                            case 'message':
                            case 'admin':
                                destination = 'notifications.php';
                                break;
                            case 'GRAMMARLY RESULT':
                                destination = 'notifications.php';
                                break;
                            default:
                                destination = 'notifications.php';
                                break;
                        }
                    }
                } catch (e) {
                    console.error('Error parsing notification data or determining destination:', e);
                    destination = 'notifications.php'; // Fallback
                }
                
                return destination;
            }
            
            // Enhanced dropdown positioning
            const notificationDropdown = document.querySelector('.notification-dropdown');
            if (notificationDropdown) {
                notificationDropdown.addEventListener('show.bs.dropdown', function() {
                    const dropdownMenu = this.querySelector('.notification-dropdown-menu');
                    if (dropdownMenu) {
                        // Ensure dropdown is visible and properly positioned
                        dropdownMenu.style.animation = 'slideDown 0.3s ease';
                        dropdownMenu.style.visibility = 'visible';
                        dropdownMenu.style.opacity = '1';
                        
                        // Check if dropdown extends beyond viewport
                        setTimeout(() => {
                            const rect = dropdownMenu.getBoundingClientRect();
                            const viewportWidth = window.innerWidth;
                            
                            if (rect.right > viewportWidth) {
                                dropdownMenu.style.right = '0';
                                dropdownMenu.style.left = 'auto';
                            }
                        }, 10);
                    }
                });
                
                notificationDropdown.addEventListener('hide.bs.dropdown', function() {
                    const dropdownMenu = this.querySelector('.notification-dropdown-menu');
                    if (dropdownMenu) {
                        dropdownMenu.style.animation = 'slideUp 0.2s ease';
                    }
                });
            }
        });

        function refreshNotifications() {
            fetch('get_notifications.php')
                .then(response => response.json())
                .then(data => {
                    updateNotificationCount(data.count);
                    updateNotificationDropdown(data.notifications);
                })
                .catch(error => console.error('Error refreshing notifications:', error));
        }

        function markAsRead(notificationId, element) {
            fetch('mark_notification_read.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'notification_id=' + notificationId
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    element.classList.remove('unread');
                    element.querySelector('.notification-dot')?.remove();
                    updateNotificationCount();
                }
            })
            .catch(error => console.error('Error marking notification as read:', error));
        }

        function updateNotificationCount(count) {
            const countElement = document.querySelector('.notification-count');
            if (countElement) {
                if (count > 0) {
                    countElement.textContent = count;
                    countElement.style.display = 'flex';
                } else {
                    countElement.style.display = 'none';
                }
            }
        }

        function updateNotificationDropdown(notifications) {
            // Update dropdown content with new notifications
            const dropdownMenu = document.querySelector('.notification-dropdown-menu');
            if (dropdownMenu && notifications) {
                // Rebuild notification items
                // Implementation depends on your specific needs
            }
        }

        // Convert 24-hour time format to 12-hour format
        function convertTo12Hour(time24) {
            const [hours, minutes] = time24.split(':');
            const hour12 = hours % 12 || 12;
            const ampm = hours < 12 ? 'AM' : 'PM';
            return `${hour12}:${minutes} ${ampm}`;
        }
        
        // Apply time conversion to all schedule time elements
        document.addEventListener('DOMContentLoaded', function() {
            const timeElements = document.querySelectorAll('.schedule-time-value[data-time]');
            timeElements.forEach(element => {
                const time24 = element.getAttribute('data-time');
                if (time24) {
                    element.textContent = convertTo12Hour(time24);
                }
            });
        });
        
        // Add smooth animations
        document.addEventListener('DOMContentLoaded', function() {
            const scheduleItems = document.querySelectorAll('.schedule-item');
            scheduleItems.forEach((item, index) => {
                item.style.animationDelay = `${index * 0.1}s`;
                item.style.animation = 'slideInUp 0.6s ease-out forwards';
            });
        });
        
        // CSS animations
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideDown {
                from {
                    opacity: 0;
                    transform: translateY(-10px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            
            @keyframes slideInUp {
                from {
                    opacity: 0;
                    transform: translateY(30px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            
            .schedule-item {
                opacity: 0;
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>