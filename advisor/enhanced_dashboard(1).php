<?php
session_start();
require_once '../db/database.php';

// Check if user is logged in and is an advisor
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'advisor') {
    header('Location: ../login.php');
    exit();
}

$advisor_id = $_SESSION['user_id'];

try {
    
    // Get advisor information
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'advisor'");
    $stmt->execute([$advisor_id]);
    $advisor = $stmt->fetch();
    
    if (!$advisor) {
        header('Location: ../index.php');
        exit();
    }

    // Get assigned research groups with detailed information
    $stmt = $pdo->prepare("
        SELECT 
            rg.id,
            rg.group_name,
            rg.research_title,
            rg.stage,
            rg.created_at,
            COUNT(DISTINCT gm.student_id) as member_count,
            COUNT(DISTINCT d.id) as total_documents,
            COUNT(DISTINCT CASE WHEN d.status = 'pending' THEN d.id END) as pending_documents,
            COUNT(DISTINCT CASE WHEN cl.status = 'pending' THEN cl.id END) as pending_tasks,
            COUNT(DISTINCT CASE WHEN cl.status = 'completed' THEN cl.id END) as completed_tasks
        FROM research_groups rg
        LEFT JOIN group_members gm ON rg.id = gm.group_id
        LEFT JOIN documents d ON rg.id = d.group_id
        LEFT JOIN checklist cl ON rg.id = cl.group_id
        WHERE rg.advisor_id = ?
        GROUP BY rg.id, rg.group_name, rg.research_title, rg.stage, rg.created_at
        ORDER BY rg.created_at DESC
    ");
    $stmt->execute([$advisor_id]);
    $assigned_groups = $stmt->fetchAll();

    // Get pending documents for review
    $stmt = $pdo->prepare("
        SELECT 
            d.id,
            d.title,
            d.file_path,
            d.uploaded_at,
            d.review_deadline,
            rg.group_name,
            u.full_name as student_name
        FROM documents d
        JOIN research_groups rg ON d.group_id = rg.id
        LEFT JOIN users u ON d.uploaded_by = u.id
        WHERE rg.advisor_id = ? AND d.status = 'pending'
        ORDER BY d.review_deadline ASC, d.uploaded_at DESC
        LIMIT 10
    ");
    $stmt->execute([$advisor_id]);
    $pending_documents = $stmt->fetchAll();

    // Get upcoming deadlines
    $stmt = $pdo->prepare("
        SELECT 
            d.id,
            d.title,
            d.review_deadline,
            rg.group_name
        FROM documents d
        JOIN research_groups rg ON d.group_id = rg.id
        WHERE rg.advisor_id = ? 
        AND d.status = 'pending' 
        AND d.review_deadline IS NOT NULL
        AND d.review_deadline >= CURDATE()
        ORDER BY d.review_deadline ASC
        LIMIT 8
    ");
    $stmt->execute([$advisor_id]);
    $upcoming_deadlines = $stmt->fetchAll();

    // Calculate dashboard statistics
    $total_groups = count($assigned_groups);
    $total_pending_documents = array_sum(array_column($assigned_groups, 'pending_documents'));
    $total_pending_tasks = array_sum(array_column($assigned_groups, 'pending_tasks'));
    $total_students = array_sum(array_column($assigned_groups, 'member_count'));
    
    // Get research monitoring statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_monitoring,
            COUNT(CASE WHEN rm.status = 'completed' THEN 1 END) as completed_monitoring,
            COUNT(CASE WHEN rm.status = 'pending' THEN 1 END) as pending_monitoring,
            AVG(CASE WHEN rm.progress_percentage IS NOT NULL THEN rm.progress_percentage END) as avg_progress
        FROM research_monitoring rm
        JOIN research_groups rg ON rm.group_id = rg.id
        WHERE rg.advisor_id = ?
    ");
    $stmt->execute([$advisor_id]);
    $monitoring_stats = $stmt->fetch();

} catch (PDOException $e) {
    error_log("Dashboard Error: " . $e->getMessage());
    $assigned_groups = [];
    $pending_documents = [];
    $upcoming_deadlines = [];
    $total_groups = 0;
    $total_pending_documents = 0;
    $total_pending_tasks = 0;
    $total_students = 0;
    $monitoring_stats = ['total_monitoring' => 0, 'completed_monitoring' => 0, 'pending_monitoring' => 0, 'avg_progress' => 0];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enhanced Dashboard - Research Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-yellow: #FFD700;
            --secondary-yellow: #FFF8DC;
            --primary-blue: #1E3A8A;
            --secondary-blue: #3B82F6;
            --light-blue: #EBF4FF;
            --white: #FFFFFF;
            --text-dark: #1F2937;
            --text-light: #6B7280;
            --border-color: #E5E7EB;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --gradient-yellow: linear-gradient(135deg, #FFD700 0%, #FFA500 100%);
            --gradient-blue: linear-gradient(135deg, #1E3A8A 0%, #3B82F6 100%);
            --border-radius: 12px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--secondary-yellow) 0%, var(--light-blue) 100%);
            min-height: 100vh;
            color: var(--text-dark);
        }

        /* Sidebar Styles */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 280px;
            background: var(--gradient-blue);
            padding: 2rem 0;
            z-index: 1000;
            box-shadow: var(--shadow-lg);
            transition: all 0.3s ease;
        }

        .sidebar-brand {
            padding: 0 2rem 2rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 2rem;
        }

        .sidebar-brand h3 {
            color: var(--white);
            font-weight: 700;
            font-size: 1.5rem;
            margin: 0;
        }

        .sidebar-brand p {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.875rem;
            margin: 0.5rem 0 0;
        }

        .sidebar-nav {
            list-style: none;
            padding: 0;
        }

        .sidebar-nav-item {
            margin: 0.5rem 1rem;
        }

        .sidebar-nav-link {
            display: flex;
            align-items: center;
            padding: 1rem 1.5rem;
            color: rgba(255, 255, 255, 0.9);
            text-decoration: none;
            border-radius: var(--border-radius);
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .sidebar-nav-link:hover,
        .sidebar-nav-link.active {
            background: rgba(255, 255, 255, 0.1);
            color: var(--white);
            transform: translateX(5px);
        }

        .sidebar-nav-link i {
            width: 20px;
            margin-right: 1rem;
            font-size: 1.1rem;
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            padding: 2rem;
            min-height: 100vh;
        }

        /* Dashboard Header */
        .dashboard-header {
            background: var(--white);
            border-radius: var(--border-radius);
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
            border-left: 5px solid var(--primary-yellow);
        }

        .welcome-text h1 {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
        }

        .welcome-text p {
            color: var(--text-light);
            font-size: 1.1rem;
            margin: 0;
        }

        .quick-actions {
            display: flex;
            gap: 1rem;
            margin-top: 1.5rem;
        }

        .quick-action-btn {
            background: var(--gradient-yellow);
            color: var(--primary-blue);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: var(--border-radius);
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-sm);
        }

        .quick-action-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            color: var(--primary-blue);
        }

        /* Statistics Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--white);
            border-radius: var(--border-radius);
            padding: 2rem;
            box-shadow: var(--shadow-md);
            transition: all 0.3s ease;
            border-top: 4px solid var(--primary-yellow);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--gradient-blue);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
        }

        .stat-icon i {
            color: var(--white);
            font-size: 1.5rem;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
            transition: all 0.3s ease;
        }

        .stat-label {
            color: var(--text-light);
            font-weight: 500;
            font-size: 1rem;
        }

        /* Section Cards */
        .section-card {
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-md);
            margin-bottom: 2rem;
            overflow: hidden;
        }

        .section-header {
            background: var(--gradient-yellow);
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: between;
            align-items: center;
        }

        .section-title {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 1.25rem;
            margin: 0;
            display: flex;
            align-items: center;
        }

        .section-title i {
            margin-right: 0.75rem;
        }

        .section-badge {
            background: var(--primary-blue);
            color: var(--white);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.875rem;
        }

        .section-content {
            padding: 2rem;
        }

        /* Item Cards */
        .item-card {
            background: var(--light-blue);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 4px solid var(--primary-yellow);
            transition: all 0.3s ease;
        }

        .item-card:hover {
            transform: translateX(5px);
            box-shadow: var(--shadow-md);
        }

        .item-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
        }

        .item-title {
            font-weight: 600;
            color: var(--primary-blue);
            font-size: 1.1rem;
            margin-bottom: 0.5rem;
        }

        .item-meta {
            color: var(--text-light);
            font-size: 0.875rem;
        }

        .item-actions {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .btn {
            border-radius: var(--border-radius);
            font-weight: 500;
            padding: 0.5rem 1rem;
            transition: all 0.3s ease;
            border: none;
        }

        .btn-primary {
            background: var(--gradient-blue);
            color: var(--white);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .btn-warning {
            background: var(--gradient-yellow);
            color: var(--primary-blue);
        }

        .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
            color: var(--text-light);
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: var(--primary-yellow);
        }

        .empty-state h5 {
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }

        /* Badges */
        .badge {
            font-weight: 500;
            padding: 0.5rem 0.75rem;
            border-radius: 20px;
        }

        .bg-success {
            background: #10B981 !important;
        }

        .bg-warning {
            background: var(--primary-yellow) !important;
            color: var(--primary-blue) !important;
        }

        .bg-danger {
            background: #EF4444 !important;
        }

        /* Deadline Classes */
        .deadline-urgent {
            border-left-color: #EF4444 !important;
            background: #FEF2F2 !important;
        }

        .deadline-warning {
            border-left-color: var(--primary-yellow) !important;
            background: var(--secondary-yellow) !important;
        }

        .deadline-normal {
            border-left-color: #10B981 !important;
            background: #F0FDF4 !important;
        }

        /* Progress Bar */
        .progress {
            height: 8px;
            border-radius: 4px;
            background: var(--border-color);
            margin-top: 0.5rem;
        }

        .progress-bar {
            background: var(--gradient-yellow);
            border-radius: 4px;
            transition: width 0.3s ease;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .main-content {
                margin-left: 0;
                padding: 1rem;
            }

            .dashboard-header {
                padding: 1.5rem;
            }

            .welcome-text h1 {
                font-size: 2rem;
            }

            .quick-actions {
                flex-direction: column;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .item-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .item-actions {
                margin-top: 1rem;
            }
        }

        /* Animation Classes */
        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .pulse {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <nav class="sidebar">
        <div class="sidebar-brand">
            <h3><i class="fas fa-graduation-cap me-2"></i>RMS</h3>
            <p>Research Management System</p>
        </div>
        
        <ul class="sidebar-nav">
            <li class="sidebar-nav-item">
                <a href="enhanced_dashboard.php" class="sidebar-nav-link active">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="assigned_groups.php" class="sidebar-nav-link">
                    <i class="fas fa-users"></i>
                    Assigned Groups
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="review_documents.php" class="sidebar-nav-link">
                    <i class="fas fa-file-alt"></i>
                    Document Review
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="enhanced_research_monitoring.php" class="sidebar-nav-link">
                    <i class="fas fa-chart-line"></i>
                    Research Monitoring
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="manage_checklist.php" class="sidebar-nav-link">
                    <i class="fas fa-tasks"></i>
                    Manage Checklist
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="reports.php" class="sidebar-nav-link">
                    <i class="fas fa-chart-bar"></i>
                    Reports
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="profile.php" class="sidebar-nav-link">
                    <i class="fas fa-user"></i>
                    Profile
                </a>
            </li>
            <li class="sidebar-nav-item">
                <a href="../logout.php" class="sidebar-nav-link">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </a>
            </li>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Dashboard Header -->
        <div class="dashboard-header fade-in">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <div class="welcome-text">
                        <h1>Welcome back, <?php echo htmlspecialchars($advisor['full_name']); ?>!</h1>
                        <p><i class="fas fa-building me-2"></i><?php echo htmlspecialchars($advisor['department'] ?? 'Research Department'); ?></p>
                    </div>
                </div>
                <div class="col-md-4 text-end">
                    <div class="quick-actions">
                        <a href="assigned_groups.php" class="quick-action-btn">
                            <i class="fas fa-plus me-2"></i>New Group
                        </a>
                        <a href="review_documents.php" class="quick-action-btn">
                            <i class="fas fa-eye me-2"></i>Review Docs
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid fade-in">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-number"><?php echo $total_groups; ?></div>
                <div class="stat-label">Total Groups</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-file-alt"></i>
                </div>
                <div class="stat-number"><?php echo $total_pending_documents; ?></div>
                <div class="stat-label">Pending Documents</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-tasks"></i>
                </div>
                <div class="stat-number"><?php echo $total_pending_tasks; ?></div>
                <div class="stat-label">Pending Tasks</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <div class="stat-number"><?php echo $total_students; ?></div>
                <div class="stat-label">Total Students</div>
            </div>
        </div>

        <div class="row">
            <!-- Assigned Research Groups -->
            <div class="col-lg-8 mb-4">
                <div class="section-card fade-in">
                    <div class="section-header">
                        <h2 class="section-title">
                            <i class="fas fa-users"></i>
                            Assigned Research Groups
                        </h2>
                        <span class="section-badge"><?php echo count($assigned_groups); ?></span>
                    </div>
                    <div class="section-content">
                        <?php if (empty($assigned_groups)): ?>
                        <div class="empty-state">
                            <i class="fas fa-users"></i>
                            <h5>No Assigned Groups</h5>
                            <p>You haven't been assigned to any research groups yet.</p>
                        </div>
                        <?php else: ?>
                        <?php foreach ($assigned_groups as $group): ?>
                        <div class="item-card">
                            <div class="item-header">
                                <div>
                                    <div class="item-title"><?php echo htmlspecialchars($group['group_name']); ?></div>
                                    <div class="item-meta">
                                        Research: <?php echo htmlspecialchars($group['research_title'] ?? 'Not specified'); ?> • 
                                        Stage: <?php echo htmlspecialchars($group['stage'] ?? 'Not specified'); ?> • 
                                        Members: <?php echo $group['member_count']; ?> • 
                                        Documents: <?php echo $group['total_documents']; ?> • 
                                        Created: <?php echo date('M d, Y', strtotime($group['created_at'])); ?>
                                    </div>
                                    <?php if ($group['pending_documents'] > 0 || $group['pending_tasks'] > 0): ?>
                                    <div class="mt-2">
                                        <?php if ($group['pending_documents'] > 0): ?>
                                        <span class="badge bg-warning me-2"><?php echo $group['pending_documents']; ?> Pending Docs</span>
                                        <?php endif; ?>
                                        <?php if ($group['pending_tasks'] > 0): ?>
                                        <span class="badge bg-warning"><?php echo $group['pending_tasks']; ?> Pending Tasks</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <div class="text-end">
                                    <span class="badge bg-success"><?php echo ucfirst($group['stage'] ?? 'active'); ?></span>
                                </div>
                            </div>
                            <div class="item-actions">
                                <a href="view_group.php?id=<?php echo $group['id']; ?>" class="btn btn-primary">
                                    <i class="fas fa-eye me-1"></i>
                                    View Details
                                </a>
                                <a href="review_documents.php?group_id=<?php echo $group['id']; ?>" class="btn btn-warning">
                                    <i class="fas fa-file-alt me-1"></i>
                                    Review Documents
                                </a>
                                <a href="manage_checklist.php?group_id=<?php echo $group['id']; ?>" class="btn btn-primary">
                                    <i class="fas fa-tasks me-1"></i>
                                    Manage Checklist
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Pending Document Reviews -->
            <div class="col-lg-4 mb-4">
                <div class="section-card fade-in">
                    <div class="section-header">
                        <h2 class="section-title">
                            <i class="fas fa-file-alt"></i>
                            Pending Reviews
                        </h2>
                        <span class="section-badge"><?php echo count($pending_documents); ?></span>
                    </div>
                    <div class="section-content">
                        <?php if (empty($pending_documents)): ?>
                        <div class="empty-state">
                            <i class="fas fa-file-check"></i>
                            <h5>No Pending Reviews</h5>
                            <p>All documents have been reviewed.</p>
                        </div>
                        <?php else: ?>
                        <?php foreach ($pending_documents as $doc): ?>
                        <div class="item-card">
                            <div class="item-header">
                                <div>
                                    <div class="item-title"><?php echo htmlspecialchars($doc['title']); ?></div>
                                    <div class="item-meta">
                                        Group: <?php echo htmlspecialchars($doc['group_name']); ?> • 
                                        <?php if ($doc['student_name']): ?>
                                        Student: <?php echo htmlspecialchars($doc['student_name']); ?> • 
                                        <?php endif; ?>
                                        Uploaded: <?php echo date('M d, Y', strtotime($doc['uploaded_at'])); ?>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <?php if ($doc['review_deadline']): ?>
                                    <?php 
                                    $deadline = new DateTime($doc['review_deadline']);
                                    $now = new DateTime();
                                    $diff = $now->diff($deadline);
                                    $days_left = $deadline > $now ? $diff->days : -$diff->days;
                                    
                                    if ($days_left < 0) {
                                        echo '<span class="badge bg-danger">Overdue</span>';
                                    } elseif ($days_left <= 2) {
                                        echo '<span class="badge bg-warning">' . $days_left . ' days left</span>';
                                    } else {
                                        echo '<span class="badge bg-success">' . $days_left . ' days left</span>';
                                    }
                                    ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="item-actions">
                                <a href="review_documents.php?doc_id=<?php echo $doc['id']; ?>" class="btn btn-primary">
                                    <i class="fas fa-eye me-1"></i>
                                    Review Document
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Upcoming Deadlines -->
        <div class="row">
            <div class="col-12 mb-4">
                <div class="section-card fade-in">
                    <div class="section-header">
                        <h2 class="section-title">
                            <i class="fas fa-calendar-alt"></i>
                            Upcoming Deadlines
                        </h2>
                        <span class="section-badge"><?php echo count($upcoming_deadlines); ?></span>
                    </div>
                    <div class="section-content">
                        <?php if (empty($upcoming_deadlines)): ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-check"></i>
                            <h5>No Upcoming Deadlines</h5>
                            <p>No pending document review deadlines.</p>
                        </div>
                        <?php else: ?>
                        <div class="row">
                            <?php foreach ($upcoming_deadlines as $deadline): ?>
                            <?php 
                            $deadline_date = new DateTime($deadline['review_deadline']);
                            $now = new DateTime();
                            $diff = $now->diff($deadline_date);
                            $days_left = $deadline_date > $now ? $diff->days : -$diff->days;
                            
                            $deadline_class = 'deadline-normal';
                            if ($days_left <= 1) {
                                $deadline_class = 'deadline-urgent';
                            } elseif ($days_left <= 3) {
                                $deadline_class = 'deadline-warning';
                            }
                            ?>
                            <div class="col-md-6 col-lg-4 mb-3">
                                <div class="item-card <?php echo $deadline_class; ?>">
                                    <div class="item-header">
                                        <div>
                                            <div class="item-title"><?php echo htmlspecialchars($deadline['title'] ?? 'Document Review'); ?></div>
                                            <div class="item-meta">
                                                Group: <?php echo htmlspecialchars($deadline['group_name']); ?> • 
                                                Deadline: <?php echo date('M d, Y', strtotime($deadline['review_deadline'])); ?>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <?php 
                                            if ($days_left <= 1) {
                                                echo '<span class="badge bg-danger">Urgent</span>';
                                            } elseif ($days_left <= 3) {
                                                echo '<span class="badge bg-warning">Soon</span>';
                                            } else {
                                                echo '<span class="badge bg-success">' . $days_left . ' days</span>';
                                            }
                                            ?>
                                        </div>
                                    </div>
                                    <div class="item-actions">
                                        <a href="review_documents.php?doc_id=<?php echo $deadline['id']; ?>" class="btn btn-primary">
                                            <i class="fas fa-eye me-1"></i>
                                            Review Now
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Research Monitoring Overview -->
        <div class="row">
            <div class="col-12 mb-4">
                <div class="section-card fade-in">
                    <div class="section-header">
                        <h2 class="section-title">
                            <i class="fas fa-chart-line"></i>
                            Research Monitoring Overview
                        </h2>
                        <span class="section-badge"><?php echo $monitoring_stats['total_monitoring'] ?? 0; ?></span>
                    </div>
                    <div class="section-content">
                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <div class="stat-card">
                                    <div class="stat-icon">
                                        <i class="fas fa-clipboard-list"></i>
                                    </div>
                                    <div class="stat-number"><?php echo $monitoring_stats['total_monitoring'] ?? 0; ?></div>
                                    <div class="stat-label">Total Monitoring</div>
                                </div>
                            </div>
                            <div class="col-md-3 mb-3">
                                <div class="stat-card">
                                    <div class="stat-icon">
                                        <i class="fas fa-check-circle"></i>
                                    </div>
                                    <div class="stat-number"><?php echo $monitoring_stats['completed_monitoring'] ?? 0; ?></div>
                                    <div class="stat-label">Completed</div>
                                </div>
                            </div>
                            <div class="col-md-3 mb-3">
                                <div class="stat-card">
                                    <div class="stat-icon">
                                        <i class="fas fa-clock"></i>
                                    </div>
                                    <div class="stat-number"><?php echo $monitoring_stats['pending_monitoring'] ?? 0; ?></div>
                                    <div class="stat-label">Pending</div>
                                </div>
                            </div>
                            <div class="col-md-3 mb-3">
                                <div class="stat-card">
                                    <div class="stat-icon">
                                        <i class="fas fa-percentage"></i>
                                    </div>
                                    <div class="stat-number"><?php echo round($monitoring_stats['avg_progress'] ?? 0, 1); ?>%</div>
                                    <div class="stat-label">Avg Progress</div>
                                </div>
                            </div>
                        </div>
                        <div class="text-center mt-3">
                            <a href="enhanced_research_monitoring.php" class="btn btn-primary">
                                <i class="fas fa-chart-line me-2"></i>
                                View Detailed Monitoring
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-refresh statistics every 30 seconds
        setInterval(() => {
            if (document.hasFocus()) {
                fetch(window.location.href)
                    .then(response => response.text())
                    .then(html => {
                        const parser = new DOMParser();
                        const newDoc = parser.parseFromString(html, 'text/html');
                        
                        // Update statistics with animation
                        document.querySelectorAll('.stat-number').forEach((stat, index) => {
                            const newStat = newDoc.querySelectorAll('.stat-number')[index];
                            if (newStat && stat.textContent !== newStat.textContent) {
                                stat.style.transform = 'scale(1.1)';
                                stat.style.color = 'var(--primary-yellow)';
                                setTimeout(() => {
                                    stat.textContent = newStat.textContent;
                                    stat.style.transform = 'scale(1)';
                                    stat.style.color = 'var(--primary-blue)';
                                }, 200);
                            }
                        });
                        
                        // Update section badges
                        document.querySelectorAll('.section-badge').forEach((badge, index) => {
                            const newBadge = newDoc.querySelectorAll('.section-badge')[index];
                            if (newBadge && badge.textContent !== newBadge.textContent) {
                                badge.style.background = 'var(--primary-yellow)';
                                badge.style.color = 'var(--primary-blue)';
                                setTimeout(() => {
                                    badge.textContent = newBadge.textContent;
                                    badge.style.background = 'var(--primary-blue)';
                                    badge.style.color = 'var(--white)';
                                }, 300);
                            }
                        });
                    })
                    .catch(error => console.log('Auto-refresh failed:', error));
            }
        }, 30000);

        // Add smooth scrolling for anchor links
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

        // Add loading states for buttons
        document.querySelectorAll('.btn').forEach(btn => {
            btn.addEventListener('click', function() {
                if (this.href && !this.href.includes('#')) {
                    const originalText = this.innerHTML;
                    this.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Loading...';
                    this.disabled = true;
                    
                    // Re-enable after 3 seconds as fallback
                    setTimeout(() => {
                        this.innerHTML = originalText;
                        this.disabled = false;
                    }, 3000);
                }
            });
        });

        // Add fade-in animation on scroll
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        }, observerOptions);

        // Observe all cards for animation
        document.querySelectorAll('.stat-card, .section-card, .item-card').forEach(card => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(20px)';
            card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
            observer.observe(card);
        });

        // Add pulse animation to urgent items
        document.querySelectorAll('.deadline-urgent').forEach(item => {
            item.classList.add('pulse');
        });

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl + D for Dashboard
            if (e.ctrlKey && e.key === 'd') {
                e.preventDefault();
                window.location.href = 'enhanced_dashboard.php';
            }
            // Ctrl + G for Groups
            if (e.ctrlKey && e.key === 'g') {
                e.preventDefault();
                window.location.href = 'assigned_groups.php';
            }
            // Ctrl + R for Review
            if (e.ctrlKey && e.key === 'r') {
                e.preventDefault();
                window.location.href = 'review_documents.php';
            }
            // Ctrl + M for Monitoring
            if (e.ctrlKey && e.key === 'm') {
                e.preventDefault();
                window.location.href = 'enhanced_research_monitoring.php';
            }
        });

        // Add tooltips
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        const tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    </script>
</body>
</html>