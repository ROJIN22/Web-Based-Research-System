<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'advisor') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Handle adding new monitoring entry
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_monitoring'])) {
    $group_id = $_POST['group_id'];
    $purpose = trim($_POST['purpose']);
    
    if (!empty($purpose)) {
        try {
            $conn->beginTransaction();
            
            // Get all group members
            $stmt = $conn->prepare("
                SELECT u.id 
                FROM group_members gm
                INNER JOIN users u ON gm.user_id = u.id
                WHERE gm.group_id = ?
            ");
            $stmt->execute([$group_id]);
            $group_members = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            // Insert monitoring entry for each group member
            $stmt = $conn->prepare("
                INSERT INTO research_monitoring (group_id, student_id, advisor_id, purpose)
                VALUES (?, ?, ?, ?)
            ");
            
            foreach ($group_members as $student_id) {
                $stmt->execute([$group_id, $student_id, $_SESSION['user_id'], $purpose]);
            }
            
            $success_message = "Monitoring entry added successfully for all group members (" . count($group_members) . " students)!";
            $conn->commit();
        } catch (PDOException $e) {
            $conn->rollback();
            $error_message = "Error adding monitoring entry: " . $e->getMessage();
        }
    } else {
        $error_message = "Purpose is required.";
    }
}

// Handle adding/updating advisor remarks
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_remarks'])) {
    $monitoring_id = $_POST['monitoring_id'];
    $advisor_remarks = trim($_POST['advisor_remarks']);
    
    try {
        $stmt = $conn->prepare("
            UPDATE research_monitoring 
            SET advisor_remarks = ? 
            WHERE id = ? AND advisor_id = ?
        ");
        $stmt->execute([$advisor_remarks, $monitoring_id, $_SESSION['user_id']]);
        $success_message = "Remarks updated successfully!";
    } catch (PDOException $e) {
        $error_message = "Error updating remarks: " . $e->getMessage();
    }
}

// Get advisor's assigned groups
$stmt = $conn->prepare("
    SELECT rg.id, rg.group_name, rg.research_title,
           COUNT(gm.user_id) as member_count
    FROM research_groups rg
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    WHERE rg.advisor_id = ?
    GROUP BY rg.id, rg.group_name, rg.research_title
    ORDER BY rg.group_name
");
$stmt->execute([$_SESSION['user_id']]);
$assigned_groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected group for monitoring
$selected_group_id = $_GET['group'] ?? null;
$monitoring_entries = [];
$group_info = null;
$group_members = [];

if ($selected_group_id) {
    // Verify the group belongs to this advisor
    $stmt = $conn->prepare("
        SELECT rg.*, COUNT(gm.user_id) as member_count
        FROM research_groups rg
        LEFT JOIN group_members gm ON rg.id = gm.group_id
        WHERE rg.id = ? AND rg.advisor_id = ?
        GROUP BY rg.id
    ");
    $stmt->execute([$selected_group_id, $_SESSION['user_id']]);
    $group_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($group_info) {
        // Get group members
        $stmt = $conn->prepare("
            SELECT u.id, u.full_name as name, 
                   u.academic_year, u.section
            FROM group_members gm
            INNER JOIN users u ON gm.user_id = u.id
            WHERE gm.group_id = ?
            ORDER BY u.full_name
        ");
        $stmt->execute([$selected_group_id]);
        $group_members = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get monitoring entries for the selected group
        $stmt = $conn->prepare("
            SELECT rm.*, 
                   u.full_name as student_name,
                   u.academic_year, u.section
            FROM research_monitoring rm
            INNER JOIN users u ON rm.student_id = u.id
            WHERE rm.group_id = ? AND rm.advisor_id = ?
            ORDER BY rm.monitoring_date DESC
        ");
        $stmt->execute([$selected_group_id, $_SESSION['user_id']]);
        $monitoring_entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Monitoring - Advisor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow:rgb(255, 255, 255);
            --pure-white: #ffffff;
            --text-dark: #1f2937;
            --border-light: #e5e7eb;
            --shadow-color: rgba(30, 58, 138, 0.1);
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--light-yellow) 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
        }

        .back-button {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--pure-white);
            border: none;
            border-radius: 25px;
            padding: 12px 30px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px var(--shadow-color);
            margin: 20px 0;
        }

        .back-button:hover {
            background: linear-gradient(135deg, var(--secondary-blue), var(--primary-blue));
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px var(--shadow-color);
        }

        .main-content {
            padding: 20px;
        }

        .page-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--pure-white);
            padding: 30px;
            border-radius: 20px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px var(--shadow-color);
        }

        .page-header h2 {
            margin: 0;
            font-weight: 700;
            font-size: 2rem;
        }

        .card {
            border: none;
            border-radius: 20px;
            box-shadow: 0 8px 25px var(--shadow-color);
            margin-bottom: 25px;
            background: var(--pure-white);
            overflow: hidden;
        }

        .card-header {
            background: linear-gradient(135deg, var(--accent-yellow), #f59e0b);
            color: var(--text-dark);
            border-radius: 20px 20px 0 0 !important;
            padding: 25px;
            border: none;
        }

        .card-header h5 {
            margin: 0;
            font-weight: 700;
            font-size: 1.3rem;
        }

        .card-body {
            padding: 25px;
        }

        .group-card {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            border: 2px solid var(--border-light);
            transition: all 0.3s ease;
            cursor: pointer;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }

        .group-card:hover {
            border-color: var(--secondary-blue);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px var(--shadow-color);
            background: var(--light-blue);
        }

        .group-card.selected {
            border-color: var(--primary-blue);
            background: linear-gradient(135deg, var(--light-blue), var(--light-yellow));
            box-shadow: 0 8px 25px var(--shadow-color);
        }

        .monitoring-entry {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            border-left: 5px solid var(--secondary-blue);
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }

        .purpose-text {
            background: var(--light-blue);
            padding: 20px;
            border-radius: 12px;
            margin: 15px 0;
            border-left: 4px solid var(--secondary-blue);
        }

        .remarks-section {
            background: var(--light-yellow);
            padding: 20px;
            border-radius: 12px;
            margin: 15px 0;
            border-left: 4px solid var(--accent-yellow);
        }

        .add-monitoring-section {
            background: linear-gradient(135deg, var(--light-blue), var(--light-yellow));
            padding: 20px;
            border-radius: 12px;
            margin: 15px 0;
            border-left: 4px solid var(--primary-blue);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            border: none;
            border-radius: 25px;
            padding: 12px 30px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px var(--shadow-color);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--secondary-blue), var(--primary-blue));
            transform: translateY(-2px);
            box-shadow: 0 6px 20px var(--shadow-color);
        }

        .btn-success {
            background: linear-gradient(135deg, var(--accent-yellow), #f59e0b);
            border: none;
            border-radius: 20px;
            padding: 10px 25px;
            color: var(--text-dark);
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #f59e0b, var(--accent-yellow));
            color: var(--text-dark);
            transform: translateY(-2px);
        }

        .monitoring-date {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 0.95rem;
        }

        .student-badge {
            background: linear-gradient(135deg, var(--secondary-blue), var(--primary-blue));
            color: var(--pure-white);
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .form-control, .form-select {
            border-radius: 12px;
            border: 2px solid var(--border-light);
            transition: all 0.3s ease;
            padding: 12px 15px;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 0.2rem rgba(59, 130, 246, 0.25);
        }

        .alert {
            border-radius: 15px;
            border: none;
            padding: 20px;
            margin-bottom: 25px;
        }

        .alert-danger {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            color: #991b1b;
        }

        .alert-success {
            background: linear-gradient(135deg, var(--light-yellow), #fef3c7);
            color: #92400e;
        }

        .alert-info {
            background: linear-gradient(135deg, var(--light-blue), #dbeafe);
            color: var(--primary-blue);
        }

        .text-muted {
            color: #6b7280 !important;
        }

        .text-info {
            color: var(--secondary-blue) !important;
        }

        h6 {
            color: var(--text-dark);
            font-weight: 700;
        }

        .form-label {
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 8px;
        }
    </style>
</head>
<body>
    <div class="container main-content">
        <!-- Back to Dashboard Button -->
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            BACK TO DASHBOARD
        </a>

        <!-- Page Header -->
        <div class="page-header">
            <h2>
                <i class="fas fa-clipboard-list me-3"></i>Research Monitoring - Advisor
            </h2>
        </div>

        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error_message; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i><?php echo $success_message; ?>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Groups List -->
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-users me-2"></i>Your Research Groups</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($assigned_groups)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No groups assigned yet.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($assigned_groups as $group): ?>
                                <a href="?group=<?php echo $group['id']; ?>" class="text-decoration-none">
                                    <div class="group-card <?php echo ($selected_group_id == $group['id']) ? 'selected' : ''; ?>">
                                        <h6 class="mb-2"><?php echo htmlspecialchars($group['group_name']); ?></h6>
                                        <p class="text-muted mb-2 small"><?php echo htmlspecialchars($group['research_title']); ?></p>
                                        <small class="text-info">
                                            <i class="fas fa-users me-1"></i><?php echo $group['member_count']; ?> members
                                        </small>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Monitoring Details -->
            <div class="col-md-8">
                <?php if ($group_info): ?>
                    <!-- Add New Monitoring Entry -->
                    <div class="card">
                        <div class="card-header">
                            <h5>
                                <i class="fas fa-plus me-2"></i>Add New Monitoring Entry
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="add-monitoring-section">
                                <form method="POST">
                                    <input type="hidden" name="group_id" value="<?php echo $selected_group_id; ?>">
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Group</label>
                                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($group_info['group_name']); ?>" readonly>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <div class="alert alert-info">
                                            <i class="fas fa-info-circle me-2"></i>
                                            This monitoring entry will be sent to all group members (<?php echo count($group_members); ?> students)
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="purpose" class="form-label">Purpose of Monitoring</label>
                                        <textarea class="form-control" id="purpose" name="purpose" rows="4" 
                                                  placeholder="Describe the purpose of this monitoring session..." required></textarea>
                                    </div>
                                    <button type="submit" name="add_monitoring" class="btn btn-primary">
                                        <i class="fas fa-save me-2"></i>Add Monitoring Entry for All Members
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Monitoring History -->
                    <div class="card">
                        <div class="card-header">
                            <h5>
                                <i class="fas fa-clipboard-list me-2"></i>
                                Monitoring History for <?php echo htmlspecialchars($group_info['group_name']); ?>
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <strong>Research Title:</strong> <?php echo htmlspecialchars($group_info['research_title']); ?>
                            </div>

                            <?php if (empty($monitoring_entries)): ?>
                                <div class="text-center py-4">
                                    <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                                    <p class="text-muted">No monitoring entries for this group yet. Add the first entry above!</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($monitoring_entries as $entry): ?>
                                    <div class="monitoring-entry">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <span class="student-badge">
                                                    <i class="fas fa-user me-1"></i>
                                                    <?php echo htmlspecialchars($entry['student_name'] ?? ''); ?>
                                                    (<?php echo htmlspecialchars(($entry['academic_year'] ?? '') . ' - ' . ($entry['section'] ?? '')); ?>)
                                                </span>
                                            </div>
                                            <div class="monitoring-date">
                                                <i class="fas fa-calendar me-1"></i>
                                                <?php echo date('M d, Y - h:i A', strtotime($entry['monitoring_date'])); ?>
                                            </div>
                                        </div>
                                        
                                        <div class="purpose-text">
                                            <strong><i class="fas fa-bullseye me-2"></i>Purpose:</strong>
                                            <p class="mb-0 mt-2"><?php echo nl2br(htmlspecialchars($entry['purpose'])); ?></p>
                                        </div>

                                        <div class="remarks-section">
                                            <strong><i class="fas fa-comment me-2"></i>Your Remarks:</strong>
                                            <form method="POST" class="mt-2">
                                                <input type="hidden" name="monitoring_id" value="<?php echo $entry['id']; ?>">
                                                <div class="mb-2">
                                                    <textarea class="form-control" name="advisor_remarks" rows="3" 
                                                              placeholder="Add your remarks for this monitoring session..."><?php echo htmlspecialchars($entry['advisor_remarks'] ?? ''); ?></textarea>
                                                </div>
                                                <button type="submit" name="update_remarks" class="btn btn-success btn-sm">
                                                    <i class="fas fa-save me-1"></i>Update Remarks
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card">
                        <div class="card-body text-center py-5">
                            <i class="fas fa-arrow-left fa-3x text-muted mb-3"></i>
                            <h5 class="text-muted">Select a group to manage monitoring entries</h5>
                            <p class="text-muted">Choose a research group from the left panel to add monitoring entries and manage remarks.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>