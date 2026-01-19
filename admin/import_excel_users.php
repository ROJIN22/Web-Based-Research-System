<?php
// Prevent any output before JSON response
ob_start();
error_reporting(0); // Suppress PHP errors from being output
ini_set('display_errors', 0);

session_start();
require_once('../db/database.php');

// Clear any previous output
ob_clean();

// Set proper headers for JSON response
header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

// Function to generate random password
function generatePassword($length = 8) {
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    return substr(str_shuffle($chars), 0, $length);
}

// Function to generate username from name
function generateUsername($firstName, $lastName, $conn) {
    $baseUsername = strtolower($firstName . '.' . $lastName);
    $baseUsername = preg_replace('/[^a-z0-9.]/', '', $baseUsername);
    
    $username = $baseUsername;
    $counter = 1;
    
    // Check if username exists and increment if needed
    while (true) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if (!$stmt->fetch()) {
            break;
        }
        $username = $baseUsername . $counter;
        $counter++;
    }
    
    return $username;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    // Get default department and course from form
    $default_department_id = $_POST['default_department'] ?? null;
    $default_course_id = $_POST['default_course'] ?? null;
    
    // Debug: Log received values (remove this after testing)
    error_log("DEBUG - Received default_department: " . ($default_department_id ?? 'NULL'));
    error_log("DEBUG - Received default_course: " . ($default_course_id ?? 'NULL'));
    
    // Get department and course details if provided
    $default_department_name = null;
    $default_course_code = null;
    $default_course_name = null;
    
    if ($default_department_id) {
        $dept_stmt = $conn->prepare("SELECT name FROM departments WHERE id = ?");
        $dept_stmt->execute([$default_department_id]);
        $dept = $dept_stmt->fetch();
        if ($dept) {
            $default_department_name = $dept['name'];
            error_log("DEBUG - Found department: " . $default_department_name);
        } else {
            error_log("DEBUG - Department not found for ID: " . $default_department_id);
        }
    }
    
    if ($default_course_id) {
        $course_stmt = $conn->prepare("SELECT course_code, course_name FROM courses WHERE id = ?");
        $course_stmt->execute([$default_course_id]);
        $course = $course_stmt->fetch();
        if ($course) {
            $default_course_code = $course['course_code'];
            $default_course_name = $course['course_name'];
            error_log("DEBUG - Found course: " . $default_course_code . " - " . $default_course_name);
        } else {
            error_log("DEBUG - Course not found for ID: " . $default_course_id);
        }
    }

    // Handle file upload
    if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
        $upload_errors = [
            UPLOAD_ERR_INI_SIZE => 'File too large (exceeds upload_max_filesize)',
            UPLOAD_ERR_FORM_SIZE => 'File too large (exceeds MAX_FILE_SIZE)',
            UPLOAD_ERR_PARTIAL => 'File upload was interrupted',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION => 'File upload stopped by extension'
        ];
        
        $error_code = $_FILES['excel_file']['error'] ?? UPLOAD_ERR_NO_FILE;
        $error_message = $upload_errors[$error_code] ?? 'Unknown upload error';
        throw new Exception($error_message);
    }

    $file = $_FILES['excel_file'];
    
    // Validate file type
    $allowed_extensions = ['csv'];
    $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if (!in_array($file_ext, $allowed_extensions)) {
        throw new Exception('Invalid file type. Only CSV files are supported. Please convert Excel files to CSV format.');
    }

    // Create temporary upload directory
    $upload_dir = '../uploads/temp/';
    if (!file_exists($upload_dir)) {
        if (!mkdir($upload_dir, 0777, true)) {
            throw new Exception('Failed to create upload directory');
        }
    }

    // Generate unique filename
    $temp_filename = uniqid('import_') . '.' . $file_ext;
    $temp_filepath = $upload_dir . $temp_filename;

    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $temp_filepath)) {
        throw new Exception('Failed to save uploaded file');
    }

    // Process CSV file
    $users_data = [];
    
    if (($handle = fopen($temp_filepath, "r")) !== FALSE) {
        $headers = fgetcsv($handle); // Get headers
        $row_number = 1;
        
        while (($data = fgetcsv($handle)) !== FALSE) {
            $row_number++;
            if (count($data) < 4) continue; // Skip incomplete rows (need at least 4 columns)
            
            // Parse the name field (format: "LAST NAME, FIRST NAME")
            $full_name_field = trim($data[1] ?? '');
            $first_name = '';
            $last_name = '';
            
            if (strpos($full_name_field, ',') !== false) {
                $name_parts = explode(',', $full_name_field, 2);
                $last_name = trim($name_parts[0]);
                $first_name = trim($name_parts[1]);
            } else {
                // Fallback if no comma found
                $first_name = $full_name_field;
            }
            
            // Get program and academic year from separate columns
            $program = trim($data[2] ?? ''); // Column C: Program (e.g., "BSMT")
            $academic_year = trim($data[3] ?? ''); // Column D: Academic Year (e.g., "2")
            
            $users_data[] = [
                'row' => $row_number,
                'id_number' => trim($data[0] ?? ''), // Column A: ID number
                'first_name' => $first_name,
                'last_name' => $last_name,
                'email' => '', // Will be generated
                'phone' => '',
                'department' => '', // Will be mapped from program
                'academic_year' => $academic_year, // Now properly extracted from column D
                'section' => '',
                'program' => $program, // Now properly extracted from column C
                'role' => 'student' // Default to student
            ];
        }
        fclose($handle);
    } else {
        throw new Exception('Failed to read CSV file');
    }

    // Validate and prepare data
    $validated_users = [];
    $errors = [];
    $generated_credentials = [];
    $total_rows = count($users_data);

    if ($total_rows === 0) {
        throw new Exception('No data found in CSV file. Please ensure your CSV file contains data rows.');
    }

    foreach ($users_data as $user_data) {
        $row = $user_data['row'];
        $errors_for_row = [];

        // Validate required fields with more specific messages
        if (empty($user_data['id_number'])) {
            $errors_for_row[] = "ID Number is required (Column 1)";
        } elseif (!preg_match('/^\d+$/', $user_data['id_number'])) {
            $errors_for_row[] = "ID Number must contain only digits: '{$user_data['id_number']}'";
        }
        
        if (empty($user_data['first_name'])) {
            $errors_for_row[] = "First name is required (extracted from Column 2)";
        } elseif (strlen($user_data['first_name']) < 2) {
            $errors_for_row[] = "First name must be at least 2 characters";
        }
        
        if (empty($user_data['last_name'])) {
            $errors_for_row[] = "Last name is required (extracted from Column 2)";
        } elseif (strlen($user_data['last_name']) < 2) {
            $errors_for_row[] = "Last name must be at least 2 characters";
        }

        // Generate email if not provided
        if (empty($user_data['email'])) {
            $email_username = strtolower($user_data['first_name'] . '.' . $user_data['last_name']);
            $email_username = preg_replace('/[^a-z0-9.]/', '', $email_username);
            $user_data['email'] = $email_username . '@student.edu'; // You can change this domain
        }

        // Validate email format
        if (!filter_var($user_data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors_for_row[] = "Invalid email format: '{$user_data['email']}'";
        }

        // Check if username (ID number) already exists
        if (!empty($user_data['id_number'])) {
            $stmt = $conn->prepare("SELECT id, full_name FROM users WHERE username = ?");
            $stmt->execute([$user_data['id_number']]);
            $existing_user = $stmt->fetch();
            if ($existing_user) {
                $errors_for_row[] = "ID Number '{$user_data['id_number']}' already exists (used by: {$existing_user['full_name']})";
            }
        }

        // Check if email already exists
        if (!empty($user_data['email'])) {
            $stmt = $conn->prepare("SELECT id, full_name FROM users WHERE email = ?");
            $stmt->execute([$user_data['email']]);
            $existing_user = $stmt->fetch();
            if ($existing_user) {
                $errors_for_row[] = "Email '{$user_data['email']}' already exists (used by: {$existing_user['full_name']})";
            }
        }

        // Validate role with helpful message
        $allowed_roles = ['student', 'panelist', 'admin'];
        if (!empty($user_data['role']) && !in_array(strtolower($user_data['role']), $allowed_roles)) {
            $errors_for_row[] = "Invalid role '{$user_data['role']}'. Allowed values: " . implode(', ', $allowed_roles);
            $user_data['role'] = 'student'; // Default to student
        } elseif (empty($user_data['role'])) {
            $user_data['role'] = 'student'; // Default to student
        } else {
            $user_data['role'] = strtolower($user_data['role']);
        }

        // Map department based on program
        $department_mapping = [
            'BSMT' => 'Mechanical Technology',
            'BSCS' => 'Computer Science',
            'BSIT' => 'Information Technology',
            'BSEE' => 'Electrical Engineering',
            'BSCE' => 'Civil Engineering',
            // Add more mappings as needed
        ];
        
        $department_name = $department_mapping[$user_data['program']] ?? $user_data['program'];

        if (!empty($errors_for_row)) {
            $errors[] = "Row $row (ID: {$user_data['id_number']}, {$user_data['first_name']} {$user_data['last_name']}): " . implode(', ', $errors_for_row);
        } else {
            // Use ID number as both username and password
            $username = $user_data['id_number'];
            $password = $user_data['id_number']; // Password same as username (ID number)
            $full_name = strtoupper(trim($user_data['first_name'] . ' ' . $user_data['last_name'])); // Convert to uppercase
            $display_name = $user_data['first_name'] . ' ' . substr($user_data['last_name'], 0, 1) . '.';

            $validated_user = [
                'username' => $username,
                'password' => $password,
                'email' => $user_data['email'],
                'full_name' => $full_name,
                'display_name' => $display_name,
                'first_name' => $user_data['first_name'],
                'last_name' => $user_data['last_name'],
                'phone' => $user_data['phone'],
                'role' => $user_data['role'],
                'academic_year' => $user_data['academic_year'],
                'section' => $user_data['section'],
                'program' => $user_data['program'],
                'department' => null, // Will be set based on default or mapped department
                'department_name' => null,
                'course_code' => null,
                'course_name' => null
            ];

            // Use default department and course if provided, otherwise try to map from program
            if ($default_department_id && $default_course_id) {
                $validated_user['department'] = $default_department_id;
                $validated_user['department_name'] = $default_department_name;
                $validated_user['course_code'] = $default_course_code;
                $validated_user['course_name'] = $default_course_name;
            } else {
                // Try to match department based on program mapping
                if (!empty($department_name)) {
                    $dept_stmt = $conn->prepare("SELECT id, name FROM departments WHERE name LIKE ?");
                    $dept_stmt->execute(['%' . $department_name . '%']);
                    $dept = $dept_stmt->fetch();
                    if ($dept) {
                        $validated_user['department'] = $dept['id'];
                        $validated_user['department_name'] = $dept['name'];
                    }
                }
            }

            $validated_users[] = $validated_user;
            $generated_credentials[] = [
                'name' => $full_name,
                'username' => $username,
                'password' => $password,
                'email' => $user_data['email']
            ];
        }
    }

    // Clean up temp file
    if (file_exists($temp_filepath)) {
        unlink($temp_filepath);
    }

    if (!empty($errors)) {
        echo json_encode([
            'success' => false, 
            'message' => 'Found ' . count($errors) . ' validation error(s) in your CSV file',
            'errors' => $errors,
            'total_rows' => $total_rows,
            'valid_rows' => count($validated_users)
        ]);
        exit;
    }

    if (empty($validated_users)) {
        echo json_encode([
            'success' => false, 
            'message' => 'No valid users found in the file'
        ]);
        exit;
    }

    // Insert users into database
    $conn->beginTransaction();
    
    try {
        $stmt = $conn->prepare("
            INSERT INTO users (
                username, password, email, full_name, display_name, 
                first_name, last_name, phone, role, department,
                course_id, academic_year, section, program, status, created_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW()
            )
        ");

        $success_count = 0;
        foreach ($validated_users as $user) {
            // Store password as plain text (same as username/ID number)
            $plain_password = $user['password']; // No hashing
            
            // Get course_id based on default_course_id or try to find matching course
            $course_id = null;
            if ($default_course_id) {
                $course_id = $default_course_id;
            } else {
                // Try to find course based on program and department
                if ($user['department'] && $user['program']) {
                    $course_stmt = $conn->prepare(
                        "SELECT id FROM courses WHERE department_id = ? AND (course_code LIKE ? OR course_name LIKE ?)"
                    );
                    $course_stmt->execute([$user['department'], '%' . $user['program'] . '%', '%' . $user['program'] . '%']);
                    $course_result = $course_stmt->fetch();
                    if ($course_result) {
                        $course_id = $course_result['id'];
                    }
                }
            }
            
            $stmt->execute([
                $user['username'],
                $plain_password,
                $user['email'],
                $user['full_name'],
                $user['display_name'],
                $user['first_name'],
                $user['last_name'],
                $user['phone'],
                $user['role'],
                $user['department'],
                $course_id,  // Add course_id here
                $user['academic_year'],
                $user['section'],
                $user['program']
            ]);
            
            $success_count++;
        }

        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => "Successfully imported $success_count users",
            'imported_count' => $success_count,
            'credentials' => $generated_credentials
        ]);

    } catch (Exception $e) {
        $conn->rollBack();
        throw new Exception('Database error: ' . $e->getMessage());
    }

} catch (Exception $e) {
    // Clean up temp file if it exists
    if (isset($temp_filepath) && file_exists($temp_filepath)) {
        unlink($temp_filepath);
    }
    
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} catch (Error $e) {
    // Handle PHP fatal errors
    if (isset($temp_filepath) && file_exists($temp_filepath)) {
        unlink($temp_filepath);
    }
    
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}

// Ensure clean output
ob_end_flush();
?>