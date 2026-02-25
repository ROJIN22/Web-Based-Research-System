<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/coordinator_groups.php'); // Add shared groups helper

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get current coordinator's information
try {
    $stmt = $conn->prepare("\n        SELECT u.full_name,\n        CASE \n            WHEN u.coordinator_course REGEXP '^[0-9]+$' THEN c.course_code\n            ELSE u.coordinator_course\n        END AS coordinator_course\n        FROM users u\n        LEFT JOIN courses c ON u.coordinator_course = c.id\n        WHERE u.id = ? AND u.role = 'coordinator'\n    ");
    $stmt->execute([$_SESSION['user_id']]);
    $coordinator_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$coordinator_data) {
        throw new Exception("Coordinator data not found");
    }
    
    $coordinator_course = $coordinator_data['coordinator_course'] ?? null;
    $coordinator_name = $coordinator_data['full_name'] ?? 'Coordinator';
    
} catch (Exception $e) {
    error_log("Coordinator data error: " . $e->getMessage());
    $coordinator_course = null;
    $coordinator_name = 'Coordinator';
}

// Initialize coordinator groups helper
$groupsHelper = new CoordinatorGroups($conn);

// Ensure research_type column exists
try {
    $column_check = $conn->query("SHOW COLUMNS FROM research_groups LIKE 'research_type'");
    if ($column_check->rowCount() == 0) {
        $conn->exec("ALTER TABLE research_groups ADD COLUMN research_type VARCHAR(100) NULL");
    }
} catch (Exception $e) {
    error_log('Schema check/add research_type failed: ' . $e->getMessage());
}

// Course code mapping for filtering - use shared mapping
$course_mapping = $groupsHelper->getCourseMapping();
$course_codes = $course_mapping[$coordinator_course] ?? [];

// Check if coordinator has a valid course assignment
$has_valid_course = !empty($coordinator_course) && !empty($course_codes);
if (!$has_valid_course) {
    // Set a default course to prevent errors
    $coordinator_course = 'All Courses';
    // Allow viewing all groups if no specific course is assigned
    $course_codes = [];
    foreach ($course_mapping as $courses) {
        $course_codes = array_merge($course_codes, $courses);
    }
    
    // Remove the error message if it exists in the session
    if (isset($_SESSION['error_message']) && $_SESSION['error_message'] == 'Invalid or unassigned course for coordinator.') {
        unset($_SESSION['error_message']);
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'add_group') {
        try {
            $group_name = trim($_POST['group_name']);
            $department_id = $_POST['department_id'] ?? null;
            $program_id = $_POST['program_id'] ?? null;
            $advisor_id = !empty($_POST['advisor_id']) ? $_POST['advisor_id'] : null;
            $research_type = isset($_POST['research_type']) ? trim($_POST['research_type']) : null;
            $stage = $_POST['stage'];
            
            if (empty($group_name) || empty($stage)) {
                throw new Exception("Group name and stage are required");
            }
            
            // For stages other than title_hearing, advisor is required
            if ($stage !== 'title_hearing' && empty($advisor_id)) {
                throw new Exception("Advisor is required for this stage");
            }
            
            $stmt = $conn->prepare("INSERT INTO research_groups (group_name, department_id, program_id, advisor_id, coordinator_id, stage, research_type, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW())");
            $stmt->execute([$group_name, $department_id, !empty($program_id) ? $program_id : null, $advisor_id, $_SESSION['user_id'], $stage, !empty($research_type) ? $research_type : null]);
            
            $_SESSION['success_message'] = "Research group added successfully!";
            
        } catch (Exception $e) {
            $_SESSION['error_message'] = "Error: " . $e->getMessage();
        }
        
        header("Location: research-groups.php");
        exit;
    }
    
    // Handle edit group
    if (isset($_POST['action']) && $_POST['action'] === 'edit_group') {
        try {
            $group_id = $_POST['group_id'];
            $group_name = trim($_POST['edit_group_name']);
            $advisor_id = !empty($_POST['edit_advisor_id']) ? $_POST['edit_advisor_id'] : null;
            $research_type = isset($_POST['edit_research_type']) ? trim($_POST['edit_research_type']) : null;
            $stage = $_POST['edit_stage'];
            
            if (empty($group_name) || empty($stage)) {
                throw new Exception("Group name and stage are required");
            }
            
            // For stages other than title_hearing, advisor is required
            if ($stage !== 'title_hearing' && empty($advisor_id)) {
                throw new Exception("Advisor is required for this stage");
            }
            
            // Verify the group belongs to this coordinator
            $verify_stmt = $conn->prepare("SELECT id FROM research_groups WHERE id = ? AND coordinator_id = ?");
            $verify_stmt->execute([$group_id, $_SESSION['user_id']]);
            if (!$verify_stmt->fetch()) {
                throw new Exception("Group not found or access denied");
            }
            
            $stmt = $conn->prepare("UPDATE research_groups SET group_name = ?, advisor_id = ?, stage = ?, research_type = ? WHERE id = ? AND coordinator_id = ?");
            $stmt->execute([$group_name, $advisor_id, $stage, !empty($research_type) ? $research_type : null, $group_id, $_SESSION['user_id']]);
            
            $_SESSION['success_message'] = "Research group updated successfully!";
            
        } catch (Exception $e) {
            $_SESSION['error_message'] = "Error: " . $e->getMessage();
        }
        
        header("Location: research-groups.php");
        exit;
    }
    
    // Handle delete group
    if (isset($_POST['action']) && $_POST['action'] === 'delete_group') {
        try {
            $group_id = $_POST['group_id'];
            
            // Validation
            if (empty($group_id)) {
                throw new Exception("Group ID is required");
            }
            
            // Verify the group belongs to this coordinator
            $verify_stmt = $conn->prepare("SELECT group_name FROM research_groups WHERE id = ? AND coordinator_id = ?");
            $verify_stmt->execute([$group_id, $_SESSION['user_id']]);
            $group_data = $verify_stmt->fetch();
            
            if (!$group_data) {
                throw new Exception("Group not found or access denied");
            }
            
            // Check if group has any members before deletion
            $members_stmt = $conn->prepare("SELECT COUNT(*) as member_count FROM group_members WHERE group_id = ?");
            $members_stmt->execute([$group_id]);
            $member_count = $members_stmt->fetch()['member_count'];
            
            if ($member_count > 0) {
                // Delete group members first
                $delete_members_stmt = $conn->prepare("DELETE FROM group_members WHERE group_id = ?");
                $delete_members_stmt->execute([$group_id]);
            }
            
            // Delete checklist items associated with this group
            $delete_checklist_items_stmt = $conn->prepare("DELETE FROM checklist_items WHERE group_id = ?");
            $delete_checklist_items_stmt->execute([$group_id]);
            
            // Delete checklist headers associated with this group
            $delete_checklist_headers_stmt = $conn->prepare("DELETE FROM checklist_multiple_headers WHERE group_id = ?");
            $delete_checklist_headers_stmt->execute([$group_id]);
            
            // Delete the research group
            $delete_stmt = $conn->prepare("DELETE FROM research_groups WHERE id = ? AND coordinator_id = ?");
            $delete_stmt->execute([$group_id, $_SESSION['user_id']]);
            
            $_SESSION['success_message'] = "Research group '{$group_data['group_name']}' deleted successfully!";
            
        } catch (Exception $e) {
            $_SESSION['error_message'] = "Error: " . $e->getMessage();
        }
        
        header("Location: research-groups.php");
        exit;
    }
}

// Fetch departments
$dept_stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch courses/programs
$courses_stmt = $conn->query("SELECT id, course_code, course_name, department_id FROM courses ORDER BY course_name");
$courses = $courses_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch advisors
$advisor_stmt = $conn->query("SELECT id, full_name, email FROM users WHERE role = 'advisor' AND status = 'active' ORDER BY full_name");
$advisors = $advisor_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch research groups using shared helper - THIS ENSURES CONSISTENCY WITH DASHBOARD
try {
    $research_groups = $groupsHelper->getCoordinatorGroups(
        $_SESSION['user_id'], 
        $coordinator_course, 
        false // Don't include research_title for research-groups page
    );
    
} catch (Exception $e) {
    error_log("Research groups query error: " . $e->getMessage());
    $research_groups = [];
}

// Course info for display - Fixed to include BLIS and BSIS
$course_info = [
    'Basic Ed' => ['full_name' => 'Basic Education', 'icon' => 'fas fa-chalkboard-teacher'],
    'BPED' => ['full_name' => 'Bachelor of Physical Education', 'icon' => 'fas fa-running'],
    'Psych' => ['full_name' => 'Bachelor of Psychology', 'icon' => 'fas fa-brain'],
    'BSMT' => ['full_name' => 'Bachelor of Science in Marine Transportation', 'icon' => 'fas fa-ship'],
    'BSMarE' => ['full_name' => 'Bachelor of Science in Marine Engineering', 'icon' => 'fas fa-cogs'],
    'CBTM' => ['full_name' => 'Bachelor of Business and Tourism Management', 'icon' => 'fas fa-briefcase'],
    'BSCJE' => ['full_name' => 'Criminal Justice Education', 'icon' => 'fas fa-balance-scale'],
    'BSIS' => ['full_name' => 'Bachelor of Science in Information Systems', 'icon' => 'fas fa-laptop-code'],
    'BLIS' => ['full_name' => 'Bachelor of Library and Information Science', 'icon' => 'fas fa-book']
];

$current_course_info = $course_info[$coordinator_course] ?? ['full_name' => 'All Courses', 'icon' => 'fas fa-graduation-cap'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Groups - <?php echo htmlspecialchars($current_course_info['full_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1E40AF;
            --light-blue: #1E40AF;
            --dark-blue: #1e3a8a;
            --navy-blue: #1e293b;
            --gold: #fbbf24;
            --dark-gold: #d97706;
            --light-gold: #fef3c7;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-gray: #64748b;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background: var(--light-gray);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--text-dark);
            min-height: 100vh;
        }

        .container-fluid {
            padding: 0;
            margin: 0;
            max-width: 100%;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            background: var(--primary-blue);
            color: var(--white);
            text-decoration: none;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            margin: 1.5rem;
            transition: all 0.3s ease;
            box-shadow: 0 2px 4px rgba(0, 86, 179, 0.2);
        }

        .back-button:hover {
            background: var(--dark-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 86, 179, 0.3);
        }

        .back-button i {
            margin-right: 0.5rem;
        }

        .main-content {
            padding: 0 1.5rem 2rem 1.5rem;
            width: 100%;
            max-width: 100%;
        }

        .page-header {
            background: var(--white);
            padding: 2rem;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            border-left: 4px solid var(--gold);
        }

        .page-header h2 {
            color: var(--primary-blue);
            margin: 0 0 0.5rem 0;
            font-weight: 700;
        }

        .page-header p {
            color: var(--text-gray);
            margin: 0;
        }

        .btn-primary {
            background: var(--primary-blue);
            border: none;
            color: var(--white);
            font-weight: 600;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            background: var(--dark-blue);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 86, 179, 0.3);
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            margin-bottom: 1.5rem;
        }

        .card-header {
            background: var(--primary-blue);
            color: var(--white);
            border: none;
            padding: 1.5rem;
            border-radius: 12px 12px 0 0;
        }

        .card-header h4 {
            margin: 0;
            font-weight: 600;
        }

        .card-header i {
            color: var(--gold);
            margin-right: 0.5rem;
        }

        .table {
            margin: 0;
        }

        .table th {
            background: var(--light-gray);
            color: var(--text-dark);
            font-weight: 600;
            border: none;
            padding: 1rem;
        }

        .table td {
            padding: 1rem;
            border-color: var(--border-gray);
            vertical-align: middle;
        }

        .badge {
            font-size: 0.75rem;
            padding: 0.5rem 0.75rem;
            border-radius: 20px;
            font-weight: 600;
        }

        .badge.bg-success {
            background-color: var(--success) !important;
        }

        .badge.bg-warning {
            background-color: var(--warning) !important;
            color: var(--white) !important;
        }

        .badge.bg-info {
            background-color: var(--primary-blue) !important;
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            border-radius: 6px;
        }

        .btn-outline-primary {
            color: var(--primary-blue);
            border-color: var(--primary-blue);
        }

        .btn-outline-primary:hover {
            background: var(--primary-blue);
            border-color: var(--primary-blue);
        }

        .btn-outline-danger {
            color: var(--danger);
            border-color: var(--danger);
        }

        .btn-outline-danger:hover {
            background: var(--danger);
            border-color: var(--danger);
        }

        .modal-content {
            border: none;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
        }

        .modal-header {
            background: var(--primary-blue);
            color: var(--white);
            border: none;
            border-radius: 12px 12px 0 0;
        }

        .form-control, .form-select {
            border: 2px solid var(--border-gray);
            border-radius: 8px;
            padding: 0.75rem;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 86, 179, 0.25);
        }

        .alert {
            border: none;
            border-radius: 8px;
            padding: 1rem 1.5rem;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .alert-danger {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--text-gray);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .back-button {
                margin: 1rem;
                width: calc(100% - 2rem);
                justify-content: center;
            }
            
            .main-content {
                padding: 0 1rem 2rem 1rem;
            }
            
            .page-header {
                padding: 1.5rem;
            }
            
            .page-header h2 {
                font-size: 1.5rem;
            }
            
            .table-responsive {
                font-size: 0.875rem;
            }
            
            /* Filter controls responsive */
            .card-header .d-flex:last-child {
                flex-direction: column;
                gap: 0.75rem;
                align-items: stretch !important;
            }
            
            .card-header .input-group,
            .card-header .form-select {
                width: 100% !important;
            }
            
            .card-header .d-flex:last-child > div {
                display: grid;
                grid-template-columns: 1fr 1fr auto;
                gap: 0.5rem;
                align-items: center;
            }
            
            .card-header .input-group {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 576px) {
            .page-header .d-flex {
                flex-direction: column;
                gap: 1rem;
            }
            
            .btn-primary {
                width: 100%;
            }
            
            .card-header h4 {
                font-size: 1.1rem;
                margin-bottom: 1rem;
            }
            
            .card-header .d-flex:last-child > div {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <!-- Back to Dashboard Button -->
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            BACK TO DASHBOARD
        </a>

        <div class="main-content">
            <div class="page-header">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2>Research Groups Management</h2>
                        <p>Manage research groups for <?php echo htmlspecialchars($current_course_info['full_name']); ?> students</p>
                    </div>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addGroupModal">
                        <i class="fas fa-plus me-2"></i>Add New Group
                    </button>
                </div>
            </div>

            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <h4><i class="fas fa-users"></i>Research Groups (<span id="groupCount"><?php echo count($research_groups); ?></span>)</h4>
                        
                        <!-- Search and Filter Controls -->
                        <div class="d-flex gap-3 align-items-center">
                            <div class="input-group" style="width: 250px;">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control" id="searchInput" placeholder="Search groups...">
                            </div>
                            
                           
                            <select class="form-select" id="stageFilter" style="width: 180px;">
                                <option value="">All Stages</option>
                                <option value="title_hearing">Title Hearing</option>
                                <option value="proposal_defense">Proposal Defense</option>
                                <option value="final_defense">Final Defense</option>
                                <option value="completed">Completed</option>
                            </select>
                            
                            <button class="btn btn-outline-secondary" id="clearFilters" title="Clear all filters">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($research_groups)): ?>
                        <div class="empty-state">
                            <i class="fas fa-users"></i>
                            <h5>No Research Groups Yet</h5>
                            <p>Start by adding your first research group using the "Add New Group" button above.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover" id="groupsTable">
                                <thead>
                                    <tr>
                                        <th>Group Name</th>
                                        <th>Stage</th>
                                        <th>Advisor</th>
                                        <th>Research Type</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($research_groups as $group): ?>
                                        <tr data-department="<?php echo htmlspecialchars($group['department_name'] ?? 'Unknown'); ?>" 
                                            data-stage="<?php echo htmlspecialchars($group['stage']); ?>"
                                            data-search="<?php echo htmlspecialchars(strtolower($group['group_name'] . ' ' . ($group['advisor_name'] ?? ''))); ?>">
                                            <td>
                                                <strong><?php echo htmlspecialchars($group['group_name']); ?></strong>
                                            </td>
                                            <td>
                                                <?php
                                                $stage_badges = [
                                                    'title_hearing' => ['class' => 'bg-warning', 'text' => 'Title Hearing'],
                                                    'proposal' => ['class' => 'bg-info', 'text' => 'Proposal'],
                                                    'proposal_defense' => ['class' => 'bg-info', 'text' => 'Proposal Defense'],
                                                    'final_defense' => ['class' => 'bg-success', 'text' => 'Final Defense'],
                                                    'completed' => ['class' => 'bg-success', 'text' => 'Completed']
                                                ];
                                                $stage_info = $stage_badges[$group['stage']] ?? ['class' => 'bg-secondary', 'text' => ucfirst($group['stage'])];
                                                ?>
                                                <span class="badge <?php echo $stage_info['class']; ?>">
                                                    <?php echo $stage_info['text']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($group['advisor_name']): ?>
                                                    <?php echo htmlspecialchars($group['advisor_name']); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">Not assigned</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($group['research_type'] ?? '—'); ?>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <a href="view_group.php?id=<?php echo $group['id']; ?>" class="btn btn-outline-primary btn-sm">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <button class="btn btn-outline-primary btn-sm" onclick="editGroup(<?php echo htmlspecialchars(json_encode($group)); ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button class="btn btn-outline-danger btn-sm" onclick="deleteGroup(<?php echo $group['id']; ?>, <?php echo htmlspecialchars(json_encode($group['group_name'])); ?>)">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            
                            <!-- No Results Message -->
                            <div id="noResultsMessage" class="empty-state" style="display: none;">
                                <i class="fas fa-search"></i>
                                <h5>No Groups Found</h5>
                                <p>No research groups match your current search criteria. Try adjusting your filters.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Group Modal -->
    <div class="modal fade" id="addGroupModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus me-2"></i>Add New Research Group</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_group">
                        
                        <div class="mb-3">
                            <label for="group_name" class="form-label">Group Name</label>
                            <input type="text" class="form-control" id="group_name" name="group_name" required>
                        </div>
                        
                        
                        
                        <div class="mb-3">
                            <label for="advisor_id" class="form-label">Advisor</label>
                            <select class="form-select" id="advisor_id" name="advisor_id">
                                <option value="">Select Advisor (Optional for Title Hearing)</option>
                                <?php foreach ($advisors as $advisor): ?>
                                    <option value="<?php echo $advisor['id']; ?>"><?php echo htmlspecialchars($advisor['full_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="stage" class="form-label">Stage</label>
                            <select class="form-select" id="stage" name="stage" required>
                                <option value="">Select Stage</option>
                                <option value="title_hearing">Title Hearing</option>
                                <option value="proposal_defense">Proposal Defense</option>
                                <option value="final_defense">Final Defense</option>
                            </select>
                        </div>
                        <div class="mb-3" id="researchTypeContainer" style="display: none;">
                            <label for="research_type" class="form-label">Research Type</label>
                            <select class="form-select" id="research_type" name="research_type">
                                <option value="">Select Research Type</option>
                                <option value="DEVELOPMENTAL RESEARCH">DEVELOPMENTAL RESEARCH</option>
                                <option value="MIXED METHOD RESEARCH">MIXED METHOD RESEARCH</option>
                                <option value="QUALITATIVE RESEARCH">QUALITATIVE RESEARCH</option>
                                <option value="QUANTITATIVE RESEARCH">QUANTITATIVE RESEARCH</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Group</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Group Modal -->
    <div class="modal fade" id="editGroupModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Research Group</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit_group">
                        <input type="hidden" name="group_id" id="edit_group_id">
                        
                        <div class="mb-3">
                            <label for="edit_group_name" class="form-label">Group Name</label>
                            <input type="text" class="form-control" id="edit_group_name" name="edit_group_name" required>
                        </div>
                        
                        
                        
                        <div class="mb-3">
                            <label for="edit_advisor_id" class="form-label">Advisor</label>
                            <select class="form-select" id="edit_advisor_id" name="edit_advisor_id">
                                <option value="">Select Advisor (Optional for Title Hearing)</option>
                                <?php foreach ($advisors as $advisor): ?>
                                    <option value="<?php echo $advisor['id']; ?>"><?php echo htmlspecialchars($advisor['full_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="edit_stage" class="form-label">Stage</label>
                            <select class="form-select" id="edit_stage" name="edit_stage" required>
                                <option value="">Select Stage</option>
                                <option value="title_hearing">Title Hearing</option>
                                <option value="proposal">Proposal</option>
                                <option value="final_defense">Final Defense</option>
                                <option value="completed">Completed</option>
                            </select>
                        </div>
                        <div class="mb-3" id="editResearchTypeContainer" style="display: none;">
                            <label for="edit_research_type" class="form-label">Research Type</label>
                            <select class="form-select" id="edit_research_type" name="edit_research_type">
                                <option value="">Select Research Type</option>
                                <option value="DEVELOPMENTAL RESEARCH">DEVELOPMENTAL RESEARCH</option>
                                <option value="MIXED METHOD RESEARCH">MIXED METHOD RESEARCH</option>
                                <option value="QUALITATIVE RESEARCH">QUALITATIVE RESEARCH</option>
                                <option value="QUANTITATIVE RESEARCH">QUANTITATIVE RESEARCH</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Group</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Courses data for department filtering
        const coursesData = <?php echo json_encode($courses); ?>;
        
        // Handle department change for program filtering
        function handleDepartmentChange(departmentSelect, programSelect) {
            const selectedDeptId = departmentSelect.value;
            
            // Clear program options
            programSelect.innerHTML = '<option value="">Select Program</option>';
            
            if (selectedDeptId) {
                // Filter courses by department
                const filteredCourses = coursesData.filter(course => course.department_id == selectedDeptId);
                
                // Add filtered courses to program dropdown
                filteredCourses.forEach(course => {
                    const option = document.createElement('option');
                    option.value = course.id;
                    option.textContent = `${course.course_code} - ${course.course_name}`;
                    programSelect.appendChild(option);
                });
                
                programSelect.disabled = false;
            } else {
                programSelect.innerHTML = '<option value="">Select Department First</option>';
                programSelect.disabled = true;
            }
        }
        
        // Add event listeners for department changes
        const addDept = document.getElementById('department_id');
        if (addDept) {
            addDept.addEventListener('change', function() {
                handleDepartmentChange(this, document.getElementById('program_id'));
            });
        }
        
        const editDept = document.getElementById('edit_department_id');
        if (editDept) {
            editDept.addEventListener('change', function() {
                handleDepartmentChange(this, document.getElementById('edit_program_id'));
            });
        }

        function editGroup(group) {
            document.getElementById('edit_group_id').value = group.id;
            document.getElementById('edit_group_name').value = group.group_name;
            
            
            document.getElementById('edit_advisor_id').value = group.advisor_id || '';
            document.getElementById('edit_stage').value = group.stage;
            document.getElementById('edit_stage').dispatchEvent(new Event('change'));
            const editRt = document.getElementById('edit_research_type');
            if (editRt) {
                editRt.value = group.research_type || '';
            }
            
            new bootstrap.Modal(document.getElementById('editGroupModal')).show();
        }

        function deleteGroup(groupId, groupName) {
            if (confirm(`Are you sure you want to delete the group "${groupName}"? This action cannot be undone.`)) {
                // Create a form to submit the delete request
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_group">
                    <input type="hidden" name="group_id" value="${groupId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        // Form validation for advisor requirement
        document.getElementById('stage').addEventListener('change', function() {
            const advisorSelect = document.getElementById('advisor_id');
            const rtContainer = document.getElementById('researchTypeContainer');
            const rtSelect = document.getElementById('research_type');
            if (this.value === 'title_hearing') {
                advisorSelect.removeAttribute('required');
                rtContainer.style.display = 'none';
                rtSelect.removeAttribute('required');
                rtSelect.value = '';
            } else {
                advisorSelect.setAttribute('required', 'required');
                if (this.value === 'proposal_defense') {
                    rtContainer.style.display = '';
                    rtSelect.removeAttribute('required');
                } else {
                    rtContainer.style.display = 'none';
                    rtSelect.removeAttribute('required');
                    rtSelect.value = '';
                }
            }
        });

        document.getElementById('edit_stage').addEventListener('change', function() {
            const advisorSelect = document.getElementById('edit_advisor_id');
            const rtContainer = document.getElementById('editResearchTypeContainer');
            const rtSelect = document.getElementById('edit_research_type');
            if (this.value === 'title_hearing') {
                advisorSelect.removeAttribute('required');
                rtContainer.style.display = 'none';
                rtSelect.removeAttribute('required');
                rtSelect.value = '';
            } else {
                advisorSelect.setAttribute('required', 'required');
                if (this.value === 'proposal_defense' || this.value === 'proposal') {
                    rtContainer.style.display = '';
                    rtSelect.removeAttribute('required');
                } else {
                    rtContainer.style.display = 'none';
                    rtSelect.removeAttribute('required');
                    rtSelect.value = '';
                }
            }
        });

        // Search and Filter Functionality
        function filterTable() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            const departmentFilter = document.getElementById('departmentFilter').value;
            const stageFilter = document.getElementById('stageFilter').value;
            const table = document.getElementById('groupsTable');
            const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
            const noResultsMessage = document.getElementById('noResultsMessage');
            let visibleCount = 0;

            for (let i = 0; i < rows.length; i++) {
                const row = rows[i];
                const searchData = row.getAttribute('data-search') || '';
                const department = row.getAttribute('data-department') || '';
                const stage = row.getAttribute('data-stage') || '';

                let showRow = true;

                // Apply search filter
                if (searchTerm && !searchData.includes(searchTerm)) {
                    showRow = false;
                }

                // Apply department filter
                if (departmentFilter && department !== departmentFilter) {
                    showRow = false;
                }

                // Apply stage filter
                if (stageFilter && stage !== stageFilter) {
                    showRow = false;
                }

                if (showRow) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            }

            // Update group count
            document.getElementById('groupCount').textContent = visibleCount;

            // Show/hide no results message
            if (visibleCount === 0 && rows.length > 0) {
                table.style.display = 'none';
                noResultsMessage.style.display = 'block';
            } else {
                table.style.display = '';
                noResultsMessage.style.display = 'none';
            }
        }

        // Clear all filters
        function clearFilters() {
            document.getElementById('searchInput').value = '';
            document.getElementById('departmentFilter').value = '';
            document.getElementById('stageFilter').value = '';
            filterTable();
        }

        // Event listeners for filters
        document.getElementById('searchInput').addEventListener('input', filterTable);
        document.getElementById('departmentFilter').addEventListener('change', filterTable);
        document.getElementById('stageFilter').addEventListener('change', filterTable);
        document.getElementById('clearFilters').addEventListener('click', clearFilters);

        // Add some CSS for better mobile responsiveness
        function adjustFiltersForMobile() {
            const filters = document.querySelector('.card-header .d-flex:last-child');
            if (window.innerWidth <= 768) {
                filters.classList.remove('d-flex');
                filters.classList.add('d-grid');
                filters.style.gap = '10px';
                filters.style.gridTemplateColumns = '1fr 1fr';
                
                // Make search input full width on mobile
                const searchGroup = document.querySelector('.input-group');
                searchGroup.style.width = '100%';
                searchGroup.style.gridColumn = '1 / -1';
            } else {
                filters.classList.remove('d-grid');
                filters.classList.add('d-flex');
                filters.style.gridTemplateColumns = '';
                filters.style.gridColumn = '';
                
                // Reset search input width
                const searchGroup = document.querySelector('.input-group');
                searchGroup.style.width = '250px';
            }
        }

        // Call on load and resize
        window.addEventListener('load', adjustFiltersForMobile);
        window.addEventListener('resize', adjustFiltersForMobile);
        </script>
</body>
</html>