<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/page_visit_tracker.php');

// Mark page as visited
$pageTracker = new PageVisitTracker($conn);
$pageTracker->markPageVisited($_SESSION['user_id'], 'grammarly_results', 'student');

// Get student's group ID
$stmt = $conn->prepare("SELECT group_id FROM group_members WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$group_member = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group_member) {
    $_SESSION['error_message'] = "You are not assigned to any research group.";
    header("Location: dashboard.php");
    exit;
}

$group_id = $group_member['group_id'];

// Get Grammarly results for the group
$stmt = $conn->prepare("
    SELECT gr.*, u.full_name as uploaded_by_name, rg.group_name, rg.research_title
    FROM grammarly_results gr
    JOIN users u ON gr.uploaded_by = u.id
    JOIN research_groups rg ON gr.group_id = rg.id
    WHERE gr.group_id = ?
    ORDER BY gr.uploaded_at DESC
");
$stmt->execute([$group_id]);
$grammarly_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Grammarly Results - Student Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-yellow: #3b82f6;
            --light-yellow: #f8fafc;
            --dark-yellow: #1e40af;
            --success-green: #1e40af;
            --light-green: #d1fae5;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-light: #e5e7eb;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--white) 50%, var(--light-yellow) 100%);
            min-height: 100vh;
            color: var(--text-dark);
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem;
        }

        .header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: white;
            padding: 2rem;
            border-radius: 20px;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px rgba(30, 64, 175, 0.2);
        }

        .header h1 {
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .back-btn {
            background: linear-gradient(135deg, var(--accent-yellow), var(--dark-yellow));
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(251, 191, 36, 0.3);
            color: white;
        }

        .results-grid {
            display: grid;
            gap: 1.5rem;
        }

        .result-card {
            background: white;
            border-radius: 16px;
            padding: 2rem;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            border: 2px solid var(--light-green);
            transition: all 0.3s ease;
        }

        .result-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.15);
            border-color: var(--success-green);
        }

        .result-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1.5rem;
        }

        .result-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--success-green);
            margin-bottom: 0.5rem;
        }

        .result-meta {
            color: var(--text-light);
            font-size: 0.9rem;
        }

        .download-btn {
            background: linear-gradient(135deg, var(--success-green), #1e40af);
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .download-btn:hover {
            background: linear-gradient(135deg, #1e40af, #1e40af);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px #1e40af;
            color: white;
        }

        .no-results {
            text-align: center;
            padding: 4rem 2rem;
            background: white;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        .no-results i {
            font-size: 4rem;
            color: var(--text-light);
            margin-bottom: 1rem;
        }

        .alert {
            border-radius: 12px;
            border: none;
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
        }

        .alert-success {
            background: var(--light-green);
            color: var(--success-green);
            border-left: 4px solid var(--success-green);
        }

        .alert-danger {
            background: #fee2e2;
            color: #dc2626;
            border-left: 4px solid #dc2626;
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="dashboard.php" class="back-btn">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            </div>
        <?php endif; ?>

        <div class="header">
            <h1><i class="fas fa-spell-check me-3"></i>Grammarly Results</h1>
            <p class="mb-0">View and download Grammarly analysis results for your research group</p>
        </div>

        <div class="results-grid">
            <?php if (empty($grammarly_results)): ?>
                <div class="no-results">
                    <i class="fas fa-file-alt"></i>
                    <h3>No Grammarly Results Available</h3>
                    <p class="text-muted">Your research group doesn't have any Grammarly results uploaded yet. Check back later or contact your advisor.</p>
                </div>
            <?php else: ?>
                <?php foreach ($grammarly_results as $result): ?>
                    <div class="result-card">
                        <div class="result-header">
                            <div>
                                <div class="result-title">
                                    <i class="fas fa-file-check me-2"></i>
                                    <?php echo htmlspecialchars($result['original_filename']); ?>
                                </div>
                                <div class="result-meta">
                                    <i class="fas fa-user me-1"></i>
                                    Uploaded by: <?php echo htmlspecialchars($result['uploaded_by_name']); ?>
                                    <br>
                                    <i class="fas fa-calendar me-1"></i>
                                    <?php echo date('F j, Y \a\t g:i A', strtotime($result['uploaded_at'])); ?>
                                    <br>
                                    <i class="fas fa-users me-1"></i>
                                    Group: <?php echo htmlspecialchars($result['group_name']); ?>
                                </div>
                            </div>
                            <a href="download_grammarly_result.php?id=<?php echo $result['id']; ?>" class="download-btn">
                                <i class="fas fa-download"></i>
                                Download
                            </a>
                        </div>
                        
                        <div class="result-details">
                            <h6 class="text-muted mb-2">Research Title:</h6>
                            <p class="mb-0"><?php echo htmlspecialchars($result['research_title']); ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>