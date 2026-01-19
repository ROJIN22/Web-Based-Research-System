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

try {
    // Fetch user details
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        header("Location: manage_users.php");
        exit;
    }
    
    // Fetch user activity logs with pagination
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = 20;
    $offset = ($page - 1) * $limit;
    
    // Count total activities
    $count_stmt = $conn->prepare("SELECT COUNT(*) FROM activity_logs WHERE user_id = ?");
    $count_stmt->execute([$user_id]);
    $total_activities = $count_stmt->fetchColumn();
    $total_pages = ceil($total_activities / $limit);
    
    // Fetch activities - using actual column structure
    $activity_stmt = $conn->prepare("
        SELECT 
            'General' as activity_type,
            COALESCE(activity, description, 'No description') as description,
            COALESCE(timestamp, created_at, NOW()) as activity_time
        FROM activity_logs 
        WHERE user_id = ? 
        ORDER BY COALESCE(timestamp, created_at, NOW()) DESC 
        LIMIT $limit OFFSET $offset
    ");
    $activity_stmt->execute([$user_id]);
    $activities = $activity_stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>User Activity - <?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?></title>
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
            --success-green: #10b981;
            --warning-orange: #f59e0b;
            --danger-red: #ef4444;
        }
        
        body { 
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
            min-height: 100vh;
            padding: 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--pure-white);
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
            display: inline-block;
        }
        
        .btn-custom-back:hover {
            background: var(--primary-blue);
            color: white;
            transform: translateY(-2px);
        }
        
        .activity-card {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 4px 20px rgba(30, 58, 138, 0.1);
            border: 1px solid var(--border-color);
        }
        
        .activity-item {
            background: var(--light-gray);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            border-left: 4px solid var(--light-blue);
            transition: all 0.3s ease;
        }
        
        .activity-item:hover {
            transform: translateX(5px);
            box-shadow: 0 2px 10px rgba(30, 58, 138, 0.1);
        }
        
        .activity-type {
            background: var(--accent-yellow);
            color: var(--primary-blue);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
            margin-bottom: 8px;
        }
        
        .activity-description {
            color: var(--primary-blue);
            font-weight: 500;
            margin-bottom: 5px;
        }
        
        .activity-time {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        .pagination {
            justify-content: center;
            margin-top: 30px;
        }
        
        .page-link {
            color: var(--primary-blue);
            border-color: var(--border-color);
        }
        
        .page-link:hover {
            background-color: var(--light-yellow);
            border-color: var(--accent-yellow);
            color: var(--primary-blue);
        }
        
        .page-item.active .page-link {
            background-color: var(--accent-yellow);
            border-color: var(--accent-yellow);
            color: var(--primary-blue);
        }
        
        .no-activities {
            text-align: center;
            color: #64748b;
            font-style: italic;
            padding: 40px;
        }
        
        .stats-row {
            display: flex;
            gap: 20px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        
        .stat-card {
            background: var(--pure-white);
            border-radius: 10px;
            padding: 20px;
            flex: 1;
            min-width: 200px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(30, 58, 138, 0.1);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-blue);
        }
        
        .stat-label {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        @media (max-width: 768px) {
            body {
                padding: 10px;
            }
            
            .top-bar {
                padding: 15px;
            }
            
            .activity-card {
                padding: 15px;
            }
            
            .stats-row {
                flex-direction: column;
            }
            
            .stat-card {
                min-width: auto;
            }
            
            .activity-item {
                padding: 12px;
            }
        }
        
        @media (max-width: 576px) {
            .top-bar h4 {
                font-size: 1.2rem;
            }
            
            .btn-custom-back {
                padding: 8px 15px;
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <!-- Top Bar -->
        <div class="top-bar d-flex justify-content-between align-items-center flex-wrap">
            <h4><i class="fas fa-chart-line me-2"></i>Activity Log - <?php echo htmlspecialchars($user['full_name'] ?? $user['username']); ?></h4>
            <a href="view_user.php?id=<?php echo $user_id; ?>" class="btn-custom-back">
                <i class="fas fa-arrow-left me-2"></i>Back to User
            </a>
        </div>
        
        <!-- Statistics Row -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-number"><?php echo $total_activities; ?></div>
                <div class="stat-label">Total Activities</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $total_pages; ?></div>
                <div class="stat-label">Total Pages</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $page; ?></div>
                <div class="stat-label">Current Page</div>
            </div>
        </div>
        
        <!-- Activity Log -->
        <div class="activity-card">
            <h5 class="mb-4" style="color: var(--primary-blue);"><i class="fas fa-history me-2"></i>Recent Activities</h5>
            
            <?php if (empty($activities)): ?>
                <div class="no-activities">
                    <i class="fas fa-inbox fa-3x mb-3" style="color: #cbd5e1;"></i>
                    <p>No activities found for this user.</p>
                </div>
            <?php else: ?>
                <?php foreach ($activities as $activity): ?>
                    <div class="activity-item">
                        <div class="activity-type">
                            <?php echo htmlspecialchars($activity['activity_type']); ?>
                        </div>
                        <div class="activity-description">
                            <?php echo htmlspecialchars($activity['description']); ?>
                        </div>
                        <div class="activity-time">
                            <i class="fas fa-clock me-1"></i>
                            <?php echo date('M j, Y g:i A', strtotime($activity['activity_time'])); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav aria-label="Activity pagination">
                    <ul class="pagination">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?id=<?php echo $user_id; ?>&page=<?php echo $page - 1; ?>">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        
                        for ($i = $start_page; $i <= $end_page; $i++):
                        ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?id=<?php echo $user_id; ?>&page=<?php echo $i; ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?id=<?php echo $user_id; ?>&page=<?php echo $page + 1; ?>">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add smooth animations on load
        document.addEventListener('DOMContentLoaded', function() {
            const activityItems = document.querySelectorAll('.activity-item');
            activityItems.forEach((item, index) => {
                item.style.opacity = '0';
                item.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    item.style.transition = 'all 0.5s ease';
                    item.style.opacity = '1';
                    item.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });
        
        // Add hover effects for better interactivity
        document.querySelectorAll('.activity-item').forEach(item => {
            item.addEventListener('mouseenter', function() {
                this.style.borderLeftColor = 'var(--accent-yellow)';
            });
            
            item.addEventListener('mouseleave', function() {
                this.style.borderLeftColor = 'var(--light-blue)';
            });
        });
    </script>
</body>
</html>