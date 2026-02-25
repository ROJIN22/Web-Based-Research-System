<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

include '../db/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $defense_id = $_POST['defense_id'];
    $feedback = $_POST['feedback'];
    $result = $_POST['result'];
    
    try {
        // Insert into defense_results table
        $stmt = $conn->prepare("INSERT INTO defense_results (defense_id, panelist_id, result, feedback) VALUES (?, ?, ?, ?)");
        $stmt->execute([$defense_id, $_SESSION['user_id'], $result, $feedback]);
        
        // Update defense_schedules to mark panelist's approval
        $stmt = $conn->prepare("UPDATE defense_schedules SET panelist_approval = TRUE WHERE id = ?");
        $stmt->execute([$defense_id]);
        
        $_SESSION['success_message'] = "Your evaluation has been recorded. Awaiting admin's final approval.";
        header("Location: schedule.php");
        exit;
    } catch(PDOException $e) {
        $_SESSION['error_message'] = "Error recording evaluation: " . $e->getMessage();
    }
}

// Get defense details
$defense_id = $_GET['defense_id'] ?? null;
if (!$defense_id) {
    header("Location: schedule.php");
    exit;
}

// Get defense details
$stmt = $conn->prepare("SELECT s.*, rg.group_name, rg.research_title 
    FROM defense_schedules s
    LEFT JOIN research_groups rg ON s.group_id = rg.id
    WHERE s.id = ? AND s.defense_result IS NULL");
$stmt->execute([$defense_id]);
$defense = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$defense) {
    $_SESSION['error_message'] = "This defense has already been evaluated by admin or doesn't exist.";
    header("Location: schedule.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Approve Defense - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #1C1C1C;
            --secondary-color: #2C2C2C;
            --accent-color: #D4AF37;
            --text-light: #FFFFFF;
            --border-gold: rgba(212, 175, 55, 0.3);
        }

        .result-form {
            background: white;
            border-radius: 15px;
            border: 1px solid var(--border-gold);
            padding: 2rem;
            max-width: 800px;
            margin: 2rem auto;
        }

        .form-label {
            font-weight: 600;
            color: var(--primary-color);
        }

        .btn-submit {
            background: var(--accent-color);
            color: var(--text-light);
            border: none;
            padding: 0.8rem 2rem;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
        }
    </style>
</head>
<body class="bg-light">
    <div class="container py-5">
        <div class="result-form">
            <h2 class="mb-4">Record Defense Result</h2>
            
            <div class="mb-4">
                <h5><?php echo htmlspecialchars($defense['group_name']); ?></h5>
                <p class="text-muted"><?php echo htmlspecialchars($defense['research_title']); ?></p>
            </div>

            <form method="POST" action="">
                <input type="hidden" name="defense_id" value="<?php echo $defense_id; ?>">
                
                <div class="mb-3">
                    <label for="result" class="form-label">Defense Result</label>
                    <select class="form-select" id="result" name="result" required>
                        <option value="">Select Result</option>
                        <option value="Passed">Passed</option>
                        <option value="Failed">Failed</option>
                        <option value="Revision Required">Revision Required</option>
                    </select>
                </div>

                <div class="mb-4">
                    <label for="feedback" class="form-label">Feedback/Comments</label>
                    <textarea class="form-control" id="feedback" name="feedback" rows="5" required 
                              placeholder="Provide detailed feedback about the defense..."></textarea>
                </div>

                <div class="d-flex justify-content-between">
                    <a href="schedule.php" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-submit">
                        <i class="fas fa-check me-2"></i>Submit Result
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>