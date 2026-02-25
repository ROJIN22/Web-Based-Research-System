<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'advisor') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get filter parameters
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$selected_department = isset($_GET['department']) ? $_GET['department'] : '';

// Fetch departments for dropdown
$dept_stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Enhanced query with search and department filters
$query = "
    SELECT rg.*, 
           COUNT(DISTINCT gm.user_id) as member_count,
           d.name as department_name,
           u.full_name as advisor_name,
           COUNT(DISTINCT ci.id) as total_checklist_items,
           COUNT(DISTINCT CASE WHEN ci.completed_at IS NOT NULL THEN ci.id END) as completed_items
    FROM research_groups rg
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN departments d ON rg.department_id = d.id
    LEFT JOIN users u ON rg.advisor_id = u.id
    LEFT JOIN checklist_items ci ON rg.id = ci.group_id
    WHERE rg.advisor_id = ? AND rg.status = 'active'
";

$params = [$_SESSION['user_id']];

// Add search filter
if ($search_query) {
    $query .= " AND (rg.group_name LIKE ? OR rg.research_title LIKE ? OR d.name LIKE ?)";
    $search_param = "%$search_query%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

// Add department filter
if ($selected_department) {
    $query .= " AND rg.department_id = ?";
    $params[] = $selected_department;
}

$query .= "
    GROUP BY rg.id
    ORDER BY rg.group_name
";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$assigned_groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get group members for each group
$group_members = [];
foreach ($assigned_groups as $group) {
    $stmt = $conn->prepare("
        SELECT u.full_name, u.student_id, gm.role
        FROM group_members gm
        JOIN users u ON gm.user_id = u.id
        WHERE gm.group_id = ?
        ORDER BY gm.role DESC, u.full_name
    ");
    $stmt->execute([$group['id']]);
    $group_members[$group['id']] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assigned Groups - Advisor Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #0056b3;
            --secondary-blue: #007bff;
            --primary-yellow: #ffc107;
            --light-yellow:rgb(255, 255, 255);
            --white: #ffffff;
            --light-gray: #f8f9fa;
            --border-gray: #e9ecef;
            --text-dark: #212529;
            --text-muted: #6c757d;
            --shadow-sm: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            --shadow-md: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            --shadow-lg: 0 1rem 3rem rgba(0, 0, 0, 0.175);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--light-gray);
            color: var(--text-dark);
            line-height: 1.6;
        }

        /* Back to Dashboard Button */
        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1000;
            background: var(--primary-blue);
            color: var(--white);
            padding: 12px 20px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            box-shadow: var(--shadow-md);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-button:hover {
            background: var(--secondary-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .back-button i {
            font-size: 1rem;
        }

        /* Main Content */
        .main-content {
            padding: 100px 2rem 2rem;
            max-width: 1200px;
            margin: 0 auto;
        }

        .page-header {
            background: var(--white);
            padding: 2rem;
            border-radius: 20px;
            box-shadow: var(--shadow-md);
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
            animation: slideInDown 0.6s ease-out;
        }

        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: var(--primary-yellow);
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
            position: relative;
            z-index: 2;
        }

        .page-subtitle {
            color: var(--text-muted);
            font-size: 1.1rem;
            position: relative;
            z-index: 2;
        }

        /* Filters Section */
        .filters-container {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 16px;
            box-shadow: var(--shadow-md);
            margin-bottom: 2rem;
        }

        .filters-row {
            display: grid;
            grid-template-columns: 2fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
        }

        .search-wrapper {
            position: relative;
        }

        .search-input {
            width: 100%;
            padding: 0.75rem 1rem 0.75rem 2.5rem;
            border: 2px solid var(--border-gray);
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 86, 179, 0.25);
        }

        .search-icon {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
        }

        .department-select {
            padding: 0.75rem 1rem;
            border: 2px solid var(--border-gray);
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: var(--white);
        }

        .department-select:focus {
            outline: none;
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 86, 179, 0.25);
        }

        .filter-buttons {
            display: flex;
            gap: 0.5rem;
        }

        .btn-filter {
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary {
            background: var(--primary-blue);
            color: var(--white);
        }

        .btn-primary:hover {
            background: var(--secondary-blue);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .btn-clear {
            background: var(--border-gray);
            color: var(--text-dark);
        }

        .btn-clear:hover {
            background: #dee2e6;
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        /* Results Summary */
        .results-summary {
            background: var(--light-gray);
            padding: 1rem 1.5rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--primary-blue);
        }

        .results-summary h6 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .results-summary p {
            margin: 0;
            color: var(--text-muted);
        }

        /* Group Cards */
        .groups-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .group-card {
            background: var(--white);
            border-radius: 20px;
            box-shadow: var(--shadow-md);
            overflow: hidden;
            transition: all 0.3s ease;
            animation: fadeInUp 0.6s ease-out;
            animation-fill-mode: both;
            position: relative;
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        .group-card:nth-child(1) { animation-delay: 0.1s; }
        .group-card:nth-child(2) { animation-delay: 0.2s; }
        .group-card:nth-child(3) { animation-delay: 0.3s; }
        .group-card:nth-child(4) { animation-delay: 0.4s; }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .group-card:hover {
            transform: translateY(-10px);
            box-shadow: var(--shadow-lg);
        }

        .group-card-header {
            background: var(--primary-blue);
            color: var(--white);
            padding: 1.5rem;
            position: relative;
            overflow: hidden;
        }

        .group-card-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            transform: translate(30%, -30%);
        }

        .group-name {
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            position: relative;
            z-index: 2;
        }

        .research-title {
            font-size: 0.9rem;
            opacity: 0.9;
            position: relative;
            z-index: 2;
            line-height: 1.4;
        }

        .department-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: rgba(255, 255, 255, 0.2);
            color: var(--white);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
            z-index: 3;
        }

        .group-card-body {
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            height: 100%;
            
        }

        .group-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);  
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .stat-item {
            text-align: center;
            padding: 1rem;
            background: var(--light-gray);
            border-radius: 12px;
            transition: all 0.3s ease;
        }

        .stat-item:hover {
            background: var(--light-yellow);
            transform: scale(1.05);
        }

        .stat-number {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.25rem;
        }

        .stat-label {
            font-size: 0.8rem;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .progress-container {
            margin-bottom: 1.5rem;
        }

        .progress-label {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            font-size: 0.9rem;
            font-weight: 500;
        }

        .progress {
            height: 8px;
            border-radius: 10px;
            background: var(--border-gray);
            overflow: hidden;
        }

        .progress-bar {
            background: var(--primary-yellow);
            transition: width 0.6s ease;
            border-radius: 10px;
        }

        .members-list {
            margin-bottom: 1.5rem;
            flex-grow: 1;
        }

        .members-title {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
        }

        .members-title i {
            margin-right: 0.5rem;
            color: var(--primary-blue);
        }

        .member-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem 0;
            border-bottom: 1px solid var(--border-gray);
        }

        .member-item:last-child {
            border-bottom: none;
        }

        .member-name {
            font-weight: 500;
            color: var(--text-dark);
        }

        .member-role {
            font-size: 0.8rem;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            text-transform: uppercase;
            font-weight: 500;
        }

        .role-leader {
            background: var(--primary-yellow);
            color: var(--text-dark);
        }

        .role-member {
            background: var(--light-gray);
            color: var(--text-muted);
        }

        .group-actions {
            display: flex;
            gap: 0.75rem;
            margin-top: auto;
            padding-top: 1rem;
            border-top: 1px solid var(--border-gray);
        }

        .btn-custom {
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
        }

        .btn-primary-custom {
            background: var(--primary-blue);
            color: var(--white);
            flex: 1;
        }

        .btn-primary-custom:hover {
            background: var(--secondary-blue);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 86, 179, 0.4);
            color: var(--white);
        }

        .btn-yellow-custom {
            background: var(--primary-yellow);
            color: var(--text-dark);
            flex: 1;
        }

        .btn-yellow-custom:hover {
            background: #e0a800;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 193, 7, 0.4);
            color: var(--text-dark);
        }

        .btn-custom i {
            margin-right: 0.5rem;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--text-muted);
            background: var(--white);
            border-radius: 20px;
            box-shadow: var(--shadow-md);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: var(--border-gray);
        }

        .empty-state h3 {
            margin-bottom: 1rem;
            color: var(--text-dark);
        }

        /* No Results State */
        .no-results {
            text-align: center;
            padding: 3rem 2rem;
            color: var(--text-muted);
            background: var(--white);
            border-radius: 20px;
            box-shadow: var(--shadow-md);
        }

        .no-results i {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: var(--border-gray);
        }

        .no-results h3 {
            margin-bottom: 1rem;
            color: var(--text-dark);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .main-content {
                padding: 80px 1rem 1rem;
            }

            .page-title {
                font-size: 2rem;
            }

            .groups-container {
                grid-template-columns: 1fr;
            }

            .group-actions {
                flex-direction: column;
            }

            .back-button {
                top: 10px;
                left: 10px;
                padding: 10px 16px;
                font-size: 0.9rem;
            }

            .filters-row {
                grid-template-columns: 1fr;
                gap: 1rem;
            }

            .filter-buttons {
                justify-content: stretch;
            }

            .btn-filter {
                flex: 1;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <!-- Back to Dashboard Button -->
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i>
        BACK TO DASHBOARD
    </a>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-users me-3"></i>
                Assigned Research Groups
            </h1>
            <p class="page-subtitle">Manage and monitor your assigned research groups with advanced filtering</p>
        </div>

        <!-- Enhanced Filters Section -->
        <div class="filters-container">
            <form method="GET" action="" class="filters-form">
                <div class="filters-row">
                    <div class="filter-group">
                        <label for="search"><i class="fas fa-search me-2"></i>Search Groups</label>
                        <div class="search-wrapper">
                            <i class="fas fa-search search-icon"></i>
                            <input type="text" 
                                   id="search" 
                                   name="search" 
                                   class="search-input" 
                                   placeholder="Search by group name, research title, or department..." 
                                   value="<?php echo htmlspecialchars($search_query); ?>">
                        </div>
                    </div>
                    
                    <div class="filter-group">
                        <label for="department"><i class="fas fa-building me-2"></i>Department</label>
                        <select id="department" name="department" class="department-select">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>" 
                                        <?php echo ($selected_department == $dept['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-buttons">
                        <button type="submit" class="btn-filter btn-primary">
                            <i class="fas fa-filter"></i>
                            Filter
                        </button>
                        <a href="assigned_groups.php" class="btn-filter btn-clear">
                            <i class="fas fa-times"></i>
                            Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Results Summary -->
        <?php if ($search_query || $selected_department): ?>
            <div class="results-summary">
                <h6><i class="fas fa-info-circle me-2"></i>Filter Results</h6>
                <p>
                    <?php 
                    $total_results = count($assigned_groups);
                    echo "Found {$total_results} group(s)";
                    
                    $filters = [];
                    if ($search_query) {
                        $filters[] = "matching '{$search_query}'";
                    }
                    if ($selected_department) {
                        $dept_name = '';
                        foreach ($departments as $dept) {
                            if ($dept['id'] == $selected_department) {
                                $dept_name = $dept['name'];
                                break;
                            }
                        }
                        $filters[] = "in {$dept_name} department";
                    }
                    
                    if (!empty($filters)) {
                        echo " " . implode(" and ", $filters);
                    }
                    ?>
                </p>
            </div>
        <?php endif; ?>

        <!-- Groups Container -->
        <?php if (empty($assigned_groups)): ?>
            <?php if ($search_query || $selected_department): ?>
                <div class="no-results">
                    <i class="fas fa-search"></i>
                    <h3>No Groups Found</h3>
                    <p>No research groups match your current filters. Try adjusting your search criteria.</p>
                    <a href="assigned_groups.php" class="btn-filter btn-primary mt-3">
                        <i class="fas fa-list"></i>
                        View All Groups
                    </a>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-users"></i>
                    <h3>No Groups Assigned</h3>
                    <p>You don't have any research groups assigned yet. Contact the administrator for group assignments.</p>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="groups-container">
                <?php foreach ($assigned_groups as $group): ?>
                    <?php 
                        $progress_percentage = $group['total_checklist_items'] > 0 
                            ? ($group['completed_items'] / $group['total_checklist_items']) * 100 
                            : 0;
                    ?>
                    <div class="group-card" 
                         data-group-name="<?php echo strtolower(htmlspecialchars($group['group_name'])); ?>" 
                         data-research-title="<?php echo strtolower(htmlspecialchars($group['research_title'])); ?>" 
                         data-department="<?php echo strtolower(htmlspecialchars($group['department_name'])); ?>">
                        <div class="group-card-header">
                            <div class="department-badge"><?php echo htmlspecialchars($group['department_name']); ?></div>
                            <h3 class="group-name"><?php echo htmlspecialchars($group['group_name']); ?></h3>
                            <p class="research-title"><?php echo htmlspecialchars($group['research_title']); ?></p>
                        </div>
                        
                        <div class="group-card-body">
                            <!-- Group Statistics -->
                            <div class="group-stats">
                                <div class="stat-item">
                                    <div class="stat-number"><?php echo $group['member_count']; ?></div>
                                    <div class="stat-label">Members</div>
                                </div>
                                <div class="stat-item">
                                    <div class="stat-number"><?php echo $group['total_checklist_items']; ?></div>
                                    <div class="stat-label">Tasks</div>
                                </div>
                            </div>

                            <!-- Progress Bar -->
                            <div class="progress-container">
                                <div class="progress-label">
                                    <span>Progress</span>
                                    <span><?php echo $group['completed_items']; ?>/<?php echo $group['total_checklist_items']; ?></span>
                                </div>
                                <div class="progress">
                                    <div class="progress-bar" style="width: <?php echo $progress_percentage; ?>%"></div>
                                </div>
                            </div>

                            <!-- Group Members -->
                            <div class="members-list">
                                <div class="members-title">
                                    <i class="fas fa-user-friends"></i>
                                    Group Members
                                </div>
                                <?php if (isset($group_members[$group['id']])): ?>
                                    <?php foreach ($group_members[$group['id']] as $member): ?>
                                        <div class="member-item">
                                            <div>
                                                <div class="member-name"><?php echo htmlspecialchars($member['full_name']); ?></div>
                                                <?php if ($member['student_id']): ?>
                                                    <small class="text-muted"><?php echo htmlspecialchars($member['student_id']); ?></small>
                                                <?php endif; ?>
                                            </div>
                                            <span class="member-role <?php echo $member['role'] === 'leader' ? 'role-leader' : 'role-member'; ?>">
                                                <?php echo htmlspecialchars($member['role']); ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>

                            <!-- Action Buttons -->
                            <div class="group-actions">
                                <a href="manage_checklist.php?group=<?php echo $group['id']; ?>" class="btn-custom btn-primary-custom">
                                    <i class="fas fa-tasks"></i>
                                    View Checklist
                                </a>
                                <a href="view_group.php?id=<?php echo $group['id']; ?>" class="btn-custom btn-yellow-custom">
                                    <i class="fas fa-eye"></i>
                                    View Details
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Real-time search functionality
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('search');
            const departmentSelect = document.getElementById('department');
            const groupCards = document.querySelectorAll('.group-card');
            
            function filterGroups() {
                const searchTerm = searchInput.value.toLowerCase();
                const selectedDept = departmentSelect.value;
                let visibleCount = 0;
                
                groupCards.forEach(card => {
                    const groupName = card.dataset.groupName || '';
                    const researchTitle = card.dataset.researchTitle || '';
                    const department = card.dataset.department || '';
                    
                    const matchesSearch = !searchTerm || 
                        groupName.includes(searchTerm) || 
                        researchTitle.includes(searchTerm) || 
                        department.includes(searchTerm);
                    
                    const matchesDepartment = !selectedDept || 
                        card.querySelector('.department-badge')?.textContent.trim() === 
                        departmentSelect.options[departmentSelect.selectedIndex]?.textContent;
                    
                    if (matchesSearch && matchesDepartment) {
                        card.style.display = 'block';
                        visibleCount++;
                    } else {
                        card.style.display = 'none';
                    }
                });
                
                // Update results summary if it exists
                const resultsSummary = document.querySelector('.results-summary');
                if (resultsSummary && (searchTerm || selectedDept)) {
                    const countElement = resultsSummary.querySelector('p');
                    if (countElement) {
                        countElement.textContent = `Found ${visibleCount} group(s) matching current filters`;
                    }
                }
            }
            
            // Add event listeners for real-time filtering
            if (searchInput) searchInput.addEventListener('input', filterGroups);
            if (departmentSelect) departmentSelect.addEventListener('change', filterGroups);
            
            // Enhanced keyboard navigation
            if (searchInput) {
                searchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        document.querySelector('.filters-form').submit();
                    }
                });
                
                // Auto-focus search on page load if no filters are active
                if (!searchInput.value && (!departmentSelect || !departmentSelect.value)) {
                    searchInput.focus();
                }
            }
        });

        // Mobile sidebar toggle
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('show');
        }

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('sidebar');
            const menuBtn = document.querySelector('.mobile-menu-btn');
            
            if (window.innerWidth <= 768 && 
                !sidebar.contains(event.target) && 
                !menuBtn.contains(event.target)) {
                sidebar.classList.remove('show');
            }
        });

        // View group details function
        function viewGroupDetails(groupId) {
            // Redirect to the group details page
            window.location.href = 'view_group.php?id=' + groupId;
        }

        // Add loading animation to cards
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.group-card');
            cards.forEach((card, index) => {
                setTimeout(() => {
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });

        // Animate progress bars
        window.addEventListener('load', function() {
            const progressBars = document.querySelectorAll('.progress-bar');
            progressBars.forEach(bar => {
                const width = bar.style.width;
                bar.style.width = '0%';
                setTimeout(() => {
                    bar.style.width = width;
                }, 500);
            });
        });
    </script>
</body>
</html>