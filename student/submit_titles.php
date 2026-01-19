<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/notification_handler.php');
require_once('../includes/activity_logger.php');
require_once('../includes/coordinator_assignment.php');

// Get user's group information
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("
    SELECT rg.id as group_id, rg.group_name, rg.stage 
    FROM research_groups rg 
    INNER JOIN group_members gm ON rg.id = gm.group_id 
    WHERE gm.user_id = ? AND gm.role = 'member'
");
$stmt->execute([$user_id]);
$group_info = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group_info) {
    die("You are not assigned to any research group.");
}

// Check if group is in title hearing phase
if ($group_info['stage'] !== 'TITLE HEARING PHASE') {
    die("Title submission is only available during the Title Hearing Phase.");
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_titles'])) {
    $titles = [];
    $research_info = [];
    
    // Collect 5 titles
    for ($i = 1; $i <= 5; $i++) {
        $title = trim($_POST["title_$i"] ?? '');
        if (empty($title)) {
            $error = "All 5 titles are required.";
            break;
        }
        $titles[] = $title;
        
        // Collect research info for each title
        $research_info[] = [
            'research_title' => $title,
            'title_order' => $i,
            'author_statements' => trim($_POST["author_statements_$i"] ?? ''),
            'bibliographic_entries' => trim($_POST["bibliographic_entries_$i"] ?? ''),
            'subject_topics' => trim($_POST["subject_topics_$i"] ?? '')
        ];
    }
    
    if (!isset($error)) {
        try {
            $conn->beginTransaction();
            
            // Delete existing submissions for this group
            $stmt = $conn->prepare("DELETE FROM student_title_submissions WHERE group_id = ?");
            $stmt->execute([$group_info['group_id']]);
            
            $stmt = $conn->prepare("DELETE FROM student_research_info WHERE group_id = ?");
            $stmt->execute([$group_info['group_id']]);
            
            // Insert new title submissions with pending status for coordinator review
            $stmt = $conn->prepare("
                INSERT INTO student_title_submissions (group_id, title, submission_order, submitted_by, approval_status, created_at) 
                VALUES (?, ?, ?, ?, 'pending', NOW())
            ");
            
            foreach ($titles as $index => $title) {
                $stmt->execute([$group_info['group_id'], $title, $index + 1, $user_id]);
            }
            
            // Insert research information
            $stmt = $conn->prepare("
                INSERT INTO student_research_info 
                (group_id, research_title, author_statements, bibliographic_entries, subject_topics, title_order, submitted_by, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            foreach ($research_info as $info) {
                $stmt->execute([
                    $group_info['group_id'],
                    $info['research_title'],
                    $info['author_statements'],
                    $info['bibliographic_entries'],
                    $info['subject_topics'],
                    $info['title_order'],
                    $user_id
                ]);
            }
            
            // Get student name
            $user_stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
            $user_stmt->execute([$user_id]);
            $user_name = $user_stmt->fetchColumn();
            
            // Send notification to Subject Teacher first (NEW WORKFLOW)
            $coordinator = getCoordinatorForStudentCourse($conn, $user_id);
            
            if ($coordinator) {
                $notification_title = "New Title Submissions for Review";
                $notification_message = "New research title submissions from {$user_name} (Group: {$group_info['group_name']}) require your approval before forwarding to admin. Titles: " . implode(', ', $titles);
                sendNotification($coordinator['id'], $notification_message, 'coordinator', $notification_title);
                
                $success = "Titles submitted successfully! Your Subject Teacher has been notified for review.";
            } else {
                // Fallback: Send directly to admin if no Subject Teacher found
                $admin_stmt = $conn->prepare("SELECT id FROM users WHERE role = 'admin'");
                $admin_stmt->execute();
                $admins = $admin_stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($admins as $admin) {
                    $notification_title = "New Title Submissions";
                    $notification_message = "New research title submissions from {$user_name} (Group: {$group_info['group_name']}). Titles: " . implode(', ', $titles);
                    sendNotification($admin['id'], $notification_message, 'admin', $notification_title);
                }
                
                $success = "Titles submitted successfully! Admins have been notified.";
            }
            
            $conn->commit();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Error submitting titles: " . $e->getMessage();
        }
    }
}

// Get existing submissions
$stmt = $conn->prepare("
    SELECT title, submission_order, approval_status, coordinator_comments
    FROM student_title_submissions 
    WHERE group_id = ? 
    ORDER BY submission_order
");
$stmt->execute([$group_info['group_id']]);
$existing_titles = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $conn->prepare("
    SELECT * FROM student_research_info 
    WHERE group_id = ? 
    ORDER BY title_order
");
$stmt->execute([$group_info['group_id']]);
$existing_research_info = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Research Titles</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --success-green: #10b981;
            --danger-red: #ef4444;
            --warning-yellow: #f59e0b;
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, #ffffff 50%, #f0f9ff 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.875rem;
            font-weight: 600;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        .status-coordinator-approved {
            background: #d1fae5;
            color: #065f46;
        }

        .status-coordinator-rejected {
            background: #fee2e2;
            color: #991b1b;
        }
    </style>
</head>
<body>
    <div class="container mt-4">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4><i class="fas fa-lightbulb me-2"></i>Submit Research Titles</h4>
                        <p class="mb-0">Group: <strong><?php echo htmlspecialchars($group_info['group_name']); ?></strong></p>
                    </div>
                    <div class="card-body">
                        <?php if (isset($success)): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($error)): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($existing_titles)): ?>
                            <div class="alert alert-info">
                                <h6><i class="fas fa-info-circle me-2"></i>Current Submission Status</h6>
                                <p><strong>Status:</strong> 
                                    <?php 
                                    $status = $existing_titles[0]['approval_status'] ?? 'pending';
                                    switch($status) {
                                        case 'pending':
                                            echo '<span class="status-badge status-pending">Pending Subject Teacher Review</span>';
                                            break;
                                        case 'coordinator_approved':
                                            echo '<span class="status-badge status-coordinator-approved">Approved by Subject Teacher - Forwarded to Admin</span>';
                                            break;
                                        case 'coordinator_rejected':
                                            echo '<span class="status-badge status-coordinator-rejected">Rejected by Subject Teacher - Needs Revision</span>';
                                            break;
                                    }
                                    ?>
                                </p>
                                <?php if (!empty($existing_titles[0]['coordinator_comments'])): ?>
                                    <p><strong>Subject Teacher Comments:</strong> <?php echo htmlspecialchars($existing_titles[0]['coordinator_comments']); ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>New Workflow:</strong> Your submissions will first be reviewed by your course Subject Teacher before being forwarded to the admin for scheduling. Please submit exactly 5 research titles with detailed information for each.
                            </div>
                            
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <div class="card mb-4">
                                    <div class="card-header">
                                        <h5>Title <?php echo $i; ?></h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="mb-3">
                                            <label for="title_<?php echo $i; ?>" class="form-label">Research Title *</label>
                                            <input type="text" class="form-control" id="title_<?php echo $i; ?>" name="title_<?php echo $i; ?>" 
                                                   value="<?php echo isset($existing_titles[$i-1]) ? htmlspecialchars($existing_titles[$i-1]['title']) : ''; ?>" required>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="author_statements_<?php echo $i; ?>" class="form-label">Author Statements</label>
                                            <textarea class="form-control" id="author_statements_<?php echo $i; ?>" name="author_statements_<?php echo $i; ?>" rows="3"><?php echo isset($existing_research_info[$i-1]) ? htmlspecialchars($existing_research_info[$i-1]['author_statements']) : ''; ?></textarea>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="bibliographic_entries_<?php echo $i; ?>" class="form-label">Bibliographic Entries</label>
                                            <textarea class="form-control" id="bibliographic_entries_<?php echo $i; ?>" name="bibliographic_entries_<?php echo $i; ?>" rows="4"><?php echo isset($existing_research_info[$i-1]) ? htmlspecialchars($existing_research_info[$i-1]['bibliographic_entries']) : ''; ?></textarea>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label for="subject_topics_<?php echo $i; ?>" class="form-label">Subject Topics</label>
                                            <textarea class="form-control" id="subject_topics_<?php echo $i; ?>" name="subject_topics_<?php echo $i; ?>" rows="2"><?php echo isset($existing_research_info[$i-1]) ? htmlspecialchars($existing_research_info[$i-1]['subject_topics']) : ''; ?></textarea>
                                        </div>
                                    </div>
                                </div>
                            <?php endfor; ?>
                            
                            <div class="d-flex justify-content-between">
                                <a href="dashboard.php" class="btn btn-secondary">
                                    <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
                                </a>
                                <button type="submit" name="submit_titles" class="btn btn-primary">
                                    <i class="fas fa-paper-plane me-2"></i>Submit All Titles
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>