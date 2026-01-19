<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Set default values for session variables if not set
if (!isset($_SESSION['first_name'])) {
    $_SESSION['first_name'] = 'Admin';
}
if (!isset($_SESSION['last_name'])) {
    $_SESSION['last_name'] = 'User';
}

// Handle comment submission
if ($_POST && isset($_POST['add_comment'])) {
    $stmt = $conn->prepare("INSERT INTO research_comments (group_id, user_id, comment, comment_type, priority, status, is_private, parent_comment_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->execute([
        $_POST['group_id'], 
        $_SESSION['user_id'], 
        $_POST['comment'], 
        $_POST['comment_type'],
        $_POST['priority'] ?? 'Medium',
        $_POST['status'] ?? 'Open',
        isset($_POST['is_private']) ? 1 : 0,
        $_POST['parent_comment_id'] ?? null
    ]);
    
    // Redirect to prevent form resubmission
    header("Location: comments_system.php?success=1");
    exit;
}

// Handle comment status updates
if ($_POST && isset($_POST['update_status'])) {
    $stmt = $conn->prepare("UPDATE research_comments SET status = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$_POST['new_status'], $_POST['comment_id']]);
    
    header("Location: comments_system.php?updated=1");
    exit;
}

// Get filter parameters
$filter_group = $_GET['group'] ?? '';
$filter_type = $_GET['type'] ?? '';
$filter_status = $_GET['status'] ?? '';
$filter_priority = $_GET['priority'] ?? '';

// Build query with filters
$where_conditions = [];
$params = [];

if ($filter_group) {
    $where_conditions[] = "rc.group_id = ?";
    $params[] = $filter_group;
}
if ($filter_type) {
    $where_conditions[] = "rc.comment_type = ?";
    $params[] = $filter_type;
}
if ($filter_status) {
    $where_conditions[] = "rc.status = ?";
    $params[] = $filter_status;
}
if ($filter_priority) {
    $where_conditions[] = "rc.priority = ?";
    $params[] = $filter_priority;
}

$where_clause = $where_conditions ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get comments with user details and replies
$query = "
    SELECT rc.*, u.first_name, u.last_name, u.role, rg.group_name,
           parent.comment as parent_comment,
           parent_user.first_name as parent_user_first,
           parent_user.last_name as parent_user_last
    FROM research_comments rc 
    JOIN users u ON rc.user_id = u.id 
    JOIN research_groups rg ON rc.group_id = rg.id 
    LEFT JOIN research_comments parent ON rc.parent_comment_id = parent.id
    LEFT JOIN users parent_user ON parent.user_id = parent_user.id
    $where_clause
    ORDER BY rc.created_at DESC
";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$comments = $stmt->fetchAll();

// Get research groups for dropdown
$groups = $conn->query("SELECT id, group_name FROM research_groups ORDER BY group_name")->fetchAll();

// Get statistics - temporary fix
$stats = [
    'total_comments' => 0,
    'open_comments' => 0,
    'resolved_comments' => 0,
    'high_priority' => 0
];

// Try to get actual stats if table exists
try {
    $result = $conn->query("SELECT COUNT(*) as total FROM research_comments");
    if ($result) {
        $stats = $conn->query("
            SELECT 
                COUNT(*) as total_comments,
                SUM(CASE WHEN status = 'Open' THEN 1 ELSE 0 END) as open_comments,
                SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) as resolved_comments,
                SUM(CASE WHEN priority IN ('High', 'Critical') THEN 1 ELSE 0 END) as high_priority
            FROM research_comments
        ")->fetch();
    }
} catch (PDOException $e) {
    // Table doesn't exist, use default values
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Comments & Feedback System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --success-color: #27ae60;
            --warning-color: #f39c12;
            --danger-color: #e74c3c;
            --light-bg: #f8f9fa;
            --border-color: #dee2e6;
        }

        body {
            background-color: var(--light-bg);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .main-header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
            border-radius: 0 0 15px 15px;
        }

        .stats-card {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid var(--secondary-color);
            transition: transform 0.2s;
        }

        .stats-card:hover {
            transform: translateY(-2px);
        }

        .comment-card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid #ddd;
            transition: all 0.3s ease;
            margin-bottom: 1rem;
        }

        .comment-card:hover {
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        }

        .comment-card.priority-high {
            border-left-color: var(--warning-color);
        }

        .comment-card.priority-critical {
            border-left-color: var(--danger-color);
        }

        .comment-card.status-resolved {
            border-left-color: var(--success-color);
            opacity: 0.8;
        }

        .priority-badge {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
        }

        .status-badge {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
        }

        .comment-meta {
            background-color: #f8f9fa;
            border-radius: 5px;
            padding: 0.5rem;
            margin-top: 0.5rem;
        }

        .reply-section {
            background-color: #f1f3f4;
            border-radius: 5px;
            padding: 1rem;
            margin-top: 1rem;
            border-left: 3px solid var(--secondary-color);
        }

        .filter-section {
            background: white;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
        }

        .btn-custom {
            border-radius: 25px;
            padding: 0.5rem 1.5rem;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-custom:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }

        .form-control, .form-select {
            border-radius: 8px;
            border: 1px solid var(--border-color);
            transition: border-color 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.2rem rgba(52, 152, 219, 0.25);
        }

        .alert-custom {
            border-radius: 10px;
            border: none;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <div class="main-header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="mb-0"><i class="fas fa-comments me-3"></i>Research Comments & Feedback System</h1>
                    <p class="mb-0 mt-2 opacity-75">Manage research group communications and feedback</p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="d-flex justify-content-end gap-2">
                        <span class="badge bg-light text-dark fs-6">
                            <i class="fas fa-user me-1"></i><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <!-- Success/Update Messages -->
        <?php if (isset($_GET['success'])): ?>
            <div class="alert alert-success alert-custom alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>Comment added successfully!
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_GET['updated'])): ?>
            <div class="alert alert-info alert-custom alert-dismissible fade show" role="alert">
                <i class="fas fa-info-circle me-2"></i>Comment status updated successfully!
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Statistics Dashboard -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stats-card text-center">
                    <div class="display-6 text-primary mb-2">
                        <i class="fas fa-comments"></i>
                    </div>
                    <h3 class="text-primary"><?php echo $stats['total_comments']; ?></h3>
                    <p class="text-muted mb-0">Total Comments</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card text-center">
                    <div class="display-6 text-warning mb-2">
                        <i class="fas fa-clock"></i>
                    </div>
                    <h3 class="text-warning"><?php echo $stats['open_comments']; ?></h3>
                    <p class="text-muted mb-0">Open Issues</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card text-center">
                    <div class="display-6 text-success mb-2">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <h3 class="text-success"><?php echo $stats['resolved_comments']; ?></h3>
                    <p class="text-muted mb-0">Resolved</p>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card text-center">
                    <div class="display-6 text-danger mb-2">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <h3 class="text-danger"><?php echo $stats['high_priority']; ?></h3>
                    <p class="text-muted mb-0">High Priority</p>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <h5 class="mb-3"><i class="fas fa-filter me-2"></i>Filter Comments</h5>
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <select name="group" class="form-select">
                        <option value="">All Groups</option>
                        <?php foreach ($groups as $group): ?>
                            <option value="<?php echo $group['id']; ?>" <?php echo $filter_group == $group['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($group['group_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="type" class="form-select">
                        <option value="">All Types</option>
                        <option value="General" <?php echo $filter_type == 'General' ? 'selected' : ''; ?>>General</option>
                        <option value="Feedback" <?php echo $filter_type == 'Feedback' ? 'selected' : ''; ?>>Feedback</option>
                        <option value="Suggestion" <?php echo $filter_type == 'Suggestion' ? 'selected' : ''; ?>>Suggestion</option>
                        <option value="Issue" <?php echo $filter_type == 'Issue' ? 'selected' : ''; ?>>Issue</option>
                        <option value="Approval" <?php echo $filter_type == 'Approval' ? 'selected' : ''; ?>>Approval</option>
                        <option value="Concern" <?php echo $filter_type == 'Concern' ? 'selected' : ''; ?>>Concern</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="Open" <?php echo $filter_status == 'Open' ? 'selected' : ''; ?>>Open</option>
                        <option value="In Progress" <?php echo $filter_status == 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                        <option value="Resolved" <?php echo $filter_status == 'Resolved' ? 'selected' : ''; ?>>Resolved</option>
                        <option value="Closed" <?php echo $filter_status == 'Closed' ? 'selected' : ''; ?>>Closed</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="priority" class="form-select">
                        <option value="">All Priority</option>
                        <option value="Low" <?php echo $filter_priority == 'Low' ? 'selected' : ''; ?>>Low</option>
                        <option value="Medium" <?php echo $filter_priority == 'Medium' ? 'selected' : ''; ?>>Medium</option>
                        <option value="High" <?php echo $filter_priority == 'High' ? 'selected' : ''; ?>>High</option>
                        <option value="Critical" <?php echo $filter_priority == 'Critical' ? 'selected' : ''; ?>>Critical</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-custom flex-fill">
                            <i class="fas fa-search me-1"></i>Filter
                        </button>
                        <a href="comments_system.php" class="btn btn-outline-secondary btn-custom">
                            <i class="fas fa-times"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Add Comment Form -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-plus me-2"></i>Add New Comment</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Research Group</label>
                            <select name="group_id" class="form-select" required>
                                <option value="">Select Research Group</option>
                                <?php foreach ($groups as $group): ?>
                                    <option value="<?php echo $group['id']; ?>"><?php echo htmlspecialchars($group['group_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Comment Type</label>
                            <select name="comment_type" class="form-select" required>
                                <option value="">Select Type</option>
                                <option value="General">General</option>
                                <option value="Feedback">Feedback</option>
                                <option value="Suggestion">Suggestion</option>
                                <option value="Issue">Issue</option>
                                <option value="Approval">Approval</option>
                                <option value="Concern">Concern</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Priority</label>
                            <select name="priority" class="form-select">
                                <option value="Low">Low</option>
                                <option value="Medium" selected>Medium</option>
                                <option value="High">High</option>
                                <option value="Critical">Critical</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="Open" selected>Open</option>
                                <option value="In Progress">In Progress</option>
                                <option value="Resolved">Resolved</option>
                                <option value="Closed">Closed</option>
                            </select>
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label">Comment</label>
                        <textarea name="comment" class="form-control" rows="4" placeholder="Enter your comment or feedback..." required></textarea>
                    </div>
                    <div class="mt-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_private" id="is_private">
                            <label class="form-check-label" for="is_private">
                                Private comment (visible only to admins)
                            </label>
                        </div>
                    </div>
                    <div class="mt-3">
                        <button type="submit" name="add_comment" class="btn btn-primary btn-custom">
                            <i class="fas fa-plus me-1"></i>Add Comment
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Comments List -->
        <div class="row">
            <div class="col-12">
                <h4 class="mb-3"><i class="fas fa-list me-2"></i>Comments & Feedback</h4>
                
                <?php if (empty($comments)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-comments fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">No comments found</h5>
                        <p class="text-muted">Try adjusting your filters or add a new comment.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($comments as $comment): ?>
                        <div class="comment-card priority-<?php echo strtolower($comment['priority']); ?> status-<?php echo strtolower(str_replace(' ', '-', $comment['status'])); ?>">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-3">
                                    <div class="d-flex align-items-center">
                                        <div class="me-3">
                                            <i class="fas fa-user-circle fa-2x text-primary"></i>
                                        </div>
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($comment['first_name'] . ' ' . $comment['last_name']); ?></h6>
                                            <small class="text-muted">
                                                <i class="fas fa-clock me-1"></i><?php echo date('M j, Y g:i A', strtotime($comment['created_at'])); ?>
                                            </small>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <span class="badge bg-<?php 
                                            echo $comment['priority'] == 'Critical' ? 'danger' : 
                                                ($comment['priority'] == 'High' ? 'warning' : 
                                                ($comment['priority'] == 'Medium' ? 'info' : 'secondary')); 
                                        ?> priority-badge">
                                            <?php echo $comment['priority']; ?>
                                        </span>
                                        <span class="badge bg-<?php 
                                            echo $comment['status'] == 'Resolved' ? 'success' : 
                                                ($comment['status'] == 'In Progress' ? 'warning' : 
                                                ($comment['status'] == 'Open' ? 'primary' : 'secondary')); 
                                        ?> status-badge">
                                            <?php echo $comment['status']; ?>
                                        </span>
                                        <span class="badge bg-<?php 
                                            echo $comment['comment_type'] == 'Issue' ? 'danger' : 
                                                ($comment['comment_type'] == 'Feedback' ? 'info' : 'secondary'); 
                                        ?>">
                                            <?php echo $comment['comment_type']; ?>
                                        </span>
                                        <?php if ($comment['is_private']): ?>
                                            <span class="badge bg-dark"><i class="fas fa-lock"></i> Private</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <?php if ($comment['parent_comment']): ?>
                                    <div class="reply-section mb-3">
                                        <small class="text-muted"><i class="fas fa-reply me-1"></i>Replying to <?php echo htmlspecialchars($comment['parent_user_first'] . ' ' . $comment['parent_user_last']); ?>:</small>
                                        <p class="mb-0 mt-1 fst-italic">"<?php echo htmlspecialchars(substr($comment['parent_comment'], 0, 100)) . (strlen($comment['parent_comment']) > 100 ? '...' : ''); ?>"</p>
                                    </div>
                                <?php endif; ?>
                                
                                <p class="mb-3"><?php echo nl2br(htmlspecialchars($comment['comment'])); ?></p>
                                
                                <div class="comment-meta">
                                    <div class="row align-items-center">
                                        <div class="col-md-6">
                                            <small class="text-muted">
                                                <i class="fas fa-users me-1"></i>Group: <strong><?php echo htmlspecialchars($comment['group_name']); ?></strong>
                                            </small>
                                        </div>
                                        <div class="col-md-6 text-end">
                                            <?php if ($comment['status'] !== 'Closed'): ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="comment_id" value="<?php echo $comment['id']; ?>">
                                                    <select name="new_status" class="form-select form-select-sm d-inline-block w-auto me-2" onchange="this.form.submit()">
                                                        <option value="Open" <?php echo $comment['status'] == 'Open' ? 'selected' : ''; ?>>Open</option>
                                                        <option value="In Progress" <?php echo $comment['status'] == 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                                                        <option value="Resolved" <?php echo $comment['status'] == 'Resolved' ? 'selected' : ''; ?>>Resolved</option>
                                                        <option value="Closed" <?php echo $comment['status'] == 'Closed' ? 'selected' : ''; ?>>Closed</option>
                                                    </select>
                                                    <button type="submit" name="update_status" class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-save"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            var alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                var bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);
        
        // Add loading state to forms
        document.querySelectorAll('form').forEach(function(form) {
            form.addEventListener('submit', function() {
                var submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Processing...';
                    submitBtn.disabled = true;
                }
            });
        });
    </script>
</body>
</html>