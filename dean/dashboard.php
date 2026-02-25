<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'dean') {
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

// Get dean's information and assigned department
$stmt = $conn->prepare("
    SELECT u.*, d.name as department_name 
    FROM users u 
    LEFT JOIN departments d ON u.department = d.id 
    WHERE u.id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$dean_info = $stmt->fetch(PDO::FETCH_ASSOC);

$dean_department_id = $dean_info['department'];

// Get department statistics
$dept_stats = [];
if ($dean_department_id) {
    // Get total groups in department
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total_groups 
        FROM research_groups rg 
        WHERE rg.department_id = ? AND rg.status = 'active'
    ");
    $stmt->execute([$dean_department_id]);
    $dept_stats['total_groups'] = $stmt->fetch(PDO::FETCH_ASSOC)['total_groups'];

    // Get total students in department
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT gm.user_id) as total_students 
        FROM research_groups rg 
        JOIN group_members gm ON rg.id = gm.group_id 
        WHERE rg.department_id = ?
    ");
    $stmt->execute([$dean_department_id]);
    $dept_stats['total_students'] = $stmt->fetch(PDO::FETCH_ASSOC)['total_students'];

    // Get advisors count
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT advisor_id) as total_advisors 
        FROM research_groups rg 
        WHERE rg.department_id = ? AND rg.advisor_id IS NOT NULL
    ");
    $stmt->execute([$dean_department_id]);
    $dept_stats['total_advisors'] = $stmt->fetch(PDO::FETCH_ASSOC)['total_advisors'];

    // Get pending approvals count
    $stmt = $conn->prepare("
        SELECT COUNT(*) as pending_approvals 
        FROM documents d
        JOIN research_groups rg ON d.group_id = rg.id
        WHERE rg.department_id = ? AND d.status = 'pending'
    ");
    $stmt->execute([$dean_department_id]);
    $dept_stats['pending_approvals'] = $stmt->fetch(PDO::FETCH_ASSOC)['pending_approvals'];

    // Get research groups with detailed progress
    $stmt = $conn->prepare("
        SELECT 
            rg.id,
            rg.group_name,
            rg.research_title,
            rg.stage,
            rg.created_at,
            c.course_code,
            c.course_name,
            leader.section,
            leader.academic_year,
            leader.full_name as leader_name,
            advisor.full_name as advisor_name,
            coordinator.full_name as coordinator_name,
            COUNT(DISTINCT gm.user_id) as member_count,
            COUNT(DISTINCT doc.id) as document_count,
            COUNT(DISTINCT CASE WHEN doc.status = 'approved' THEN doc.id END) as approved_docs,
            MAX(doc.created_at) as last_submission,
            DATEDIFF(CURDATE(), rg.created_at) as days_active
        FROM research_groups rg
        LEFT JOIN group_members gm ON rg.id = gm.group_id
        LEFT JOIN group_members leader_gm ON rg.id = leader_gm.group_id AND leader_gm.role = 'leader'
        LEFT JOIN users leader ON leader_gm.user_id = leader.id
        LEFT JOIN courses c ON leader.course_id = c.id
        LEFT JOIN users advisor ON rg.advisor_id = advisor.id
        LEFT JOIN users coordinator ON rg.coordinator_id = coordinator.id
        LEFT JOIN documents doc ON rg.id = doc.group_id
        WHERE rg.department_id = ? AND rg.status = 'active'
        GROUP BY rg.id
        ORDER BY rg.created_at DESC
    ");
    $stmt->execute([$dean_department_id]);
    $research_groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get recent activities in department
    $stmt = $conn->prepare("
        SELECT 
            'document_submission' as activity_type,
            doc.title as activity_title,
            rg.group_name,
            u.full_name as user_name,
            doc.created_at as activity_date,
            doc.status as activity_status
        FROM documents doc
        JOIN research_groups rg ON doc.group_id = rg.id
        JOIN users u ON doc.submitted_by = u.id
        WHERE rg.department_id = ?
        
        UNION ALL
        
        SELECT 
            'defense_schedule' as activity_type,
            CONCAT(ds.defense_type, ' Defense') as activity_title,
            rg.group_name,
            NULL as user_name,
            ds.created_at as activity_date,
            ds.status as activity_status
        FROM defense_schedules ds
        JOIN research_groups rg ON ds.group_id = rg.id
        WHERE rg.department_id = ?
        
        ORDER BY activity_date DESC
        LIMIT 10
    ");
    $stmt->execute([$dean_department_id, $dean_department_id]);
    $recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get upcoming defense schedules
    $stmt = $conn->prepare("
        SELECT 
            ds.id,
            ds.defense_type,
            ds.defense_date,
            ds.defense_time,
            ds.venue,
            ds.status,
            rg.group_name,
            rg.research_title,
            leader.full_name as leader_name,
            advisor.full_name as advisor_name,
            DATEDIFF(ds.defense_date, CURDATE()) as days_until_defense
        FROM defense_schedules ds
        JOIN research_groups rg ON ds.group_id = rg.id
        LEFT JOIN group_members leader_gm ON rg.id = leader_gm.group_id AND leader_gm.role = 'leader'
        LEFT JOIN users leader ON leader_gm.user_id = leader.id
        LEFT JOIN users advisor ON rg.advisor_id = advisor.id
        WHERE rg.department_id = ? 
        AND ds.defense_date >= CURDATE()
        AND ds.status IN ('scheduled', 'confirmed', 'pending')
        ORDER BY ds.defense_date ASC, ds.defense_time ASC
        LIMIT 10
    ");
    $stmt->execute([$dean_department_id]);
    $upcoming_defenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get all courses in the department for dropdown
    $stmt = $conn->prepare("
        SELECT DISTINCT c.id, c.course_code, c.course_name 
        FROM courses c 
        JOIN users u ON c.id = u.course_id 
        JOIN group_members gm ON u.id = gm.user_id 
        JOIN research_groups rg ON gm.group_id = rg.id 
        WHERE rg.department_id = ? 
        ORDER BY c.course_code
    ");
    $stmt->execute([$dean_department_id]);
    $department_courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dean Dashboard - Research Management System</title>
    <!-- Favicon -->
    <link rel="icon" href="../assets/images/mmaci_logo.png" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1E40AF;
            --secondary-blue: ##1E40AF;
            --light-blue: #f0f7ff;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef9e7;
            --dark-yellow: #f59e0b;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-light: #e5e7eb;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #06b6d4;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            --gradient-primary: linear-gradient(135deg, #1e40af 0%, #1e40af 100%);
            --gradient-success: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            --gradient-warning: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
            --gradient-info: linear-gradient(135deg, #06b6d4 0%, #22d3ee 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            font-family: 'Inter', sans-serif;
            color: var(--text-dark);
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Enhanced Mobile Menu Button */
        .mobile-menu-btn {
            position: fixed;
            top: 1rem;
            left: 1rem;
            z-index: 1003;
            width: 55px;
            height: 55px;
            border-radius: 15px;
            background: var(--gradient-primary);
            border: none;
            color: var(--white);
            font-size: 1.3rem;
            display: none;
            align-items: center;
            justify-content: center;
            box-shadow: var(--shadow-xl);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .mobile-menu-btn:hover {
            transform: translateY(-3px) scale(1.05);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }

        /* Enhanced Sidebar */
        .sidebar {
            background: var(--white);
            border-right: 1px solid var(--border-light);
            box-shadow: var(--shadow-xl);
            min-height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            width: 300px;
            z-index: 1002;
            overflow-y: auto;
            overflow-x: hidden;
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .sidebar-header {
            padding: 2.5rem 2rem;
            background: var(--gradient-primary);
            color: var(--white);
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .sidebar-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { transform: rotate(0deg); }
            50% { transform: rotate(180deg); }
        }

        .sidebar-header .logo {
            width: 50px;
            height: 50px;
            margin: 0 auto 1.5rem;
            border-radius: 20px;
            background: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            position: relative;
            z-index: 1;
        }

        .sidebar-header .logo img {
            width: 80px;
            height: 80px;
            object-fit: contain;
        }

        .sidebar-header h5 {
            font-weight: 800;
            margin: 0;
            font-size: 1.2rem;
            line-height: 1.3;
            position: relative;
            z-index: 1;
        }

        .sidebar-nav {
            padding: 1.5rem 0;
        }

        .nav-link {
            color: var(--text-dark);
            padding: 1.2rem 2rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: none;
            display: flex;
            align-items: center;
            gap: 1rem;
            font-weight: 600;
            position: relative;
            text-decoration: none;
            margin: 0.25rem 1rem;
            border-radius: 12px;
        }

        .nav-link::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--primary-blue);
            border-radius: 0 4px 4px 0;
            transform: scaleY(0);
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .nav-link:hover,
        .nav-link.active {
            background: var(--light-blue);
            color: var(--primary-blue);
            transform: translateX(8px);
        }

        .nav-link:hover::before,
        .nav-link.active::before {
            transform: scaleY(1);
        }

        .nav-link i {
            width: 24px;
            text-align: center;
            font-size: 1.2rem;
        }

        /* Enhanced Main Content */
        .main-content {
            margin-left: 300px;
            padding: 2.5rem;
            min-height: 100vh;
            transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        /* Enhanced Page Header Styles */
        .page-header {
            background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            color: var(--white);
            padding: 2.5rem 2rem;
            margin: -2rem -2rem 2rem -2rem;
            border-radius: 0 0 25px 25px;
            box-shadow: var(--shadow-xl);
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            transform: translate(50px, -50px);
        }

        .page-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 150px;
            height: 150px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 50%;
            transform: translate(-50px, 50px);
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
            z-index: 2;
        }

        .dean-info-section {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .dean-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 4px solid rgba(255, 255, 255, 0.3);
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.2);
        }
        .dean-avatar img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }

        .dean-details {
            flex: 1;
        }

        .dean-greeting {
            font-size: 1rem;
            opacity: 0.9;
            margin-bottom: 0.25rem;
            font-weight: 400;
        }

        .dean-name {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0;
            line-height: 1.2;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .dean-title {
            font-size: 1.1rem;
            opacity: 0.95;
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 500;
        }

        .dean-title i {
            font-size: 1rem;
        }

        .header-actions {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 1rem;
        }

        /* Enhanced Date-Time Container - Minimized */
        .datetime-container {
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            padding: 0.875rem;
            text-align: center;
            box-shadow: 0 6px 24px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            min-width: 100px;
        }

        .datetime-container:hover {
            background: rgba(255, 255, 255, 0.2);
            transform: translateY(-1px);
            box-shadow: 0 8px 28px rgba(0, 0, 0, 0.15);
        }

        .datetime-label {
            font-size: 0.65rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            opacity: 0.8;
            margin-bottom: 0.375rem;
            color: var(--white);
        }

        .current-date {
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--white);
            margin-bottom: 0.2rem;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
        }

        .current-time {
            font-size: 1.25rem;
            font-weight: 800;
            color: var(--white);
            font-family: 'Courier New', monospace;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
            letter-spacing: 0.5px;
        }

        .datetime-separator {
            width: 30px;
            height: 1.5px;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.6), transparent);
            margin: 0.375rem auto;
            border-radius: 1px;
        }

        .timezone-info {
            font-size: 0.6rem;
            opacity: 0.7;
            margin-top: 0.2rem;
            color: var(--white);
        }

        /* Responsive adjustments for datetime container */
        @media (max-width: 768px) {
            .datetime-container {
                min-width: 140px;
                padding: 0.75rem;
            }

            .current-date {
                font-size: 0.875rem;
            }

            .current-time {
                font-size: 1.1rem;
            }

            .datetime-label {
                font-size: 0.6rem;
            }
        }

        .last-updated-info {
            text-align: right;
        }

        .update-label {
            font-size: 0.875rem;
            opacity: 0.8;
            margin-bottom: 0.25rem;
        }

        .update-time {
            font-size: 1rem;
            font-weight: 600;
        }

        .quick-actions {
            display: flex;
            gap: 0.5rem;
        }

        .quick-actions .btn {
            backdrop-filter: blur(10px);
            border-radius: 12px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .quick-actions .btn-outline-primary {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(255, 255, 255, 0.3);
            color: var(--white);
        }

        .quick-actions .btn-outline-primary:hover {
            background: rgba(255, 255, 255, 0.2);
            border-color: rgba(255, 255, 255, 0.5);
            transform: translateY(-2px);
        }

        .quick-actions .btn-primary {
            background: rgba(255, 255, 255, 0.2);
            border-color: rgba(255, 255, 255, 0.3);
            color: var(--white);
        }

        .quick-actions .btn-primary:hover {
            background: rgba(255, 255, 255, 0.3);
            border-color: rgba(255, 255, 255, 0.5);
            transform: translateY(-2px);
        }

        /* Enhanced Statistics Cards */
        .stat-card {
            background: var(--white);
            border-radius: 20px;
            padding: 2.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-light);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            text-align: center;
            height: 100%;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-primary);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: var(--shadow-xl);
        }

        .stat-card:hover::before {
            transform: scaleX(1);
        }

        .stat-icon {
            width: 80px;
            height: 80px;
            border-radius: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: white;
            margin: 0 auto 2rem;
            position: relative;
        }

        .stat-icon::after {
            content: '';
            position: absolute;
            inset: -2px;
            border-radius: 27px;
            padding: 2px;
            background: linear-gradient(45deg, transparent, rgba(255,255,255,0.3), transparent);
            mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
            mask-composite: exclude;
        }

        .stat-number {
            font-size: 3rem;
            font-weight: 900;
            color: var(--text-dark);
            margin-bottom: 0.75rem;
            line-height: 1;
        }

        .stat-label {
            color: var(--text-light);
            font-size: 1.1rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Enhanced Dashboard Cards */
        .dashboard-card {
            background: var(--white);
            border-radius: 20px;
            padding: 2.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-light);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            height: 100%;
            position: relative;
            overflow: hidden;
        }

        .dashboard-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--gradient-primary);
        }

        .dashboard-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-xl);
        }

        .dashboard-card h5 {
            font-weight: 800;
            color: var(--text-dark);
            margin-bottom: 2rem;
            font-size: 1.4rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        /* Enhanced Table Styling */
        .table-container {
            background: var(--white);
            border-radius: 20px;
            padding: 2.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-light);
            position: relative;
            overflow: hidden;
        }

        .table-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--gradient-primary);
        }

        .table thead th {
            background: var(--light-blue);
            color: var(--primary-blue);
            border: none;
            font-weight: 800;
            padding: 1.5rem 1rem;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            position: relative;
        }

        .table tbody tr {
            transition: all 0.3s ease;
            border-bottom: 1px solid var(--border-light);
        }

        .table tbody tr:hover {
            background: var(--light-blue);
            transform: scale(1.01);
        }

        .table tbody td {
            padding: 1.5rem 1rem;
            vertical-align: middle;
        }

        /* Enhanced Activity List */
        .activity-list {
            max-height: 500px;
            overflow-y: auto;
            padding-right: 0.5rem;
        }

        .activity-list::-webkit-scrollbar {
            width: 6px;
        }

        .activity-list::-webkit-scrollbar-track {
            background: var(--light-gray);
            border-radius: 3px;
        }

        .activity-list::-webkit-scrollbar-thumb {
            background: var(--primary-blue);
            border-radius: 3px;
        }

        .activity-item {
            background: var(--light-gray);
            border: 1px solid var(--border-light);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .activity-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--gradient-warning);
            border-radius: 0 0 0 15px;
        }

        .activity-item:hover {
            background: var(--light-blue);
            box-shadow: var(--shadow-md);
            transform: translateX(8px);
        }

        /* Defense Schedule Styles */
        .defense-item {
            background: var(--light-gray);
            border: 1px solid var(--border-light);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .defense-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--gradient-info);
            border-radius: 0 0 0 15px;
        }

        .defense-item:hover {
            background: var(--light-blue);
            box-shadow: var(--shadow-md);
            transform: translateX(8px);
        }

        .defense-item.urgent::before {
            background: var(--gradient-warning);
        }

        .defense-item.critical::before {
            background: var(--danger);
        }

        .defense-type-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .defense-type-proposal {
            background: var(--gradient-warning);
            color: var(--white);
        }

        .defense-type-proposal_defense {
            background: var(--gradient-warning);
            color: var(--white);
        }

        .defense-type-final {
            background: var(--gradient-success);
            color: var(--white);
        }

        .defense-type-title_hearing {
            background: var(--gradient-info);
            color: var(--white);
        }

        /* Enhanced Badges */
        .badge {
            padding: 0.6rem 1.2rem;
            border-radius: 25px;
            font-weight: 700;
            letter-spacing: 0.5px;
            font-size: 0.85rem;
            text-transform: uppercase;
        }

        .stage-badge {
            padding: 0.6rem 1.2rem;
            border-radius: 25px;
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            position: relative;
            overflow: hidden;
        }

        .stage-badge::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            transition: left 0.5s;
        }

        .stage-badge:hover::before {
            left: 100%;
        }

        .stage-title_hearing { 
            background: var(--gradient-info); 
            color: var(--white); 
        }
        .stage-proposal { 
            background: var(--gradient-warning); 
            color: var(--white); 
        }
        .stage-implementation { 
            background: var(--gradient-success); 
            color: var(--white); 
        }

        /* Enhanced Buttons */
        .btn {
            border-radius: 12px;
            font-weight: 700;
            padding: 0.8rem 1.8rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            position: relative;
            overflow: hidden;
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s;
        }

        .btn:hover::before {
            left: 100%;
        }

        .btn-primary {
            background: var(--gradient-primary);
            border: 2px solid transparent;
            color: var(--white);
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .btn-outline-primary {
            border: 2px solid var(--primary-blue);
            color: var(--primary-blue);
            background: transparent;
        }

        .btn-outline-primary:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-3px);
        }

        /* Progress Bars */
        .progress {
            height: 8px;
            border-radius: 10px;
            background: var(--light-gray);
            overflow: hidden;
        }

        .progress-bar {
            background: var(--gradient-primary);
            border-radius: 10px;
            transition: width 0.6s ease;
        }

        /* Enhanced Form Controls */
        .form-select, .form-control {
            border-radius: 12px;
            border: 2px solid var(--border-light);
            padding: 0.8rem 1rem;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .form-select:focus, .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.25rem rgba(30, 64, 175, 0.15);
            transform: translateY(-2px);
        }

        /* Responsive Design for Header */
        @media (max-width: 992px) {
            .page-header {
                padding: 2rem 1.5rem;
                margin: -1.5rem -1.5rem 2rem -1.5rem;
            }

            .header-content {
                flex-direction: column;
                gap: 1.5rem;
                text-align: center;
            }

            .dean-info-section {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }

            .dean-name {
                font-size: 2rem;
            }

            .header-actions {
                align-items: center;
            }

            .quick-actions {
                flex-wrap: wrap;
                justify-content: center;
            }
        }

        @media (max-width: 768px) {
            .page-header {
                padding: 1.5rem 1rem;
                margin: -1rem -1rem 2rem -1rem;
            }

            .dean-avatar {
                width: 60px;
                height: 60px;
                font-size: 1.5rem;
            }

            .dean-name {
                font-size: 1.75rem;
            }

            .dean-title {
                font-size: 1rem;
            }

            .quick-actions .btn {
                font-size: 0.875rem;
                padding: 0.5rem 1rem;
            }
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .main-content {
                margin-left: 300px;
                padding: 2rem;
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
                padding: 1.5rem;
            }

            .stat-number {
                font-size: 2.5rem;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }

            .dashboard-card, .stat-card, .table-container {
                padding: 1.5rem;
            }
            
            .stat-card {
                margin-bottom: 1rem;
            }
        }

        /* Loading Animation */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(30, 64, 175, 0.3);
            border-radius: 50%;
            border-top-color: var(--primary-blue);
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Notification Badge */
        .notification-badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--danger);
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
        }

        /* Status Indicators */
        .status-indicator {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 0.5rem;
        }

        .status-pending { background: var(--warning); }
        .status-approved { background: var(--success); }
        .status-rejected { background: var(--danger); }
        .status-scheduled { background: var(--info); }
        .status-confirmed { background: var(--success); }
    </style>
</head>
<body>
    <!-- Mobile Menu Button -->
    <button class="mobile-menu-btn" id="mobileMenuBtn">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar Overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Enhanced Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="logo">
                <img src="../assets/images/mmaci_logo.png" alt="MMACI Logo">
            </div>
            <h5>Dean Dashboard<br><small>Research Management</small></h5>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-link active">
                <i class="fas fa-tachometer-alt"></i>
                Dashboard
            </a>
           <a href="profile.php" class="nav-link">
                <i class="fas fa-user"></i>
                Profile
            </a>
            <a href="../logout.php" class="nav-link">
                <i class="fas fa-sign-out-alt"></i>
                Logout
            </a>
        </nav>
    </div>

    <!-- Enhanced Main Content -->
    <div class="main-content">
        <!-- Enhanced Page Header -->
        <div class="page-header">
            <div class="header-content">
                <div class="dean-info-section">
                    <a href="profile.php" class="dean-avatar" title="View Profile">
                        <?php if (!empty($dean_info['profile_picture']) && file_exists('../uploads/profile_pictures/' . $dean_info['profile_picture'])): ?>
                            <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($dean_info['profile_picture']); ?>" alt="<?php echo htmlspecialchars($dean_info['full_name'] ?? 'Dean'); ?>">
                        <?php else: ?>
                            <i class="fas fa-user-tie" style="font-size: 2rem; color: var(--white);"></i>
                        <?php endif; ?>
                    </a>
                    <div class="dean-details">
                        
                        <h1 class="dean-name"><?php echo htmlspecialchars($dean_info['full_name'] ?? 'Dean'); ?></h1>
                        <div class="dean-title">
                            <i class="fas fa-building"></i>
                            Dean, <?php echo htmlspecialchars($dean_info['department_name'] ?? 'Department'); ?>
                        </div>
                    </div>
                </div>
                <div class="header-actions">
                    <!-- Enhanced Date-Time Container -->
                    <div class="datetime-container">
                        <div class="datetime-label">Current Date & Time</div>
                        <div class="current-date" id="currentDate"></div>
                        <div class="datetime-separator"></div>
                        <div class="current-time" id="currentTime"></div>
                        <div class="timezone-info" id="timezoneInfo"></div>
                    </div>
                   
                </div>
            </div>
        </div>

        <?php if ($dean_department_id): ?>
        <!-- Enhanced Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-6 col-xl-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: var(--gradient-primary);">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-number" data-target="<?php echo $dept_stats['total_groups']; ?>">0</div>
                    <div class="stat-label">Research Groups</div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: var(--gradient-success);">
                        <i class="fas fa-user-graduate"></i>
                    </div>
                    <div class="stat-number" data-target="<?php echo $dept_stats['total_students']; ?>">0</div>
                    <div class="stat-label">Total Students</div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: var(--gradient-info);">
                        <i class="fas fa-chalkboard-teacher"></i>
                    </div>
                    <div class="stat-number" data-target="<?php echo $dept_stats['total_advisors']; ?>">0</div>
                    <div class="stat-label">Active Advisors</div>
                </div>
            </div>
            <div class="col-md-6 col-xl-3 mb-3">
                <div class="stat-card">
                    <div class="stat-icon" style="background: var(--gradient-warning);">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-number" data-target="<?php echo $dept_stats['pending_approvals']; ?>">0</div>
                    <div class="stat-label">Pending Approvals</div>
                </div>
            </div>
        </div>

        <!-- Enhanced Dashboard Content - Rearranged Layout -->
        <div class="row mb-4">
            <!-- Recent Activities - Moved to Left -->
            <div class="col-lg-6 mb-4">
                <div class="dashboard-card">
                    <h5>
                        <i class="fas fa-clock"></i>
                        Recent Activities
                        <span class="badge bg-primary ms-2"><?php echo count($recent_activities); ?></span>
                    </h5>
                    <div class="activity-list">
                        <?php if (empty($recent_activities)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No recent activities found.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($recent_activities as $activity): ?>
                            <div class="activity-item">
                                <div class="d-flex align-items-center">
                                    <div class="me-3">
                                        <?php if ($activity['activity_type'] === 'document_submission'): ?>
                                            <i class="fas fa-file-upload fa-lg text-primary"></i>
                                        <?php else: ?>
                                            <i class="fas fa-calendar fa-lg text-warning"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex-grow-1">
                                        <div class="fw-bold mb-1"><?php echo htmlspecialchars($activity['activity_title'] ?? ''); ?></div>
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                            <small class="text-muted">
                                                <i class="fas fa-users me-1"></i>
                                                <?php echo htmlspecialchars($activity['group_name'] ?? ''); ?>
                                            </small>
                                            <?php if ($activity['user_name']): ?>
                                                <small class="text-muted">
                                                    <i class="fas fa-user me-1"></i>
                                                    <?php echo htmlspecialchars($activity['user_name']); ?>
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (isset($activity['activity_status'])): ?>
                                            <span class="status-indicator status-<?php echo $activity['activity_status']; ?>"></span>
                                            <small class="text-muted text-capitalize"><?php echo $activity['activity_status']; ?></small>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-end">
                                        <div class="text-muted small">
                                            <?php echo date('M j', strtotime($activity['activity_date'])); ?>
                                        </div>
                                        <div class="text-muted small">
                                            <?php echo date('g:i A', strtotime($activity['activity_date'])); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Defense Schedule - Replaced Research Stage Distribution -->
            <div class="col-lg-6 mb-4">
                <div class="dashboard-card">
                    <h5>
                        <i class="fas fa-calendar-check"></i>
                        Defense Schedule
                        <span class="badge bg-info ms-2"><?php echo count($upcoming_defenses); ?></span>
                    </h5>
                    <div class="activity-list">
                        <?php if (empty($upcoming_defenses)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                <h6 class="text-muted">No Upcoming Defenses</h6>
                                <p class="text-muted small">No defense schedules found for your department.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($upcoming_defenses as $defense): ?>
                            <?php 
                                $urgency_class = '';
                                if ($defense['days_until_defense'] <= 3) {
                                    $urgency_class = 'critical';
                                } elseif ($defense['days_until_defense'] <= 7) {
                                    $urgency_class = 'urgent';
                                }
                            ?>
                            <div class="defense-item <?php echo $urgency_class; ?>">
                                <div class="d-flex align-items-start">
                                    <div class="me-3">
                                        <i class="fas fa-shield-alt fa-lg text-info"></i>
                                    </div>
                                    <div class="flex-grow-1">
                                        <div class="d-flex align-items-center gap-2 mb-2">
                                            <span class="defense-type-badge defense-type-<?php echo strtolower($defense['defense_type']); ?>">
                                                <?php echo ucfirst($defense['defense_type']); ?>
                                            </span>
                                            <span class="status-indicator status-<?php echo $defense['status']; ?>"></span>
                                            <small class="text-muted text-capitalize"><?php echo $defense['status']; ?></small>
                                        </div>
                                        <div class="fw-bold mb-1"><?php echo htmlspecialchars($defense['group_name'] ?? ''); ?></div>
                                        <div class="text-muted small mb-2" style="max-width: 300px;">
                                            <?php echo htmlspecialchars($defense['research_title'] ?? ''); ?>
                                        </div>
                                        <div class="d-flex align-items-center gap-3 mb-1">
                                            <small class="text-muted">
                                                <i class="fas fa-user-crown me-1"></i>
                                                <?php echo htmlspecialchars($defense['leader_name'] ?? 'Not Assigned'); ?>
                                            </small>
                                            <small class="text-muted">
                                                <i class="fas fa-chalkboard-teacher me-1"></i>
                                                <?php echo htmlspecialchars($defense['advisor_name'] ?? 'Not Assigned'); ?>
                                            </small>
                                        </div>
                                        <div class="d-flex align-items-center gap-3">
                                            <small class="text-muted">
                                                <i class="fas fa-map-marker-alt me-1"></i>
                                                <?php echo htmlspecialchars($defense['venue'] ?? 'TBA'); ?>
                                            </small>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <div class="fw-bold text-primary">
                                            <?php echo date('M j', strtotime($defense['defense_date'])); ?>
                                        </div>
                                        <div class="text-muted small">
                                            <?php echo date('g:i A', strtotime($defense['defense_time'])); ?>
                                        </div>
                                        <div class="mt-1">
                                            <?php if ($defense['days_until_defense'] == 0): ?>
                                                <span class="badge bg-danger">Today</span>
                                            <?php elseif ($defense['days_until_defense'] == 1): ?>
                                                <span class="badge bg-warning">Tomorrow</span>
                                            <?php else: ?>
                                                <span class="badge bg-info"><?php echo $defense['days_until_defense']; ?> days</span>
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

        <!-- Enhanced Research Groups Table -->
        <div class="table-container">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="mb-0">
                    <i class="fas fa-table me-2"></i>
                    Department Research Groups
                    <span class="badge bg-primary ms-2"><?php echo count($research_groups); ?></span>
                </h5>
                <div class="d-flex gap-3 align-items-center flex-wrap">
                    <div class="d-flex align-items-center gap-2">
                        <label for="courseFilter" class="form-label mb-0 fw-bold">Filter by Course:</label>
                        <select class="form-select form-select-sm" id="courseFilter" style="min-width: 180px;">
                            <option value="">All Courses</option>
                            <?php foreach ($department_courses as $course): ?>
                                <option value="<?php echo htmlspecialchars($course['course_code']); ?>">
                                    <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <label for="stageFilter" class="form-label mb-0 fw-bold">Filter by Stage:</label>
                        <select class="form-select form-select-sm" id="stageFilter" style="width: auto;">
                            <option value="">All Stages</option>
                            <option value="title_hearing">TITLE HEARING</option>
                            <option value="proposal">PROPOSAL</option>
                            <option value="final">FINAL DEFENSE</option>
                        </select>
                    </div>
                    <button class="btn btn-outline-primary btn-sm" onclick="refreshTable()">
                        <i class="fas fa-sync-alt me-1"></i>
                        Refresh
                    </button>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="table table-hover" id="groupsTable">
                    <thead>
                        <tr>
                            <th><i class="fas fa-info-circle me-1"></i>Group Info</th>
                            <th><i class="fas fa-graduation-cap me-1"></i>Course/Section</th>
                            <th><i class="fas fa-flag me-1"></i>Stage</th>
                            <th><i class="fas fa-user-tie me-1"></i>Advisor</th>
                            <th><i class="fas fa-calendar me-1"></i>Last Activity</th>
                            <th><i class="fas fa-cogs me-1"></i>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($research_groups as $group): ?>
                        <tr data-stage="<?php echo $group['stage']; ?>">
                            <td>
                                <div>
                                    <div class="fw-bold text-primary mb-1"><?php echo htmlspecialchars($group['group_name'] ?? ''); ?></div>
                                    <div class="text-muted small mb-1" style="max-width: 250px;"><?php echo htmlspecialchars($group['research_title'] ?? ''); ?></div>
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="fas fa-user-crown text-warning"></i>
                                        <small class="text-primary fw-bold"><?php echo htmlspecialchars($group['leader_name'] ?? 'Not Assigned'); ?></small>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 mt-1">
                                        <i class="fas fa-users text-info"></i>
                                        <small class="text-muted"><?php echo $group['member_count']; ?> members</small>
                                        <span class="mx-1">•</span>
                                        <i class="fas fa-calendar-plus text-success"></i>
                                        <small class="text-muted"><?php echo $group['days_active']; ?> days active</small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fw-bold"><?php echo htmlspecialchars($group['course_code'] ?? 'N/A'); ?></div>
                                <small class="text-muted">
                                    <?php echo htmlspecialchars($group['academic_year'] ?? 'N/A'); ?> - Section <?php echo htmlspecialchars($group['section'] ?? 'N/A'); ?>
                                </small>
                            </td>
                            <td>
                                <span class="stage-badge stage-<?php echo $group['stage']; ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $group['stage'])); ?>
                                </span>
                            </td>

                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <i class="fas fa-chalkboard-teacher text-primary"></i>
                                    <small class="fw-bold"><?php echo htmlspecialchars($group['advisor_name'] ?? 'Not Assigned'); ?></small>
                                </div>
                            </td>
                            <td>
                                <div class="text-center">
                                    <?php if ($group['last_submission']): ?>
                                        <div class="fw-bold small"><?php echo date('M j, Y', strtotime($group['last_submission'])); ?></div>
                                        <div class="text-muted small"><?php echo date('g:i A', strtotime($group['last_submission'])); ?></div>
                                    <?php else: ?>
                                        <span class="text-muted small">No activity</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="d-flex gap-2 justify-content-center">
                                    <a href="view_group.php?id=<?php echo $group['id']; ?>" 
                                       class="btn btn-sm btn-outline-primary" 
                                       title="View Group Details">
                                        <i class="fas fa-users me-1"></i> VIEW GROUP
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php else: ?>
        <!-- No Department Assigned Message -->
        <div class="text-center py-5">
            <div class="mb-4">
                <i class="fas fa-building fa-4x text-muted"></i>
            </div>
            <h4 class="text-muted">No Department Assigned</h4>
            <p class="text-muted">Please contact the administrator to assign you to a department.</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function() {
            // Animate statistics numbers
            $('.stat-number').each(function() {
                const $this = $(this);
                const target = parseInt($this.data('target'));
                let current = 0;
                const increment = target / 50;
                const timer = setInterval(() => {
                    current += increment;
                    if (current >= target) {
                        current = target;
                        clearInterval(timer);
                    }
                    $this.text(Math.floor(current));
                }, 30);
            });

            // Initialize enhanced DataTable
            var table = $('#groupsTable').DataTable({
                responsive: true,
                pageLength: 10,
                order: [[5, 'desc']],
                language: {
                    search: "Search groups:",
                    lengthMenu: "Show _MENU_ groups per page",
                    info: "Showing _START_ to _END_ of _TOTAL_ groups",
                    paginate: {
                        first: "First",
                        last: "Last",
                        next: "Next",
                        previous: "Previous"
                    }
                },
                columnDefs: [
                    { orderable: false, targets: [5] }
                ]
            });

            // Enhanced stage filter
            $('#stageFilter').on('change', function() {
                var stage = $(this).val();
                if (stage) {
                    // Convert to uppercase and replace underscores with spaces to match the displayed format
                    var displayStage = stage.toUpperCase().replace(/_/g, ' ');
                    table.column(2).search(displayStage).draw();
                } else {
                    table.column(2).search('').draw();
                }
            });

            // Course filter functionality
            $('#courseFilter').on('change', function() {
                var course = $(this).val();
                if (course) {
                    table.column(1).search(course).draw();
                } else {
                    table.column(1).search('').draw();
                }
            });

            // Mobile menu functionality
            const mobileMenuBtn = document.getElementById('mobileMenuBtn');
            const sidebar = document.getElementById('sidebar');
            const sidebarOverlay = document.getElementById('sidebarOverlay');

            function toggleSidebar() {
                sidebar.classList.toggle('show');
                sidebarOverlay.classList.toggle('show');
            }

            mobileMenuBtn.addEventListener('click', toggleSidebar);
            sidebarOverlay.addEventListener('click', toggleSidebar);

            // Close sidebar when clicking on nav links (mobile)
            document.querySelectorAll('.nav-link').forEach(link => {
                link.addEventListener('click', () => {
                    if (window.innerWidth <= 992) {
                        sidebar.classList.remove('show');
                        sidebarOverlay.classList.remove('show');
                    }
                });
            });

            // Enhanced Real-time Date and Time Update
            function updateDateTime() {
                const now = new Date();
                
                // Format date
                const dateOptions = { 
                    weekday: 'short', 
                    year: 'numeric', 
                    month: 'short', 
                    day: 'numeric' 
                };
                const formattedDate = now.toLocaleDateString('en-US', dateOptions);
                
                // Format time
                const timeOptions = { 
                    hour: '2-digit', 
                    minute: '2-digit', 
                    second: '2-digit',
                    hour12: true 
                };
                const formattedTime = now.toLocaleTimeString('en-US', timeOptions);
                
                // Get timezone
                const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
                const timezoneAbbr = now.toLocaleTimeString('en-US', { timeZoneName: 'short' }).split(' ')[2];
                
                // Update DOM elements
                const currentDateElement = document.getElementById('currentDate');
                const currentTimeElement = document.getElementById('currentTime');
                const timezoneInfoElement = document.getElementById('timezoneInfo');
                
                if (currentDateElement) currentDateElement.textContent = formattedDate;
                if (currentTimeElement) currentTimeElement.textContent = formattedTime;
                if (timezoneInfoElement) timezoneInfoElement.textContent = timezoneAbbr || timezone.split('/')[1];
            }

            // Initialize datetime display
            updateDateTime();
            
            // Update every second for real-time display
            setInterval(updateDateTime, 1000);

            // Update last updated time (keep existing functionality)
            setInterval(() => {
                const lastUpdatedElement = document.getElementById('lastUpdated');
                if (lastUpdatedElement) {
                    lastUpdatedElement.textContent = new Date().toLocaleString();
                }
            }, 60000);
        });

        // Refresh table function
        function refreshTable() {
            const btn = event.target.closest('button');
            const icon = btn.querySelector('i');
            icon.classList.add('fa-spin');
            
            setTimeout(() => {
                location.reload();
            }, 1000);
        }

        // Refresh dashboard function
        function refreshDashboard() {
            const btn = event.target.closest('button');
            const icon = btn.querySelector('i');
            icon.classList.add('fa-spin');
            
            setTimeout(() => {
                location.reload();
            }, 1000);
        }

        // Add smooth scrolling for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                document.querySelector(this.getAttribute('href')).scrollIntoView({
                    behavior: 'smooth'
                });
            });
        });
    </script>
</body>
</html>