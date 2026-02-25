<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'dean') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Update user activity on each page load
if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get dean's information
$stmt = $conn->prepare("
    SELECT u.*, d.name as department_name 
    FROM users u 
    LEFT JOIN departments d ON u.department = d.id 
    WHERE u.id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$dean_info = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $full_name = trim($_POST['full_name']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']);
        
        try {
            $stmt = $conn->prepare("
                UPDATE users 
                SET full_name = ?, email = ?, phone = ?
                WHERE id = ?
            ");
            $stmt->execute([$full_name, $email, $phone, $_SESSION['user_id']]);
            
            $success_message = "Profile updated successfully!";
            
            // Refresh data
            $stmt = $conn->prepare("
                SELECT u.*, d.name as department_name 
                FROM users u 
                LEFT JOIN departments d ON u.department = d.id 
                WHERE u.id = ?
            ");
            $stmt->execute([$_SESSION['user_id']]);
            $dean_info = $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (PDOException $e) {
            $error_message = "Error updating profile: " . $e->getMessage();
        }
    }
    
    // Handle password change
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validate current password
        if (password_verify($current_password, $dean_info['password'])) {
            if ($new_password === $confirm_password) {
                if (strlen($new_password) >= 6) {
                    try {
                        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                        $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                        $stmt->execute([$hashed_password, $_SESSION['user_id']]);
                        
                        $password_success = "Password changed successfully!";
                    } catch (PDOException $e) {
                        $password_error = "Error changing password: " . $e->getMessage();
                    }
                } else {
                    $password_error = "New password must be at least 6 characters long.";
                }
            } else {
                $password_error = "New passwords do not match.";
            }
        } else {
            $password_error = "Current password is incorrect.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dean Profile - Research Management System</title>
    <!-- Favicon -->
    <link rel="icon" href="../assets/images/mmaci_logo.png" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --light-blue: #f0f7ff;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef9e7;
            --dark-yellow: #f59e0b;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-light: #e5e7eb;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            --gradient-primary: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            --gradient-success: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            --gradient-warning: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            font-family: 'Inter', sans-serif;
            color: var(--text-dark);
            min-height: 100vh;
        }

        .back-button {
            position: fixed;
            top: 2rem;
            left: 2rem;
            background: var(--white);
            color: var(--primary-blue);
            padding: 1rem 1.5rem;
            border-radius: 15px;
            text-decoration: none;
            font-weight: 700;
            box-shadow: var(--shadow-lg);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            z-index: 1000;
            border: 2px solid var(--border-light);
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-3px);
            box-shadow: var(--shadow-xl);
        }

        .profile-container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 2rem;
            margin-top: 5rem;
        }

        .profile-header {
            background: var(--white);
            border-radius: 20px;
            padding: 3rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-light);
            position: relative;
            overflow: hidden;
        }

        .profile-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-primary);
        }

        .profile-avatar {
            width: 140px;
            height: 140px;
            border-radius: 50%;
            background: var(--gradient-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3.5rem;
            margin: 0 auto 2rem;
            position: relative;
            box-shadow: var(--shadow-lg);
            overflow: hidden;
            cursor: pointer;
        }

        .profile-avatar::after {
            content: '';
            position: absolute;
            inset: -3px;
            border-radius: 50%;
            padding: 3px;
            background: linear-gradient(45deg, var(--primary-blue), var(--secondary-blue), var(--accent-yellow));
            mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
            mask-composite: exclude;
        }

        .profile-avatar img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
        .profile-upload-overlay { position: absolute; inset: 0; background: rgba(0,0,0,0.6); display: flex; flex-direction: column; align-items: center; justify-content: center; opacity: 0; transition: opacity 0.3s ease; color: #fff; border-radius: 50%; }
        .profile-avatar:hover .profile-upload-overlay { opacity: 1; }
        .profile-upload-overlay i { font-size: 1.5rem; margin-bottom: 0.5rem; }
        #profilePictureInput { display: none; }

        .profile-card {
            background: var(--white);
            border-radius: 20px;
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-light);
            position: relative;
            overflow: hidden;
        }

        .profile-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--gradient-primary);
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--text-dark);
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .card-title i {
            color: var(--primary-blue);
        }

        .form-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-label i {
            color: var(--primary-blue);
            width: 20px;
        }

        .form-control, .form-select {
            border-radius: 12px;
            border: 2px solid var(--border-light);
            padding: 1rem;
            transition: all 0.3s ease;
            font-weight: 500;
            background: var(--light-gray);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.25rem rgba(30, 64, 175, 0.15);
            transform: translateY(-2px);
            background: var(--white);
        }

        .form-control[readonly] {
            background: var(--light-blue);
            color: var(--text-light);
        }

        .btn {
            border-radius: 12px;
            font-weight: 700;
            padding: 1rem 2rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            position: relative;
            overflow: hidden;
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s;
        }

        .btn:hover::before {
            left: 100%;
        }

        .btn-primary {
            background: var(--gradient-primary);
            border: 2px solid transparent;
            color: var(--white);
        }

        .btn-primary:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .btn-warning {
            background: var(--gradient-warning);
            border: 2px solid transparent;
            color: var(--white);
        }

        .btn-warning:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .btn-outline-secondary {
            border: 2px solid var(--border-light);
            color: var(--text-light);
            background: transparent;
        }

        .btn-outline-secondary:hover {
            background: var(--text-light);
            color: var(--white);
            transform: translateY(-3px);
        }

        .alert {
            border-radius: 15px;
            padding: 1.25rem;
            margin-bottom: 2rem;
            border: none;
            font-weight: 600;
        }

        .alert-success {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1) 0%, rgba(52, 211, 153, 0.1) 100%);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .alert-danger {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.1) 0%, rgba(248, 113, 113, 0.1) 100%);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        .info-badge {
            background: var(--light-blue);
            color: var(--primary-blue);
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.9rem;
            font-weight: 600;
            display: inline-block;
        }

        .password-strength {
            margin-top: 0.5rem;
            font-size: 0.85rem;
        }

        .strength-weak { color: var(--danger); }
        .strength-medium { color: var(--warning); }
        .strength-strong { color: var(--success); }

        .nav-tabs {
            border: none;
            margin-bottom: 2rem;
        }

        .nav-tabs .nav-link {
            border: none;
            border-radius: 12px;
            margin-right: 0.5rem;
            padding: 1rem 1.5rem;
            font-weight: 600;
            color: var(--text-light);
            background: var(--light-gray);
            transition: all 0.3s ease;
        }

        .nav-tabs .nav-link.active {
            background: var(--gradient-primary);
            color: var(--white);
        }

        .nav-tabs .nav-link:hover {
            background: var(--light-blue);
            color: var(--primary-blue);
        }

        @media (max-width: 768px) {
            .profile-container {
                padding: 1rem;
                margin-top: 4rem;
            }

            .profile-header, .profile-card {
                padding: 2rem;
            }

            .back-button {
                top: 1rem;
                left: 1rem;
                padding: 0.75rem 1rem;
            }

            .profile-avatar {
                width: 120px;
                height: 120px;
                font-size: 3rem;
            }
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
    </a>

    <div class="profile-container">
        <!-- Profile Header -->
        <div class="profile-header">
            <div class="text-center">
                <div class="profile-avatar" onclick="document.getElementById('profilePictureInput').click()">
                    <?php if (!empty($dean_info['profile_picture']) && file_exists('../uploads/profile_pictures/' . $dean_info['profile_picture'])): ?>
                        <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($dean_info['profile_picture']); ?>" alt="<?php echo htmlspecialchars($dean_info['full_name']); ?>">
                    <?php else: ?>
                        <i class="fas fa-user-tie"></i>
                    <?php endif; ?>
                    <div class="profile-upload-overlay">
                        <i class="fas fa-camera"></i>
                        <span>Change Photo</span>
                    </div>
                    <input type="file" id="profilePictureInput" name="profile_picture" accept="image/*">
                </div>
                <h1 class="mb-2"><?php echo htmlspecialchars($dean_info['full_name']); ?></h1>
                <div class="info-badge mb-3">
                    <i class="fas fa-graduation-cap me-2"></i>
                    Dean - <?php echo htmlspecialchars($dean_info['department_name'] ?? 'No Department Assigned'); ?>
                </div>
                <p class="text-muted mb-0">
                    <i class="fas fa-calendar me-2"></i>
                    Member since <?php echo date('F Y', strtotime($dean_info['created_at'] ?? 'now')); ?>
                </p>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <ul class="nav nav-tabs" id="profileTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" data-bs-target="#profile" type="button" role="tab">
                    <i class="fas fa-user me-2"></i>Profile Information
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="password-tab" data-bs-toggle="tab" data-bs-target="#password" type="button" role="tab">
                    <i class="fas fa-lock me-2"></i>Change Password
                </button>
            </li>
        </ul>

        <div class="tab-content" id="profileTabsContent">
            <!-- Profile Information Tab -->
            <div class="tab-pane fade show active" id="profile" role="tabpanel">
                <div class="profile-card">
                    <h3 class="card-title">
                        <i class="fas fa-user-edit"></i>
                        Profile Information
                    </h3>

                    <?php if (isset($success_message)): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $success_message; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($error_message)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle me-2"></i>
                            <?php echo $error_message; ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <input type="hidden" name="update_profile" value="1">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-4">
                                    <label class="form-label">
                                        <i class="fas fa-user"></i>
                                        Full Name *
                                    </label>
                                    <input type="text" class="form-control" name="full_name" 
                                           value="<?php echo htmlspecialchars($dean_info['full_name']); ?>" 
                                           required placeholder="Enter your full name">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-4">
                                    <label class="form-label">
                                        <i class="fas fa-envelope"></i>
                                        Email Address
                                    </label>
                                    <input type="email" class="form-control" name="email" 
                                           value="<?php echo htmlspecialchars($dean_info['email']); ?>"
                                           placeholder="Enter your email address">
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-4">
                                    <label class="form-label">
                                        <i class="fas fa-phone"></i>
                                        Phone Number
                                    </label>
                                    <input type="text" class="form-control" name="phone" 
                                           value="<?php echo htmlspecialchars($dean_info['phone']); ?>"
                                           placeholder="Enter your phone number">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-4">
                                    <label class="form-label">
                                        <i class="fas fa-id-card"></i>
                                        Username
                                    </label>
                                    <input type="text" class="form-control" 
                                           value="<?php echo htmlspecialchars($dean_info['username']); ?>" 
                                           readonly>
                                    <small class="text-muted">Username cannot be changed</small>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-4">
                                    <label class="form-label">
                                        <i class="fas fa-building"></i>
                                        Department
                                    </label>
                                    <input type="text" class="form-control" 
                                           value="<?php echo htmlspecialchars($dean_info['department_name'] ?? 'Not Assigned'); ?>" 
                                           readonly>
                                    <small class="text-muted">Contact administrator to change department</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-4">
                                    <label class="form-label">
                                        <i class="fas fa-user-tag"></i>
                                        Role
                                    </label>
                                    <input type="text" class="form-control" 
                                           value="Dean" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="text-center">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="fas fa-save me-2"></i>
                                Update Profile
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Change Password Tab -->
            <div class="tab-pane fade" id="password" role="tabpanel">
                <div class="profile-card">
                    <h3 class="card-title">
                        <i class="fas fa-shield-alt"></i>
                        Change Password
                    </h3>

                    <?php if (isset($password_success)): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $password_success; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($password_error)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle me-2"></i>
                            <?php echo $password_error; ?>
                        </div>
                    <?php endif; ?>

                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Password Requirements:</strong>
                        <ul class="mb-0 mt-2">
                            <li>Minimum 6 characters long</li>
                            <li>Use a combination of letters, numbers, and symbols for better security</li>
                            <li>Avoid using personal information</li>
                        </ul>
                    </div>

                    <form method="POST" id="passwordForm">
                        <input type="hidden" name="change_password" value="1">
                        
                        <div class="mb-4">
                            <label class="form-label">
                                <i class="fas fa-lock"></i>
                                Current Password *
                            </label>
                            <div class="position-relative">
                                <input type="password" class="form-control" name="current_password" 
                                       id="currentPassword" required placeholder="Enter your current password">
                                <button type="button" class="btn btn-outline-secondary position-absolute end-0 top-0 h-100" 
                                        onclick="togglePassword('currentPassword', this)" style="border-radius: 0 12px 12px 0;">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">
                                <i class="fas fa-key"></i>
                                New Password *
                            </label>
                            <div class="position-relative">
                                <input type="password" class="form-control" name="new_password" 
                                       id="newPassword" required placeholder="Enter your new password"
                                       onkeyup="checkPasswordStrength(this.value)">
                                <button type="button" class="btn btn-outline-secondary position-absolute end-0 top-0 h-100" 
                                        onclick="togglePassword('newPassword', this)" style="border-radius: 0 12px 12px 0;">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div id="passwordStrength" class="password-strength"></div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">
                                <i class="fas fa-check-double"></i>
                                Confirm New Password *
                            </label>
                            <div class="position-relative">
                                <input type="password" class="form-control" name="confirm_password" 
                                       id="confirmPassword" required placeholder="Confirm your new password"
                                       onkeyup="checkPasswordMatch()">
                                <button type="button" class="btn btn-outline-secondary position-absolute end-0 top-0 h-100" 
                                        onclick="togglePassword('confirmPassword', this)" style="border-radius: 0 12px 12px 0;">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div id="passwordMatch" class="password-strength"></div>
                        </div>

                        <div class="text-center">
                            <button type="submit" class="btn btn-warning btn-lg">
                                <i class="fas fa-shield-alt me-2"></i>
                                Change Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Profile picture upload
        (function(){
            const input = document.getElementById('profilePictureInput');
            if (!input) return;
            input.addEventListener('change', function(e){
                const file = e.target.files[0];
                if (!file) return;
                if (!file.type.startsWith('image/')) { alert('Please select a valid image file.'); return; }
                if (file.size > 2 * 1024 * 1024) { alert('File size must be less than 2MB.'); return; }
                const formData = new FormData();
                formData.append('profile_picture', file);
                fetch('../admin/upload_profile_picture.php', { method: 'POST', body: formData })
                    .then(r => r.json())
                    .then(d => { if (d.success) { location.reload(); } else { alert(d.message || 'Upload failed'); } })
                    .catch(() => alert('Upload failed'));
            });
        })();

        // Toggle password visibility
        function togglePassword(inputId, button) {
            const input = document.getElementById(inputId);
            const icon = button.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // Check password strength
        function checkPasswordStrength(password) {
            const strengthDiv = document.getElementById('passwordStrength');
            let strength = 0;
            let message = '';
            let className = '';

            if (password.length >= 6) strength++;
            if (password.match(/[a-z]/)) strength++;
            if (password.match(/[A-Z]/)) strength++;
            if (password.match(/[0-9]/)) strength++;
            if (password.match(/[^a-zA-Z0-9]/)) strength++;

            switch (strength) {
                case 0:
                case 1:
                    message = 'Very Weak';
                    className = 'strength-weak';
                    break;
                case 2:
                    message = 'Weak';
                    className = 'strength-weak';
                    break;
                case 3:
                    message = 'Medium';
                    className = 'strength-medium';
                    break;
                case 4:
                    message = 'Strong';
                    className = 'strength-strong';
                    break;
                case 5:
                    message = 'Very Strong';
                    className = 'strength-strong';
                    break;
            }

            strengthDiv.innerHTML = `<i class="fas fa-shield-alt me-1"></i>Password Strength: <span class="${className}">${message}</span>`;
        }

        // Check password match
        function checkPasswordMatch() {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            const matchDiv = document.getElementById('passwordMatch');

            if (confirmPassword === '') {
                matchDiv.innerHTML = '';
                return;
            }

            if (newPassword === confirmPassword) {
                matchDiv.innerHTML = '<i class="fas fa-check me-1 strength-strong"></i><span class="strength-strong">Passwords match</span>';
            } else {
                matchDiv.innerHTML = '<i class="fas fa-times me-1 strength-weak"></i><span class="strength-weak">Passwords do not match</span>';
            }
        }

        // Form validation
        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;

            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('New passwords do not match!');
                return false;
            }

            if (newPassword.length < 6) {
                e.preventDefault();
                alert('New password must be at least 6 characters long!');
                return false;
            }
        });

        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(function() {
                    alert.remove();
                }, 500);
            });
        }, 5000);
    </script>
</body>
</html>