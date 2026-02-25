<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

include '../db/database.php';

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Update the SQL query to properly select date and time
// Update the SQL query to include the stage field and defense type
$stmt = $conn->prepare("
    SELECT s.*, rg.group_name, rg.research_title, rg.stage,
           s.defense_date,
           s.defense_time,
           s.defense_result,
           s.defense_type,
           s.panelist_approval,
           (SELECT COUNT(*) FROM panel_assignments WHERE defense_id = s.id AND panelist_id = ?) as is_panelist
        FROM defense_schedules AS s 
        INNER JOIN research_groups AS rg ON s.group_id = rg.id 
        INNER JOIN panel_assignments pa ON s.id = pa.defense_id
        WHERE pa.panelist_id = ? AND rg.id IS NOT NULL
        ORDER BY s.defense_date ASC");
$stmt->execute([$_SESSION['user_id'], $_SESSION['user_id']]);
$result = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get upcoming defenses count
$upcoming = 0;
$completed = 0;
foreach ($result as $row) {
    $defense_date_only = new DateTime((new DateTime($row['defense_date']))->format('Y-m-d'));
    $current_date_only = new DateTime((new DateTime())->format('Y-m-d'));

    if ($defense_date_only >= $current_date_only) {
        $upcoming++;
    } else {
        $completed++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defense Schedule - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow:rgb(255, 255, 255);
            --pure-white: #ffffff;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --border-light: #e5e7eb;
            --shadow-light: 0 1px 3px rgba(0, 0, 0, 0.1);
            --shadow-medium: 0 4px 6px rgba(0, 0, 0, 0.1);
            --shadow-large: 0 10px 25px rgba(0, 0, 0, 0.15);
            --gradient-primary: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            --gradient-yellow: linear-gradient(135deg, var(--accent-yellow) 0%, #f59e0b 100%);
            --gradient-light: linear-gradient(135deg, var(--pure-white) 0%, var(--light-blue) 100%);
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--light-yellow) 100%);
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            color: var(--text-dark);
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: var(--primary-blue);
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: var(--pure-white);
            border-radius: 8px;
            border: none;
            box-shadow: 0 4px 15px #0a2da3;
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--pure-white);
            background: var(--primary-blue);
        }

        .back-button i {
            transition: transform 0.3s ease;
        }

        .back-button:hover i {
            transform: translateX(-3px);
        }
    

        .stats-card {
            background: var(--pure-white);
            border-radius: 20px;
            margin-top: 70px;
            border: 2px solid var(--light-blue);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            overflow: hidden;
            position: relative;
        }

        .stats-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-primary);
        }

        .stats-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: var(--shadow-large);
            border-color: var(--primary-blue);
        }

        .stats-card .icon-circle {
            width: 60px;
            height: 60px;
            background: var(--gradient-primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--pure-white);
            font-size: 1.5rem;
            box-shadow: var(--shadow-medium);
        }

        .stats-card h6 {
            color: var(--text-light);
            font-weight: 600;
            font-size: 0.875rem;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .stats-card h2 {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 2.5rem;
        }

        .schedule-card {
            background: var(--pure-white);
            border-radius: 20px;
            border: 2px solid var(--light-blue);
            overflow: hidden;
            box-shadow: var(--shadow-medium);
        }

        .schedule-header {
            background: var(--gradient-primary);
            color: var(--pure-white);
            padding: 2rem;
            position: relative;
        }

        .schedule-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-yellow);
        }

        .schedule-header h2, .schedule-header h3 {
            margin: 0;
            font-weight: 700;
        }

        .table {
           margin-top: 100px;
        }

        .table th {
            background: var(--gradient-primary);
            color: var(--pure-white);
            border: none;
            padding: 1.25rem 1rem;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.875rem;
            letter-spacing: 0.5px;
        }

        .table td {
            vertical-align: middle;
            padding: 1.25rem 1rem;
            border-bottom: 1px solid var(--border-light);
        }

        .table tbody tr {
            transition: all 0.3s ease;
        }

        .table tbody tr:hover {
            background: var(--light-blue);
            transform: scale(1.01);
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .status-scheduled {
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            color: white;
        }

        .status-today {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }

        .status-completed {
            background: linear-gradient(135deg, #6b7280, #4b5563);
            color: white;
        }

        .status-passed {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }

        .status-failed {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
        }

        .status-revision {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }
        
    .status-scheduled {
        background: var(--light-yellow);
        color: #d97706;
        border-color: var(--accent-yellow);
    }

    .status-completed {
        background: #dcfce7;
        color: #16a34a;
        border-color: #22c55e;
    }

    .status-today {
        background: var(--light-blue);
        color: var(--primary-blue);
        border-color: var(--primary-blue);
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.7; }
    }

    .btn-action {
        background: var(--gradient-primary);
        color: var(--pure-white);
        border: none;
        padding: 0.75rem 1.5rem;
        border-radius: 12px;
        transition: all 0.3s ease;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        box-shadow: var(--shadow-medium);
    }

    .btn-action:hover {
        transform: translateY(-3px);
        box-shadow: var(--shadow-large);
        color: var(--pure-white);
        background: var(--gradient-yellow);
    }

    .btn-action.btn-sm {
        min-width: 45px;
        height: 45px;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        border-radius: 12px;
        font-size: 1rem;
    }

    .timeline {
        position: relative;
        padding-left: 2rem;
    }

    .timeline-item {
        position: relative;
        padding-bottom: 2rem;
        padding-left: 2rem;
    }

    .timeline-item::before {
        content: '';
        position: absolute;
        left: 0;
        top: 0;
        bottom: 0;
        width: 3px;
        background: var(--gradient-primary);
        border-radius: 2px;
    }

    .timeline-item::after {
        content: '';
        position: absolute;
        left: -0.75rem;
        top: 0;
        width: 1.5rem;
        height: 1.5rem;
        border-radius: 50%;
        background: var(--gradient-yellow);
        border: 3px solid var(--pure-white);
        box-shadow: var(--shadow-medium);
    }

    .timeline-item h6 {
        color: var(--primary-blue);
        font-weight: 700;
        margin-bottom: 0.5rem;
    }

    .timeline-item p {
        color: var(--text-light);
        margin: 0;
        line-height: 1.6;
    }

    .chart-container {
        position: relative;
        height: 300px;
        width: 100%;
        padding: 1rem;
    }

    .action-buttons-container {
        display: flex;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .text-wrap {
        line-height: 1.5;
        color: var(--text-dark);
    }

    /* DataTables Styling */
    .dataTables_wrapper .dataTables_filter input {
        border: 2px solid var(--light-blue);
        border-radius: 12px;
        padding: 0.75rem 1rem;
        background: var(--pure-white);
        transition: all 0.3s ease;
    }

    .dataTables_wrapper .dataTables_filter input:focus {
        border-color: var(--primary-blue);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
    }

    .dataTables_wrapper .dataTables_length select {
        border: 2px solid var(--light-blue);
        border-radius: 8px;
        padding: 0.5rem;
    }

    .page-link {
        color: var(--primary-blue);
        border-color: var(--light-blue);
    }

    .page-link:hover {
        background: var(--light-blue);
        border-color: var(--primary-blue);
    }

    .page-item.active .page-link {
        background: var(--gradient-primary);
        border-color: var(--primary-blue);
    }

    @media (max-width: 768px) {
        .stats-card {
            margin-bottom: 1.5rem;
        }

        .schedule-header {
            padding: 1.5rem;
        }

        .table-responsive {
            border-radius: 20px;
            border: 2px solid var(--light-blue);
            margin: 1rem 0;
        }

        .btn-action {
            width: 100%;
            margin-bottom: 0.75rem;
        }

        .timeline {
            padding-left: 1rem;
        }

        .chart-container {
            height: 250px;
        }

        .action-buttons-container {
            flex-direction: row;
            justify-content: flex-start;
            gap: 0.5rem;
        }

        .btn-action.btn-sm {
            min-width: 40px;
            height: 40px;
        }
    }

    @media (max-width: 576px) {
        .action-buttons-container {
            gap: 0.25rem;
        }

        .btn-action.btn-sm {
            min-width: 35px;
            height: 35px;
            font-size: 0.875rem;
        }

        .stats-card h2 {
            font-size: 2rem;
        }
    }

    @media print {
        .btn-action, .stats-card:hover {
            transform: none;
            box-shadow: none;
        }

        .schedule-header {
            background: none !important;
            color: var(--text-dark) !important;
            border: 1px solid #ddd;
        }

        .table th {
            background: none !important;
            color: var(--text-dark) !important;
            border: 1px solid #ddd;
        }
    }
</style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i>
        <span>Back to Dashboard</span>
    </a>
    
    <div class="container-fluid py-4">
        <div class="row g-4 mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stats-card h-100">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-2">Upcoming Defenses</h6>
                                <h2 class="mb-0"><?php echo $upcoming; ?></h2>
                            </div>
                            <div class="icon-circle">
                                <i class="fas fa-calendar-alt"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-3 col-md-6">
                <div class="stats-card h-100">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-2">Completed Defenses</h6>
                                <h2 class="mb-0"><?php echo $completed; ?></h2>
                            </div>
                            <div class="icon-circle">
                                <i class="fas fa-check-circle"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="schedule-card mb-4">
            <div class="schedule-header d-flex justify-content-between align-items-center">
                <h2 class="h4 mb-0"><i class="fas fa-calendar-check me-3"></i>Defense Schedule</h2>
                <button class="btn btn-action" onclick="window.print()">
                    <i class="fas fa-print me-2"></i>Print Schedule
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover" id="scheduleTable">
                        <thead>
                            <tr>
                                <th><i class="fas fa-users me-2"></i>Group</th>
                                <th><i class="fas fa-book me-2"></i>Research Title</th>
                                <th><i class="fas fa-flag me-2"></i>Stage</th>
                                <th><i class="fas fa-calendar me-2"></i>Date</th>
                                <th><i class="fas fa-clock me-2"></i>Time</th>
                                <th><i class="fas fa-info-circle me-2"></i>Status</th>
                                <th><i class="fas fa-cogs me-2"></i>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($result as $row): 
                                $defense_datetime = new DateTime($row['defense_date']);
                                $current_date = new DateTime();
                                
                                // Check if there's a defense result from admin
                                if (!empty($row['defense_result'])) {
                                    $status = strtolower($row['defense_result']); // 'passed', 'failed', 'revision required'
                                } else {
                                    // Original logic for pending defenses
                                    $status = ($defense_datetime < $current_date) ? 'completed' : 'scheduled';
                                    $is_today = $defense_datetime->format('Y-m-d') === $current_date->format('Y-m-d');
                                    if ($is_today) $status = 'today';
                                }
                            ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="icon-circle me-3" style="width: 40px; height: 40px; font-size: 1rem;">
                                            <i class="fas fa-users"></i>
                                        </div>
                                        <span class="fw-semibold"><?php echo htmlspecialchars($row['group_name'] ?? 'N/A'); ?></span>
                                    </div>
                                </td>
                                <td>
                                    <div class="text-wrap" style="max-width: 300px;">
                                        <?php echo htmlspecialchars($row['research_title'] ?? 'N/A'); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-info text-white stage-badge">
                                        <?php 
                                        // Map database stage values to display names
                                        $stageDisplay = [
                                            'title_hearing' => 'TITLE HEARING',
                                            'title_approved_pending_schedule' => 'TITLE HEARING',
                                            'proposal_defense' => 'PROPOSAL DEFENSE',
                                            'proposal' => 'PROPOSAL DEFENSE',
                                            'methodology' => 'PROPOSAL DEFENSE',
                                            'final_defense' => 'FINAL ORAL DEFENSE',
                                            'implementation' => 'FINAL ORAL DEFENSE',
                                            'completed' => 'COMPLETED'
                                        ];
                                        
                                        // Determine the current stage based on defense_type or stage
                                        $defense_type = strtolower($row['defense_type'] ?? '');
                                        if ($defense_type === 'final' || $defense_type === 'final_defense') {
                                            echo 'FINAL ORAL DEFENSE';
                                        } else {
                                            $current_stage = strtolower($row['stage'] ?? 'title_hearing');
                                            echo $stageDisplay[$current_stage] ?? strtoupper(str_replace('_', ' ', $current_stage));
                                        }
                                        ?>
                                    </span>
                                </td>
                                <td class="fw-semibold"><?php echo $defense_datetime->format('F d, Y'); ?></td>
                                <td class="fw-semibold"><?php echo date('g:i A', strtotime($row['defense_time'])); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $status; ?>">
                                        <?php if ($status === 'passed'): ?>
                                            <i class="fas fa-check-circle me-1"></i>
                                        <?php elseif ($status === 'failed'): ?>
                                            <i class="fas fa-times-circle me-1"></i>
                                        <?php elseif ($status === 'revision required'): ?>
                                            <i class="fas fa-edit me-1"></i>
                                        <?php elseif ($status === 'today'): ?>
                                            <i class="fas fa-star me-1"></i>
                                        <?php elseif ($status === 'completed'): ?>
                                            <i class="fas fa-check me-1"></i>
                                        <?php else: ?>
                                            <i class="fas fa-clock me-1"></i>
                                        <?php endif; ?>
                                        <?php 
                                        // Display proper status text
                                        if ($status === 'revision required') {
                                            echo 'Revision Required';
                                        } else {
                                            echo ucfirst($status);
                                        }
                                        ?>
                                    </span>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons-container"> 
                                        <a href="view_research.php?id=<?php echo $row['id']; ?>" class="btn btn-action btn-sm" title="View Details"> 
                                            <i class="fas fa-eye"></i> 
                                        </a> 
                                        <?php if ($row['is_panelist'] > 0 && !$row['defense_result'] && !$row['panelist_approval']): ?> 
                                            <a href="approve_defense.php?defense_id=<?php echo $row['id']; ?>" class="btn btn-action btn-sm" title="Submit Evaluation"> 
                                                <i class="fas fa-file-alt"></i> 
                                            </a>
                                        <?php endif; ?> 
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="schedule-card h-100">
                    <div class="schedule-header">
                        <h3 class="h5 mb-0"><i class="fas fa-info-circle me-3"></i>Schedule Information</h3>
                    </div>
                    <div class="card-body p-4">
                        <div class="timeline">
                            <div class="timeline-item">
                                <h6><i class="fas fa-clock me-2"></i>Defense Duration</h6>
                                <p>Defense sessions typically last 1-2 hours</p>
                            </div>
                            <div class="timeline-item">
                                <h6><i class="fas fa-user-check me-2"></i>Attendance Policy</h6>
                                <p>All group members must be present 15 minutes before the scheduled time</p>
                            </div>
                            <div class="timeline-item">
                                <h6><i class="fas fa-file-alt me-2"></i>Required Documents</h6>
                                <p>Please bring all required documentation</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="schedule-card h-100">
                    <div class="schedule-header">
                        <h3 class="h5 mb-0"><i class="fas fa-chart-pie me-3"></i>Defense Statistics</h3>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="defenseStats"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('defenseStats').getContext('2d');
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: ['Upcoming', 'Completed'],
                    datasets: [{
                        data: [<?php echo $upcoming; ?>, <?php echo $completed; ?>],
                        backgroundColor: [
                            '#fbbf24',
                            '#2563eb'
                        ],
                        borderColor: '#ffffff',
                        borderWidth: 3,
                        hoverOffset: 10
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                font: {
                                    family: "'Inter', sans-serif",
                                    weight: 'bold',
                                    size: 14
                                },
                                padding: 20,
                                usePointStyle: true,
                                pointStyle: 'circle'
                            }
                        }
                    },
                    animation: {
                        animateRotate: true,
                        duration: 2000
                    }
                }
            });
        });

        $(document).ready(function() {
            $('#scheduleTable').DataTable({
                order: [[2, 'asc']],
                pageLength: 10,
                language: {
                    search: "<i class='fas fa-search'></i>",
                    searchPlaceholder: "Search schedules..."
                },
                dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6"f>>rtip'
            });
        });
    </script>
</body>
</html>
<?php include '../includes/footer.php'; ?>

