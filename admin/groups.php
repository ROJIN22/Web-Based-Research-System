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

// Fetch departments for dropdown
$dept_stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected department from URL parameter
$selected_department = isset($_GET['department']) ? $_GET['department'] : '';

// Get all research groups with their members and department information
$query = "
    SELECT 
        rg.id as group_id,
        rg.group_name,
        rg.research_title,
        rg.department_id,
        d.name as department_name,
        GROUP_CONCAT(DISTINCT u.full_name) as members,
        GROUP_CONCAT(DISTINCT CASE WHEN u.role = 'advisor' THEN u.full_name END) as advisor,
        COUNT(DISTINCT CASE WHEN u.role = 'student' THEN u.id END) as student_count
    FROM research_groups rg
    LEFT JOIN departments d ON rg.department_id = d.id
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN users u ON gm.user_id = u.id
    WHERE (rg.status != 'deleted' OR rg.status IS NULL)
";

$params = [];
if ($selected_department) {
    $query .= " AND rg.department_id = ?";
    $params[] = $selected_department;
}

$query .= "
    GROUP BY rg.id, rg.group_name, rg.research_title, rg.department_id, d.name
    ORDER BY rg.group_name
";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Groups - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --accent-yellow: #fbbf24;
            --dark-yellow: #f59e0b;
            --light-yellow: #fef3c7;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-light: #64748b;
        }

        body {
            background-color: var(--light-gray);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text-dark);
            line-height: 1.6;
            padding-top: 80px;
        }

        .container {
            max-width: 1500px;
            padding-bottom: 3rem;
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
            box-shadow: 0 4px 15px rgba(37, 99, 235, 0.2);
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--white);
            background: var(--primary-blue);
        }

        .back-button i {
            font-size: 1rem;
        }

        .page-header {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 20px rgba(37, 99, 235, 0.08);
        }

        h2 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 1.5rem;
            font-size: 2rem;
            letter-spacing: -0.025em;
        }

        h2 i {
            color: var(--accent-yellow);
            font-size: 1.75rem;
        }

        .search-container {
            background: var(--white);
            border-radius: 16px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 20px rgba(37, 99, 235, 0.08);
        }

        .search-input {
            border: 2px solid var(--border-gray);
            border-radius: 12px;
            padding: 0.875rem 1rem 0.875rem 3rem;
            font-size: 1rem;
            transition: all 0.2s ease;
            background-color: var(--light-gray);
            width: 100%;
        }

        .search-input:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
            outline: none;
            background-color: var(--white);
        }

        .search-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
            font-size: 1.1rem;
        }

        .search-wrapper {
            position: relative;
        }

        .filter-controls {
            display: flex;
            gap: 1rem;
            align-items: center;
            margin-top: 1rem;
            flex-wrap: wrap;
        }

        .filter-btn {
            padding: 0.5rem 1rem;
            border: 2px solid var(--border-gray);
            background: var(--white);
            color: var(--text-dark);
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 500;
            transition: all 0.2s ease;
            cursor: pointer;
        }

        .filter-btn.active {
            background: var(--accent-yellow);
            border-color: var(--accent-yellow);
            color: var(--text-dark);
        }

        .filter-btn:hover {
            border-color: var(--primary-blue);
            background: var(--primary-blue);
            color: var(--white);
        }

        .filter-department {
            padding: 0.5rem 1rem;
            border: 2px solid var(--border-gray);
            background: var(--white);
            color: var(--text-dark);
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 500;
            transition: all 0.2s ease;
            cursor: pointer;
            min-width: 150px;
        }

        .filter-department:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
            outline: none;
        }

        .clear-filter {
            color: var(--text-light);
            text-decoration: none;
            font-size: 0.875rem;
            padding: 0.5rem;
            border-radius: 6px;
            transition: all 0.2s ease;
        }

        .clear-filter:hover {
            color: var(--primary-blue);
            background: var(--light-gray);
        }

        .results-info {
            color: var(--text-light);
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }

        .group-card {
            background: var(--white);
            border: none;
            border-radius: 16px;
            margin-bottom: 1.5rem;
            transition: all 0.2s ease;
            box-shadow: 0 4px 20px rgba(37, 99, 235, 0.08);
            overflow: hidden;
        }

        .group-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 30px rgba(37, 99, 235, 0.15);
        }

        .group-header {
            background: var(--primary-blue);
            padding: 2rem;
            border-radius: 16px 16px 0 0;
            color: var(--white);
            position: relative;
        }

        .department-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: var(--accent-yellow);
            color: var(--text-dark);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .group-title {
            color: var(--white);
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.75rem;
            letter-spacing: -0.025em;
            margin-right: 120px;
        }

        .group-header p {
            color: var(--light-yellow);
            margin: 0;
            font-size: 1rem;
            opacity: 0.9;
        }

        .group-body {
            padding: 2rem;
        }

        .group-body h5 {
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 1.5rem;
            font-size: 1.1rem;
        }

        .member-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .member-item {
            padding: 1rem 1.25rem;
            margin-bottom: 0.75rem;
            border-radius: 12px;
            background: var(--light-gray);
            transition: all 0.2s ease;
            border-left: 4px solid var(--accent-yellow);
            display: flex;
            align-items: center;
        }

        .member-item:hover {
            background: var(--light-yellow);
            transform: translateX(2px);
        }

        .member-item:last-child {
            margin-bottom: 0;
        }

        .member-item i {
            color: var(--primary-blue);
            font-size: 1.1rem;
            width: 20px;
        }

        .member-item span {
            font-weight: 500;
            color: var(--text-dark);
        }

        .member-role {
            color: var(--text-dark) !important;
            font-size: 0.85rem !important;
            font-weight: 600 !important;
            padding: 0.375rem 0.875rem !important;
            background: var(--accent-yellow) !important;
            border-radius: 20px !important;
            margin-left: auto !important;
        }

        .badge {
            background: var(--accent-yellow) !important;
            color: var(--text-dark) !important;
            padding: 0.625rem 1.25rem;
            border-radius: 25px;
            font-weight: 600;
            font-size: 0.9rem;
            border: none;
        }

        .badge i {
            color: var(--text-dark);
            font-size: 0.9rem;
        }

        .no-results {
            text-align: center;
            padding: 3rem;
            color: var(--text-light);
            background: var(--white);
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(37, 99, 235, 0.08);
        }

        .no-results i {
            font-size: 3rem;
            color: var(--accent-yellow);
            margin-bottom: 1rem;
        }

        .clear-search {
            background: none;
            border: none;
            color: var(--text-light);
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            font-size: 1.1rem;
            transition: color 0.2s ease;
        }

        .clear-search:hover {
            color: var(--primary-blue);
        }

        /* Highlight search matches */
        .highlight {
            background-color: var(--light-yellow);
            padding: 0.1rem 0.2rem;
            border-radius: 3px;
            font-weight: 600;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 1rem;
            }
            
            .page-header {
                padding: 1.5rem;
            }
            
            .search-container {
                padding: 1rem;
            }
            
            .group-header {
                padding: 1.5rem;
            }
            
            .group-body {
                padding: 1.5rem;
            }
            
            .group-title {
                font-size: 1.25rem;
                margin-right: 0;
            }
            
            .department-badge {
                position: static;
                display: inline-block;
                margin-bottom: 1rem;
            }
            
            h2 {
                font-size: 1.75rem;
            }
            
            .member-item {
                padding: 0.875rem 1rem;
                flex-direction: column;
                align-items: flex-start;
            }
            
            .member-role {
                margin-left: 0 !important;
                margin-top: 0.5rem !important;
            }
            
            .filter-controls {
                justify-content: center;
                flex-direction: column;
                align-items: stretch;
                gap: 0.5rem;
            }

            .filter-controls > div {
                justify-content: center;
            }
        }

        /* Card grid improvements */
        .row {
            margin: 0 -0.75rem;
        }

        .col-md-6 {
            padding: 0 0.75rem;
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
        </a>

        <div class="page-header">
            <h2 class="mb-0">
                <i class="fas fa-users me-2"></i>Research Groups
            </h2>
        </div>

        <div class="search-container">
            <div class="search-wrapper">
                <i class="fas fa-search search-icon"></i>
                <input type="text" id="searchInput" class="search-input" placeholder="Search groups by name, research title, department, or member name...">
                <button type="button" id="clearSearch" class="clear-search" style="display: none;">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="filter-controls">
                <span class="text-muted me-2">Filter by:</span>
                <button class="filter-btn active" data-filter="all">All Groups</button>
                <button class="filter-btn" data-filter="with-advisor">With Advisor</button>
                <button class="filter-btn" data-filter="without-advisor">Without Advisor</button>
                <button class="filter-btn" data-filter="large">Large Groups (3+ students)</button>
                
                <!-- Department Filter -->
                <div class="d-flex align-items-center gap-2 ms-3">
                    <label for="departmentFilter" class="text-muted mb-0">Department:</label>
                    <form method="get" class="d-flex align-items-center gap-2">
                        <select name="department" id="departmentFilter" class="filter-department" onchange="this.form.submit()">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>" <?php if ($selected_department == $dept['id']) echo 'selected'; ?>>
                                    <?php echo htmlspecialchars($dept['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($selected_department): ?>
                            <a href="groups.php" class="clear-filter">
                                <i class="fas fa-times me-1"></i> Clear
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

        <div id="resultsInfo" class="results-info"></div>

        <div id="groupsContainer">
            <?php if (empty($groups)): ?>
                <div class="no-results">
                    <i class="fas fa-users"></i>
                    <h4>No Research Groups Found</h4>
                    <p>There are currently no research groups in the system<?php if ($selected_department): ?> for the selected department<?php endif; ?>.</p>
                    <?php if ($selected_department): ?>
                        <a href="groups.php" class="btn btn-primary mt-2">
                            <i class="fas fa-list me-2"></i>View All Groups
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="row" id="groupsGrid">
                    <?php foreach ($groups as $group): ?>
                        <div class="col-md-6 mb-4 group-item" 
                             data-group-name="<?php echo strtolower(htmlspecialchars($group['group_name'])); ?>"
                             data-research-title="<?php echo strtolower(htmlspecialchars($group['research_title'])); ?>"
                             data-department="<?php echo strtolower(htmlspecialchars($group['department_name'] ?? '')); ?>"
                             data-members="<?php echo strtolower(htmlspecialchars($group['members'] ?? '')); ?>"
                             data-has-advisor="<?php echo $group['advisor'] ? 'true' : 'false'; ?>"
                             data-student-count="<?php echo $group['student_count']; ?>">
                            <div class="group-card">
                                <div class="group-header">
                                    <?php if ($group['department_name']): ?>
                                        <div class="department-badge">
                                            <i class="fas fa-building me-1"></i>
                                            <?php echo htmlspecialchars($group['department_name']); ?>
                                        </div>
                                    <?php endif; ?>
                                    <h3 class="group-title group-name"><?php echo htmlspecialchars($group['group_name']); ?></h3>
                                    <p class="mb-0 research-title"><?php echo htmlspecialchars($group['research_title']); ?></p>
                                </div>
                                <div class="group-body">
                                    <h5 class="mb-3">Group Members</h5>
                                    <?php if ($group['members']): ?>
                                        <ul class="member-list">
                                            <?php if ($group['advisor']): ?>
                                                <li class="member-item">
                                                    <i class="fas fa-user-tie me-2"></i>
                                                    <span class="member-name"><?php echo htmlspecialchars($group['advisor']); ?></span>
                                                    <span class="member-role">Advisor</span>
                                                </li>
                                            <?php endif; ?>
                                            <?php 
                                            $members = $group['members'] ? explode(',', $group['members']) : [];
                                            foreach ($members as $member):
                                                $member = trim($member);
                                                if ($member && $member != $group['advisor']):
                                            ?>
                                                <li class="member-item">
                                                    <i class="fas fa-user me-2"></i>
                                                    <span class="member-name"><?php echo htmlspecialchars($member); ?></span>
                                                    <span class="member-role">Student</span>
                                                </li>
                                            <?php 
                                                endif;
                                            endforeach; 
                                            ?>
                                        </ul>
                                    <?php else: ?>
                                        <p class="text-muted">No members assigned to this group yet.</p>
                                    <?php endif; ?>
                                    <div class="mt-3">
                                        <span class="badge">
                                            <i class="fas fa-users me-1"></i>
                                            <?php echo $group['student_count']; ?> Students
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div id="noResults" class="no-results" style="display: none;">
            <i class="fas fa-search"></i>
            <h4>No Groups Found</h4>
            <p>No research groups match your search criteria. Try adjusting your search terms or filters.</p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('searchInput');
            const clearSearch = document.getElementById('clearSearch');
            const filterBtns = document.querySelectorAll('.filter-btn');
            const groupItems = document.querySelectorAll('.group-item');
            const groupsContainer = document.getElementById('groupsContainer');
            const noResults = document.getElementById('noResults');
            const resultsInfo = document.getElementById('resultsInfo');
            
            let currentFilter = 'all';
            let currentSearch = '';

            // Store original text content for proper highlighting
            const originalContent = new Map();
            groupItems.forEach(item => {
                const elements = item.querySelectorAll('.group-name, .research-title, .member-name');
                elements.forEach(el => {
                    originalContent.set(el, el.textContent);
                });
            });

            // Search functionality
            searchInput.addEventListener('input', function() {
                currentSearch = this.value.toLowerCase().trim();
                clearSearch.style.display = currentSearch ? 'block' : 'none';
                filterGroups();
            });

            // Clear search
            clearSearch.addEventListener('click', function() {
                searchInput.value = '';
                currentSearch = '';
                this.style.display = 'none';
                filterGroups();
                searchInput.focus();
            });

            // Filter functionality
            filterBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    filterBtns.forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                    currentFilter = this.dataset.filter;
                    filterGroups();
                });
            });

            function filterGroups() {
                let visibleCount = 0;
                
                groupItems.forEach(item => {
                    const groupName = item.dataset.groupName;
                    const researchTitle = item.dataset.researchTitle;
                    const department = item.dataset.department;
                    const members = item.dataset.members;
                    const hasAdvisor = item.dataset.hasAdvisor === 'true';
                    const studentCount = parseInt(item.dataset.studentCount);
                    
                    // Search filter
                    const matchesSearch = !currentSearch || 
                        groupName.includes(currentSearch) || 
                        researchTitle.includes(currentSearch) || 
                        department.includes(currentSearch) ||
                        members.includes(currentSearch);
                    
                    // Category filter
                    let matchesFilter = true;
                    switch(currentFilter) {
                        case 'with-advisor':
                            matchesFilter = hasAdvisor;
                            break;
                        case 'without-advisor':
                            matchesFilter = !hasAdvisor;
                            break;
                        case 'large':
                            matchesFilter = studentCount >= 3;
                            break;
                        default:
                            matchesFilter = true;
                    }
                    
                    if (matchesSearch && matchesFilter) {
                        item.style.display = 'block';
                        visibleCount++;
                        highlightSearchTerms(item);
                    } else {
                        item.style.display = 'none';
                        // Reset highlighting when hidden
                        resetHighlighting(item);
                    }
                });
                
                // Update results info
                updateResultsInfo(visibleCount);
                
                // Show/hide no results message
                if (visibleCount === 0 && groupItems.length > 0) {
                    groupsContainer.style.display = 'none';
                    noResults.style.display = 'block';
                } else {
                    groupsContainer.style.display = 'block';
                    noResults.style.display = 'none';
                }
            }

            function highlightSearchTerms(item) {
                // Reset to original content first
                resetHighlighting(item);
                
                if (!currentSearch) return;
                
                const elements = item.querySelectorAll('.group-name, .research-title, .member-name');
                elements.forEach(el => {
                    const originalText = originalContent.get(el);
                    if (originalText) {
                        const regex = new RegExp(`(${escapeRegExp(currentSearch)})`, 'gi');
                        const highlightedText = originalText.replace(regex, '<span class="highlight">$1</span>');
                        el.innerHTML = highlightedText;
                    }
                });
            }

            function resetHighlighting(item) {
                const elements = item.querySelectorAll('.group-name, .research-title, .member-name');
                elements.forEach(el => {
                    const originalText = originalContent.get(el);
                    if (originalText) {
                        el.textContent = originalText;
                    }
                });
            }

            function escapeRegExp(string) {
                return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            }

            function updateResultsInfo(count) {
                const total = groupItems.length;
                if (currentSearch || currentFilter !== 'all') {
                    resultsInfo.textContent = `Showing ${count} of ${total} groups`;
                    resultsInfo.style.display = 'block';
                } else {
                    resultsInfo.style.display = 'none';
                }
            }

            // Initialize
            filterGroups();
        });
    </script>
</body>
</html>