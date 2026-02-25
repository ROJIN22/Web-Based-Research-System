<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Only track activity for manage_users.php to display online status
if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
    
}


// Get all users with their course and department information
$sql = "SELECT u.*, 
               d.name as department_name,
               c.course_code,
               c.course_name,
               u.academic_year,
               u.section,
               u.coordinator_course,
               u.basic_ed_course,
               u.program
        FROM users u 
        LEFT JOIN departments d ON u.department = d.id
        LEFT JOIN courses c ON u.course_id = c.id
        ORDER BY u.created_at DESC";

$result = $conn->query($sql);
$users = [];
if ($result) {
    while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
        $users[] = $row;
    }
}

// Get departments for student assignment
$dept_stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch all courses for JavaScript
$courses_stmt = $conn->query("SELECT c.*, d.name as department_name FROM courses c JOIN departments d ON c.department_id = d.id ORDER BY d.name, c.course_name");
$all_courses = $courses_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get research groups for student assignment
$groups_stmt = $conn->query("SELECT rg.id, rg.group_name, d.name as dept_name 
                             FROM research_groups rg 
                             JOIN departments d ON rg.department_id = d.id 
                             ORDER BY d.name, rg.group_name");
$research_groups = $groups_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get unique academic years and sections for filtering
$years_stmt = $conn->query("SELECT DISTINCT academic_year FROM users WHERE academic_year IS NOT NULL ORDER BY academic_year DESC");
$academic_years = $years_stmt->fetchAll(PDO::FETCH_ASSOC);

$sections_stmt = $conn->query("SELECT DISTINCT section FROM users WHERE section IS NOT NULL ORDER BY section");
$sections = $sections_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #1E40AF , #1E40AF);;
            --secondary-gradient: linear-gradient(135deg, #363636 0%, #1a1a1a 100%);
            --gold-accent: #D4AF37;
            --gold-hover: #BF9B30;
            --text-dark: #1F1F1F;
            --text-light: #FFFFFF;
            --border-color: rgba(212, 175, 55, 0.2);
            --card-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            --success-color: #28a745;
            --danger-color: #dc3545;
        }

        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: #1E40AF;
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: #ffffff;
            border-radius: 8px;
            border: none;
            box-shadow: 0 12px 15px rgba(10, 45, 163, 0.3);
            z-index: 9999;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: #ffffff;
            background: #1E40AF;
        }

        .navbar {
            background: var(--primary-gradient);
            border-bottom: 2px solid var(--gold-accent);
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .navbar-brand, .nav-link {
            color: var(--text-light) !important;
        }

        .nav-link:hover {
            color: var(--gold-accent) !important;
        }

        .main-content {
            margin-top: 120px; /* Even more space if needed */
            padding: 0 2rem;
        }

        .page-header {
            background: var(--primary-gradient);
            color: var(--text-light);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            border: 1px solid var(--gold-accent);
            box-shadow: var(--card-shadow);
        }

        .stats-row {
            margin-bottom: 2rem;
            display: flex;
            flex-wrap: wrap;
            gap: 3rem;
            justify-content: center;
        }

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 3rem 1.5rem;
            text-align: center;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            flex: 1;
            min-width: 200px;
            max-width: 220px;
            height: 140px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            line-height: 1;
        }

        .stat-label {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--text-dark);
            opacity: 0.8;
            margin: 0;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            border-color: var(--gold-accent);
        }

        .stat-card.active {
            background: var(--primary-gradient);
            color: white;
            border-color: var(--gold-accent);
            transform: translateY(-3px);
        }

        .stat-card.active .stat-number {
            color: white !important;
        }

        .stat-card.active .stat-label {
            color: rgba(255, 255, 255, 0.9);
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s;
        }

        .stat-card:hover::before {
            left: 100%;
        }

        /* Responsive design for stat cards */
        @media (max-width: 1200px) {
            .stats-row .col-md-3 {
                margin-bottom: 1rem;
            }
        }

        @media (max-width: 768px) {
            .stats-row {
                margin-bottom: 1.5rem;
            }
            
            .stat-card {
                padding: 1rem;
                margin-bottom: 1rem;
            }
            
            .stat-number {
                font-size: 2rem;
            }
            
            .stat-label {
                font-size: 0.8rem;
            }
        }

        @media (max-width: 576px) {
            .stats-row .col-md-3 {
                flex: 0 0 100%;
                max-width: 100%;
            }
            
            .stat-card {
                margin-bottom: 0.75rem;
            }
            
            .stat-number {
                font-size: 1.8rem;
            }
        }

        /* Filter indicator */
        .filter-indicator {
            position: absolute;
            top: 10px;
            right: 10px;
            background: var(--gold-accent);
            color: white;
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .stat-card.active .filter-indicator {
            opacity: 1;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: #666;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .card {
            border: none;
            border-radius: 15px;
            box-shadow: var(--card-shadow);
            background: white;
            border: 1px solid var(--border-color);
            overflow: hidden;
        }

        .card-header {
            background: var(--primary-gradient);
            color: var(--text-light);
            border-bottom: 1px solid var(--gold-accent);
            padding: 1rem 1.5rem;
        }

        .btn-primary {
            background: var(--primary-gradient);
            border: 1px solid var(--gold-accent);
            color: var(--text-light);
            transition: all 0.3s ease;
            border-radius: 8px;
        }

        .btn-primary:hover {
            background: var(--secondary-gradient);
            color: var(--gold-accent);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }

        .btn-success {
            background: var(--success-color);
            border: 1px solid var(--success-color);
            border-radius: 8px;
        }

        .btn-danger {
            background: var(--danger-color);
            border: 1px solid var(--danger-color);
            border-radius: 8px;
        }

        .btn-info {
            background: #17a2b8;
            border: 1px solid #17a2b8;
            border-radius: 8px;
            color: white;
        }

        .btn-info:hover {
            background: #138496;
            border-color: #117a8b;
            color: white;
        }

        .table th {
            background: var(--primary-gradient);
            color: var(--text-light);
            border-bottom: 1px solid var(--gold-accent);
            font-weight: 600;
        }

        .table td {
            vertical-align: middle;
        }

        .online-indicator {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 0.5rem;
        }

        .online-indicator.online {
            background: var(--success-color);
            box-shadow: 0 0 10px rgba(40, 167, 69, 0.5);
        }

        .online-indicator.offline {
            background: #6c757d;
        }

        .modal-content {
            border: 1px solid var(--gold-accent);
            border-radius: 15px;
        }

        .modal-header {
            background: var(--primary-gradient);
            color: var(--text-light);
            border-bottom: 1px solid var(--gold-accent);
        }

        .credentials-display {
            background: #f8f9fa;
            border: 2px solid var(--gold-accent);
            border-radius: 10px;
            padding: 1.5rem;
            margin: 1rem 0;
        }

        .credential-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem 0;
            border-bottom: 1px solid #dee2e6;
        }

        .credential-item:last-child {
            border-bottom: none;
        }

        .copy-btn {
            padding: 0.25rem 0.5rem;
            font-size: 0.8rem;
        }

        .role-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .role-student { background: #e3f2fd; color: #1976d2; }
        .role-panelist { background: #f3e5f5; color: #7b1fa2; }
        .role-advisor { background: #e8f5e8; color: #2e7d32; }
        .role-coordinator { background: #fff3e0; color: #f57c00; }
        .role-dean { background: #e1f5fe; color: #0277bd; }
        .role-admin { background: #ffebee; color: #d32f2f; }

        /* Profile Image Styling */
        .user-avatar {
            width: 50px;
            height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            overflow: hidden;
            background: #f8f9fa;
            border: 2px solid var(--border-color);
        }

        .profile-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }

        .default-avatar {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--primary-gradient);
            color: white;
            font-size: 1.2rem;
            border-radius: 50%;
        }

        /* Import specific styles */
        .import-template-link {
            color: var(--primary-gradient);
            text-decoration: none;
            font-weight: 600;
        }

        .import-template-link:hover {
            color: var(--gold-accent);
            text-decoration: underline;
        }

        .file-drop-zone {
            border: 2px dashed #dee2e6;
            border-radius: 10px;
            padding: 2rem;
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .file-drop-zone:hover {
            border-color: var(--primary-gradient);
            background-color: #f8f9fa;
        }

        .file-drop-zone.dragover {
            border-color: var(--gold-accent);
            background-color: rgba(212, 175, 55, 0.1);
        }

        .creation-success-toast {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 10000;
            min-width: 350px;
            text-align: center;
            animation: creationSuccess 0.6s ease-out;
        }

        @keyframes creationSuccess {
            0% {
                opacity: 0;
                transform: translate(-50%, -50%) scale(0.5);
            }
            50% {
                opacity: 1;
                transform: translate(-50%, -50%) scale(1.1);
            }
            100% {
                opacity: 1;
                transform: translate(-50%, -50%) scale(1);
            }
        }

        .success-checkmark {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #28a745, #20c997);
            margin: 0 auto 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            animation: checkmarkPulse 0.8s ease-out 0.3s;
        }

        @keyframes checkmarkPulse {
            0% {
                transform: scale(0);
            }
            50% {
                transform: scale(1.2);
            }
            100% {
                transform: scale(1);
            }
        }

        .success-checkmark i {
            color: white;
            font-size: 2.5rem;
            animation: checkmarkRotate 0.6s ease-out 0.6s both;
        }

        @keyframes checkmarkRotate {
            0% {
                transform: rotate(-180deg) scale(0);
            }
            100% {
                transform: rotate(0deg) scale(1);
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 0 1rem;
            }
            
            .page-header {
                padding: 1rem;
            }

            .header-buttons {
                margin-top: 1rem;
            }

            .header-buttons .btn {
                width: 100%;
                margin-bottom: 0.5rem;
            }
        }
    </style>
</head>
<body>
     <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i> Back to Dashboard
    </a>

    <!-- Navigation -->
    

    <div class="container-fluid main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="mb-2">
                        <i class="fas fa-users me-3"></i>
                        User Management Dashboard
                    </h2>
                    <p class="mb-0">Add and manage system users with auto-generated credentials</p>
                </div>
                <div class="col-md-4 text-end header-buttons">
                    <button class="btn btn-info me-2" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                        <i class="fas fa-file-excel me-2"></i> Import Excel
                    </button>
                    <button class="btn btn-success btn-lg" data-bs-toggle="modal" data-bs-target="#addUserModal">
                        <i class="fas fa-user-plus me-2"></i> Add New User
                    </button>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row stats-row justify-content-center">
            <!-- First Row - Primary Users -->
            <div class="col-lg-2 col-md-6 col-sm-6 mb-3">
                <div class="stat-card" data-filter="student" onclick="filterUsers('student')">
                    <div class="filter-indicator">
                        <i class="fas fa-filter"></i>
                    </div>
                    <div class="stat-number text-primary">
                        <?php echo count(array_filter($users, function($u) { return $u['role'] === 'student'; })); ?>
                    </div>
                    <div class="stat-label">Students</div>
                </div>
            </div>
            <div class="col-lg-2 col-md-6 col-sm-6 mb-3">
                <div class="stat-card" data-filter="advisor" onclick="filterUsers('advisor')">
                    <div class="filter-indicator">
                        <i class="fas fa-filter"></i>
                    </div>
                    <div class="stat-number text-success">
                        <?php echo count(array_filter($users, function($u) { return $u['role'] === 'advisor'; })); ?>
                    </div>
                    <div class="stat-label">Advisors</div>
                </div>
            </div>
            <div class="col-lg-2 col-md-6 col-sm-6 mb-3">
                <div class="stat-card" data-filter="coordinator" onclick="filterUsers('coordinator')">
                    <div class="filter-indicator">
                        <i class="fas fa-filter"></i>
                    </div>
                    <div class="stat-number text-secondary">
                        <?php echo count(array_filter($users, function($u) { return $u['role'] === 'coordinator'; })); ?>
                    </div>
                    <div class="stat-label">Subject Teachers</div>
                </div>
            </div>
            <div class="col-lg-2 col-md-6 col-sm-6 mb-3">
                <div class="stat-card" data-filter="panelist" onclick="filterUsers('panelist')">
                    <div class="filter-indicator">
                        <i class="fas fa-filter"></i>
                    </div>
                    <div class="stat-number text-info">
                        <?php echo count(array_filter($users, function($u) { return $u['role'] === 'panelist'; })); ?>
                    </div>
                    <div class="stat-label">Panelists</div>
                </div>
            </div>
            <div class="col-lg-2 col-md-6 col-sm-6 mb-3">
                <div class="stat-card" data-filter="dean" onclick="filterUsers('dean')">
                    <div class="filter-indicator">
                        <i class="fas fa-filter"></i>
                    </div>
                    <div class="stat-number text-warning">
                        <?php echo count(array_filter($users, function($u) { return $u['role'] === 'dean'; })); ?>
                    </div>
                    <div class="stat-label">Deans</div>
                </div>
            </div>
        </div>

        <!-- Advanced Filtering Section -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-filter me-2"></i>
                    Advanced Filters
                </h5>
            </div>
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Department</label>
                        <select class="form-select" id="filterDepartment">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Academic Year</label>
                        <select class="form-select" id="filterAcademicYear">
                            <option value="">All Years</option>
                            <?php 
                            // Create a normalized list of academic years for filtering
                            $normalized_years = [];
                            foreach ($academic_years as $year_data) {
                                $year = $year_data['academic_year'];
                                if (!empty($year)) {
                                    // Normalize the year format for consistent filtering
                                    if (strpos($year, 'GRADE') !== false) {
                                        $normalized_years[$year] = $year; // Keep GRADE as-is
                                    } else {
                                        $year_num = intval($year);
                                        switch ($year_num) {
                                            case 1: $normalized_years['1st Year'] = '1st Year'; break;
                                            case 2: $normalized_years['2nd Year'] = '2nd Year'; break;
                                            case 3: $normalized_years['3rd Year'] = '3rd Year'; break;
                                            case 4: $normalized_years['4th Year'] = '4th Year'; break;
                                            default: 
                                                if (!strpos($year, 'Year')) {
                                                    $normalized_years[$year . ' Year'] = $year . ' Year';
                                                } else {
                                                    $normalized_years[$year] = $year;
                                                }
                                                break;
                                        }
                                    }
                                }
                            }
                            // Sort and display unique years
                            ksort($normalized_years);
                            foreach ($normalized_years as $year): ?>
                                <option value="<?php echo htmlspecialchars($year); ?>"><?php echo htmlspecialchars($year); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Section</label>
                        <select class="form-select" id="filterSection">
                            <option value="">All Sections</option>
                            <?php foreach ($sections as $section): ?>
                                <option value="<?php echo htmlspecialchars($section['section']); ?>"><?php echo htmlspecialchars($section['section']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-secondary" onclick="clearFilters()">
                            <i class="fas fa-times me-1"></i>Clear All Filters
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Users Table -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-table me-2"></i>
                    All System Users
                </h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="usersTable">
                        <thead>
                            <tr>
                                <th>Profile</th>
                                <th>Department/Course</th>
                                <th>Year & Section</th>
                                <th>Username</th>
                                <th>Full Name</th>
                                <th>Role</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                            <?php 
                                // DEBUG: Temporary debug output for imported users
                                if ($user['role'] === 'student' && in_array($user['username'], ['202350468', '202350588'])) {
                                    echo "<!-- DEBUG for user " . $user['username'] . ": ";
                                    echo "program='" . ($user['program'] ?? 'NULL') . "', ";
                                    echo "academic_year='" . ($user['academic_year'] ?? 'NULL') . "', ";
                                    echo "department_name='" . ($user['department_name'] ?? 'NULL') . "', ";
                                    echo "course_code='" . ($user['course_code'] ?? 'NULL') . "' -->";
                                }
                            ?>
                            <?php 
                // Normalize academic year for data attribute to match filter values
                $normalized_year = '';
                if (!empty($user['academic_year'])) {
                    if (strpos($user['academic_year'], 'GRADE') !== false) {
                        $normalized_year = $user['academic_year']; // Keep GRADE as-is
                    } else {
                        $year_num = intval($user['academic_year']);
                        switch ($year_num) {
                            case 1: $normalized_year = '1st Year'; break;
                            case 2: $normalized_year = '2nd Year'; break;
                            case 3: $normalized_year = '3rd Year'; break;
                            case 4: $normalized_year = '4th Year'; break;
                            default: 
                                if (!strpos($user['academic_year'], 'Year')) {
                                    $normalized_year = $user['academic_year'] . ' Year';
                                } else {
                                    $normalized_year = $user['academic_year'];
                                }
                                break;
                        }
                    }
                }
            ?>
            <tr class="user-row" data-user-id="<?php echo $user['id']; ?>" 
                data-role="<?php echo $user['role']; ?>" 
                data-department="<?php echo $user['department']; ?>" 
                data-year="<?php echo htmlspecialchars($normalized_year); ?>" 
                data-section="<?php echo htmlspecialchars($user['section'] ?? ''); ?>">
                                <td>
                                    <div class="user-avatar">
                                        <?php if (!empty($user['profile_picture']) && file_exists('../uploads/profile_pictures/' . $user['profile_picture'])): ?>
                                            <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                                                 alt="<?php echo htmlspecialchars($user['full_name']); ?>"
                                                 class="profile-img">
                                        <?php else: ?>
                                            <div class="default-avatar">
                                                <i class="fas fa-user"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($user['role'] === 'student'): ?>
                                        <?php if ($user['department_name'] && ($user['course_code'] || $user['basic_ed_course'])): ?>
                                            <div class="text-primary fw-bold"><?php echo htmlspecialchars($user['department_name']); ?></div>
                                            <?php if ($user['basic_ed_course']): ?>
                                                <small class="text-muted"><?php echo htmlspecialchars($user['basic_ed_course']); ?></small>
                                            <?php elseif ($user['course_code']): ?>
                                                <small class="text-muted"><?php echo htmlspecialchars($user['course_code']); ?></small>
                                            <?php endif; ?>
                                        <?php elseif (!empty($user['program'])): ?>
                                            <div class="text-primary fw-bold"><?php echo htmlspecialchars($user['program']); ?></div>
                                            <small class="text-muted">Course not specified</small>
                                        <?php else: ?>
                                            <span class="text-muted">Not assigned</span>
                                        <?php endif; ?>
                                    <?php elseif ($user['role'] === 'coordinator' && $user['coordinator_course']): ?>
                                        <?php
                                        // Find the course details for coordinator
                                        $coordinator_course_display = $user['coordinator_course'];
                                        
                                        // Check if coordinator_course is numeric (course ID) or string (course code)
                                        if (is_numeric($user['coordinator_course'])) {
                                            // It's a course ID, look up by ID
                                            foreach ($all_courses as $course) {
                                                if ($course['id'] == $user['coordinator_course']) {
                                                    $coordinator_course_display = $course['course_code'];
                                                    break;
                                                }
                                            }
                                        } else {
                                            // It's already a course code, use as-is
                                            $coordinator_course_display = $user['coordinator_course'];
                                        }
                                        ?>
                                        <span class="badge bg-info"><?php echo htmlspecialchars($coordinator_course_display); ?></span>
                                    <?php elseif ($user['course_code']): ?>
                                        <span class="badge bg-primary"><?php echo htmlspecialchars($user['course_code']); ?></span>
                                        <?php if ($user['course_name']): ?>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($user['course_name']); ?></small>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($user['role'] === 'student'): ?>
                                        <?php if ($user['academic_year'] || $user['section']): ?>
                                            <?php 
                                                // Convert numeric academic year to ordinal format
                                                $year_display = 'N/A';
                                                if (!empty($user['academic_year'])) {
                                                    // Check if it's a GRADE (Basic Education)
                                                    if (strpos($user['academic_year'], 'GRADE') !== false) {
                                                        $year_display = $user['academic_year']; // Display as-is (e.g., "GRADE 11")
                                                    } else {
                                                        $year_num = intval($user['academic_year']);
                                                        switch ($year_num) {
                                                            case 1:
                                                                $year_display = '1st Year';
                                                                break;
                                                            case 2:
                                                                $year_display = '2nd Year';
                                                                break;
                                                            case 3:
                                                                $year_display = '3rd Year';
                                                                break;
                                                            case 4:
                                                                $year_display = '4th Year';
                                                                break;
                                                            default:
                                                                $year_display = $user['academic_year'] . ' Year';
                                                                break;
                                                        }
                                                    }
                                                }
                                            ?>
                                            <div class="text-primary fw-bold"><?php echo htmlspecialchars($year_display); ?></div>
                                            <small class="text-muted">Section: <?php echo htmlspecialchars($user['section'] ?? 'N/A'); ?></small>
                                        <?php else: ?>
                                            <span class="text-muted">Not assigned</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($user['username']); ?></strong>
                                </td>
                                <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                <td>
                                    <span class="role-badge role-<?php echo $user['role']; ?>">
                                        <?php 
                                        if ($user['role'] === 'coordinator') {
                                            echo 'Subject Teacher';
                                        } elseif ($user['role'] === 'dean') {
                                            echo 'Dean';
                                        } else {
                                            echo ucfirst($user['role']);
                                        }
                                        ?>
                                    </span>
                                </td>
                                <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <div class="btn-group" role="group">
                                        <button class="btn btn-sm btn-primary" onclick="viewUser(<?php echo $user['id']; ?>)" title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button class="btn btn-sm btn-info" onclick="uploadProfilePicture(<?php echo $user['id']; ?>)" title="Upload Profile Picture">
                                            <i class="fas fa-camera"></i>
                                        </button>
                                        
                                        <?php if($user['username'] !== $_SESSION['username']): ?>
                                        <button class="btn btn-sm btn-danger" onclick="deleteUser(<?php echo $user['id']; ?>)" title="Delete User">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-user-plus me-2"></i>
                        Add New User
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="addUserForm">
                        <!-- First Row: Basic Information -->
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-user me-1"></i>
                                        Full Name 
                                    </label>
                                    <input type="text" class="form-control" name="full_name" required>
                                    <small class="text-muted">Complete name of the user</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-user-tag me-1"></i>
                                        User Role 
                                    </label>
                                    <select class="form-select" name="role" id="userRole" required>
                                        <option value="">Select Role</option>
                                        <option value="student">Student</option>
                                        <option value="panelist">Panelist</option>
                                        <option value="advisor">Advisor</option>
                                        <option value="coordinator">Subject Teacher</option>
                                        <option value="dean">Dean</option>
                                        <option value="admin">Administrator</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Second Row: Login Credentials -->
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-user-circle me-1"></i>
                                        ID NUMBER
                                    </label>
                                    <div class="input-group" id="idInputGroup">
                                        <span class="input-group-text" id="idPrefix" style="display: none;"></span>
                                        <input type="text" class="form-control" name="username" id="usernameInput" required placeholder="Enter ID Number">
                                    </div>
                                    <small class="text-muted">Unique username for login <span id="prefixNote" style="display: none;">(prefix will be added automatically)</span></small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-lock me-1"></i>
                                        Password 
                                    </label>
                                    <input type="password" class="form-control" name="password" required>
                                    <small class="text-muted">Secure password for the user</small>
                                </div>
                            </div>
                        </div>

                        <!-- Third Row: Contact Information -->
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                         <i class="fas fa-envelope me-1"></i>
                                        Email Address
                                    </label>
                                    <input type="email" class="form-control" name="email">
                                    <small class="text-muted">Optional email address</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-phone me-1"></i>
                                        Phone Number
                                    </label>
                                    <input type="text" class="form-control" name="phone">
                                    <small class="text-muted">Optional contact number</small>
                                </div>
                            </div>
                        </div>

                        <!-- ORCID Row (for Students and Advisors only) -->
                        <div class="row" id="orcidRow" style="display: none;">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-id-card me-1"></i>
                                        ORCID Number
                                    </label>
                                    <input type="text" class="form-control" name="orcid" id="orcidField" placeholder="0000-0000-0000-0000">
                                    <small class="text-muted">Optional ORCID identifier (e.g., 0000-0000-0000-0000)</small>
                                </div>
                            </div>
                        </div>

                        <!-- Fourth Row: Profile Picture -->
                        <div class="row">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-image me-1"></i>
                                        Profile Picture
                                    </label>
                                    <input type="file" class="form-control" name="profile_picture" accept="image/*">
                                    <small class="text-muted">Upload user's profile picture (JPG, PNG, GIF - Max 2MB)</small>
                                </div>
                            </div>
                        </div>

                        <!-- Coordinator Course Selection -->
                        <div class="row" id="coordinatorCourseRow" style="display: none;">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-graduation-cap me-1"></i>
                                        Course/Program 
                                    </label>
                                    <select class="form-select" name="coordinator_course" id="coordinatorCourseField">
                                        <option value="">Select Course/Program</option>
                                        <option value="Basic Ed">Basic Ed (Basic Education)</option>
                                        <option value="BPED">BPED (Bachelor of Physical Education)</option>
                                        <option value="Psych">Psych (Bachelor of Psychology)</option>
                                        <option value="BSMT">BSMT (Bachelor of Science Marine Transportation)</option>
                                        <option value="BSMarE">BSMarE (Bachelor of Science in Marine Engineering)</option>
                                        <option value="CBTM">CBTM (Bachelor of Business and Tourism Management)</option>
                                        <option value="CJE">CJE (Criminal Justice Education)</option>
                                        <option value="BSIS">BSIS (Bachelor of Science in Information Systems)</option>
                                        <option value="BLIS">BLIS (Bachelor of Library and Information Science)</option>
                                    </select>
                                    <small class="text-muted">Select the course/program this Subject Teacher will oversee</small>
                                </div>
                            </div>
                        </div>

                        <!-- Department field for students -->
                        <div class="row" id="departmentRow" style="display: none;">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-building me-1"></i>
                                        Department <span id="deanDeptLabel" style="display: none;">(Dean will manage this entire department)</span>
                                    </label>
                                    <select class="form-select" name="department" id="departmentField">
                                        <option value="">Select Department</option>
                                        <?php foreach ($departments as $dept): ?>
                                            <option value="<?php echo $dept['id']; ?>">
                                                <?php echo htmlspecialchars($dept['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-graduation-cap me-1"></i>
                                        Course 
                                    </label>
                                    <select class="form-select" name="course" id="courseField">
                                        <option value="">Select Course</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                            

                        <!-- Basic Education Course Selection (for students in Basic Education department) -->
                        <div class="row" id="basicEdCourseRow" style="display: none;">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-graduation-cap me-1"></i>
                                        Basic Education Course/Track *
                                    </label>
                                    <select class="form-select" name="basic_ed_course" id="basicEdCourseField">
                                        <option value="">Select Course/Track</option>
                                        <option value="ABM">Accountancy, Business and Management (ABM)</option>
                                        <option value="STEM">Science, Technology, Engineering and Mathematics (STEM)</option>
                                        <option value="HUMSS">Humanities and Social Sciences (HUMSS)</option>
                                        <option value="GAS">General Academic (GAS)</option>
                                        <option value="PBM">Pre-Baccalaureate Maritime (PBM)</option>
                                    </select>
                                    <small class="text-muted">Select the specific track for Basic Education students</small>
                                </div>
                            </div>
                        </div>



                        

                        <!-- Position field for panelists -->
                        <div class="row" id="positionRow" style="display: none;">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-briefcase me-1"></i>
                                        Position *
                                    </label>
                                    <input type="text" class="form-control" name="position" id="positionField">
                                    <small class="text-muted">Academic or professional position (e.g., Professor, Associate Professor, Industry Expert)</small>
                                </div>
                            </div>
                        </div>

                        <!-- Student-specific fields for academic year and section -->
                        <div class="row" id="studentFieldsRow" style="display: none;">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-calendar me-1"></i>
                                        Academic Year
                                    </label>
                                    <select class="form-select" name="academic_year" id="academicYearField">
                                        <option value="">Select Academic Year</option>
                                        <option value="1">1st Year</option>
                        <option value="2">2nd Year</option>
                        <option value="3">3rd Year</option>
                        <option value="4">4th Year</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-users me-1"></i>
                                        Section
                                    </label>
                                    <select class="form-select" name="section" id="sectionField">
                                        <option value="">Select Section</option>
                                        <option value="A">Section A</option>
                                        <option value="B">Section B</option>
                                        <option value="C">Section C</option>
                                        <option value="D">Section D</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Note:</strong> Please provide a unique username and secure password for the new user. Students can be assigned to research groups using the "Assign Groups" feature.
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" form="addUserForm" class="btn btn-primary">
                        <i class="fas fa-plus me-2"></i>Create User
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Credentials Display Modal -->
    <div class="modal fade" id="credentialsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-key me-2"></i>
                        User Credentials
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        User has been created successfully!
                    </div>
                    
                    <div class="credentials-display" id="credentialsDisplay">
                        <!-- Credentials will be populated here -->
                    </div>
                    
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Important:</strong> Save these credentials now. This information will not be displayed again.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" onclick="printCredentials()">
                        <i class="fas fa-print me-2"></i>Print Credentials
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Import Excel Modal -->
    <div class="modal fade" id="importExcelModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-file-excel me-2"></i>
                        Import Users from Excel
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Instructions:</strong>
                        <ul class="mb-0 mt-2">
                            <li>Download the template below and fill in your user data</li>
                            <li>Supported formats: Excel (.xlsx, .xls) or CSV (.csv)</li>
                            <li>Required columns: First Name, Last Name, Email</li>
                            <li>Optional columns: Phone, Department, Academic Year, Section, Program, Role</li>
                            <li>Usernames and passwords will be auto-generated</li>
                        </ul>
                    </div>

                    <!-- Template Download -->
                    <div class="mb-4">
                        <h6><i class="fas fa-download me-2"></i>Download Template</h6>
                        <button type="button" class="btn btn-outline-primary" onclick="downloadTemplate()">
                            <i class="fas fa-file-excel me-2"></i>Download Excel Template
                        </button>
                    </div>

                    <!-- File Upload -->
                    <form id="importExcelForm" enctype="multipart/form-data">
                        <div class="mb-3">
                            <label class="form-label">
                                <i class="fas fa-upload me-1"></i>
                                Select Excel File *
                            </label>
                            <div class="file-drop-zone" id="fileDropZone">
                                <i class="fas fa-cloud-upload-alt fa-3x text-muted mb-3"></i>
                                <p class="mb-2">Drag and drop your Excel file here, or click to browse</p>
                                <input type="file" class="form-control" name="excel_file" id="excelFileInput" 
                                       accept=".xlsx,.xls,.csv" required style="display: none;">
                                <button type="button" class="btn btn-outline-secondary" id="chooseFileBtn">
                                    Choose File
                                </button>
                            </div>
                            <div id="selectedFileName" class="mt-2 text-success" style="display: none;">
                                <i class="fas fa-file-check me-2"></i>
                                <span id="fileName"></span>
                            </div>
                        </div>

                        <!-- Import Options -->
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Default Role for Users</label>
                                    <select class="form-select" name="default_role" id="defaultRole">
                                        <option value="student">Student</option>
                                        <option value="panelist">Panelist</option>
                                        <option value="advisor">Advisor</option>
                                        <option value="coordinator">Subject Teacher</option>
                                        <option value="dean">Dean</option>
                                        <option value="admin">Administrator</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Default Department</label>
                                    <select class="form-select" name="default_department" id="defaultDepartment">
                                        <option value="">Select Department (Optional)</option>
                                        <?php foreach ($departments as $dept): ?>
                                            <option value="<?php echo $dept['id']; ?>">
                                                <?php echo htmlspecialchars($dept['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Default Course Row (appears after department selection) -->
                        <div class="row" id="defaultCourseRow" style="display: none;">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label class="form-label">Default Course</label>
                                    <select class="form-select" name="default_course" id="defaultCourse">
                                        <option value="">Select Course</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="sendEmailNotification" name="send_email" checked>
                            <label class="form-check-label" for="sendEmailNotification">
                                Send email notifications with login credentials to new users
                            </label>
                        </div>
                    </form>

                    <!-- Progress Bar (hidden initially) -->
                    <div id="importProgress" style="display: none;">
                        <div class="mb-2">
                            <strong>Importing users...</strong>
                        </div>
                        <div class="progress">
                            <div class="progress-bar progress-bar-striped progress-bar-animated" 
                                 role="progressbar" style="width: 0%"></div>
                        </div>
                    </div>

                    <!-- Import Results (hidden initially) -->
                    <div id="importResults" style="display: none;">
                        <div class="alert alert-success">
                            <h6><i class="fas fa-check-circle me-2"></i>Import Completed!</h6>
                            <div id="importSummary"></div>
                        </div>
                        
                        <!-- Generated Credentials Table -->
                        <div id="credentialsTable" style="display: none;">
                            <h6><i class="fas fa-key me-2"></i>Generated User Credentials</h6>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Username</th>
                                            <th>Password</th>
                                            <th>Email</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="credentialsTableBody">
                                    </tbody>
                                </table>
                            </div>
                            <div class="mt-3">
                                <button type="button" class="btn btn-success" onclick="exportCredentials()">
                                    <i class="fas fa-download me-2"></i>Export Credentials to Excel
                                </button>
                                <button type="button" class="btn btn-info" onclick="copyAllCredentials()">
                                    <i class="fas fa-copy me-2"></i>Copy All to Clipboard
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" form="importExcelForm" class="btn btn-primary" id="importBtn">
                        <i class="fas fa-upload me-2"></i>Import Users
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script>
        // Course data for dynamic loading
        const coursesData = <?php echo json_encode($all_courses); ?>;
        
        $(document).ready(function() {
            // Initialize DataTable
            $('#usersTable').DataTable({
                order: [[5, 'desc']], // Order by created date
                pageLength: 100,
                responsive: true
            });

            // Handle role selection changes
            $('#userRole').on('change', function() {
                const selectedRole = $(this).val();
                const positionRow = $('#positionRow');
                const positionField = $('#positionField');
                const departmentRow = $('#departmentRow');
                const departmentField = $('#departmentField');
                const courseField = $('#courseField');
                const studentFieldsRow = $('#studentFieldsRow');
                const academicYearField = $('#academicYearField');
                const sectionField = $('#sectionField');
                const coordinatorCourseRow = $('#coordinatorCourseRow');
                const coordinatorCourseField = $('#coordinatorCourseField');
                const basicEdCourseRow = $('#basicEdCourseRow');
                const basicEdCourseField = $('#basicEdCourseField');
                const researchGroupRow = $('#researchGroupRow');
                const orcidRow = $('#orcidRow');
                const orcidField = $('#orcidField');
                const idPrefix = $('#idPrefix');
                const usernameInput = $('#usernameInput');
                
                // Update ID prefix based on role
                let prefix = '';
                let showPrefix = false;
                
                switch(selectedRole) {
                    case 'advisor':
                        prefix = 'ADV-';
                        showPrefix = true;
                        break;
                    case 'dean':
                        prefix = 'DEAN-';
                        showPrefix = true;
                        break;
                    case 'coordinator':
                        prefix = 'TEA-';
                        showPrefix = true;
                        break;
                    case 'panelist':
                        prefix = 'PAN-';
                        showPrefix = true;
                        break;
                    case 'admin':
                        prefix = 'ADM-';
                        showPrefix = true;
                        break;
                    case 'student':
                    default:
                        prefix = '';
                        showPrefix = false;
                        break;
                }
                
                // Show/hide prefix based on role
                if (showPrefix) {
                    idPrefix.text(prefix).show();
                    $('#prefixNote').show();
                    $('#usernameInput').removeClass('form-control').addClass('form-control');
                } else {
                    idPrefix.hide();
                    $('#prefixNote').hide();
                    $('#usernameInput').removeClass('form-control').addClass('form-control');
                }
                
                // Clear the username input when role changes
                usernameInput.val('');
                
                // Reset all fields
                positionRow.hide();
                positionField.prop('required', false).val('');
                departmentRow.hide();
                departmentField.prop('required', false).val('');
                courseField.prop('required', false).val('');
                studentFieldsRow.hide();
                academicYearField.prop('required', false).val('');
                sectionField.prop('required', false).val('');
                coordinatorCourseRow.hide();
                coordinatorCourseField.prop('required', false).val('');
                basicEdCourseRow.hide();
                basicEdCourseField.prop('required', false).val('');
                researchGroupRow.hide();
                orcidRow.hide();
                orcidField.val('');
                
                // Remove dean note if it exists
                $('#deanNote').remove();
                
                // Show course field by default (will be hidden for dean role)
                courseField.closest('.col-md-6').show();
                
                // Clear course options when role changes
                courseField.html('<option value="">Select Course</option>');
                
                if (selectedRole === 'panelist') {
                    // No position field for panelists anymore
                } else if (selectedRole === 'student') {
                    departmentRow.show();
                    departmentField.prop('required', true);
                    courseField.prop('required', true);
                    studentFieldsRow.show();
                    researchGroupRow.show();
                    academicYearField.prop('required', true);
                    sectionField.prop('required', true);
                    orcidRow.show(); // Show ORCID for students
                } else if (selectedRole === 'coordinator') {
                    coordinatorCourseRow.show();
                    coordinatorCourseField.prop('required', true);
                } else if (selectedRole === 'advisor') {
                    orcidRow.show(); // Show ORCID for advisors
                } else if (selectedRole === 'dean') {
                    departmentRow.show();
                    departmentField.prop('required', true);
                    
                    // Show dean-specific department label
                    $('#deanDeptLabel').show();
                    
                    // Hide course, academic year, and section fields for deans
                    courseField.closest('.col-md-6').hide();
                    courseField.prop('required', false);
                    studentFieldsRow.hide();
                    academicYearField.prop('required', false);
                    sectionField.prop('required', false);
                    basicEdCourseRow.hide();
                    basicEdCourseField.prop('required', false);
                    
                    // Add note for dean role
                    if (!$('#deanNote').length) {
                        departmentRow.after(`
                            <div class="row" id="deanNote">
                                <div class="col-12">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>
                                        <strong>Dean Access:</strong> This dean will have administrative access limited to their selected department only. They can manage all programs and students within their department.
                                    </div>
                                </div>
                            </div>
                        `);
                    }
                } else {
                    // Hide dean-specific elements for other roles
                    $('#deanDeptLabel').hide();
                    $('#deanNote').remove();
                }
            });
            
            // Handle department selection changes to update courses (for add user modal)
            $('#departmentField').on('change', function() {
                const selectedDeptId = $(this).val();
                const selectedDeptName = $(this).find('option:selected').text();
                const courseField = $('#courseField');
                const courseFieldContainer = courseField.closest('.col-md-6'); // Get the course field container
                const basicEdCourseRow = $('#basicEdCourseRow');
                const basicEdCourseField = $('#basicEdCourseField');
                const studentFieldsRow = $('#studentFieldsRow');
                const academicYearField = $('#academicYearField');
                const sectionField = $('#sectionField');
                const selectedRole = $('#userRole').val();
                
                // Skip course field updates for dean role
                if (selectedRole === 'dean') {
                    return;
                }
                
                // Clear course options
                courseField.html('<option value="">Select Course</option>');
                
                // Hide Basic Education course selection by default
                basicEdCourseRow.hide();
                basicEdCourseField.prop('required', false);
                
                if (selectedDeptId) {
                    // Check if SHS department is selected
                    if (selectedDeptName.includes('SHS') || selectedDeptName.includes('Senior High')) {
                        // Update academic year options for SHS
                        academicYearField.html(`
                            <option value="">Select Academic Year</option>
                            <option value="GRADE 11">GRADE 11</option>
                            <option value="GRADE 12">GRADE 12</option>
                        `);
                        
                        // Show Basic Education course selection for SHS
                        basicEdCourseRow.show();
                        basicEdCourseField.prop('required', true);
                        courseField.prop('required', false);
                        courseFieldContainer.hide(); // Hide the regular course field
                        
                        // Show Academic Year and Section for SHS students
                        studentFieldsRow.show();
                        academicYearField.prop('required', true);
                        sectionField.prop('required', true);
                    }
                    // Check if Basic Education department is selected
                    else if (selectedDeptName.includes('Basic Education') || selectedDeptName.includes('Basic Ed')) {
                        // Reset to default academic year options for Basic Education
                        academicYearField.html(`
                            <option value="">Select Academic Year</option>
                            <option value="1">1st Year</option>
                            <option value="2">2nd Year</option>
                            <option value="3">3rd Year</option>
                            <option value="4">4th Year</option>
                        `);
                        
                        // Show Basic Education course selection instead of regular courses
                        basicEdCourseRow.show();
                        basicEdCourseField.prop('required', true);
                        courseField.prop('required', false);
                        courseFieldContainer.hide(); // Hide the regular course field
                        
                        // FIXED: Show Academic Year and Section for ALL students including Basic Education
                        studentFieldsRow.show();
                        academicYearField.prop('required', true);
                        sectionField.prop('required', true);
                    } else {
                        // Reset to default academic year options for college departments
                        academicYearField.html(`
                            <option value="">Select Academic Year</option>
                            <option value="1">1st Year</option>
                            <option value="2">2nd Year</option>
                            <option value="3">3rd Year</option>
                            <option value="4">4th Year</option>
                        `);
                        
                        // Filter courses by department for other departments
                        const filteredCourses = coursesData.filter(course => course.department_id == selectedDeptId);
                        
                        filteredCourses.forEach(course => {
                            courseField.append(`<option value="${course.id}">${course.course_code} - ${course.course_name}</option>`);
                        });
                        courseField.prop('required', true);
                        courseFieldContainer.show(); // Show the regular course field for other departments
                        
                        // Show Academic Year and Section for college students
                        studentFieldsRow.show();
                        academicYearField.prop('required', true);
                        sectionField.prop('required', true);
                    }
                } else {
                    // Reset to default academic year options when no department is selected
                    academicYearField.html(`
                        <option value="">Select Academic Year</option>
                        <option value="1">1st Year</option>
                        <option value="2">2nd Year</option>
                        <option value="3">3rd Year</option>
                        <option value="4">4th Year</option>
                    `);
                    courseFieldContainer.show(); // Show course field by default
                }
            });

            // Handle default department selection changes to update default courses (for import modal)
            $('#defaultDepartment').on('change', function() {
                const selectedDeptId = $(this).val();
                const defaultCourseRow = $('#defaultCourseRow');
                const defaultCourseField = $('#defaultCourse');
                
                // Clear course options
                defaultCourseField.html('<option value="">Select Course</option>');
                
                if (selectedDeptId) {
                    // Show course selection row
                    defaultCourseRow.show();
                    
                    // Filter courses by department
                    const filteredCourses = coursesData.filter(course => course.department_id == selectedDeptId);
                    
                    filteredCourses.forEach(course => {
                            defaultCourseField.append(`<option value="${course.id}">${course.course_code} - ${course.course_name}</option>`);
                        });
                } else {
                    // Hide course selection row if no department selected
                    defaultCourseRow.hide();
                }
            });

            // Replace the existing form submission handler
            $('#addUserForm').on('submit', function(e) {
                e.preventDefault();
                
                // Get the prefix and combine with the input value
                const prefix = $('#idPrefix').text();
                const usernameValue = $('#usernameInput').val().trim();
                const fullUsername = prefix ? prefix + usernameValue : usernameValue;
                
                // Get form data manually to ensure all fields are included
                const formData = new FormData();
                formData.append('username', fullUsername); // Use the full username with prefix
                formData.append('password', $('input[name="password"]').val().trim());
                formData.append('email', $('input[name="email"]').val().trim());
                formData.append('full_name', $('input[name="full_name"]').val().trim());
                formData.append('role', $('select[name="role"]').val());
                formData.append('phone', $('input[name="phone"]').val().trim());
                
                // Add role-specific fields
                const selectedRole = $('select[name="role"]').val();
                
                // Add ORCID field for students and advisors
                if (selectedRole === 'student' || selectedRole === 'advisor') {
                    const orcid = $('input[name="orcid"]').val().trim();
                    if (orcid) {
                        formData.append('orcid', orcid);
                    }
                }
                if (selectedRole === 'panelist') {
                    // No position field validation for panelists anymore
                } else if (selectedRole === 'student') {
                    const department = $('select[name="department"]').val();
                    const course = $('select[name="course"]').val();
                    const basicEdCourse = $('select[name="basic_ed_course"]').val();
                    const selectedDeptName = $('select[name="department"] option:selected').text();
                    
                    if (!department) {
                        alert('Department is required for students');
                        return;
                    }
                    
                    // Check if Basic Education department is selected
                    if (selectedDeptName.includes('Basic Education') || selectedDeptName.includes('Basic Ed')) {
                        if (!basicEdCourse) {
                            alert('Basic Education course/track is required');
                            return;
                        }
                        formData.append('basic_ed_course', basicEdCourse);
                    } else {
                        if (!course) {
                            alert('Course is required for students');
                            return;
                        }
                        formData.append('course', course);
                    }
                    
                    formData.append('department', department);
                    
                    // Add academic year and section for ALL students (FIXED: removed the condition that excluded Basic Education)
                    const academicYear = $('select[name="academic_year"]').val();
                    const section = $('select[name="section"]').val();
                    if (academicYear) formData.append('academic_year', academicYear);
                    if (section) formData.append('section', section);
                    
                    // Add research group if selected
                    const researchGroup = $('select[name="research_group"]').val();
                    if (researchGroup) formData.append('research_group', researchGroup);
                } else if (selectedRole === 'coordinator') {
                    const coordinatorCourse = $('select[name="coordinator_course"]').val();
                    
                    if (!coordinatorCourse) {
                        alert('Course/Program is required for coordinators');
                        return;
                    }
                    
                    formData.append('coordinator_course', coordinatorCourse);
                } else if (selectedRole === 'advisor') {
                    // No position field for advisors anymore
                } else if (selectedRole === 'dean') {
                    const department = $('select[name="department"]').val();
                    
                    if (!department) {
                        alert('Department is required for deans');
                        return;
                    }
                    
                    formData.append('department', department);
                    // Note: Dean role does not require course, academic year, or section fields
                    // as they have department-wide access
                }
                
                // Validate required fields on client side
                if (!usernameValue) {
                    alert('ID Number is required');
                    return;
                }
                if (!formData.get('password')) {
                    alert('Password is required');
                    return;
                }
                if (!formData.get('full_name')) {
                    alert('Full name is required');
                    return;
                }
                if (!formData.get('role')) {
                    alert('Role is required');
                    return;
                }
                
                // Debug: Log form data
                console.log('Form data being sent:');
                for (let pair of formData.entries()) {
                    console.log(pair[0] + ': ' + pair[1]);
                }
                
                $.ajax({
                    url: 'add_user.php',
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    timeout: 50000, // Add 10-second timeout
                    beforeSend: function() {
                        // Disable submit button to prevent double submission
                        $('button[type="submit"]').prop('disabled', true).text('Creating...');
                        
                        // Add loading indicator
                        $('.modal-body').append('<div id="loading-overlay" style="position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(255,255,255,0.8); display: flex; align-items: center; justify-content: center; z-index: 1000;"><div class="spinner-border text-primary" role="status"><span class="sr-only">Loading...</span></div></div>');
                    },
                    success: function(response) {
                        // Remove loading overlay
                        $('#loading-overlay').remove();
                        
                        console.log('Success response:', response);
                        
                        if (response.success) {
                            // Show animated success notification
                            showCreationSuccessAnimation(response.data);
                            
                            $('#addUserModal').modal('hide');
                            resetAddUserModal();
                            
                            // Reload page after animation
                            setTimeout(() => {
                                location.reload();
                            }, 1500);
                        } else {
                            alert('Error: ' + (response.message || 'Unknown error occurred'));
                        }
                    },
                    error: function(xhr, status, error) {
                        // Remove loading overlay
                        $('#loading-overlay').remove();
                        
                        console.error('AJAX Error Details:');
                        console.error('Status:', status);
                        console.error('Error:', error);
                        console.error('Response Text:', xhr.responseText);
                        console.error('Status Code:', xhr.status);
                        
                        let errorMessage = 'An error occurred while creating the user.';
                        
                        if (status === 'timeout') {
                            errorMessage = 'Request timed out. Please check your connection and try again.';
                        } else {
                            try {
                                const errorResponse = JSON.parse(xhr.responseText);
                                errorMessage = errorResponse.message || errorMessage;
                            } catch (e) {
                                // If response is not JSON, show the raw response
                                if (xhr.responseText) {
                                    errorMessage = 'Server Error: ' + xhr.responseText;
                                }
                            }
                        }
                        
                        alert(errorMessage);
                    },
                    complete: function() {
                        // Re-enable submit button
                        $('button[type="submit"]').prop('disabled', false).html('<i class="fas fa-plus me-2"></i>Create User');
                    }
                });
            });
        });

        // Initialize file drop zone after DOM is loaded
        $(document).ready(function() {
            // File drop zone functionality is now handled by vanilla JS above
            // This ensures compatibility with both jQuery and vanilla JS
        });

        function displayCredentials(credentials) {
            const credentialsHtml = `
                <div class="credential-item">
                    <strong>Full Name:</strong>
                    <span>${credentials.full_name}</span>
                </div>
                <div class="credential-item">
                    <strong>Username:</strong>
                    <span id="username">${credentials.username}</span>
                    <button class="btn btn-sm btn-outline-primary copy-btn" onclick="copyToClipboard('username')">Copy</button>
                </div>
                <div class="credential-item">
                    <strong>Password:</strong>
                    <span id="password">${credentials.password}</span>
                    <button class="btn btn-sm btn-outline-primary copy-btn" onclick="copyToClipboard('password')">Copy</button>
                </div>
                <div class="credential-item">
                    <strong>Email:</strong>
                    <span>${credentials.email}</span>
                </div>
                <div class="credential-item">
                    <strong>Role:</strong>
                    <span class="role-badge role-${credentials.role}">${credentials.role.toUpperCase()}</span>
                </div>
            `;
            
            $('#credentialsDisplay').html(credentialsHtml);
            $('#credentialsModal').modal('show');
        }

        function copyToClipboard(elementId) {
            const text = document.getElementById(elementId).textContent;
            navigator.clipboard.writeText(text).then(function() {
                alert('Copied to clipboard!');
            });
        }

        function printCredentials() {
            const printContent = document.getElementById('credentialsDisplay').innerHTML;
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <html>
                    <head>
                        <title>User Credentials</title>
                        <style>
                            body { font-family: Arial, sans-serif; padding: 20px; }
                            .credential-item { padding: 10px 0; border-bottom: 1px solid #ddd; }
                            .copy-btn { display: none; }
                        </style>
                    </head>
                    <body>
                        <h2>User Credentials</h2>
                        ${printContent}
                    </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
        }

        function viewUser(id) {
            window.location.href = `view_user.php?id=${id}`;
        }

        function resetPassword(id) {
            if (confirm('Are you sure you want to reset this user\'s password?')) {
                $.ajax({
                    url: 'reset_password.php',
                    method: 'POST',
                    data: { user_id: id },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            alert(`Password reset successfully!\nNew password: ${response.new_password}`);
                        } else {
                            alert(response.message || 'Error resetting password');
                        }
                    },
                    error: function() {
                        alert('An error occurred while resetting the password');
                    }
                });
            }
        }

        function deleteUser(id) {
            if (confirm('Are you sure you want to delete this user? This action cannot be undone.')) {
                $.ajax({
                    url: 'delete_user.php',
                    method: 'POST',
                    data: { id: id },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            alert('User deleted successfully!');
                            location.reload();
                        } else {
                            alert(response.message || 'Error deleting user');
                        }
                    },
                    error: function() {
                        alert('An error occurred while deleting the user');
                    }
                });
            }
        }



        // Check online status every 30 seconds without page reload

        // Function to update status indicators
        function updateStatusIndicators(users) {
            users.forEach(function(user) {
                const statusElement = $(`.user-row[data-user-id="${user.id}"] .online-indicator`);
                if (statusElement.length) {
                    statusElement.removeClass('online offline')
                               .addClass(user.status)
                               .attr('title', user.status === 'online' ? 'Online' : 'Offline');
                }
            });
        }

        // Profile picture preview
        function previewProfilePicture(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.getElementById('profilePreview');
                    const previewImg = preview.querySelector('img');
                    if (previewImg) {
                        previewImg.src = e.target.result;
                    } else {
                        preview.innerHTML = `<img src="${e.target.result}" alt="Profile Preview">`;
                    }
                    preview.style.display = 'block';
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Upload profile picture for existing user
        function uploadProfilePicture(userId) {
            const input = document.createElement('input');
            input.type = 'file';
            input.accept = 'image/*';
            input.onchange = function(e) {
                const file = e.target.files[0];
                if (file) {
                    const formData = new FormData();
                    formData.append('profile_picture', file);
                    formData.append('user_id', userId);
                    
                    fetch('upload_profile_picture.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            showAlert('Profile picture uploaded successfully!', 'success');
                            setTimeout(() => location.reload(), 1500);
                        } else {
                            showAlert(data.message, 'danger');
                        }
                    })
                    .catch(error => {
                        showAlert('Upload failed: ' + error.message, 'danger');
                    });
                }
            };
            input.click();
        }

        // Filter functionality
        let currentFilter = 'all';
        
        function filterUsers(filterType) {
            // Remove active class from all cards
            document.querySelectorAll('.stat-card').forEach(card => {
                card.classList.remove('active');
            });
            
            // If clicking the same filter, reset to show all
            if (currentFilter === filterType) {
                currentFilter = 'all';
                showAllUsers();
                return;
            }
            
            // Set new filter
            currentFilter = filterType;
            
            // Add active class to clicked card
            document.querySelector(`[data-filter="${filterType}"]`).classList.add('active');
            
            // Filter table rows
            const rows = document.querySelectorAll('#usersTable tbody tr');
            let visibleCount = 0;
            
            rows.forEach(row => {
                const shouldShow = shouldShowRow(row, filterType);
                row.style.display = shouldShow ? '' : 'none';
                if (shouldShow) visibleCount++;
            });
            
            // Update table info
            updateTableInfo(visibleCount, filterType);
        }
        
        function shouldShowRow(row, filterType) {
            switch(filterType) {
                case 'student':
                    return row.querySelector('.role-student') !== null;
                case 'panelist':
                    return row.querySelector('.role-panelist') !== null;
                case 'advisor':
                    return row.querySelector('.role-advisor') !== null;
                case 'coordinator':
                    return row.querySelector('.role-coordinator') !== null;
                case 'dean':
                    return row.querySelector('.role-dean') !== null;
                case 'admin':
                    return row.querySelector('.role-admin') !== null;
                case 'online':
                    return row.querySelector('.online-indicator.online') !== null;
                default:
                    return true;
            }
        }
        
        function showAllUsers() {
            const rows = document.querySelectorAll('#usersTable tbody tr');
            rows.forEach(row => {
                row.style.display = '';
            });
            updateTableInfo(rows.length, 'all');
        }
        
        function updateTableInfo(count, filterType) {
            // Create or update filter info
            let filterInfo = document.querySelector('.filter-info');
            if (!filterInfo) {
                filterInfo = document.createElement('div');
                filterInfo.className = 'filter-info alert alert-info mt-2';
                document.querySelector('.table-responsive').insertBefore(filterInfo, document.querySelector('#usersTable'));
            }
            
            if (filterType === 'all') {
                filterInfo.style.display = 'none';
            } else {
                filterInfo.style.display = 'block';
                const filterName = filterType.charAt(0).toUpperCase() + filterType.slice(1);
                filterInfo.innerHTML = `
                    <i class="fas fa-filter me-2"></i>
                    Showing ${count} ${filterName} user(s). 
                    <button class="btn btn-sm btn-outline-primary ms-2" onclick="clearFilter()">
                        <i class="fas fa-times me-1"></i>Clear Filter
                    </button>
                `;
            }
        }
        
        function clearFilter() {
            currentFilter = 'all';
            document.querySelectorAll('.stat-card').forEach(card => {
                card.classList.remove('active');
            });
            showAllUsers();
        }
        
        // Add keyboard support
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && currentFilter !== 'all') {
                clearFilter();
            }
        });
        
        // Add visual feedback for touch devices
        document.querySelectorAll('.stat-card').forEach(card => {
            card.addEventListener('touchstart', function() {
                this.style.transform = 'translateY(-2px) scale(0.98)';
            });
            
            card.addEventListener('touchend', function() {
                setTimeout(() => {
                    if (!this.classList.contains('active')) {
                        this.style.transform = '';
                    }
                }, 150);
            });
        });
        
        // Add the missing resetAddUserModal function
        function resetAddUserModal() {
            // Reset the form
            document.getElementById('addUserForm').reset();
            
            // Reset to student (no prefix)
            $('#idPrefix').hide();
            $('#prefixNote').hide();
            
            // Hide all conditional fields
            $('#positionRow').hide();
            $('#departmentRow').hide();
            $('#studentFieldsRow').hide();
            $('#coordinatorCourseRow').hide();
            $('#basicEdCourseRow').hide();
            $('#researchGroupRow').hide();
            $('#orcidRow').hide();
            
            // Clear course options
            $('#courseField').html('<option value="">Select Course</option>');
            
            // Reset all required field states
            $('#positionField').prop('required', false);
            $('#departmentField').prop('required', false);
            $('#courseField').prop('required', false);
            $('#academicYearField').prop('required', false);
            $('#sectionField').prop('required', false);
            $('#coordinatorCourseField').prop('required', false);
            $('#basicEdCourseField').prop('required', false);
        }
        
        // Advanced filtering functions
        function applyFilters() {
            // Get filter values
            const department = document.getElementById('filterDepartment').value;
            const academicYear = document.getElementById('filterAcademicYear').value;
            const section = document.getElementById('filterSection').value;
            
            console.log('Applying filters:', { department, academicYear, section });
            
            // Get all table rows
            const rows = document.querySelectorAll('#usersTable tbody tr');
            let visibleCount = 0;
            
            rows.forEach(row => {
                let shouldShow = true;
                
                // Get data attributes
                const rowDepartment = row.getAttribute('data-department');
                const rowYear = row.getAttribute('data-year');
                const rowSection = row.getAttribute('data-section');
                
                console.log('Row data:', { rowDepartment, rowYear, rowSection });
                
                // Filter by department - only hide if filter is selected AND doesn't match
                if (department && department !== '') {
                    if (!rowDepartment || rowDepartment === '' || rowDepartment !== department) {
                        shouldShow = false;
                    }
                }
                
                // Filter by academic year - only hide if filter is selected AND doesn't match
                if (academicYear && academicYear !== '') {
                    if (!rowYear || rowYear === '' || rowYear !== academicYear) {
                        shouldShow = false;
                    }
                }
                
                // Filter by section - only hide if filter is selected AND doesn't match
                if (section && section !== '') {
                    if (!rowSection || rowSection === '' || rowSection !== section) {
                        shouldShow = false;
                    }
                }
                
                // Show/hide row
                if (shouldShow) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });
            
            console.log('Total visible rows:', visibleCount);
            
            // Show filter info
            showAdvancedFilterInfo(visibleCount, { department, academicYear, section });
        }
        
        function showAdvancedFilterInfo(count, filters) {
            let filterInfo = document.querySelector('.advanced-filter-info');
            if (!filterInfo) {
                filterInfo = document.createElement('div');
                filterInfo.className = 'advanced-filter-info alert alert-info mt-2';
                const tableContainer = document.querySelector('.table-responsive');
                if (tableContainer) {
                    tableContainer.insertBefore(filterInfo, document.querySelector('#usersTable'));
                }
            }
            
            let activeFilters = [];
            if (filters.department) activeFilters.push(`Department: ${document.querySelector('#filterDepartment option:checked').textContent}`);
            if (filters.academicYear) activeFilters.push(`Academic Year: ${filters.academicYear}`);
            if (filters.section) activeFilters.push(`Section: ${filters.section}`);
            
            if (activeFilters.length > 0) {
                filterInfo.innerHTML = `
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong>Active Filters:</strong> ${activeFilters.join(', ')} 
                            <span class="badge bg-primary ms-2">${count} users found</span>
                        </div>
                        <button class="btn btn-sm btn-outline-secondary" onclick="clearFilters()">
                            <i class="fas fa-times"></i> Clear All
                        </button>
                    </div>
                `;
                filterInfo.style.display = 'block';
            } else {
                filterInfo.style.display = 'none';
            }
        }
        
        function clearFilters() {
            // Clear all filter dropdowns
            document.getElementById('filterDepartment').value = '';
            document.getElementById('filterAcademicYear').value = '';
            document.getElementById('filterSection').value = '';
            
            // Show all rows
            const rows = document.querySelectorAll('#usersTable tbody tr');
            rows.forEach(row => {
                row.style.display = '';
            });
            
            // Hide filter info
            const filterInfo = document.querySelector('.advanced-filter-info');
            if (filterInfo) {
                filterInfo.style.display = 'none';
            }
            
            console.log('Filters cleared');
        }
        
        function filterStudents() {
            const department = $('#filterDepartment').val();
            const year = $('#filterYear').val();
            const section = $('#filterSection').val();
            const course = $('#filterCourse').val();
            
            $('.custom-option').each(function() {
                const studentData = $(this).data();
                let show = true;
                
                if (department && studentData.department != department) show = false;
                if (year && studentData.year != year) show = false;
                if (section && studentData.section != section) show = false;
                if (course && studentData.course != course) show = false;
                
                $(this).toggle(show);
            });
        }

        // Excel Import Functions
        function downloadTemplate() {
            const csvContent = `First Name,Last Name,Email,Phone,Department,Academic Year,Section,Program,Role
John,Doe,john.doe@example.com,09123456789,Computer Science,2024,A,BSCS,student
Jane,Smith,jane.smith@example.com,09987654321,Information Technology,2024,B,BSIT,student
Dr. Robert,Johnson,robert.johnson@example.com,09111222333,Computer Science,,,,panelist`;
            
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'user_import_template.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }

        // File drop zone functionality
        const fileDropZone = document.getElementById('fileDropZone');
        const fileInput = document.getElementById('excelFileInput');
        const chooseFileBtn = document.getElementById('chooseFileBtn');
        const selectedFileName = document.getElementById('selectedFileName');
        const fileName = document.getElementById('fileName');

        // Handle choose file button click (prevent event bubbling)
        chooseFileBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            fileInput.click();
        });

        // Handle drop zone click (but not when clicking the button)
        fileDropZone.addEventListener('click', (e) => {
            if (e.target !== chooseFileBtn && !chooseFileBtn.contains(e.target)) {
                fileInput.click();
            }
        });

        fileDropZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            fileDropZone.classList.add('dragover');
        });

        fileDropZone.addEventListener('dragleave', () => {
            fileDropZone.classList.remove('dragover');
        });

        fileDropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            fileDropZone.classList.remove('dragover');
            
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                fileInput.files = files;
                updateFileName(files[0].name);
            }
        });

        fileInput.addEventListener('change', (e) => {
            if (e.target.files.length > 0) {
                updateFileName(e.target.files[0].name);
            }
        });

        function updateFileName(name) {
            fileName.textContent = name;
            selectedFileName.style.display = 'block';
        }

        // Handle Excel import form submission
        document.getElementById('importExcelForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            // Get default department and course values
            const defaultDepartment = document.getElementById('defaultDepartment').value;
            const defaultCourse = document.getElementById('defaultCourse').value;
            
            // Debug: Log the values to console
            console.log('Default Department:', defaultDepartment);
            console.log('Default Course:', defaultCourse);
            
            // Only append if values exist and aren't already in FormData
            if (defaultDepartment && defaultDepartment !== '') {
                formData.set('default_department', defaultDepartment);
            }
            if (defaultCourse && defaultCourse !== '') {
                formData.set('default_course', defaultCourse);
            }
            
            // Debug: Log all FormData entries
            for (let [key, value] of formData.entries()) {
                console.log(key, value);
            }
            
            const importBtn = document.getElementById('importBtn');
            const importProgress = document.getElementById('importProgress');
            const importResults = document.getElementById('importResults');
            
            // Reset previous results
            importResults.style.display = 'none';
            
            // Show progress
            importProgress.style.display = 'block';
            importBtn.disabled = true;
            importBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Importing...';
            
            // Animate progress bar
            const progressBar = importProgress.querySelector('.progress-bar');
            let progress = 0;
            const progressInterval = setInterval(() => {
                progress += 10;
                progressBar.style.width = progress + '%';
                if (progress >= 90) {
                    clearInterval(progressInterval);
                }
            }, 200);

            try {
                const response = await fetch('import_excel_users.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();
                
                // Complete progress
                clearInterval(progressInterval);
                progressBar.style.width = '100%';
                
                setTimeout(() => {
                    importProgress.style.display = 'none';
                    
                    if (result.success) {
                        // Show success results
                        document.getElementById('importSummary').innerHTML = 
                            `<strong>${result.imported_count}</strong> users imported successfully!`;
                        
                        // Show credentials table if available
                        if (result.credentials && result.credentials.length > 0) {
                            displayCredentials(result.credentials);
                        }
                        
                        importResults.style.display = 'block';
                        
                        // Refresh the page after a delay
                        setTimeout(() => {
                            location.reload();
                        }, 5000);
                        
                    } else {
                        // Show error with detailed validation information
                        let errorMessage = result.message;
                        
                        if (result.errors && result.errors.length > 0) {
                            errorMessage += '\n\nDetailed errors:\n';
                            result.errors.forEach(error => {
                                errorMessage += '• ' + error + '\n';
                            });
                            
                            // Also display errors in a more user-friendly way
                            displayValidationErrors(result.errors);
                        }
                        
                        showAlert('danger', errorMessage);
                    }
                }, 1000);

            } catch (error) {
                clearInterval(progressInterval);
                importProgress.style.display = 'none';
                showAlert('danger', 'An error occurred during import: ' + error.message);
            } finally {
                importBtn.disabled = false;
                importBtn.innerHTML = '<i class="fas fa-upload me-2"></i>Import Users';
            }
        });

        function displayCredentials(credentials) {
            const tableBody = document.getElementById('credentialsTableBody');
            const credentialsTable = document.getElementById('credentialsTable');
            
            tableBody.innerHTML = '';
            
            credentials.forEach(cred => {
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${cred.name}</td>
                    <td><code>${cred.username}</code></td>
                    <td><code>${cred.password}</code></td>
                    <td>${cred.email}</td>
                    <td>
                        <button class="btn btn-sm btn-outline-primary" onclick="copyCredential('${cred.username}', '${cred.password}')">
                            <i class="fas fa-copy"></i>
                        </button>
                    </td>
                `;
                tableBody.appendChild(row);
            });
            
            credentialsTable.style.display = 'block';
            
            // Store credentials globally for export
            window.importedCredentials = credentials;
        }

        function copyCredential(username, password) {
            const text = `Username: ${username}\nPassword: ${password}`;
            navigator.clipboard.writeText(text).then(() => {
                showAlert('success', 'Credentials copied to clipboard!');
            });
        }

        function copyAllCredentials() {
            if (!window.importedCredentials) return;
            
            let text = 'Imported User Credentials:\n\n';
            window.importedCredentials.forEach(cred => {
                text += `Name: ${cred.name}\n`;
                text += `Username: ${cred.username}\n`;
                text += `Password: ${cred.password}\n`;
                text += `Email: ${cred.email}\n\n`;
            });
            
            navigator.clipboard.writeText(text).then(() => {
                showAlert('success', 'All credentials copied to clipboard!');
            });
        }

        function exportCredentials() {
            if (!window.importedCredentials) return;
            
            let csvContent = "Name,Username,Password,Email\n";
            window.importedCredentials.forEach(cred => {
                csvContent += `"${cred.name}","${cred.username}","${cred.password}","${cred.email}"\n`;
            });
            
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'imported_user_credentials.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }

        // Helper function to show alerts
        function showAlert(type, message) {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
            alertDiv.innerHTML = `
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            
            // Insert at the top of the main content
            const mainContent = document.querySelector('.main-content');
            mainContent.insertBefore(alertDiv, mainContent.firstChild);
            
            // Auto-dismiss after 5 seconds
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 5000);
        }

        // Function to display validation errors in a user-friendly format
        function displayValidationErrors(errors) {
            const errorContainer = document.getElementById('importResults');
            const summaryElement = document.getElementById('importSummary');
            
            let errorHtml = `
                <div class="alert alert-danger">
                    <h6><i class="fas fa-exclamation-triangle me-2"></i>Import Validation Errors</h6>
                    <p>Please fix the following issues in your CSV file:</p>
                    <ul class="mb-3">
            `;
            
            errors.forEach(error => {
                errorHtml += `<li>${error}</li>`;
            });
            
            errorHtml += `
                    </ul>
                    <div class="mt-3">
                        <h6>Expected CSV Format:</h6>
                        <ul>
                            <li><strong>Column 1:</strong> ID Number (e.g., 202451664)</li>
                            <li><strong>Column 2:</strong> Full Name in "LAST NAME, FIRST NAME" format (e.g., "ALAMAN, ABRAM JOSEPH PACOT")</li>
                            <li><strong>Column 3:</strong> Program with year (e.g., BSMT-2 for 2nd year BSMT)</li>
                        </ul>
                        <p class="mb-0"><strong>Note:</strong> Emails will be auto-generated if not provided. Academic year will be extracted from the program field (e.g., BSMT-2 = 2nd year).</p>
                    </div>
                </div>
            `;
            
            summaryElement.innerHTML = errorHtml;
            errorContainer.style.display = 'block';
        }

        // Show all users by default when page loads and add automatic filtering
        document.addEventListener('DOMContentLoaded', function() {
            // Ensure all rows are visible on page load
            const rows = document.querySelectorAll('#usersTable tbody tr');
            rows.forEach(row => {
                row.style.display = '';
            });
            
            // Hide any existing filter info
            const filterInfo = document.querySelector('.advanced-filter-info');
            if (filterInfo) {
                filterInfo.style.display = 'none';
            }
            
            // Add automatic filtering event listeners
            document.getElementById('filterDepartment').addEventListener('change', applyFilters);
            document.getElementById('filterAcademicYear').addEventListener('change', applyFilters);
            document.getElementById('filterSection').addEventListener('change', applyFilters);
        });

        function showCreationSuccessAnimation(userData) {
            // Remove any existing success toast
            const existingToast = document.querySelector('.creation-success-toast');
            if (existingToast) {
                existingToast.remove();
            }
            
            const toast = document.createElement('div');
            toast.className = 'creation-success-toast';
            
            toast.innerHTML = `
                <div class="card border-0 shadow-lg">
                    <div class="card-body p-4">
                        <div class="success-checkmark">
                            <i class="fas fa-check"></i>
                        </div>
                        <h4 class="text-success mb-3">Done Creating!</h4>
                        <p class="mb-3">User has been successfully created</p>
                        <div class="bg-light p-3 rounded mb-3">
                            <small class="text-muted d-block">Login Credentials:</small>
                            <strong>Username:</strong> ${userData.username}<br>
                            <strong>Password:</strong> ${userData.password}
                        </div>
                        <small class="text-muted">Please save these credentials</small>
                    </div>
                </div>
            `;
            
            document.body.appendChild(toast);
            
            // Auto remove after 3 seconds
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.style.animation = 'creationSuccess 0.3s ease-in reverse';
                    setTimeout(() => {
                        toast.remove();
                    }, 300);
                }
            }, 2700);
        }
    </script>
</body>
</html>