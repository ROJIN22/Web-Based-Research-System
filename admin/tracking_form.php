<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Handle form submission
if ($_POST) {
    try {
        $stmt = $conn->prepare("INSERT INTO research_tracking (group_id, milestone, status, date_completed, notes, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$_POST['group_id'], $_POST['milestone'], $_POST['status'], $_POST['date_completed'], $_POST['notes'], $_SESSION['user_id']]);
        $success_message = "Tracking record added successfully!";
    } catch (PDOException $e) {
        $error_message = "Error adding tracking record: " . $e->getMessage();
    }
}

// Get research groups with progress info
$groups_stmt = $conn->prepare("
    SELECT rg.id, rg.group_name, rg.research_title,
           COUNT(rt.id) as tracking_count,
           MAX(rt.created_at) as last_update
    FROM research_groups rg
    LEFT JOIN research_tracking rt ON rg.id = rt.group_id
    WHERE rg.status != 'deleted' OR rg.status IS NULL
    GROUP BY rg.id, rg.group_name, rg.research_title
    ORDER BY rg.group_name
");
$groups_stmt->execute();
$groups = $groups_stmt->fetchAll();

// Get recent tracking records
$recent_stmt = $conn->prepare("
    SELECT rt.*, rg.group_name, u.full_name as created_by_name
    FROM research_tracking rt
    JOIN research_groups rg ON rt.group_id = rg.id
    JOIN users u ON rt.created_by = u.id
    ORDER BY rt.created_at DESC
    LIMIT 10
");
$recent_stmt->execute();
$recent_records = $recent_stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journal Routing</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #0056b3;
            --light-blue: #3b82f6;
            --dark-blue: #1e3a8a;
            --gold: #fbbf24;
            --dark-gold: #d97706;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-gray: #64748b;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #06b6d4;
        }

        body {
            background: linear-gradient(135deg, var(--light-gray) 0%, #e0e7ff 100%);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100vh;
            color: var(--text-dark);
        }

        .main-header {
            background: var(--white);
            padding: 2rem;
            border-radius: 16px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 2rem;
            border-left: 6px solid var(--gold);
        }

        .main-header h1 {
            color: var(--primary-blue);
            margin: 0;
            font-weight: 700;
            font-size: 2.5rem;
        }

        .main-header p {
            color: var(--text-gray);
            margin: 0.5rem 0 0 0;
            font-size: 1.1rem;
        }

        .tracking-card {
            background: var(--white);
            border-radius: 16px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            border: 1px solid var(--border-gray);
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .tracking-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
            color: var(--white);
            padding: 1.5rem;
            border: none;
        }

        .card-header h3 {
            margin: 0;
            font-weight: 600;
            font-size: 1.25rem;
        }

        .card-body {
            padding: 2rem;
        }

        .form-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }

        .form-control, .form-select {
            border: 2px solid var(--border-gray);
            border-radius: 8px;
            padding: 0.75rem 1rem;
            font-size: 0.95rem;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 86, 179, 0.25);
        }

        .btn-modern {
            background: var(--primary-blue);
            border: none;
            border-radius: 8px;
            padding: 0.75rem 2rem;
            color: var(--white);
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-modern:hover {
            background: var(--dark-blue);
            transform: translateY(-1px);
            color: var(--white);
        }

        .btn-success {
            background: var(--success);
        }

        .btn-success:hover {
            background: #059669;
        }

        .alert {
            border: none;
            border-radius: 12px;
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
        }

        .alert-success {
            background: #ecfdf5;
            color: #065f46;
            border-left: 4px solid var(--success);
        }

        .alert-danger {
            background: #fef2f2;
            color: #991b1b;
            border-left: 4px solid var(--danger);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            border-left: 4px solid var(--primary-blue);
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin: 0;
        }

        .stat-label {
            color: var(--text-gray);
            font-size: 0.9rem;
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .recent-records {
            max-height: 400px;
            overflow-y: auto;
        }

        .record-item {
            background: var(--light-gray);
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 0.75rem;
            border-left: 3px solid var(--primary-blue);
        }

        .record-meta {
            font-size: 0.85rem;
            color: var(--text-gray);
        }

        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }

        .status-completed { background: #dcfce7; color: #166534; }
        .status-progress { background: #fef3c7; color: #92400e; }
        .status-delayed { background: #fee2e2; color: #991b1b; }
        .status-not-started { background: #f1f5f9; color: #475569; }
    </style>
</head>
<body>
    <div class="container-fluid py-4">
        <!-- Header -->
        <div class="main-header">
            <h1><i class="fas fa-chart-line me-3"></i> JOURNAL ROUTING</h1>
            <p>Monitor and manage research milestones, track progress, and maintain comprehensive records</p>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3 class="stat-number"><?php echo count($groups); ?></h3>
                <p class="stat-label">Total Groups</p>
            </div>
            <div class="stat-card">
                <h3 class="stat-number"><?php echo count($recent_records); ?></h3>
                <p class="stat-label">Recent Records</p>
            </div>
            <div class="stat-card">
                <h3 class="stat-number"><?php echo array_sum(array_column($groups, 'tracking_count')); ?></h3>
                <p class="stat-label">Total Tracking Entries</p>
            </div>
        </div>

        <div class="row g-4">
            <!-- Tracking Form -->
            <div class="col-lg-8">
                <div class="tracking-card">
                    <div class="card-header">
                        <h3><i class="fas fa-plus-circle me-2"></i>Add Progress Record</h3>
                    </div>
                    <div class="card-body">
                        <?php if (isset($success_message)): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i><?php echo $success_message; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($error_message)): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_message; ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" class="needs-validation" novalidate>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="group_id" class="form-label">
                                        <i class="fas fa-users me-2"></i>Research Group
                                    </label>
                                    <select name="group_id" class="form-select" required>
                                        <option value="">Select Research Group</option>
                                        <?php foreach ($groups as $group): ?>
                                            <option value="<?php echo $group['id']; ?>">
                                                <?php echo htmlspecialchars($group['group_name']); ?>
                                                <?php if ($group['tracking_count'] > 0): ?>
                                                    (<?php echo $group['tracking_count']; ?> records)
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="milestone" class="form-label">
                                        <i class="fas fa-flag me-2"></i>Milestone
                                    </label>
                                    <select name="milestone" class="form-select" required>
                                        <option value="">Select Milestone</option>
                                        <option value="Research Proposal">Research Proposal</option>
                                        <option value="Title Defense">Title Defense</option>
                                        <option value="Proposal Defense">Proposal Defense</option>
                                        <option value="Data Collection">Data Collection</option>
                                        <option value="Data Analysis">Data Analysis</option>
                                        <option value="Draft Submission">Draft Submission</option>
                                        <option value="Final Defense">Final Defense</option>
                                        <option value="Final Submission">Final Submission</option>
                                        <option value="Publication">Publication</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="row g-3 mt-2">
                                <div class="col-md-6">
                                    <label for="status" class="form-label">
                                        <i class="fas fa-tasks me-2"></i>Status
                                    </label>
                                    <select name="status" class="form-select" required>
                                        <option value="">Select Status</option>
                                        <option value="Not Started">Not Started</option>
                                        <option value="In Progress">In Progress</option>
                                        <option value="Completed">Completed</option>
                                        <option value="Delayed">Delayed</option>
                                        <option value="On Hold">On Hold</option>
                                        <option value="Cancelled">Cancelled</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="date_completed" class="form-label">
                                        <i class="fas fa-calendar me-2"></i>Date Completed
                                    </label>
                                    <input type="date" name="date_completed" class="form-control">
                                    <small class="text-muted">Leave empty if not completed</small>
                                </div>
                            </div>
                            
                            <div class="mt-3">
                                <label for="notes" class="form-label">
                                    <i class="fas fa-sticky-note me-2"></i>Notes & Comments
                                </label>
                                <textarea name="notes" class="form-control" rows="4" 
                                         placeholder="Add detailed notes, observations, or comments about this milestone..."></textarea>
                            </div>
                            
                            <div class="d-flex gap-2 mt-4">
                                <button type="submit" class="btn btn-modern btn-success">
                                    <i class="fas fa-save me-2"></i>Save Progress Record
                                </button>
                                <button type="reset" class="btn btn-modern btn-secondary">
                                    <i class="fas fa-undo me-2"></i>Reset Form
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Recent Records -->
            <div class="col-lg-4">
                <div class="tracking-card">
                    <div class="card-header">
                        <h3><i class="fas fa-history me-2"></i>Recent Records</h3>
                    </div>
                    <div class="card-body">
                        <div class="recent-records">
                            <?php if (!empty($recent_records)): ?>
                                <?php foreach ($recent_records as $record): ?>
                                    <div class="record-item">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <strong><?php echo htmlspecialchars($record['group_name']); ?></strong>
                                            <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $record['status'])); ?>">
                                                <?php echo htmlspecialchars($record['status']); ?>
                                            </span>
                                        </div>
                                        <div class="mb-1">
                                            <i class="fas fa-flag me-1"></i>
                                            <?php echo htmlspecialchars($record['milestone']); ?>
                                        </div>
                                        <?php if ($record['notes']): ?>
                                            <div class="mb-2 text-muted" style="font-size: 0.9rem;">
                                                <?php echo htmlspecialchars(substr($record['notes'], 0, 100)) . (strlen($record['notes']) > 100 ? '...' : ''); ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="record-meta">
                                            <i class="fas fa-user me-1"></i><?php echo htmlspecialchars($record['created_by_name']); ?><br>
                                            <i class="fas fa-clock me-1"></i><?php echo date('M j, Y g:i A', strtotime($record['created_at'])); ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center text-muted py-4">
                                    <i class="fas fa-inbox fa-2x mb-2 opacity-50"></i>
                                    <p>No tracking records yet</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Form validation
        (function() {
            'use strict';
            window.addEventListener('load', function() {
                var forms = document.getElementsByClassName('needs-validation');
                var validation = Array.prototype.filter.call(forms, function(form) {
                    form.addEventListener('submit', function(event) {
                        if (form.checkValidity() === false) {
                            event.preventDefault();
                            event.stopPropagation();
                        }
                        form.classList.add('was-validated');
                    }, false);
                });
            }, false);
        })();

        // Auto-hide alerts
        setTimeout(function() {
            var alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(function() {
                    alert.remove();
                }, 500);
            });
        }, 5000);
    </script>
</body>
</html>