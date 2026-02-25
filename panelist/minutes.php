<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get defense minutes
$stmt = $conn->prepare("
    SELECT m.id, ds.defense_date, m.start_time, m.end_time, m.venue,
           m.notes, m.recommendations, m.status,
           rg.group_name, rg.research_title, ds.defense_type,
           GROUP_CONCAT(DISTINCT CONCAT(u.first_name, ' ', u.last_name)) as panel_members
    FROM minutes m
    INNER JOIN defense_schedules ds ON m.defense_id = ds.id
    INNER JOIN research_groups rg ON ds.group_id = rg.id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    LEFT JOIN users u ON pa.panelist_id = u.id
    WHERE pa.panelist_id = ?
    GROUP BY m.id
    ORDER BY ds.defense_date DESC
");
$stmt->execute([$_SESSION['user_id']]);
$minutes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defense Minutes - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow: #e5e7eb;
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
            padding: 20px;
        }

        .back-button {
    position: fixed;
    top: 20px;
    left: 20px;
    color: var(--primary-blue);
    text-decoration: none;
    font-size: 1.1rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.3s ease;
    padding: 12px 24px;
    background: var(--pure-white);
    border-radius: 8px;
    border: none;
    box-shadow: 0 4px 15px rgba(10, 45, 163, 0.2);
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
    transform: translateX(-2px);
}

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        .header-section {
            background: var(--gradient-primary);
            padding: 3rem;
            border-radius: 25px;
            margin-bottom: 2rem;
            margin-top: 70px;
            box-shadow: var(--shadow-large);
            position: relative;
            overflow: hidden;
        }

        .header-section::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: var(--gradient-yellow);
            border-radius: 50%;
            opacity: 0.1;
            transform: translate(50%, -50%);
        }

        .header-section::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-yellow);
        }

        .header-title {
            color: var(--pure-white);
            font-size: 3rem;
            font-weight: 700;
            margin-bottom: 1rem;
            position: relative;
        }

        .header-title i {
            color: var(--accent-yellow);
            margin-right: 1rem;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--pure-white);
            border-radius: 20px;
            padding: 2rem;
            border: 2px solid var(--light-blue);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-medium);
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-primary);
        }

        .stat-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: var(--shadow-large);
            border-color: var(--primary-blue);
        }

        .stat-icon {
            background: var(--gradient-primary);
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            color: var(--pure-white);
            margin-right: 1.5rem;
            box-shadow: var(--shadow-medium);
        }

        .stat-card h6 {
            color: var(--text-light);
            font-weight: 600;
            font-size: 0.875rem;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            margin-bottom: 0.5rem;
        }

        .stat-card h3 {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 2.5rem;
            margin: 0;
        }

        .filter-section {
            background: var(--pure-white);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            border: 2px solid var(--light-blue);
            box-shadow: var(--shadow-medium);
        }

        .search-box {
            position: relative;
        }

        .search-box .form-control {
            padding-left: 3.5rem;
            border: 2px solid var(--light-blue);
            border-radius: 15px;
            background: var(--pure-white);
            height: 50px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .search-box .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .search-icon {
            position: absolute;
            left: 1.25rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--primary-blue);
            font-size: 1.25rem;
        }

        .form-select {
            border: 2px solid var(--light-blue);
            border-radius: 15px;
            height: 50px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .minutes-card {
            background: var(--pure-white);
            border-radius: 25px;
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-medium);
            border: 2px solid var(--light-blue);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .minutes-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 6px;
            height: 100%;
            background: var(--gradient-primary);
        }

        .minutes-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-large);
            border-color: var(--primary-blue);
        }

        .minutes-header {
            border-bottom: 2px solid var(--light-blue);
            padding-bottom: 2rem;
            margin-bottom: 2rem;
            position: relative;
        }

        .minutes-header h3 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 0.75rem;
        }

        .minutes-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }

        .meta-item {
            padding: 1.5rem;
            background: var(--gradient-light);
            border-radius: 15px;
            border: 2px solid var(--light-blue);
            transition: all 0.3s ease;
        }

        .meta-item:hover {
            border-color: var(--primary-blue);
            transform: translateY(-2px);
        }

        .meta-item small {
            color: var(--text-light);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .meta-item span {
            color: var(--text-dark);
            font-weight: 500;
            display: flex;
            align-items: center;
            margin-top: 0.5rem;
        }

        .meta-item i {
            color: var(--primary-blue);
            margin-right: 0.5rem;
        }

        .btn-action {
            background: var(--gradient-primary);
            color: var(--pure-white);
            border: none;
            padding: 0.875rem 2rem;
            border-radius: 15px;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: var(--shadow-medium);
            text-decoration: none;
        }

        .btn-action:hover {
            background: var(--gradient-yellow);
            color: var(--text-dark);
            transform: translateY(-3px);
            box-shadow: var(--shadow-large);
        }

        .status-badge {
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 2px solid;
        }
        
        .status-draft {
            background: var(--light-yellow);
            color: #d97706;
            border-color: var(--accent-yellow);
        }
        
        .status-final {
            background: #dcfce7;
            color: #16a34a;
            border-color: #22c55e;
        }
        
        .defense-badge {
            background: var(--light-blue);
            color: var(--primary-blue);
            border-color: var(--primary-blue);
        }

        .dropdown-menu {
            border: 2px solid var(--light-blue);
            border-radius: 15px;
            box-shadow: var(--shadow-large);
            padding: 1rem;
        }

        .dropdown-item {
            border-radius: 10px;
            padding: 0.75rem 1rem;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
        }

        .dropdown-item:hover {
            background: var(--light-blue);
            color: var(--primary-blue);
        }

        .dropdown-item.text-danger:hover {
            background: #fee2e2;
            color: #dc2626;
        }

        .minutes-content h5 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
        }

        .minutes-content h5 i {
            color: var(--accent-yellow);
            margin-right: 0.75rem;
        }

        .bg-light {
            background: var(--gradient-light) !important;
            border: 2px solid var(--light-blue);
            border-radius: 15px;
            padding: 1.5rem;
        }

        .recommendations-content .bg-primary {
            background: var(--gradient-primary) !important;
            width: 40px;
            height: 40px;
            font-weight: 700;
        }

        .recommendations-content .flex-grow-1 {
            background: var(--gradient-light) !important;
            border: 2px solid var(--light-blue);
            border-radius: 15px;
            padding: 1.5rem;
        }

        @media (max-width: 768px) {
            .header-section {
                padding: 2rem;
            }

            .header-title {
                font-size: 2rem;
            }

            .minutes-card {
                padding: 1.5rem;
            }

            .minutes-meta {
                grid-template-columns: 1fr;
            }

            .btn-action {
                width: 100%;
                justify-content: center;
                margin-bottom: 0.75rem;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }

            .stat-card {
                padding: 1.5rem;
            }

            .stat-icon {
                width: 60px;
                height: 60px;
                font-size: 1.5rem;
            }
        }

        @media (max-width: 576px) {
            .container {
                padding: 10px;
            }

            .header-section {
                padding: 1.5rem;
            }

            .filter-section {
                padding: 1.5rem;
            }

            .minutes-card {
                padding: 1.25rem;
            }

                    .btn-back {
                        background: var(--pure-white);
                        color: var(--primary-blue);
                        border: 2px solid var(--primary-blue);
                        padding: 0.75rem 1.5rem;
                        border-radius: 25px;
                        transition: all 0.3s ease;
                        display: inline-flex;
                        align-items: center;
                        gap: 0.5rem;
                        font-weight: 500;
                        text-decoration: none;
                        box-shadow: none;
                        font-size: 0.95rem;
                    }

                    .btn-back:hover {
                        background: var(--light-blue);
                        color: var(--primary-blue);
                        transform: none;
                        box-shadow: none;
                        border-color: var(--primary-blue);
                    }

                    .btn-back i {
                        font-size: 0.875rem;
                    }

        }
    
    </style>
</head>
<body>
<div class="container">
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i>
        <span>Back to Dashboard</span>
    </a>
    
    <!-- Header Section -->
    <div class="header-section">
        <div class="d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h1 class="header-title"><i class="fas fa-file-alt"></i>Defense Minutes</h1>
                <p class="text-white mb-0 fs-5">Review and manage all defense session minutes</p>
            </div>
            <div class="mt-3 mt-md-0">
                <a href="add_minutes.php" class="btn-action">
                    <i class="fas fa-plus"></i>Add Minutes
                </a>
            </div>
        </div>
    </div>

    <!-- Stats Section -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="d-flex align-items-center">
                <div class="stat-icon">
                    <i class="fas fa-file-alt"></i>
                </div>
                <div>
                    <h6>Total Minutes</h6>
                    <h3><?php echo count($minutes); ?></h3>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="d-flex align-items-center">
                <div class="stat-icon">
                    <i class="fas fa-clock"></i>
                </div>
                <div>
                    <h6>Draft Minutes</h6>
                    <h3><?php echo array_reduce($minutes, function($carry, $item) {
                        return $carry + ($item['status'] === 'draft' ? 1 : 0);
                    }, 0); ?></h3>
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="d-flex align-items-center">
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div>
                    <h6>Finalized Minutes</h6>
                    <h3><?php echo array_reduce($minutes, function($carry, $item) {
                        return $carry + ($item['status'] === 'final' ? 1 : 0);
                    }, 0); ?></h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="search-box">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" class="form-control" id="searchMinutes" placeholder="Search minutes...">
                </div>
            </div>
            <div class="col-md-3">
                <select class="form-select" id="filterDefenseType">
                    <option value="">All Defense Types</option>
                    <option value="proposal">Proposal</option>
                    <option value="final">Final</option>
                </select>
            </div>
            <div class="col-md-3">
                <select class="form-select" id="filterStatus">
                    <option value="">All Status</option>
                    <option value="draft">Draft</option>
                    <option value="final">Final</option>
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn-action w-100" id="resetFilters">
                    <i class="fas fa-undo"></i> Reset
                </button>
            </div>
        </div>
    </div>

    <!-- Minutes Cards -->
    <?php if (!empty($minutes)): ?>
        <?php foreach ($minutes as $minute): ?>
        <div class="minutes-card">
            <div class="minutes-header">
                <div class="d-flex justify-content-between align-items-start flex-wrap">
                    <div>
                        <h3 class="h4 mb-1"><?php echo htmlspecialchars($minute['group_name'] ?? ''); ?></h3>
                        <p class="text-muted mb-2 fs-5"><?php echo htmlspecialchars($minute['research_title'] ?? ''); ?></p>
                        <div class="d-flex gap-2 align-items-center mt-2 flex-wrap">
                            <span class="defense-badge status-badge"><?php echo htmlspecialchars($minute['defense_type'] ?? ''); ?></span>
                            <span class="status-badge <?php echo $minute['status'] === 'final' ? 'status-final' : 'status-draft'; ?>">
                                <?php if ($minute['status'] === 'final'): ?>
                                    <i class="fas fa-check me-2"></i>
                                <?php else: ?>
                                    <i class="fas fa-edit me-2"></i>
                                <?php endif; ?>
                                <?php echo ucfirst($minute['status']); ?>
                            </span>
                        </div>
                    </div>
                    <div class="dropdown mt-2 mt-md-0">
                        <button class="btn-action" data-bs-toggle="dropdown">
                            <i class="fas fa-ellipsis-h"></i> Actions
                        </button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="edit_minutes.php?id=<?php echo $minute['id']; ?>"><i class="fas fa-edit me-2"></i>Edit</a></li>
                            <li><a class="dropdown-item" href="download_minutes.php?id=<?php echo $minute['id']; ?>"><i class="fas fa-download me-2"></i>Download</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="#" onclick="deleteMinutes(<?php echo $minute['id']; ?>)"><i class="fas fa-trash me-2"></i>Delete</a></li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="minutes-content">
                <div class="minutes-meta mb-4">
                    <div class="meta-item">
                        <small class="d-block">Date & Time</small>
                        <span><i class="far fa-calendar"></i><?php echo date('F j, Y', strtotime($minute['defense_date'])); ?></span>
                        <span class="d-block mt-1"><i class="far fa-clock"></i><?php echo date('g:i A', strtotime($minute['start_time'])); ?> - <?php echo date('g:i A', strtotime($minute['end_time'])); ?></span>
                    </div>
                    <div class="meta-item">
                        <small class="d-block">Venue</small>
                        <span><i class="fas fa-location-dot"></i><?php echo htmlspecialchars($minute['venue'] ?? ''); ?></span>
                    </div>
                    <div class="meta-item">
                        <small class="d-block">Panel Members</small>
                        <span><i class="fas fa-users"></i><?php echo htmlspecialchars($minute['panel_members'] ?? ''); ?></span>
                    </div>
                </div>

                <h5><i class="fas fa-sticky-note"></i>Notes</h5>
                <div class="bg-light mb-4">
                    <?php echo nl2br(htmlspecialchars($minute['notes'] ?? '')); ?>
                </div>

                <h5><i class="fas fa-tasks"></i>Recommendations</h5>
                <div class="recommendations-content">
                    <?php 
                    $recommendations = explode("\n", $minute['recommendations']);
                    foreach ($recommendations as $index => $rec): 
                        if (trim($rec)): ?>
                        <div class="d-flex align-items-start gap-3 mb-3">
                            <div class="bg-primary text-white rounded-circle p-2 d-flex align-items-center justify-content-center flex-shrink-0">
                                <?php echo $index + 1; ?>
                            </div>
                            <div class="flex-grow-1">
                                <?php echo htmlspecialchars(trim($rec) ?? ''); ?>
                            </div>
                        </div>
                    <?php 
                        endif;
                    endforeach; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="minutes-card text-center py-5">
            <i class="fas fa-file-alt fa-4x mb-3" style="color: var(--accent-yellow);"></i>
            <h3 class="mb-3" style="color: var(--primary-blue);">No Defense Minutes Available</h3>
            <p class="text-muted fs-5">You haven't created any defense minutes yet. Start by adding your first minutes.</p>
            <a href="add_minutes.php" class="btn-action mt-3">
                <i class="fas fa-plus"></i>Add Minutes
            </a>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Search functionality
    const searchInput = document.getElementById('searchMinutes');
    const filterDefenseType = document.getElementById('filterDefenseType');
    const filterStatus = document.getElementById('filterStatus');
    const resetButton = document.getElementById('resetFilters');

    function filterMinutes() {
        const searchTerm = searchInput.value.toLowerCase();
        const defenseType = filterDefenseType.value.toLowerCase();
        const status = filterStatus.value.toLowerCase();
        
        document.querySelectorAll('.minutes-card').forEach(card => {
            if (card.classList.contains('text-center')) return; // Skip empty state card
            
            const text = card.textContent.toLowerCase();
            const cardDefenseType = card.querySelector('.defense-badge').textContent.toLowerCase();
            const cardStatus = card.querySelector('.status-badge:not(.defense-badge)').textContent.toLowerCase();
            
            let showCard = true;
            
            if (searchTerm && !text.includes(searchTerm)) showCard = false;
            if (defenseType && cardDefenseType !== defenseType) showCard = false;
            if (status && cardStatus !== status) showCard = false;
            
            card.style.display = showCard ? '' : 'none';
        });
    }

    searchInput.addEventListener('input', filterMinutes);
    filterDefenseType.addEventListener('change', filterMinutes);
    filterStatus.addEventListener('change', filterMinutes);

    resetButton.addEventListener('click', function() {
        searchInput.value = '';
        filterDefenseType.value = '';
        filterStatus.value = '';
        document.querySelectorAll('.minutes-card').forEach(card => {
            card.style.display = '';
        });
    });

    // Delete confirmation
    window.deleteMinutes = function(id) {
        if (confirm('Are you sure you want to delete these minutes? This action cannot be undone.')) {
            window.location.href = `delete_minutes.php?id=${id}`;
        }
    };
});
</script>
</body>
</html>