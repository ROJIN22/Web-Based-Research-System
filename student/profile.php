<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get user profile information
$stmt = $conn->prepare("
    SELECT u.*, 
           rg.group_name,
           rg.research_title
    FROM users u
    LEFT JOIN group_members gm ON u.id = gm.user_id
    LEFT JOIN research_groups rg ON gm.group_id = rg.id
    WHERE u.id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle profile update and password change
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Check if this is a password change request
        if (isset($_POST['change_password'])) {
            // Password change logic
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            
            // Validate current password (plain text comparison)
            if ($current_password !== $user['password']) {
                throw new Exception("Current password is incorrect");
            }
            
            // Validate new password
            if (strlen($new_password) < 6) {
                throw new Exception("New password must be at least 6 characters long");
            }
            
            // Validate password confirmation
            if ($new_password !== $confirm_password) {
                throw new Exception("New password and confirmation do not match");
            }
            
            // Update password in database (store as plain text)
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$new_password, $_SESSION['user_id']]);
            
            $_SESSION['success'] = "Password changed successfully!";
            header("Location: profile.php");
            exit;
        } else {
            // Regular profile update logic
            // Validate email format
            if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid email format");
            }

            // Check if email already exists (except for current user)
            $stmt = $conn->prepare("
                SELECT id FROM users 
                WHERE email = ? AND id != ?
            ");
            $stmt->execute([$_POST['email'], $_SESSION['user_id']]);
            if ($stmt->fetch()) {
                throw new Exception("This email is already in use by another user");
            }

            // Validate ORCID format if provided
            if (!empty($_POST['orcid'])) {
                $orcid = $_POST['orcid'];
                // ORCID format: 0000-0000-0000-0000
                if (!preg_match('/^\d{4}-\d{4}-\d{4}-\d{3}[\dX]$/', $orcid)) {
                    throw new Exception("Invalid ORCID format. Please use format: 0000-0000-0000-0000");
                }
            }

            // Update profile
            $stmt = $conn->prepare("
                UPDATE users 
                SET full_name = ?,
                    email = ?,
                    phone = ?,
                    orcid = ?
                WHERE id = ?
            ");
            
            $stmt->execute([
                $_POST['full_name'],
                $_POST['email'],
                $_POST['phone'],
                $_POST['orcid'] ?? null,
                $_SESSION['user_id']
            ]);

            $_SESSION['success'] = "Profile updated successfully!";
            header("Location: profile.php");
            exit;
        }
    } catch (PDOException $e) {
        $_SESSION['error'] = "Database error: " . $e->getMessage();
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --light-blue: #3b82f6;
            --accent-yellow: #fbbf24;
            --dark-yellow: #f59e0b;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --medium-gray: #64748b;
            --dark-gray: #1e293b;
            --success-green: #10b981;
            --error-red: #ef4444;
            --shadow-light: rgba(30, 64, 175, 0.1);
            --shadow-medium: rgba(30, 64, 175, 0.2);
            --shadow-heavy: rgba(30, 64, 175, 0.3);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-gray) 0%, #e2e8f0 100%);
            min-height: 100vh;
            color: var(--dark-gray);
            line-height: 1.6;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            padding: 2rem 1rem;
        }

        /* Header Section */
        .page-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            color: var(--pure-white);
            padding: 2rem;
            border-radius: 20px;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px var(--shadow-medium);
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: radial-gradient(circle, var(--accent-yellow) 0%, transparent 70%);
            opacity: 0.1;
            border-radius: 50%;
            transform: translate(50%, -50%);
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--pure-white);
            text-decoration: none;
            font-weight: 500;
            padding: 0.75rem 1.5rem;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            margin-bottom: 1rem;
        }

        .back-button:hover {
            color: var(--dark-gray);
            background: var(--accent-yellow);
            transform: translateX(-5px);
            box-shadow: 0 5px 20px rgba(251, 191, 36, 0.3);
        }

        /* Password Change Section */
        .password-change-section {
            background: var(--pure-white);
            border-radius: 25px;
            padding: 3rem;
            box-shadow: 0 20px 60px var(--shadow-light);
            border: 1px solid rgba(30, 64, 175, 0.1);
            position: relative;
            overflow: hidden;
            animation: fadeInUp 0.6s ease-out 0.2s both;
        }
        
        .password-change-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--dark-yellow) 0%, var(--accent-yellow) 100%);
        }
        
        .section-header {
            margin-bottom: 2rem;
            text-align: center;
        }
        
        .section-title {
            color: var(--dark-gray);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        
        .section-subtitle {
            color: var(--medium-gray);
            margin: 0;
        }
        
        .btn-warning {
            background: linear-gradient(135deg, var(--accent-yellow) 0%, var(--dark-yellow) 100%);
            border: none;
            color: var(--dark-gray);
            font-weight: 600;
            padding: 0.75rem 2rem;
            border-radius: 50px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        
        .btn-warning::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s;
        }
        
        .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(251, 191, 36, 0.3);
            color: var(--dark-gray);
        }
        
        .btn-warning:hover::before {
            left: 100%;
        }

        .page-title {
            font-size: 2rem;
            font-weight: 700;
            margin: 0;
        }

        .page-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-top: 0.5rem;
        }

        /* Alert Messages */
        .alert {
            border: none;
            border-radius: 15px;
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
            font-weight: 500;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            animation: slideInDown 0.5s ease-out;
        }

        .alert-success {
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
            color: #065f46;
            border-left: 4px solid var(--success-green);
        }

        .alert-danger {
            background: linear-gradient(135deg, #fef2f2 0%, #fecaca 100%);
            color: #991b1b;
            border-left: 4px solid var(--error-red);
        }

        /* Profile Card */
        .profile-card {
            background: var(--pure-white);
            border-radius: 25px;
            padding: 3rem;
            box-shadow: 0 20px 60px var(--shadow-light);
            border: 1px solid rgba(30, 64, 175, 0.1);
            position: relative;
            overflow: hidden;
            animation: fadeInUp 0.6s ease-out;
        }

        .profile-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue) 0%, var(--accent-yellow) 100%);
        }

        /* Profile Header */
        .profile-header {
            text-align: center;
            margin-bottom: 3rem;
            position: relative;
        }

        .profile-avatar {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            margin: 0 auto 1.5rem;
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 4rem;
            color: var(--pure-white);
            box-shadow: 0 15px 40px var(--shadow-medium);
            border: 6px solid var(--pure-white);
            position: relative;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
            overflow: hidden;
        }

        .profile-upload-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.3s ease;
            border-radius: 50%;
            color: white;
            font-size: 1rem;
            font-weight: 600;
        }

        .profile-avatar:hover .profile-upload-overlay {
            opacity: 1;
        }

        .profile-upload-overlay i {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
        }

        #profilePictureInput {
            display: none;
        }

        .upload-progress {
            width: 100%;
            height: 4px;
            background: #e2e8f0;
            border-radius: 2px;
            margin-top: 1rem;
            overflow: hidden;
            display: none;
        }

        .upload-progress-bar {
            height: 100%;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow));
            width: 0%;
            transition: width 0.3s ease;
        }

        .profile-avatar::after {
            content: '';
            position: absolute;
            top: -3px;
            left: -3px;
            right: -3px;
            bottom: -3px;
            background: linear-gradient(45deg, var(--accent-yellow), var(--primary-blue));
            border-radius: 50%;
            z-index: -1;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .profile-avatar:hover {
            transform: scale(1.05) rotate(5deg);
            box-shadow: 0 20px 50px var(--shadow-heavy);
        }

        .profile-avatar:hover::after {
            opacity: 1;
        }

        .profile-name {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark-gray);
            margin-bottom: 0.5rem;
        }

        .profile-group {
            color: var(--primary-blue);
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 0.25rem;
        }

        .profile-research {
            color: var(--medium-gray);
            font-style: italic;
        }

        /* Form Styling */
        .form-section {
            margin-top: 2rem;
        }

        .form-label {
            color: var(--dark-gray);
            font-weight: 600;
            margin-bottom: 0.5rem;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-control {
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: 0.875rem 1rem;
            font-size: 1rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: var(--pure-white);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px var(--shadow-light), 0 4px 12px rgba(0, 0, 0, 0.1);
            transform: translateY(-2px);
            outline: none;
        }

        .form-control:hover {
            border-color: var(--light-blue);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        /* Button Styling */
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            border: none;
            padding: 0.875rem 2rem;
            font-weight: 600;
            font-size: 1rem;
            border-radius: 12px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 15px var(--shadow-light);
            position: relative;
            overflow: hidden;
        }

        .btn-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px var(--shadow-medium);
        }

        .btn-primary:hover::before {
            left: 100%;
        }

        .btn-primary:active {
            transform: translateY(0);
        }

        /* Form Row Styling */
        .form-row {
            margin-bottom: 1.5rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        /* Action Section */
        .action-section {
            margin-top: 3rem;
            padding-top: 2rem;
            border-top: 1px solid #e2e8f0;
            text-align: right;
        }

        /* Animations */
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

        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes pulse {
            0%, 100% {
                box-shadow: 0 15px 40px var(--shadow-medium);
            }
            50% {
                box-shadow: 0 20px 50px var(--shadow-heavy);
            }
        }

        .profile-avatar {
            animation: pulse 3s ease-in-out infinite;
        }

        /* Form field staggered animation */
        .form-group:nth-child(1) { animation: fadeInUp 0.6s ease-out 0.1s both; }
        .form-group:nth-child(2) { animation: fadeInUp 0.6s ease-out 0.2s both; }
        .form-group:nth-child(3) { animation: fadeInUp 0.6s ease-out 0.3s both; }
        .form-group:nth-child(4) { animation: fadeInUp 0.6s ease-out 0.4s both; }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 1rem;
            }

            .page-header {
                padding: 1.5rem;
                text-align: center;
            }

            .page-title {
                font-size: 1.5rem;
            }

            .profile-card {
                padding: 2rem 1.5rem;
            }

            .profile-avatar {
                width: 120px;
                height: 120px;
                font-size: 3rem;
            }

            .profile-name {
                font-size: 1.5rem;
            }

            .btn-primary {
                width: 100%;
                margin-top: 1rem;
            }

            .action-section {
                text-align: center;
            }
        }

        @media (max-width: 576px) {
            .profile-card {
                padding: 1.5rem 1rem;
            }

            .form-control {
                padding: 0.75rem;
            }
        }

        /* Loading state */
        .btn-primary.loading {
            pointer-events: none;
            opacity: 0.7;
        }

        .btn-primary.loading::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 20px;
            height: 20px;
            margin: -10px 0 0 -10px;
            border: 2px solid transparent;
            border-top: 2px solid var(--pure-white);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <a href="dashboard.php" class="back-button">
                <i class="fas fa-arrow-left"></i>
                <span>Back to Dashboard</span>
            </a>
            <h1 class="page-title">
                <i class="fas fa-user-circle me-3"></i>
                My Profile
            </h1>
            <p class="page-subtitle">Manage your personal information and account settings</p>
        </div>

        <!-- Alert Messages -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php 
                    echo $_SESSION['success'];
                    unset($_SESSION['success']);
                ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php 
                    echo $_SESSION['error'];
                    unset($_SESSION['error']);
                ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Profile Card -->
        <div class="profile-card">
            <!-- Profile Header -->
            <div class="profile-header">
                <div class="profile-avatar" id="profileAvatarContainer">
                    <?php if (!empty($user['profile_picture']) && file_exists('../uploads/profile_pictures/' . $user['profile_picture'])): ?>
                        <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                             alt="Profile Picture" 
                             id="profileImage" 
                             style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;">
                    <?php else: ?>
                        <i class="fas fa-user"></i>
                    <?php endif; ?>
                    <div class="profile-upload-overlay" onclick="document.getElementById('profilePictureInput').click()">
                        <i class="fas fa-camera"></i>
                        <span>Change Photo</span>
                    </div>
                </div>
                <h2 class="profile-name"><?php echo htmlspecialchars($user['full_name'] ?? ''); ?></h2>
                <?php if ($user['group_name']): ?>
                    <div class="profile-group">
                        <i class="fas fa-users me-2"></i>
                        <?php echo htmlspecialchars($user['group_name']); ?>
                    </div>
                    <div class="profile-research">
                        <i class="fas fa-flask me-2"></i>
                        <?php echo htmlspecialchars($user['research_title']); ?>
                    </div>
                <?php endif; ?>
            </div>

                        <!-- Profile Picture Upload Form -->
            <form id="profilePictureForm" enctype="multipart/form-data" style="display: none;">
                <input type="file" id="profilePictureInput" name="profile_picture" accept="image/*">
            </form>
            <div class="upload-progress" id="uploadProgress">
                <div class="upload-progress-bar" id="uploadProgressBar"></div>
            </div>

            <!-- Profile Form -->
            <form method="POST" class="form-section" id="profileForm">
                <div class="row form-row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-user text-primary"></i>
                                Full Name
                            </label>
                            <input type="text" class="form-control" name="full_name" 
                                   value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>" 
                                   readonly style="background-color: #f8f9fa; cursor: not-allowed;" 
                                   placeholder="Full Name (Read-only)">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-id-card text-primary"></i>
                                Student ID
                            </label>
                            <input type="text" class="form-control" name="student_id" 
                                   value="<?php echo htmlspecialchars($user['student_id'] ?? ''); ?>" 
                                   readonly style="background-color: #f8f9fa; cursor: not-allowed;" 
                                   placeholder="Student ID (Read-only)">
                        </div>
                    </div>
                </div>

                <div class="row form-row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-envelope text-primary"></i>
                                Email Address
                            </label>
                            <input type="email" class="form-control" name="email" 
                                   value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" 
                                   readonly style="background-color: #f8f9fa; cursor: not-allowed;" 
                                   placeholder="Email Address">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-phone text-primary"></i>
                                Phone Number
                            </label>
                            <input type="tel" class="form-control" name="phone" 
                                   value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" 
                                   readonly style="background-color: #f8f9fa; cursor: not-allowed;" 
                                   placeholder="Phone Number">
                        </div>
                    </div>
                </div>

                 <!-- ORCID Section -->
            <div class="row form-row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fab fa-orcid text-success"></i>
                            ORCID
                            <?php if (!empty($user['orcid'])): ?>
                                <i class="fas fa-lock text-warning ms-1" title="ORCID is locked after being set"></i>
                            <?php endif; ?>
                        </label>
                        <?php if (empty($user['orcid'])): ?>
                            <form method="POST" class="d-flex gap-2">
                                <input type="text" 
                                       name="orcid" 
                                       class="form-control" 
                                       placeholder="0000-0000-0000-0000"
                                       pattern="\d{4}-\d{4}-\d{4}-\d{4}"
                                       title="Please enter ORCID in format: 0000-0000-0000-0000">
                                <button type="submit" name="update_orcid" class="btn btn-primary btn-sm">
                                    <i class="fas fa-save"></i> Save
                                </button>
                            </form>
                            <small class="text-muted">Format: 0000-0000-0000-0000 (Once saved, cannot be changed)</small>
                        <?php else: ?>
                            <div class="d-flex align-items-center">
                                <input type="text" 
                                       class="form-control me-2" 
                                       value="<?php echo htmlspecialchars($user['orcid']); ?>" 
                                       readonly 
                                       style="background-color: #fff3cd; cursor: not-allowed; border-color: #ffc107;">
                                <a href="https://orcid.org/<?php echo htmlspecialchars($user['orcid']); ?>" 
                                   target="_blank" 
                                   class="btn btn-outline-success btn-sm">
                                    <i class="fab fa-orcid"></i> View
                                </a>
                            </div>
                            <small class="text-warning">
                                <i class="fas fa-info-circle"></i> ORCID is permanently locked after being set
                            </small>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

               
            
            <!-- Password Change Section -->
            <div class="password-change-section mt-5">
                <div class="section-header">
                    <h4 class="section-title">
                        <i class="fas fa-lock me-2"></i>
                        Change Password
                    </h4>
                    <p class="section-subtitle">Update your account password for better security</p>
                </div>
                
                <form method="POST" id="passwordChangeForm">
                    <input type="hidden" name="change_password" value="1">
                    
                    <div class="row form-row">
                        <div class="col-md-12">
                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-key text-primary"></i>
                                    Current Password
                                </label>
                                <input type="password" class="form-control" name="current_password" 
                                       required placeholder="Enter your current password">
                            </div>
                        </div>
                    </div>
                    
                    <div class="row form-row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-lock text-primary"></i>
                                    New Password
                                </label>
                                <input type="password" class="form-control" name="new_password" 
                                       id="newPassword" required placeholder="Enter new password" 
                                       minlength="6">
                                <small class="text-muted">Password must be at least 6 characters long</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-lock text-primary"></i>
                                    Confirm New Password
                                </label>
                                <input type="password" class="form-control" name="confirm_password" 
                                       id="confirmPassword" required placeholder="Confirm new password">
                                <div id="passwordMatchMessage" class="mt-1"></div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="action-section">
                        <button type="submit" class="btn btn-warning" id="changePasswordBtn">
                            <i class="fas fa-key me-2"></i>
                            Change Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Profile picture upload functionality
        document.getElementById('profilePictureInput').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;

            // Validate file type
            if (!file.type.startsWith('image/')) {
                alert('Please select a valid image file.');
                return;
            }

            // Validate file size (max 5MB)
            if (file.size > 5 * 1024 * 1024) {
                alert('File size must be less than 5MB.');
                return;
            }

            uploadProfilePicture(file);
        });

        function uploadProfilePicture(file) {
            const formData = new FormData();
            formData.append('profile_picture', file);

            const progressContainer = document.getElementById('uploadProgress');
            const progressBar = document.getElementById('uploadProgressBar');
            
            progressContainer.style.display = 'block';
            progressBar.style.width = '0%';

            fetch('../admin/upload_profile_picture.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                progressBar.style.width = '100%';
                
                setTimeout(() => {
                    if (data.success) {
                        // Update the profile image
                        const profileContainer = document.getElementById('profileAvatarContainer');
                        profileContainer.innerHTML = `
                            <img src="../uploads/profile_pictures/${data.filename}" 
                                 alt="Profile Picture" 
                                 id="profileImage" 
                                 style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;">
                            <div class="profile-upload-overlay" onclick="document.getElementById('profilePictureInput').click()">
                                <i class="fas fa-camera"></i>
                                <span>Change Photo</span>
                            </div>
                        `;
                        
                        // Show success message
                        showAlert('Profile picture updated successfully!', 'success');
                    } else {
                        showAlert(data.message || 'Failed to upload profile picture.', 'danger');
                    }
                    
                    progressContainer.style.display = 'none';
                }, 500);
            })
            .catch(error => {
                console.error('Error:', error);
                showAlert('An error occurred while uploading the profile picture.', 'danger');
                progressContainer.style.display = 'none';
            });
        }

        function showAlert(message, type) {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
            alertDiv.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'} me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            
            const container = document.querySelector('.container');
            const profileCard = document.querySelector('.profile-card');
            container.insertBefore(alertDiv, profileCard);
            
            // Auto-dismiss after 5 seconds
            setTimeout(() => {
                const bsAlert = new bootstrap.Alert(alertDiv);
                bsAlert.close();
            }, 5000);
        }

        // Form submission with loading state
        document.getElementById('profileForm').addEventListener('submit', function() {
            const saveBtn = document.getElementById('saveBtn');
            saveBtn.classList.add('loading');
            saveBtn.innerHTML = '<span>Saving...</span>';
        });

        // Form validation feedback
        const inputs = document.querySelectorAll('.form-control');
        inputs.forEach(input => {
            input.addEventListener('blur', function() {
                if (this.checkValidity()) {
                    this.style.borderColor = 'var(--success-green)';
                } else {
                    this.style.borderColor = 'var(--error-red)';
                }
            });

            input.addEventListener('input', function() {
                this.style.borderColor = '#e2e8f0';
            });
        });

        // Toggle edit functionality
        function toggleEdit() {
            const isEditing = document.getElementById('editBtn').style.display === 'none';
            const inputs = document.querySelectorAll('#profileForm input[type="email"], #profileForm input[type="tel"], #profileForm input[name="orcid"]');
            const editBtn = document.getElementById('editBtn');
            const saveBtn = document.getElementById('saveBtn');
            const cancelBtn = document.getElementById('cancelBtn');

            if (isEditing) {
                // Cancel editing
                inputs.forEach(input => {
                    // Only make ORCID editable if it's empty
                    if (input.name === 'orcid' && input.value.trim() !== '') {
                        return; // Keep ORCID locked if it has a value
                    }
                    input.readOnly = true;
                    input.style.backgroundColor = '#f8f9fa';
                    input.style.cursor = 'not-allowed';
                });
                editBtn.style.display = 'inline-block';
                saveBtn.style.display = 'none';
                cancelBtn.style.display = 'none';
                
                // Reset form to original values
                document.getElementById('profileForm').reset();
                location.reload(); // Reload to get original values
            } else {
                // Start editing
                inputs.forEach(input => {
                    // Only make ORCID editable if it's empty
                    if (input.name === 'orcid' && input.value.trim() !== '') {
                        return; // Keep ORCID locked if it has a value
                    }
                    input.readOnly = false;
                    input.style.backgroundColor = '#ffffff';
                    input.style.cursor = 'text';
                });
                editBtn.style.display = 'none';
                saveBtn.style.display = 'inline-block';
                cancelBtn.style.display = 'inline-block';
            }
        }

        // Auto-dismiss alerts
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                const bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);

        // Password change validation
        document.getElementById('confirmPassword').addEventListener('input', function() {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = this.value;
            const messageDiv = document.getElementById('passwordMatchMessage');
            
            if (confirmPassword.length > 0) {
                if (newPassword === confirmPassword) {
                    messageDiv.innerHTML = '<small class="text-success"><i class="fas fa-check"></i> Passwords match</small>';
                    this.style.borderColor = 'var(--success-green)';
                } else {
                    messageDiv.innerHTML = '<small class="text-danger"><i class="fas fa-times"></i> Passwords do not match</small>';
                    this.style.borderColor = 'var(--error-red)';
                }
            } else {
                messageDiv.innerHTML = '';
                this.style.borderColor = '#e2e8f0';
            }
        });
        
        // Password change form submission
        document.getElementById('passwordChangeForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }
            
            if (newPassword.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long!');
                return false;
            }
            
            const changePasswordBtn = document.getElementById('changePasswordBtn');
            changePasswordBtn.classList.add('loading');
            changePasswordBtn.innerHTML = '<span>Changing Password...</span>';
        });
    </script>
</body>
</html>
