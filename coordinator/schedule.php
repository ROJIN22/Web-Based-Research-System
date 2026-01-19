<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/session_tracker.php');

if (isset($_SESSION['user_id'])) {
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get current coordinator's information
$stmt = $conn->prepare("SELECT full_name, coordinator_course FROM users WHERE id = ? AND role = 'coordinator'");
$stmt->execute([$_SESSION['user_id']]);
$coordinator_data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$coordinator_data) {
    die("Coordinator data not found. Please contact the administrator.");
}

$coordinator_course_value = $coordinator_data['coordinator_course'] ?? null;
$coordinator_name = $coordinator_data['full_name'] ?? 'Coordinator';

// FIXED: Check if coordinator_course is a course ID (number) or course code (text)
$course_filter = "";
$course_params = [];
$course_display_name = "";

if (!empty($coordinator_course_value)) {
    // Check if it's numeric (course ID) or text (course code)
    if (is_numeric($coordinator_course_value)) {
        // It's a course ID - get the course code
        $course_stmt = $conn->prepare("SELECT course_code, course_name FROM courses WHERE id = ?");
        $course_stmt->execute([$coordinator_course_value]);
        $course_info = $course_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($course_info) {
            $course_display_name = $course_info['course_code'];
            $course_filter = " AND c.id = ?";
            $course_params = [$coordinator_course_value];
        }
    } else {
        // It's a course code - use it directly
        $course_display_name = $coordinator_course_value;
        $course_filter = " AND c.course_code = ?";
        $course_params = [$coordinator_course_value];
    }
} else {
    die("You must be assigned to a course to access this module.");
}

// Get filter parameters
$search_filter = $_GET['search'] ?? '';
$department_filter = $_GET['department'] ?? '';
$stage_filter = $_GET['stage'] ?? '';

// Build additional filters
$additional_filters = [];
$additional_params = [];

if (!empty($search_filter)) {
    $additional_filters[] = "(rg.group_name LIKE ? OR rg.research_title LIKE ? OR u.full_name LIKE ?)";
    $search_param = "%$search_filter%";
    $additional_params = array_merge($additional_params, [$search_param, $search_param, $search_param]);
}

if (!empty($department_filter)) {
    $additional_filters[] = "c.course_code = ?";
    $additional_params[] = $department_filter;
}

if (!empty($stage_filter)) {
    $additional_filters[] = "ds.defense_type = ?";
    $additional_params[] = $stage_filter;
}

$additional_filter_sql = !empty($additional_filters) ? " AND " . implode(" AND ", $additional_filters) : "";

// Get available departments for filter dropdown
try {
    $dept_query = "
        SELECT DISTINCT c.course_code, c.course_name 
        FROM courses c 
        INNER JOIN users u ON c.id = u.course_id 
        WHERE 1=1 $course_filter
    ";
    $dept_stmt = $conn->prepare($dept_query);
    $dept_stmt->execute($course_params);
    $departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $departments = [];
}

// FIXED: Get all defense schedules for groups under this coordinator's course
try {
    $schedule_query = "
        SELECT 
            ds.*,
            rg.group_name,
            rg.research_title,
            u.full_name as leader_name,
            c.course_name,
            c.course_code,
            GROUP_CONCAT(DISTINCT pu.full_name SEPARATOR ', ') as panelists,
            CASE 
                WHEN ds.defense_date < CURRENT_DATE THEN 'completed'
                WHEN ds.defense_date = CURRENT_DATE THEN 'today'
                ELSE 'upcoming'
            END as schedule_status,
            CASE 
                WHEN ds.defense_result = 'passed' THEN 'success'
                WHEN ds.defense_result = 'failed' THEN 'failed'
                WHEN ds.defense_date < CURRENT_DATE THEN 'completed'
                ELSE 'pending'
            END as result_status
        FROM defense_schedules ds
        INNER JOIN research_groups rg ON ds.group_id = rg.id
        INNER JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
        INNER JOIN users u ON gm.user_id = u.id
        INNER JOIN courses c ON u.course_id = c.id
        LEFT JOIN panel_assignments pa ON ds.id = pa.defense_id
        LEFT JOIN users pu ON pa.panelist_id = pu.id
        WHERE 1=1
        $course_filter
        $additional_filter_sql
        GROUP BY ds.id
        ORDER BY ds.defense_date DESC, ds.defense_time ASC
    ";
    
    $all_params = array_merge($course_params, $additional_params);
    $stmt = $conn->prepare($schedule_query);
    $stmt->execute($all_params);
    $schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Schedule query error: " . $e->getMessage());
    $schedules = [];
}

// Separate schedules by status
$upcoming_schedules = array_filter($schedules, function($schedule) {
    return in_array($schedule['schedule_status'], ['upcoming', 'today']);
});

$past_schedules = array_filter($schedules, function($schedule) {
    return $schedule['schedule_status'] === 'completed';
});

// Count statistics
$stats = [
    'total_schedules' => count($schedules),
    'upcoming_schedules' => count($upcoming_schedules),
    'completed_schedules' => count($past_schedules),
    'todays_schedules' => count(array_filter($schedules, fn($s) => $s['schedule_status'] === 'today'))
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defense Schedules - <?php echo htmlspecialchars($course_display_name); ?> Coordinator</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --royal-blue: #1E40AF;
            --bright-yellow: #FBBF24;
            --crisp-white: #FFFFFF;
            --light-gray: #F8FAFC;
            --border-gray: #E5E7EB;
            --text-dark: #111827;
            --text-gray: #6B7280;
            --success-green: #10B981;
            --warning-orange: #F97316;
            --error-red: #EF4444;
            --shadow-light: 0 1px 3px rgba(0, 0, 0, 0.1);
            --shadow-medium: 0 4px 6px rgba(0, 0, 0, 0.1);
            --shadow-large: 0 10px 15px rgba(0, 0, 0, 0.1);
            --transition-smooth: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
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
            line-height: 1.6;
        }

        .main-container {
            width: 100%;
            margin: 0 auto;
            padding: 2rem;
        }

        /* Enhanced Back Button */
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--crisp-white);
            color: var(--royal-blue);
            text-decoration: none;
            border-radius: 50px;
            border: 2px solid var(--royal-blue);
            font-weight: 600;
            transition: var(--transition-smooth);
            box-shadow: var(--shadow-medium);
            margin-bottom: 2rem;
        }

        .back-button:hover {
            background: var(--royal-blue);
            color: var(--crisp-white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-large);
        }

        /* Header Section */
        .page-header {
            background: var(--crisp-white);
            padding: 2rem;
            border-radius: 16px;
            box-shadow: var(--shadow-light);
            margin-bottom: 2rem;
            border-left: 4px solid var(--bright-yellow);
        }

        .page-header h1 {
            color: var(--royal-blue);
            font-weight: 700;
            font-size: 2rem;
            margin: 0;
        }

        .page-header .subtitle {
            color: var(--text-gray);
            font-size: 1.1rem;
            margin-top: 0.5rem;
        }

        /* Statistics Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--crisp-white);
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: var(--shadow-light);
            transition: var(--transition-smooth);
            border-left: 4px solid var(--royal-blue);
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        .stat-card.today {
            border-left-color: var(--warning-orange);
        }

        .stat-card.upcoming {
            border-left-color: var(--royal-blue);
        }

        .stat-card.completed {
            border-left-color: var(--success-green);
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--royal-blue);
            line-height: 1;
        }

        .stat-label {
            color: var(--text-gray);
            font-size: 0.9rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 0.5rem;
        }

        .stat-icon {
            font-size: 1.5rem;
            color: var(--bright-yellow);
            float: right;
        }

        /* Schedule Cards */
        .schedule-section {
            background: var(--crisp-white);
            border-radius: 16px;
            box-shadow: var(--shadow-light);
            margin-bottom: 2rem;
            overflow: hidden;
        }

        .section-header {
            background: var(--royal-blue);
            color: var(--crisp-white);
            padding: 1.5rem 2rem;
            border-bottom: 3px solid var(--bright-yellow);
        }

        .section-header h3 {
            margin: 0;
            font-weight: 700;
            font-size: 1.25rem;
        }

        .section-header i {
            color: var(--bright-yellow);
            margin-right: 0.5rem;
        }

        .schedule-card {
            border-bottom: 1px solid var(--border-gray);
            padding: 2rem;
            transition: var(--transition-smooth);
            position: relative;
        }

        .schedule-card:last-child {
            border-bottom: none;
        }

        .schedule-card:hover {
            background: var(--light-gray);
            transform: translateX(8px);
        }

        .schedule-card::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: var(--bright-yellow);
            transform: scaleY(0);
            transition: var(--transition-smooth);
        }

        .schedule-card:hover::before {
            transform: scaleY(1);
        }

        .schedule-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1rem;
        }

        .schedule-title {
            color: var(--royal-blue);
            font-weight: 700;
            font-size: 1.25rem;
            margin: 0;
        }

        .defense-type-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .defense-type-badge.titlehearing {
            background: var(--royal-blue);
            color: var(--crisp-white);
        }

        .defense-type-badge.proposal {
            background: var(--warning-orange);
            color: var(--crisp-white);
        }

        .defense-type-badge.final {
            background: var(--success-green);
            color: var(--crisp-white);
        }

        .schedule-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }

        .detail-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }

        .detail-item i {
            color: var(--royal-blue);
            width: 16px;
        }

        .detail-label {
            color: var(--text-gray);
            font-weight: 500;
        }

        .detail-value {
            color: var(--text-dark);
            font-weight: 600;
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-badge.success {
            background: var(--success-green);
            color: var(--crisp-white);
        }

        .status-badge.failed {
            background: var(--error-red);
            color: var(--crisp-white);
        }

        .status-badge.pending {
            background: var(--warning-orange);
            color: var(--crisp-white);
        }

        .status-badge.completed {
            background: var(--text-gray);
            color: var(--crisp-white);
        }

        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
            color: var(--text-gray);
        }

        .empty-state i {
            font-size: 3rem;
            color: var(--border-gray);
            margin-bottom: 1rem;
        }

        /* Filter Section Styles */
        .filter-section {
            background: var(--crisp-white);
            border-radius: 16px;
            box-shadow: var(--shadow-light);
            padding: 2rem;
            margin-bottom: 2rem;
            border-left: 4px solid var(--bright-yellow);
        }

        .filter-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
        }

        .filter-header h3 {
            color: var(--royal-blue);
            font-weight: 700;
            font-size: 1.25rem;
            margin: 0;
        }

        .filter-header i {
            color: var(--bright-yellow);
            font-size: 1.25rem;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .filter-label {
            font-weight: 600;
            color: var(--text-dark);
            font-size: 0.9rem;
        }

        .filter-input,
        .filter-select {
            padding: 0.75rem 1rem;
            border: 2px solid var(--border-gray);
            border-radius: 8px;
            font-size: 0.9rem;
            transition: var(--transition-smooth);
            background: var(--crisp-white);
        }

        .filter-input:focus,
        .filter-select:focus {
            outline: none;
            border-color: var(--royal-blue);
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
        }

        .filter-buttons {
            display: flex;
            gap: 0.5rem;
        }

        .btn-filter {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition-smooth);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-filter.primary {
            background: var(--royal-blue);
            color: var(--crisp-white);
        }

        .btn-filter.primary:hover {
            background: #1E3A8A;
            transform: translateY(-1px);
        }

        .btn-filter.secondary {
            background: var(--border-gray);
            color: var(--text-dark);
        }

        .btn-filter.secondary:hover {
            background: var(--text-gray);
            color: var(--crisp-white);
        }

        /* Modern Table Styles */
        .schedules-table-container {
            background: var(--crisp-white);
            border-radius: 16px;
            box-shadow: var(--shadow-light);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .table-header {
            background: var(--royal-blue);
            color: var(--crisp-white);
            padding: 1.5rem 2rem;
            border-bottom: 3px solid var(--bright-yellow);
        }

        .table-header h3 {
            margin: 0;
            font-weight: 700;
            font-size: 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .table-header i {
            color: var(--bright-yellow);
        }

        .schedules-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
        }

        .schedules-table th {
            background: var(--light-gray);
            color: var(--text-dark);
            font-weight: 700;
            padding: 1rem;
            text-align: left;
            border-bottom: 2px solid var(--border-gray);
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .schedules-table td {
            padding: 1.25rem 1rem;
            border-bottom: 1px solid var(--border-gray);
            vertical-align: top;
        }

        .schedules-table tbody tr {
            transition: var(--transition-smooth);
        }

        .schedules-table tbody tr:hover {
            background: var(--light-gray);
        }

        .table-group-name {
            font-weight: 700;
            color: var(--royal-blue);
            margin-bottom: 0.25rem;
        }

        .table-research-title {
            color: var(--text-gray);
            font-size: 0.85rem;
            line-height: 1.4;
        }

        .table-date-time {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .table-date {
            font-weight: 600;
            color: var(--text-dark);
        }

        .table-time {
            color: var(--text-gray);
            font-size: 0.85rem;
        }

        .table-venue {
            font-weight: 500;
            color: var(--text-dark);
        }

        .table-leader {
            font-weight: 600;
            color: var(--text-dark);
        }

        .table-course {
            font-weight: 500;
            color: var(--royal-blue);
            background: rgba(30, 64, 175, 0.1);
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            display: inline-block;
        }

        .table-panelists {
            color: var(--text-gray);
            font-size: 0.85rem;
            line-height: 1.4;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .filter-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }

            .filter-buttons {
                justify-content: flex-start;
            }
        }

        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .filter-section {
                padding: 1.5rem;
            }

            .schedules-table-container {
                overflow-x: auto;
            }

            .schedules-table {
                min-width: 800px;
            }
        }
    </style>
</head>
<body>
    <div class="main-container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <div class="page-header">
            <h1><i class="fas fa-calendar-alt me-2"></i>Defense Schedules</h1>
            <p class="subtitle">Track and monitor defense schedules for <?php echo htmlspecialchars($course_display_name); ?> groups</p>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <div class="filter-header">
                <i class="fas fa-filter"></i>
                <h3>Filter Defense Schedules</h3>
            </div>
            <form method="GET" action="" class="filter-form" id="filterForm">
                <div class="filter-grid">
                    <div class="filter-group">
                        <label class="filter-label" for="search">Search</label>
                        <input type="text" id="search" name="search" class="filter-input" 
                               placeholder="Search by group name, research title, or leader name..." 
                               value="<?php echo htmlspecialchars($search_filter); ?>">
                    </div>

                    <div class="filter-group">
                        <label class="filter-label" for="department">Course</label>
                        <select id="department" name="department" class="filter-select" onchange="autoSubmitFilter()">
                            <option value="">All Courses</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo htmlspecialchars($dept['course_code']); ?>" 
                                    <?php echo $department_filter === $dept['course_code'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['course_code']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label class="filter-label" for="stage">Defense Stage</label>
                        <select id="stage" name="stage" class="filter-select" onchange="autoSubmitFilter()">
                            <option value="">All Stages</option>
                            <option value="title_hearing" <?php echo $stage_filter === 'title_hearing' ? 'selected' : ''; ?>>Title Hearing</option>
                            <option value="proposal" <?php echo $stage_filter === 'proposal' ? 'selected' : ''; ?>>Proposal Defense</option>
                            <option value="final" <?php echo $stage_filter === 'final' ? 'selected' : ''; ?>>Final Defense</option>
                        </select>
                    </div>

                    <div class="filter-buttons">
                        <a href="schedule.php" class="btn-filter secondary">
                            <i class="fas fa-times"></i>
                            Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_schedules']; ?></div>
                <div class="stat-label">Total Schedules</div>
                <i class="fas fa-calendar-check stat-icon"></i>
            </div>

            <div class="stat-card today">
                <div class="stat-number"><?php echo $stats['todays_schedules']; ?></div>
                <div class="stat-label">Today's Defenses</div>
                <i class="fas fa-clock stat-icon"></i>
            </div>

            <div class="stat-card upcoming">
                <div class="stat-number"><?php echo $stats['upcoming_schedules']; ?></div>
                <div class="stat-label">Upcoming</div>
                <i class="fas fa-calendar-plus stat-icon"></i>
            </div>

            <div class="stat-card completed">
                <div class="stat-number"><?php echo $stats['completed_schedules']; ?></div>
                <div class="stat-label">Completed</div>
                <i class="fas fa-check-circle stat-icon"></i>
            </div>
        </div>

        <!-- Defense Schedules Table -->
        <?php if (!empty($schedules)): ?>
            <div class="schedules-table-container">
                <div class="table-header">
                    <h3><i class="fas fa-table"></i>Defense Schedules Overview</h3>
                </div>
                <table class="schedules-table">
                    <thead>
                        <tr>
                            <th>Group & Research</th>
                            <th>Date & Time</th>
                            <th>Venue</th>
                            <th>Leader</th>
                            <th>Course</th>
                            <th>Defense Type</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($schedules as $schedule): ?>
                            <tr>
                                <td>
                                    <div class="table-group-name"><?php echo htmlspecialchars($schedule['group_name']); ?></div>
                                    <div class="table-research-title"><?php echo htmlspecialchars($schedule['research_title'] ?? 'No title specified'); ?></div>
                                </td>
                                <td>
                                    <div class="table-date-time">
                                        <div class="table-date"><?php echo date('M j, Y', strtotime($schedule['defense_date'])); ?></div>
                                        <div class="table-time"><?php echo $schedule['defense_time'] ? date('g:i A', strtotime($schedule['defense_time'])) : 'TBA'; ?></div>
                                    </div>
                                </td>
                                <td>
                                    <div class="table-venue"><?php echo htmlspecialchars($schedule['venue'] ?? 'TBA'); ?></div>
                                </td>
                                <td>
                                    <div class="table-leader"><?php echo htmlspecialchars($schedule['leader_name']); ?></div>
                                </td>
                                <td>
                                    <span class="table-course"><?php echo htmlspecialchars($schedule['course_code']); ?></span>
                                </td>
                                <td>
                                    <span class="defense-type-badge <?php echo strtolower($schedule['defense_type']); ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $schedule['defense_type'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="status-badge <?php echo $schedule['result_status']; ?>">
                                        <?php
                                        switch($schedule['result_status']) {
                                            case 'success':
                                                echo 'PASSED';
                                                break;
                                            case 'failed':
                                                echo 'FAILED';
                                                break;
                                            case 'pending':
                                                echo $schedule['schedule_status'] === 'today' ? 'TODAY' : 'PENDING';
                                                break;
                                            default:
                                                echo 'COMPLETED';
                                                break;
                                        }
                                        ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- Empty State -->
        <?php if (empty($schedules)): ?>
            <div class="schedule-section">
                <div class="empty-state">
                    <i class="fas fa-calendar-times"></i>
                    <h3>No Defense Schedules Found</h3>
                    <p>
                        <?php if (!empty($search_filter) || !empty($department_filter) || !empty($stage_filter)): ?>
                            No schedules match your current filter criteria. Try adjusting your filters or <a href="schedule.php">clear all filters</a>.
                        <?php else: ?>
                            There are currently no defense schedules for groups under your coordination.
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function autoSubmitFilter() {
            document.getElementById('filterForm').submit();
        }

        // Optional: Add debounced search functionality
        let searchTimeout;
        document.getElementById('search').addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                document.getElementById('filterForm').submit();
            }, 500); // Wait 500ms after user stops typing
        });
    </script>
</body>
</html>
