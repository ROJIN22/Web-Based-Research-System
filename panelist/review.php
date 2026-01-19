<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

include '../db/database.php';

// Get assigned research groups that need review
$stmt = $conn->prepare("
    SELECT DISTINCT rg.id, rg.group_name, rg.research_title, rg.status,
           ds.defense_type, ds.defense_date
    FROM research_groups rg
    INNER JOIN defense_schedules ds ON rg.id = ds.group_id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    WHERE pa.panelist_id = ?
    ORDER BY ds.defense_date DESC
");
$stmt->execute([$_SESSION['user_id']]);
$result = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Research Groups - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #1C1C1C;
            --secondary-color: #2C2C2C;
            --accent-color: #D4AF37;
            --accent-hover: #BF9B30;
            --text-light: #FFFFFF;
            --text-dark: #1C1C1C;
            --bg-light: #F8F8F8;
            --bg-dark: #1C1C1C;
            --card-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
            --premium-gradient: linear-gradient(135deg, #1C1C1C 0%, #2C2C2C 100%);
            --gold-gradient: linear-gradient(135deg, #D4AF37 0%, #BF9B30 100%);
            --border-gold: rgba(212, 175, 55, 0.3);
        }

        body {
            background-color: var(--bg-light);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding: 2rem;
        }

        .content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: var(--premium-gradient);
            color: var(--accent-color);
            padding: 0.5rem 1rem;
            border-radius: 8px;
            text-decoration: none;
            margin-bottom: 1rem;
            border: 1px solid var(--accent-color);
            transition: all 0.3s ease;
        }

        .back-button:hover {
            background: var(--gold-gradient);
            color: var(--text-dark);
            transform: translateY(-2px);
        }

        .header {
            background: var(--premium-gradient);
            padding: 2.5rem;
            border-radius: 15px;
            margin-bottom: 2rem;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border-gold);
        }

        .header h1 {
            color: var(--accent-color);
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 2px;
        }

        .research-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 2rem;
            padding: 1rem 0;
        }

        .research-item {
            background: #ffffff;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border-gold);
            transition: all 0.3s ease;
        }

        .research-item:hover {
            transform: translateY(-5px);
        }

        .research-item h3 {
            color: var(--text-dark);
            font-size: 1.4rem;
            margin-bottom: 1rem;
            font-weight: 600;
        }

        .group-name {
            color: var(--accent-color);
            font-weight: 600;
            margin-bottom: 1rem;
        }

        .defense-info {
            background: rgba(212, 175, 55, 0.1);
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            border: 1px solid var(--border-gold);
        }

        .actions {
            display: flex;
            gap: 1rem;
        }

        .btn {
            flex: 1;
            padding: 0.8rem;
            border-radius: 8px;
            text-align: center;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background: var(--premium-gradient);
            color: var(--accent-color);
            border: 1px solid var(--accent-color);
        }

        .btn-secondary {
            background: var(--bg-light);
            color: var(--text-dark);
            border: 1px solid var(--border-gold);
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
        }

        .no-data {
            text-align: center;
            padding: 3rem;
            color: var(--text-dark);
            font-size: 1.2rem;
            background: #ffffff;
            border-radius: 15px;
            border: 1px solid var(--border-gold);
        }
    </style>
</head>
<body>
    <div class="content">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>

        <header class="header">
            <h1>Review Research Groups</h1>
        </header>

        <div class="research-list">
            <?php if ($result): ?>
                <?php foreach ($result as $row): ?>
                    <div class="research-item">
                        <h3><?php echo htmlspecialchars($row['research_title']); ?></h3>
                        <p class="group-name">
                            <i class="fas fa-users me-2"></i>
                            <?php echo htmlspecialchars($row['group_name']); ?>
                        </p>
                        <div class="defense-info">
                            <p class="mb-2">
                                <i class="fas fa-shield-alt me-2"></i>
                                <strong>Defense Type:</strong> <?php echo htmlspecialchars($row['defense_type']); ?>
                            </p>
                            <p class="mb-0">
                                <i class="fas fa-calendar-alt me-2"></i>
                                <strong>Schedule:</strong> <?php echo htmlspecialchars($row['defense_date']); ?>
                            </p>
                        </div>
                        <div class="actions">
                            <a href="add_comments.php?group_id=<?php echo $row['id']; ?>" class="btn btn-primary">
                                <i class="fas fa-comment me-2"></i>Add Comments
                            </a>
                            <a href="group_details.php?id=<?php echo $row['id']; ?>" class="btn btn-secondary">
                                <i class="fas fa-eye me-2"></i>View Details
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-data">
                    <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
                    No research groups assigned for review.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php include '../includes/footer.php'; 
?>