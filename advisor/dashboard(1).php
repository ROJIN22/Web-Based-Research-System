<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'advisor') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get advisor's information including profile picture
$stmt = $conn->prepare("SELECT full_name, profile_picture FROM users WHERE id = ? AND role = 'advisor'");
$stmt->execute([$_SESSION['user_id']]);
$advisor_data = $stmt->fetch(PDO::FETCH_ASSOC);

$advisor_name = $advisor_data['full_name'] ?? 'Advisor';
$advisor_profile_picture = $advisor_data['profile_picture'] ?? null;

// Get advisor's assigned groups
$stmt = $conn->prepare("
    SELECT rg.*, COUNT(gm.user_id) as member_count, gft.final_title
    FROM research_groups rg
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN group_final_titles gft ON rg.id = gft.group_id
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

$stmt = $conn->prepare("
    SELECT COUNT(*) as total_pending
    FROM checklist_items ci
    JOIN research_groups rg ON ci.group_id = rg.id
    WHERE rg.advisor_id = ? AND ci.completed_at IS NULL
");
$stmt->execute([$_SESSION['user_id']]);
$pending_tasks = $stmt->fetch(PDO::FETCH_ASSOC)['total_pending'];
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
            --primary-blue: #0056b3;
            --secondary-blue: #007bff;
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
            --gradient-primary: linear-gradient(135deg, #0056b3 0%, #007bff 100%);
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
            <h2 class="sidebar-title">
                <i class="fas fa-chalkboard-teacher pulse"></i>
                Advisor Panel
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
                
            </div>
            <div class="nav-item">
                <a href="view_documents.php" class="nav-link">
                    <i class="fas fa-eye"></i>
                    View Individual Documents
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
                <h1 class="welcome-title">
                    <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Advisor'); ?>
                    <div class="date-badge">
                        <i class="fas fa-calendar-alt"></i>
                        <span><?php echo date('l, F j, Y'); ?></span>
                    </div>
                </h1>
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
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-number"><?php echo $pending_tasks; ?></div>
                <div class="stat-label">Pending Tasks</div>
            </div>
            
            <div class="stat-card yellow">
                <div class="stat-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="stat-number"><?php echo count($recent_activities); ?></div>
                <div class="stat-label">Recent Activities</div>
            </div>
        </div>

        <!-- Assigned Groups Section -->
        <div class="content-card">
            <div class="card-header-custom">
                <h3 class="card-title">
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
                                    <th><i class="fas fa-tag me-2"></i>Group Name</th>
                                    <th><i class="fas fa-book me-2"></i>Research Title</th>
                                    <th><i class="fas fa-user-friends me-2"></i>Members</th>
                                    <th><i class="fas fa-info-circle me-2"></i>Status</th>
                                    <th><i class="fas fa-cogs me-2"></i>Actions</th>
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
                                        <span class="badge bg-success rounded-pill"><?php echo htmlspecialchars($group['status'] ?? 'Active'); ?></span>
                                    </td>
                                    <td>
                                        <a href="manage_checklist.php?group=<?php echo $group['id']; ?>" class="btn btn-custom btn-primary-custom">
                                            <i class="fas fa-tasks me-1"></i>
                                            Manage Checklist
                                        </a>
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
        <?php if (!empty($recent_activities)): ?>
        <div class="content-card">
            <div class="card-header-custom">
                <h3 class="card-title">
                    <i class="fas fa-history me-2"></i>
                    Recent Activities
                </h3>
            </div>
            <div class="card-body-custom">
                <div class="row">
                    <?php foreach ($recent_activities as $activity): ?>
                    <div class="col-md-6 col-lg-4 mb-4">
                        <div class="card h-100 shadow-sm">
                            <div class="card-body text-center">
                                <i class="fas fa-file-alt fa-3x text-primary mb-3"></i>
                                <h5 class="card-title">Review Documents</h5>
                                <p class="card-text">Review and endorse documents from your assigned groups</p>
                                <a href="view_documents.php" class="btn btn-primary">
                                    <i class="fas fa-eye me-1"></i>Review Documents
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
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
<div class="advisor-profile">
    <div class="profile-avatar">
        <?php if (!empty($advisor_profile_picture) && file_exists('../uploads/profile_pictures/' . $advisor_profile_picture)): ?>
            <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($advisor_profile_picture); ?>" alt="Advisor Profile">
        <?php else: ?>
            <div class="default-avatar">
                <i class="fas fa-user"></i>
            </div>
        <?php endif; ?>
    </div>
    <div class="profile-info">
        <h5><?php echo htmlspecialchars($advisor_name); ?></h5>
        <p>Research Advisor</p>
    </div>
</div>