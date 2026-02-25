<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if (!isset($_GET['id'])) {
    $_SESSION['error_message'] = "Group ID is required";
    header("Location: research-groups.php");
    exit;
}

try {
    // Get group details
    $stmt = $conn->prepare("SELECT rg.*, d.name AS department_name, u.full_name as advisor_name, u.email as advisor_email 
                           FROM research_groups rg 
                           LEFT JOIN departments d ON rg.department_id = d.id 
                           LEFT JOIN users u ON rg.advisor_id = u.id 
                           WHERE rg.id = ? AND rg.status = 'active'");
    $stmt->execute([$_GET['id']]);
    $group = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$group) {
        $_SESSION['error_message'] = "Group not found";
        header("Location: research-groups.php");
        exit;
    }

    // Get group members (removed status filter since column doesn't exist)
    $stmt_members = $conn->prepare("SELECT gm.*, u.first_name, u.last_name, u.full_name, u.email, u.student_id 
                                   FROM group_members gm 
                                   JOIN users u ON gm.user_id = u.id 
                                   WHERE gm.group_id = ?
                                   ORDER BY 
                                       CASE WHEN gm.role = 'leader' THEN 0 ELSE 1 END,
                                       u.last_name, u.first_name");
    $stmt_members->execute([$_GET['id']]);
    $members = $stmt_members->fetchAll(PDO::FETCH_ASSOC);

    // Get documents count
    $stmt_docs = $conn->prepare("SELECT COUNT(*) as doc_count FROM documents WHERE group_id = ?");
    $stmt_docs->execute([$_GET['id']]);
    $doc_count = $stmt_docs->fetch(PDO::FETCH_ASSOC)['doc_count'];

    // Get submitted titles count
    $stmt_titles = $conn->prepare("SELECT COUNT(*) as title_count FROM student_title_submissions WHERE group_id = ?");
    $stmt_titles->execute([$_GET['id']]);
    $title_count = $stmt_titles->fetch(PDO::FETCH_ASSOC)['title_count'];

} catch (PDOException $e) {
    $_SESSION['error_message'] = "Database error: " . $e->getMessage();
    header("Location: research-groups.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Research Group - Coordinator Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow:rgb(255, 255, 255);
            --pure-white: #ffffff;
            --text-dark: #1f2937;
            --text-light: #ffffff;
            --border-color: #e5e7eb;
            --success-green: #10b981;
            --warning-orange: #f59e0b;
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--light-yellow) 100%);
            min-height: 100vh;
            padding: 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .container {
            max-width: 1200px;
            margin: 60px auto 0;
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: var(--text-light);
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            border-radius: 12px;
            border: 2px solid var(--accent-yellow);
            box-shadow: 0 4px 15px rgba(30, 64, 175, 0.3);
            z-index: 1000;
        }

        .back-button:hover {
            transform: translateX(-5px) translateY(-2px);
            box-shadow: 0 8px 25px rgba(30, 64, 175, 0.4);
            color: var(--accent-yellow);
            background: linear-gradient(135deg, var(--secondary-blue) 0%, var(--primary-blue) 100%);
        }

        .card {
            border: none;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(30, 64, 175, 0.15);
            background: var(--pure-white);
            overflow: hidden;
            border: 3px solid var(--accent-yellow);
            position: relative;
            margin-bottom: 2rem;
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue) 0%, var(--accent-yellow) 50%, var(--secondary-blue) 100%);
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            color: var(--text-light);
            padding: 2rem;
            border-bottom: 3px solid var(--accent-yellow);
            position: relative;
        }

        .card-header::after {
            content: '';
            position: absolute;
            bottom: -3px;
            left: 50%;
            transform: translateX(-50%);
            width: 100px;
            height: 6px;
            background: var(--accent-yellow);
            border-radius: 3px;
        }

        .card-header h4 {
            font-weight: 700;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
            margin: 0;
        }

        .card-body {
            padding: 2.5rem;
            background: linear-gradient(180deg, var(--pure-white) 0%, rgba(219, 234, 254, 0.1) 100%);
        }

        .info-row {
            margin-bottom: 2rem;
            padding: 1.5rem;
            border-radius: 15px;
            transition: all 0.3s ease;
            border: 2px solid transparent;
            background: var(--pure-white);
            box-shadow: 0 2px 10px rgba(30, 64, 175, 0.08);
        }

        .info-row:hover {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 100%);
            border-color: var(--accent-yellow);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(30, 64, 175, 0.15);
        }

        .fw-bold {
            color: var(--primary-blue);
            font-size: 1.2rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge {
            background: linear-gradient(135deg, var(--accent-yellow) 0%, var(--warning-orange) 100%) !important;
            color: var(--text-dark) !important;
            padding: 0.8rem 1.2rem;
            font-size: 0.9rem;
            font-weight: 600;
            border: 2px solid var(--primary-blue);
            border-radius: 25px;
            text-transform: uppercase;
            letter-spacing: 1px;
            box-shadow: 0 4px 15px rgba(251, 191, 36, 0.3);
        }

        .btn-secondary {
            background: linear-gradient(135deg, var(--pure-white) 0%, var(--light-blue) 100%);
            color: var(--primary-blue);
            border: 2px solid var(--accent-yellow);
            transition: all 0.3s ease;
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-secondary:hover {
            background: linear-gradient(135deg, var(--accent-yellow) 0%, var(--warning-orange) 100%);
            color: var(--text-dark);
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(251, 191, 36, 0.4);
            border-color: var(--primary-blue);
        }

        .detail-value {
            color: var(--text-dark);
            font-size: 1.1rem;
            font-weight: 500;
            padding: 0.8rem;
            background: rgba(219, 234, 254, 0.3);
            border-radius: 8px;
            border-left: 4px solid var(--secondary-blue);
        }

        .member-card {
            background: linear-gradient(135deg, var(--pure-white) 0%, var(--light-yellow) 100%);
            border: 2px solid var(--accent-yellow);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(251, 191, 36, 0.2);
        }

        .member-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(251, 191, 36, 0.3);
            border-color: var(--primary-blue);
        }

        .member-role {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            color: var(--text-light);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-block;
            margin-bottom: 0.5rem;
        }

        .stats-card {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 100%);
            border: 2px solid var(--secondary-blue);
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(59, 130, 246, 0.2);
        }

        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(59, 130, 246, 0.3);
            border-color: var(--accent-yellow);
        }

        .stats-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }

        .stats-label {
            color: var(--text-dark);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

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

        .card {
            animation: fadeInUp 0.6s ease-out;
        }

        .info-row:nth-child(odd) {
            animation: fadeInUp 0.8s ease-out;
        }

        .info-row:nth-child(even) {
            animation: fadeInUp 1s ease-out;
        }

        .member-card {
            animation: fadeInUp 0.7s ease-out;
        }

        .stats-card {
            animation: fadeInUp 0.9s ease-out;
        }
    </style>
</head>
<body>
    <a href="research-groups.php" class="back-button">
        <i class="fas fa-arrow-left me-2"></i> Back to Groups
    </a>
    
    <div class="container py-5">
        <!-- Group Details Card -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h4><i class="fas fa-users me-3"></i>Research Group Details</h4>
                <a href="research-groups.php" class="btn btn-secondary">
                    <i class="fas fa-list me-2"></i> View All Groups
                </a>
            </div>
            <div class="card-body">
                <div class="info-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-tag me-2"></i>Group Name:
                        </div>
                        <div class="col-md-8 detail-value">
                            <?php echo htmlspecialchars($group['group_name']); ?>
                        </div>
                    </div>
                </div>
                
                <div class="info-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-book me-2"></i>Research Title:
                        </div>
                        <div class="col-md-8 detail-value">
                            <?php echo htmlspecialchars($group['research_title'] ?? 'Not specified'); ?>
                        </div>
                    </div>
                </div>
                
                <div class="info-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-user-tie me-2"></i>Advisor:
                        </div>
                        <div class="col-md-8 detail-value">
                            <?php echo htmlspecialchars($group['advisor_name'] ?? $group['advisor'] ?? 'No Advisor Assigned'); ?>
                            <?php if ($group['advisor_email']): ?>
                                <br><small class="text-muted"><i class="fas fa-envelope me-1"></i><?php echo htmlspecialchars($group['advisor_email']); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <?php if ($group['department_name']): ?>
                <div class="info-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-building me-2"></i>Department:
                        </div>
                        <div class="col-md-8 detail-value">
                            <?php echo htmlspecialchars($group['department_name']); ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="info-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-chart-line me-2"></i>Current Stage:
                        </div>
                        <div class="col-md-8">
                            <span class="badge">
                                <i class="fas fa-flag me-2"></i><?php 
                                    // Map database stage values to display names
                                    $stageDisplay = [
                                        'proposal' => 'TITLE HEARING PHASE',
                                        'methodology' => 'PROPOSAL PHASE',
                                        'implementation' => 'FINAL ORAL DEFENSE PHASE'
                                    ];
                                    echo $stageDisplay[$group['stage']] ?? ucfirst(str_replace('_', ' ', htmlspecialchars($group['stage'])));
                                ?>
                            </span>
                        </div>
                    </div>
                </div>
                
                <?php if ($group['created_at']): ?>
                <div class="info-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-calendar me-2"></i>Created Date:
                        </div>
                        <div class="col-md-8 detail-value">
                            <?php echo date('F j, Y', strtotime($group['created_at'])); ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="stats-card">
                    <div class="stats-number"><?php echo count($members); ?></div>
                    <div class="stats-label">
                        <i class="fas fa-users me-2"></i>Total Members
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stats-card">
                    <div class="stats-number"><?php echo $doc_count; ?></div>
                    <div class="stats-label">
                        <i class="fas fa-file-alt me-2"></i>Documents Submitted
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stats-card">
                    <div class="stats-number"><?php echo $title_count; ?></div>
                    <div class="stats-label">
                        <i class="fas fa-heading me-2"></i>Title Submissions
                    </div>
                </div>
            </div>
        </div>

        <!-- Group Members Card -->
        <div class="card">
            <div class="card-header">
                <h4><i class="fas fa-user-friends me-3"></i>Group Members</h4>
            </div>
            <div class="card-body">
                <?php if (empty($members)): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No members found for this group.</p>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach ($members as $member): ?>
                            <div class="col-md-6 mb-3">
                                <div class="member-card">
                                    <div class="member-role">
                                        <i class="fas fa-user-tag me-2"></i><?php echo ucfirst(htmlspecialchars($member['role'])); ?>
                                    </div>
                                    <h5 class="mb-2" style="color: var(--primary-blue); font-weight: 600;">
                                        <i class="fas fa-user me-2"></i><?php 
                                            // Use full_name if available, otherwise combine first_name and last_name
                                            if (!empty($member['full_name'])) {
                                                echo htmlspecialchars($member['full_name']);
                                            } else {
                                                echo htmlspecialchars(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? ''));
                                            }
                                        ?>
                                    </h5>
                                    <?php if (!empty($member['student_id'])): ?>
                                    <p class="mb-1" style="color: var(--text-dark);">
                                        <i class="fas fa-id-card me-2"></i><strong>Student ID:</strong> <?php echo htmlspecialchars($member['student_id']); ?>
                                    </p>
                                    <?php endif; ?>
                                    <?php if (!empty($member['email'])): ?>
                                    <p class="mb-0" style="color: var(--text-dark);">
                                        <i class="fas fa-envelope me-2"></i><strong>Email:</strong> <?php echo htmlspecialchars($member['email']); ?>
                                    </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>