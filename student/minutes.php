<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/page_visit_tracker.php');

// Mark page as visited
$pageTracker = new PageVisitTracker($conn);
$pageTracker->markPageVisited($_SESSION['user_id'], 'minutes', 'student');

// First get the student's group_id
$stmt = $conn->prepare("
    SELECT group_id 
    FROM group_members 
    WHERE user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);
$group_id = $result ? $result['group_id'] : null;

// Check if admin_minutes column exists
$admin_minutes_exists = false;
try {
    $stmt = $conn->prepare("SHOW COLUMNS FROM defense_schedules LIKE 'admin_minutes'");
    $stmt->execute();
    $admin_minutes_exists = ($stmt->rowCount() > 0);
} catch (Exception $e) {
    // Column doesn't exist, continue with fallback
}

// Enhanced query to get both meeting minutes and defense minutes with better data
// Get all minutes for the group - handle admin_minutes column existence
if ($admin_minutes_exists) {
    $defense_content_query = "
        CASE 
            WHEN ds.admin_minutes IS NOT NULL AND ds.admin_minutes != '' THEN ds.admin_minutes
            WHEN ds.feedback IS NOT NULL AND ds.feedback != '' THEN ds.feedback
            ELSE 'Defense completed - detailed minutes are being prepared by the administrator'
        END as content";
} else {
    $defense_content_query = "
        CASE 
            WHEN ds.feedback IS NOT NULL AND ds.feedback != '' THEN ds.feedback
            ELSE 'Defense completed - detailed minutes are being prepared by the administrator'
        END as content";
}

$stmt = $conn->prepare("
    -- Get regular meeting minutes
    SELECT 
        m.id,
        m.meeting_date,
        m.title,
        m.content,
        m.attachment_path,
        COALESCE(u.full_name, 'Unknown') as created_by,
        COALESCE(u.role, 'Unknown') as created_by_role,
        'meeting' as minute_type,
        'Meeting Minutes' as source_type,
        NULL as defense_result,
        NULL as venue,
        NULL as recommendations,
        m.created_at
    FROM meeting_minutes m
    LEFT JOIN users u ON m.created_by = u.id
    WHERE m.group_id = ?
    
    UNION ALL
    
    -- Get defense minutes - using available columns
    SELECT 
        (ds.id + 10000) as id,
        ds.defense_date as meeting_date,
        CONCAT('Defense Minutes - ', COALESCE(rg.research_title, 'Defense')) as title,
        $defense_content_query,
        NULL as attachment_path,
        'System Administrator' as created_by,
        'admin' as created_by_role,
        'defense' as minute_type,
        'Defense Records' as source_type,
        ds.defense_result,
        ds.venue,
        ds.feedback as recommendations,
        COALESCE(ds.result_date, ds.created_at) as created_at
    FROM defense_schedules ds
    INNER JOIN research_groups rg ON ds.group_id = rg.id
    WHERE rg.id = ? 
    AND ds.defense_result IS NOT NULL
    
    ORDER BY meeting_date DESC, created_at DESC
");
$stmt->execute([$group_id, $group_id]);
$minutes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$total_minutes = count($minutes);
$meeting_minutes = count(array_filter($minutes, fn($m) => $m['minute_type'] === 'meeting'));
$defense_minutes = count(array_filter($minutes, fn($m) => $m['minute_type'] === 'defense'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meeting Minutes - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
            --warning-orange: #f97316;
            --error-red: #ef4444;
            --border-light: #e2e8f0;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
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

        .main-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
            position: relative;
        }

        /* Enhanced Back Button */
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--pure-white);
            color: var(--primary-blue);
            text-decoration: none;
            border-radius: 50px;
            border: 2px solid var(--primary-blue);
            font-weight: 500;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: var(--shadow-md);
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }

        .back-button::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(59, 130, 246, 0.1), transparent);
            transition: left 0.5s;
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(30, 64, 175, 0.3);
            text-decoration: none;
        }

        .back-button:hover::before {
            left: 100%;
        }

        /* Glass Card Design */
        .glass-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 24px;
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: var(--shadow-xl);
            padding: 2.5rem;
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
            margin-bottom: 2rem;
        }

        .glass-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow), var(--primary-blue));
            background-size: 200% 100%;
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { background-position: 200% 0; }
            50% { background-position: -200% 0; }
        }

        .glass-card:hover {
            transform: translateY(-5px);
            box-shadow: 
                0 25px 50px -12px rgba(0, 0, 0, 0.15),
                0 20px 25px -5px rgba(30, 64, 175, 0.1);
        }

        /* Header Styling */
        .page-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-yellow));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
            position: relative;
        }

        .page-subtitle {
            color: var(--medium-gray);
            font-size: 1.1rem;
            font-weight: 400;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--pure-white);
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-yellow));
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--pure-white);
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark-gray);
            margin-bottom: 0.25rem;
        }

        .stat-label {
            color: var(--medium-gray);
            font-weight: 500;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        /* Filter Section */
        .filter-section {
            background: var(--pure-white);
            border-radius: 16px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
        }

        .search-box {
            position: relative;
        }

        .search-box .form-control {
            padding-left: 3rem;
            border: 2px solid var(--border-light);
            border-radius: 12px;
            background: var(--light-gray);
            transition: all 0.3s ease;
        }

        .search-box .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
        }

        .search-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--medium-gray);
        }

        .form-select {
            border: 2px solid var(--border-light);
            border-radius: 12px;
            background: var(--light-gray);
            transition: all 0.3s ease;
        }

        .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
        }

        .btn-reset {
            background: linear-gradient(135deg, var(--accent-yellow), var(--dark-yellow));
            color: var(--dark-gray);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            width: 100%;
        }

        .btn-reset:hover {
            background: linear-gradient(135deg, var(--dark-yellow), #d97706);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(251, 191, 36, 0.3);
        }

        /* Enhanced Minutes Cards */
        .minutes-card {
            background: var(--pure-white);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-light);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .minutes-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 5px;
            height: 100%;
        }

        .minutes-card.meeting::before {
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
        }

        .minutes-card.defense::before {
            background: linear-gradient(135deg, var(--success-green), #059669);
        }

        .minutes-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-xl);
        }

        .minutes-header {
            border-bottom: 2px solid var(--border-light);
            padding-bottom: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .minutes-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--dark-gray);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .minutes-title i {
            font-size: 1.25rem;
        }

        /* Enhanced Status Badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .type-meeting {
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
            color: var(--pure-white);
            box-shadow: 0 2px 4px rgba(30, 64, 175, 0.3);
        }

        .type-defense {
            background: linear-gradient(135deg, var(--success-green), #059669);
            color: var(--pure-white);
            box-shadow: 0 2px 4px rgba(16, 185, 129, 0.3);
        }

        /* Role Badge Styles */
        .role-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.375rem 0.875rem;
            border-radius: 16px;
            font-weight: 500;
            font-size: 0.8rem;
            text-transform: capitalize;
            letter-spacing: 0.025em;
            margin-left: 0.5rem;
        }

        .role-admin {
            background: linear-gradient(135deg, #8b5cf6, #7c3aed);
            color: var(--pure-white);
        }

        .role-advisor {
            background: linear-gradient(135deg, #06b6d4, #0891b2);
            color: var(--pure-white);
        }

        .role-panelist {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: var(--pure-white);
        }

        .role-student {
            background: linear-gradient(135deg, #10b981, #059669);
            color: var(--pure-white);
        }

        .role-coordinator {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: var(--pure-white);
        }

        .role-dean {
            background: linear-gradient(135deg, #6366f1, #4f46e5);
            color: var(--pure-white);
        }

        .role-unknown {
            background: linear-gradient(135deg, var(--medium-gray), #475569);
            color: var(--pure-white);
        }

        /* Source Badge */
        .source-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.25rem 0.75rem;
            border-radius: 12px;
            font-weight: 500;
            font-size: 0.75rem;
            background: rgba(59, 130, 246, 0.1);
            color: var(--primary-blue);
            border: 1px solid rgba(59, 130, 246, 0.2);
        }

        /* Defense Result Badge */
        .defense-result-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.375rem 0.875rem;
            border-radius: 16px;
            font-weight: 600;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-left: 0.5rem;
        }

        .result-passed {
            background: linear-gradient(135deg, var(--success-green), #059669);
            color: var(--pure-white);
        }

        .result-failed {
            background: linear-gradient(135deg, var(--error-red), #dc2626);
            color: var(--pure-white);
        }

        .result-revision {
            background: linear-gradient(135deg, var(--warning-orange), #ea580c);
            color: var(--pure-white);
        }

        /* Meta Information */
        .minutes-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
            color: var(--medium-gray);
            font-size: 0.9rem;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .meta-item i {
            color: var(--accent-yellow);
            width: 16px;
        }

        /* Author Info Section */
        .author-info {
            background: rgba(59, 130, 246, 0.05);
            border: 1px solid rgba(59, 130, 246, 0.1);
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .author-details {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .author-name {
            font-weight: 600;
            color: var(--dark-gray);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* Enhanced Content Display */
        .minutes-content {
            background: var(--light-gray);
            border-radius: 12px;
            padding: 1.5rem;
            border-left: 4px solid var(--primary-blue);
            margin-bottom: 1.5rem;
            line-height: 1.7;
            white-space: pre-wrap;
            word-wrap: break-word;
        }

        .defense-content {
            border-left-color: var(--success-green);
        }

        /* Recommendations Section */
        .recommendations-section {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            border-radius: 12px;
            padding: 1.5rem;
            border: 1px solid var(--accent-yellow);
            border-left: 4px solid var(--dark-yellow);
            margin-top: 1rem;
        }

        .recommendations-title {
            color: var(--dark-yellow);
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .recommendations-content {
            color: var(--dark-gray);
            line-height: 1.6;
            white-space: pre-wrap;
            word-wrap: break-word;
        }

        /* Venue Information */
        .venue-info {
            background: rgba(59, 130, 246, 0.1);
            border: 1px solid rgba(59, 130, 246, 0.2);
            border-radius: 8px;
            padding: 0.75rem 1rem;
            margin-top: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--primary-blue);
            font-weight: 500;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--medium-gray);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
            color: var(--dark-gray);
        }

        .empty-state p {
            font-size: 1rem;
            margin-bottom: 0;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }

            .glass-card {
                padding: 1.5rem;
                border-radius: 16px;
            }

            .page-title {
                font-size: 2rem;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }

            .minutes-card {
                padding: 1.5rem;
                border-radius: 16px;
            }

            .minutes-title {
                font-size: 1.25rem;
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }

            .minutes-meta {
                flex-direction: column;
                gap: 0.75rem;
            }

            .filter-section {
                padding: 1rem;
            }

            .author-info {
                flex-direction: column;
                align-items: flex-start;
            }
        }

        /* Loading Animation */
        .loading {
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 3rem;
        }

        .spinner {
            width: 40px;
            height: 40px;
            border: 4px solid var(--border-light);
            border-top: 4px solid var(--primary-blue);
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
    <div class="main-container">
        <!-- Back Button -->
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <!-- Page Header -->
        <div class="glass-card">
            <div class="page-header">
                <h1 class="page-title">
                    <i class="fas fa-file-alt"></i>
                    Meeting & Defense Minutes
                </h1>
                <p class="page-subtitle">
                    View all meeting minutes and defense records for your research group
                </p>
            </div>

            <!-- Statistics -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <div class="stat-value"><?php echo $total_minutes; ?></div>
                    <div class="stat-label">Total Minutes</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-value"><?php echo $meeting_minutes; ?></div>
                    <div class="stat-label">Meeting Minutes</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                    <div class="stat-value"><?php echo $defense_minutes; ?></div>
                    <div class="stat-label">Defense Minutes</div>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="search-box">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" class="form-control" id="searchInput" placeholder="Search minutes...">
                    </div>
                </div>
                <div class="col-md-4">
                    <select class="form-select" id="typeFilter">
                        <option value="">All Types</option>
                        <option value="meeting">Meeting Minutes</option>
                        <option value="defense">Defense Minutes</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-reset" onclick="resetFilters()">
                        <i class="fas fa-undo"></i> Reset
                    </button>
                </div>
            </div>
        </div>

        <!-- Minutes List -->
        <div id="minutesList">
            <?php if (empty($minutes)): ?>
                <div class="glass-card">
                    <div class="empty-state">
                        <i class="fas fa-file-alt"></i>
                        <h3>No Minutes Available</h3>
                        <p>There are no meeting or defense minutes available for your group yet.</p>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($minutes as $minute): ?>
                    <div class="minutes-card <?php echo $minute['minute_type']; ?>" data-type="<?php echo $minute['minute_type']; ?>">
                        <div class="minutes-header">
                            <div class="minutes-title">
                                <?php if ($minute['minute_type'] === 'defense'): ?>
                                    <i class="fas fa-graduation-cap text-success"></i>
                                <?php else: ?>
                                    <i class="fas fa-users text-primary"></i>
                                <?php endif; ?>
                                <?php echo htmlspecialchars($minute['title']); ?>
                                
                                <span class="status-badge type-<?php echo $minute['minute_type']; ?>">
                                    <i class="fas fa-<?php echo $minute['minute_type'] === 'defense' ? 'graduation-cap' : 'users'; ?>"></i>
                                    <?php echo ucfirst($minute['minute_type']); ?>
                                </span>
                                
                                <?php if ($minute['minute_type'] === 'defense' && !empty($minute['defense_result'])): ?>
                                    <span class="defense-result-badge result-<?php echo strtolower(str_replace(' ', '-', $minute['defense_result'])); ?>">
                                        <i class="fas fa-<?php 
                                            echo match($minute['defense_result']) {
                                                'Passed' => 'check-circle',
                                                'Failed' => 'times-circle',
                                                'Revision Required' => 'exclamation-triangle',
                                                default => 'question-circle'
                                            };
                                        ?>"></i>
                                        <?php echo htmlspecialchars($minute['defense_result']); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Enhanced Author Information -->
                            <div class="author-info">
                                <div class="author-details">
                                    <div class="author-name">
                                        <i class="fas fa-user-circle"></i>
                                        <?php echo htmlspecialchars($minute['created_by']); ?>
                                    </div>
                                    <span class="role-badge role-<?php echo strtolower($minute['created_by_role']); ?>">
                                        <i class="fas fa-<?php 
                                            echo match(strtolower($minute['created_by_role'])) {
                                                'admin' => 'user-shield',
                                                'advisor' => 'chalkboard-teacher',
                                                'panelist' => 'gavel',
                                                'student' => 'user-graduate',
                                                'coordinator' => 'users-cog',
                                                'dean' => 'crown',
                                                default => 'user'
                                            };
                                        ?>"></i>
                                        <?php echo ucfirst($minute['created_by_role']); ?>
                                    </span>
                                </div>
                                <div class="source-badge">
                                    <i class="fas fa-source"></i>
                                    <?php echo htmlspecialchars($minute['source_type']); ?>
                                </div>
                            </div>
                            
                            <div class="minutes-meta">
                                <div class="meta-item">
                                    <i class="fas fa-calendar-alt"></i>
                                    <span><?php echo date('F d, Y', strtotime($minute['meeting_date'])); ?></span>
                                </div>
                                <?php if (!empty($minute['created_at'])): ?>
                                    <div class="meta-item">
                                        <i class="fas fa-clock"></i>
                                        <span>Created <?php echo date('M d, Y g:i A', strtotime($minute['created_at'])); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($minute['venue'])): ?>
                            <div class="venue-info">
                                <i class="fas fa-map-marker-alt"></i>
                                <span><strong>Venue:</strong> <?php echo htmlspecialchars($minute['venue']); ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="minutes-content <?php echo $minute['minute_type'] === 'defense' ? 'defense-content' : ''; ?>">
                            <?php echo nl2br(htmlspecialchars($minute['content'])); ?>
                        </div>

                        <?php if ($minute['minute_type'] === 'defense' && !empty($minute['recommendations'])): ?>
                            <div class="recommendations-section">
                                <div class="recommendations-title">
                                    <i class="fas fa-lightbulb"></i>
                                    Recommendations & Feedback
                                </div>
                                <div class="recommendations-content">
                                    <?php echo nl2br(htmlspecialchars($minute['recommendations'])); ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($minute['attachment_path'])): ?>
                            <div class="mt-3">
                                <a href="<?php echo htmlspecialchars($minute['attachment_path']); ?>" 
                                   class="btn btn-outline-primary btn-sm" target="_blank">
                                    <i class="fas fa-download me-2"></i>
                                    Download Attachment
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enhanced search and filter functionality
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('searchInput');
            const typeFilter = document.getElementById('typeFilter');
            const minutesCards = document.querySelectorAll('.minutes-card');

            function filterMinutes() {
                const searchTerm = searchInput.value.toLowerCase();
                const selectedType = typeFilter.value;

                minutesCards.forEach(card => {
                    const title = card.querySelector('.minutes-title').textContent.toLowerCase();
                    const content = card.querySelector('.minutes-content').textContent.toLowerCase();
                    const cardType = card.dataset.type;
                    
                    const matchesSearch = title.includes(searchTerm) || content.includes(searchTerm);
                    const matchesType = !selectedType || cardType === selectedType;
                    
                    if (matchesSearch && matchesType) {
                        card.style.display = 'block';
                        card.style.animation = 'fadeIn 0.3s ease';
                    } else {
                        card.style.display = 'none';
                    }
                });

                // Show empty state if no results
                const visibleCards = Array.from(minutesCards).filter(card => card.style.display !== 'none');
                const minutesList = document.getElementById('minutesList');
                
                if (visibleCards.length === 0 && minutesCards.length > 0) {
                    if (!document.querySelector('.no-results')) {
                        const noResults = document.createElement('div');
                        noResults.className = 'glass-card no-results';
                        noResults.innerHTML = `
                            <div class="empty-state">
                                <i class="fas fa-search"></i>
                                <h3>No Results Found</h3>
                                <p>Try adjusting your search criteria or filters.</p>
                            </div>
                        `;
                        minutesList.appendChild(noResults);
                    }
                } else {
                    const noResults = document.querySelector('.no-results');
                    if (noResults) {
                        noResults.remove();
                    }
                }
            }

            searchInput.addEventListener('input', filterMinutes);
            typeFilter.addEventListener('change', filterMinutes);

            // Add CSS for fade in animation
            const style = document.createElement('style');
            style.textContent = `
                @keyframes fadeIn {
                    from { opacity: 0; transform: translateY(10px); }
                    to { opacity: 1; transform: translateY(0); }
                }
            `;
            document.head.appendChild(style);
        });

        function resetFilters() {
            document.getElementById('searchInput').value = '';
            document.getElementById('typeFilter').value = '';
            
            // Show all cards
            document.querySelectorAll('.minutes-card').forEach(card => {
                card.style.display = 'block';
            });
            
            // Remove no results message
            const noResults = document.querySelector('.no-results');
            if (noResults) {
                noResults.remove();
            }
        }

        // Enhanced card hover effects
        document.querySelectorAll('.minutes-card').forEach(card => {
            card.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-8px)';
            });
            
            card.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0)';
            });
        });

        // Smooth scroll to top functionality
        function scrollToTop() {
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        }

        // Add scroll to top button if page is long
        if (document.body.scrollHeight > window.innerHeight * 2) {
            const scrollBtn = document.createElement('button');
            scrollBtn.innerHTML = '<i class="fas fa-arrow-up"></i>';
            scrollBtn.className = 'btn btn-primary position-fixed';
            scrollBtn.style.cssText = `
                bottom: 2rem; 
                right: 2rem; 
                z-index: 1000; 
                border-radius: 50%; 
                width: 50px; 
                height: 50px; 
                display: none;
                box-shadow: 0 4px 15px rgba(30, 64, 175, 0.3);
            `;
            scrollBtn.onclick = scrollToTop;
            document.body.appendChild(scrollBtn);

            window.addEventListener('scroll', function() {
                if (window.pageYOffset > 300) {
                    scrollBtn.style.display = 'block';
                } else {
                    scrollBtn.style.display = 'none';
                }
            });
        }
    </script>
</body>
</html>