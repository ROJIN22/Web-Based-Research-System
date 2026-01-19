<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}
// Fetch all defenses with their details and comments
$stmt = $conn->prepare("
    SELECT 
        ds.id as defense_id,
        ds.defense_date,
        ds.defense_time,
        ds.defense_type,
        ds.defense_result,
        rg.group_name,
        rg.research_title
    FROM defense_schedules ds
    JOIN research_groups rg ON ds.group_id = rg.id
    ORDER BY ds.defense_date DESC
");
$stmt->execute();
$defenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defense Approvals - Research Repository System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .defense-card {
            margin-bottom: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .defense-card .card-header {
            background-color: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }
        .status-badge {
            font-size: 0.9rem;
            padding: 5px 10px;
        }
        .pending {
            background-color: #ffc107;
            color: #000;
        }
        .approved {
            background-color: #28a745;
            color: #fff;
        }
        .rejected {
            background-color: #dc3545;
            color: #fff;
        }
    </style>
</head>
<body class="bg-light">
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Research Defense Approvals</h2>
            <a href="dashboard.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>

        <?php foreach($defenses as $defense): ?>
            <div class="card defense-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><?php echo htmlspecialchars($defense['group_name']); ?></h5>
                    <span class="badge status-badge <?php echo $defense['defense_result'] ? strtolower($defense['defense_result']) : 'pending'; ?>">
                        <?php echo $defense['defense_result'] ? htmlspecialchars($defense['defense_result']) : 'Pending'; ?>
                    </span>
                </div>
                <div class="card-body">
                    <h6 class="card-subtitle mb-2 text-muted"><?php echo htmlspecialchars($defense['research_title']); ?></h6>
                    <p class="card-text">
                        <strong>Defense Type:</strong> <?php echo ucfirst(htmlspecialchars($defense['defense_type'])); ?><br>
                        <strong>Schedule:</strong> <?php 
                            $date = new DateTime($defense['defense_date'] . ' ' . $defense['defense_time']);
                            echo $date->format('F j, Y - g:i A'); 
                        ?>
                    </p>
                    
                    <?php
                    // Fetch comments for this defense
                    $stmt = $conn->prepare("
                        SELECT c.*, u.full_name as panelist_name 
                        FROM comments c
                        JOIN users u ON c.user_id = u.id
                        WHERE c.defense_id = ?
                        ORDER BY c.created_at DESC
                    ");
                    $stmt->execute([$defense['defense_id']]);
                    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    ?>

                    <div class="comments-section mt-3">
                        <h6>Panelist Comments:</h6>
                        <?php if (empty($comments)): ?>
                            <p class="text-muted">No comments yet.</p>
                        <?php else: ?>
                            <?php foreach($comments as $comment): ?>
                                <div class="comment border-bottom py-2">
                                    <div class="d-flex justify-content-between">
                                        <strong><?php echo htmlspecialchars($comment['panelist_name']); ?></strong>
                                        <small class="text-muted">
                                            <?php 
                                                $commentDate = new DateTime($comment['created_at']);
                                                echo $commentDate->format('M j, Y g:i A');
                                            ?>
                                        </small>
                                    </div>
                                    <p class="mb-0"><?php echo nl2br(htmlspecialchars($comment['comment_text'])); ?></p>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="mt-3">
                        <a href="approve_defense.php?defense_id=<?php echo $defense['defense_id']; ?>" class="btn btn-primary">
                            <i class="fas fa-check-circle"></i> Review & Approve
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>