<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Fetch research groups and their progress
$stmt = $conn->prepare("
    SELECT 
        rg.id,
        rg.group_name,
        rg.research_title,
        rg.created_at,
        COUNT(CASE WHEN d.document_type = 'PROPOSAL' AND d.status = 'approved' THEN 1 END) as proposal_approved,
        COUNT(CASE WHEN d.document_type = 'FINAL ORAL DEFENSE' AND d.status = 'approved' THEN 1 END) as defense_approved,
        MAX(d.submission_date) as last_submission
    FROM research_groups rg
    LEFT JOIN documents d ON rg.id = d.group_id
    WHERE rg.status != 'deleted' OR rg.status IS NULL
    GROUP BY rg.id, rg.group_name, rg.research_title, rg.created_at
    ORDER BY rg.created_at DESC
");
$stmt->execute();
$groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Timeline Management - Gantt Chart</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/frappe-gantt@0.6.1/dist/frappe-gantt.min.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/frappe-gantt@0.6.1/dist/frappe-gantt.css">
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
        }

        body {
            background: linear-gradient(135deg, var(--light-gray) 0%, #e0e7ff 100%);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100vh;
        }

        .header {
            background: var(--white);
            padding: 2rem;
            border-radius: 16px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 2rem;
            border-left: 6px solid var(--gold);
        }

        .header h1 {
            color: var(--primary-blue);
            margin: 0;
            font-weight: 700;
            font-size: 2.5rem;
        }

        .header p {
            color: var(--text-gray);
            margin: 0.5rem 0 0 0;
            font-size: 1.1rem;
        }

        .controls-panel {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            margin-bottom: 2rem;
        }

        .gantt-container {
            background: var(--white);
            padding: 2rem;
            border-radius: 16px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 2rem;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            border-left: 4px solid var(--primary-blue);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .stat-card.proposal {
            border-left-color: var(--success);
        }

        .stat-card.research {
            border-left-color: var(--warning);
        }

        .stat-card.defense {
            border-left-color: var(--danger);
        }

        .stat-number {
            font-size: 2.5rem;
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

        .btn-modern {
            background: var(--primary-blue);
            border: none;
            border-radius: 8px;
            padding: 0.75rem 1.5rem;
            color: var(--white);
            font-weight: 500;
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

        .btn-secondary {
            background: var(--text-gray);
        }

        .btn-secondary:hover {
            background: var(--text-dark);
        }

        .legend {
            display: flex;
            gap: 2rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            color: var(--text-gray);
        }

        .legend-color {
            width: 16px;
            height: 16px;
            border-radius: 4px;
        }

        .legend-color.proposal { background: var(--success); }
        .legend-color.research { background: var(--warning); }
        .legend-color.defense { background: var(--danger); }

        /* Custom Gantt Chart Styling */
        .gantt .bar {
            border-radius: 6px;
        }

        .gantt .bar-progress {
            border-radius: 6px;
        }

        .gantt .grid-header {
            background: var(--light-gray);
            border-bottom: 2px solid var(--border-gray);
        }

        .gantt .grid-row {
            border-bottom: 1px solid var(--border-gray);
        }

        .gantt .grid-row:hover {
            background: rgba(59, 130, 246, 0.05);
        }

        .phase-indicator {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .phase-proposal {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }

        .phase-research {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }

        .phase-defense {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
        }
    </style>
</head>
<body>
    <div class="container-fluid p-4">
        <!-- Header -->
        <div class="header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-chart-gantt me-3"></i>Research Timeline Management</h1>
                    <p>Track and manage research project phases across all groups</p>
                </div>
                <div class="d-flex gap-3">
                    <a href="dashboard.php" class="btn-modern btn-secondary">
                        <i class="fas fa-arrow-left"></i>
                        Back to Dashboard
                    </a>
                    <button class="btn-modern" onclick="refreshData()">
                        <i class="fas fa-sync-alt"></i>
                        Refresh Data
                    </button>
                </div>
            </div>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card proposal">
                <h3 class="stat-number" id="proposalCount">0</h3>
                <p class="stat-label">Proposal Phase</p>
            </div>
            <div class="stat-card research">
                <h3 class="stat-number" id="researchCount">0</h3>
                <p class="stat-label">Research Phase</p>
            </div>
            <div class="stat-card defense">
                <h3 class="stat-number" id="defenseCount">0</h3>
                <p class="stat-label">Defense Phase</p>
            </div>
            <div class="stat-card">
                <h3 class="stat-number" id="totalGroups"><?php echo count($groups); ?></h3>
                <p class="stat-label">Total Groups</p>
            </div>
        </div>

        <!-- Controls -->
        <div class="controls-panel">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="legend">
                    <div class="legend-item">
                        <div class="legend-color proposal"></div>
                        <span>Proposal Phase</span>
                    </div>
                    <div class="legend-item">
                        <div class="legend-color research"></div>
                        <span>Research Phase</span>
                    </div>
                    <div class="legend-item">
                        <div class="legend-color defense"></div>
                        <span>Defense Phase</span>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <select class="form-select" id="viewMode" onchange="changeView()">
                        <option value="Month">Monthly View</option>
                        <option value="Week">Weekly View</option>
                        <option value="Day">Daily View</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Gantt Chart -->
        <div class="gantt-container">
            <h3 class="mb-4"><i class="fas fa-timeline me-2"></i>Project Timeline</h3>
            <div id="gantt"></div>
        </div>
    </div>

    <script>
        // Generate tasks from PHP data
        const groups = <?php echo json_encode($groups); ?>;
        
        function generateTasks() {
            const tasks = [];
            const currentDate = new Date();
            
            groups.forEach((group, index) => {
                const startDate = new Date(group.created_at);
                const proposalEnd = new Date(startDate);
                proposalEnd.setMonth(proposalEnd.getMonth() + 3);
                
                const researchEnd = new Date(proposalEnd);
                researchEnd.setMonth(researchEnd.getMonth() + 6);
                
                const defenseEnd = new Date(researchEnd);
                defenseEnd.setMonth(defenseEnd.getMonth() + 3);
                
                // Determine current phase and progress
                let currentPhase = 'proposal';
                let progress = 0;
                
                if (group.proposal_approved > 0) {
                    currentPhase = 'research';
                    progress = 33;
                }
                
                if (group.defense_approved > 0) {
                    currentPhase = 'defense';
                    progress = 100;
                } else if (currentDate > proposalEnd) {
                    progress = Math.min(66, progress + 33);
                }
                
                // Add proposal phase
                tasks.push({
                    id: `proposal_${group.id}`,
                    name: `${group.group_name} - Proposal`,
                    start: startDate.toISOString().split('T')[0],
                    end: proposalEnd.toISOString().split('T')[0],
                    progress: group.proposal_approved > 0 ? 100 : (currentPhase === 'proposal' ? 50 : 0),
                    custom_class: 'proposal'
                });
                
                // Add research phase
                tasks.push({
                    id: `research_${group.id}`,
                    name: `${group.group_name} - Research`,
                    start: proposalEnd.toISOString().split('T')[0],
                    end: researchEnd.toISOString().split('T')[0],
                    progress: currentPhase === 'research' ? 50 : (currentPhase === 'defense' ? 100 : 0),
                    custom_class: 'research',
                    dependencies: `proposal_${group.id}`
                });
                
                // Add defense phase
                tasks.push({
                    id: `defense_${group.id}`,
                    name: `${group.group_name} - Defense`,
                    start: researchEnd.toISOString().split('T')[0],
                    end: defenseEnd.toISOString().split('T')[0],
                    progress: group.defense_approved > 0 ? 100 : 0,
                    custom_class: 'defense',
                    dependencies: `research_${group.id}`
                });
            });
            
            return tasks;
        }
        
        function updateStatistics() {
            let proposalCount = 0;
            let researchCount = 0;
            let defenseCount = 0;
            
            groups.forEach(group => {
                if (group.defense_approved > 0) {
                    defenseCount++;
                } else if (group.proposal_approved > 0) {
                    researchCount++;
                } else {
                    proposalCount++;
                }
            });
            
            document.getElementById('proposalCount').textContent = proposalCount;
            document.getElementById('researchCount').textContent = researchCount;
            document.getElementById('defenseCount').textContent = defenseCount;
        }
        
        function initializeGantt() {
            const tasks = generateTasks();
            
            const gantt = new Gantt("#gantt", tasks, {
                view_mode: 'Month',
                date_format: 'YYYY-MM-DD',
                custom_popup_html: function(task) {
                    const group = groups.find(g => task.name.includes(g.group_name));
                    return `
                        <div class="details-container">
                            <h5>${task.name}</h5>
                            <p><strong>Duration:</strong> ${task.start} to ${task.end}</p>
                            <p><strong>Progress:</strong> ${task.progress}%</p>
                            ${group ? `<p><strong>Research Title:</strong> ${group.research_title || 'Not set'}</p>` : ''}
                        </div>
                    `;
                },
                on_click: function(task) {
                    console.log('Task clicked:', task);
                },
                on_date_change: function(task, start, end) {
                    console.log('Date changed:', task, start, end);
                },
                on_progress_change: function(task, progress) {
                    console.log('Progress changed:', task, progress);
                }
            });
            
            window.ganttChart = gantt;
        }
        
        function changeView() {
            const viewMode = document.getElementById('viewMode').value;
            if (window.ganttChart) {
                window.ganttChart.change_view_mode(viewMode);
            }
        }
        
        function refreshData() {
            location.reload();
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateStatistics();
            initializeGantt();
        });
    </script>
</body>
</html>