<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

function checkGroupMembership($user_id, $conn) {
    $stmt = $conn->prepare("
        SELECT rg.*, gm.role, 
               GROUP_CONCAT(u.full_name) as group_members
        FROM research_groups rg
        INNER JOIN group_members gm ON rg.id = gm.group_id
        LEFT JOIN group_members gm2 ON rg.id = gm2.group_id
        LEFT JOIN users u ON gm2.user_id = u.id
        WHERE gm.user_id = ?
        GROUP BY rg.id
    ");
    $stmt->execute([$user_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get group information
$group = checkGroupMembership($_SESSION['user_id'], $conn);

// Get group progress/status if student is in a group
$group_status = null;
if ($group) {
    $stmt = $conn->prepare("
        SELECT 
            COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_docs,
            COUNT(CASE WHEN status = 'pending_review' THEN 1 END) as pending_docs,
            COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_docs
        FROM documents 
        WHERE group_id = ?
    ");
    $stmt->execute([$group['id']]);
    $group_status = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Group Status - Research Repository</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/student-style.css">
</head>
<body>
    <div class="container-fluid py-4">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <?php if (!$group): ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        You are not currently assigned to any research group. Please contact your administrator.
                    </div>
                <?php else: ?>
                    <div class="card">
                        <div class="card-header">
                            <h4 class="mb-0">Research Group Information</h4>
                        </div>
                        <div class="card-body">
                            <div class="mb-4">
                                <h5>Group Details</h5>
                                <p><strong>Group Name:</strong> <?php echo htmlspecialchars($group['group_name']); ?></p>
                                <p><strong>Research Title:</strong> <?php echo htmlspecialchars($group['research_title']); ?></p>
                                <p><strong>Members:</strong> <?php echo htmlspecialchars($group['group_members']); ?></p>
                            </div>
                            
                            <?php if ($group_status): ?>
                            <div class="mb-4">
                                <h5>Document Status</h5>
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="alert alert-success text-center">
                                            <h6>Approved</h6>
                                            <h3><?php echo $group_status['approved_docs']; ?></h3>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="alert alert-warning text-center">
                                            <h6>Pending</h6>
                                            <h3><?php echo $group_status['pending_docs']; ?></h3>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="alert alert-danger text-center">
                                            <h6>Rejected</h6>
                                            <h3><?php echo $group_status['rejected_docs']; ?></h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="text-end">
                                <a href="dashboard.php" class="btn btn-primary">
                                    <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>