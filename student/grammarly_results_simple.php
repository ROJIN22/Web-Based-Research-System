<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Simple query without JOINs - just get grammarly_results
try {
    $stmt = $conn->prepare("SELECT * FROM grammarly_results ORDER BY uploaded_at DESC");
    $stmt->execute();
    $grammarly_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $_SESSION['error_message'] = "Database error: " . $e->getMessage();
    $grammarly_results = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grammarly Results - Student Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-4">
        <a href="dashboard.php" class="btn btn-primary mb-3">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>

        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-danger">
                <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            </div>
        <?php endif; ?>

        <h1><i class="fas fa-spell-check me-3"></i>Grammarly Results</h1>

        <?php if (empty($grammarly_results)): ?>
            <div class="alert alert-info">
                <h3>No Grammarly Results Available</h3>
                <p>No Grammarly results have been uploaded yet.</p>
            </div>
        <?php else: ?>
            <?php foreach ($grammarly_results as $result): ?>
                <div class="card mb-3">
                    <div class="card-body">
                        <h5 class="card-title">
                            <i class="fas fa-file-check me-2"></i>
                            <?php echo htmlspecialchars($result['original_filename']); ?>
                        </h5>
                        <p class="card-text">
                            <small class="text-muted">
                                Uploaded: <?php echo date('F j, Y \a\t g:i A', strtotime($result['uploaded_at'])); ?>
                            </small>
                        </p>
                        <a href="download_grammarly_result.php?id=<?php echo $result['id']; ?>" class="btn btn-success">
                            <i class="fas fa-download"></i> Download
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</body>
</html>