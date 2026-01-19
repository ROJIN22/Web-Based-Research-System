<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

// Get user ID from URL parameter
$user_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($user_id === 0) {
    header("Location: manage_users.php");
    exit;
}

// Use centralized database connection
require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

try {
    // Fetch user details with department and course information
    $stmt = $conn->prepare("
        SELECT u.*, 
               d.name as department_name,
               c.course_code,
               c.course_name,
               CASE 
                   WHEN u.coordinator_course REGEXP '^[0-9]+$' THEN coord_courses.course_code
                   ELSE u.coordinator_course
               END as coordinator_course_code,
               CASE 
                   WHEN u.coordinator_course REGEXP '^[0-9]+$' THEN coord_courses.course_name
                   ELSE (SELECT course_name FROM courses WHERE course_code = u.coordinator_course LIMIT 1)
               END as coordinator_course_name
        FROM users u 
        LEFT JOIN departments d ON u.department = d.id 
        LEFT JOIN courses c ON u.course_id = c.id
        LEFT JOIN courses coord_courses ON u.coordinator_course = coord_courses.id
        WHERE u.id = ?
    ");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        header("Location: manage_users.php");
        exit;
    }
    
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>View User - <?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --light-blue: #3b82f6;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --border-color: #e2e8f0;
        }
        
        body { 
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
            min-height: 100vh;
            padding: 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .container-fluid {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .top-bar { 
            background: var(--pure-white);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 4px 20px rgba(30, 58, 138, 0.1);
            border: 2px solid var(--accent-yellow);
        }
        
        .top-bar h4 {
            color: var(--primary-blue);
            font-weight: 700;
        }
        
        .btn-custom-back {
            background: var(--light-blue);
            border: none;
            color: white;
            border-radius: 10px;
            padding: 10px 20px;
            transition: all 0.3s ease;
        }
        
        .btn-custom-back:hover {
            background: var(--primary-blue);
            color: white;
            transform: translateY(-2px);
        }
        
        .btn-custom-edit {
            background: var(--accent-yellow);
            border: none;
            color: var(--primary-blue);
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-custom-edit:hover {
            background: #f59e0b;
            color: var(--primary-blue);
            transform: translateY(-2px);
        }
        
        .btn-custom-delete {
            background: #ef4444;
            border: none;
            color: white;
            border-radius: 10px;
            padding: 10px 20px;
            transition: all 0.3s ease;
        }
        
        .btn-custom-delete:hover {
            background: #dc2626;
            color: white;
            transform: translateY(-2px);
        }
        
        .user-card {
            background: var(--pure-white);
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(30, 58, 138, 0.15);
            padding: 40px;
            margin-bottom: 25px;
            border: 3px solid var(--accent-yellow);
            position: relative;
            overflow: hidden;
        }
        
        .user-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--light-blue), var(--accent-yellow), var(--primary-blue));
        }
        
        .user-avatar {
            width: 140px;
            height: 140px;
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 56px;
            color: white;
            margin: 0 auto 25px;
            border: 4px solid var(--accent-yellow);
            box-shadow: 0 8px 25px rgba(30, 58, 138, 0.3);
            overflow: hidden;
        }
        
        .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }
        
        .user-avatar .default-avatar {
            font-size: 56px;
            color: white;
        }
        .user-card h3 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .user-card .text-muted {
            color: var(--light-blue) !important;
            font-weight: 500;
        }
        
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 6px 25px rgba(30, 58, 138, 0.1);
            overflow: hidden;
            margin-bottom: 20px;
        }
        
        .card-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
            color: white;
            border: none;
            padding: 20px;
            font-weight: 600;
        }
        
        .card-header h5 {
            margin: 0;
            font-weight: 700;
        }
        
        .card-body {
            background: var(--pure-white);
            padding: 25px;
        }
        
        .info-row {
            border-bottom: 2px solid var(--light-yellow);
            padding: 18px 0;
            transition: all 0.3s ease;
        }
        
        .info-row:hover {
            background: var(--light-yellow);
            margin: 0 -25px;
            padding: 18px 25px;
            border-radius: 8px;
        }
        
        .info-row:last-child {
            border-bottom: none;
        }
        
        .info-label {
            font-weight: 700;
            color: var(--primary-blue);
        }
        
        .info-value {
            color: #374151;
            font-weight: 500;
        }
        
        .status-badge {
            background: linear-gradient(135deg, #10b981, #059669) !important;
            color: white;
            padding: 10px 18px;
            border-radius: 25px;
            font-size: 14px;
            font-weight: 600;
            border: 2px solid var(--accent-yellow);
        }
        
        .role-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            border: 2px solid var(--accent-yellow);
        }
        
        .bg-danger {
            background: linear-gradient(135deg, #ef4444, #dc2626) !important;
            color: white !important;
        }
        
        .bg-warning {
            background: var(--accent-yellow) !important;
            color: var(--primary-blue) !important;
        }
        
        .bg-primary {
            background: linear-gradient(135deg, var(--light-blue), var(--primary-blue)) !important;
            color: white !important;
        }
        
        .btn-info {
            background: var(--light-blue);
            border: 2px solid var(--accent-yellow);
            color: white;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-info:hover {
            background: var(--primary-blue);
            border-color: var(--accent-yellow);
            color: white;
            transform: translateY(-2px);
        }
        
        .btn-warning {
            background: var(--accent-yellow);
            border: 2px solid var(--primary-blue);
            color: var(--primary-blue);
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-warning:hover {
            background: #f59e0b;
            border-color: var(--primary-blue);
            color: var(--primary-blue);
            transform: translateY(-2px);
        }
        
        .btn-secondary {
            background: #6b7280;
            border: 2px solid var(--accent-yellow);
            color: white;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-secondary:hover {
            background: #4b5563;
            border-color: var(--accent-yellow);
            color: white;
            transform: translateY(-2px);
        }
        
        .fade-in {
            animation: fadeIn 0.6s ease-in;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="top-bar d-flex justify-content-between align-items-center fade-in">
            <div>
                <a href="manage_users.php" class="btn btn-custom-back me-3">
                    <i class="fas fa-arrow-left"></i> Back to Users
                </a>
                <h4 class="d-inline-block mb-0"><i class="fas fa-user-circle"></i> User Profile</h4>
            </div>
            <div>
                <button class="btn btn-custom-edit me-2" onclick="editUser(<?php echo $user['id']; ?>)">
                    <i class="fas fa-edit"></i> Edit User
                </button>
                <button class="btn btn-custom-delete" onclick="deleteUser(<?php echo $user['id']; ?>)">
                    <i class="fas fa-trash"></i> Delete User
                </button>
            </div>
        </div>

        <div class="user-card text-center fade-in">
            <div class="user-avatar">
                <?php if (!empty($user['profile_picture']) && file_exists('../uploads/profile_pictures/' . $user['profile_picture'])): ?>
                    <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                         alt="<?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?>">
                <?php else: ?>
                    <div class="default-avatar">
                        <?php echo strtoupper(substr($user['full_name'] ?? $user['username'], 0, 1)); ?>
                    </div>
                <?php endif; ?>
            </div>
            <h3><?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?></h3>
            <p class="text-muted">@<?php echo htmlspecialchars($user['username']); ?></p>
        </div>

        <div class="row">
            <div class="col-md-8">
                <div class="card fade-in">
                    <div class="card-header">
                        <h5><i class="fas fa-user"></i> Personal Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-user-tag"></i> Username:</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['username']); ?></span>
                        </div>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-id-card"></i> Full Name:</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['full_name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-envelope"></i> Email:</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['email'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-phone"></i> Phone:</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['phone'] ?? 'N/A'); ?></span>
                        </div>
                        <?php if ($user['role'] === 'student' || $user['role'] === 'advisor'): ?>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-id-badge"></i> ORCID:</span>
                            <span class="info-value">
                                <?php if (!empty($user['orcid'])): ?>
                                    <a href="https://orcid.org/<?php echo htmlspecialchars($user['orcid']); ?>" 
                                       target="_blank" class="text-decoration-none">
                                        <?php echo htmlspecialchars($user['orcid']); ?>
                                        <i class="fas fa-external-link-alt ms-1" style="font-size: 12px;"></i>
                                    </a>
                                <?php else: ?>
                                    N/A
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php endif; ?>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-lock"></i> Password:</span>
                            <span class="info-value">
                                <span id="password-display-<?php echo $user['id']; ?>" style="font-family: monospace;">
                                    <?php echo str_repeat('•', 8); ?>
                                </span>
                                <button type="button" class="btn btn-sm btn-outline-secondary ms-2" 
                                        onclick="togglePassword(<?php echo $user['id']; ?>)" 
                                        id="toggle-btn-<?php echo $user['id']; ?>">
                                    <i class="fas fa-eye"></i> Show
                                </button>
                                <span id="actual-password-<?php echo $user['id']; ?>" style="display: none;">
                                    <?php echo htmlspecialchars($user['password']); ?>
                                </span>
                            </span>
                        </div>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-user-shield"></i> Role:</span>
                            <span class="info-value">
                                <span class="role-badge bg-<?php 
                                    echo $user['role'] === 'admin' ? 'danger' : 
                                        ($user['role'] === 'panelist' ? 'warning' : 'primary'); 
                                ?>">
                                    <?php 
                                    if ($user['role'] === 'coordinator') {
                                        echo 'SUBJECT TEACHER';
                                    } else {
                                        echo ucfirst(htmlspecialchars($user['role']));
                                    }
                                    ?>
                                </span>
                            </span>
                        </div>
                        <?php if ($user['role'] === 'coordinator'): ?>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-graduation-cap"></i> Program/Course:</span>
                            <span class="info-value">
                                <?php if (!empty($user['coordinator_course_code'])): ?>
                                    <?php echo htmlspecialchars($user['coordinator_course_code']); ?>
                                    <?php if (!empty($user['coordinator_course_name'])): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($user['coordinator_course_name']); ?></small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-warning">Not assigned</span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php endif; ?>
                        <?php if ($user['role'] === 'dean'): ?>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-building"></i> Department:</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['department_name'] ?? 'Not assigned'); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($user['role'] === 'student'): ?>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-building"></i> Department:</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['department_name'] ?? 'Not assigned'); ?></span>
                        </div>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-graduation-cap"></i> Course:</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['course_code'] ?? 'Not assigned'); ?></span>
                        </div>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-calendar"></i> Academic Year:</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['academic_year'] ?? 'Not assigned'); ?></span>
                        </div>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-users"></i> Section:</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['section'] ?? 'Not assigned'); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if (isset($user['position']) && !empty($user['position'])): ?>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-briefcase"></i> Position:</span>
                            <span class="info-value"><?php echo htmlspecialchars($user['position']); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card fade-in">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-line"></i> Account Status</h5>
                    </div>
                    <div class="card-body">
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-toggle-on"></i> Status:</span>
                            <span class="info-value">
                                <span class="status-badge">
                                    <i class="fas fa-circle" style="font-size: 8px;"></i>
                                    Active
                                </span>
                            </span>
                        </div>
                        <div class="info-row d-flex justify-content-between">
                            <span class="info-label"><i class="fas fa-calendar-plus"></i> Created:</span>
                            <span class="info-value"><?php 
                                echo isset($user['created_at']) ? 
                                    date('M d, Y', strtotime($user['created_at'])) : 'Unknown'; 
                            ?></span>
                        </div>
                        
                    </div>
                </div>

                

    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editUser(userId) {
            // Redirect to edit page or open modal
            window.location.href = `edit_user.php?id=${userId}`;
        }

        function deleteUser(userId) {
            if (confirm('Are you sure you want to delete this user? This action cannot be undone.')) {
                $.ajax({
                    url: 'delete_user.php',
                    method: 'POST',
                    data: { id: userId },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            alert('User deleted successfully');
                            window.location.href = 'manage_users.php';
                        } else {
                            alert(response.message || 'Error deleting user');
                        }
                    },
                    error: function() {
                        alert('Error occurred while deleting user');
                    }
                });
            }
        }

        function resetPassword(userId) {
            if (confirm('Are you sure you want to reset this user\'s password?')) {
                $.ajax({
                    url: 'reset_password.php',
                    method: 'POST',
                    data: { id: userId },
                    dataType: 'json',
                    success: function(response) {
                        if (response.success) {
                            alert('Password reset successfully. New password: ' + response.new_password);
                        } else {
                            alert(response.message || 'Error resetting password');
                        }
                    },
                    error: function() {
                        alert('Error occurred while resetting password');
                    }
                });
            }
        }

        function viewActivity(userId) {
            // Redirect to activity log page
            window.location.href = `user_activity.php?id=${userId}`;
        }
        
        function togglePassword(userId) {
            const passwordDisplay = document.getElementById(`password-display-${userId}`);
            const actualPassword = document.getElementById(`actual-password-${userId}`);
            const toggleBtn = document.getElementById(`toggle-btn-${userId}`);
            
            if (passwordDisplay.style.display === 'none') {
                // Hide password
                passwordDisplay.style.display = 'inline';
                actualPassword.style.display = 'none';
                toggleBtn.innerHTML = '<i class="fas fa-eye"></i> Show';
            } else {
                // Show password
                passwordDisplay.style.display = 'none';
                actualPassword.style.display = 'inline';
                toggleBtn.innerHTML = '<i class="fas fa-eye-slash"></i> Hide';
            }
        }
        
        // Add smooth animations on load
        document.addEventListener('DOMContentLoaded', function() {
            const elements = document.querySelectorAll('.fade-in');
            elements.forEach((el, index) => {
                el.style.animationDelay = `${index * 0.1}s`;
            });
        });
    </script>
</body>
</html>