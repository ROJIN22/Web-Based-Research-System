<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_start();
header('Content-Type: application/json');

// Check if user is admin
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Get all form fields - FIXED: Use correct field names from frontend
        $id_number = trim($_POST['username']);  // Changed from 'id_number' to 'username'
        $display_name = trim($_POST['full_name']);  // Changed from 'display_name' to 'full_name'
        $email = trim($_POST['email']);
        $password = $_POST['password']; // Store password as-is without hashing
        $role = $_POST['role'];

        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $position = trim($_POST['position'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $program = trim($_POST['program'] ?? '');
        $orcid = trim($_POST['orcid'] ?? ''); // Add ORCID field
        
        // Handle position field for dean role - set to null if empty
        if ($role === 'dean' && empty($position)) {
            $position = null;
        }
        
        // Add these lines to handle academic year and section
        $academic_year = trim($_POST['academic_year'] ?? '');
        $section = trim($_POST['section'] ?? '');
        $department = !empty($_POST['department']) ? intval($_POST['department']) : null; // Convert to integer
        $course_id = !empty($_POST['course']) ? intval($_POST['course']) : null; // Convert to integer
        $basic_ed_course = trim($_POST['basic_ed_course'] ?? ''); // Add this line
        $coordinator_course = !empty($_POST['coordinator_course']) ? trim($_POST['coordinator_course']) : null; // Add coordinator_course handling

        // Validate required inputs (removed email from required fields)
        if (empty($id_number) || empty($display_name) || empty($password) || empty($role)) {
            echo json_encode(['success' => false, 'message' => 'All required fields must be filled']);
            exit;
        }

        // Validate email format only if email is provided
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Invalid email format']);
            exit;
        }

        // Validate role
        $allowed_roles = ['student', 'panelist', 'advisor', 'coordinator', 'dean', 'admin'];
        if (!in_array($role, $allowed_roles)) {
            echo json_encode(['success' => false, 'message' => 'Invalid role']);
            exit;
        }

        // Check if username (id_number) already exists
        $checkStmt = $conn->prepare("SELECT id FROM users WHERE username = :username");
        $checkStmt->execute([':username' => $id_number]);
        if ($checkStmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'ID number already exists']);
            exit;
        }

        // Check if email already exists only if email is provided
        if (!empty($email)) {
            $checkEmailStmt = $conn->prepare("SELECT id FROM users WHERE email = :email");
            $checkEmailStmt->execute([':email' => $email]);
            if ($checkEmailStmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Email already exists']);
                exit;
            }
        }

        // REMOVED: Hash password - now storing password as plain text
        // $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // Construct full name
        $full_name = trim("$first_name $last_name");
        if (empty($full_name)) {
            $full_name = strtoupper($display_name); // Use display_name if first_name and last_name are empty
        } else {
            $full_name = strtoupper($full_name); // Convert to uppercase
        }

        // Insert new user with all fields
        $stmt = $conn->prepare("
            INSERT INTO users (
                username, password, role, display_name, full_name, 
                email, first_name, last_name, position, phone, 
                program, academic_year, section, department, course_id, basic_ed_course, coordinator_course, orcid, created_at
            ) VALUES (
                :username, :password, :role, :display_name, :full_name, 
                :email, :first_name, :last_name, :position, :phone, 
                :program, :academic_year, :section, :department, :course_id, :basic_ed_course, :coordinator_course, :orcid, NOW()
            )
        ");
        
        $result = $stmt->execute([
            ':username' => $id_number,
            ':password' => $password, // Store plain text password
            ':role' => $role,
            ':display_name' => $display_name,
            ':full_name' => $full_name,
            ':email' => $email ?: null, // Allow null email
            ':first_name' => $first_name,
            ':last_name' => $last_name,
            ':position' => $position,
            ':phone' => $phone,
            ':program' => $program,
            ':academic_year' => $academic_year ?: null,
            ':section' => $section ?: null,
            ':department' => $department ?: null,
            ':course_id' => $course_id ?: null,
            ':basic_ed_course' => $basic_ed_course ?: null, // Add this line
            ':coordinator_course' => $coordinator_course ?: null, // Add coordinator_course parameter
            ':orcid' => $orcid ?: null // Add ORCID parameter
        ]);

        if ($result) {
            echo json_encode([
                'success' => true, 
                'message' => 'User created successfully',
                'data' => [
                    'user_id' => $conn->lastInsertId(),
                    'username' => $id_number,
                    'password' => $password // Return the plain text password
                ]
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to create user']);
        }

    } catch (PDOException $e) {
        // Log the error (in production, you should log this properly)
        error_log("Database error in add_user.php: " . $e->getMessage());
        
        if ($e->getCode() == 23000) { // Integrity constraint violation
            echo json_encode(['success' => false, 'message' => 'User with this ID or email already exists']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>