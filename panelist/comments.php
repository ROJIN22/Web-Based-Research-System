<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

$group_id = isset($_GET['group']) ? intval($_GET['group']) : 0;
if (!$group_id) {
    header("Location: assigned_groups.php");
    exit;
}

// Get research group details
$stmt = $conn->prepare("
    SELECT rg.*, ds.defense_type, ds.defense_date
    FROM research_groups rg
    LEFT JOIN defense_schedules ds ON rg.id = ds.group_id
    WHERE rg.id = ?
");
$stmt->execute([$group_id]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle comment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['comment'])) {
    $comment = trim($_POST['comment']);
    $comment_type = $_POST['comment_type'] ?? 'General';

    if ($comment !== '') {
        $stmt = $conn->prepare("
            INSERT INTO comments (group_id, panelist_id, comment, comment_type, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$group_id, $_SESSION['user_id'], $comment, $comment_type]);
        header("Location: comments.php?group=" . $group_id);
        exit;
    }
}

// Get existing comments
$stmt = $conn->prepare("
    SELECT c.*, u.full_name
    FROM comments c
    INNER JOIN users u ON c.panelist_id = u.id
    WHERE c.group_id = ?
    ORDER BY c.created_at DESC
");
$stmt->execute([$group_id]);
$comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Panelist Comments</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { background: #181818; color: #fff; }
        .card { background: #232323; border: 1.5px solid #D4AF37; }
        .card-header { background: #181818; color: #D4AF37; font-weight: 600; }
        .comment-box { background: #232323; border-radius: 10px; padding: 1rem; margin-bottom: 1rem; border: 1px solid #444; }
        .comment-meta { color: #D4AF37; font-size: 0.95em; }
        .comment-type { font-size: 0.9em; color: #bfa14a; }
        .form-label, .form-select, .form-control { color: #D4AF37; background: #181818; border-color: #D4AF37; }
        .form-control:focus, .form-select:focus { border-color: #bfa14a; background: #232323; color: #fff; }
        .btn-gold { background: linear-gradient(90deg, #D4AF37 0%, #bfa14a 100%); color: #181818; font-weight: 600; border: none; }
        .btn-gold:hover { background: linear-gradient(90deg, #bfa14a 0%, #D4AF37 100%); color: #181818; }
    </style>
</head>
<body>
<div class="container py-4">
    <a href="assigned_groups.php" class="btn btn-secondary mb-3"><i class="fas fa-arrow-left me-2"></i>Back to Assigned Groups</a>
    <div class="card mb-4">
        <div class="card-header">
            <i class="fas fa-users me-2"></i>Research Group: <?php echo htmlspecialchars($group['group_name'] ?? 'Unknown'); ?>
        </div>
        <div class="card-body">
            <p><strong>Research Title:</strong> <?php echo htmlspecialchars($group['research_title'] ?? ''); ?></p>
            <p><strong>Defense Type:</strong> <?php echo htmlspecialchars($group['defense_type'] ?? ''); ?></p>
            <p><strong>Defense Date:</strong> <?php echo htmlspecialchars($group['defense_date'] ?? ''); ?></p>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header">
            <i class="fas fa-comment-dots me-2"></i>Post a Comment
        </div>
        <div class="card-body">
            <form method="POST" action="">
                <div class="mb-3">
                    <label for="comment_type" class="form-label">Comment Type</label>
                    <select name="comment_type" id="comment_type" class="form-select" required>
                        <option value="General">General</option>
                        <option value="Suggestion">Suggestion</option>
                        <option value="Clarification">Clarification</option>
                        <option value="Correction">Correction</option>
                        <option value="Approval">Approval</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="comment" class="form-label">Your Comment</label>
                    <textarea name="comment" id="comment" class="form-control" rows="3" required></textarea>
                </div>
                <button type="submit" class="btn btn-gold"><i class="fas fa-paper-plane me-2"></i>Submit Comment</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <i class="fas fa-comments me-2"></i>Comments History
        </div>
        <div class="card-body">
            <?php if (count($comments) === 0): ?>
                <p class="text-muted">No comments yet.</p>
            <?php else: ?>
                <?php foreach ($comments as $c): ?>
                    <div class="comment-box">
                        <div class="comment-meta">
                            <i class="fas fa-user-tie me-1"></i>
                            <?php echo htmlspecialchars($c['full_name']); ?>
                            <span class="comment-type ms-2">[<?php echo htmlspecialchars($c['comment_type']); ?>]</span>
                            <span class="float-end"><?php echo date('M d, Y h:i A', strtotime($c['created_at'])); ?></span>
                        </div>
                        <div class="mt-2"><?php echo nl2br(htmlspecialchars($c['comment'])); ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>