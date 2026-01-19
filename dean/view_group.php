<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'dean') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get group ID from URL
$group_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$group_id) {
    header("Location: dashboard.php");
    exit;
}

// Get dean's department
$stmt = $conn->prepare("SELECT department FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$dean_department = $stmt->fetchColumn();

// Get group details with verification that it belongs to dean's department
$stmt = $conn->prepare("
    SELECT 
        rg.*,
        d.name as department_name,
        advisor.full_name as advisor_name,
        advisor.email as advisor_email,
        coordinator.full_name as coordinator_name,
        coordinator.email as coordinator_email
    FROM research_groups rg
    LEFT JOIN departments d ON rg.department_id = d.id
    LEFT JOIN users advisor ON rg.advisor_id = advisor.id
    LEFT JOIN users coordinator ON rg.coordinator_id = coordinator.id
    WHERE rg.id = ? AND rg.department_id = ?
");
$stmt->execute([$group_id, $dean_department]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group) {
    header("Location: dashboard.php");
    exit;
}

// Get group members
$stmt = $conn->prepare("
    SELECT 
        u.*,
        gm.role as group_role,
        c.course_code,
        c.course_name
    FROM group_members gm
    JOIN users u ON gm.user_id = u.id
    LEFT JOIN courses c ON u.course_id = c.id
    WHERE gm.group_id = ?
    ORDER BY gm.role DESC, u.full_name
");
$stmt->execute([$group_id]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get group documents
$stmt = $conn->prepare("
    SELECT 
        d.*,
        u.full_name as submitted_by_name
    FROM documents d
    LEFT JOIN users u ON d.submitted_by = u.id
    WHERE d.group_id = ?
    ORDER BY d.created_at DESC
");
$stmt->execute([$group_id]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get defense schedules
$stmt = $conn->prepare("
    SELECT * FROM defense_schedules 
    WHERE group_id = ? 
    ORDER BY defense_date DESC
");
$stmt->execute([$group_id]);
$defenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get checklist progress
$stmt = $conn->prepare("
    SELECT 
        ci.*
    FROM checklist_items ci
    WHERE ci.group_id = ?
    ORDER BY ci.created_at
");
$stmt->execute([$group_id]);
$checklist_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_items = count($checklist_items);
$completed_items = count(array_filter($checklist_items, function($item) {
    return !is_null($item['completed_at']);
}));
$progress_percentage = $total_items > 0 ? ($completed_items / $total_items) * 100 : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Group Details - Dean Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            /* Primary Color Palette - Blue, Yellow, White */
            --primary-blue: #1e40af;
            --light-blue: #3b82f6;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --pure-white: #ffffff;
            --off-white: #f8fafc;
            
            /* Supporting Colors */
            --success-green: #10b981;
            --warning-orange: #f59e0b;
            --danger-red: #ef4444;
            --text-dark: #1f2937;
            --text-medium: #4b5563;
            --text-light: #6b7280;
            --border-light: #e5e7eb;
            --border-medium: #d1d5db;
            
            /* Shadows and Effects */
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            
            /* Border Radius */
            --radius-sm: 8px;
            --radius-md: 12px;
            --radius-lg: 16px;
            --radius-xl: 20px;
            
            /* Transitions */
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--off-white);
            min-height: 100vh;
            color: var(--text-dark);
            line-height: 1.6;
        }

        .back-button {
            position: fixed;
            top: 24px;
            left: 24px;
            background: var(--pure-white);
            color: var(--primary-blue);
            padding: 12px 20px;
            border-radius: var(--radius-md);
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            box-shadow: var(--shadow-md);
            transition: var(--transition);
            z-index: 1000;
            border: 2px solid var(--border-light);
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-blue);
        }

        .container-fluid {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 24px;
        }

        .premium-card {
            background: var(--pure-white);
            border-radius: var(--radius-lg);
            padding: 32px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-light);
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .premium-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--primary-blue);
            border-radius: var(--radius-lg) var(--radius-lg) 0 0;
        }

        .premium-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-xl);
        }

        .section-header {
            display: flex;
            align-items: center;
            margin-bottom: 28px;
            padding-bottom: 16px;
            border-bottom: 2px solid var(--border-light);
        }

        .section-header h5 {
            font-size: 20px;
            font-weight: 600;
            color: var(--text-dark);
            margin: 0;
            display: flex;
            align-items: center;
        }

        .section-header i {
            width: 24px;
            height: 24px;
            margin-right: 12px;
            color: var(--primary-blue);
            font-size: 18px;
        }

        .group-header {
            background: var(--pure-white);
            border-radius: var(--radius-lg);
            padding: 40px;
            margin-bottom: 32px;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-light);
            position: relative;
            overflow: hidden;
        }

        .group-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: var(--accent-yellow);
        }

        .group-title {
            font-size: 32px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 16px;
            line-height: 1.2;
        }

        .group-title i {
            color: var(--primary-blue);
        }

        .group-subtitle {
            font-size: 18px;
            color: var(--text-medium);
            margin-bottom: 20px;
            font-weight: 500;
        }

        .member-card {
            background: var(--pure-white);
            border-radius: var(--radius-md);
            padding: 20px;
            margin-bottom: 16px;
            border-left: 4px solid var(--primary-blue);
            transition: var(--transition);
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-light);
        }

        .member-card:hover {
            transform: translateX(4px);
            box-shadow: var(--shadow-md);
            border-left-color: var(--accent-yellow);
        }

        .leader-card {
            border-left-color: var(--accent-yellow);
            background: var(--light-yellow);
        }

        .leader-card:hover {
            border-left-color: var(--primary-blue);
        }

        .member-avatar {
            width: 48px;
            height: 48px;
            border-radius: var(--radius-md);
            object-fit: cover;
            border: 3px solid var(--pure-white);
            box-shadow: var(--shadow-sm);
        }

        .member-avatar-placeholder {
            width: 48px;
            height: 48px;
            border-radius: var(--radius-md);
            background: var(--primary-blue);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--pure-white);
            font-weight: 600;
            box-shadow: var(--shadow-sm);
        }

        .member-name {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 4px;
        }

        .member-details {
            font-size: 14px;
            color: var(--text-light);
            line-height: 1.4;
        }

        .document-item {
            background: var(--pure-white);
            border-radius: var(--radius-md);
            padding: 24px;
            margin-bottom: 16px;
            border-left: 4px solid var(--success-green);
            transition: var(--transition);
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-light);
        }

        .document-item:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .document-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 8px;
        }

        .document-description {
            color: var(--text-medium);
            margin-bottom: 12px;
            font-size: 14px;
        }

        .document-meta {
            font-size: 13px;
            color: var(--text-light);
        }

        .status-badge {
            padding: 6px 16px;
            border-radius: var(--radius-xl);
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 1px solid;
        }
        
        /* Defense Result Status - Primary Status Types */
        .status-passed { 
            background: #dcfce7; 
            color: var(--success-green); 
            border-color: var(--success-green);
        }
        
        .status-failed { 
            background: #fee2e2; 
            color: var(--danger-red); 
            border-color: var(--danger-red);
        }
        
        .status-revision_required { 
            background: var(--light-yellow); 
            color: var(--warning-orange); 
            border-color: var(--accent-yellow);
        }
        
        /* Defense Schedule Status - Secondary Status Types */
        .status-scheduled { 
            background: #dbeafe; 
            color: var(--primary-blue); 
            border-color: var(--light-blue);
        }
        
        .status-pending_result { 
            background: #f3f4f6; 
            color: var(--text-medium); 
            border-color: var(--border-medium);
        }
        
        /* Document Status - General Status Types */
        .status-approved { 
            background: #dcfce7; 
            color: var(--success-green); 
            border-color: var(--success-green);
        }
        
        .status-pending { 
            background: var(--light-yellow); 
            color: var(--warning-orange); 
            border-color: var(--accent-yellow);
        }
        
        .status-rejected { 
            background: #fee2e2; 
            color: var(--danger-red); 
            border-color: var(--danger-red);
        }
        .stage-badge {
            padding: 8px 20px;
            border-radius: var(--radius-xl);
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--pure-white);
            border: 2px solid;
        }

        .stage-title_hearing { 
            background: var(--primary-blue); 
            border-color: var(--primary-blue);
        }
        .stage-proposal { 
            background: var(--accent-yellow); 
            color: var(--text-dark);
            border-color: var(--accent-yellow);
        }
        .stage-implementation { 
            background: var(--success-green); 
            border-color: var(--success-green);
        }

        .progress-container {
            background: var(--off-white);
            border-radius: var(--radius-md);
            padding: 20px;
            margin-bottom: 24px;
            border: 1px solid var(--border-light);
        }

        .progress {
            height: 8px;
            border-radius: var(--radius-sm);
            background: var(--border-light);
            overflow: hidden;
        }

        .progress-bar {
            background: var(--primary-blue);
            border-radius: var(--radius-sm);
            transition: width 0.6s ease;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .stat-item {
            text-align: center;
            padding: 16px;
            background: var(--pure-white);
            border-radius: var(--radius-md);
            transition: var(--transition);
            border: 1px solid var(--border-light);
        }

        .stat-item:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .stat-number {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 4px;
            color: var(--primary-blue);
        }

        .stat-label {
            font-size: 12px;
            color: var(--text-light);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .faculty-info {
            background: var(--off-white);
            border-radius: var(--radius-md);
            padding: 20px;
            margin-bottom: 16px;
            border-left: 4px solid var(--light-blue);
            border: 1px solid var(--border-light);
        }

        .faculty-role {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-medium);
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .faculty-name {
            font-size: 16px;
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 4px;
        }

        .faculty-email {
            font-size: 14px;
            color: var(--text-light);
        }

        .table-premium {
            background: var(--pure-white);
            border-radius: var(--radius-md);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-light);
        }

        .table-premium th {
            background: var(--off-white);
            font-weight: 600;
            color: var(--text-medium);
            border: none;
            padding: 16px;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .table-premium td {
            padding: 16px;
            border: none;
            border-bottom: 1px solid var(--border-light);
            vertical-align: middle;
        }

        .btn-premium {
            padding: 8px 16px;
            border-radius: var(--radius-sm);
            font-weight: 500;
            font-size: 13px;
            transition: var(--transition);
            border: 2px solid;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .btn-premium:hover {
            transform: translateY(-1px);
            box-shadow: var(--shadow-md);
        }

        .btn-outline-premium {
            background: transparent;
            border-color: var(--primary-blue);
            color: var(--primary-blue);
        }

        .btn-outline-premium:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
        }

        .btn-yellow {
            background: var(--accent-yellow);
            border-color: var(--accent-yellow);
            color: var(--text-dark);
        }

        .btn-yellow:hover {
            background: var(--warning-orange);
            border-color: var(--warning-orange);
            color: var(--pure-white);
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-light);
        }

        .empty-state i {
            font-size: 48px;
            margin-bottom: 16px;
            opacity: 0.5;
            color: var(--primary-blue);
        }

        /* Enhanced Badge Styles */
        .badge {
            font-weight: 600;
            padding: 8px 16px;
            border-radius: var(--radius-xl);
            border: 1px solid;
        }

        .bg-secondary {
            background: var(--off-white) !important;
            color: var(--text-dark) !important;
            border-color: var(--border-medium) !important;
        }

        /* Enhanced Button Styles */
        .btn-primary {
            background: var(--primary-blue);
            border-color: var(--primary-blue);
            color: var(--pure-white);
        }

        .btn-primary:hover {
            background: var(--light-blue);
            border-color: var(--light-blue);
        }

        .btn-warning {
            background: var(--accent-yellow);
            border-color: var(--accent-yellow);
            color: var(--text-dark);
        }

        .btn-warning:hover {
            background: var(--warning-orange);
            border-color: var(--warning-orange);
            color: var(--pure-white);
        }

        .btn-success {
            background: var(--success-green);
            border-color: var(--success-green);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container-fluid {
                padding: 0 16px;
            }
            
            .premium-card {
                padding: 20px;
            }
            
            .group-header {
                padding: 24px;
            }
            
            .group-title {
                font-size: 24px;
            }
            
            .back-button {
                top: 16px;
                left: 16px;
                padding: 10px 16px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i>
        Back to Dashboard
    </a>

    <div class="container-fluid py-4" style="margin-top: 80px;">
        <!-- Group Header -->
        <div class="group-header">
            <div class="row align-items-center">
                <div class="col-lg-8">
                    <h1 class="group-title">
                        <i class="fas fa-users me-3"></i>
                        <?php echo htmlspecialchars($group['group_name'] ?? ''); ?>
                    </h1>
                    <p class="group-subtitle">
                        <strong>Research Title:</strong> <?php echo htmlspecialchars($group['research_title'] ?? ''); ?>
                    </p>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <span class="badge bg-secondary fs-6 px-3 py-2"><?php echo htmlspecialchars($group['department_name'] ?? ''); ?></span>
                        <span class="stage-badge stage-<?php echo $group['stage']; ?>">
                            <?php 
                            $stages = [
                                'title_hearing' => 'Title Hearing Phase',
                                'proposal' => 'Proposal Phase',
                                'implementation' => 'Final Defense Phase'
                            ];
                            echo $stages[$group['stage']] ?? 'Unknown Stage';
                            ?>
                        </span>
                    </div>
                </div>
                <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">
                    <div class="text-muted">
                        <i class="fas fa-calendar me-2"></i>
                        Created: <?php echo date('M j, Y', strtotime($group['created_at'])); ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Group Members -->
            <div class="col-lg-6">
                <div class="premium-card">
                    <div class="section-header">
                        <h5>
                            <i class="fas fa-user-friends"></i>
                            Group Members (<?php echo count($members); ?>)
                        </h5>
                    </div>
                    <?php foreach ($members as $member): ?>
                    <div class="member-card <?php echo $member['group_role'] === 'leader' ? 'leader-card' : ''; ?>">
                        <div class="d-flex align-items-center">
                            <div class="me-3">
                                <?php if ($member['profile_picture']): ?>
                                    <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($member['profile_picture']); ?>" 
                                         class="member-avatar" alt="Profile">
                                <?php else: ?>
                                    <div class="member-avatar-placeholder">
                                        <i class="fas fa-user"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="flex-grow-1">
                                <div class="member-name">
                                    <?php echo htmlspecialchars($member['full_name'] ?? ''); ?>
                                    <?php if ($member['group_role'] === 'leader'): ?>
                                        <i class="fas fa-crown text-warning ms-2"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="member-details">
                                    <?php echo htmlspecialchars($member['course_code'] ?? 'N/A'); ?> - 
                                    <?php echo htmlspecialchars($member['academic_year'] ?? 'N/A'); ?> 
                                    Section <?php echo htmlspecialchars($member['section'] ?? 'N/A'); ?>
                                </div>
                                <div class="member-details">
                                    <i class="fas fa-envelope me-1"></i>
                                    <?php echo htmlspecialchars($member['email'] ?? ''); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Progress & Faculty -->
            <div class="col-lg-6">
                <!-- Progress Overview -->
                <div class="premium-card">
                    <div class="section-header">
                        <h5>
                            <i class="fas fa-chart-line"></i>
                            Progress Overview
                        </h5>
                    </div>
                    <div class="progress-container">
                        <div class="d-flex justify-content-between mb-3">
                            <span class="fw-semibold">Checklist Progress</span>
                            <span class="text-muted"><?php echo $completed_items; ?>/<?php echo $total_items; ?> items</span>
                        </div>
                        <div class="progress mb-3">
                            <div class="progress-bar" style="width: <?php echo $progress_percentage; ?>%"></div>
                        </div>
                        <div class="text-center">
                            <span class="fw-bold text-primary"><?php echo round($progress_percentage); ?>%</span>
                            <span class="text-muted ms-1">Complete</span>
                        </div>
                    </div>
                    <div class="stats-grid">
                        <div class="stat-item">
                            <div class="stat-number text-primary"><?php echo count($documents); ?></div>
                            <div class="stat-label">Documents</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number text-success">
                                <?php echo count(array_filter($documents, function($doc) { return $doc['status'] === 'approved'; })); ?>
                            </div>
                            <div class="stat-label">Approved</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number text-warning"><?php echo count($defenses); ?></div>
                            <div class="stat-label">Defenses</div>
                        </div>
                    </div>
                </div>

                <!-- Assigned Faculty -->
                <div class="premium-card">
                    <div class="section-header">
                        <h5>
                            <i class="fas fa-chalkboard-teacher"></i>
                            Assigned Faculty
                        </h5>
                    </div>
                    <div class="faculty-info">
                        <div class="faculty-role">Research Advisor</div>
                        <?php if ($group['advisor_name']): ?>
                            <div class="faculty-name"><?php echo htmlspecialchars($group['advisor_name'] ?? ''); ?></div>
                            <div class="faculty-email"><?php echo htmlspecialchars($group['advisor_email'] ?? ''); ?></div>
                        <?php else: ?>
                            <div class="text-muted">Not assigned</div>
                        <?php endif; ?>
                    </div>
                    <div class="faculty-info">
                        <div class="faculty-role">Research Coordinator</div>
                        <?php if ($group['coordinator_name']): ?>
                            <div class="faculty-name"><?php echo htmlspecialchars($group['coordinator_name'] ?? ''); ?></div>
                            <div class="faculty-email"><?php echo htmlspecialchars($group['coordinator_email'] ?? ''); ?></div>
                        <?php else: ?>
                            <div class="text-muted">Not assigned</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Documents -->
        <div class="premium-card">
            <div class="section-header">
                <h5>
                    <i class="fas fa-file-alt"></i>
                    Submitted Documents (<?php echo count($documents); ?>)
                </h5>
            </div>
            <?php if (empty($documents)): ?>
                <div class="empty-state">
                    <i class="fas fa-file-alt"></i>
                    <h6>No documents submitted yet</h6>
                    <p class="text-muted">Documents will appear here once the group starts submitting them.</p>
                </div>
            <?php else: ?>
                <?php foreach ($documents as $doc): ?>
                <div class="document-item">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="flex-grow-1">
                            <div class="document-title"><?php echo htmlspecialchars($doc['title'] ?? ''); ?></div>
                            <div class="document-description"><?php echo htmlspecialchars($doc['description'] ?? ''); ?></div>
                            <div class="document-meta">
                                <i class="fas fa-user me-1"></i>
                                Submitted by <?php echo htmlspecialchars($doc['submitted_by_name'] ?? 'Unknown'); ?> on 
                                <?php echo date('M j, Y g:i A', strtotime($doc['created_at'])); ?>
                            </div>
                        </div>
                        <div class="text-end ms-3">
                            <span class="status-badge status-<?php echo $doc['status'] ?? 'pending'; ?>">
                                <?php echo ucfirst($doc['status'] ?? 'pending'); ?>
                            </span>
                            <div class="mt-2">
                                <?php if (!empty($doc['file_path'])): ?>
                                    <a href="<?php echo htmlspecialchars($doc['file_path'] ?? ''); ?>" 
                                       class="btn-premium btn-outline-premium" target="_blank">
                                        <i class="fas fa-download"></i> Download
                                    </a>
                                <?php elseif (!empty($doc['drive_link'])): ?>
                                    <a href="<?php echo htmlspecialchars($doc['drive_link'] ?? ''); ?>" 
                                       class="btn-premium btn-outline-premium" target="_blank">
                                        <i class="fas fa-external-link-alt"></i> View Link
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Defense Schedules -->
        <?php if (!empty($defenses)): ?>
        <div class="premium-card">
            <div class="section-header">
                <h5>
                    <i class="fas fa-calendar-alt"></i>
                    Defense Schedules
                </h5>
            </div>
            <div class="table-responsive">
                <table class="table table-premium">
                    <thead>
                        <tr>
                            <th>Defense Type</th>
                            <th>Date & Time</th>
                            <th>Venue</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($defenses as $defense): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold"><?php echo ucfirst($defense['defense_type']); ?> Defense</span>
                            </td>
                            <td>
                                <div class="fw-semibold"><?php echo date('M j, Y', strtotime($defense['defense_date'])); ?></div>
                                <small class="text-muted"><?php echo date('g:i A', strtotime($defense['defense_time'])); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($defense['venue'] ?? 'TBA'); ?></td>
                            <td>
                                <?php
                                // Determine proper status based on defense_result, not generic status
                                $display_status = 'scheduled';
                                $status_class = 'scheduled';
                                
                                if (!empty($defense['defense_result'])) {
                                    // Use the official defense result
                                    $display_status = strtoupper($defense['defense_result']);
                                    $status_class = strtolower(str_replace(' ', '_', $defense['defense_result']));
                                } else {
                                    // Check if defense date has passed
                                    $defense_datetime = new DateTime($defense['defense_date']);
                                    $current_date = new DateTime();
                                    
                                    if ($defense_datetime < $current_date) {
                                        $display_status = 'PENDING RESULT';
                                        $status_class = 'pending_result';
                                    } else {
                                        $display_status = 'SCHEDULED';
                                        $status_class = 'scheduled';
                                    }
                                }
                                ?>
                                <span class="status-badge status-<?php echo $status_class; ?>">
                                    <?php echo $display_status; ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add smooth animations
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.premium-card, .member-card, .document-item');
            
            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.style.opacity = '1';
                        entry.target.style.transform = 'translateY(0)';
                    }
                });
            });

            cards.forEach((card) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
                observer.observe(card);
            });
        });
    </script>
</body>
</html>