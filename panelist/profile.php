<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get panelist profile information
$stmt = $conn->prepare("
    SELECT u.*, u.role
    FROM users u
    WHERE u.id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle profile picture upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['profile_picture'])) {
    try {
        $uploadDir = '../uploads/profile_pictures/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $file = $_FILES['profile_picture'];
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        $maxSize = 5 * 1024 * 1024; // 5MB
        
        // Validate file type
        if (!in_array($file['type'], $allowedTypes)) {
            throw new Exception("Only JPG, JPEG, PNG, and GIF files are allowed.");
        }
        
        // Validate file size
        if ($file['size'] > $maxSize) {
            throw new Exception("File size must be less than 5MB.");
        }
        
        // Generate unique filename
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = 'profile_' . $_SESSION['user_id'] . '_' . time() . '.' . $extension;
        $targetPath = $uploadDir . $filename;
        
        // Delete old profile picture if exists
        if (!empty($profile['profile_picture']) && file_exists($uploadDir . $profile['profile_picture'])) {
            unlink($uploadDir . $profile['profile_picture']);
        }
        
        // Move uploaded file
        if (move_uploaded_file($file['tmp_name'], $targetPath)) {
            // Update database
            $stmt = $conn->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
            $stmt->execute([$filename, $_SESSION['user_id']]);
            
            // Update session
            $_SESSION['profile_picture'] = $filename;
            
            $_SESSION['success'] = "Profile picture updated successfully!";
            header("Location: profile.php");
            exit;
        } else {
            throw new Exception("Failed to upload file.");
        }
    } catch (Exception $e) {
        $_SESSION['error'] = $e->getMessage();
    }
}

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
            if ($current_password !== $profile['password']) {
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
        } else if (!isset($_FILES['profile_picture'])) {
            // Regular profile update logic
            // Update users table
            $stmt = $conn->prepare("
                UPDATE users 
                SET first_name = ?, last_name = ?, email = ?, phone = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $_POST['first_name'],
                $_POST['last_name'],
                $_POST['email'],
                $_POST['phone'],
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
    <title>Profile - Research Repository System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow: #f8fafc;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-light: #e5e7eb;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --gradient-primary: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            --gradient-accent: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--white) 50%, var(--light-yellow) 100%);
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            padding: 2rem;
            color: var(--text-dark);
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            background: var(--white);
            color: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
            transition: all 0.3s ease;
            z-index: 1000;
            box-shadow: var(--shadow-md);
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateX(-5px);
            box-shadow: var(--shadow-lg);
        }

        .profile-container {
            max-width: 900px;
            margin: 4rem auto 0;
        }

        .profile-card {
            background: var(--white);
            border-radius: 20px;
            box-shadow: var(--shadow-lg);
            overflow: hidden;
            border: 1px solid var(--border-light);
            margin-bottom: 2rem;
        }

        .profile-header {
            background: var(--gradient-primary);
            color: var(--white);
            padding: 3rem 2rem;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .profile-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(180deg); }
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            background: var(--gradient-accent);
            border: 4px solid var(--white);
            border-radius: 50%;
            margin: 0 auto 1.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            z-index: 2;
            box-shadow: var(--shadow-lg);
            cursor: pointer;
            transition: all 0.3s ease;
            overflow: hidden;
        }

        .profile-avatar:hover {
            transform: scale(1.05);
            box-shadow: 0 0 0 4px rgba(251, 191, 36, 0.3);
        }

        .profile-avatar.drag-over {
            border-color: var(--accent-yellow);
            background: rgba(251, 191, 36, 0.2);
            transform: scale(1.1);
        }

        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }

        .profile-avatar i {
            font-size: 3rem;
            color: var(--white);
        }

        .upload-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.3s ease;
            border-radius: 50%;
        }

        .profile-avatar:hover .upload-overlay {
            opacity: 1;
        }

        .upload-text {
            color: var(--white);
            font-size: 0.9rem;
            font-weight: 600;
            text-align: center;
        }

        .profile-name {
            font-size: 1.75rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            position: relative;
            z-index: 2;
        }

        .profile-department {
            font-size: 1.1rem;
            opacity: 0.9;
            position: relative;
            z-index: 2;
        }

        .profile-body {
            padding: 2.5rem;
        }

        .section-title {
            color: var(--primary-blue);
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .section-title i {
            color: var(--accent-yellow);
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-label i {
            color: var(--accent-yellow);
            font-size: 0.9rem;
        }

        .form-control {
            border: 2px solid var(--border-light);
            padding: 0.875rem 1rem;
            border-radius: 12px;
            background: var(--white);
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.25rem rgba(30, 64, 175, 0.1);
            background: var(--light-blue);
        }

        .btn-save {
            background: var(--gradient-primary);
            color: var(--white);
            border: none;
            padding: 1rem 2.5rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-md);
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            background: var(--gradient-accent);
            color: var(--text-dark);
        }

        .btn-warning {
            background: var(--gradient-accent);
            color: var(--text-dark);
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-md);
        }

        .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            background: var(--primary-blue);
            color: var(--white);
        }

        .alert {
            border-radius: 12px;
            border: none;
            padding: 1rem 1.25rem;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 500;
        }

        .alert-success {
            background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
            color: #166534;
            border-left: 4px solid #22c55e;
        }

        .alert-danger {
            background: linear-gradient(135deg, #fef2f2 0%, #fecaca 100%);
            color: #dc2626;
            border-left: 4px solid #ef4444;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }

        .save-section {
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 2px solid var(--border-light);
            text-align: center;
        }

        .password-change-section {
            background: var(--white);
            border-radius: 20px;
            padding: 2.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-light);
            margin-bottom: 2rem;
        }

        .password-change-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--accent-yellow) 0%, var(--primary-blue) 100%);
        }

        .section-header {
            margin-bottom: 2rem;
            text-align: center;
        }

        .section-subtitle {
            color: var(--text-light);
            margin: 0;
        }

        #fileInput {
            display: none;
        }

        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }

            .profile-container {
                margin: 3rem 0 0;
            }

            .profile-header {
                padding: 2rem 1.5rem;
            }

            .profile-avatar {
                width: 100px;
                height: 100px;
            }

            .profile-avatar i {
                font-size: 2.5rem;
            }

            .profile-name {
                font-size: 1.5rem;
            }

            .profile-body {
                padding: 1.5rem;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .btn-save {
                width: 100%;
                justify-content: center;
            }
        }

        @media (max-width: 480px) {
            .back-button {
                position: relative;
                top: 0;
                left: 0;
                margin-bottom: 1rem;
                width: fit-content;
            }

            .profile-container {
                margin: 1rem 0 0;
            }
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i> Back to Dashboard
    </a>

    <div class="profile-container">
        <!-- Alert Messages -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle"></i>
                <?php 
                    echo $_SESSION['success'];
                    unset($_SESSION['success']);
                ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle"></i>
                <?php 
                    echo $_SESSION['error'];
                    unset($_SESSION['error']);
                ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Profile Information Card - Now First -->
        <div class="profile-card">
            <div class="profile-header">
                <div class="profile-avatar" id="profileAvatar">
                    <?php if (!empty($profile['profile_picture']) && file_exists('../uploads/profile_pictures/' . $profile['profile_picture'])): ?>
                        <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($profile['profile_picture']); ?>" alt="Profile Picture">
                    <?php else: ?>
                        <i class="fas fa-user"></i>
                    <?php endif; ?>
                    <div class="upload-overlay">
                        <div class="upload-text">
                            <i class="fas fa-camera"></i><br>
                            Drag & Drop<br>
                            or Click
                        </div>
                    </div>
                </div>
                <h4 class="profile-name"><?php echo htmlspecialchars(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? '')); ?></h4>
                <p class="profile-department">Panelist ID: <?php echo htmlspecialchars($profile['id'] ?? 'N/A'); ?> | Username: <?php echo htmlspecialchars($profile['username'] ?? 'N/A'); ?></p>
            </div>

            <div class="profile-body">
                <h5 class="section-title">
                    <i class="fas fa-edit"></i>
                    Edit Profile Information
                </h5>

                <form method="POST" action="" class="needs-validation" novalidate>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-user"></i>
                                First Name
                            </label>
                            <input type="text" class="form-control" name="first_name" value="<?php echo htmlspecialchars($profile['first_name'] ?? ''); ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-user"></i>
                                Last Name
                            </label>
                            <input type="text" class="form-control" name="last_name" value="<?php echo htmlspecialchars($profile['last_name'] ?? ''); ?>" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-envelope"></i>
                                Email Address
                            </label>
                            <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($profile['email'] ?? ''); ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-phone"></i>
                                Phone Number
                            </label>
                            <input type="tel" class="form-control" name="phone" value="<?php echo htmlspecialchars($profile['phone'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="save-section">
                        <button type="submit" class="btn btn-save">
                            <i class="fas fa-save"></i>
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Password Change Section - Now Last -->
        <div class="password-change-section">
            <div class="section-header">
                <h5 class="section-title">
                    <i class="fas fa-key"></i>
                    Change Password
                </h5>
                <p class="section-subtitle">Update your account password for security</p>
            </div>
            
            <form method="POST" action="" id="passwordForm">
                <input type="hidden" name="change_password" value="1">
                
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-lock"></i>
                            Current Password
                        </label>
                        <input type="password" class="form-control" name="current_password" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-key"></i>
                            New Password
                        </label>
                        <input type="password" class="form-control" name="new_password" minlength="6" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-check-circle"></i>
                        Confirm New Password
                    </label>
                    <input type="password" class="form-control" name="confirm_password" minlength="6" required>
                </div>
                
                <div class="save-section">
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-key"></i>
                        Change Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Hidden file input -->
    <input type="file" id="fileInput" accept="image/*">

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Password confirmation validation
        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            const newPassword = document.querySelector('input[name="new_password"]').value;
            const confirmPassword = document.querySelector('input[name="confirm_password"]').value;
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('New password and confirmation do not match!');
                return false;
            }
        });

        // Profile picture drag and drop functionality
        const profileAvatar = document.getElementById('profileAvatar');
        const fileInput = document.getElementById('fileInput');

        // Click to upload
        profileAvatar.addEventListener('click', function() {
            fileInput.click();
        });

        // File input change handler
        fileInput.addEventListener('change', function(e) {
            if (e.target.files.length > 0) {
                uploadProfilePicture(e.target.files[0]);
            }
        });

        // Drag and drop handlers
        profileAvatar.addEventListener('dragover', function(e) {
            e.preventDefault();
            profileAvatar.classList.add('drag-over');
        });

        profileAvatar.addEventListener('dragleave', function(e) {
            e.preventDefault();
            profileAvatar.classList.remove('drag-over');
        });

        profileAvatar.addEventListener('drop', function(e) {
            e.preventDefault();
            profileAvatar.classList.remove('drag-over');
            
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                uploadProfilePicture(files[0]);
            }
        });

        function uploadProfilePicture(file) {
            // Validate file type
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
            if (!allowedTypes.includes(file.type)) {
                alert('Only JPG, JPEG, PNG, and GIF files are allowed.');
                return;
            }

            // Validate file size (5MB)
            if (file.size > 5 * 1024 * 1024) {
                alert('File size must be less than 5MB.');
                return;
            }

            // Create FormData and upload
            const formData = new FormData();
            formData.append('profile_picture', file);

            // Show loading state
            const originalContent = profileAvatar.innerHTML;
            profileAvatar.innerHTML = '<i class="fas fa-spinner fa-spin" style="font-size: 3rem; color: var(--white);"></i>';

            fetch('profile.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(data => {
                // Reload the page to show the updated profile picture
                window.location.reload();
            })
            .catch(error => {
                console.error('Error:', error);
                profileAvatar.innerHTML = originalContent;
                alert('Failed to upload profile picture. Please try again.');
            });
        }
    </script>
</body>
</html>