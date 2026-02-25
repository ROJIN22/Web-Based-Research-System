<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get current coordinator's information
try {
    $stmt = $conn->prepare("
        SELECT u.full_name,
        CASE 
            WHEN u.coordinator_course REGEXP '^[0-9]+$' THEN c.course_code
            ELSE u.coordinator_course
        END as coordinator_course
        FROM users u
        LEFT JOIN courses c ON u.coordinator_course = c.id
        WHERE u.id = ? AND u.role = 'coordinator'
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $coordinator_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Debug: Log the retrieved data
    error_log("Coordinator data retrieved: " . print_r($coordinator_data, true));
    
    if (!$coordinator_data) {
        throw new Exception("Coordinator data not found");
    }
    
    $coordinator_course = $coordinator_data['coordinator_course'] ?? null;
    $coordinator_name = $coordinator_data['full_name'] ?? 'Coordinator';
    
    // Debug: Log the final coordinator course value
    error_log("Final coordinator_course value: " . ($coordinator_course ?? 'NULL'));
    
} catch (Exception $e) {
    error_log("Coordinator data error: " . $e->getMessage());
    $coordinator_course = null;
    $coordinator_name = 'Coordinator';
}

// Course code mapping for filtering
$course_mapping = [
    'Basic Ed' => ['SHS', 'BSED', 'BEED'],
    'Basic Ed Program' => ['SHS', 'BSED', 'BEED'],
    'SHS' => ['SHS'],
    'BPED' => ['BPED'],
    'Psych' => ['BSPSYCH'],
    'BSPsych' => ['BSPSYCH'],
    'BSMT' => ['BSMT'],
    'BSMarE' => ['BSMarE'],
    'CBTM' => ['BSTM', 'BSHM'],
    'CJE' => ['BSCRIM'],
    'BSCrim' => ['BSCRIM'],
    'BSIS' => ['BSIS'],
    'BLIS' => ['BLIS']
];

$course_codes = $course_mapping[$coordinator_course] ?? [];

// Add validation to prevent empty course codes
if (empty($course_codes)) {
    // If no course codes found, show error and redirect
    $_SESSION['error'] = "No course mapping found for coordinator course: " . ($coordinator_course ?? 'Unknown');
    header("Location: dashboard.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $group_id = $_POST['group_id'];
    $new_leader_id = $_POST['new_leader_id'];
    
    try {
        $conn->beginTransaction();
        
        // Verify the group belongs to coordinator's course
        $verify_stmt = $conn->prepare("
            SELECT rg.id 
            FROM research_groups rg
            JOIN group_members gm ON rg.id = gm.group_id
            JOIN users u ON gm.user_id = u.id
            JOIN courses c ON u.course_id = c.id
            WHERE rg.id = ? AND c.course_code IN (" . str_repeat('?,', count($course_codes) - 1) . "?)
            LIMIT 1
        ");
        $verify_params = array_merge([$group_id], $course_codes);
        $verify_stmt->execute($verify_params);
        
        if (!$verify_stmt->fetch()) {
            throw new Exception("Unauthorized access to group");
        }
        
        // Remove leader role from current leader
        $stmt = $conn->prepare("UPDATE group_members SET role = 'member' WHERE group_id = ? AND role = 'leader'");
        $stmt->execute([$group_id]);
        
        // Assign leader role to new member
        $stmt = $conn->prepare("UPDATE group_members SET role = 'leader' WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$group_id, $new_leader_id]);
        
        $conn->commit();
        $_SESSION['success'] = "Group leader updated successfully!";
    } catch (Exception $e) {
        $conn->rollBack();
        $_SESSION['error'] = "Error updating group leader: " . $e->getMessage();
    }
}

// Get departments for filter (only those with groups in coordinator's course)
$dept_query = "
    SELECT DISTINCT d.id, d.name 
    FROM departments d
    JOIN research_groups rg ON d.id = rg.department_id
    JOIN group_members gm ON rg.id = gm.group_id
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    WHERE c.course_code IN (" . str_repeat('?,', count($course_codes) - 1) . "?)
    ORDER BY d.name
";
$dept_stmt = $conn->prepare($dept_query);
$dept_stmt->execute($course_codes);
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get academic years for filter (only from coordinator's course)
$years_query = "
    SELECT DISTINCT u.academic_year 
    FROM users u
    JOIN group_members gm ON u.id = gm.user_id
    JOIN courses c ON u.course_id = c.id
    WHERE u.academic_year IS NOT NULL 
    AND c.course_code IN (" . str_repeat('?,', count($course_codes) - 1) . "?)
    ORDER BY u.academic_year DESC
";
$years_stmt = $conn->prepare($years_query);
$years_stmt->execute($course_codes);
$academic_years = $years_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get sections for filter (only from coordinator's course)
$sections_query = "
    SELECT DISTINCT u.section 
    FROM users u
    JOIN group_members gm ON u.id = gm.user_id
    JOIN courses c ON u.course_id = c.id
    WHERE u.section IS NOT NULL 
    AND c.course_code IN (" . str_repeat('?,', count($course_codes) - 1) . "?)
    ORDER BY u.section
";
$sections_stmt = $conn->prepare($sections_query);
$sections_stmt->execute($course_codes);
$sections = $sections_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get groups with their members and department info (filtered by coordinator's course)
$groups_query = "
    SELECT rg.id, rg.group_name, rg.research_title, d.name as department_name, d.id as department_id,
           u.id as user_id, u.full_name, u.academic_year, u.section, gm.role
    FROM research_groups rg
    LEFT JOIN departments d ON rg.department_id = d.id
    JOIN group_members gm ON rg.id = gm.group_id
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    WHERE c.course_code IN (" . str_repeat('?,', count($course_codes) - 1) . "?)
    ORDER BY rg.id DESC, gm.role DESC, u.full_name
";
$stmt = $conn->prepare($groups_query);
$stmt->execute($course_codes);
$groups_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group the data by group_id
$groups = [];
foreach ($groups_data as $row) {
    $groups[$row['id']]['info'] = [
        'group_name' => $row['group_name'],
        'research_title' => $row['research_title'],
        'department_name' => $row['department_name'],
        'department_id' => $row['department_id']
    ];
    $groups[$row['id']]['members'][] = [
        'user_id' => $row['user_id'],
        'full_name' => $row['full_name'],
        'academic_year' => $row['academic_year'],
        'section' => $row['section'],
        'role' => $row['role']
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Group Leaders - Coordinator</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1E40AF;
            --secondary-blue: #1E40AF;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow:rgb(255, 255, 255);
            --pure-white: #ffffff;
            --text-dark: #1f2937;
            --border-color: #e5e7eb;
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--light-yellow) 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .main-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            color: var(--pure-white);
            padding: 4rem 0;
            margin-bottom: 2rem;
            border-radius: 0 0 20px 20px;
            box-shadow: 0 4px 20px rgba(30, 58, 138, 0.3);
        }

        .main-header h1 {
            margin: 0;
            font-weight: 700;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }

        .main-header .subtitle {
            opacity: 0.9;
            font-size: 1.1rem;
            margin-top: 0.5rem;
        }

        .filters-section {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border: 2px solid var(--accent-yellow);
        }

        .filters-title {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-control, .form-select {
            border: 2px solid var(--border-color);
            border-radius: 10px;
            padding: 0.75rem;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--accent-yellow);
            box-shadow: 0 0 0 0.2rem rgba(251, 191, 36, 0.25);
        }

        .btn-filter {
            background: linear-gradient(135deg, var(--accent-yellow) 0%, #f59e0b 100%);
            border: none;
            color: var(--text-dark);
            font-weight: 600;
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            transition: all 0.3s ease;
        }

        .btn-filter:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(251, 191, 36, 0.4);
            color: var(--text-dark);
        }

        .btn-clear {
            background: var(--pure-white);
            border: 2px solid var(--secondary-blue);
            color: var(--secondary-blue);
            font-weight: 600;
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            transition: all 0.3s ease;
        }

        .btn-clear:hover {
            background: var(--secondary-blue);
            color: var(--pure-white);
            transform: translateY(-2px);
        }

        .group-card {
            background: var(--pure-white);
            border: none;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-bottom: 1.5rem;
            overflow: hidden;
            transition: all 0.3s ease;
            border-left: 5px solid var(--accent-yellow);
        }

        .group-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }

        .group-card .card-header {
            background: linear-gradient(135deg, var(--secondary-blue) 0%, var(--primary-blue) 100%);
            color: var(--pure-white);
            border: none;
            padding: 1.5rem;
        }

        .group-card .card-header h5 {
            margin: 0;
            font-weight: 600;
            font-size: 1.2rem;
        }

        .group-card .card-header .research-title {
            opacity: 0.9;
            font-size: 0.95rem;
            margin-top: 0.5rem;
        }

        .group-card .card-header .department-badge {
            background: var(--accent-yellow);
            color: var(--text-dark);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-top: 0.5rem;
            display: inline-block;
        }

        .group-card .card-body {
            padding: 1.5rem;
        }

        .member-info {
            background: var(--light-blue);
            padding: 0.75rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            border-left: 3px solid var(--secondary-blue);
        }

        .current-leader {
            background: var(--light-yellow);
            border-left-color: var(--accent-yellow);
        }

        .btn-update {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            border: none;
            color: var(--pure-white);
            font-weight: 600;
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            transition: all 0.3s ease;
            width: 100%;
        }

        .btn-update:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(30, 58, 138, 0.4);
            color: var(--pure-white);
        }

        .alert {
            border: none;
            border-radius: 10px;
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
        }

        .alert-success {
            background: var(--light-yellow);
            color: var(--text-dark);
            border-left: 4px solid var(--accent-yellow);
        }

        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid #ef4444;
        }

        .no-groups {
            text-align: center;
            padding: 3rem;
            color: var(--text-dark);
            background: var(--pure-white);
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        .stats-card {
            background: var(--pure-white);
            border-radius: 10px;
            padding: 1rem;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-top: 3px solid var(--accent-yellow);
        }

        .stats-number {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-blue);
        }

        .stats-label {
            font-size: 0.9rem;
            color: var(--text-dark);
            opacity: 0.8;
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: #0056b3;
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: #ffffff;
            border-radius: 8px;
            border: none;
            box-shadow: 0 12px 15px rgba(10, 45, 163, 0.3);
            z-index: 9999;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: #ffffff;
            background: #0056b3;
        }

        .course-badge {
            background: var(--accent-yellow);
            color: var(--text-dark);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 1rem;
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i> Back to Dashboard
    </a>

    <div class="main-header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1><i class="fas fa-crown me-3"></i>Manage Group Leaders</h1>
                    <p class="subtitle mb-0">
                        Assign and manage leadership roles for research groups
                        <?php if ($coordinator_course): ?>
                            <span class="course-badge">
                                <i class="fas fa-graduation-cap me-1"></i>
                                <?php echo htmlspecialchars($coordinator_course ?? 'No Course Assigned'); ?> Course
                            </span>
                        <?php endif; ?>
                    </p>
                </div>
                <div class="col-md-4">
                    <div class="stats-card">
                        <div class="stats-number" id="totalGroups"><?php echo count($groups); ?></div>
                        <div class="stats-label">Total Groups</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <!-- Filters Section -->
        <div class="filters-section">
            <h4 class="filters-title">
                <i class="fas fa-filter"></i>
                Advanced Filters
            </h4>
            <div class="row">
                <div class="col-md-3">
                    <label class="form-label">Department</label>
                    <select class="form-select" id="filterDepartment">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Academic Year</label>
                    <select class="form-select" id="filterYear">
                        <option value="">All Years</option>
                        <?php foreach ($academic_years as $year): ?>
                            <option value="<?php echo htmlspecialchars($year['academic_year']); ?>"><?php echo htmlspecialchars($year['academic_year']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Section</label>
                    <select class="form-select" id="filterSection">
                        <option value="">All Sections</option>
                        <?php foreach ($sections as $section): ?>
                            <option value="<?php echo htmlspecialchars($section['section']); ?>"><?php echo htmlspecialchars($section['section']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Search Groups</label>
                    <input type="text" class="form-control" id="searchGroup" placeholder="Search by group name...">
                </div>
            </div>
            <div class="row mt-3">
                <div class="col-12">
                    
                    <button class="btn btn-clear" onclick="clearFilters()">
                        <i class="fas fa-times me-1"></i>Clear All
                    </button>
                </div>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>

        <!-- Groups List -->
        <div id="groupsContainer">
            <?php if (empty($groups)): ?>
                <div class="no-groups">
                    <i class="fas fa-users fa-3x mb-3" style="color: var(--secondary-blue); opacity: 0.5;"></i>
                    <h4>No Research Groups Found</h4>
                    <p>There are currently no research groups in your course (<?php echo htmlspecialchars($coordinator_course ?? 'Unknown'); ?>).</p>
                </div>
            <?php else: ?>
                <?php foreach ($groups as $group_id => $group): ?>
                    <div class="group-card" 
                         data-department="<?php echo $group['info']['department_id']; ?>"
                         data-group-name="<?php echo strtolower(htmlspecialchars($group['info']['group_name'])); ?>"
                         data-members='<?php echo json_encode($group['members']); ?>'>
                        <div class="card-header">
                            <h5><i class="fas fa-users me-2"></i><?php echo htmlspecialchars($group['info']['group_name']); ?></h5>
                            <div class="research-title">
                                <i class="fas fa-flask me-1"></i>
                                <?php echo htmlspecialchars($group['info']['research_title']); ?>
                            </div>
                            <?php if ($group['info']['department_name']): ?>
                                <span class="department-badge">
                                    <i class="fas fa-building me-1"></i>
                                    <?php echo htmlspecialchars($group['info']['department_name']); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <!-- Current Members Info -->
                            <div class="row mb-3">
                                <div class="col-12">
                                    <h6 class="mb-2"><i class="fas fa-info-circle me-1"></i>Current Members:</h6>
                                    <?php foreach ($group['members'] as $member): ?>
                                        <div class="member-info <?php echo $member['role'] === 'leader' ? 'current-leader' : ''; ?>">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <strong><?php echo htmlspecialchars(strtoupper($member['full_name'])); ?></strong>
                                                    <?php if ($member['role'] === 'leader'): ?>
                                                        <span class="badge bg-warning text-dark ms-2">
                                                            <i class="fas fa-crown me-1"></i>Current Leader
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-muted small">
                                                    <?php if ($member['academic_year'] || $member['section']): ?>
                                                        <?php echo $member['academic_year'] ? htmlspecialchars($member['academic_year']) : ''; ?>
                                                        <?php echo $member['section'] ? ' - Section ' . htmlspecialchars($member['section']) : ''; ?>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Leader Assignment Form -->
                            <form method="POST">
                                <input type="hidden" name="group_id" value="<?php echo $group_id; ?>">
                                <div class="row align-items-end">
                                    <div class="col-md-8">
                                        <label class="form-label">
                                            <i class="fas fa-user-crown me-1"></i>
                                            Select New Leader:
                                        </label>
                                        <select name="new_leader_id" class="form-select" required>
                                            <?php foreach ($group['members'] as $member): ?>
                                                <option value="<?php echo $member['user_id']; ?>" 
                                                        <?php echo $member['role'] === 'leader' ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($member['full_name']); ?>
                                                    <?php echo $member['role'] === 'leader' ? ' (Current Leader)' : ''; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <button type="submit" class="btn btn-update">
                                            <i class="fas fa-save me-1"></i>
                                            Update Leader
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- No Results Message -->
        <div id="noResults" class="no-groups" style="display: none;">
            <i class="fas fa-search fa-3x mb-3" style="color: var(--secondary-blue); opacity: 0.5;"></i>
            <h4>No Groups Match Your Filters</h4>
            <p>Try adjusting your search criteria or clearing the filters.</p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function applyFilters() {
            const department = document.getElementById('filterDepartment').value;
            const year = document.getElementById('filterYear').value;
            const section = document.getElementById('filterSection').value;
            const searchTerm = document.getElementById('searchGroup').value.toLowerCase();
            
            const groupCards = document.querySelectorAll('.group-card');
            let visibleCount = 0;
            
            groupCards.forEach(card => {
                let shouldShow = true;
                
                // Filter by department
                if (department && card.dataset.department !== department) {
                    shouldShow = false;
                }
                
                // Filter by group name search
                if (searchTerm && !card.dataset.groupName.includes(searchTerm)) {
                    shouldShow = false;
                }
                
                // Filter by academic year or section (check members)
                if (year || section) {
                    const members = JSON.parse(card.dataset.members);
                    const hasMatchingMember = members.some(member => {
                        const yearMatch = !year || member.academic_year === year;
                        const sectionMatch = !section || member.section === section;
                        return yearMatch && sectionMatch;
                    });
                    
                    if (!hasMatchingMember) {
                        shouldShow = false;
                    }
                }
                
                card.style.display = shouldShow ? 'block' : 'none';
                if (shouldShow) visibleCount++;
            });
            
            // Show/hide no results message
            document.getElementById('noResults').style.display = visibleCount === 0 ? 'block' : 'none';
            
            // Update stats
            document.getElementById('totalGroups').textContent = visibleCount;
        }
        
        function clearFilters() {
            document.getElementById('filterDepartment').value = '';
            document.getElementById('filterYear').value = '';
            document.getElementById('filterSection').value = '';
            document.getElementById('searchGroup').value = '';
            
            const groupCards = document.querySelectorAll('.group-card');
            groupCards.forEach(card => {
                card.style.display = 'block';
            });
            
            document.getElementById('noResults').style.display = 'none';
            document.getElementById('totalGroups').textContent = <?php echo count($groups); ?>;
        }
        
        // Real-time search
        document.getElementById('searchGroup').addEventListener('input', applyFilters);
        document.getElementById('filterDepartment').addEventListener('change', applyFilters);
        document.getElementById('filterYear').addEventListener('change', applyFilters);
        document.getElementById('filterSection').addEventListener('change', applyFilters);
    </script>
</body>
</html>