<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get all departments
$stmt = $conn->prepare("SELECT * FROM departments ORDER BY code");
$stmt->execute();
$departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected department
$selected_dept = isset($_GET['dept']) ? $_GET['dept'] : null;

// Get rankings if department is selected
$rankings = [];
if ($selected_dept) {
    $stmt = $conn->prepare("
        SELECT 
            rg.id,
            rg.group_name,
            rg.research_title,
            rg.status,
            
            -- Proposal Assessment Score (normalized to 100)
            AVG(pa.total_score) as proposal_score,
            COUNT(DISTINCT pa.panelist_id) as proposal_evaluators,
            
            -- Group Assessment Score (15 criteria × 5 points = 75 max, normalized to 100)
            AVG(
                (ga.criterion_1 + ga.criterion_2 + ga.criterion_3 + ga.criterion_4 + ga.criterion_5 + 
                 ga.criterion_6 + ga.criterion_7 + ga.criterion_8 + ga.criterion_9 + ga.criterion_10 + 
                 ga.criterion_11 + ga.criterion_12 + ga.criterion_13 + ga.criterion_14 + ga.criterion_15) / 75 * 100
            ) as group_score,
            COUNT(DISTINCT ga.panelist_id) as group_evaluators,
            
            -- Individual Assessment Score (already in percentage)
            AVG(ia.average_percentage) as individual_score,
            COUNT(DISTINCT ia.panelist_id) as individual_evaluators,
            
            -- Comprehensive Score (weighted average)
            (
                COALESCE(AVG(pa.total_score), 0) * 0.4 + 
                COALESCE(AVG(
                    (ga.criterion_1 + ga.criterion_2 + ga.criterion_3 + ga.criterion_4 + ga.criterion_5 + 
                     ga.criterion_6 + ga.criterion_7 + ga.criterion_8 + ga.criterion_9 + ga.criterion_10 + 
                     ga.criterion_11 + ga.criterion_12 + ga.criterion_13 + ga.criterion_14 + ga.criterion_15) / 75 * 100
                ), 0) * 0.35 + 
                COALESCE(AVG(ia.average_percentage), 0) * 0.25
            ) as comprehensive_score,
            
            -- Total evaluators across all assessment types
            (
                COUNT(DISTINCT pa.panelist_id) + 
                COUNT(DISTINCT ga.panelist_id) + 
                COUNT(DISTINCT ia.panelist_id)
            ) as total_evaluators
            
        FROM research_groups rg
        LEFT JOIN defense_schedules ds ON rg.id = ds.group_id
        LEFT JOIN proposal_assessments pa ON rg.id = pa.group_id
        LEFT JOIN group_assessments ga ON rg.id = ga.group_id
        LEFT JOIN individual_assessments ia ON rg.id = ia.group_id
        WHERE rg.department_id = ?
        GROUP BY rg.id
        HAVING comprehensive_score > 0
        ORDER BY comprehensive_score DESC, total_evaluators DESC
    ");
    $stmt->execute([$selected_dept]);
    $rankings = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Rankings - Research Repository System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <style>
        :root {
            --primary-blue: #0056b3;
            --light-blue: #3b82f6;
            --dark-blue: #1e3a8a;
            --navy-blue: #1e293b;
            --yellow: #fbbf24;
            --dark-yellow: #f59e0b;
            --light-yellow: #fef3c7;
            --white: #ffffff;
            --light-gray: #0056b3;
            --border-gray: #0056b3;
            --text-dark: rgb(0, 0, 0);
            --text-gray: #64748b;
            --accent-blue: #0ea5e9;
            --hover-blue: #0284c7;
            --success-color: #10b981;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --card-shadow: 0 8px 25px rgba(30, 64, 175, 0.1);
            --rank1-gradient: linear-gradient(135deg, var(--yellow) 0%, var(--dark-yellow) 100%);
            --rank2-gradient: linear-gradient(135deg, #e2e8f0 0%, #94a3b8 100%);
            --rank3-gradient: linear-gradient(135deg, #cd7f32 0%, #8b4513 100%);
        }
        
        body {
            background: var(--bg-gradient);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text-dark);
            padding: 20px;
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
            background: var(--white);
            border-radius: 8px;
            border: none;
            box-shadow: 0 4px 15px #0a2da3;
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--white);
            background: var(--primary-blue);
        }
        
        .main-content {
            max-width: 1400px;
            margin: 60px auto 0;
            padding: 20px;
        }
        
        .card {
            background: var(--white);
            border: none;
            border-radius: 15px;
            box-shadow: var(--card-shadow);
            color: var(--text-dark);
        }
        
        .top-bar {
            background: var(--white);
            padding: 2rem;
            border-radius: 15px;
            margin-bottom: 2rem;
            color: var(--text-dark);
            border: none;
            box-shadow: var(--card-shadow);
        }
        
        .top-bar h4 {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 1.75rem;
        }
        
        .btn-export {
            background: var(--primary-blue);
            color: var(--white);
            border: none;
            padding: 12px 24px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 2px 8px rgba(30, 64, 175, 0.15);
        }
        
        .btn-export:hover {
            background: var(--dark-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
        }
        
        .table {
            color: var(--text-dark);
        }
        
        .table thead th {
            background: var(--primary-blue);
            color: var(--white);
            font-weight: 600;
            border: none;
            padding: 1.5rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.9rem;
        }
        
        .table tbody tr {
            border-bottom: 1px solid var(--border-gray);
            transition: all 0.3s ease;
        }
        
        .table tbody tr:hover {
            background: var(--light-yellow);
            transform: scale(1.01);
        }
        
        .table td {
            padding: 1.5rem;
            color: var(--text-dark);
            background: var(--white);
            vertical-align: middle;
        }
        
        .rank-badge {
            width: 45px;
            height: 45px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.1rem;
            box-shadow: var(--card-shadow);
        }
        
        .rank-1 { background: var(--rank1-gradient); color: var(--text-dark); }
        .rank-2 { background: var(--rank2-gradient); color: var(--text-dark); }
        .rank-3 { background: var(--rank3-gradient); color: var(--white); }
        .rank-other { background: var(--primary-blue); color: var(--white); }
        
        .score-pill {
            background: var(--light-yellow);
            color: var(--text-dark);
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 600;
            border: 1px solid var(--border-gray);
        }
        
        .badge {
            padding: 0.7em 1.2em;
            border-radius: 20px;
            font-weight: 600;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            font-size: 0.75rem;
        }
        
        .bg-success {
            background: var(--success-color) !important;
            color: var(--white) !important;
        }
        
        .bg-primary {
            background: var(--primary-blue) !important;
            color: var(--white) !important;
        }
        
        .bg-warning {
            background: var(--warning-color) !important;
            color: var(--white) !important;
        }
        
        .bg-secondary {
            background: var(--text-gray) !important;
            color: var(--white) !important;
        }
        
        .action-buttons {
            display: flex;
            gap: 8px;
            justify-content: flex-start;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .btn-icon {
            width: 36px;
            height: 36px;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: var(--light-blue);
            color: var(--white);
            border: none;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(30, 64, 175, 0.15);
        }
        
        .btn-icon:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(30, 64, 175, 0.25);
        }
        
        .btn-icon i {
            font-size: 1.1rem;
            transition: all 0.3s ease;
        }
        
        .btn-icon:hover i {
            transform: scale(1.1);
        }
        
        .form-control, .form-select {
            border: 1px solid var(--border-gray);
            border-radius: 8px;
            padding: 12px 16px;
            background: var(--white);
            color: var(--text-dark);
            font-size: 1rem;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(30, 64, 175, 0.25);
            background: var(--white);
            color: var(--text-dark);
            outline: none;
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
            .action-buttons {
                gap: 6px;
            }
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
    </a>
    
    <div class="container main-content">
        <div class="top-bar d-flex flex-column flex-md-row justify-content-between align-items-md-center">
            <div>
                <h4 class="mb-0">Research Thesis of the Year Rankings</h4>
                <p class="mb-0 text-secondary">Comprehensive ranking based on proposal, group, and individual assessments</p>
                <small class="text-muted">Scoring: Proposal (40%) + Group Assessment (35%) + Individual Assessment (25%)</small>
            </div>
            <form method="get" class="d-flex align-items-center gap-2 mt-3 mt-md-0">
                <label for="dept" class="me-2 fw-bold" style="color: var(--text-dark);">Department:</label>
                <select name="dept" id="dept" class="form-select" style="width: 220px;" onchange="this.form.submit()">
                    <option value="">Select Department</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?php echo $dept['id']; ?>" <?php if ($selected_dept == $dept['id']) echo 'selected'; ?>>
                            <?php echo htmlspecialchars($dept['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <div class="d-flex gap-2 mt-3 mt-md-0">
                <button class="btn btn-export" onclick="exportToPDF()">
                    <i class="fas fa-file-pdf me-2"></i>Export PDF
                </button>
                <button class="btn btn-export" onclick="exportToExcel()">
                    <i class="fas fa-file-excel me-2"></i>Export Excel
                </button>
            </div>
        </div>
        
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <?php if ($selected_dept): ?>
                        <table class="table table-hover" id="rankingTable">
                            <thead>
                                <tr>
                                    <th>Rank</th>
                                    <th>Group Name</th>
                                    <th>Research Title</th>
                                    
                                    <th>Proposal Score</th>
                                    <th>Group Score</th>
                                    <th>Total Evaluators</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $rank = 1;
                                foreach ($rankings as $row):
                                    $rankClass = $rank <= 3 ? "rank-{$rank}" : "rank-other";
                                    $statusClass = match(strtolower($row['status'] ?? '')) {
                                        'completed' => 'success',
                                        'ongoing' => 'primary',
                                        'pending' => 'warning',
                                        default => 'secondary'
                                    };
                                ?>
                                <tr>
                                    <td>
                                        <div class="rank-badge <?php echo $rankClass; ?>">
                                            <?php echo $rank; ?>
                                            <?php if ($rank == 1): ?>
                                                <i class="fas fa-trophy ms-1" style="font-size: 0.8rem;"></i>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['group_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['research_title']); ?></td>
                                    <td>
                                        <span class="score-pill" style="background: linear-gradient(135deg, #fbbf24, #f59e0b); color: #000; font-weight: 700;">
                                            <?php echo number_format($row['comprehensive_score'], 2); ?>%
                                        </span>
                                    </td>
                                    
                                    </td>
                                    <td>
                                        <span class="badge bg-success">
                                            <?php echo isset($row['group_score']) ? number_format($row['group_score'], 1) . '%' : 'N/A'; ?>
                                        </span>
                                    </td>
                                    
                                    </td>
                                    <td>
                                        <span class="badge bg-primary">
                                            <?php echo $row['total_evaluators'] ?? 0; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $statusClass; ?>">
                                            <?php echo ucfirst($row['status'] ?? 'N/A'); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <button class="btn btn-icon" onclick="viewDetails(<?php echo $row['id']; ?>)" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button class="btn btn-icon" onclick="downloadReport(<?php echo $row['id']; ?>)" title="Download Report">
                                                <i class="fas fa-download"></i>
                                            </button>
                                            <button class="btn btn-icon" onclick="shareResearch(<?php echo $row['id']; ?>)" title="Share Research">
                                                <i class="fas fa-share-alt"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php 
                                    $rank++;
                                endforeach; 
                                ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                            <h5 class="text-muted">Select a department to view rankings</h5>
                            <p class="text-muted">Choose a department from the dropdown above to see research rankings and performance metrics.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    
    <script>
        // Initialize DataTable
        $(document).ready(function() {
            $('#rankingTable').DataTable({
                "pageLength": 25,
                "order": [[ 0, "asc" ]],
                "columnDefs": [
                    { "orderable": false, "targets": [6] }
                ]
            });
        });

        function viewDetails(groupId) {
            window.location.href = `view_group.php?id=${groupId}`;
        }

        function downloadReport(groupId) {
            // Implementation for downloading report
            alert('Download report functionality for group ID: ' + groupId);
        }

        function shareResearch(groupId) {
            // Implementation for sharing research
            alert('Share research functionality for group ID: ' + groupId);
        }

        function exportToPDF() {
            // Implementation for PDF export
            alert('PDF export functionality');
        }

        function exportToExcel() {
            // Implementation for Excel export
            alert('Excel export functionality');
        }
    </script>
</body>
</html>