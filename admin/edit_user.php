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

// Get user ID from URL parameter
$user_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($user_id === 0) {
    header("Location: manage_users.php");
    exit;
}

// Fetch user data
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header("Location: manage_users.php");
    exit;
}

// Fetch departments and courses for dropdown
$dept_stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

$courses_stmt = $conn->query("SELECT c.*, d.name as department_name FROM courses c JOIN departments d ON c.department_id = d.id ORDER BY d.name, c.course_name");
$all_courses = $courses_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $username = trim($_POST['username']);
        $email = trim($_POST['email']);
        $full_name = strtoupper(trim($_POST['full_name'])); // Convert to uppercase
        $role = $_POST['role'];
        $phone = trim($_POST['phone']);
        $orcid = isset($_POST['orcid']) ? trim($_POST['orcid']) : null;
        
        // Validate required fields
        if (empty($username) || empty($full_name) || empty($role)) {
            throw new Exception('Please fill in all required fields');
        }
        
        // Check if username or email already exists (excluding current user)
        // Only check email if it's provided
        $check_conditions = ["username = ?"];
        $check_params = [$username];
        
        if (!empty($email)) {
            $check_conditions[] = "email = ?";
            $check_params[] = $email;
        }
        
        $check_params[] = $user_id;
        $check_stmt = $conn->prepare("SELECT id FROM users WHERE (" . implode(" OR ", $check_conditions) . ") AND id != ?");
        $check_stmt->execute($check_params);
        if ($check_stmt->fetch()) {
            if (!empty($email)) {
                throw new Exception('Username or email already exists');
            } else {
                throw new Exception('Username already exists');
            }
        }
        
        // Update user basic information including ORCID
        $update_stmt = $conn->prepare("UPDATE users SET username = ?, email = ?, full_name = ?, role = ?, phone = ?, orcid = ? WHERE id = ?");
        $update_stmt->execute([$username, $email, $full_name, $role, $phone, $orcid, $user_id]);
        
        // Handle role-specific fields
        if ($role === 'student') {
            $department = isset($_POST['department']) ? intval($_POST['department']) : null;
            $course = isset($_POST['course']) ? intval($_POST['course']) : null;
            $academic_year = isset($_POST['academic_year']) ? trim($_POST['academic_year']) : null;
            $section = isset($_POST['section']) ? trim($_POST['section']) : null;
            
            if ($department) {
                $dept_update_stmt = $conn->prepare("UPDATE users SET department = ?, course_id = ?, academic_year = ?, section = ? WHERE id = ?");
                $dept_update_stmt->execute([$department, $course, $academic_year, $section, $user_id]);
            }
        } elseif ($role === 'panelist') {
            $position = trim($_POST['position']);
            if (!empty($position)) {
                $pos_update_stmt = $conn->prepare("UPDATE users SET position = ? WHERE id = ?");
                $pos_update_stmt->execute([$position, $user_id]);
            }
        } elseif ($role === 'coordinator') {
            $coordinator_course = isset($_POST['coordinator_course']) ? intval($_POST['coordinator_course']) : null;
            if ($coordinator_course) {
                $coord_update_stmt = $conn->prepare("UPDATE users SET coordinator_course = ? WHERE id = ?");
                $coord_update_stmt->execute([$coordinator_course, $user_id]);
            }
        } elseif ($role === 'dean') {
            // Handle DEAN role - only department assignment needed
            $department = isset($_POST['department']) ? intval($_POST['department']) : null;
            if ($department) {
                $dean_update_stmt = $conn->prepare("UPDATE users SET department = ? WHERE id = ?");
                $dean_update_stmt->execute([$department, $user_id]);
            }
        }
        
        // Update password if provided
        if (!empty($_POST['password'])) {
            $password = $_POST['password'];
            $pwd_update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $pwd_update_stmt->execute([$password, $user_id]);
        }
        
        $success_message = "User updated successfully!";
        
        // Refresh user data
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
    } catch (Exception $e) {
        $error_message = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User - WBRS Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --light-blue: #3b82f6;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --border-color: #e2e8f0;
            --shadow-color: rgba(30, 58, 138, 0.1);
        }
        
        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding: 20px;
        }
        
        .main-content {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .page-header {
            background: var(--pure-white);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 8px 30px var(--shadow-color);
            border: 3px solid var(--accent-yellow);
            position: relative;
            overflow: hidden;
        }
        
        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--light-blue), var(--accent-yellow), var(--primary-blue));
        }
        
        .page-header h1 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .page-header p {
            color: var(--light-blue);
            font-weight: 500;
        }
        
        .btn-back {
            background: var(--light-blue);
            border: none;
            color: white;
            border-radius: 12px;
            padding: 12px 24px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        
        .btn-back:hover {
            background: var(--primary-blue);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(30, 58, 138, 0.3);
        }
        
        .form-container {
            background: var(--pure-white);
            border-radius: 20px;
            padding: 2.5rem;
            box-shadow: 0 10px 40px var(--shadow-color);
            border: 2px solid var(--accent-yellow);
            position: relative;
            overflow: hidden;
        }
        
        .form-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--accent-yellow), var(--light-blue));
        }
        
        .form-label {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        
        .form-label i {
            color: var(--accent-yellow);
            margin-right: 0.5rem;
        }
        
        .form-control, .form-select {
            border: 2px solid var(--border-color);
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 14px;
            transition: all 0.3s ease;
            background-color: var(--light-gray);
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--light-blue);
            box-shadow: 0 0 0 0.2rem rgba(59, 130, 246, 0.25);
            background-color: var(--pure-white);
        }
        
        .form-control:hover, .form-select:hover {
            border-color: var(--accent-yellow);
            background-color: var(--pure-white);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
            border: none;
            border-radius: 12px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(30, 58, 138, 0.3);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(30, 58, 138, 0.4);
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
        }
        
        .btn-secondary {
            background: var(--light-gray);
            border: 2px solid var(--border-color);
            color: var(--primary-blue);
            border-radius: 12px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-secondary:hover {
            background: var(--border-color);
            border-color: var(--light-blue);
            color: var(--primary-blue);
            transform: translateY(-1px);
        }
        
        .alert {
            border: none;
            border-radius: 15px;
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
            font-weight: 500;
        }
        
        .alert-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border-left: 5px solid var(--accent-yellow);
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            border-left: 5px solid var(--accent-yellow);
        }
        
        .section-divider {
            height: 2px;
            background: linear-gradient(90deg, var(--accent-yellow), var(--light-blue), var(--accent-yellow));
            border: none;
            margin: 2rem 0;
            border-radius: 2px;
        }
        
        .field-group {
            background: var(--light-gray);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }
        
        .field-group:hover {
            background: var(--pure-white);
            box-shadow: 0 4px 15px var(--shadow-color);
        }
        
        .field-group-title {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 1.1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
        }
        
        .field-group-title i {
            color: var(--accent-yellow);
            margin-right: 0.5rem;
            font-size: 1.2rem;
        }
        
        .text-muted {
            color: var(--light-blue) !important;
            font-size: 0.875rem;
        }
        
        .fade-in {
            animation: fadeInUp 0.6s ease-out;
        }
        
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
        
        .btn-close {
            background: var(--accent-yellow);
            border-radius: 50%;
            opacity: 1;
        }
        
        .btn-close:hover {
            background: #f59e0b;
        }
        
        /* Responsive adjustments */
        @media (max-width: 768px) {
            .page-header {
                padding: 1.5rem;
            }
            
            .form-container {
                padding: 1.5rem;
            }
            
            .field-group {
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <div class="main-content">
        <div class="page-header fade-in">
            <div class="d-flex justify-content-between align-items-center flex-wrap">
                <div>
                    <h1 class="mb-0">
                        <i class="fas fa-user-edit me-3"></i>
                        Edit User Profile
                    </h1>
                    <p class="mb-0 mt-2">Modify user information and account settings</p>
                </div>
                <a href="manage_users.php" class="btn btn-back">
                    <i class="fas fa-arrow-left me-2"></i>Back to Users
                </a>
            </div>
        </div>

        <div class="form-container fade-in">
            <?php if (isset($success_message)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo $success_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php echo $error_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST">
                <!-- Basic Information Section -->
                <div class="field-group">
                    <div class="field-group-title">
                        <i class="fas fa-user-circle"></i>
                        Basic Information
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-user"></i>
                                    Username *
                                </label>
                                <div class="input-group" id="usernameInputGroup">
                                    <span class="input-group-text" id="usernamePrefix" style="display: none;"></span>
                                    <input type="text" class="form-control" name="username" id="usernameInput" value="<?php echo htmlspecialchars($user['username']); ?>" required>
                                </div>
                                <small class="text-muted">Unique username for login <span id="prefixNote" style="display: none;">(prefix will be added automatically)</span></small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-envelope"></i>
                                    Email Address
                                </label>
                                <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-id-card"></i>
                                    Full Name *
                                </label>
                                <input type="text" class="form-control" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-user-tag"></i>
                                    User Role *
                                </label>
                                <select class="form-select" name="role" id="userRole" required>
                                    <option value="">Select Role</option>
                                    <option value="student" <?php echo $user['role'] === 'student' ? 'selected' : ''; ?>>Student</option>
                                    <option value="panelist" <?php echo $user['role'] === 'panelist' ? 'selected' : ''; ?>>Panelist</option>
                                    <option value="advisor" <?php echo $user['role'] === 'advisor' ? 'selected' : ''; ?>>Advisor</option>
                                    <option value="coordinator" <?php echo $user['role'] === 'coordinator' ? 'selected' : ''; ?>>Subject Teacher</option>
                                    <option value="dean" <?php echo $user['role'] === 'dean' ? 'selected' : ''; ?>>Dean</option>
                                    <option value="admin" <?php echo $user['role'] === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Contact & Security Section -->
                <div class="field-group">
                    <div class="field-group-title">
                        <i class="fas fa-shield-alt"></i>
                        Contact & Security
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-phone"></i>
                                    Phone Number
                                </label>
                                <input type="text" class="form-control" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                                <small class="text-muted">Optional contact number</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-lock"></i>
                                    New Password
                                </label>
                                <input type="password" class="form-control" name="password">
                                <small class="text-muted">Leave blank to keep current password</small>
                            </div>
                        </div>
                    </div>
                    
                    <!-- ORCID Field (visible only for Student and Advisor roles) -->
                    <div class="row" id="orcidRow" style="display: <?php echo ($user['role'] === 'student' || $user['role'] === 'advisor') ? 'block' : 'none'; ?>;">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-id-badge"></i>
                                    ORCID Number
                                </label>
                                <input type="text" class="form-control" name="orcid" id="orcidField" 
                                       value="<?php echo htmlspecialchars($user['orcid'] ?? ''); ?>"
                                       placeholder="0000-0000-0000-0000">
                                <small class="text-muted">Optional ORCID identifier</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Academic Information Section -->
                <div class="field-group" id="studentFieldsRow" style="display: <?php echo ($user['role'] === 'student' || $user['role'] === 'dean') ? 'block' : 'none'; ?>;">
                    <div class="field-group-title">
                        <i class="fas fa-graduation-cap"></i>
                        <span id="academicTitle">Academic Information</span>
                        <span id="deanTitle" style="display: none;">Department Assignment</span>
                    </div>
                    
                    <!-- Academic Year and Section - Hidden for DEAN role -->
                    <div class="row" id="academicYearSectionRow" style="display: <?php echo $user['role'] === 'student' ? 'block' : 'none'; ?>;">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-calendar"></i>
                                    Academic Year
                                </label>
                                <select class="form-select" name="academic_year" id="academicYearField">
                                    <option value="">Select Academic Year</option>
                                    <option value="1st Year" <?php echo ($user['academic_year'] ?? '') === '1st Year' ? 'selected' : ''; ?>>1st Year</option>
                                    <option value="2nd Year" <?php echo ($user['academic_year'] ?? '') === '2nd Year' ? 'selected' : ''; ?>>2nd Year</option>
                                    <option value="3rd Year" <?php echo ($user['academic_year'] ?? '') === '3rd Year' ? 'selected' : ''; ?>>3rd Year</option>
                                    <option value="4th Year" <?php echo ($user['academic_year'] ?? '') === '4th Year' ? 'selected' : ''; ?>>4th Year</option>
                                    <option value="GRADE 11" <?php echo ($user['academic_year'] ?? '') === 'GRADE 11' ? 'selected' : ''; ?>>GRADE 11</option>
                                    <option value="GRADE 12" <?php echo ($user['academic_year'] ?? '') === 'GRADE 12' ? 'selected' : ''; ?>>GRADE 12</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-users"></i>
                                    Section
                                </label>
                                <select class="form-select" name="section" id="sectionField">
                                    <option value="">Select Section</option>
                                    <option value="A" <?php echo ($user['section'] ?? '') === 'A' ? 'selected' : ''; ?>>Section A</option>
                                    <option value="B" <?php echo ($user['section'] ?? '') === 'B' ? 'selected' : ''; ?>>Section B</option>
                                    <option value="C" <?php echo ($user['section'] ?? '') === 'C' ? 'selected' : ''; ?>>Section C</option>
                                    <option value="D" <?php echo ($user['section'] ?? '') === 'D' ? 'selected' : ''; ?>>Section D</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row" id="departmentRow">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-building"></i>
                                    <span id="deptLabel">Department *</span>
                                    <span id="deanDeptLabel" style="display: none;">(Dean will have access to all programs in this department)</span>
                                </label>
                                <select class="form-select" name="department" id="departmentField">
                                    <option value="">Select Department</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <option value="<?php echo $dept['id']; ?>" <?php echo $user['department'] == $dept['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($dept['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6" id="courseFieldContainer" style="display: <?php echo $user['role'] === 'student' ? 'block' : 'none'; ?>;">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-book"></i>
                                    Course *
                                </label>
                                <select class="form-select" name="course" id="courseField">
                                    <option value="">Select Course</option>
                                    <?php 
                                    // Show courses for the current department
                                    if ($user['department']):
                                        foreach ($all_courses as $course):
                                            if ($course['department_id'] == $user['department']):
                                    ?>
                                        <option value="<?php echo $course['id']; ?>" <?php echo $user['course_id'] == $course['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                                        </option>
                                    <?php 
                                            endif;
                                        endforeach;
                                    endif;
                                    ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Coordinator Course Section -->
                <div class="field-group" id="coordinatorCourseRow" style="display: <?php echo $user['role'] === 'coordinator' ? 'block' : 'none'; ?>;">
                    <div class="field-group-title">
                        <i class="fas fa-graduation-cap"></i>
                        Course Assignment
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-book"></i>
                                    Course/Program *
                                </label>
                                <select class="form-select" name="coordinator_course" id="coordinatorCourseField">
                                    <option value="">Select Course/Program</option>
                                    <?php foreach ($all_courses as $course): ?>
                                        <option value="<?php echo $course['id']; ?>" <?php echo $user['coordinator_course'] == $course['id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Select the course/program this Subject Teacher will oversee</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Professional Information Section -->
                <div class="field-group" id="positionRow" style="display: <?php echo $user['role'] === 'panelist' ? 'block' : 'none'; ?>;">
                    <div class="field-group-title">
                        <i class="fas fa-briefcase"></i>
                        Professional Information
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">
                                    <i class="fas fa-user-tie"></i>
                                    Position *
                                </label>
                                <input type="text" class="form-control" name="position" id="positionField" value="<?php echo htmlspecialchars($user['position'] ?? ''); ?>">
                                <small class="text-muted">Academic or professional position</small>
                            </div>
                        </div>
                    </div>
                </div>

                <hr class="section-divider">

                <div class="d-flex justify-content-end gap-3">
                    <a href="manage_users.php" class="btn btn-secondary">
                        <i class="fas fa-times me-2"></i>Cancel
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Update User
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Make courses data available to JavaScript
        const coursesData = <?php echo json_encode($all_courses); ?>;
        const departmentsData = <?php echo json_encode($departments); ?>;
        
        // Function to update academic year options based on department and course
        function updateAcademicYearOptions() {
            const departmentField = document.getElementById('departmentField');
            const courseField = document.getElementById('courseField');
            const academicYearField = document.getElementById('academicYearField');
            
            const selectedDeptId = departmentField.value;
            const selectedCourseId = courseField.value;
            
            // Find department name
            const selectedDept = departmentsData.find(dept => dept.id == selectedDeptId);
            const selectedCourse = coursesData.find(course => course.id == selectedCourseId);
            
            // Store current selected value
            const currentValue = academicYearField.value;
            
            // Clear all options except the first one ("Select Academic Year")
            academicYearField.innerHTML = '<option value="">Select Academic Year</option>';
            
            // Check if Basic Education department and SHS course are selected
            const isBasicEducation = selectedDept && (selectedDept.name.includes('Basic Education') || selectedDept.name.includes('SHS') || selectedDept.name.includes('JHS'));
            const isSHS = selectedCourse && (selectedCourse.course_name.includes('SHS') || selectedCourse.course_name.includes('Senior High'));
            
            if (isBasicEducation && isSHS) {
                // Add only GRADE 11 and GRADE 12 for SHS
                const grade11Option = document.createElement('option');
                grade11Option.value = 'GRADE 11';
                grade11Option.textContent = 'GRADE 11';
                academicYearField.appendChild(grade11Option);
                
                const grade12Option = document.createElement('option');
                grade12Option.value = 'GRADE 12';
                grade12Option.textContent = 'GRADE 12';
                academicYearField.appendChild(grade12Option);
            } else {
                // Add regular year options for other combinations
                const yearOptions = ['1st Year', '2nd Year', '3rd Year', '4th Year'];
                yearOptions.forEach(year => {
                    const option = document.createElement('option');
                    option.value = year;
                    option.textContent = year;
                    academicYearField.appendChild(option);
                });
            }
            
            // Restore the previously selected value if it still exists
            if (currentValue && [...academicYearField.options].some(option => option.value === currentValue)) {
                academicYearField.value = currentValue;
            }
        }
        
        // Handle role selection changes
        document.getElementById('userRole').addEventListener('change', function() {
            const selectedRole = this.value;
            const positionRow = document.getElementById('positionRow');
            const positionField = document.getElementById('positionField');
            const studentFieldsRow = document.getElementById('studentFieldsRow');
            const departmentField = document.getElementById('departmentField');
            const courseField = document.getElementById('courseField');
            const orcidRow = document.getElementById('orcidRow');
            const usernamePrefix = document.getElementById('usernamePrefix');
            const usernameInput = document.getElementById('usernameInput');
            const prefixNote = document.getElementById('prefixNote');
            
            // Update username prefix based on role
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
                usernamePrefix.textContent = prefix;
                usernamePrefix.style.display = 'block';
                prefixNote.style.display = 'inline';
                
                // Extract the ID part from current username if it has a prefix
                const currentUsername = usernameInput.value;
                const prefixes = ['ADV-', 'DEAN-', 'TEA-', 'PAN-', 'ADM-'];
                let idPart = currentUsername;
                
                // Remove any existing prefix
                for (const existingPrefix of prefixes) {
                    if (currentUsername.startsWith(existingPrefix)) {
                        idPart = currentUsername.substring(existingPrefix.length);
                        break;
                    }
                }
                
                usernameInput.value = idPart;
            } else {
                usernamePrefix.style.display = 'none';
                prefixNote.style.display = 'none';
                
                // For students, keep the full username as is
                if (selectedRole === 'student') {
                    const currentUsername = usernameInput.value;
                    const prefixes = ['ADV-', 'DEAN-', 'TEA-', 'PAN-', 'ADM-'];
                    let idPart = currentUsername;
                    
                    // Remove any existing prefix for students
                    for (const existingPrefix of prefixes) {
                        if (currentUsername.startsWith(existingPrefix)) {
                            idPart = currentUsername.substring(existingPrefix.length);
                            break;
                        }
                    }
                    
                    usernameInput.value = idPart;
                }
            }
            
            // Reset all fields
            positionRow.style.display = 'none';
            positionField.required = false;
            studentFieldsRow.style.display = 'none';
            departmentField.required = false;
            courseField.required = false;
            orcidRow.style.display = 'none';
            document.getElementById('coordinatorCourseRow').style.display = 'none';
            document.getElementById('coordinatorCourseField').required = false;
            
            // Get additional elements for DEAN role
            const academicTitle = document.getElementById('academicTitle');
            const deanTitle = document.getElementById('deanTitle');
            const deptLabel = document.getElementById('deptLabel');
            const deanDeptLabel = document.getElementById('deanDeptLabel');
            const courseFieldContainer = document.getElementById('courseFieldContainer');
            const academicYearSectionRow = document.getElementById('academicYearSectionRow');
            
            if (selectedRole === 'panelist') {
                positionRow.style.display = 'block';
                positionField.required = true;
                // Hide academic section for panelists
                academicTitle.style.display = 'inline';
                deanTitle.style.display = 'none';
                deptLabel.style.display = 'inline';
                deanDeptLabel.style.display = 'none';
            } else if (selectedRole === 'student') {
                studentFieldsRow.style.display = 'block';
                departmentField.required = true;
                courseField.required = true;
                orcidRow.style.display = 'block';
                academicTitle.style.display = 'inline';
                deanTitle.style.display = 'none';
                deptLabel.style.display = 'inline';
                deanDeptLabel.style.display = 'none';
                courseFieldContainer.style.display = 'block';
                academicYearSectionRow.style.display = 'block';
            } else if (selectedRole === 'advisor') {
                orcidRow.style.display = 'block';
                academicTitle.style.display = 'inline';
                deanTitle.style.display = 'none';
                deptLabel.style.display = 'inline';
                deanDeptLabel.style.display = 'none';
            } else if (selectedRole === 'coordinator') {
                document.getElementById('coordinatorCourseRow').style.display = 'block';
                document.getElementById('coordinatorCourseField').required = true;
                academicTitle.style.display = 'inline';
                deanTitle.style.display = 'none';
                deptLabel.style.display = 'inline';
                deanDeptLabel.style.display = 'none';
            } else if (selectedRole === 'dean') {
                // DEAN role: Show department field but hide course, academic year, and section
                studentFieldsRow.style.display = 'block';
                departmentField.required = true;
                courseField.required = false;
                academicTitle.style.display = 'none';
                deanTitle.style.display = 'inline';
                deptLabel.style.display = 'none';
                deanDeptLabel.style.display = 'inline';
                courseFieldContainer.style.display = 'none';
                academicYearSectionRow.style.display = 'none';
            } else {
                // Default case for other roles
                academicTitle.style.display = 'inline';
                deanTitle.style.display = 'none';
                deptLabel.style.display = 'inline';
                deanDeptLabel.style.display = 'none';
            }
        });

        // Add department selection change handler
        document.getElementById('departmentField').addEventListener('change', function() {
            const selectedDeptId = this.value;
            const courseField = document.getElementById('courseField');
            const selectedRole = document.getElementById('userRole').value;
            
            // Skip course field updates for DEAN role
            if (selectedRole === 'dean') {
                return;
            }
            
            // Clear course options
            courseField.innerHTML = '<option value="">Select Course</option>';
            
            if (selectedDeptId) {
                // Filter courses by department
                const filteredCourses = coursesData.filter(course => course.department_id == selectedDeptId);
                
                filteredCourses.forEach(course => {
                    const option = document.createElement('option');
                    option.value = course.id;
                    option.textContent = course.course_code + ' - ' + course.course_name;
                    courseField.appendChild(option);
                });
            }
            
            // Update academic year options
            updateAcademicYearOptions();
        });
        
        // Add course selection change handler
        document.getElementById('courseField').addEventListener('change', function() {
            updateAcademicYearOptions();
        });

        // Set initial state based on current role
        document.addEventListener('DOMContentLoaded', function() {
            const currentRole = document.getElementById('userRole').value;
            const usernamePrefix = document.getElementById('usernamePrefix');
            const usernameInput = document.getElementById('usernameInput');
            const prefixNote = document.getElementById('prefixNote');
            
            // Set initial prefix based on current role
            let prefix = '';
            let showPrefix = false;
            
            switch(currentRole) {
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
            
            // Show/hide prefix based on current role
            if (showPrefix) {
                usernamePrefix.textContent = prefix;
                usernamePrefix.style.display = 'block';
                prefixNote.style.display = 'inline';
                
                // Extract the ID part from current username if it has a prefix
                const currentUsername = usernameInput.value;
                const prefixes = ['ADV-', 'DEAN-', 'TEA-', 'PAN-', 'ADM-'];
                let idPart = currentUsername;
                
                // Remove any existing prefix to show only the ID part
                for (const existingPrefix of prefixes) {
                    if (currentUsername.startsWith(existingPrefix)) {
                        idPart = currentUsername.substring(existingPrefix.length);
                        break;
                    }
                }
                
                usernameInput.value = idPart;
            } else {
                usernamePrefix.style.display = 'none';
                prefixNote.style.display = 'none';
            }
            
            if (currentRole === 'student') {
                document.getElementById('departmentField').required = true;
                document.getElementById('courseField').required = true;
            } else if (currentRole === 'panelist') {
                document.getElementById('positionField').required = true;
            } else if (currentRole === 'dean') {
                document.getElementById('departmentField').required = true;
                // Set initial display for DEAN role
                const academicTitle = document.getElementById('academicTitle');
                const deanTitle = document.getElementById('deanTitle');
                const deptLabel = document.getElementById('deptLabel');
                const deanDeptLabel = document.getElementById('deanDeptLabel');
                const courseFieldContainer = document.getElementById('courseFieldContainer');
                const academicYearSectionRow = document.getElementById('academicYearSectionRow');
                
                academicTitle.style.display = 'none';
                deanTitle.style.display = 'inline';
                deptLabel.style.display = 'none';
                deanDeptLabel.style.display = 'inline';
                courseFieldContainer.style.display = 'none';
                academicYearSectionRow.style.display = 'none';
            } else if (currentRole === 'coordinator') {
                document.getElementById('coordinatorCourseField').required = true;
            }
            
            // Initialize academic year options based on current data
            updateAcademicYearOptions();
            
            // Add fade-in animation to elements
            const elements = document.querySelectorAll('.fade-in');
            elements.forEach((el, index) => {
                el.style.animationDelay = `${index * 0.1}s`;
            });
        });
        
        // Handle form submission to combine prefix with username
        document.querySelector('form').addEventListener('submit', function(e) {
            const selectedRole = document.getElementById('userRole').value;
            const usernameInput = document.getElementById('usernameInput');
            const usernamePrefix = document.getElementById('usernamePrefix');
            
            // If prefix is shown, combine it with the input value
            if (usernamePrefix.style.display !== 'none' && usernamePrefix.textContent) {
                const idPart = usernameInput.value.trim();
                const fullUsername = usernamePrefix.textContent + idPart;
                usernameInput.value = fullUsername;
            }
            
            // For DEAN role, ensure course, academic year, and section are not submitted
            if (selectedRole === 'dean') {
                const courseField = document.getElementById('courseField');
                const academicYearField = document.getElementById('academicYearField');
                const sectionField = document.getElementById('sectionField');
                
                courseField.value = '';
                academicYearField.value = '';
                sectionField.value = '';
            }
        });
    </script>
</body>
</html>