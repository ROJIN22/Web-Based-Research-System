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

// Get current coordinator's information and course assignment
$stmt = $conn->prepare("SELECT full_name, coordinator_course FROM users WHERE id = ? AND role = 'coordinator'");
$stmt->execute([$_SESSION['user_id']]);
$coordinator_data = $stmt->fetch(PDO::FETCH_ASSOC);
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
}

// Handle search and filter parameters
$search_query = $_GET['search'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$sort_by = $_GET['sort_by'] ?? 'date_desc';

// Build additional filters
$additional_filters = [];
$additional_params = [];

if (!empty($search_query)) {
    $additional_filters[] = "(rg.group_name LIKE ? OR u.full_name LIKE ?)";
    $additional_params[] = "%$search_query%";
    $additional_params[] = "%$search_query%";
}

if (!empty($date_from)) {
    $additional_filters[] = "DATE(sts.coordinator_approval_date) >= ?";
    $additional_params[] = $date_from;
}

if (!empty($date_to)) {
    $additional_filters[] = "DATE(sts.coordinator_approval_date) <= ?";
    $additional_params[] = $date_to;
}

$additional_filter_sql = !empty($additional_filters) ? " AND " . implode(" AND ", $additional_filters) : "";

// Handle sorting
$order_by = "ORDER BY sts.coordinator_approval_date DESC";
switch ($sort_by) {
    case 'date_asc':
        $order_by = "ORDER BY sts.coordinator_approval_date ASC";
        break;
    case 'date_desc':
        $order_by = "ORDER BY sts.coordinator_approval_date DESC";
        break;
    case 'group_name':
        $order_by = "ORDER BY rg.group_name ASC";
        break;
    case 'leader_name':
        $order_by = "ORDER BY u.full_name ASC";
        break;
}

// Modified WHERE clause to show coordinator approved titles regardless of exact stage
$where_clause = "WHERE sts.approval_status = 'coordinator_approved' AND sts.coordinator_approval_date IS NOT NULL";
if ($course_filter) {
    $where_clause .= $course_filter;
}
if ($additional_filter_sql) {
    $where_clause .= $additional_filter_sql;
}

// Query for endorsed titles - Limited to 5 results, made research info optional
$query = "
    SELECT 
        sts.group_id,
        rg.group_name,
        rg.stage,
        COUNT(sts.id) as title_count,
        MIN(sts.created_at) as submission_date,
        sts.approval_status,
        sts.coordinator_comments,
        sts.coordinator_approval_date,
        u.full_name as leader_name,
        c.course_name,
        c.course_code
    FROM student_title_submissions sts
    JOIN research_groups rg ON sts.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    LEFT JOIN student_research_info sri ON sts.group_id = sri.group_id 
          AND sts.submission_order = sri.title_order
    $where_clause
    GROUP BY sts.group_id, rg.group_name, rg.stage, sts.approval_status, 
             sts.coordinator_comments, sts.coordinator_approval_date, u.full_name, 
             c.course_name, c.course_code
    $order_by
    LIMIT 5
";

$all_params = array_merge($course_params, $additional_params);
$stmt = $conn->prepare($query);
$stmt->execute($all_params);
$endorsed_titles = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics for endorsed titles only
$stats_query = "
    SELECT 
        COUNT(*) as total_endorsed,
        COUNT(CASE WHEN sri.author_statements IS NOT NULL 
                   AND sri.bibliographic_entries IS NOT NULL 
                   AND sri.subject_topics IS NOT NULL THEN 1 END) as with_research_details,
        COUNT(CASE WHEN DATE(sts.coordinator_approval_date) = CURDATE() THEN 1 END) as endorsed_today
    FROM student_title_submissions sts
    JOIN research_groups rg ON sts.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    LEFT JOIN student_research_info sri ON sts.group_id = sri.group_id 
          AND sts.submission_order = sri.title_order
    WHERE sts.approval_status = 'coordinator_approved'
    $course_filter
";

$stats_stmt = $conn->prepare($stats_query);
$stats_stmt->execute($course_params);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

// Get individual titles for each group
$group_titles = [];
foreach ($endorsed_titles as $submission) {
    $titles_query = "
        SELECT sts.title, sts.submission_order, sri.author_statements, 
               sri.bibliographic_entries, sri.subject_topics
        FROM student_title_submissions sts
        LEFT JOIN student_research_info sri ON sts.group_id = sri.group_id 
              AND sts.submission_order = sri.title_order
        WHERE sts.group_id = ?
        ORDER BY sts.submission_order ASC
    ";
    $titles_stmt = $conn->prepare($titles_query);
    $titles_stmt->execute([$submission['group_id']]);
    $group_titles[$submission['group_id']] = $titles_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get status display text
function getStatusDisplayText($status) {
    switch ($status) {
        case 'coordinator_approved':
            return 'ENDORSED by Subject Teacher';
        default:
            return strtoupper(str_replace('_', ' ', $status));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Endorsed Titles Backlog - Subject Teacher Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1E40AF;
            --light-blue: #1E40AF;
            --primary-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --border-color: #e2e8f0;
            --text-dark: #1f2937;
            --text-muted: #6b7280;
            --success-green: #10b981;
            --endorsed-color: #059669;
            --shadow-light: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-medium: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --shadow-large: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: var(--light-gray);
            font-family: 'Inter', sans-serif;
            color: var(--text-dark);
            line-height: 1.6;
        }

        /* Back to Dashboard Button */
        .back-to-dashboard {
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1000;
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            color: var(--pure-white);
            padding: 12px 20px;
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            box-shadow: var(--shadow-medium);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-to-dashboard:hover {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-large);
        }

        /* Main Container */
        .container-fluid {
            padding: 80px 20px 20px;
        }

        .main-content {
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            color: var(--pure-white);
            padding: 30px;
            border-radius: 20px;
            margin-bottom: 30px;
            box-shadow: var(--shadow-medium);
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .page-subtitle {
            font-size: 1.1rem;
            margin: 10px 0 0;
            opacity: 0.9;
        }

        /* Statistics Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 25px;
            box-shadow: var(--shadow-light);
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-medium);
        }

        .stat-card.endorsed {
            border-left: 5px solid var(--endorsed-color);
        }

        .stat-card.research {
            border-left: 5px solid var(--success-green);
        }

        .stat-card.today {
            border-left: 5px solid var(--primary-yellow);
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stat-label {
            color: var(--text-muted);
            font-weight: 500;
        }

        .stat-icon {
            float: right;
            font-size: 2rem;
            opacity: 0.3;
        }

        /* Search and Filter Section */
        .search-filter-section {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: var(--shadow-light);
            border: 1px solid var(--border-color);
        }

        .search-filter-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            color: var(--primary-blue);
        }

        .search-filter-header h5 {
            margin: 0;
            font-weight: 600;
        }

        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 8px;
            font-size: 0.9rem;
        }

        .search-input,
        .filter-select,
        .date-input {
            padding: 12px 15px;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            background: var(--pure-white);
        }

        .search-input:focus,
        .filter-select:focus,
        .date-input:focus {
            outline: none;
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
        }

        .filter-buttons {
            display: flex;
            gap: 10px;
        }

        .btn-filter,
        .btn-clear {
            padding: 12px 20px;
            border-radius: 10px;
            font-weight: 600;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
        }

        .btn-filter {
            background: var(--primary-blue);
            color: var(--pure-white);
        }

        .btn-filter:hover {
            background: var(--light-blue);
            color: var(--pure-white);
        }

        .btn-clear {
            background: #6b7280;
            color: var(--pure-white);
        }

        .btn-clear:hover {
            background: #4b5563;
            color: var(--pure-white);
        }

        /* Results Header */
        .results-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding: 15px 20px;
            background: var(--pure-white);
            border-radius: 10px;
            box-shadow: var(--shadow-light);
        }

        .results-count {
            font-weight: 600;
            color: var(--text-dark);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: var(--pure-white);
            border-radius: 15px;
            box-shadow: var(--shadow-light);
        }

        .empty-state i {
            color: var(--text-muted);
            margin-bottom: 20px;
        }

        /* Title Cards */
        .title-card {
            background: var(--pure-white);
            border-radius: 15px;
            margin-bottom: 25px;
            box-shadow: var(--shadow-light);
            border: 1px solid var(--endorsed-color);
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .title-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-medium);
        }

        .title-header {
            background: linear-gradient(135deg, var(--endorsed-color) 0%, var(--success-green) 100%);
            color: var(--pure-white);
            padding: 20px;
        }

        .title-header h5 {
            margin: 0;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .group-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 10px;
            font-size: 0.9rem;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 5px;
            opacity: 0.9;
        }

        .status-badges {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 8px;
        }

        .status-badge {
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 6px;
            background: var(--endorsed-color);
            color: var(--pure-white);
        }

        .title-count-badge {
            background: rgba(255, 255, 255, 0.2);
            color: var(--pure-white);
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .title-body {
            padding: 25px;
        }

        /* Individual Title Cards */
        .titles-grid {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .individual-title-card {
            border: 2px solid var(--border-color);
            border-radius: 12px;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .individual-title-card:hover {
            box-shadow: 0 8px 25px rgba(30, 64, 175, 0.15);
            border-color: var(--primary-blue);
        }

        .title-card-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            padding: 15px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .title-card-header:hover {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 100%);
        }

        .title-main-info {
            display: flex;
            align-items: center;
            gap: 15px;
            flex: 1;
        }

        .title-number-badge {
            background: var(--primary-yellow);
            color: var(--primary-blue);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.1rem;
            box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
            flex-shrink: 0;
        }

        .title-text {
            flex: 1;
        }

        .title-heading {
            color: var(--pure-white);
            margin: 0;
            font-size: 1rem;
            font-weight: 600;
            line-height: 1.4;
        }

        .dropdown-toggle {
            background: rgba(255, 255, 255, 0.2);
            border: 2px solid rgba(255, 255, 255, 0.3);
            color: var(--pure-white);
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .dropdown-toggle:hover {
            background: rgba(255, 255, 255, 0.3);
            border-color: rgba(255, 255, 255, 0.5);
        }

        .dropdown-toggle i {
            transition: transform 0.3s ease;
        }

        .dropdown-toggle.collapsed i {
            transform: rotate(-90deg);
        }

        .research-information {
            background: linear-gradient(135deg, var(--light-gray) 0%, var(--pure-white) 100%);
            border-top: 1px solid var(--border-color);
        }

        .research-content {
            padding: 20px;
        }

        .research-info-item {
            background: var(--pure-white);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            border-left: 4px solid var(--primary-blue);
        }

        .research-info-item:last-child {
            margin-bottom: 0;
        }

        .research-info-label {
            font-weight: 600;
            color: var(--primary-blue);
            font-size: 0.9rem;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .research-info-text {
            color: var(--text-dark);
            line-height: 1.6;
            font-size: 0.95rem;
        }

        /* Section Headers */
        .section-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--border-color);
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .filter-row {
                grid-template-columns: 1fr;
                gap: 20px;
            }

            .filter-buttons {
                justify-content: center;
            }
        }

        @media (max-width: 768px) {
            .container-fluid {
                padding: 80px 10px 20px;
            }

            .page-title {
                font-size: 2rem;
            }

            .stats-container {
                grid-template-columns: 1fr;
            }

            .group-meta {
                flex-direction: column;
                gap: 8px;
            }

            .status-badges {
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <!-- Back to Dashboard Button -->
    <a href="dashboard.php" class="back-to-dashboard">
        <i class="fas fa-arrow-left"></i>
        <span>Back to Dashboard</span>
    </a>

    <!-- Main Content -->
    <div class="container-fluid">
        <div class="main-content">
            <!-- Page Header -->
            <div class="page-header">
                <h1 class="page-title">
                    <i class="fas fa-check-double"></i>
                    Endorsed Titles Backlog
                </h1>
                <p class="page-subtitle">
                    Top 5 endorsed research titles with complete research details for <?php echo htmlspecialchars($course_display_name); ?> students
                </p>
            </div>

            <!-- Statistics Cards -->
            <div class="stats-container">
                <div class="stat-card endorsed">
                    <div class="stat-number" style="color: var(--endorsed-color);"><?php echo $stats['total_endorsed']; ?></div>
                    <div class="stat-label">Total Endorsed Titles</div>
                    <i class="fas fa-check-circle stat-icon"></i>
                </div>

                <div class="stat-card research">
                    <div class="stat-number" style="color: var(--success-green);"><?php echo $stats['with_research_details']; ?></div>
                    <div class="stat-label">With Research Details</div>
                    <i class="fas fa-microscope stat-icon"></i>
                </div>

                <div class="stat-card today">
                    <div class="stat-number" style="color: var(--primary-yellow);"><?php echo $stats['endorsed_today']; ?></div>
                    <div class="stat-label">Endorsed Today</div>
                    <i class="fas fa-calendar-check stat-icon"></i>
                </div>
            </div>

            <!-- Search and Filter Section -->
            <div class="search-filter-section">
                <div class="search-filter-header">
                    <i class="fas fa-search"></i>
                    <h5>Search & Filter Endorsed Titles</h5>
                </div>
                <form method="GET" action="">
                    <div class="filter-row">
                        <div class="filter-group">
                            <label class="filter-label">Search by Group or Leader Name</label>
                            <input type="text" name="search" class="search-input" 
                                   placeholder="Enter group name or leader name..." 
                                   value="<?php echo htmlspecialchars($search_query); ?>">
                        </div>

                        <div class="filter-group">
                            <label class="filter-label">From Date</label>
                            <input type="date" name="date_from" class="date-input" 
                                   value="<?php echo htmlspecialchars($date_from); ?>">
                        </div>

                        <div class="filter-group">
                            <label class="filter-label">To Date</label>
                            <input type="date" name="date_to" class="date-input" 
                                   value="<?php echo htmlspecialchars($date_to); ?>">
                        </div>

                        <div class="filter-group">
                            <label class="filter-label">Sort By</label>
                            <select name="sort_by" class="filter-select">
                                <option value="date_desc" <?php echo $sort_by === 'date_desc' ? 'selected' : ''; ?>>Latest First</option>
                                <option value="date_asc" <?php echo $sort_by === 'date_asc' ? 'selected' : ''; ?>>Oldest First</option>
                                <option value="group_name" <?php echo $sort_by === 'group_name' ? 'selected' : ''; ?>>Group Name</option>
                                <option value="leader_name" <?php echo $sort_by === 'leader_name' ? 'selected' : ''; ?>>Leader Name</option>
                            </select>
                        </div>

                        <div class="filter-buttons">
                            <button type="submit" class="btn-filter">
                                <i class="fas fa-search"></i>
                                Filter
                            </button>
                            <a href="title_backlog.php" class="btn-clear">
                                <i class="fas fa-times"></i>
                                Clear
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Results Header -->
            <div class="results-header">
                <div class="results-count">
                    Showing <strong><?php echo count($endorsed_titles); ?></strong> of top 5 endorsed titles with research details
                    <?php if (!empty($search_query) || !empty($date_from) || !empty($date_to)): ?>
                        with applied filters
                    <?php endif; ?>
                </div>
            </div>

            <?php if (empty($endorsed_titles)): ?>
                <!-- Empty State -->
                <div class="empty-state">
                    <i class="fas fa-clipboard-check" style="font-size: 4rem;"></i>
                    <h4>No Endorsed Titles Found</h4>
                    <p>No endorsed titles with complete research details match your search criteria.</p>
                </div>
            <?php else: ?>
                <!-- Title Submissions -->
                <?php foreach ($endorsed_titles as $index => $submission): ?>
                    <div class="title-card">
                        <div class="title-header">
                            <div style="flex: 1;">
                                <h5>
                                    <span class="badge bg-light text-dark me-2"><?php echo $index + 1; ?></span>
                                    <i class="fas fa-users"></i>
                                    <?php echo htmlspecialchars($submission['group_name']); ?>
                                </h5>
                                <div class="group-meta">
                                    <div class="meta-item">
                                        <i class="fas fa-user-graduate"></i>
                                        <span>Leader: <?php echo htmlspecialchars($submission['leader_name']); ?></span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-graduation-cap"></i>
                                        <span><?php echo htmlspecialchars($submission['course_code']); ?></span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-calendar"></i>
                                        <span>Endorsed: <?php echo date('M j, Y', strtotime($submission['coordinator_approval_date'])); ?></span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-layer-group"></i>
                                        <span><?php echo $submission['title_count']; ?> titles</span>
                                    </div>
                                </div>
                            </div>
                            <div class="status-badges">
                                <span class="status-badge">
                                    <i class="fas fa-check-double"></i>
                                    <?php echo getStatusDisplayText($submission['approval_status']); ?>
                                </span>
                                <span class="title-count-badge">
                                    <?php echo $submission['title_count']; ?> Title<?php echo $submission['title_count'] !== 1 ? 's' : ''; ?>
                                </span>
                            </div>
                        </div>

                        <div class="title-body">
                            <?php if (!empty($submission['coordinator_comments'])): ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-comment-alt"></i>
                                    <strong>Coordinator Comments:</strong>
                                    <p class="mb-0 mt-2"><?php echo nl2br(htmlspecialchars($submission['coordinator_comments'])); ?></p>
                                </div>
                            <?php endif; ?>

                            <!-- Individual Titles -->
                            <div class="titles-grid">
                                <?php if (isset($group_titles[$submission['group_id']])): ?>
                                    <?php foreach ($group_titles[$submission['group_id']] as $title): ?>
                                        <div class="individual-title-card">
                                            <div class="title-card-header" data-bs-toggle="collapse" 
                                                 data-bs-target="#research-<?php echo $submission['group_id']; ?>-<?php echo $title['submission_order']; ?>">
                                                <div class="title-main-info">
                                                    <div class="title-number-badge">
                                                        <?php echo $title['submission_order']; ?>
                                                    </div>
                                                    <div class="title-text">
                                                        <h6 class="title-heading"><?php echo htmlspecialchars($title['title']); ?></h6>
                                                    </div>
                                                </div>
                                                <button class="dropdown-toggle collapsed" type="button">
                                                    <span>Research Details</span>
                                                    <i class="fas fa-chevron-down"></i>
                                                </button>
                                            </div>

                                            <div class="collapse research-information" 
                                                 id="research-<?php echo $submission['group_id']; ?>-<?php echo $title['submission_order']; ?>">
                                                <div class="research-content">
                                                    <?php if (!empty($title['author_statements'])): ?>
                                                        <div class="research-info-item">
                                                            <div class="research-info-label">
                                                                <i class="fas fa-user-edit"></i>
                                                                Author Statements
                                                            </div>
                                                            <div class="research-info-text">
                                                                <?php echo nl2br(htmlspecialchars($title['author_statements'])); ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if (!empty($title['bibliographic_entries'])): ?>
                                                        <div class="research-info-item">
                                                            <div class="research-info-label">
                                                                <i class="fas fa-book"></i>
                                                                Bibliographic Entries
                                                            </div>
                                                            <div class="research-info-text">
                                                                <?php echo nl2br(htmlspecialchars($title['bibliographic_entries'])); ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if (!empty($title['subject_topics'])): ?>
                                                        <div class="research-info-item">
                                                            <div class="research-info-label">
                                                                <i class="fas fa-tags"></i>
                                                                Subject Topics
                                                            </div>
                                                            <div class="research-info-text">
                                                                <?php echo nl2br(htmlspecialchars($title['subject_topics'])); ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enhanced dropdown functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Handle collapse events for better UX
            document.querySelectorAll('.collapse').forEach(function(collapseElement) {
                collapseElement.addEventListener('show.bs.collapse', function() {
                    const button = document.querySelector(`[data-bs-target="#${this.id}"] .dropdown-toggle`);
                    if (button) {
                        button.classList.remove('collapsed');
                    }
                });

                collapseElement.addEventListener('hide.bs.collapse', function() {
                    const button = document.querySelector(`[data-bs-target="#${this.id}"] .dropdown-toggle`);
                    if (button) {
                        button.classList.add('collapsed');
                    }
                });
            });
        });
    </script>
</body>
</html>
