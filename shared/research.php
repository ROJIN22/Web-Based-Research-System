<?php
// Include database connection
include '../db/database.php';

if (!isset($_GET['id'])) {
    header('HTTP/1.0 400 Bad Request');
    exit('Research ID is required');
}

$id = intval($_GET['id']);

// Fetch research information
$query = "
    SELECT 
        rg.id,
        rg.group_name,
        rg.research_title,
        rg.status,
        ROUND(AVG(re.total_score), 2) as avg_score,
        COUNT(DISTINCT re.panelist_id) as evaluators_count
    FROM research_groups rg
    LEFT JOIN research_evaluations re ON rg.id = re.research_id
    WHERE rg.id = :id
    GROUP BY rg.id, rg.group_name, rg.research_title, rg.status
";

$stmt = $conn->prepare($query);
$stmt->bindParam(':id', $id, PDO::PARAM_INT);
$stmt->execute();
$research = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$research) {
    header('HTTP/1.0 404 Not Found');
    exit('Research not found');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($research['research_title']); ?> - Research Details</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: #f8f9fa;
            padding: 40px 0;
        }
        .research-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            padding: 30px;
        }
        .score-badge {
            background: #198754;
            color: white;
            padding: 8px 16px;
            border-radius: 10px;
            font-weight: 500;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="research-card">
            <h2 class="mb-4"><?php echo htmlspecialchars($research['research_title']); ?></h2>
            <div class="row mb-4">
                <div class="col-md-6">
                    <h5 class="text-muted">Group Name</h5>
                    <p class="h4"><?php echo htmlspecialchars($research['group_name']); ?></p>
                </div>
                <div class="col-md-6">
                    <h5 class="text-muted">Status</h5>
                    <p class="h4"><?php echo ucfirst(htmlspecialchars($research['status'])); ?></p>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6">
                    <h5 class="text-muted">Average Score</h5>
                    <span class="score-badge">
                        <?php echo $research['avg_score'] !== null ? number_format($research['avg_score'], 2) : 'N/A'; ?>
                    </span>
                </div>
                <div class="col-md-6">
                    <h5 class="text-muted">Total Evaluators</h5>
                    <p class="h4"><?php echo $research['evaluators_count']; ?></p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>