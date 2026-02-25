<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/page_visit_tracker.php');

// Get student's group information
$stmt = $conn->prepare("
    SELECT gm.group_id, gm.role, rg.group_name, rg.research_title, rg.advisor_id,
           u.full_name as advisor_name
    FROM group_members gm
    INNER JOIN research_groups rg ON gm.group_id = rg.id
    LEFT JOIN users u ON rg.advisor_id = u.id
    WHERE gm.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$group_info = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group_info) {
    $error_message = "You are not assigned to any research group.";
}

// Get monitoring history for the student's group
if ($group_info) {
    $stmt = $conn->prepare("
        SELECT rm.*, 
               CONCAT(s.first_name, ' ', s.last_name) as student_name,
               CONCAT(a.first_name, ' ', a.last_name) as advisor_name
        FROM research_monitoring rm
        INNER JOIN users s ON rm.student_id = s.id
        INNER JOIN users a ON rm.advisor_id = a.id
        WHERE rm.group_id = ?
        ORDER BY rm.monitoring_date DESC
    ");
    $stmt->execute([$group_info['group_id']]);
    $monitoring_entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
// Mark page as visited
$pageTracker = new PageVisitTracker($conn);
$pageTracker->markPageVisited($_SESSION['user_id'], 'research_monitoring', 'student');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Monitoring - Student</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --accent-yellow:rgb(255, 255, 255);
            --light-yellow:rgb(255, 255, 255);
            --pure-white: #ffffff;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --border-light: #e5e7eb;
            --shadow-light: 0 1px 3px rgba(0, 0, 0, 0.1);
            --shadow-medium: 0 4px 6px rgba(0, 0, 0, 0.1);
            --shadow-large: 0 10px 25px rgba(0, 0, 0, 0.15);
            --gradient-primary: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            --gradient-yellow: linear-gradient(135deg, var(--accent-yellow) 0%, #f59e0b 100%);
            --gradient-light: linear-gradient(135deg, var(--pure-white) 0%, var(--light-blue) 100%);
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--light-yellow) 100%);
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            color: var(--text-dark);
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: var(--primary-blue);
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: var(--pure-white);
            border-radius: 8px;
            border: none;
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.2);
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--pure-white);
            background: var(--primary-blue);
        }

        .back-button i {
            transition: transform 0.3s ease;
            margin-right: 8px;
        }

        .back-button:hover i {
            transform: translateX(-3px);
        }

        .main-content {
            margin-top: 100px;
            padding: 20px;
        }

        .page-title {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 2.5rem;
            margin-bottom: 2rem;
            text-align: center;
            text-shadow: 2px 2px 4px rgba(37, 99, 235, 0.1);
        }

        .card {
            border: 2px solid var(--light-blue);
            border-radius: 20px;
            box-shadow: var(--shadow-medium);
            margin-bottom: 20px;
            background: var(--pure-white);
            overflow: hidden;
            position: relative;
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-primary);
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-large);
            border-color: var(--primary-blue);
        }

        .card-header {
            background: var(--gradient-primary);
            color: var(--pure-white);
            border-radius: 18px 18px 0 0 !important;
            padding: 25px;
            border-bottom: 4px solid var(--accent-yellow);
        }

        .card-header h5 {
            margin: 0;
            font-weight: 700;
            font-size: 1.3rem;
        }

        .monitoring-entry {
            background: var(--gradient-light);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            border-left: 6px solid var(--accent-yellow);
            border-right: 2px solid var(--primary-blue);
            transition: all 0.3s ease;
            box-shadow: var(--shadow-light);
        }

        .monitoring-entry:hover {
            transform: translateY(-3px) translateX(5px);
            box-shadow: var(--shadow-medium);
            border-left-color: var(--primary-blue);
        }

        .monitoring-date {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 0.95rem;
            background: var(--light-yellow);
            padding: 8px 15px;
            border-radius: 20px;
            border: 2px solid var(--accent-yellow);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .purpose-text {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 100%);
            padding: 20px;
            border-radius: 12px;
            margin: 15px 0;
            border-left: 4px solid var(--primary-blue);
            border-top: 2px solid var(--accent-yellow);
        }

        .advisor-remarks {
            background: linear-gradient(135deg, var(--light-yellow) 0%, var(--pure-white) 100%);
            padding: 20px;
            border-radius: 12px;
            margin: 15px 0;
            border-left: 4px solid var(--accent-yellow);
            border-top: 2px solid var(--primary-blue);
        }

        .no-remarks {
            color: var(--primary-blue);
            font-style: italic;
            font-weight: 500;
        }

        .alert {
            border-radius: 15px;
            border: 2px solid var(--accent-yellow);
            background: var(--light-yellow);
            color: var(--text-dark);
            padding: 20px;
        }

        .group-info {
            background: var(--gradient-primary);
            color: var(--pure-white);
            padding: 30px;
            border-radius: 20px;
            margin-bottom: 25px;
            box-shadow: var(--shadow-medium);
            border: 3px solid var(--accent-yellow);
            position: relative;
        }

        .group-info::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-yellow);
        }

        .group-info h4 {
            font-weight: 700;
            margin-bottom: 15px;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.1);
        }

        .student-badge {
            background: var(--gradient-primary);
            color: var(--pure-white);
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            border: 2px solid var(--accent-yellow);
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .advisor-badge {
            background: var(--gradient-yellow);
            color: var(--text-dark);
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            border: 2px solid var(--primary-blue);
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .info-note {
            background: var(--gradient-light);
            border: 2px solid var(--primary-blue);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: var(--shadow-light);
        }

        .info-note .fas {
            color: var(--accent-yellow);
            font-size: 1.2rem;
        }

        .text-center i {
            color: var(--primary-blue);
        }

        .text-muted {
            color: var(--text-light) !important;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .back-button {
                top: 10px;
                left: 10px;
                padding: 10px 16px;
                font-size: 1rem;
            }

            .main-content {
                margin-top: 80px;
                padding: 15px;
            }

            .page-title {
                font-size: 2rem;
            }

            .monitoring-entry {
                padding: 20px;
            }

            .group-info {
                padding: 20px;
            }
        }

        @media (max-width: 576px) {
            .page-title {
                font-size: 1.8rem;
            }

            .monitoring-date {
                font-size: 0.85rem;
                padding: 6px 12px;
            }

            .student-badge,
            .advisor-badge {
                font-size: 0.8rem;
                padding: 6px 12px;
            }
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i>
        <span>Back to Dashboard</span>
    </a>

    <div class="container main-content">
        <div class="row">
            <div class="col-12">
                <h1 class="page-title">
                    <i class="fas fa-clipboard-list me-3"></i>Research Monitoring
                </h1>

                <?php if (isset($error_message)): ?>
                    <div class="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error_message; ?>
                    </div>
                <?php endif; ?>

                <?php if ($group_info): ?>
                    <!-- Group Information -->
                    <div class="group-info">
                        <h4><i class="fas fa-users me-2"></i><?php echo htmlspecialchars($group_info['group_name']); ?></h4>
                        <p class="mb-2"><strong>Research Title:</strong> <?php echo htmlspecialchars($group_info['research_title']); ?></p>
                        <p class="mb-0"><strong>Advisor:</strong> <?php echo htmlspecialchars($group_info['advisor_name'] ?? 'Not assigned'); ?></p>
                    </div>

                    <!-- Information Note -->
                    <div class="info-note">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Note:</strong> Monitoring entries are created by your advisor. You can view all monitoring activities and advisor remarks here.
                    </div>

                    <!-- Monitoring History -->
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-history me-2"></i>Monitoring History</h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($monitoring_entries)): ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-clipboard-list fa-4x text-muted mb-4"></i>
                                    <h5 class="text-muted">No monitoring entries yet</h5>
                                    <p class="text-muted">Your advisor will create monitoring entries as needed.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($monitoring_entries as $entry): ?>
                                    <div class="monitoring-entry">
                                        <div class="d-flex justify-content-between align-items-start mb-3">
                                            <div>
                                                <span class="student-badge">
                                                    <i class="fas fa-user"></i><?php echo htmlspecialchars($entry['student_name'] ?? ''); ?>
                                                </span>
                                            </div>
                                            <div class="monitoring-date">
                                                <i class="fas fa-calendar"></i>
                                                <?php echo date('M d, Y - h:i A', strtotime($entry['monitoring_date'])); ?>
                                            </div>
                                        </div>
                                        
                                        <div class="purpose-text">
                                            <strong><i class="fas fa-bullseye me-2"></i>Purpose:</strong>
                                            <p class="mb-0 mt-2"><?php echo nl2br(htmlspecialchars($entry['purpose'] ?? '')); ?></p>
                                        </div>

                                        <?php if (!empty($entry['advisor_remarks'])): ?>
                                            <div class="advisor-remarks">
                                                <strong><i class="fas fa-comment me-2"></i>Advisor Remarks:</strong>
                                                <p class="mb-2 mt-2"><?php echo nl2br(htmlspecialchars($entry['advisor_remarks'] ?? '')); ?></p>
                                                <div class="text-end">
                                                    <span class="advisor-badge">
                                                        <i class="fas fa-user-tie"></i><?php echo htmlspecialchars($entry['advisor_name'] ?? ''); ?>
                                                    </span>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="advisor-remarks">
                                                <span class="no-remarks">
                                                    <i class="fas fa-clock me-2"></i>Waiting for advisor remarks...
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>