<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'advisor') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (!isset($_GET['id'])) {
    $_SESSION['error_message'] = "Group ID is required";
    header("Location: assigned_groups.php");
    exit;
}

try {
    // Get group details with advisor verification
    $stmt = $conn->prepare("
        SELECT rg.*, d.name as department_name,
               CONCAT(u.first_name, ' ', u.last_name) as advisor_name
        FROM research_groups rg
        LEFT JOIN departments d ON rg.department_id = d.id
        LEFT JOIN users u ON rg.advisor_id = u.id
        WHERE rg.id = ? AND rg.advisor_id = ? AND rg.status = 'active'
    ");
    $stmt->execute([$_GET['id'], $_SESSION['user_id']]);
    $group = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$group) {
        $_SESSION['error_message'] = "Group not found or you don't have access to this group";
        header("Location: assigned_groups.php");
        exit;
    }

    // Get group members with profile pictures
    $stmt = $conn->prepare("
        SELECT gm.role, 
               COALESCE(u.full_name, CONCAT(u.first_name, ' ', u.last_name)) as full_name,
               u.first_name, u.last_name, u.student_id, u.email, u.profile_picture,
               u.academic_year, u.section
        FROM group_members gm
        INNER JOIN users u ON gm.user_id = u.id
        WHERE gm.group_id = ?
        ORDER BY gm.role DESC, u.last_name, u.first_name
    ");
    $stmt->execute([$_GET['id']]);
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get checklist progress
    $stmt = $conn->prepare("
        SELECT 
            COUNT(ci.id) as total_items,
            SUM(CASE WHEN ci.is_completed = 1 THEN 1 ELSE 0 END) as completed_items
        FROM checklist_items ci
        LEFT JOIN checklist_multiple_headers cmh ON ci.header_id = cmh.id
        WHERE ci.group_id = ? OR cmh.group_id = ?
    ");
    $stmt->execute([$_GET['id'], $_GET['id']]);
    $checklist_progress = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get documents submitted by group members (excluding scanned documents)
    $stmt = $conn->prepare("
        SELECT d.*, 
               COALESCE(u.full_name, CONCAT(u.first_name, ' ', u.last_name)) as submitted_by_name,
               u.email as submitted_by_email
        FROM documents d
        LEFT JOIN users u ON COALESCE(d.submitted_by, d.user_id) = u.id
        WHERE d.group_id = ? AND d.submission_type != 'scanned'
        ORDER BY d.submission_date DESC
        LIMIT 10
    ");
    $stmt->execute([$_GET['id']]);
    $group_documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get recent monitoring entries
    $stmt = $conn->prepare("
        SELECT rm.*, 
               COALESCE(CONCAT(COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, '')), 'Unknown Student') as student_name
        FROM research_monitoring rm
        INNER JOIN users s ON rm.student_id = s.id
        WHERE rm.group_id = ?
        ORDER BY rm.monitoring_date DESC
        LIMIT 5
    ");
    $stmt->execute([$_GET['id']]);
    $recent_monitoring = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $_SESSION['error_message'] = "Database error: " . $e->getMessage();
    header("Location: assigned_groups.php");
    exit;
}

$progress_percentage = $checklist_progress['total_items'] > 0 
    ? ($checklist_progress['completed_items'] / $checklist_progress['total_items']) * 100 
    : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Group Details - Advisor Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow:rgb(255, 255, 255);
            --success-green: #10b981;
            --pure-white: #ffffff;
            --text-dark: #1f2937;
            --text-light: #ffffff;
            --border-color: #e5e7eb;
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
            box-shadow: 0 4px 15px rgba(30, 58, 138, 0.3);
            z-index: 1000;
        }

        .back-button:hover {
            transform: translateX(-5px) translateY(-2px);
            box-shadow: 0 8px 25px rgba(30, 58, 138, 0.4);
            color: var(--accent-yellow);
            background: linear-gradient(135deg, var(--secondary-blue) 0%, var(--primary-blue) 100%);
        }

        .card {
            border: none;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(30, 58, 138, 0.15);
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
        }

        .card-body {
            padding: 2.5rem;
            background: linear-gradient(180deg, var(--pure-white) 0%, rgba(219, 234, 254, 0.1) 100%);
        }

        .detail-row {
            margin-bottom: 2rem;
            padding: 1.5rem;
            border-radius: 15px;
            transition: all 0.3s ease;
            border: 2px solid transparent;
            background: var(--pure-white);
            box-shadow: 0 2px 10px rgba(30, 58, 138, 0.08);
        }

        .detail-row:hover {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 100%);
            border-color: var(--accent-yellow);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(30, 58, 138, 0.15);
        }

        .fw-bold {
            color: var(--primary-blue);
            font-size: 1.2rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .detail-value {
            color: var(--text-dark);
            font-size: 1.1rem;
            font-weight: 500;
            padding: 0.5rem;
            background: rgba(219, 234, 254, 0.3);
            border-radius: 8px;
            border-left: 4px solid var(--secondary-blue);
        }

        .badge {
            background: linear-gradient(135deg, var(--accent-yellow) 0%, #f59e0b 100%) !important;
            color: var(--text-dark) !important;
            padding: 1rem 1.5rem;
            font-size: 1rem;
            font-weight: 600;
            border: 2px solid var(--primary-blue);
            border-radius: 25px;
            text-transform: uppercase;
            letter-spacing: 1px;
            box-shadow: 0 4px 15px rgba(251, 191, 36, 0.3);
        }

        .progress {
            height: 20px;
            border-radius: 10px;
            background-color: #e5e7eb;
            overflow: hidden;
        }

        .progress-bar {
            background: linear-gradient(135deg, var(--success-green) 0%, #059669 100%);
            transition: width 0.6s ease;
        }

        .document-item {
            background: var(--pure-white);
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s ease;
            position: relative;
            border-left: 4px solid var(--secondary-blue);
        }

        .document-item:hover {
            border-color: var(--accent-yellow);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(30, 58, 138, 0.1);
        }

        .document-header {
            display: flex;
            justify-content: between;
            align-items: flex-start;
            margin-bottom: 1rem;
        }

        .document-title {
            font-weight: 600;
            color: var(--primary-blue);
            font-size: 1.1rem;
            margin: 0 0 0.5rem 0;
            line-height: 1.3;
        }

        .document-type {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 100%);
            color: var(--primary-blue);
            padding: 0.3rem 0.8rem;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 1px solid var(--secondary-blue);
        }

        .document-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px solid #f0f0f0;
        }

        .document-submitter {
            color: #666;
            font-size: 0.9rem;
        }

        .document-date {
            color: #888;
            font-size: 0.85rem;
        }

        .status-badge {
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-pending {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: #92400e;
            border: 1px solid #f59e0b;
        }

        .status-approved {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            border: 1px solid #10b981;
        }

        .status-rejected {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            border: 1px solid #ef4444;
        }

        .status-reviewed {
            background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
            color: #3730a3;
            border: 1px solid #6366f1;
        }

        .member-card {
            background: var(--pure-white);
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s ease;
            position: relative;
        }

        .member-card:hover {
            border-color: var(--accent-yellow);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(30, 58, 138, 0.1);
        }

        .member-profile {
            display: flex;
            align-items: flex-start;
            margin-bottom: 0.5rem;
            width: 100%;
            min-height: 70px;
        }

        .profile-picture {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            margin-right: 15px;
            object-fit: cover;
            border: 2px solid #e0e0e0;
        }

        .member-info h6 {
            margin: 0;
            font-weight: 600;
            color: #333 !important;
            font-size: 1.1rem;
            display: block !important;
            visibility: visible !important;
        }

        .member-email {
            margin: 4px 0 0 0 !important;
            font-size: 0.9rem !important;
            color: #666 !important;
            font-weight: 400 !important;
            display: block !important;
            visibility: visible !important;
            line-height: 1.3 !important;
            text-align: left !important;
            overflow: visible !important;
            white-space: nowrap !important;
            text-overflow: clip !important;
        }

        .leader-crown {
            position: absolute;
            top: -8px;
            left: 35px;
            background: #fbbf24;
            color: #333;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .leader-crown i {
            margin-right: 4px;
            font-size: 0.8rem;
        }

        .role-leader {
            background: linear-gradient(135deg, var(--accent-yellow) 0%, #f59e0b 100%);
            color: var(--text-dark);
        }

        .role-member {
            background: linear-gradient(135deg, var(--secondary-blue) 0%, var(--primary-blue) 100%);
            color: var(--text-light);
        }

        .monitoring-entry {
            background: var(--pure-white);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 1rem;
            border-left: 4px solid var(--secondary-blue);
        }

        .btn-custom {
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            margin: 0.5rem;
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            color: var(--text-light);
            border: 2px solid var(--accent-yellow);
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, var(--secondary-blue) 0%, var(--primary-blue) 100%);
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(30, 58, 138, 0.4);
            color: var(--text-light);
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
    </style>
</head>
<body>
    <a href="assigned_groups.php" class="back-button">
        <i class="fas fa-arrow-left me-2"></i> Back to Assigned Groups
    </a>
    
    <div class="container py-5">
        <!-- Group Information Card -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h4 class="mb-0"><i class="fas fa-users me-3"></i>Group Details</h4>
                <div>
                        
                </div>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-tag me-2"></i>Group Name:
                        </div>
                        <div class="col-md-8 detail-value">
                            <?php echo htmlspecialchars($group['group_name']); ?>
                        </div>
                    </div>
                </div>
                
                <div class="detail-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-book me-2"></i>Research Title:
                        </div>
                        <div class="col-md-8 detail-value">
                            <?php echo htmlspecialchars($group['research_title']); ?>
                        </div>
                    </div>
                </div>
                
                <div class="detail-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-building me-2"></i>Department:
                        </div>
                        <div class="col-md-8 detail-value">
                            <?php echo htmlspecialchars($group['department_name'] ?? 'Not specified'); ?>
                        </div>
                    </div>
                </div>
                
                <div class="detail-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-chart-line me-2"></i>Current Stage:
                        </div>
                        <div class="col-md-8">
                            <span class="badge">
                                <i class="fas fa-flag me-2"></i><?php echo ucfirst(htmlspecialchars($group['stage'])); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="detail-row">
                    <div class="row">
                        <div class="col-md-4 fw-bold">
                            <i class="fas fa-tasks me-2"></i>Progress:
                        </div>
                        <div class="col-md-8">
                            <div class="d-flex justify-content-between mb-2">
                                <span><?php echo $checklist_progress['completed_items']; ?>/<?php echo $checklist_progress['total_items']; ?> tasks completed</span>
                                <span><?php echo number_format($progress_percentage, 1); ?>%</span>
                            </div>
                            <div class="progress">
                                <div class="progress-bar" style="width: <?php echo $progress_percentage; ?>%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Group Members Card -->
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0"><i class="fas fa-user-friends me-3"></i>Group of members:</h4>
            </div>
            <div class="card-body">
                <?php if (empty($members)): ?>
                    <p class="text-muted">No members assigned to this group yet.</p>
                <?php else: ?>
                    <?php foreach ($members as $member): ?>
                        <div class="member-card">
                            <?php if ($member['role'] === 'leader'): ?>
                                <div class="leader-crown">
                                    <i class="fas fa-crown"></i> Leader
                                </div>
                            <?php endif; ?>
                            
                            <div class="member-profile">
                                <img src="../uploads/profile_pictures/<?php echo !empty($member['profile_picture']) ? htmlspecialchars($member['profile_picture']) : 'default-avatar.png'; ?>" 
                                     alt="Profile Picture" 
                                     class="profile-picture"
                                     onerror="this.src='../assets/images/default-avatar.png'">
                                <div class="member-info">
                                    <h6><?php echo strtoupper(htmlspecialchars($member['full_name'] ?? 'Unknown Member')); ?></h6>
                                    <p class="member-email text-muted mb-0"><?php echo htmlspecialchars($member['email']); ?></p>
                                    <?php if (!empty($member['academic_year']) || !empty($member['section'])): ?>
                                        <div class="academic-info mt-1">
                                            <?php 
                                            $academic_display = '';
                                            if (!empty($member['academic_year'])) {
                                                // Format academic year display
                                                $year = $member['academic_year'];
                                                if (is_numeric($year)) {
                                                    switch ($year) {
                                                        case '1': $academic_display = '1st Year'; break;
                                                        case '2': $academic_display = '2nd Year'; break;
                                                        case '3': $academic_display = '3rd Year'; break;
                                                        case '4': $academic_display = '4th Year'; break;
                                                        default: $academic_display = $year . ' Year'; break;
                                                    }
                                                } else {
                                                    $academic_display = $year;
                                                }
                                            }
                                            
                                            if (!empty($member['section'])) {
                                                $academic_display .= (!empty($academic_display) ? ' - ' : '') . 'Section ' . $member['section'];
                                            }
                                            ?>
                                            <small class="text-primary"><?php echo htmlspecialchars($academic_display); ?></small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Document Backlog Card -->
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0"><i class="fas fa-file-alt me-3"></i>Document Backlog</h4>
            </div>
            <div class="card-body">
                <?php if (empty($group_documents)): ?>
                    <p class="text-muted">No documents submitted yet.</p>
                <?php else: ?>
                    <?php foreach ($group_documents as $document): ?>
                        <div class="document-item">
                            <div class="document-header">
                                <div class="flex-grow-1">
                                    <h6 class="document-title"><?php echo htmlspecialchars($document['title'] ?? 'Untitled Document'); ?></h6>
                                    <span class="document-type"><?php echo htmlspecialchars($document['document_type'] ?? 'Unknown Type'); ?></span>
                                </div>
                                <div class="ms-3">
                                    <?php
                                    $status_class = 'status-pending';
                                    switch($document['status'] ?? 'pending') {
                                        case 'approved':
                                            $status_class = 'status-approved';
                                            break;
                                        case 'rejected':
                                            $status_class = 'status-rejected';
                                            break;
                                        case 'reviewed':
                                            $status_class = 'status-reviewed';
                                            break;
                                        default:
                                            $status_class = 'status-pending';
                                    }
                                    ?>
                                    <span class="status-badge <?php echo $status_class; ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', htmlspecialchars($document['status'] ?? 'pending'))); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="document-meta">
                                <div class="document-submitter">
                                    <i class="fas fa-user me-1"></i>
                                    Submitted by: <strong><?php echo htmlspecialchars($document['submitted_by_name'] ?? 'Unknown'); ?></strong>
                                    <br>
                                    <i class="fas fa-envelope me-1"></i>
                                    <?php echo htmlspecialchars($document['submitted_by_email'] ?? 'No email'); ?>
                                </div>
                                <div class="document-date">
                                    <i class="fas fa-calendar me-1"></i>
                                    <?php echo date('M d, Y - h:i A', strtotime($document['submission_date'])); ?>
                                </div>
                            </div>
                            
                            <?php 
                            // Check if document has a Google Drive link (either in drive_link or file_path)
                            $google_drive_link = '';
                            if (!empty($document['drive_link']) && (strpos($document['drive_link'], 'drive.google.com') !== false || strpos($document['drive_link'], 'docs.google.com') !== false)) {
                                $google_drive_link = $document['drive_link'];
                            } elseif (!empty($document['file_path']) && (strpos($document['file_path'], 'drive.google.com') !== false || strpos($document['file_path'], 'docs.google.com') !== false)) {
                                $google_drive_link = $document['file_path'];
                            }
                            ?>
                            
                            <?php if (!empty($google_drive_link)): ?>
                                <div class="mt-2">
                                    <a href="<?php echo htmlspecialchars($google_drive_link); ?>" 
                                       target="_blank" 
                                       class="btn btn-sm btn-outline-success">
                                        <i class="fab fa-google-drive me-1"></i>
                                        View Google Drive Document
                                    </a>
                                </div>
                            <?php elseif (!empty($document['file_path']) && !str_starts_with($document['file_path'], '../uploads/')): ?>
                                <div class="mt-2">
                                    <a href="<?php echo htmlspecialchars($document['file_path']); ?>" 
                                       target="_blank" 
                                       class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-external-link-alt me-1"></i>
                                        View Document
                                    </a>
                                </div>
                            <?php elseif (!empty($document['file_path']) && str_starts_with($document['file_path'], '../uploads/')): ?>
                                <div class="mt-2">
                                    <a href="<?php echo htmlspecialchars($document['file_path']); ?>" 
                                       target="_blank" 
                                       class="btn btn-sm btn-outline-info">
                                        <i class="fas fa-download me-1"></i>
                                        Download File
                                    </a>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($document['advisor_comments'])): ?>
                                <div class="mt-2 p-2 bg-light rounded">
                                    <small class="text-muted">
                                        <strong>Advisor Comments:</strong> <?php echo htmlspecialchars($document['advisor_comments'] ?? ''); ?>
                                    </small>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    
                    
                    
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Monitoring Card -->
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0"><i class="fas fa-clipboard-list me-3"></i>Recent Monitoring Activities</h4>
            </div>
            <div class="card-body">
                <?php if (empty($recent_monitoring)): ?>
                    <p class="text-muted">No monitoring entries yet.</p>
                <?php else: ?>
                    <?php foreach ($recent_monitoring as $entry): ?>
                        <div class="monitoring-entry">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <h6 class="mb-1">
                                    <i class="fas fa-user me-2"></i>
                                    <?php echo htmlspecialchars($entry['student_name'] ?? 'Unknown Student'); ?>
                                </h6>
                                <small class="text-muted">
                                    <i class="fas fa-calendar me-1"></i>
                                    <?php echo date('M d, Y - h:i A', strtotime($entry['monitoring_date'])); ?>
                                </small>
                            </div>
                            <p class="mb-2"><strong>Purpose:</strong> <?php echo htmlspecialchars($entry['purpose']); ?></p>
                            <?php if ($entry['advisor_remarks']): ?>
                                <p class="mb-0"><strong>Remarks:</strong> <?php echo htmlspecialchars($entry['advisor_remarks']); ?></p>
                            <?php else: ?>
                                <p class="mb-0 text-muted"><em>No remarks yet</em></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <div class="text-center mt-3">
                        <a href="research_monitoring.php?group=<?php echo $group['id']; ?>" class="btn btn-primary-custom">
                            <i class="fas fa-eye me-2"></i>View All Monitoring
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Animate progress bar on load
        window.addEventListener('load', function() {
            const progressBar = document.querySelector('.progress-bar');
            if (progressBar) {
                const width = progressBar.style.width;
                progressBar.style.width = '0%';
                setTimeout(() => {
                    progressBar.style.width = width;
                }, 500);
            }
        });
    </script>
</body>
</html>