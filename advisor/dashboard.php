<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'advisor') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get advisor's information including profile picture
$stmt = $conn->prepare("SELECT full_name, profile_picture, orcid FROM users WHERE id = ? AND role = 'advisor'");
$stmt->execute([$_SESSION['user_id']]);
$advisor_data = $stmt->fetch(PDO::FETCH_ASSOC);

$advisor_name = $advisor_data['full_name'] ?? 'Advisor';
$advisor_profile_picture = $advisor_data['profile_picture'] ?? null;

// Get advisor's assigned groups with document information
$stmt = $conn->prepare("
    SELECT rg.*, COUNT(DISTINCT gm.user_id) as member_count, gft.final_title,
           d.file_path, d.title as document_title, rg.stage as stage_name
    FROM research_groups rg
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN group_final_titles gft ON rg.id = gft.group_id
    LEFT JOIN documents d ON rg.id = d.group_id AND d.status = 'approved'
    WHERE rg.advisor_id = ? AND rg.status = 'active'
    GROUP BY rg.id
    ORDER BY rg.group_name
");
$stmt->execute([$_SESSION['user_id']]);
$assigned_groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recent activities
$stmt = $conn->prepare("
    SELECT ci.*, rg.group_name
    FROM checklist_items ci
    JOIN research_groups rg ON ci.group_id = rg.id
    WHERE rg.advisor_id = ? AND ci.completed_at IS NOT NULL
    ORDER BY ci.completed_at DESC
    LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get additional statistics
$stmt = $conn->prepare("
    SELECT COUNT(*) as total_completed
    FROM checklist_items ci
    JOIN research_groups rg ON ci.group_id = rg.id
    WHERE rg.advisor_id = ? AND ci.completed_at IS NOT NULL
");
$stmt->execute([$_SESSION['user_id']]);
$completed_tasks = $stmt->fetch(PDO::FETCH_ASSOC)['total_completed'];

// Get groups that aren't scheduled for defense
$stmt = $conn->prepare("
    SELECT COUNT(*) as unscheduled_groups
    FROM research_groups rg
    LEFT JOIN defense_schedules ds ON rg.id = ds.group_id
    WHERE rg.advisor_id = ? AND rg.status = 'active' AND ds.id IS NULL
");
$stmt->execute([$_SESSION['user_id']]);
$unscheduled_groups = $stmt->fetch(PDO::FETCH_ASSOC)['unscheduled_groups'];

// Get pending documents count
$stmt = $conn->prepare("
    SELECT COUNT(*) as pending_documents
    FROM documents d
    JOIN research_groups rg ON d.group_id = rg.id
    WHERE rg.advisor_id = ? AND d.status = 'pending'
");
$stmt->execute([$_SESSION['user_id']]);
$pending_documents = $stmt->fetch(PDO::FETCH_ASSOC)['pending_documents'];

// Get defense schedules for groups assigned to this advisor
$stmt = $conn->prepare("  
    SELECT ds.*, 
           rg.group_name,
           rg.research_title,
           gft.final_title,
           GROUP_CONCAT(DISTINCT u.full_name) as panelist_names,
           CASE 
               WHEN ds.defense_date < CURRENT_DATE THEN 'past'
               ELSE 'upcoming'
           END as schedule_status
    FROM defense_schedules ds
    INNER JOIN research_groups rg ON ds.group_id = rg.id
    LEFT JOIN group_final_titles gft ON rg.id = gft.group_id
    LEFT JOIN panel_assignments pa ON ds.id = pa.defense_id
    LEFT JOIN users u ON pa.panelist_id = u.id
    WHERE rg.advisor_id = ?
    GROUP BY ds.id
    ORDER BY ds.defense_date ASC, ds.defense_time ASC
");
$stmt->execute([$_SESSION['user_id']]);
$schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Separate upcoming and past defenses
$upcoming_defenses = array_filter($schedules, function($schedule) {
    return $schedule['schedule_status'] === 'upcoming';
});

$past_defenses = array_filter($schedules, function($schedule) {
    return $schedule['schedule_status'] === 'past';
});
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Advisor Dashboard - Research Repository</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Favicon -->
    <link rel="icon" href="assets/images/mmaci_logo.png" type="image/x-icon">
    
    <style>
        :root {
            --primary-blue: #1E40AF ;
            --secondary-blue: #1E40AF ;
            --accent-yellow: #ffc107;
            --light-yellow: #fff8e1;
            --dark-yellow: #ff8f00;
            --white: #ffffff;
            --light-gray: #f8f9fa;
            --border-gray: #e9ecef;
            --text-dark: #212529;
            --text-muted: #6c757d;
            --shadow-sm: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            --shadow-md: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            --shadow-lg: 0 1rem 3rem rgba(0, 0, 0, 0.175);
            --gradient-primary: linear-gradient(135deg, #1E40AF 0%, #1E40AF 100%);
            --gradient-yellow: linear-gradient(135deg, #ffc107 0%, #ff8f00 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            color: var(--text-dark);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Sidebar Styling */
        .sidebar {
            background: var(--gradient-primary);
            min-height: 100vh;
            position: fixed;
            width: 280px;
            left: 0;
            top: 0;
            z-index: 1000;
            box-shadow: var(--shadow-lg);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 2rem 1.5rem;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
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
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { transform: rotate(0deg); }
            50% { transform: rotate(180deg); }
        }

        .sidebar-title {
            color: var(--white);
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            position: relative;
            z-index: 2;
        }

        .sidebar-subtitle {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.9rem;
            margin-top: 0.5rem;
            position: relative;
            z-index: 2;
        }

        .nav-menu {
            padding: 1rem 0;
        }

        .nav-item {
            margin: 0.25rem 1rem;
        }

        .nav-link {
            color: rgba(255, 255, 255, 0.8) !important;
            padding: 1rem 1.5rem;
            border-radius: 12px;
            transition: all 0.3s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            font-weight: 500;
            position: relative;
            overflow: hidden;
        }

        .nav-link::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s;
        }

        .nav-link:hover::before {
            left: 100%;
        }

        .nav-link:hover,
        .nav-link.active {
            color: var(--white) !important;
            background: rgba(255, 255, 255, 0.15);
            transform: translateX(8px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }

        .nav-link.active {
            background: var(--gradient-yellow);
            color: var(--text-dark) !important;
        }

        .nav-link i {
            margin-right: 0.75rem;
            font-size: 1.1rem;
            width: 20px;
            text-align: center;
        }

        /* Main Content */
        .main-content {
            margin-left: 280px;
            padding: 2rem;
            min-height: 100vh;
            background: var(--light-gray);
        }

        .page-header {
            background: var(--white);
            padding: 2rem;
            border-radius: 10px;
            box-shadow: var(--shadow-md);
            margin-bottom: 1rem;
            position: relative;
            overflow: hidden;
            animation: slideInDown 0.6s ease-out;
        }

        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: var(--gradient-yellow);
            border-radius: 50%;
            transform: translate(50%, -50%);
            opacity: 0.1;
        }

        .header-content {
            position: relative;
            z-index: 2;
        }

        .welcome-title {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
            position: relative;
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .header-user-info { display: flex; align-items: center; gap: 1rem; }
        .header-profile-picture { width: 80px; height: 80px; border-radius: 50%; border: 4px solid rgba(0,86,179,0.25); object-fit: cover; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
        .default-avatar { width: 80px; height: 80px; border-radius: 50%; background: var(--primary-blue); color: #fff; display: flex; align-items: center; justify-content: center; border: 4px solid rgba(0,86,179,0.25); box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
        .default-avatar i { font-size: 1.75rem; }
        .profile-link { display: inline-block; border-radius: 50%; }

        .date-badge {
            background: var(--primary-blue);
            color: var(--white);
            padding: 0.75rem 1.5rem;
            border-radius: 30px;
            font-size: 1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            box-shadow: 0 4px 15px rgba(0, 86, 179, 0.3);
            border: 2px solid var(--white);
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .date-badge i {
            color: var(--accent-yellow);
            font-size: 1.2rem;
            animation: pulse 2s infinite;
        }

        .date-badge:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 86, 179, 0.4);
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.1);
            }
        }

        .date-badge::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            transition: left 0.5s;
        }

        .date-badge:hover::before {
            left: 100%;
        }

        @media (max-width: 768px) {
            .welcome-title {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.75rem;
            }
            
            .date-badge {
                font-size: 0.9rem;
                padding: 0.6rem 1.2rem;
                align-self: flex-end;
            }
        }

        .welcome-subtitle {
            color: var(--text-muted);
            font-size: 1.1rem;
            position: relative;
            z-index: 2;
        }

        /* Statistics Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--white);
            padding: 2rem;
            border-radius: 20px;
            box-shadow: var(--shadow-md);
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
            animation: fadeInUp 0.6s ease-out;
            animation-fill-mode: both;
        }

        .stat-card:nth-child(1) { animation-delay: 0.1s; }
        .stat-card:nth-child(2) { animation-delay: 0.2s; }
        .stat-card:nth-child(3) { animation-delay: 0.3s; }
        .stat-card:nth-child(4) { animation-delay: 0.4s; }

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

        .stat-card:hover {
            transform: translateY(-10px);
            box-shadow: var(--shadow-lg);
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--gradient-primary);
        }

        .stat-card.yellow::before {
            background: var(--gradient-yellow);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 1rem;
            background: var(--gradient-primary);
            color: var(--white);
        }

        .stat-card.yellow .stat-icon {
            background: var(--gradient-yellow);
            color: var(--text-dark);
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
            line-height: 1;
        }

        .stat-label {
            color: var(--text-muted);
            font-weight: 500;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Content Cards */
        .content-card {
            background: var(--white);
            border-radius: 20px;
            box-shadow: var(--shadow-md);
            overflow: hidden;
            margin-bottom: 2rem;
            animation: fadeInUp 0.6s ease-out 0.5s both;
        }

        .card-header-custom {
            background: var(--gradient-primary);
            color: var(--white);
            padding: 1.5rem 2rem;
            border: none;
            position: relative;
            overflow: hidden;
        }

        .card-header-custom::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            transform: translate(30%, -30%);
        }

        .card-title {
            font-size: 1.3rem;
            font-weight: 600;
            margin: 0;
            position: relative;
            z-index: 2;
        }

        .card-body-custom {
            padding: 2rem;
        }

        /* Table Styling */
        .table-custom {
            border: none;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }

        .table-custom thead th {
            background: var(--light-gray);
            border: none;
            padding: 1rem 1.5rem;
            font-weight: 600;
            color: var(--primary-blue);
            text-transform: uppercase;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
        }

        .table-custom tbody td {
            border: none;
            padding: 1rem 1.5rem;
            vertical-align: middle;
            border-bottom: 1px solid var(--border-gray);
        }

        .table-custom tbody tr {
            transition: all 0.3s ease;
        }

        .table-custom tbody tr:hover {
            background: var(--light-yellow);
            transform: scale(1.01);
        }

        /* Buttons */
        .btn-custom {
            padding: 0.5rem 1.5rem;
            border-radius: 10px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s ease;
            border: none;
            position: relative;
            overflow: hidden;
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
            align-items: center;
        }

        .action-btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            font-weight: 500;
            white-space: nowrap;
            min-width: auto;
            height: auto;
        }

        .btn-view {
            background: var(--primary-blue);
            color: var(--white);
            padding: 0.4rem 0.8rem;
        }

        .btn-view:hover {
            background: var(--secondary-blue);
            color: var(--white);
            transform: translateY(-1px);
        }

        .btn-primary-custom {
            background: var(--gradient-primary);
            color: var(--white);
        }

        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 86, 179, 0.4);
            color: var(--white);
        }

        .btn-yellow-custom {
            background: var(--gradient-yellow);
            color: var(--text-dark);
        }

        .btn-yellow-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 193, 7, 0.4);
            color: var(--text-dark);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
            color: var(--text-muted);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: var(--border-gray);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.show {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
                padding: 1rem;
            }

            .welcome-title {
                font-size: 2rem;
            }

            .stats-container {
                grid-template-columns: 1fr;
            }
        }

        /* Loading Animation */
        .loading {
            opacity: 0;
            animation: fadeIn 0.5s ease-out 0.1s forwards;
        }

        @keyframes fadeIn {
            to {
                opacity: 1;
            }
        }

        /* Pulse Animation for Icons */
        .pulse {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
            100% {
                transform: scale(1);
            }
        }
    </style>
</head>
<body>
    <!-- Mobile Menu Button -->
    <button class="btn d-md-none mobile-menu-btn" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>

    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h2 class="sidebar-title" style="display: flex; align-items: center; justify-content: center; flex-direction: column; text-align: center;">
                <img src="../assets/images/mmaci_logo.png" alt="MMACI Logo" style="width: 80px; height: 80px; border-radius: 10px; margin-bottom: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                <span>Advisor Panel</span>
            </h2>
            <p class="sidebar-subtitle">Research Management System</p>
        </div>
        
        <nav class="nav-menu">
            <div class="nav-item">
                <a href="dashboard.php" class="nav-link active">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
            </div>

            <div class="nav-item">
                <a href="assigned_groups.php" class="nav-link">
                    <i class="fas fa-user-friends"></i>
                    Assigned Groups
                </a>
            </div>
            <div class="nav-item">
                <a href="manage_checklist.php" class="nav-link">
                    <i class="fas fa-check-circle"></i>
                    Manage Checklist
                </a>
            </div>
            <div class="nav-item">
                <a href="view_documents.php" class="nav-link">
                    <i class="fas fa-eye"></i>
                    View All Documents
                </a>
            </div>
            <div class="nav-item">
                <a href="review_minutes.php" class="nav-link">
                    <i class="fas fa-file-alt"></i>
                    Review Minutes 
                </a>
            </div>
            <div class="nav-item">
                <a href="research_monitoring.php" class="nav-link">
                    <i class="fas fa-chart-line"></i>
                    Research Monitoring
                </a>
            </div>
            <div class="nav-item">
                <a href="profile.php" class="nav-link">
                    <i class="fas fa-user-circle"></i>
                    My Profile
                </a>
            </div>
            <div class="nav-item">
                <a href="../logout.php" class="nav-link">
                    <i class="fas fa-door-open"></i>
                    Logout
                </a>
            </div>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div class="header-content">
                <div class="welcome-title">
                    <div class="header-user-info">
                        <a href="profile.php" class="profile-link" title="View Profile">
                            <?php if (!empty($advisor_profile_picture) && file_exists('../uploads/profile_pictures/' . $advisor_profile_picture)): ?>
                                <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($advisor_profile_picture); ?>" alt="<?php echo htmlspecialchars($advisor_name); ?>" class="header-profile-picture">
                            <?php else: ?>
                                <div class="default-avatar"><i class="fas fa-user-tie"></i></div>
                            <?php endif; ?>
                        </a>
                        <span><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Advisor'); ?></span>
                    </div>
                    <div class="date-badge">
                        <i class="fas fa-calendar-alt"></i>
                        <span><?php echo date('l, F j, Y'); ?></span>
                    </div>
                </div>
                
                <!-- ORCID Display -->
                <?php if (!empty($advisor_data['orcid'])): ?>
                <div style="text-align: right; margin-top: 15px;">
                    <a href="https://orcid.org/<?php echo htmlspecialchars($advisor_data['orcid']); ?>" 
                       target="_blank" 
                       style="color: var(--primary-blue); text-decoration: none; font-size: 15px; opacity: 0.8;">
                        <i class="fas fa-id-badge" style="font-size: 15px; margin-right: 4px;"></i><?php echo htmlspecialchars($advisor_data['orcid']); ?>
                    </a>
                </div>
                <?php endif; ?>
                
                <p class="welcome-subtitle">Manage your research groups and track progress efficiently</p>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-number"><?php echo count($assigned_groups); ?></div>
                <div class="stat-label">Assigned Groups</div>
            </div>
            
            <div class="stat-card yellow">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-number"><?php echo $completed_tasks; ?></div>
                <div class="stat-label">Completed Tasks</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-times"></i>
                </div>
                <div class="stat-number"><?php echo $unscheduled_groups; ?></div>
                <div class="stat-label">Groups Not Scheduled</div>
            </div>
            
                
                
        </div>

         <!-- Defense Schedules Section -->
        <div class="content-card defense-schedule-card">
            <div class="card-header-custom">
                <h3 class="card-title">
                    <i class="fas fa-calendar-alt me-2"></i>
                    Defense Schedules
                </h3>
                <div class="card-actions">
                    <button class="btn btn-sm btn-primary active" onclick="toggleDefenseView('upcoming')" id="upcomingBtn">
                        <i class="fas fa-clock me-1"></i>Upcoming
                    </button>
                    <button class="btn btn-sm btn-outline-secondary" onclick="toggleDefenseView('past')" id="pastBtn">
                        <i class="fas fa-history me-1"></i>Past
                    </button>
                </div>
            </div>
            <div class="card-body-custom">
                <!-- Upcoming Defenses -->
                <div id="upcomingDefenses" class="defense-view active">
                    <?php if (empty($upcoming_defenses)): ?>
                        <div class="empty-state">
                            <div class="empty-icon-container">
                                <i class="fas fa-calendar-times"></i>
                            </div>
                            <h4>No Upcoming Defenses</h4>
                            <p>There are no scheduled defenses for your assigned groups.</p>
                        </div>
                    <?php else: ?>
                        <div class="defense-cards-container">
                            <?php foreach ($upcoming_defenses as $defense): ?>
                                <div class="defense-card">
                                    <div class="defense-card-header">
                                        <div class="defense-type-badge <?php echo $defense['defense_type'] === 'proposal' ? 'proposal' : 'final'; ?>">
                                            <?php echo ucfirst($defense['defense_type']); ?> Defense
                                        </div>
                                    </div>
                                    <div class="defense-card-body">
                                        <h4 class="group-name"><?php echo htmlspecialchars($defense['group_name']); ?></h4>
                                        <p class="research-title"><?php echo !empty($defense['final_title']) ? htmlspecialchars($defense['final_title']) : htmlspecialchars($defense['research_title']); ?></p>
                                        
                                        <div class="defense-details">
                                            <div class="detail-item">
                                                <i class="fas fa-calendar-day"></i>
                                                <span>Date: <?php echo date('M j, Y', strtotime($defense['defense_date'])); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <i class="fas fa-clock"></i>
                                                <span>Time: <?php echo date('g:i A', strtotime($defense['defense_time'])); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <i class="fas fa-map-marker-alt"></i>
                                                <span>Venue: <?php echo htmlspecialchars($defense['venue']); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <i class="fas fa-user-tie"></i>
                                                <span>Panelists: <?php echo !empty($defense['panelist_names']) ? htmlspecialchars($defense['panelist_names']) : 'Not assigned'; ?></span>
                                            </div>
                                        </div>
                                        
                                        <div class="defense-status">
                                            <?php
                                            $status_class = 'pending';
                                            $status_text = 'Pending';
                                            if (!empty($defense['defense_result'])) {
                                                $status_class = $defense['defense_result'] === 'passed' ? 'passed' : 'failed';
                                                $status_text = ucfirst($defense['defense_result']);
                                            }
                                            ?>
                                            <span class="status-badge <?php echo $status_class; ?>">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Past Defenses -->
                <div id="pastDefenses" class="defense-view">
                    <?php if (empty($past_defenses)): ?>
                        <div class="empty-state">
                            <div class="empty-icon-container">
                                <i class="fas fa-history"></i>
                            </div>
                            <h4>No Past Defenses</h4>
                            <p>There are no completed defenses for your assigned groups.</p>
                        </div>
                    <?php else: ?>
                        <div class="defense-cards-container">
                            <?php foreach ($past_defenses as $defense): ?>
                                <div class="defense-card">
                                    <div class="defense-card-header">
                                        <div class="defense-type-badge <?php echo $defense['defense_type'] === 'proposal' ? 'proposal' : 'final'; ?>">
                                            <?php echo ucfirst($defense['defense_type']); ?> Defense
                                        </div>
                                    </div>
                                    <div class="defense-card-body">
                                        <h4 class="group-name"><?php echo htmlspecialchars($defense['group_name']); ?></h4>
                                        <p class="research-title"><?php echo !empty($defense['final_title']) ? htmlspecialchars($defense['final_title']) : htmlspecialchars($defense['research_title']); ?></p>
                                        
                                        <div class="defense-details">
                                            <div class="detail-item">
                                                <i class="fas fa-calendar-day"></i>
                                                <span>Date: <?php echo date('M j, Y', strtotime($defense['defense_date'])); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <i class="fas fa-clock"></i>
                                                <span>Time: <?php echo date('g:i A', strtotime($defense['defense_time'])); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <i class="fas fa-map-marker-alt"></i>
                                                <span>Venue: <?php echo htmlspecialchars($defense['venue']); ?></span>
                                            </div>
                                            <div class="detail-item">
                                                <i class="fas fa-user-tie"></i>
                                                <span>Panelists: <?php echo !empty($defense['panelist_names']) ? htmlspecialchars($defense['panelist_names']) : 'Not assigned'; ?></span>
                                            </div>
                                        </div>
                                        
                                        <div class="defense-status">
                                            <?php
                                            $status_class = 'pending';
                                            $status_text = 'Pending';
                                            if (!empty($defense['defense_result'])) {
                                                $status_class = $defense['defense_result'] === 'passed' ? 'passed' : 'failed';
                                                $status_text = ucfirst($defense['defense_result']);
                                            }
                                            ?>
                                            <span class="status-badge <?php echo $status_class; ?>">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Assigned Groups Section -->
        <div class="content-card">
            <div class="card-header-custom">
                <h3 class="card- ">
                    <i class="fas fa-users me-2"></i>
                    Your Assigned Research Groups
                </h3>
            </div>
            <div class="card-body-custom">
                <?php if (empty($assigned_groups)): ?>
                    <div class="empty-state">
                        <i class="fas fa-users"></i>
                        <h4>No Groups Assigned</h4>
                        <p>You don't have any research groups assigned yet. Contact the administrator for group assignments.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-custom">
                            <thead>
                                <tr>
                                    <th colspan="5"><div class="d-flex justify-content-between align-items-center">
                                        <span><i class="fas fa-tag me-2"></i>Group Name</span>
                                        <span><i class="fas fa-book me-2"></i>Research Title</span>
                                        <span><i class="fas fa-user-friends me-2"></i>Members</span>
                                        <span><i class="fas fa-info-circle me-2"></i>Status</span>
                                        <span><i class="fas fa-cogs me-2"></i>Actions</span>
                                    </div></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($assigned_groups as $index => $group): ?>
                                <tr class="loading" style="animation-delay: <?php echo ($index * 0.1); ?>s;">
                                    <td>
                                        <strong><?php echo htmlspecialchars($group['group_name']); ?></strong>
                                    </td>
                                    <td>
                                        <span class="text-muted"><?php echo !empty($group['final_title']) ? htmlspecialchars($group['final_title']) : (!empty($group['research_title']) ? htmlspecialchars($group['research_title']) : '<em>No title set</em>'); ?></span>
                                    </td>
                                    <td>
                                        <span class="badge bg-primary rounded-pill"><?php echo $group['member_count']; ?> members</span>
                                    </td>
                                    <td>
                                        <span class="badge bg-success rounded-pill"><?php 
                                        // Map stage values to display names
                                        $stage_display = [
                                            'title_hearing' => 'TITLE HEARING',
                                            'title_approved_pending_schedule' => 'TITLE HEARING',
                                            'TITLE_APPROVED_PENDING_SCHEDULE' => 'TITLE HEARING',
                                            'proposal' => 'PROPOSAL',
                                            'implementation' => 'FINAL ORAL PHASE'
                                        ];
                                        echo $stage_display[$group['stage']] ?? strtoupper(str_replace('_', ' ', htmlspecialchars($group['stage'])));
                                        ?></span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <?php if (!empty($group['file_path'])): ?>
                                                <a href="<?php echo htmlspecialchars($group['file_path']); ?>" 
                                                   class="action-btn btn-view" 
                                                   target="_blank" 
                                                   title="View Document">
                                                    View Google Drive Link
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Activities Section -->
        

       

        <!-- Add CSS for defense schedules -->
        <style>
        .card-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        /* Defense Schedule Card Styling */
        .defense-schedule-card {
            margin-top: 2rem;
            margin-bottom: 2rem;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }
        
        .defense-view {
            display: none;
        }
        
        .defense-view.active {
            display: block;
            animation: fadeIn 0.5s ease-in-out;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .group-info strong {
            color: #2c3e50;
        }
        
        .datetime-info strong {
            color: #34495e;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #6c757d;
        }
        
        .empty-icon-container {
            width: 80px;
            height: 80px;
            margin: 0 auto 1.5rem;
            background: #f8f9fa;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .empty-state i {
            font-size: 2.5rem;
            color: #adb5bd;
        }
        
        .empty-state h4 {
            font-size: 1.25rem;
            margin-bottom: 0.5rem;
            color: #495057;
        }
        
        .empty-state p {
            color: #6c757d;
            max-width: 300px;
            margin: 0 auto;
        }

        /* Defense Cards - Enhanced Design */
        .defense-cards-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 2rem;
            padding: 1rem;
        }

        .defense-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            border: 1px solid rgba(255, 255, 255, 0.2);
            position: relative;
        }

        .defense-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #667eea 0%,rgb(26, 14, 203) 100%);
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .defense-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }

        .defense-card:hover::before {
            opacity: 1;
        }

        .defense-card-header {
            padding: 1.25rem 1.5rem;
            background: linear-gradient(135deg, #1E40AF 0%, #1E40AF 100%);
            color: white;
            border: none;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
        }

        .defense-card-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent 0%, rgba(255,255,255,0.3) 50%, transparent 100%);
        }

        .defense-type-badge {
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            background: rgba(255, 255, 255, 0.2);
            color: white;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .defense-type-badge.proposal {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            box-shadow: 0 4px 15px rgba(79, 172, 254, 0.3);
        }

        .defense-type-badge.final {
            background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
            box-shadow: 0 4px 15px rgba(67, 233, 123, 0.3);
        }

        .defense-card-body {
            padding: 1.75rem 1.5rem;
            background: white;
        }

        .group-name {
            font-size: 1.25rem;
            font-weight: 700;
            margin-bottom: 0.75rem;
            color: #2c3e50;
            background: linear-gradient(135deg, #1E40AF 0%, #1E40AF 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .research-title {
            font-size: 0.95rem;
            color: #6c757d;
            margin-bottom: 1.5rem;
            line-height: 1.6;
            display: -webkit-box;
            line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
            font-weight: 500;
        }

        .defense-details {
            margin-bottom: 1.5rem;
            background: #f8f9fa;
            border-radius: 12px;
            padding: 1.25rem;
            border-left: 4px solid #1E40AF;
        }

        .detail-item {
            display: flex;
            align-items: flex-start;
            margin-bottom: 1rem;
            font-size: 0.9rem;
            transition: transform 0.2s ease;
        }

        .detail-item:hover {
            transform: translateX(5px);
        }

        .detail-item:last-child {
            margin-bottom: 0;
        }

        .detail-item i {
            color: #1E40AF;
            margin-right: 1rem;
            min-width: 18px;
            margin-top: 2px;
            font-size: 1.1rem;
        }

        .detail-item span {
            color: #495057;
            flex: 1;
            font-weight: 500;
        }

        .defense-status {
            display: flex;
            justify-content: flex-end;
            align-items: center;
        }

        .status-badge {
            padding: 0.5rem 1.25rem;
            border-radius: 25px;
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .status-badge:hover {
            transform: scale(1.05);
        }

        .status-badge.pending {
            background: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%);
            color: #d68910;
            box-shadow: 0 4px 15px rgba(252, 182, 159, 0.4);
        }

        .status-badge.passed {
            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
            color: #27ae60;
            box-shadow: 0 4px 15px rgba(168, 237, 234, 0.4);
        }

        .status-badge.failed {
            background: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%);
            color: #e74c3c;
            box-shadow: 0 4px 15px rgba(231, 76, 60, 0.3);
        }

        /* Enhanced animations */
        @keyframes cardSlideIn {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .defense-card {
            animation: cardSlideIn 0.6s ease-out;
        }

        .defense-card:nth-child(1) { animation-delay: 0.1s; }
        .defense-card:nth-child(2) { animation-delay: 0.2s; }
        .defense-card:nth-child(3) { animation-delay: 0.3s; }
        .defense-card:nth-child(4) { animation-delay: 0.4s; }
        .defense-card:nth-child(5) { animation-delay: 0.5s; }
        .defense-card:nth-child(6) { animation-delay: 0.6s; }

        /* Responsive enhancements */
        @media (max-width: 992px) {
            .defense-cards-container {
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
                gap: 1.5rem;
            }
        }

        @media (max-width: 768px) {
            .defense-cards-container {
                grid-template-columns: 1fr;
                gap: 1.25rem;
                padding: 0.75rem;
            }
            
            .defense-card-body {
                padding: 1.25rem;
            }
            
            .defense-details {
                padding: 1rem;
            }
        }

        /* Loading shimmer effect */
        .defense-card.loading {
            background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
            background-size: 200% 100%;
            animation: shimmer 2s infinite;
        }

        @keyframes shimmer {
            0% {
                background-position: -200% 0;
            }
            100% {
                background-position: 200% 0;
            }
        }
        </style>

        <!-- Add JavaScript for defense view toggle -->
        <script>
        function toggleDefenseView(viewType) {
            // Hide all views
            document.querySelectorAll('.defense-view').forEach(view => {
                view.classList.remove('active');
            });
            
            // Show selected view
            document.getElementById(viewType + 'Defenses').classList.add('active');
            
            // Update button states
            if (viewType === 'upcoming') {
                document.getElementById('upcomingBtn').classList.add('btn-primary');
                document.getElementById('upcomingBtn').classList.remove('btn-outline-primary');
                document.getElementById('pastBtn').classList.add('btn-outline-secondary');
                document.getElementById('pastBtn').classList.remove('btn-secondary');
            } else {
                document.getElementById('pastBtn').classList.add('btn-secondary');
                document.getElementById('pastBtn').classList.remove('btn-outline-secondary');
                document.getElementById('upcomingBtn').classList.add('btn-outline-primary');
                document.getElementById('upcomingBtn').classList.remove('btn-primary');
            }
        }
        
        // Initialize with upcoming view
        document.addEventListener('DOMContentLoaded', function() {
            toggleDefenseView('upcoming');
        });
        </script>

    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Mobile sidebar toggle
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('show');
        }

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('sidebar');
            const menuBtn = document.querySelector('.mobile-menu-btn');
            
            if (window.innerWidth <= 768 && 
                !sidebar.contains(event.target) && 
                !menuBtn.contains(event.target)) {
                sidebar.classList.remove('show');
            }
        });

        // Add loading animation to cards
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.stat-card, .content-card');
            cards.forEach((card, index) => {
                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });

        // Smooth scrolling for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                document.querySelector(this.getAttribute('href')).scrollIntoView({
                    behavior: 'smooth'
                });
            });
        });

        // Add hover effects to table rows
        document.querySelectorAll('.table-custom tbody tr').forEach(row => {
            row.addEventListener('mouseenter', function() {
                this.style.transform = 'scale(1.01)';
            });
            
            row.addEventListener('mouseleave', function() {
                this.style.transform = 'scale(1)';
            });
        });
    </script>
</body>
</html>