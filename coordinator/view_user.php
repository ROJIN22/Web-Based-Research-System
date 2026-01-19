<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

// Get user ID from URL parameter
$user_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($user_id === 0) {
    header("Location: dashboard.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/session_tracker.php');

if (isset($_SESSION['user_id'])) {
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
               rg.group_name,
               rg.research_title,
               gm.role as group_role
        FROM users u 
        LEFT JOIN departments d ON u.department = d.id 
        LEFT JOIN courses c ON u.course_id = c.id
        LEFT JOIN group_members gm ON u.id = gm.user_id
        LEFT JOIN research_groups rg ON gm.group_id = rg.id
        WHERE u.id = ? AND u.role = 'student'
    ");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        header("Location: dashboard.php");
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
    <title>View Student Profile - <?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?></title>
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
            max-width: 1000px;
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
            margin: 0;
        }
        
        .btn-custom-back {
            background: var(--light-blue);
            border: none;
            color: white;
            border-radius: 10px;
            padding: 10px 20px;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        
        .btn-custom-back:hover {
            background: var(--primary-blue);
            color: white;
            transform: translateY(-2px);
        }
        
        .profile-card {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 4px 20px rgba(30, 58, 138, 0.1);
            border: 2px solid var(--accent-yellow);
        }
        
        .profile-header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid var(--border-color);
        }
        
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: var(--light-blue);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 3rem;
            color: white;
            border: 4px solid var(--accent-yellow);
        }
        
        .profile-name {
            color: var(--primary-blue);
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .profile-role {
            background: var(--accent-yellow);
            color: var(--primary-blue);
            padding: 8px 20px;
            border-radius: 25px;
            font-weight: 600;
            display: inline-block;
        }
        
        .info-section {
            margin-bottom: 25px;
        }
        
        .info-title {
            color: var(--primary-blue);
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }
        
        .info-item {
            background: var(--light-gray);
            padding: 15px;
            border-radius: 10px;
            border-left: 4px solid var(--light-blue);
        }
        
        .info-label {
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 5px;
        }
        
        .info-value {
            color: #374151;
            font-size: 0.95rem;
        }
        
        .group-badge {
            background: var(--light-blue);
            color: white;
            padding: 5px 12px;
            border-radius: 15px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        
        .leader-badge {
            background: var(--accent-yellow);
            color: var(--primary-blue);
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-left: 8px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <!-- Top Bar -->
        <div class="top-bar d-flex justify-content-between align-items-center">
            <h4><i class="fas fa-user-circle me-2"></i>Student Profile</h4>
            <a href="dashboard.php" class="btn-custom-back">
                <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
            </a>
        </div>

        <!-- Profile Card -->
        <div class="profile-card">
            <!-- Profile Header -->
            <div class="profile-header">
                <div class="profile-avatar">
                    <?php if ($user['profile_picture']): ?>
                        <img src="../uploads/profiles/<?php echo htmlspecialchars($user['profile_picture']); ?>" 
                             alt="Profile Picture" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;">
                    <?php else: ?>
                        <i class="fas fa-user"></i>
                    <?php endif; ?>
                </div>
                <div class="profile-name"><?php echo htmlspecialchars($user['full_name']); ?></div>
                <div class="profile-role">
                    Student
                    <?php if ($user['group_role'] === 'leader'): ?>
                        <span class="leader-badge"><i class="fas fa-crown me-1"></i>Leader</span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Personal Information -->
            <div class="info-section">
                <div class="info-title">
                    <i class="fas fa-user"></i>
                    Personal Information
                </div>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Student ID</div>
                        <div class="info-value"><?php echo htmlspecialchars($user['student_id'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Full Name</div>
                        <div class="info-value"><?php echo htmlspecialchars($user['full_name']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Email Address</div>
                        <div class="info-value"><?php echo htmlspecialchars($user['email']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Phone Number</div>
                        <div class="info-value"><?php echo htmlspecialchars($user['phone'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Username</div>
                        <div class="info-value"><?php echo htmlspecialchars($user['username']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Status</div>
                        <div class="info-value">
                            <span class="badge bg-<?php echo $user['status'] === 'active' ? 'success' : 'secondary'; ?>">
                                <?php echo ucfirst($user['status']); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Academic Information -->
            <div class="info-section">
                <div class="info-title">
                    <i class="fas fa-graduation-cap"></i>
                    Academic Information
                </div>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Course</div>
                        <div class="info-value">
                            <?php echo htmlspecialchars($user['course_code'] . ' - ' . $user['course_name']); ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Department</div>
                        <div class="info-value"><?php echo htmlspecialchars($user['department_name'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Academic Year</div>
                        <div class="info-value"><?php echo htmlspecialchars($user['academic_year'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Section</div>
                        <div class="info-value"><?php echo htmlspecialchars($user['section'] ?? 'N/A'); ?></div>
                    </div>
                </div>
            </div>

            <!-- Research Group Information -->
            <?php if ($user['group_name']): ?>
            <div class="info-section">
                <div class="info-title">
                    <i class="fas fa-users"></i>
                    Research Group Information
                </div>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Group Name</div>
                        <div class="info-value">
                            <span class="group-badge"><?php echo htmlspecialchars($user['group_name']); ?></span>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Research Title</div>
                        <div class="info-value"><?php echo htmlspecialchars($user['research_title'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Role in Group</div>
                        <div class="info-value">
                            <?php echo ucfirst($user['group_role']); ?>
                            <?php if ($user['group_role'] === 'leader'): ?>
                                <i class="fas fa-crown text-warning ms-1"></i>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Account Information -->
            <div class="info-section">
                <div class="info-title">
                    <i class="fas fa-info-circle"></i>
                    Account Information
                </div>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Account Created</div>
                        <div class="info-value">
                            <?php echo $user['created_at'] ? date('F j, Y g:i A', strtotime($user['created_at'])) : 'N/A'; ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Last Login</div>
                        <div class="info-value">
                            <?php echo isset($user['last_login']) && $user['last_login'] ? date('F j, Y g:i A', strtotime($user['last_login'])) : 'Never'; ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Account Type</div>
                        <div class="info-value">
                            <span class="badge bg-primary"><?php echo ucfirst($user['role']); ?></span>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Profile Completion</div>
                        <div class="info-value">
                            <?php 
                            $completion = 0;
                            $fields = ['full_name', 'email', 'phone', 'student_id', 'department', 'course_id'];
                            foreach($fields as $field) {
                                if (!empty($user[$field])) $completion += 16.67;
                            }
                            $completion = round($completion);
                            ?>
                            <div class="progress" style="height: 20px;">
                                <div class="progress-bar bg-<?php echo $completion >= 80 ? 'success' : ($completion >= 50 ? 'warning' : 'danger'); ?>" 
                                     role="progressbar" style="width: <?php echo $completion; ?>%" 
                                     aria-valuenow="<?php echo $completion; ?>" aria-valuemin="0" aria-valuemax="100">
                                    <?php echo $completion; ?>%
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>