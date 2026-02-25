<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Check if defense_id is provided
if (!isset($_GET['defense_id'])) {
    header("Location: review.php");
    exit;
}

// Get defense details
$stmt = $conn->prepare("
    SELECT ds.*, rg.group_name, rg.research_title
    FROM defense_schedules ds
    INNER JOIN research_groups rg ON ds.group_id = rg.id
    WHERE ds.id = ?
");
$stmt->execute([$_GET['defense_id']]);
$defense = $stmt->fetch(PDO::FETCH_ASSOC);

// If defense not found, redirect back
if (!$defense) {
    header("Location: review.php");
    exit;
}

// Handle evaluation submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $stmt = $conn->prepare("
            INSERT INTO evaluations (
                defense_id,
                panelist_id,
                research_content,
                methodology,
                presentation,
                communication,
                overall_score,
                comments,
                evaluation_date
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $_GET['defense_id'],
            $_SESSION['user_id'],
            $_POST['research_content'],
            $_POST['methodology'],
            $_POST['presentation'],
            $_POST['communication'],
            $_POST['overall_score'],
            $_POST['comments']
        ]);
        
        // Add admin notification for evaluation submission
        require_once('../includes/notification_handler.php');
        
        // Get panelist name
        $stmt_panelist = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
        $stmt_panelist->execute([$_SESSION['user_id']]);
        $panelist_name = $stmt_panelist->fetchColumn();
        
        // Get admin users
        $stmt_admin = $conn->prepare("SELECT id FROM users WHERE role = 'admin'");
        $stmt_admin->execute();
        $admin_users = $stmt_admin->fetchAll(PDO::FETCH_ASSOC);
        
        // Send notification to all admin users
        foreach ($admin_users as $admin) {
            $message = "New evaluation submitted by panelist {$panelist_name} for {$defense['group_name']} - {$defense['research_title']}. Overall Score: {$_POST['overall_score']}/100";
            sendNotification($admin['id'], $message, 'admin', 'Evaluation Submitted');
        }
        
        $success_message = "Evaluation submitted successfully.";
    } catch (PDOException $e) {
        $error_message = "Error submitting evaluation: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Evaluation - Research System</title>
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
            --border-gold: rgba(212, 175, 55, 0.3);
        }

        body {
            background-color: var(--bg-light);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .sidebar {
            background: var(--bg-dark);
            position: fixed;
            height: 100vh;
            width: 250px;
            padding: 2rem 1.5rem;
            box-shadow: 2px 0 20px rgba(0, 0, 0, 0.2);
            border-right: 1px solid var(--border-gold);
            overflow-y: auto;
            z-index: 1000;
        }

        .content {
            margin-left: 250px;
            padding: 2rem;
        }

        .evaluation-form {
            background: #ffffff;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border-gold);
        }

        .form-label {
            font-weight: 600;
            color: var(--text-dark);
        }

        .form-control {
            border: 1px solid var(--border-gold);
            padding: 0.8rem;
            border-radius: 8px;
        }

        .btn-primary {
            background: var(--premium-gradient);
            border: 1px solid var(--accent-color);
            color: var(--accent-color);
            padding: 0.8rem 2rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .btn-primary:hover {
            background: var(--gold-gradient);
            color: var(--text-dark);
            transform: translateY(-2px);
        }

        .score-input {
            width: 80px;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <aside class="sidebar">
            <nav>
                <ul class="nav flex-column">
                    <li class="nav-item">
                        <a href="dashboard.php" class="nav-link">
                            <i class="fas fa-home"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="assigned_groups.php" class="nav-link">
                            <i class="fas fa-users"></i> Assigned Groups
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="review_documents.php" class="nav-link">
                            <i class="fas fa-file-alt"></i> Review Documents
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="../logout.php" class="nav-link">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </li>
                </ul>
            </nav>
        </aside>

        <main class="content">
            <div class="container-fluid">
                <h1 class="mb-4">Submit Evaluation</h1>

                <?php if (isset($success_message)): ?>
                    <div class="alert alert-success" role="alert">
                        <?php echo htmlspecialchars($success_message); ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger" role="alert">
                        <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>

                <div class="evaluation-form">
                    <h2 class="mb-4"><?php echo htmlspecialchars($defense['group_name'] ?? 'Group Not Found'); ?></h2>
                    <p class="mb-4"><strong>Research Title:</strong> <?php echo htmlspecialchars($defense['research_title'] ?? 'Title Not Found'); ?></p>

                    <form method="POST" class="needs-validation" novalidate>
                        <div class="mb-3">
                            <label for="research_content" class="form-label">Research Content (1-100)</label>
                            <input type="number" class="form-control score-input" id="research_content" name="research_content" min="1" max="100" required>
                        </div>

                        <div class="mb-3">
                            <label for="methodology" class="form-label">Methodology (1-100)</label>
                            <input type="number" class="form-control score-input" id="methodology" name="methodology" min="1" max="100" required>
                        </div>

                        <div class="mb-3">
                            <label for="presentation" class="form-label">Presentation (1-100)</label>
                            <input type="number" class="form-control score-input" id="presentation" name="presentation" min="1" max="100" required>
                        </div>

                        <div class="mb-3">
                            <label for="communication" class="form-label">Communication Skills (1-100)</label>
                            <input type="number" class="form-control score-input" id="communication" name="communication" min="1" max="100" required>
                        </div>

                        <div class="mb-3">
                            <label for="overall_score" class="form-label">Overall Score (1-100)</label>
                            <input type="number" class="form-control score-input" id="overall_score" name="overall_score" min="1" max="100" required>
                        </div>

                        <div class="mb-3">
                            <label for="comments" class="form-label">Additional Comments</label>
                            <textarea class="form-control" id="comments" name="comments" rows="5" required></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-paper-plane me-2"></i>Submit Evaluation
                        </button>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Form validation
        (function() {
            'use strict';
            var forms = document.querySelectorAll('.needs-validation');
            Array.prototype.slice.call(forms).forEach(function(form) {
                form.addEventListener('submit', function(event) {
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        event.stopPropagation();
                    }
                    form.classList.add('was-validated');
                }, false);
            });
        })();
    </script>
</body>
</html>