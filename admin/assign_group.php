<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get all unassigned students with department and course infow
$stmt = $conn->prepare("
    SELECT u.*, 
           d.name as department_name,
           c.course_code,
           c.course_name,
           u.academic_year,
           u.section,
           CONCAT(c.course_code, ' - ', c.course_name) as full_course_name
    FROM users u 
    LEFT JOIN group_members gm ON u.id = gm.user_id
    LEFT JOIN departments d ON u.department = d.id
    LEFT JOIN courses c ON u.course_id = c.id
    WHERE u.role = 'student' AND gm.id IS NULL
    ORDER BY d.name, u.academic_year, u.section, c.course_code, u.full_name
");
$stmt->execute();
$unassigned_students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all departments for filter
$stmt = $conn->prepare("SELECT id, name FROM departments ORDER BY name");
$stmt->execute();
$departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all available academic years
$stmt = $conn->prepare("SELECT DISTINCT academic_year FROM users WHERE role = 'student' AND academic_year IS NOT NULL ORDER BY academic_year");
$stmt->execute();
$academic_years = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Get all available sections
$stmt = $conn->prepare("SELECT DISTINCT section FROM users WHERE role = 'student' AND section IS NOT NULL ORDER BY section");
$stmt->execute();
$sections = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Get all available courses
$stmt = $conn->prepare("SELECT DISTINCT c.id, c.course_code, c.course_name FROM courses c INNER JOIN users u ON c.id = u.course_id WHERE u.role = 'student' ORDER BY c.course_code");
$stmt->execute();
$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all available Basic Education tracks
$stmt = $conn->prepare("SELECT DISTINCT basic_ed_course FROM users WHERE role = 'student' AND basic_ed_course IS NOT NULL AND basic_ed_course != '' ORDER BY basic_ed_course");
$stmt->execute();
$basic_ed_tracks = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Get all research groups
$stmt = $conn->prepare("
    SELECT rg.*, COUNT(gm.id) as member_count 
    FROM research_groups rg
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    WHERE rg.status != 'deleted' OR rg.status IS NULL
    GROUP BY rg.id
    ORDER BY rg.group_name
");
$stmt->execute();
$research_groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all available panelists with their current workload
$stmt = $conn->prepare("
    SELECT u.*, 
           COALESCE(COUNT(pa.id), 0) as assignment_count
    FROM users u 
    LEFT JOIN panel_assignments pa ON u.id = pa.panelist_id
    WHERE u.role = 'panelist'
    GROUP BY u.id
    ORDER BY assignment_count ASC, u.full_name
");
$stmt->execute();
$panelists = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle group assignment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_ids = $_POST['student_id'] ?? [];
    $group_id = $_POST['group_id'] ?? null;
    $group_leader = $_POST['group_leader'] ?? null;
    
    if (!empty($student_ids) && $group_id) {
        try {
            $conn->beginTransaction();
            
            // Insert students into group_members table
            $stmt = $conn->prepare("INSERT INTO group_members (group_id, user_id, role) VALUES (?, ?, 'member')");
            
            foreach ($student_ids as $student_id) {
                $stmt->execute([$group_id, $student_id]);
            }
            
            // Handle leader assignment if specified
            if ($group_leader) {
                // Remove leader role from current leader
                $leaderStmt = $conn->prepare("UPDATE group_members SET role = 'member' WHERE group_id = ? AND role = 'leader'");
                $leaderStmt->execute([$group_id]);
                
                // Assign leader role to selected member
                $leaderStmt = $conn->prepare("UPDATE group_members SET role = 'leader' WHERE group_id = ? AND user_id = ?");
                $leaderStmt->execute([$group_id, $group_leader]);
            }
            
            $conn->commit();
            $_SESSION['success'] = "Students assigned successfully!" . ($group_leader ? " Group leader updated." : "");
            
        } catch (Exception $e) {
            $conn->rollBack();
            $_SESSION['error'] = "Error assigning students: " . $e->getMessage();
        }
        
        header("Location: assign_group.php");
        exit;
    } else {
        $_SESSION['error'] = "Please select students and a research group.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Groups - Research Repository</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            /* Blue, White, Yellow Color Palette - Matching Dashboard */
            --primary-blue: #0056b3;
            --light-blue: #3b82f6;
            --dark-blue: #1e3a8a;
            --navy-blue: #1e293b;
            --gold:rgb(240, 236, 3);
            --dark-gold:rgb(240, 236, 3);
            --light-gold:rgb(255, 255, 255);
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-gray: #64748b;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #0ea5e9;
            
            /* Enhanced Shadows */
            --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.1);
            --shadow-md: 0 4px 6px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 8px 25px rgba(0, 0, 0, 0.15);
            --shadow-xl: 0 20px 40px rgba(0, 0, 0, 0.1);
            
            /* Border Radius */
            --border-radius: 12px;
            --border-radius-lg: 16px;
            
            /* Transitions */
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--light-gray);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* Enhanced Animations */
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

        @keyframes slideInLeft {
            from {
                opacity: 0;
                transform: translateX(-30px);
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

        @keyframes shimmer {
            0% {
                background-position: -200px 0;
            }
            100% {
                background-position: calc(200px + 100%) 0;
            }
        }

        /* Back Button - Matching Dashboard Style */
        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: var(--primary-blue);
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: var(--white);
            border-radius: 8px;
            border: none;
            box-shadow: 0 4px 15px #0a2da3;
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--white);
            background: var(--primary-blue);
        }

        .back-button i {
            color: #0056b3;
            transition: var(--transition);
        }

        .back-button:hover i {
            transform: translateX(-3px);
            color: #ffffff;
        }

        /* Main Container */
        .container-fluid {
            padding: 2rem;
            margin-top: 2rem;
            animation: fadeInUp 0.8s ease-out;
        }

        /* Page Header - Matching Dashboard Style */
        .page-header {
            background: var(--white);
            padding: 2rem;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-sm);
            margin-bottom: 2rem;
            border-left: 4px solid var(--gold);
            animation: fadeInUp 0.8s ease-out 0.1s both;
        }

        .page-header h2 {
            color: var(--primary-blue);
            margin: 0;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .page-header h2 i {
            color: var(--gold);
            font-size: 1.5rem;
        }

        .page-header p {
            color: var(--text-gray);
            margin: 0.5rem 0 0 0;
            font-weight: 500;
        }

        /* Card Styling - Matching Dashboard */
        .card {
            border: none;
            box-shadow: var(--shadow-md);
            background: var(--white);
            border-radius: var(--border-radius);
            overflow: hidden;
            position: relative;
            animation: fadeInUp 0.8s ease-out 0.2s both;
            transition: var(--transition);
        }

        .card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
            color: var(--white);
            padding: 1.5rem 2rem;
            border-bottom: 3px solid var(--gold);
            position: relative;
            overflow: hidden;
        }

        .card-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(251, 191, 36, 0.1), transparent);
            transition: var(--transition);
        }

        .card-header:hover::before {
            left: 100%;
        }

        .card-header h4 {
            font-weight: 700;
            font-size: 1.3rem;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .card-header h4 i {
            color: var(--gold);
            font-size: 1.2rem;
        }

        .card-body {
            padding: 2rem;
            background: var(--white);
        }

        /* Form Styling */
        .form-label {
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 0.75rem;
            font-size: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-label i {
            color: var(--gold);
            font-size: 0.9rem;
        }

        .form-control, .form-select {
            border: 2px solid var(--border-gray);
            border-radius: var(--border-radius);
            padding: 0.875rem 1.25rem;
            transition: var(--transition);
            color: var(--text-dark);
            background-color: var(--white);
            font-weight: 500;
            box-shadow: var(--shadow-sm);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 4px rgba(0, 86, 179, 0.1);
            background-color: var(--white);
            outline: none;
            transform: translateY(-2px);
        }

        .form-select option {
            padding: 1rem;
            color: var(--text-dark);
            background-color: var(--white);
        }

        .form-select option:hover {
            background-color: var(--light-gold);
        }

        /* Group Members Section */
        #groupMembers {
            background: linear-gradient(135deg, var(--light-gold) 0%, var(--white) 100%);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            border: 2px solid var(--gold);
            box-shadow: var(--shadow-md);
            animation: fadeInUp 0.6s ease-out;
        }

        #groupMembers h6 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        #groupMembers h6 i {
            color: var(--gold);
        }

        .list-group-item {
            border: 1px solid var(--border-gray);
            margin-bottom: 0.75rem;
            border-radius: var(--border-radius) !important;
            transition: var(--transition);
            padding: 1rem 1.25rem;
            background: var(--white);
            box-shadow: var(--shadow-sm);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 500;
        }

        .list-group-item:hover {
            background: var(--light-gold);
            transform: translateX(5px);
            box-shadow: var(--shadow-md);
            border-color: var(--gold);
        }

        .list-group-item i {
            color: var(--primary-blue);
            font-size: 1rem;
        }

        /* Button Styling - Matching Dashboard */
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
            border: none;
            padding: 1rem 2rem;
            border-radius: var(--border-radius);
            transition: var(--transition);
            color: var(--white);
            font-weight: 600;
            font-size: 1rem;
            box-shadow: var(--shadow-md);
            position: relative;
            overflow: hidden;
            border-left: 4px solid var(--gold);
        }

        .btn-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: rgba(251, 191, 36, 0.2);
            transition: var(--transition);
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
            color: var(--white);
        }

        .btn-primary:hover::before {
            left: 100%;
        }

        .btn-primary i {
            color: var(--gold);
            margin-right: 0.5rem;
        }

        /* Alert Styling - Matching Dashboard */
        .alert {
            border: none;
            border-radius: var(--border-radius);
            padding: 1.25rem 1.5rem;
            margin-bottom: 1.5rem;
            font-weight: 500;
            box-shadow: var(--shadow-sm);
            animation: fadeInUp 0.6s ease-out;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .alert-success {
            background: linear-gradient(135deg, var(--light-gold) 0%, var(--white) 100%);
            border-left: 4px solid var(--success);
            color: var(--text-dark);
        }

        .alert-success i {
            color: var(--success);
        }

        .alert-danger {
            background: linear-gradient(135deg, #fef2f2 0%, var(--white) 100%);
            border-left: 4px solid var(--danger);
            color: #991b1b;
        }

        .alert-danger i {
            color: var(--danger);
        }

        /* Helper Text */
        .text-muted {
            color: var(--text-gray) !important;
            font-weight: 500;
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .text-muted i {
            color: var(--gold);
        }

        /* Enhanced Responsive Design */
        @media (max-width: 768px) {
            .container-fluid {
                padding: 1rem;
            }
            
            .page-header {
                padding: 1.5rem;
            }
            
            .card-header {
                padding: 1.25rem 1.5rem;
            }
            
            .card-body {
                padding: 1.5rem;
            }
            
            .back-button {
                top: 1rem;
                left: 1rem;
                padding: 0.75rem 1.25rem;
                font-size: 0.9rem;
            }
            
            .btn-primary {
                width: 100%;
                padding: 1rem;
            }
        }

        /* Loading Animation */
        .loading {
            position: relative;
        }

        .loading::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(251, 191, 36, 0.4), transparent);
            animation: shimmer 1.5s infinite;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--light-gray);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb {
            background: linear-gradient(180deg, var(--gold) 0%, var(--dark-gold) 100%);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(180deg, var(--dark-gold) 0%, #b45309 100%);
        }

        /* Enhanced Focus States for Accessibility */
        .form-select:focus,
        .btn-primary:focus,
        .form-control:focus {
            outline: 2px solid var(--primary-blue);
            outline-offset: 2px;
        }

        /* Smooth Scroll */
        html {
            scroll-behavior: smooth;
        }

        /* Recently Unassigned Students Alert */
        .recently-unassigned-alert {
            background: linear-gradient(135deg, #e0f2fe 0%, var(--white) 100%);
            border-left: 4px solid var(--info);
            color: var(--text-dark);
            border-radius: var(--border-radius);
            animation: fadeInUp 0.6s ease-out;
        }

        .recently-unassigned-alert i {
            color: var(--info);
        }

        .recently-unassigned-alert ul {
            list-style-type: none;
            padding-left: 0;
        }

        .recently-unassigned-alert li {
            padding: 0.25rem 0;
            border-bottom: 1px solid rgba(14, 165, 233, 0.1);
        }

        .recently-unassigned-alert li:last-child {
            border-bottom: none;
        }

        /* Highlight recently unassigned students */
        .student-item.recently-unassigned {
            background: linear-gradient(135deg, #fef3c7 0%, #fbbf24 20%, #fef3c7 100%);
            border: 2px solid var(--gold);
            box-shadow: 0 0 15px rgba(251, 191, 36, 0.3);
            animation: pulse 2s infinite;
            position: relative;
        }

        .student-item.recently-unassigned::before {
            content: "Recently Unassigned";
            position: absolute;
            top: -8px;
            right: 8px;
            background: var(--gold);
            color: var(--white);
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            z-index: 10;
        }

        .student-item.recently-unassigned .student-name {
            font-weight: 700;
            color: var(--dark-gold);
        }

        #leaderSelection {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
        }
        
        #leaderSelection .form-label {
            color: #495057;
            font-weight: 600;
        }
        
        .fa-crown {
            color: #ffc107;
        }
        
        .list-group-item .fa-crown {
            color: #ffc107;
        }

        .enhanced-select {
            max-height: 300px;
            overflow-y: auto;
            border: 2px solid var(--border-gray);
            border-radius: var(--border-radius);
            background: var(--white);
        }
        .enhanced-select option { display: none; }
        .custom-option {
            padding: 0.75rem 1rem;
            cursor: pointer;
            border-bottom: 1px solid var(--border-gray);
            transition: var(--transition);
        }
        .custom-option:hover { background-color: var(--light-gold); }
        .custom-option.selected {
            background: linear-gradient(135deg, var(--light-blue), var(--primary-blue));
            color: white;
        }
        .custom-option:last-child { border-bottom: none; }
        .student-name { font-weight: 600; color: var(--text-dark); margin-bottom: 0.25rem; }
        .student-details {
            font-size: 0.875rem; color: var(--text-gray);
            display: flex; align-items: center; gap: 1rem;
        }
        .department-badge {
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
            color: white; padding: 0.25rem 0.5rem;
            border-radius: 0.375rem; font-size: 0.75rem; font-weight: 500;
        }
        .course-badge {
            background: linear-gradient(135deg, var(--gold), var(--dark-gold));
            color: white; padding: 0.25rem 0.5rem;
            border-radius: 0.375rem; font-size: 0.75rem; font-weight: 500;
        }
        .filter-section {
            background: var(--white);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: var(--shadow-sm);
            border-left: 4px solid var(--gold);
        }
        .filter-section h6 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .filter-section h6 i { color: var(--gold); }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i> Back to Dashboard
    </a>

    <div class="container-fluid">
        <!-- Page Header -->
        <div class="page-header">
            <h2>
                <i class="fas fa-users-cog"></i>
                Assign Students to Research Groups
            </h2>
            <p>Manage student assignments and automatically assign panelists based on workload distribution</p>
        </div>

        <div class="row justify-content-center">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h4>
                            <i class="fas fa-user-plus"></i>
                            Group Assignment Form
                        </h4>
                    </div>
                    <div class="card-body">
                        <?php if (isset($_SESSION['success'])): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle"></i>
                                <?php 
                                echo $_SESSION['success'];
                                unset($_SESSION['success']);
                                ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($_SESSION['error'])): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle"></i>
                                <?php 
                                echo $_SESSION['error'];
                                unset($_SESSION['error']);
                                ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Recently Unassigned Students Alert -->
                        <?php if (isset($_SESSION['recently_unassigned'])): ?>
                            <?php 
                            $recently_unassigned = $_SESSION['recently_unassigned'];
                            // Only show if the deletion happened within the last 5 minutes
                            if ((time() - $recently_unassigned['timestamp']) < 300): 
                            ?>
                                <div class="alert alert-info recently-unassigned-alert" style="display: none;">
                                    <i class="fas fa-info-circle"></i>
                                    <strong>Recently Unassigned Students:</strong>
                                    The research group "<?php echo htmlspecialchars($recently_unassigned['group_name']); ?>" was deleted.
                                    The following <?php echo count($recently_unassigned['member_names']); ?> student(s) are now available for reassignment:
                                    <ul class="mt-2 mb-0">
                                        <?php foreach ($recently_unassigned['member_names'] as $name): ?>
                                            <li><?php echo htmlspecialchars($name); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <small class="text-muted d-block mt-2">
                                        <i class="fas fa-lightbulb"></i>
                                        These students are highlighted below for easy identification.
                                    </small>
                                </div>
                            <?php 
                            
                            endif;
                            // Clean up the session variable after 5 minutes
                            if ((time() - $recently_unassigned['timestamp']) >= 300) {
                                unset($_SESSION['recently_unassigned']);
                            }
                            ?>
                        <?php endif; ?>
                        
                        <!-- Enhanced Filter Section -->
                        <div class="filter-section mb-4">
                            <h6>
                                <i class="fas fa-filter"></i>
                                Filter Students
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label">
                                        <i class="fas fa-building"></i>
                                        Department
                                    </label>
                                    <select class="form-select" id="filterDepartment" onchange="filterStudents()">
                                        <option value="">All Departments</option>
                                        <?php foreach ($departments as $dept): ?>
                                            <option value="<?php echo $dept['id']; ?>">
                                                <?php echo htmlspecialchars($dept['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">
                                        <i class="fas fa-calendar-alt"></i>
                                        Academic Year
                                    </label>
                                    <select class="form-select" id="filterYear" onchange="filterStudents()">
                                        <option value="">All Years</option>
                                        <?php foreach ($academic_years as $year): ?>
                                            <option value="<?php echo htmlspecialchars($year); ?>">
                                                <?php 
                                                // Convert numeric year to ordinal format
                                                switch($year) {
                                                    case '1': echo '1st Year'; break;
                                                    case '2': echo '2nd Year'; break;
                                                    case '3': echo '3rd Year'; break;
                                                    case '4': echo '4th Year'; break;
                                                    default: echo htmlspecialchars($year) . ' Year';
                                                }
                                                ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">
                                        <i class="fas fa-layer-group"></i>
                                        Section
                                    </label>
                                    <select class="form-select" id="filterSection" onchange="filterStudents()">
                                        <option value="">All Sections</option>
                                        <?php foreach ($sections as $section): ?>
                                            <option value="<?php echo htmlspecialchars($section); ?>">
                                                <?php echo htmlspecialchars($section); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">
                                        <i class="fas fa-graduation-cap"></i>
                                        <span id="courseFilterLabel">Course</span>
                                    </label>
                                    <select class="form-select" id="filterCourse" onchange="filterStudents()">
                                        <option value="">All Courses</option>
                                        <?php foreach ($courses as $course): ?>
                                            <option value="<?php echo $course['id']; ?>">
                                                <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <!-- Basic Education Track Filter (hidden by default) -->
                                    <select class="form-select" id="filterTrack" onchange="filterStudents()" style="display: none;">
                                        <option value="">All Tracks</option>
                                        <?php foreach ($basic_ed_tracks as $track): ?>
                                            <option value="<?php echo htmlspecialchars($track); ?>">
                                                <?php echo htmlspecialchars($track); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">
                                        <i class="fas fa-search"></i>
                                        Search Students
                                    </label>
                                    <input type="text" id="studentSearch" class="form-control" placeholder="Search by name, department, or course...">
                                </div>
                            </div>
                            <div class="row mt-3">
                                <div class="col-md-12">
                                    <label class="form-label">
                                        <i class="fas fa-info-circle"></i>
                                        Student Count
                                    </label>
                                    <div class="form-control-plaintext">
                                        <span id="studentCount"><?php echo count($unassigned_students); ?></span> unassigned students
                                    </div>
                                </div>
                            </div>
                        </div>

                        <form method="POST" class="row g-4">
                            <div class="col-md-6">
                                <label class="form-label">
                                    <i class="fas fa-user-graduate"></i>
                                    Select Students
                                </label>
                                <div class="enhanced-select" id="studentSelectContainer">
                                    <select name="student_id[]" class="form-select d-none" multiple required id="studentSelect">
                                        <?php foreach ($unassigned_students as $student): ?>
                                            <option value="<?php echo $student['id']; ?>"
                                                    data-department="<?php echo $student['department']; ?>"
                                                    data-department-name="<?php echo htmlspecialchars($student['department_name'] ?? 'No Department'); ?>"
                                                    data-course="<?php echo htmlspecialchars($student['full_course_name'] ?? 'No Course'); ?>"
                                                    data-course-id="<?php echo $student['course_id']; ?>"
                                                    data-basic-ed-track="<?php echo htmlspecialchars($student['basic_ed_course'] ?? ''); ?>"
                                                    data-academic-year="<?php echo htmlspecialchars($student['academic_year'] ?? ''); ?>"
                                                    data-section="<?php echo htmlspecialchars($student['section'] ?? ''); ?>"
                                                    data-search="<?php echo htmlspecialchars(strtolower($student['full_name'] . ' ' . ($student['department_name'] ?? '') . ' ' . ($student['course_code'] ?? '') . ' ' . ($student['course_name'] ?? '') . ' ' . ($student['basic_ed_course'] ?? ''))); ?>">
                                                <?php echo htmlspecialchars($student['full_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <!-- Custom Student List -->
                                    <div id="customStudentList">
                                        <?php foreach ($unassigned_students as $student): ?>
                                            <?php 
                                            // Check if this student was recently unassigned
                                            $isRecentlyUnassigned = false;
                                            if (isset($_SESSION['recently_unassigned'])) {
                                                $recently_unassigned = $_SESSION['recently_unassigned'];
                                                if ((time() - $recently_unassigned['timestamp']) < 300) {
                                                    if (isset($recently_unassigned['member_ids']) && in_array($student['id'], $recently_unassigned['member_ids'])) {
                                                        $isRecentlyUnassigned = true;
                                                    } elseif (isset($recently_unassigned['member_names'])) {
                                                        foreach ($recently_unassigned['member_names'] as $name) {
                                                            if (trim($name) === trim($student['full_name'])) {
                                                                $isRecentlyUnassigned = true;
                                                                break;
                                                            }
                                                        }
                                                    }
                                                }
                                            }
                                            ?>
                                            <div class="custom-option student-item" 
                                                 data-value="<?php echo $student['id']; ?>"
                                                 data-department="<?php echo $student['department']; ?>"
                                                 data-department-name="<?php echo htmlspecialchars($student['department_name'] ?? 'No Department'); ?>"
                                                 data-course="<?php echo htmlspecialchars($student['full_course_name'] ?? 'No Course'); ?>"
                                                 data-course-id="<?php echo $student['course_id']; ?>"
                                                 data-basic-ed-track="<?php echo htmlspecialchars($student['basic_ed_course'] ?? ''); ?>"
                                                 data-academic-year="<?php echo htmlspecialchars($student['academic_year'] ?? ''); ?>"
                                                 data-section="<?php echo htmlspecialchars($student['section'] ?? ''); ?>"
                                                 data-search="<?php echo htmlspecialchars(strtolower($student['full_name'] . ' ' . ($student['department_name'] ?? '') . ' ' . ($student['course_code'] ?? '') . ' ' . ($student['course_name'] ?? '') . ' ' . ($student['basic_ed_course'] ?? ''))); ?>">
                                                <div class="student-name">
                                                    <?php echo htmlspecialchars(strtoupper($student['full_name'])); ?>
                                                </div>
                                                <div class="student-details">
                                                    <?php if ($student['department_name']): ?>
                                                        <span class="department-badge">
                                                            <i class="fas fa-building"></i>
                                                            <?php echo htmlspecialchars($student['department_name']); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if ($student['full_course_name']): ?>
                                                        <span class="course-badge">
                                                            <i class="fas fa-graduation-cap"></i>
                                                            <?php echo htmlspecialchars($student['full_course_name']); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if ($student['academic_year']): ?>
                                                        <span class="badge bg-secondary">
                                                            <i class="fas fa-calendar-alt"></i>
                                                            <?php echo htmlspecialchars($student['academic_year']); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if ($student['section']): ?>
                                                        <span class="badge bg-info">
                                                            <i class="fas fa-layer-group"></i>
                                                            Section <?php echo htmlspecialchars($student['section']); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <small class="text-muted">
                                    <i class="fas fa-info-circle"></i>
                                    Click to select multiple students. Selected students will be highlighted.
                                </small>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">
                                    <i class="fas fa-users"></i>
                                    Select Research Group
                                </label>
                                <select name="group_id" class="form-select mb-3" required id="groupSelect">
                                    <option value="">Choose research group...</option>
                                    <?php foreach ($research_groups as $group): ?>
                                        <option value="<?php echo $group['id']; ?>">
                                            <?php echo htmlspecialchars($group['group_name']); ?> 
                                            (<?php echo $group['member_count']; ?> members)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                
                                <div id="groupMembers" class="mt-3" style="display: none;">
                                    <h6>
                                        <i class="fas fa-users"></i>
                                        Current Group Members
                                    </h6>
                                    <div id="membersList" class="list-group">
                                        <!-- Members will be loaded here -->
                                    </div>
                                </div>
                                
                                <!-- Add SELECT LEADER dropdown -->
                                <div id="leaderSelection" class="mt-3" style="display: none;">
                                    <label class="form-label">
                                        <i class="fas fa-crown"></i>
                                        Select Leader
                                    </label>
                                    <select name="group_leader" class="form-select" id="leaderSelect">
                                        <option value="">Choose group leader...</option>
                                        <!-- Leader options will be populated here -->
                                    </select>
                                    <small class="text-muted">
                                        <i class="fas fa-info-circle"></i>
                                        Only the selected leader will be able to upload documents for this group.
                                    </small>
                                </div>
                                
                                <small class="text-muted">
                                    <i class="fas fa-user-tie"></i>
                                    Panelists will be automatically assigned based on current workload
                                </small>
                            </div>
                            
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-user-plus"></i>
                                    Assign Students to Group
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        // Highlight recently unassigned students
        function highlightRecentlyUnassigned() {
            <?php if (isset($_SESSION['recently_unassigned'])): ?>
                <?php 
                $recently_unassigned = $_SESSION['recently_unassigned'];
                if ((time() - $recently_unassigned['timestamp']) < 300): 
                ?>
                    const recentlyUnassignedIds = <?php echo json_encode($recently_unassigned['member_ids']); ?>;
                    
                    recentlyUnassignedIds.forEach(function(userId) {
                        const studentItem = document.querySelector(`.student-item[data-value="${userId}"]`);
                        if (studentItem) {
                            studentItem.classList.add('recently-unassigned');
                        }
                    });
                <?php endif; ?>
            <?php endif; ?>
        }

        // Call the highlight function when the page loads
        document.addEventListener('DOMContentLoaded', function() {
            highlightRecentlyUnassigned();
        });

    $(document).ready(function() {
        let selectedStudents = [];
        // Custom student selection
        $('.student-item').on('click', function() {
            const studentId = $(this).data('value');
            if ($(this).hasClass('selected')) {
                $(this).removeClass('selected');
                selectedStudents = selectedStudents.filter(id => id !== studentId);
                $(`#studentSelect option[value="${studentId}"]`).prop('selected', false);
            } else {
                $(this).addClass('selected');
                selectedStudents.push(studentId);
                $(`#studentSelect option[value="${studentId}"]`).prop('selected', true);
            }
            updateSelectionCount();
        });
        // Search with debouncing
        let searchTimeout;
        $('#studentSearch').on('keyup', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                filterStudents();
            }, 300);
        });
        // Enhanced filtering function
        window.filterStudents = function() {
            const selectedDept = $('#filterDepartment').val();
            const selectedYear = $('#filterYear').val();
            const selectedSection = $('#filterSection').val();
            const selectedCourse = $('#filterCourse').val();
            const selectedTrack = $('#filterTrack').val();
            const searchTerm = $('#studentSearch').val().toLowerCase();
            
            let visibleCount = 0;
            $('.student-item').each(function() {
                const $item = $(this);
                const deptMatch = !selectedDept || $item.data('department') == selectedDept;
                const yearMatch = !selectedYear || $item.data('academic-year') == selectedYear;
                const sectionMatch = !selectedSection || $item.data('section') == selectedSection;
                
                // Handle course vs track filtering
                let courseMatch = true;
                const basicEdTrack = $item.data('basic-ed-track');
                if (basicEdTrack) {
                    // This is a Basic Education student - check track filter
                    courseMatch = !selectedTrack || basicEdTrack == selectedTrack;
                } else {
                    // This is a regular student - check course filter
                    courseMatch = !selectedCourse || $item.data('course-id') == selectedCourse;
                }
                
                const searchMatch = !searchTerm || $item.data('search').includes(searchTerm);
                
                if (deptMatch && yearMatch && sectionMatch && courseMatch && searchMatch) {
                    $item.show();
                    visibleCount++;
                } else {
                    $item.hide();
                }
            });
            updateStudentCount(visibleCount);
        };
        
        // Department filter change handler
        $('#filterDepartment').on('change', function() {
            const selectedDeptId = $(this).val();
            const selectedDeptName = $(this).find('option:selected').text();
            const $courseFilter = $('#filterCourse');
            const $trackFilter = $('#filterTrack');
            const $courseLabel = $('#courseFilterLabel');
            
            // Check if Basic Education department is selected
            if (selectedDeptName.includes('Basic Education') || selectedDeptName.includes('Basic Ed')) {
                // Show track filter, hide course filter
                $courseFilter.hide().val('');
                $trackFilter.show();
                $courseLabel.text('Track');
            } else {
                // Show course filter, hide track filter
                $trackFilter.hide().val('');
                $courseFilter.show();
                $courseLabel.text('Course');
            }
            
            filterStudents();
        });
        
        // Department filter (keep for backward compatibility)
        $('#departmentFilter').on('change', function() {
            filterStudents();
        });
        function updateSelectionCount() {
            const count = selectedStudents.length;
            const label = $('.col-md-6:first-child .form-label');
            if (count > 0) {
                label.html('<i class="fas fa-user-graduate"></i>Select Students (' + count + ' selected)');
            } else {
                label.html('<i class="fas fa-user-graduate"></i>Select Students');
            }
        }
        function updateStudentCount(count) {
            $('#studentCount').text(count);
        }
        // Enhanced form submission
        $('form').on('submit', function(e) {
            if (selectedStudents.length === 0) {
                e.preventDefault();
                alert('Please select at least one student.');
                return false;
            }
            const $submitBtn = $('.btn-primary');
            $submitBtn.prop('disabled', true)
                     .html('<i class="fas fa-spinner fa-spin me-2"></i>Assigning...');
        });
        
        // Enhanced group selection with loading animation
        $('#groupSelect').on('change', function() {
            const groupId = $(this).val();
            const $groupMembers = $('#groupMembers');
            const $membersList = $('#membersList');
            const $leaderSelection = $('#leaderSelection');
            const $leaderSelect = $('#leaderSelect');
            
            if (groupId) {
                // Show loading state
                $membersList.html('<div class="list-group-item loading"><i class="fas fa-spinner fa-spin me-2"></i>Loading members...</div>');
                $groupMembers.show();
                $leaderSelection.hide();
                
                $.ajax({
                    url: 'get_group.php',
                    method: 'GET',
                    data: { id: groupId },
                    timeout: 10000,
                    success: function(response) {
                        try {
                            const data = JSON.parse(response);
                            if (data.success && data.members && data.members.length > 0) {
                                $membersList.empty();
                                $leaderSelect.empty().append('<option value="">Choose group leader...</option>');
                                
                                let hasLeader = false;
                                data.members.forEach(function(member, index) {
                                    setTimeout(() => {
                                        const roleIcon = member.role === 'leader' ? '<i class="fas fa-crown text-warning me-2"></i>' : '<i class="fas fa-user me-2"></i>';
                                        const roleText = member.role === 'leader' ? ' (Current Leader)' : '';
                                        
                                        $membersList.append(
                                            '<div class="list-group-item" style="animation-delay: ' + (index * 0.1) + 's">' +
                                                roleIcon +
                                                '<span>' + member.full_name + roleText + '</span>' +
                                            '</div>'
                                        );
                                        
                                        // Add to leader dropdown
                                        const selected = member.role === 'leader' ? 'selected' : '';
                                        $leaderSelect.append(
                                            '<option value="' + member.id + '" ' + selected + '>' + 
                                                member.full_name + roleText + 
                                            '</option>'
                                        );
                                        
                                        if (member.role === 'leader') {
                                            hasLeader = true;
                                        }
                                    }, index * 100);
                                });
                                
                                // Show leader selection
                                setTimeout(() => {
                                    $leaderSelection.show();
                                    if (!hasLeader) {
                                        $leaderSelect.prepend('<option value="" selected>Choose group leader...</option>');
                                    }
                                }, data.members.length * 100 + 200);
                                
                            } else {
                                $membersList.html(
                                    '<div class="list-group-item">' +
                                        '<i class="fas fa-info-circle"></i>' +
                                        '<span>No members in this group yet</span>' +
                                    '</div>'
                                );
                                $leaderSelection.hide();
                            }
                        } catch (e) {
                            $membersList.html(
                                '<div class="list-group-item text-danger">' +
                                    '<i class="fas fa-exclamation-triangle"></i>' +
                                    '<span>Error parsing response</span>' +
                                '</div>'
                            );
                            $leaderSelection.hide();
                        }
                    },
                    error: function(xhr, status, error) {
                        let errorMessage = 'Error loading members';
                        if (status === 'timeout') {
                            errorMessage = 'Request timed out';
                        } else if (xhr.status === 404) {
                            errorMessage = 'Group data not found';
                        }
                        
                        $membersList.html(
                            '<div class="list-group-item text-danger">' +
                                '<i class="fas fa-exclamation-triangle"></i>' +
                                '<span>' + errorMessage + '</span>' +
                            '</div>'
                        );
                        $leaderSelection.hide();
                    }
                });
            } else {
                $groupMembers.hide();
                $leaderSelection.hide();
            }
        });
        
        // Update leader selection when new students are selected
        function updateLeaderOptions() {
            const $leaderSelect = $('#leaderSelect');
            const currentGroupId = $('#groupSelect').val();
            
            if (currentGroupId && selectedStudents.length > 0) {
                // Add newly selected students to leader dropdown
                selectedStudents.forEach(function(studentId) {
                    const studentOption = $(`#studentSelect option[value="${studentId}"]`);
                    const studentName = studentOption.text();
                    
                    // Check if this student is not already in the leader dropdown
                    if ($leaderSelect.find(`option[value="${studentId}"]`).length === 0) {
                        $leaderSelect.append(`<option value="${studentId}">${studentName} (New Member)</option>`);
                    }
                });
                
                // Show leader selection if it was hidden
                $('#leaderSelection').show();
            }
        }
        
        // Override the student selection to update leader options
        const originalStudentClick = $('.student-item').off('click');
        $('.student-item').on('click', function() {
            const studentId = $(this).data('value');
            if ($(this).hasClass('selected')) {
                $(this).removeClass('selected');
                selectedStudents = selectedStudents.filter(id => id !== studentId);
                $(`#studentSelect option[value="${studentId}"]`).prop('selected', false);
                // Remove from leader dropdown if it was a new member
                $(`#leaderSelect option[value="${studentId}"]`).filter(':contains("New Member")').remove();
            } else {
                $(this).addClass('selected');
                selectedStudents.push(studentId);
                $(`#studentSelect option[value="${studentId}"]`).prop('selected', true);
            }
            updateSelectionCount();
            updateLeaderOptions();
        });
    });
    </script>
</body>
</html>
