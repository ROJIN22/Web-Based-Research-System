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

// Handle POST request for creating users
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Log incoming POST data for debugging
    error_log('POST data received: ' . print_r($_POST, true));

    try {
        // Start transaction
        $conn->beginTransaction();
        
        // Get form data with proper validation
        $username = trim($_POST['username'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $full_name = strtoupper(trim($_POST['full_name'] ?? '')); // Convert to uppercase
        $role = trim($_POST['role'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $position = trim($_POST['position'] ?? ''); // Add position field
        
        // Validate required fields
        if (empty($username)) {
            throw new Exception('Username is required');
        }
        if (empty($password)) {
            throw new Exception('Password is required');
        }
        // Remove this email required validation:
        // if (empty($email)) {
        //     throw new Exception('Email is required');
        // }
        if (empty($full_name)) {
            throw new Exception('Full name is required');
        }
        if (empty($role)) {
            throw new Exception('Role is required');
        }
        
        // Validate position for panelists
        if ($role === 'panelist' && empty($position)) {
            throw new Exception('Position is required for panelists');
        }
        
        // Validate email format only if email is provided
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Invalid email format');
        }
        
        // Validate role
        $valid_roles = ['student', 'panelist', 'advisor', 'admin', 'coordinator'];
        if (!in_array($role, $valid_roles)) {
            throw new Exception('Invalid role selected');
        }
        
        // Check if username already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            throw new Exception('Username already exists in the system');
        }
        
        // Check if email already exists (only if email is provided)
        if (!empty($email)) {
            $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                throw new Exception('Email already exists in the system');
            }
        }
        
        // Remove password hashing - use plain password
        // $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        // Handle role-specific fields
        $position = null;
        $department = null;
        $course = null;
        $basic_ed_course = null;
        $coordinator_course = null;
        
        if ($role === 'panelist') {
            $position = trim($_POST['position'] ?? '');
            if (empty($position)) {
                throw new Exception('Position is required for panelists');
            }
        } elseif ($role === 'student') {
            $department = intval($_POST['department'] ?? 0);
            $course = intval($_POST['course'] ?? 0);
            $basic_ed_course = trim($_POST['basic_ed_course'] ?? '');
            
            if ($department === 0) {
                throw new Exception('Department is required for students');
            }
            
            // For Basic Education students, basic_ed_course is required instead of course
            if ($basic_ed_course && $course === 0) {
                // This is a Basic Education student - basic_ed_course is sufficient
            } elseif (!$basic_ed_course && $course === 0) {
                throw new Exception('Course is required for students');
            }
        } elseif ($role === 'coordinator') {
            $coordinator_course = trim($_POST['coordinator_course'] ?? '');
            if (empty($coordinator_course)) {
                throw new Exception('Course assignment is required for coordinators');
            }
        }
        
        // Single INSERT statement with all necessary fields
        $stmt = $conn->prepare("
            INSERT INTO users (
                username, password, email, full_name, role, phone, 
                position, department, course_id, basic_ed_course, coordinator_course, created_at, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'active')
        ");
        
        $result = $stmt->execute([
            $username, 
            $password,
            $email, 
            $full_name, 
            $role, 
            $phone, 
            $position, 
            $department, 
            $course,
            $basic_ed_course,
            $coordinator_course
        ]);
        
        if (!$result) {
            throw new Exception('Failed to insert user into database');
        }
        
        $user_id = $conn->lastInsertId();
        
        if (!$user_id) {
            throw new Exception('Failed to get user ID after insertion');
        }

        // Commit transaction
        $conn->commit();
        
        // Log successful creation
        error_log("User created successfully: ID=$user_id, Username=$username");

        // Try to send welcome email (don't let email failure affect user creation)
        $email_sent = false;
        try {
            $email_sent = sendWelcomeEmail($email, $full_name, $username, $password);
        } catch (Exception $e) {
            error_log("Email sending failed but user created successfully: " . $e->getMessage());
        }

        echo json_encode([
            'success' => true,
            'message' => 'User created successfully' . ($email_sent ? ' and welcome email sent' : ' (email notification skipped)'),
            'data' => [
                'user_id' => $user_id,
                'username' => $username,
                'email' => $email,
                'full_name' => $full_name,
                'role' => $role,
                'email_sent' => $email_sent
            ]
        ]);
        exit;

    } catch (Exception $e) {
        // Rollback transaction on error
        if ($conn->inTransaction()) {
            $conn->rollback();
        }
        
        // Log the error for debugging
        error_log('User creation error: ' . $e->getMessage());
        error_log('Stack trace: ' . $e->getTraceAsString());
        
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage(),
            'debug' => [
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]
        ]);
        exit;
    }
}

// If not POST request, return error
echo json_encode(['success' => false, 'message' => 'Invalid request method']);
exit;

// Helper function to send welcome email
// Replace the sendWelcomeEmail function (around line 140-176)
function sendWelcomeEmail($email, $full_name, $username, $password) {
    // Skip email sending in local development
    if ($_SERVER['HTTP_HOST'] === 'localhost' || strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false) {
        error_log("Email skipped for local development. Credentials: Username=$username, Password=$password");
        return false; // Return false but don't cause errors
    }
    
    try {
        $subject = "Welcome to the System - Your Account Details";
        $message = "
            <html>
            <head>
                <title>Welcome to the System</title>
            </head>
            <body>
                <h2>Welcome, {$full_name}!</h2>
                <p>Your account has been created successfully. Here are your login credentials:</p>
                <p><strong>Username:</strong> {$username}</p>
                <p><strong>Password:</strong> {$password}</p>
                <p>For security reasons, please change your password after your first login.</p>
                <p>You can access the system at: <a href='http://" . $_SERVER['HTTP_HOST'] . "'>Login Here</a></p>
                <br>
                <p>Best regards,<br>System Administrator</p>
            </body>
            </html>
        ";

        $headers = "MIME-Version: 1.0" . "\r\n";
        $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
        $headers .= "From: noreply@" . $_SERVER['HTTP_HOST'] . "\r\n";

        // Suppress mail errors in local development
        return @mail($email, $subject, $message, $headers);
    } catch (Exception $e) {
        error_log("Email sending failed: " . $e->getMessage());
        return false;
    }
}
?>