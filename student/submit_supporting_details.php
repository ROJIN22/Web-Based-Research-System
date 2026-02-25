<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/notification_handler.php');

// Create table if it doesn't exist (updated structure)
try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS title_supporting_details (
            id INT AUTO_INCREMENT PRIMARY KEY,
            group_id INT NOT NULL,
            research_title VARCHAR(500) NOT NULL,
            author_citations TEXT NOT NULL,
            bibliographic_entries TEXT NOT NULL,
            major_field_topics TEXT NOT NULL,
            submitted_by INT NOT NULL,
            submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            status ENUM('pending', 'approved', 'revision_required') DEFAULT 'pending',
            INDEX idx_group_id (group_id),
            INDEX idx_submitted_by (submitted_by)
        )
    ");
} catch (PDOException $e) {
    // Log error but continue - table might already exist or have permission issues
    error_log("Table creation error: " . $e->getMessage());
}

// Get student's group information
$stmt = $conn->prepare("
    SELECT rg.id as group_id, rg.group_name, rg.research_title, rg.title_set_at,
           COUNT(tsd.id) as existing_submissions
    FROM research_groups rg
    JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN title_supporting_details tsd ON rg.id = tsd.group_id
    WHERE gm.user_id = ?
    GROUP BY rg.id, rg.group_name, rg.research_title, rg.title_set_at
");
$stmt->execute([$_SESSION['user_id']]);
$group_info = $stmt->fetch(PDO::FETCH_ASSOC);

// Check if supporting details are required (new title assigned recently)
$needs_supporting_details = false;
if ($group_info && $group_info['title_set_at']) {
    $title_set_date = new DateTime($group_info['title_set_at']);
    $current_date = new DateTime();
    $days_since_title_set = $current_date->diff($title_set_date)->days;
    
    // If title was set within last 30 days and no supporting details submitted
    if ($days_since_title_set <= 30 && $group_info['existing_submissions'] == 0) {
        $needs_supporting_details = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $abstract = trim($_POST['abstract'] ?? '');
    $objectives = trim($_POST['objectives'] ?? '');
    $methodology = trim($_POST['methodology'] ?? '');
    $significance = trim($_POST['significance'] ?? '');
    $research_title = trim($_POST['research_title'] ?? '');
    $author_citations = trim($_POST['author_citations'] ?? '');
    $bibliographic_entries = trim($_POST['bibliographic_entries'] ?? '');
    $major_field_topics = trim($_POST['major_field_topics'] ?? '');
    
    // Fix validation to check the correct fields that are actually in the form
    if (!empty($research_title) && !empty($author_citations) && !empty($bibliographic_entries) && !empty($major_field_topics)) {
        try {
            // Use the existing student_research_info table with correct column names
            $stmt = $conn->prepare("
                INSERT INTO student_research_info 
                (group_id, research_title, author_statements, bibliographic_entries, subject_topics, title_order, submitted_by)
                VALUES (?, ?, ?, ?, ?, 1, ?)
            ");
            $stmt->execute([
                $group_info['group_id'],
                $research_title,
                $author_citations,  // Maps to author_statements
                $bibliographic_entries,
                $major_field_topics,  // Maps to subject_topics
                $_SESSION['user_id']
            ]);
            
            // Notify coordinators/admins
            $stmt_admins = $conn->prepare("SELECT id FROM users WHERE role IN ('admin', 'coordinator')");
            $stmt_admins->execute();
            $admins = $stmt_admins->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($admins as $admin) {
                $message = "Supporting details have been submitted for the new title '{$group_info['research_title']}' by group {$group_info['group_name']}.";
                sendNotification($admin['id'], $message, 'admin', 'Supporting Details Submitted');
            }
            
            $_SESSION['success_message'] = "Supporting details submitted successfully!";
            header("Location: dashboard.php");
            exit;
            
        } catch (Exception $e) {
            $_SESSION['error_message'] = "Error submitting supporting details: " . $e->getMessage();
        }
    } else {
        $_SESSION['error_message'] = "Please fill in all required fields.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Supporting Details</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --accent-yellow: #f59e0b;
            --light-yellow: #fef3c7;
            --success-green: #10b981;
            --danger-red: #ef4444;
            --warning-orange: #f97316;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
            --white: #ffffff;
            --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
            --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
        }

        body {
            background: linear-gradient(135deg, var(--gray-50) 0%, var(--gray-100) 100%);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100vh;
        }

        .container {
            max-width: 800px;
        }

        .card {
            border: none;
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
            background: var(--white);
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            color: var(--white);
            border-radius: 16px 16px 0 0 !important;
            padding: 2rem;
            border: none;
        }

        .card-header h2 {
            margin: 0;
            font-weight: 700;
            font-size: 1.5rem;
        }

        .card-body {
            padding: 2rem;
        }

        .alert {
            border: none;
            border-radius: 12px;
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
        }

        .alert-info {
            background: linear-gradient(135deg, var(--light-yellow) 0%, #fef9e7 100%);
            color: var(--gray-800);
            border-left: 4px solid var(--accent-yellow);
        }

        .alert-warning {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: var(--gray-800);
            border-left: 4px solid var(--warning-orange);
        }

        .form-label {
            font-weight: 600;
            color: var(--gray-700);
            margin-bottom: 0.5rem;
        }

        .form-control {
            border: 2px solid var(--gray-200);
            border-radius: 8px;
            padding: 0.75rem;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .btn {
            border-radius: 8px;
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            border: none;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-secondary {
            background: var(--gray-500);
            border: none;
        }

        .btn-secondary:hover {
            background: var(--gray-600);
            transform: translateY(-2px);
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--primary-blue);
            text-decoration: none;
            font-weight: 500;
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
        }

        .back-button:hover {
            color: var(--secondary-blue);
            transform: translateX(-4px);
        }

        .required {
            color: var(--danger-red);
        }
    </style>
</head>
<body>
    <div class="container mt-4">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-file-plus me-3"></i>Submit Supporting Details for New Title</h2>
            </div>
            <div class="card-body">
                <?php if (isset($_SESSION['success_message'])): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i><?= $_SESSION['success_message'] ?>
                    </div>
                    <?php unset($_SESSION['success_message']); ?>
                <?php endif; ?>

                <?php if (isset($_SESSION['error_message'])): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle me-2"></i><?= $_SESSION['error_message'] ?>
                    </div>
                    <?php unset($_SESSION['error_message']); ?>
                <?php endif; ?>

                <?php if ($group_info): ?>
                    <div class="alert alert-info">
                        <strong><i class="fas fa-users me-2"></i>Group:</strong> <?= htmlspecialchars($group_info['group_name']) ?><br>
                        <strong><i class="fas fa-book me-2"></i>New Title:</strong> <?= htmlspecialchars($group_info['research_title']) ?>
                        <?php if ($needs_supporting_details): ?>
                            <br><strong><i class="fas fa-clock me-2"></i>Deadline:</strong> 
                            <span class="text-warning">Supporting details required within 7 days of title assignment</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($needs_supporting_details): ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Action Required:</strong> Your group has been assigned a new research title. 
                            Please submit the supporting details below to complete the title assignment process.
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST">
    <div class="mb-3">
        <label class="form-label d-flex align-items-center">
            <span class="badge bg-warning text-dark me-2">1.</span>
            Research Title
        </label>
        <textarea class="form-control" name="research_title" rows="3" required 
            placeholder="Enter your research title..."></textarea>
    </div>
    
    <div class="mb-3">
        <label class="form-label d-flex align-items-center">
            <span class="badge bg-warning text-dark me-2">2.</span>
            Briefly cite authors and their statements to support your problem which are your compelling reasons for the study
        </label>
        <textarea class="form-control" name="author_citations" rows="5" required
            placeholder="Cite authors and their statements..."></textarea>
    </div>
    
    <div class="mb-3">
        <label class="form-label d-flex align-items-center">
            <span class="badge bg-warning text-dark me-2">3.</span>
            List bibliographic entries of scientific articles that support on your title
        </label>
        <textarea class="form-control" name="bibliographic_entries" rows="5" required
            placeholder="List bibliographic entries..."></textarea>
    </div>
    
    <div class="mb-4">
        <label class="form-label d-flex align-items-center">
            <span class="badge bg-warning text-dark me-2">4.</span>
            Mention subjects/topics in your major field where your proposed title belongs
        </label>
        <textarea class="form-control" name="major_field_topics" rows="4" required
            placeholder="Mention subjects/topics in your major field..."></textarea>
    </div>
    
    <div class="d-flex gap-3">
        <button type="submit" class="btn btn-primary">
            <i class="fas fa-paper-plane me-2"></i>Submit Supporting Details
        </button>
        <a href="dashboard.php" class="btn btn-secondary">
            <i class="fas fa-times me-2"></i>Cancel
        </a>
    </div>
</form>
                <?php else: ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        No group information found. Please contact your administrator.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

