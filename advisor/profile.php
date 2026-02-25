<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'advisor') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get user profile information
$stmt = $conn->prepare("
    SELECT u.*, 
           COUNT(DISTINCT rg.id) as assigned_groups
    FROM users u
    LEFT JOIN research_groups rg ON u.id = rg.advisor_id
    WHERE u.id = ?
    GROUP BY u.id
");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle profile update and password change
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Check if this is an ORCID update request
        if (isset($_POST['update_orcid'])) {
            $orcid = trim($_POST['orcid']);
            
            // Validate ORCID format (0000-0000-0000-0000)
            if (!empty($orcid) && !preg_match('/^\d{4}-\d{4}-\d{4}-\d{4}$/', $orcid)) {
                throw new Exception("Invalid ORCID format. Please use format: 0000-0000-0000-0000");
            }
            
            // Check if ORCID is already set (prevent overwriting)
            if (!empty($user['orcid']) && !empty($orcid)) {
                throw new Exception("ORCID is already set and cannot be changed");
            }
            
            // Update ORCID in database
            $stmt = $conn->prepare("UPDATE users SET orcid = ? WHERE id = ?");
            $stmt->execute([$orcid, $_SESSION['user_id']]);
            
            $_SESSION['success'] = "ORCID updated successfully!";
            header("Location: profile.php");
            exit;
        }
        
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
    <title>Advisor Profile - Research Repository System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #0056b3;
            --light-blue: #3b82f6;
            --dark-blue: #1e3a8a;
            --navy-blue: #1e293b;
            --gold: #fbbf24;
            --dark-gold: #d97706;
            --light-gold:rgb(255, 255, 255);
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-gray: #64748b;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --gradient-primary: linear-gradient(135deg, #0056b3 0%, #3b82f6 100%);
            --gradient-accent: linear-gradient(135deg, #fbbf24 0%, #d97706 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, var(--light-gray) 0%, var(--white) 50%, var(--light-gold) 100%);
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            padding: 2rem;
        }

        .profile-container {
            max-width: 1000px;
            margin: 0 auto;
            background: var(--white);
            border-radius: 20px;
            box-shadow: var(--shadow-lg);
            overflow: hidden;
        }

        .profile-header {
            background: var(--gradient-primary);
            color: var(--white);
            padding: 3rem 2rem;
            text-align: center;
            position: relative;
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid var(--white);
            margin: 0 auto 1rem;
            background: var(--light-blue);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: var(--white);
            overflow: hidden;
            cursor: pointer;
            position: relative;
        }
        .profile-avatar img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
        .profile-upload-overlay { position: absolute; inset: 0; background: rgba(0,0,0,0.6); display: flex; flex-direction: column; align-items: center; justify-content: center; opacity: 0; transition: opacity 0.3s ease; color: #fff; border-radius: 50%; }
        .profile-avatar:hover .profile-upload-overlay { opacity: 1; }
        .profile-upload-overlay i { font-size: 1.5rem; margin-bottom: 0.5rem; }
        #profilePictureInput { display: none; }

        .profile-name {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .profile-role {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-bottom: 1rem;
        }

        .profile-stats {
            display: flex;
            justify-content: center;
            gap: 2rem;
            margin-top: 1rem;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 1.5rem;
            font-weight: 700;
        }

        .stat-label {
            font-size: 0.9rem;
            opacity: 0.8;
        }

        .profile-content {
            padding: 3rem;
        }

        .section-header {
            margin-bottom: 2rem;
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }

        .section-subtitle {
            color: var(--text-gray);
            margin-bottom: 0;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-control {
            border: 2px solid var(--border-gray);
            border-radius: 10px;
            padding: 0.75rem 1rem;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 86, 179, 0.25);
        }

        .btn {
            padding: 0.75rem 2rem;
            border-radius: 10px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.3s ease;
            border: none;
        }

        .btn-primary {
            background: var(--gradient-primary);
            color: var(--white);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .btn-warning {
            background: var(--gradient-accent);
            color: var(--white);
        }

        .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .alert {
            border-radius: 10px;
            padding: 1rem 1.5rem;
            margin-bottom: 2rem;
            border: none;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
        }

        .password-change-section {
            background: var(--light-gray);
            border-radius: 15px;
            padding: 2rem;
            margin-top: 2rem;
        }

        .info-card {
            background: var(--light-gold);
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            border-left: 4px solid var(--gold);
        }

        .info-card h6 {
            color: var(--dark-gold);
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .info-card p {
            color: var(--text-dark);
            margin-bottom: 0;
        }

        .form-row {
            margin-bottom: 1.5rem;
        }

        .action-section {
            text-align: center;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid var(--border-gray);
        }

        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }

            .profile-content {
                padding: 2rem 1.5rem;
            }

            .profile-stats {
                gap: 1rem;
            }
        }
    </style>
</head>
<body>
    <div class="profile-container">
        <!-- Profile Header -->
        <div class="profile-header">
            <div class="profile-avatar" id="profileAvatarContainer" onclick="document.getElementById('profilePictureInput').click()">
                <?php if (!empty($user['profile_picture']) && file_exists('../uploads/profile_pictures/' . $user['profile_picture'])): ?>
                    <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($user['profile_picture']); ?>" alt="<?php echo htmlspecialchars($user['full_name'] ?? 'Advisor'); ?>">
                <?php else: ?>
                    <i class="fas fa-user-tie"></i>
                <?php endif; ?>
                <div class="profile-upload-overlay">
                    <i class="fas fa-camera"></i>
                    <span>Change Photo</span>
                </div>
                <input type="file" id="profilePictureInput" name="profile_picture" accept="image/*">
            </div>
            <h2 class="profile-name"><?php echo htmlspecialchars($user['full_name'] ?? ''); ?></h2>
            <div class="profile-role">
                <i class="fas fa-chalkboard-teacher me-2"></i>
                Research Advisor
            </div>
            <div class="profile-stats">
                <div class="stat-item">
                    <div class="stat-number"><?php echo $user['assigned_groups'] ?? 0; ?></div>
                    <div class="stat-label">Assigned Groups</div>
                </div>
            </div>
        </div>

        <!-- Profile Content -->
        <div class="profile-content">
            <!-- Success/Error Messages -->
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                </div>
            <?php endif; ?>

            <div class="info-card">
                <h6><i class="fas fa-info-circle"></i> Advisor Profile</h6>
                <p>As a research advisor, you guide and mentor student research groups. Your profile information is used for communication and system identification purposes.</p>
            </div>

            <!-- Personal Information (Read-only) -->
            <div class="section-header">
                <h3 class="section-title">
                    <i class="fas fa-user"></i>
                    Personal Information
                </h3>
                <p class="section-subtitle">Your basic profile information (read-only)</p>
            </div>

            <div class="row form-row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-user text-primary"></i>
                            Full Name
                        </label>
                        <input type="text" class="form-control" 
                               value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>" 
                               readonly style="background-color: #f8f9fa; cursor: not-allowed;" 
                               placeholder="Full Name (Read-only)">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-envelope text-primary"></i>
                            Email Address
                        </label>
                        <input type="email" class="form-control" 
                               value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" 
                               readonly style="background-color: #f8f9fa; cursor: not-allowed;" 
                               placeholder="Email Address (Read-only)">
                    </div>
                </div>
            </div>

            <div class="row form-row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-phone text-primary"></i>
                            Phone Number
                        </label>
                        <input type="tel" class="form-control" 
                               value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" 
                               readonly style="background-color: #f8f9fa; cursor: not-allowed;" 
                               placeholder="Phone Number (Read-only)">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-id-badge text-primary"></i>
                            Username
                        </label>
                        <input type="text" class="form-control" 
                               value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" 
                               readonly style="background-color: #f8f9fa; cursor: not-allowed;" 
                               placeholder="Username (Read-only)">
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
            <div class="password-change-section">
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

        // Password confirmation validation
        document.getElementById('confirmPassword').addEventListener('input', function() {
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = this.value;
            const messageDiv = document.getElementById('passwordMatchMessage');
            const submitBtn = document.getElementById('changePasswordBtn');
            
            if (confirmPassword === '') {
                messageDiv.innerHTML = '';
                submitBtn.disabled = false;
                return;
            }
            
            if (newPassword === confirmPassword) {
                messageDiv.innerHTML = '<small class="text-success"><i class="fas fa-check"></i> Passwords match</small>';
                submitBtn.disabled = false;
            } else {
                messageDiv.innerHTML = '<small class="text-danger"><i class="fas fa-times"></i> Passwords do not match</small>';
                submitBtn.disabled = true;
            }
        });
        
        // Form validation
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
        });
    </script>
</body>
</html>