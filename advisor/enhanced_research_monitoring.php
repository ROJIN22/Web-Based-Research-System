<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'advisor') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Helper function to send notifications
function sendNotification($user_id, $message, $type, $title) {
    global $conn;
    try {
        $stmt = $conn->prepare("
            INSERT INTO notifications (user_id, message, type, title, created_at) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$user_id, $message, $type, $title]);
    } catch (Exception $e) {
        error_log("Notification error: " . $e->getMessage());
    }
}

// Handle adding new monitoring entry
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_monitoring'])) {
    $group_id = $_POST['group_id'];
    $purpose = trim($_POST['purpose']);
    $monitoring_type = $_POST['monitoring_type'] ?? 'general';
    $priority = $_POST['priority'] ?? 'medium';
    $deadline = $_POST['deadline'] ?? null;
    
    if (!empty($purpose)) {
        try {
            $conn->beginTransaction();
            
            // Get all group members
            $stmt = $conn->prepare("
                SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) as name
                FROM group_members gm
                INNER JOIN users u ON gm.user_id = u.id
                WHERE gm.group_id = ?
            ");
            $stmt->execute([$group_id]);
            $group_members = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Insert monitoring entry for each group member
            $stmt = $conn->prepare("
                INSERT INTO research_monitoring (group_id, student_id, advisor_id, purpose, monitoring_type, priority, deadline, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
            ");
            
            foreach ($group_members as $member) {
                $stmt->execute([$group_id, $member['id'], $_SESSION['user_id'], $purpose, $monitoring_type, $priority, $deadline]);
                
                // Send notification to student
                $notification_message = "New monitoring entry: {$purpose}";
                sendNotification($member['id'], $notification_message, 'monitoring', 'New Monitoring Entry');
            }
            
            $success_message = "Monitoring entry added successfully for all group members (" . count($group_members) . " students)!";
            $conn->commit();
        } catch (PDOException $e) {
            $conn->rollback();
            $error_message = "Error adding monitoring entry: " . $e->getMessage();
        }
    } else {
        $error_message = "Purpose is required.";
    }
}

// Handle updating advisor remarks
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_remarks'])) {
    $monitoring_id = $_POST['monitoring_id'];
    $advisor_remarks = trim($_POST['advisor_remarks']);
    $status = $_POST['status'] ?? 'pending';
    $progress_percentage = $_POST['progress_percentage'] ?? 0;
    
    try {
        $stmt = $conn->prepare("
            UPDATE research_monitoring 
            SET advisor_remarks = ?, status = ?, progress_percentage = ?, updated_at = NOW()
            WHERE id = ? AND advisor_id = ?
        ");
        $stmt->execute([$advisor_remarks, $status, $progress_percentage, $monitoring_id, $_SESSION['user_id']]);
        $success_message = "Remarks and status updated successfully!";
    } catch (PDOException $e) {
        $error_message = "Error updating remarks: " . $e->getMessage();
    }
}

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $selected_entries = $_POST['selected_entries'] ?? [];
    $bulk_action = $_POST['bulk_action'];
    $bulk_remarks = $_POST['bulk_remarks'] ?? '';
    
    if (!empty($selected_entries)) {
        try {
            $conn->beginTransaction();
            
            foreach ($selected_entries as $entry_id) {
                if ($bulk_action === 'mark_completed') {
                    $stmt = $conn->prepare("
                        UPDATE research_monitoring 
                        SET status = 'completed', progress_percentage = 100, advisor_remarks = CONCAT(COALESCE(advisor_remarks, ''), '\n', ?), updated_at = NOW()
                        WHERE id = ? AND advisor_id = ?
                    ");
                    $stmt->execute(["Bulk completed: " . $bulk_remarks, $entry_id, $_SESSION['user_id']]);
                } elseif ($bulk_action === 'mark_in_progress') {
                    $stmt = $conn->prepare("
                        UPDATE research_monitoring 
                        SET status = 'in_progress', advisor_remarks = CONCAT(COALESCE(advisor_remarks, ''), '\n', ?), updated_at = NOW()
                        WHERE id = ? AND advisor_id = ?
                    ");
                    $stmt->execute(["Bulk in progress: " . $bulk_remarks, $entry_id, $_SESSION['user_id']]);
                }
            }
            
            $conn->commit();
            $success_message = "Bulk action completed for " . count($selected_entries) . " entries!";
        } catch (PDOException $e) {
            $conn->rollback();
            $error_message = "Error performing bulk action: " . $e->getMessage();
        }
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$type_filter = $_GET['type'] ?? 'all';
$priority_filter = $_GET['priority'] ?? 'all';
$search_query = $_GET['search'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Get advisor's assigned groups with statistics
$stmt = $conn->prepare("
    SELECT rg.id, rg.group_name, rg.research_title,
           COUNT(DISTINCT gm.user_id) as member_count,
           COUNT(DISTINCT rm.id) as monitoring_count,
           COUNT(DISTINCT CASE WHEN rm.status = 'completed' THEN rm.id END) as completed_count,
           COUNT(DISTINCT CASE WHEN rm.status = 'pending' THEN rm.id END) as pending_count,
           AVG(rm.progress_percentage) as avg_progress
    FROM research_groups rg
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN research_monitoring rm ON rg.id = rm.group_id AND rm.advisor_id = ?
    WHERE rg.advisor_id = ? AND rg.status = 'active'
    GROUP BY rg.id, rg.group_name, rg.research_title
    ORDER BY rg.group_name
");
$stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
$assigned_groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected group for monitoring
$selected_group_id = $_GET['group'] ?? null;
$monitoring_entries = [];
$group_info = null;
$group_members = [];
$group_statistics = [];

if ($selected_group_id) {
    // Verify the group belongs to this advisor
    $stmt = $conn->prepare("
        SELECT rg.*, COUNT(gm.user_id) as member_count
        FROM research_groups rg
        LEFT JOIN group_members gm ON rg.id = gm.group_id
        WHERE rg.id = ? AND rg.advisor_id = ?
        GROUP BY rg.id
    ");
    $stmt->execute([$selected_group_id, $_SESSION['user_id']]);
    $group_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($group_info) {
        // Get group members
        $stmt = $conn->prepare("
            SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) as name, 
                   u.academic_year, u.section, u.email,
                   COUNT(rm.id) as monitoring_count,
                   AVG(rm.progress_percentage) as avg_progress
            FROM group_members gm
            INNER JOIN users u ON gm.user_id = u.id
            LEFT JOIN research_monitoring rm ON u.id = rm.student_id AND rm.group_id = ?
            WHERE gm.group_id = ?
            GROUP BY u.id, u.first_name, u.last_name, u.academic_year, u.section, u.email
            ORDER BY u.first_name, u.last_name
        ");
        $stmt->execute([$selected_group_id, $selected_group_id]);
        $group_members = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Build monitoring query with filters
        $where_conditions = ["rm.group_id = ?", "rm.advisor_id = ?"];
        $params = [$selected_group_id, $_SESSION['user_id']];
        
        if ($status_filter !== 'all') {
            $where_conditions[] = "rm.status = ?";
            $params[] = $status_filter;
        }
        
        if ($type_filter !== 'all') {
            $where_conditions[] = "rm.monitoring_type = ?";
            $params[] = $type_filter;
        }
        
        if ($priority_filter !== 'all') {
            $where_conditions[] = "rm.priority = ?";
            $params[] = $priority_filter;
        }
        
        if (!empty($search_query)) {
            $where_conditions[] = "(rm.purpose LIKE ? OR rm.advisor_remarks LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ?)";
            $search_param = '%' . $search_query . '%';
            $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
        }
        
        if (!empty($date_from)) {
            $where_conditions[] = "DATE(rm.monitoring_date) >= ?";
            $params[] = $date_from;
        }
        
        if (!empty($date_to)) {
            $where_conditions[] = "DATE(rm.monitoring_date) <= ?";
            $params[] = $date_to;
        }
        
        $where_clause = implode(' AND ', $where_conditions);
        
        // Get monitoring entries for the selected group
        $stmt = $conn->prepare("
            SELECT rm.*, 
                   CONCAT(s.first_name, ' ', s.last_name) as student_name,
                   s.academic_year, s.section, s.email
            FROM research_monitoring rm
            INNER JOIN users s ON rm.student_id = s.id
            WHERE {$where_clause}
            ORDER BY rm.monitoring_date DESC, rm.priority DESC
        ");
        $stmt->execute($params);
        $monitoring_entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get group statistics
        $stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total_entries,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                COUNT(CASE WHEN status = 'in_progress' THEN 1 END) as in_progress_count,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_count,
                COUNT(CASE WHEN priority = 'high' THEN 1 END) as high_priority_count,
                AVG(progress_percentage) as avg_progress,
                COUNT(CASE WHEN deadline IS NOT NULL AND deadline < NOW() AND status != 'completed' THEN 1 END) as overdue_count
            FROM research_monitoring 
            WHERE group_id = ? AND advisor_id = ?
        ");
        $stmt->execute([$selected_group_id, $_SESSION['user_id']]);
        $group_statistics = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

// Get overall statistics for dashboard
$stmt = $conn->prepare("
    SELECT 
        COUNT(DISTINCT rm.group_id) as total_groups,
        COUNT(*) as total_entries,
        COUNT(CASE WHEN rm.status = 'pending' THEN 1 END) as pending_entries,
        COUNT(CASE WHEN rm.status = 'completed' THEN 1 END) as completed_entries,
        COUNT(CASE WHEN rm.deadline IS NOT NULL AND rm.deadline < NOW() AND rm.status != 'completed' THEN 1 END) as overdue_entries,
        AVG(rm.progress_percentage) as overall_progress
    FROM research_monitoring rm
    INNER JOIN research_groups rg ON rm.group_id = rg.id
    WHERE rm.advisor_id = ? AND rg.status = 'active'
");
$stmt->execute([$_SESSION['user_id']]);
$overall_stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enhanced Research Monitoring - Advisor Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --dark-gray: #374151;
            --border-color: #e5e7eb;
            --success-green: #10b981;
            --danger-red: #ef4444;
            --warning-orange: #f59e0b;
            --shadow-light: 0 2px 10px rgba(0,0,0,0.1);
            --shadow-medium: 0 4px 20px rgba(0,0,0,0.15);
            --border-radius: 12px;
            --transition: all 0.3s ease;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background-color: var(--light-gray);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
        }
        
        .navbar {
            background-color: var(--primary-blue);
            box-shadow: var(--shadow-light);
            padding: 1rem 0;
        }
        
        .navbar-brand {
            color: var(--white) !important;
            font-weight: 700;
            font-size: 1.5rem;
        }
        
        .nav-link {
            color: var(--white) !important;
            font-weight: 500;
            transition: var(--transition);
        }
        
        .nav-link:hover {
            color: var(--accent-yellow) !important;
        }
        
        .container-fluid {
            padding: 2rem;
        }
        
        .page-header {
            background-color: var(--white);
            border-radius: var(--border-radius);
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-light);
            border-left: 5px solid var(--accent-yellow);
        }
        
        .page-title {
            color: var(--primary-blue);
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background-color: var(--white);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            text-align: center;
            box-shadow: var(--shadow-light);
            transition: var(--transition);
            border-top: 4px solid var(--secondary-blue);
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-medium);
        }
        
        .stat-card.yellow {
            border-top-color: var(--accent-yellow);
        }
        
        .stat-card.blue {
            border-top-color: var(--secondary-blue);
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }
        
        .stat-label {
            color: var(--dark-gray);
            font-weight: 500;
            font-size: 0.9rem;
        }
        
        .card {
            background-color: var(--white);
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-light);
            margin-bottom: 2rem;
        }
        
        .card-header {
            background-color: var(--primary-blue);
            color: var(--white);
            border-radius: var(--border-radius) var(--border-radius) 0 0 !important;
            padding: 1.5rem;
            border: none;
        }
        
        .card-header.yellow {
            background-color: var(--accent-yellow);
            color: var(--dark-gray);
        }
        
        .card-title {
            margin: 0;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .group-card {
            background-color: var(--white);
            border: 2px solid var(--border-color);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: var(--transition);
            cursor: pointer;
        }
        
        .group-card:hover {
            border-color: var(--secondary-blue);
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }
        
        .group-card.selected {
            border-color: var(--accent-yellow);
            background-color: var(--light-yellow);
            border-width: 3px;
        }
        
        .group-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(80px, 1fr));
            gap: 0.5rem;
            margin-top: 1rem;
        }
        
        .group-stat {
            text-align: center;
            padding: 0.5rem;
            background-color: var(--light-gray);
            border-radius: 8px;
        }
        
        .group-stat-number {
            font-weight: 700;
            color: var(--primary-blue);
            font-size: 1.1rem;
        }
        
        .group-stat-label {
            font-size: 0.7rem;
            color: var(--dark-gray);
            margin-top: 0.2rem;
        }
        
        .filters-section {
            background-color: var(--white);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-light);
            border-left: 5px solid var(--secondary-blue);
        }
        
        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            align-items: end;
        }
        
        .monitoring-entry {
            background-color: var(--white);
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: var(--transition);
            position: relative;
        }
        
        .monitoring-entry:hover {
            box-shadow: var(--shadow-medium);
            transform: translateY(-2px);
        }
        
        .monitoring-entry.high-priority {
            border-left: 5px solid var(--danger-red);
        }
        
        .monitoring-entry.medium-priority {
            border-left: 5px solid var(--accent-yellow);
        }
        
        .monitoring-entry.low-priority {
            border-left: 5px solid var(--success-green);
        }
        
        .monitoring-header {
            display: flex;
            justify-content: between;
            align-items: start;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .student-info {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .student-badge {
            background-color: var(--secondary-blue);
            color: var(--white);
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .monitoring-meta {
            display: flex;
            flex-direction: column;
            align-items: end;
            gap: 0.3rem;
        }
        
        .monitoring-date {
            color: var(--dark-gray);
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .priority-badge {
            padding: 0.2rem 0.6rem;
            border-radius: 15px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .priority-high {
            background-color: var(--danger-red);
            color: var(--white);
        }
        
        .priority-medium {
            background-color: var(--accent-yellow);
            color: var(--dark-gray);
        }
        
        .priority-low {
            background-color: var(--success-green);
            color: var(--white);
        }
        
        .status-badge {
            padding: 0.3rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-pending {
            background-color: var(--warning-orange);
            color: var(--white);
        }
        
        .status-in-progress {
            background-color: var(--secondary-blue);
            color: var(--white);
        }
        
        .status-completed {
            background-color: var(--success-green);
            color: var(--white);
        }
        
        .purpose-section {
            background-color: var(--light-gray);
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
            border-left: 4px solid var(--secondary-blue);
        }
        
        .remarks-section {
            background-color: var(--light-yellow);
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
            border-left: 4px solid var(--accent-yellow);
        }
        
        .progress-bar-container {
            background-color: var(--border-color);
            border-radius: 10px;
            height: 8px;
            margin: 0.5rem 0;
            overflow: hidden;
        }
        
        .progress-bar {
            height: 100%;
            background-color: var(--success-green);
            border-radius: 10px;
            transition: var(--transition);
        }
        
        .btn {
            border-radius: 8px;
            font-weight: 500;
            padding: 0.6rem 1.2rem;
            transition: var(--transition);
            border: none;
        }
        
        .btn-primary {
            background-color: var(--primary-blue);
            color: var(--white);
        }
        
        .btn-primary:hover {
            background-color: var(--secondary-blue);
            transform: translateY(-2px);
        }
        
        .btn-warning {
            background-color: var(--accent-yellow);
            color: var(--dark-gray);
        }
        
        .btn-warning:hover {
            background-color: #f59e0b;
            transform: translateY(-2px);
        }
        
        .btn-success {
            background-color: var(--success-green);
            color: var(--white);
        }
        
        .btn-success:hover {
            background-color: #059669;
            transform: translateY(-2px);
        }
        
        .btn-outline-primary {
            border: 2px solid var(--primary-blue);
            color: var(--primary-blue);
            background-color: transparent;
        }
        
        .btn-outline-primary:hover {
            background-color: var(--primary-blue);
            color: var(--white);
        }
        
        .form-control, .form-select {
            border: 2px solid var(--border-color);
            border-radius: 8px;
            padding: 0.6rem 1rem;
            transition: var(--transition);
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 0.2rem rgba(59, 130, 246, 0.25);
        }
        
        .alert {
            border-radius: var(--border-radius);
            border: none;
            padding: 1rem 1.5rem;
        }
        
        .alert-success {
            background-color: #d1fae5;
            color: #065f46;
            border-left: 5px solid var(--success-green);
        }
        
        .alert-danger {
            background-color: #fee2e2;
            color: #991b1b;
            border-left: 5px solid var(--danger-red);
        }
        
        .alert-warning {
            background-color: var(--light-yellow);
            color: #92400e;
            border-left: 5px solid var(--accent-yellow);
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: var(--dark-gray);
        }
        
        .empty-state i {
            font-size: 4rem;
            color: var(--border-color);
            margin-bottom: 1rem;
        }
        
        .bulk-actions {
            background-color: var(--light-yellow);
            border: 2px solid var(--accent-yellow);
            border-radius: var(--border-radius);
            padding: 1rem;
            margin-bottom: 1rem;
            display: none;
        }
        
        .bulk-actions.show {
            display: block;
        }
        
        .deadline-warning {
            background-color: #fef2f2;
            color: var(--danger-red);
            padding: 0.5rem;
            border-radius: 6px;
            font-size: 0.8rem;
            margin-top: 0.5rem;
        }
        
        .monitoring-type-badge {
            background-color: var(--light-gray);
            color: var(--dark-gray);
            padding: 0.2rem 0.6rem;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 500;
            text-transform: capitalize;
        }
        
        @media (max-width: 768px) {
            .container-fluid {
                padding: 1rem;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .stats-overview {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            }
            
            .filter-row {
                grid-template-columns: 1fr;
            }
            
            .monitoring-header {
                flex-direction: column;
                align-items: start;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg">
        <div class="container">
            <a class="navbar-brand" href="enhanced_dashboard.php">
                <i class="fas fa-microscope me-2"></i>Research Portal
            </a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="enhanced_dashboard.php">
                    <i class="fas fa-tachometer-alt me-1"></i>Dashboard
                </a>
                <a class="nav-link" href="../logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i>Logout
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-chart-line"></i>
                Enhanced Research Monitoring
            </h1>
            <p class="text-muted mb-0">Comprehensive research progress tracking and monitoring system</p>
        </div>

        <!-- Overall Statistics -->
        <div class="stats-overview">
            <div class="stat-card blue">
                <div class="stat-number"><?php echo $overall_stats['total_groups'] ?? 0; ?></div>
                <div class="stat-label">Active Groups</div>
            </div>
            <div class="stat-card yellow">
                <div class="stat-number"><?php echo $overall_stats['total_entries'] ?? 0; ?></div>
                <div class="stat-label">Total Entries</div>
            </div>
            <div class="stat-card blue">
                <div class="stat-number"><?php echo $overall_stats['pending_entries'] ?? 0; ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat-card yellow">
                <div class="stat-number"><?php echo $overall_stats['completed_entries'] ?? 0; ?></div>
                <div class="stat-label">Completed</div>
            </div>
            <div class="stat-card blue">
                <div class="stat-number"><?php echo $overall_stats['overdue_entries'] ?? 0; ?></div>
                <div class="stat-label">Overdue</div>
            </div>
            <div class="stat-card yellow">
                <div class="stat-number"><?php echo number_format($overall_stats['overall_progress'] ?? 0, 1); ?>%</div>
                <div class="stat-label">Overall Progress</div>
            </div>
        </div>

        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?php echo $success_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Groups List -->
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">
                            <i class="fas fa-users"></i>
                            Research Groups
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($assigned_groups)): ?>
                            <div class="empty-state">
                                <i class="fas fa-users"></i>
                                <h6>No Groups Assigned</h6>
                                <p class="small">No research groups have been assigned to you yet.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($assigned_groups as $group): ?>
                                <a href="?group=<?php echo $group['id']; ?>" class="text-decoration-none">
                                    <div class="group-card <?php echo ($selected_group_id == $group['id']) ? 'selected' : ''; ?>">
                                        <h6 class="mb-2"><?php echo htmlspecialchars($group['group_name']); ?></h6>
                                        <p class="text-muted mb-2 small"><?php echo htmlspecialchars(substr($group['research_title'], 0, 80)) . (strlen($group['research_title']) > 80 ? '...' : ''); ?></p>
                                        
                                        <div class="group-stats">
                                            <div class="group-stat">
                                                <div class="group-stat-number"><?php echo $group['member_count']; ?></div>
                                                <div class="group-stat-label">Members</div>
                                            </div>
                                            <div class="group-stat">
                                                <div class="group-stat-number"><?php echo $group['monitoring_count']; ?></div>
                                                <div class="group-stat-label">Entries</div>
                                            </div>
                                            <div class="group-stat">
                                                <div class="group-stat-number"><?php echo $group['completed_count']; ?></div>
                                                <div class="group-stat-label">Done</div>
                                            </div>
                                            <div class="group-stat">
                                                <div class="group-stat-number"><?php echo number_format($group['avg_progress'] ?? 0, 0); ?>%</div>
                                                <div class="group-stat-label">Progress</div>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Monitoring Details -->
            <div class="col-lg-8">
                <?php if ($group_info): ?>
                    <!-- Group Statistics -->
                    <?php if (!empty($group_statistics)): ?>
                        <div class="card">
                            <div class="card-header yellow">
                                <h5 class="card-title">
                                    <i class="fas fa-chart-bar"></i>
                                    Group Statistics - <?php echo htmlspecialchars($group_info['group_name']); ?>
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-2">
                                        <div class="text-center">
                                            <div class="stat-number text-primary"><?php echo $group_statistics['total_entries']; ?></div>
                                            <div class="stat-label">Total</div>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="text-center">
                                            <div class="stat-number text-warning"><?php echo $group_statistics['pending_count']; ?></div>
                                            <div class="stat-label">Pending</div>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="text-center">
                                            <div class="stat-number text-info"><?php echo $group_statistics['in_progress_count']; ?></div>
                                            <div class="stat-label">In Progress</div>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="text-center">
                                            <div class="stat-number text-success"><?php echo $group_statistics['completed_count']; ?></div>
                                            <div class="stat-label">Completed</div>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="text-center">
                                            <div class="stat-number text-danger"><?php echo $group_statistics['overdue_count']; ?></div>
                                            <div class="stat-label">Overdue</div>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="text-center">
                                            <div class="stat-number"><?php echo number_format($group_statistics['avg_progress'], 1); ?>%</div>
                                            <div class="stat-label">Avg Progress</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Add New Monitoring Entry -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-plus"></i>
                                Add New Monitoring Entry
                            </h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="group_id" value="<?php echo $selected_group_id; ?>">
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Group</label>
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($group_info['group_name']); ?>" readonly>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-3">
                                            <label class="form-label">Monitoring Type</label>
                                            <select class="form-select" name="monitoring_type" required>
                                                <option value="general">General</option>
                                                <option value="progress_check">Progress Check</option>
                                                <option value="document_review">Document Review</option>
                                                <option value="meeting">Meeting</option>
                                                <option value="presentation">Presentation</option>
                                                <option value="milestone">Milestone</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="mb-3">
                                            <label class="form-label">Priority</label>
                                            <select class="form-select" name="priority" required>
                                                <option value="low">Low</option>
                                                <option value="medium" selected>Medium</option>
                                                <option value="high">High</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Deadline (Optional)</label>
                                            <input type="datetime-local" class="form-control" name="deadline">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="alert alert-warning">
                                            <i class="fas fa-info-circle me-2"></i>
                                            This entry will be sent to all <?php echo count($group_members); ?> group members
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="purpose" class="form-label">Purpose of Monitoring</label>
                                    <textarea class="form-control" id="purpose" name="purpose" rows="4" 
                                              placeholder="Describe the purpose, objectives, and expected outcomes of this monitoring session..." required></textarea>
                                </div>
                                
                                <button type="submit" name="add_monitoring" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Add Monitoring Entry
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Filters -->
                    <div class="filters-section">
                        <h6 class="mb-3"><i class="fas fa-filter me-2"></i>Filters & Search</h6>
                        <form method="GET" id="filterForm">
                            <input type="hidden" name="group" value="<?php echo $selected_group_id; ?>">
                            <div class="filter-row">
                                <div>
                                    <label class="form-label">Search</label>
                                    <input type="text" class="form-control" name="search" value="<?php echo htmlspecialchars($search_query); ?>" placeholder="Search purpose, remarks, students...">
                                </div>
                                <div>
                                    <label class="form-label">Status</label>
                                    <select class="form-select" name="status">
                                        <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                                        <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                        <option value="in_progress" <?php echo $status_filter === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                        <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Type</label>
                                    <select class="form-select" name="type">
                                        <option value="all" <?php echo $type_filter === 'all' ? 'selected' : ''; ?>>All Types</option>
                                        <option value="general" <?php echo $type_filter === 'general' ? 'selected' : ''; ?>>General</option>
                                        <option value="progress_check" <?php echo $type_filter === 'progress_check' ? 'selected' : ''; ?>>Progress Check</option>
                                        <option value="document_review" <?php echo $type_filter === 'document_review' ? 'selected' : ''; ?>>Document Review</option>
                                        <option value="meeting" <?php echo $type_filter === 'meeting' ? 'selected' : ''; ?>>Meeting</option>
                                        <option value="presentation" <?php echo $type_filter === 'presentation' ? 'selected' : ''; ?>>Presentation</option>
                                        <option value="milestone" <?php echo $type_filter === 'milestone' ? 'selected' : ''; ?>>Milestone</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Priority</label>
                                    <select class="form-select" name="priority">
                                        <option value="all" <?php echo $priority_filter === 'all' ? 'selected' : ''; ?>>All Priorities</option>
                                        <option value="high" <?php echo $priority_filter === 'high' ? 'selected' : ''; ?>>High</option>
                                        <option value="medium" <?php echo $priority_filter === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                        <option value="low" <?php echo $priority_filter === 'low' ? 'selected' : ''; ?>>Low</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Date From</label>
                                    <input type="date" class="form-control" name="date_from" value="<?php echo $date_from; ?>">
                                </div>
                                <div>
                                    <label class="form-label">Date To</label>
                                    <input type="date" class="form-control" name="date_to" value="<?php echo $date_to; ?>">
                                </div>
                                <div>
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-search me-1"></i>Apply Filters
                                    </button>
                                </div>
                                <div>
                                    <a href="?group=<?php echo $selected_group_id; ?>" class="btn btn-outline-primary w-100">
                                        <i class="fas fa-times me-1"></i>Clear
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- Bulk Actions -->
                    <div class="bulk-actions" id="bulkActions">
                        <form method="POST" id="bulkForm">
                            <div class="row align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label">Bulk Action</label>
                                    <select class="form-select" name="bulk_action" required>
                                        <option value="">Select Action</option>
                                        <option value="mark_completed">Mark as Completed</option>
                                        <option value="mark_in_progress">Mark as In Progress</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Bulk Remarks (Optional)</label>
                                    <input type="text" class="form-control" name="bulk_remarks" placeholder="Add remarks for selected entries...">
                                </div>
                                <div class="col-md-3">
                                    <button type="submit" class="btn btn-warning w-100">
                                        <i class="fas fa-check me-1"></i>Apply to Selected
                                    </button>
                                </div>
                            </div>
                            <div id="selectedEntries"></div>
                        </form>
                    </div>

                    <!-- Monitoring History -->
                    <div class="card">
                        <div class="card-header yellow">
                            <h5 class="card-title">
                                <i class="fas fa-history"></i>
                                Monitoring History (<?php echo count($monitoring_entries); ?> entries)
                            </h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($monitoring_entries)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-clipboard-list"></i>
                                    <h6>No Monitoring Entries Found</h6>
                                    <p class="small">No monitoring entries match your current filters. Try adjusting your search criteria or add the first entry above!</p>
                                </div>
                            <?php else: ?>
                                <div class="mb-3">
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="selectAllEntries()">
                                        <i class="fas fa-check-square me-1"></i>Select All
                                    </button>
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="clearAllSelections()">
                                        <i class="fas fa-square me-1"></i>Clear All
                                    </button>
                                </div>
                                
                                <?php foreach ($monitoring_entries as $entry): ?>
                                    <div class="monitoring-entry <?php echo $entry['priority']; ?>-priority">
                                        <div class="monitoring-header">
                                            <div class="student-info">
                                                <input type="checkbox" class="form-check-input me-2 entry-checkbox" value="<?php echo $entry['id']; ?>" onchange="updateBulkActions()">
                                                <span class="student-badge">
                                                    <i class="fas fa-user me-1"></i>
                                                    <?php echo htmlspecialchars($entry['student_name']); ?>
                                                </span>
                                                <span class="monitoring-type-badge"><?php echo htmlspecialchars($entry['monitoring_type']); ?></span>
                                            </div>
                                            <div class="monitoring-meta">
                                                <div class="monitoring-date">
                                                    <i class="fas fa-calendar me-1"></i>
                                                    <?php echo date('M d, Y - h:i A', strtotime($entry['monitoring_date'])); ?>
                                                </div>
                                                <div>
                                                    <span class="priority-badge priority-<?php echo $entry['priority']; ?>">
                                                        <?php echo ucfirst($entry['priority']); ?>
                                                    </span>
                                                    <span class="status-badge status-<?php echo str_replace('_', '-', $entry['status']); ?>">
                                                        <?php echo ucwords(str_replace('_', ' ', $entry['status'])); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <?php if ($entry['deadline']): ?>
                                            <div class="deadline-warning">
                                                <i class="fas fa-clock me-1"></i>
                                                Deadline: <?php echo date('M d, Y - h:i A', strtotime($entry['deadline'])); ?>
                                                <?php if (strtotime($entry['deadline']) < time() && $entry['status'] !== 'completed'): ?>
                                                    <strong>(OVERDUE)</strong>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="purpose-section">
                                            <strong><i class="fas fa-bullseye me-2"></i>Purpose:</strong>
                                            <p class="mb-0 mt-2"><?php echo nl2br(htmlspecialchars($entry['purpose'])); ?></p>
                                        </div>

                                        <div class="remarks-section">
                                            <strong><i class="fas fa-comment me-2"></i>Progress & Remarks:</strong>
                                            <form method="POST" class="mt-2">
                                                <input type="hidden" name="monitoring_id" value="<?php echo $entry['id']; ?>">
                                                
                                                <div class="row">
                                                    <div class="col-md-4">
                                                        <label class="form-label">Status</label>
                                                        <select class="form-select" name="status">
                                                            <option value="pending" <?php echo $entry['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                            <option value="in_progress" <?php echo $entry['status'] === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                                            <option value="completed" <?php echo $entry['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label">Progress (%)</label>
                                                        <input type="number" class="form-control" name="progress_percentage" min="0" max="100" value="<?php echo $entry['progress_percentage'] ?? 0; ?>">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label">Progress Bar</label>
                                                        <div class="progress-bar-container">
                                                            <div class="progress-bar" style="width: <?php echo $entry['progress_percentage'] ?? 0; ?>%"></div>
                                                        </div>
                                                        <small class="text-muted"><?php echo $entry['progress_percentage'] ?? 0; ?>% Complete</small>
                                                    </div>
                                                </div>
                                                
                                                <div class="mb-2 mt-3">
                                                    <label class="form-label">Your Remarks</label>
                                                    <textarea class="form-control" name="advisor_remarks" rows="3" 
                                                              placeholder="Add your observations, feedback, and recommendations..."><?php echo htmlspecialchars($entry['advisor_remarks'] ?? ''); ?></textarea>
                                                </div>
                                                
                                                <button type="submit" name="update_remarks" class="btn btn-success">
                                                    <i class="fas fa-save me-1"></i>Update Progress & Remarks
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card">
                        <div class="card-body text-center py-5">
                            <i class="fas fa-arrow-left fa-4x text-muted mb-3"></i>
                            <h5 class="text-muted">Select a Research Group</h5>
                            <p class="text-muted">Choose a research group from the left panel to manage monitoring entries, track progress, and add remarks.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    
    <script>
        // Initialize Select2 for better dropdowns
        $(document).ready(function() {
            $('.form-select').select2({
                theme: 'bootstrap-5',
                width: '100%'
            });
        });
        
        // Bulk actions functionality
        function updateBulkActions() {
            const checkboxes = document.querySelectorAll('.entry-checkbox:checked');
            const bulkActions = document.getElementById('bulkActions');
            const selectedEntries = document.getElementById('selectedEntries');
            
            if (checkboxes.length > 0) {
                bulkActions.classList.add('show');
                
                // Add hidden inputs for selected entries
                selectedEntries.innerHTML = '';
                checkboxes.forEach(checkbox => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'selected_entries[]';
                    input.value = checkbox.value;
                    selectedEntries.appendChild(input);
                });
            } else {
                bulkActions.classList.remove('show');
            }
        }
        
        function selectAllEntries() {
            const checkboxes = document.querySelectorAll('.entry-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = true;
            });
            updateBulkActions();
        }
        
        function clearAllSelections() {
            const checkboxes = document.querySelectorAll('.entry-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = false;
            });
            updateBulkActions();
        }
        
        // Auto-submit filters on change
        document.querySelectorAll('#filterForm select, #filterForm input[type="date"]').forEach(element => {
            element.addEventListener('change', function() {
                document.getElementById('filterForm').submit();
            });
        });
        
              // Search with delay
        let searchTimeout;
        const searchInput = document.querySelector('input[name="search"]');
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    document.getElementById('filterForm').submit();
                }, 500); // 500ms delay
            });
        }
        
        // Auto-refresh functionality
        function autoRefresh() {
            if (document.getElementById('autoRefresh').checked) {
                setTimeout(() => {
                    window.location.reload();
                }, 30000); // Refresh every 30 seconds
            }
        }
        
        // Initialize auto-refresh if checkbox is checked
        const autoRefreshCheckbox = document.getElementById('autoRefresh');
        if (autoRefreshCheckbox && autoRefreshCheckbox.checked) {
            autoRefresh();
        }
        
        // Handle auto-refresh toggle
        if (autoRefreshCheckbox) {
            autoRefreshCheckbox.addEventListener('change', function() {
                if (this.checked) {
                    autoRefresh();
                }
            });
        }
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl+A to select all
            if (e.ctrlKey && e.key === 'a') {
                e.preventDefault();
                selectAllEntries();
            }
            // Escape to clear selection
            if (e.key === 'Escape') {
                clearAllSelections();
            }
        });
        
        // Initialize tooltips
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        const tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    
    </script>
</body>
</html>