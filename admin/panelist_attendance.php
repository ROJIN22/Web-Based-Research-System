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

$message = '';
$messageType = '';

// Handle fetching assigned panelists for a defense session
if (isset($_GET['fetch_assigned_panelists']) && isset($_GET['defense_id'])) {
    $defense_id = $_GET['defense_id'];
    
    // Get assigned panelists for this defense
    $stmt = $conn->prepare("
        SELECT pa.panelist_id, u.full_name, 
               pat.status as attendance_status,
               pat.id as attendance_id
        FROM panel_assignments pa
        JOIN users u ON pa.panelist_id = u.id
        LEFT JOIN panelist_attendance pat ON pa.defense_id = pat.defense_id AND pa.panelist_id = pat.panelist_id
        WHERE pa.defense_id = ?
        ORDER BY u.full_name
    ");
    $stmt->execute([$defense_id]);
    $assigned_panelists = $stmt->fetchAll();
    
    // Auto-create attendance records for panelists without them
    foreach ($assigned_panelists as $panelist) {
        if (!$panelist['attendance_id']) {
            $stmt = $conn->prepare("
                INSERT INTO panelist_attendance (defense_id, panelist_id, status, login_time) 
                VALUES (?, ?, 'Absent', NOW())
            ");
            $stmt->execute([$defense_id, $panelist['panelist_id']]);
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'panelists' => $assigned_panelists]);
    exit;
}

// Handle updating attendance status
if ($_POST && isset($_POST['update_attendance_status'])) {
    try {
        $stmt = $conn->prepare("
            UPDATE panelist_attendance 
            SET status = ?, login_time = NOW() 
            WHERE defense_id = ? AND panelist_id = ?
        ");
        $result = $stmt->execute([$_POST['status'], $_POST['defense_id'], $_POST['panelist_id']]);
        
        if ($result) {
            echo json_encode(['success' => true, 'message' => 'Attendance updated successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update attendance']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit;
}

// Handle attendance logging
if ($_POST && isset($_POST['log_attendance'])) {
    try {
        $stmt = $conn->prepare("INSERT INTO panelist_attendance (defense_id, panelist_id, status, login_time, notes) VALUES (?, ?, ?, NOW(), ?)");
        $stmt->execute([$_POST['defense_id'], $_POST['panelist_id'], $_POST['status'], $_POST['notes']]);
        $message = 'Attendance logged successfully!';
        $messageType = 'success';
    } catch (PDOException $e) {
        $message = 'Error logging attendance: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

// Handle logout time update
if ($_POST && isset($_POST['update_logout'])) {
    try {
        $stmt = $conn->prepare("UPDATE panelist_attendance SET logout_time = NOW() WHERE id = ?");
        $stmt->execute([$_POST['attendance_id']]);
        $message = 'Logout time updated successfully!';
        $messageType = 'success';
    } catch (PDOException $e) {
        $message = 'Error updating logout time: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

// Handle edit attendance
if ($_POST && isset($_POST['edit_attendance'])) {
    try {
        $stmt = $conn->prepare("UPDATE panelist_attendance SET defense_id = ?, panelist_id = ?, status = ?, notes = ? WHERE id = ?");
        $stmt->execute([$_POST['defense_id'], $_POST['panelist_id'], $_POST['status'], $_POST['notes'], $_POST['attendance_id']]);
        $message = 'Attendance updated successfully!';
        $messageType = 'success';
    } catch (PDOException $e) {
        $message = 'Error updating attendance: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

// Handle delete attendance
if ($_POST && isset($_POST['delete_attendance'])) {
    try {
        $stmt = $conn->prepare("DELETE FROM panelist_attendance WHERE id = ?");
        $stmt->execute([$_POST['attendance_id']]);
        $message = 'Attendance record deleted successfully!';
        $messageType = 'success';
    } catch (PDOException $e) {
        $message = 'Error deleting attendance: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

// Handle reset attendance for new schedule
if ($_POST && isset($_POST['reset_for_new_schedule'])) {
    try {
        $group_name = $_POST['group_name'];
        
        // First, verify the defense is completed
        $checkStmt = $conn->prepare("
            SELECT ds.id, ds.defense_result, rg.group_name 
            FROM defense_schedules ds 
            JOIN research_groups rg ON ds.group_id = rg.id 
            WHERE rg.group_name = ? AND ds.defense_result IS NOT NULL AND ds.defense_result != 'Pending'
        ");
        $checkStmt->execute([$group_name]);
        $completedDefense = $checkStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($completedDefense) {
            // Archive current attendance records by adding a note
            $archiveStmt = $conn->prepare("
                UPDATE panelist_attendance 
                SET notes = CONCAT(COALESCE(notes, ''), ' [ARCHIVED - Defense completed with result: ', ?, ']')
                WHERE defense_id = ?
            ");
            $archiveStmt->execute([$completedDefense['defense_result'], $completedDefense['id']]);
            
            $message = "Attendance records for '{$group_name}' have been archived. The system is now ready for new schedule creation.";
            $messageType = 'success';
        } else {
            $message = 'No completed defense found for this research group.';
            $messageType = 'warning';
        }
    } catch (PDOException $e) {
        $message = 'Error resetting attendance: ' . $e->getMessage();
        $messageType = 'danger';
    }
}

// Get single attendance record for editing
$editRecord = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $editStmt = $conn->prepare("SELECT pa.*, u.full_name, ds.defense_date, ds.defense_time, rg.group_name 
                               FROM panelist_attendance pa
                               JOIN users u ON pa.panelist_id = u.id
                               JOIN defense_schedules ds ON pa.defense_id = ds.id
                               JOIN research_groups rg ON ds.group_id = rg.id
                               WHERE pa.id = ?");
    $editStmt->execute([$_GET['edit']]);
    $editRecord = $editStmt->fetch();
}

// Get attendance records with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$defense_type_filter = isset($_GET['defense_type']) ? $_GET['defense_type'] : '';

$whereClause = "WHERE 1=1";
$params = [];

if ($search) {
    $whereClause .= " AND (u.full_name LIKE ? OR rg.group_name LIKE ?)";
    $searchParam = "%$search%";
    $params = array_merge($params, [$searchParam, $searchParam]);
}

if ($status_filter) {
    $whereClause .= " AND pa.status = ?";
    $params[] = $status_filter;
}

if ($defense_type_filter) {
    $whereClause .= " AND ds.defense_type = ?";
    $params[] = $defense_type_filter;
}

// Get total count for pagination
$countQuery = "SELECT COUNT(DISTINCT pa.id) FROM panelist_attendance pa 
               JOIN users u ON pa.panelist_id = u.id 
               JOIN defense_schedules ds ON pa.defense_id = ds.id 
               JOIN research_groups rg ON ds.group_id = rg.id 
               $whereClause";
$countStmt = $conn->prepare($countQuery);
$countStmt->execute($params);
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Get attendance records
$attendanceQuery = "SELECT pa.*, u.full_name, u.profile_picture, 
                    ds.defense_date, ds.defense_time, ds.defense_type, ds.defense_result,
                    rg.group_name, rg.research_title, rg.id as group_id,
                    advisor.full_name as advisor_name,
                    dept.name as department_name,
                    GROUP_CONCAT(DISTINCT CONCAT(members.full_name, ' (', members.academic_year, ' - ', members.section, ' - ', gm.role, ')') ORDER BY gm.role DESC, members.full_name SEPARATOR ', ') as group_members
                    FROM panelist_attendance pa
                    JOIN users u ON pa.panelist_id = u.id
                    JOIN defense_schedules ds ON pa.defense_id = ds.id
                    JOIN research_groups rg ON ds.group_id = rg.id
                    LEFT JOIN users advisor ON rg.advisor_id = advisor.id
                    LEFT JOIN departments dept ON rg.department_id = dept.id
                    LEFT JOIN group_members gm ON rg.id = gm.group_id
                    LEFT JOIN users members ON gm.user_id = members.id
                    $whereClause
                    GROUP BY rg.id, ds.id, pa.id
                    ORDER BY 
                        CASE WHEN ds.defense_result IS NULL OR ds.defense_result = 'Pending' THEN 0 ELSE 1 END,
                        rg.group_name, ds.defense_date DESC, pa.login_time DESC
                    LIMIT $limit OFFSET $offset";

$attendanceStmt = $conn->prepare($attendanceQuery);
$attendanceStmt->execute($params);
$attendance = $attendanceStmt->fetchAll();

// Group the results by research group
$groupedAttendance = [];
foreach ($attendance as $record) {
    $groupKey = $record['group_id'] . '_' . $record['defense_id'];
    if (!isset($groupedAttendance[$groupKey])) {
        $groupedAttendance[$groupKey] = [
            'group_info' => [
                'group_name' => $record['group_name'],
                'research_title' => $record['research_title'],
                'defense_date' => $record['defense_date'],
                'defense_time' => $record['defense_time'],
                'defense_type' => $record['defense_type'],
                'defense_result' => $record['defense_result'],
                'advisor_name' => $record['advisor_name'],
                'department_name' => $record['department_name'],
                'group_members' => $record['group_members']
            ],
            'panelists' => []
        ];
    }
    $groupedAttendance[$groupKey]['panelists'][] = $record;
}

// Get statistics
$statsQuery = "SELECT 
    COUNT(*) as total_records,
    SUM(CASE WHEN pa.status = 'Present' THEN 1 ELSE 0 END) as present_count,
    SUM(CASE WHEN pa.status = 'Late' THEN 1 ELSE 0 END) as late_count,
    SUM(CASE WHEN pa.status = 'Absent' THEN 1 ELSE 0 END) as absent_count,
    SUM(CASE WHEN pa.status = 'Excused' THEN 1 ELSE 0 END) as excused_count
    FROM panelist_attendance pa
    JOIN defense_schedules ds ON pa.defense_id = ds.id
    WHERE DATE(pa.login_time) = CURDATE()";
$stats = $conn->query($statsQuery)->fetch();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panelist Attendance Management | Research Defense System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/animate.css@4.1.1/animate.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --light-blue: #1e40af;
            --yellow: #fbbf24;
            --dark-yellow: #f59e0b;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-color: #e5e7eb;
            --text-dark: #1f2937;
            --success-green: #10b981;
            --danger-red: #ef4444;
        }
        
        body {
            background-color: var(--light-gray);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text-dark);
        }

        .main-container {
            background: var(--white);
            border-radius: 15px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            margin: 20px;
            overflow: hidden;
            border: 2px solid var(--border-color);
        }

        .back-button-section {
            background: var(--primary-blue);
            padding: 1rem 2rem;
            border-bottom: 3px solid var(--yellow);
        }

        .btn-back {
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
            box-shadow: 0 4px 15px rgba(30, 64, 175, 0.2);
            z-index: 1000;
            font-weight: 600;
        }

        .btn-back:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--white);
            background: var(--primary-blue);
        }

        .page-title {
            background: var(--white);
            padding: 2rem;
            border-bottom: 3px solid var(--yellow);
            text-align: center;
        }

        .page-title h1 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .page-title p {
            color: #6b7280;
            margin: 0;
        }

        .stats-card {
            background: var(--white);
            border-radius: 12px;
            padding: 1.5rem;
            margin: 1rem 0;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border: 2px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .stats-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
            border-color: var(--yellow);
        }

        .stats-number {
            font-size: 2.5rem;
            font-weight: bold;
            margin: 0;
            color: var(--primary-blue);
        }

        .stats-label {
            color: #6b7280;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 600;
        }

        .form-card, .table-card {
            background: var(--white);
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            margin: 1.5rem 0;
            overflow: hidden;
            border: 2px solid var(--border-color);
        }

        .card-header-custom {
            background: var(--light-blue);
            color: var(--white);
            padding: 1.5rem;
            border-bottom: 3px solid var(--yellow);
        }

        .btn-primary-custom {
            background: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            color: var(--white);
            font-weight: 600;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
        }

        .btn-primary-custom:hover {
            background: var(--light-blue);
            border-color: var(--light-blue);
            color: var(--white);
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            border: 2px solid;
        }

        .status-present { 
            background: #dcfce7;
            color: #166534;
            border-color: #22c55e;
        }
        .status-late { 
            background: #fef3c7;
            color: #92400e;
            border-color: var(--yellow);
        }
        .status-absent { 
            background: #fee2e2;
            color: #991b1b;
            border-color: var(--danger-red);
        }
        .status-excused { 
            background: #dbeafe;
            color: var(--primary-blue);
            border-color: var(--light-blue);
        }

        .table-custom {
            border-radius: 8px;
            overflow: hidden;
        }

        .table-custom thead {
            background: var(--primary-blue);
            color: var(--white);
        }

        .table-custom tbody tr {
            transition: all 0.3s ease;
        }

        .table-custom tbody tr:hover {
            background: #f0f9ff;
        }

        .search-section {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 12px;
            margin: 1rem 0;
            border: 2px solid var(--border-color);
        }

        .pagination-custom .page-link {
            border-radius: 8px;
            margin: 0 2px;
            border: 2px solid var(--border-color);
            color: var(--primary-blue);
        }

        .pagination-custom .page-item.active .page-link {
            background: var(--primary-blue);
            border-color: var(--primary-blue);
            color: var(--white);
        }

        .alert-custom {
            border-radius: 12px;
            border: 2px solid;
            padding: 1rem 1.5rem;
        }

        /* Enhanced Group Header Styling - Matching scheduling.php */
        .research-group-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            color: var(--white);
            padding: 2rem 1.5rem;
            position: relative;
            overflow: hidden;
            border-bottom: 4px solid var(--yellow);
        }

        .research-group-header::before {
            content: '';
            position: absolute;
            top: -50px;
            right: -50px;
            width: 120px;
            height: 120px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            z-index: 1;
        }

        .research-group-header::after {
            content: '';
            position: absolute;
            bottom: -30px;
            left: -30px;
            width: 80px;
            height: 80px;
            background: var(--yellow);
            border-radius: 50%;
            opacity: 0.2;
            z-index: 1;
        }

        .group-title-container {
            position: relative;
            z-index: 2;
        }

        .group-name-display {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 0.75rem;
            line-height: 1.2;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .group-name-display i {
            font-size: 1.5rem;
            color: var(--yellow);
            text-shadow: none;
        }

        .research-title-display {
            font-size: 1.2rem;
            font-weight: 500;
            opacity: 0.95;
            margin-bottom: 1.5rem;
            font-style: italic;
            line-height: 1.4;
            color: rgba(255, 255, 255, 0.95);
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
        }

        .defense-info-enhanced {
            background: rgba(255, 255, 255, 0.15);
            border-radius: 12px;
            padding: 1rem 1.5rem;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .defense-type-badge {
            background: var(--yellow);
            color: var(--text-dark);
            font-weight: 700;
            font-size: 0.9rem;
            padding: 0.5rem 1rem;
            border-radius: 25px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            display: inline-block;
            margin-bottom: 0.5rem;
        }

        .defense-datetime {
            font-size: 1rem;
            font-weight: 600;
            opacity: 0.9;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .defense-datetime i {
            color: var(--yellow);
        }

        .research-group-container {
            transition: all 0.3s ease;
            margin-bottom: 2rem;
        }
        
        .research-group-container:hover {
            transform: translateY(-2px);
        }
        
        .group-details-header {
            background: var(--white);
            border: 2px solid var(--yellow);
            border-left: 5px solid var(--yellow);
        }
        
        .section-title {
            color: var(--primary-blue);
            border-bottom: 3px solid var(--yellow);
            padding-bottom: 0.5rem;
            font-weight: 600;
        }
        
        .panelist-card {
            transition: all 0.3s ease;
        }
        
        .panelist-card:hover {
            transform: translateY(-2px);
        }
        
        .panelist-card .card {
            border: 2px solid var(--border-color);
            border-left: 4px solid var(--yellow);
            height: 100%;
            background: var(--white);
        }
        
        .avatar-circle {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 16px;
            background: var(--primary-blue);
            color: var(--white);
        }
        
        .avatar-image {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--yellow);
        }
        
        .time-item {
            padding: 0.4rem 0;
            border-bottom: 1px solid var(--border-color);
        }
        
        .time-item:last-child {
            border-bottom: none;
        }
        
        .actions-section .btn {
            font-size: 0.8rem;
            padding: 0.4rem 0.8rem;
            margin: 0.2rem;
            border-radius: 6px;
        }
        
        .btn-warning {
            background: var(--yellow);
            border-color: var(--dark-yellow);
            color: var(--text-dark);
        }
        
        .btn-warning:hover {
            background: var(--dark-yellow);
            color: var(--white);
        }
        
        .btn-info {
            background: var(--light-blue);
            border-color: var(--primary-blue);
            color: var(--white);
        }
        
        .btn-info:hover {
            background: var(--primary-blue);
            color: var(--white);
        }

        /* Enhanced responsive design for group headers */
        @media (max-width: 768px) {
            .main-container {
                margin: 10px;
            }
            
            .back-button-section {
                padding: 0.75rem 1rem;
            }
            
            .page-title {
                padding: 1.5rem 1rem;
            }
            
            .stats-card {
                margin-bottom: 1rem;
            }
            
            .defense-info {
                text-align: left;
                margin-top: 1rem;
            }
            
            .research-group-header {
                padding: 1.5rem 1rem;
            }
            
            .group-name-display {
                font-size: 1.4rem;
                flex-direction: column;
                text-align: center;
                gap: 0.5rem;
            }
            
            .research-title-display {
                font-size: 1rem;
                text-align: center;
            }
            
            .defense-info-enhanced {
                text-align: center;
                margin-top: 1rem;
            }
        }
        
        @media (max-width: 576px) {
            .col-lg-6.col-xl-4 {
                flex: 0 0 100%;
                max-width: 100%;
            }
            
            .group-name-display {
                font-size: 1.2rem;
            }
            
            .research-title-display {
                font-size: 0.95rem;
            }
        }
    </style>
</head>
<body>
    <div class="main-container animate__animated animate__fadeIn">
        <!-- Back to Dashboard Button -->
        <a href="dashboard.php" class="btn-back">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>

        <!-- Page Title -->
        <div class="page-title">
            <h1>
                <i class="fas fa-user-check me-3"></i>
                Panelist Attendance Management
            </h1>
            <p>Track and manage panelist attendance for defense sessions</p>
        </div>

        <div class="container-fluid p-4">
            <!-- Success/Error Messages -->
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?> alert-custom alert-dismissible fade show animate__animated animate__bounceIn" role="alert">
                    <i class="fas fa-<?php echo $messageType === 'success' ? 'check-circle' : 'exclamation-triangle'; ?> me-2"></i>
                    <?php echo htmlspecialchars($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Today's Statistics -->
            <div class="row mb-4">
                <div class="col-12">
                    <h4 class="mb-3"><i class="fas fa-chart-bar me-2"></i>Today's Attendance Statistics</h4>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stats-card animate__animated animate__fadeInUp">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="stats-number text-primary"><?php echo $stats['total_records'] ?? 0; ?></p>
                                <p class="stats-label">Total Records</p>
                            </div>
                            <i class="fas fa-clipboard-list fa-2x text-primary opacity-50"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stats-card animate__animated animate__fadeInUp" style="animation-delay: 0.1s">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="stats-number text-success"><?php echo $stats['present_count'] ?? 0; ?></p>
                                <p class="stats-label">Present</p>
                            </div>
                            <i class="fas fa-user-check fa-2x text-success opacity-50"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stats-card animate__animated animate__fadeInUp" style="animation-delay: 0.2s">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="stats-number text-warning"><?php echo $stats['late_count'] ?? 0; ?></p>
                                <p class="stats-label">Late</p>
                            </div>
                            <i class="fas fa-user-clock fa-2x text-warning opacity-50"></i>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stats-card animate__animated animate__fadeInUp" style="animation-delay: 0.3s">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="stats-number text-danger"><?php echo $stats['absent_count'] ?? 0; ?></p>
                                <p class="stats-label">Absent</p>
                            </div>
                            <i class="fas fa-user-times fa-2x text-danger opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Manage Assigned Panelists Attendance -->
            <div class="form-card animate__animated animate__fadeInLeft">
                <div class="card-header-custom">
                    <h5 class="mb-0">
                        <i class="fas fa-users me-2"></i>
                        Manage Assigned Panelists Attendance
                    </h5>
                </div>
                <div class="card-body p-4">
                    <!-- Defense Session Selection -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">
                                <i class="fas fa-shield-alt me-2"></i>
                                Select Defense Session
                            </label>
                            <select id="defense_session" class="form-select" onchange="fetchAssignedPanelists()">
                                <option value="">Choose Defense Session</option>
                                <?php 
                                $defenses = $conn->query("SELECT ds.id, rg.group_name, ds.defense_date, ds.defense_time, ds.defense_type, ds.defense_result FROM defense_schedules ds JOIN research_groups rg ON ds.group_id = rg.id ORDER BY ds.defense_date DESC")->fetchAll();
                                foreach ($defenses as $defense): 
                                    $status_indicator = '';
                                    if (!empty($defense['defense_result'])) {
                                        $status_indicator = ' [COMPLETED - ' . strtoupper($defense['defense_result']) . ']';
                                    } else {
                                        // Check if defense date has passed
                                        $defense_date = new DateTime($defense['defense_date']);
                                        $current_date = new DateTime();
                                        if ($defense_date < $current_date) {
                                            $status_indicator = ' [PENDING RESULT]';
                                        } else {
                                            $status_indicator = ' [SCHEDULED]';
                                        }
                                    }
                                ?>
                                    <option value="<?php echo $defense['id']; ?>">
                                        <?php echo htmlspecialchars($defense['group_name'] . ' - ' . date('M j, Y', strtotime($defense['defense_date'])) . ' (' . $defense['defense_type'] . ')' . $status_indicator); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <!-- Assigned Panelists List -->
                    <div id="assigned_panelists_container" style="display: none;">
                        <h6 class="mb-3">
                            <i class="fas fa-clipboard-check me-2"></i>
                            Assigned Panelists Attendance
                        </h6>
                        <div id="panelists_list"></div>
                    </div>
                </div>
            </div>

            <!-- Log Attendance Form -->
            <div class="form-card animate__animated animate__fadeInLeft">
                <div class="card-header-custom">
                    <h5 class="mb-0">
                        <i class="fas fa-plus-circle me-2"></i>
                        Log New Attendance
                    </h5>
                </div>
                <div class="card-body p-4">
                    <form method="POST" class="needs-validation" novalidate>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold">
                                    <i class="fas fa-shield-alt me-2"></i>
                                    Defense Session
                                </label>
                                <select name="defense_id" class="form-select" required>
                                    <option value="">Select Defense Session</option>
                                    <?php 
                                    $defenses = $conn->query("SELECT ds.id, rg.group_name, ds.defense_date, ds.defense_time, ds.defense_type, ds.defense_result FROM defense_schedules ds JOIN research_groups rg ON ds.group_id = rg.id ORDER BY ds.defense_date DESC, ds.defense_time DESC")->fetchAll();
                                    foreach ($defenses as $defense): 
                                        $status_indicator = '';
                                        if (!empty($defense['defense_result'])) {
                                            $status_indicator = ' [COMPLETED - ' . strtoupper($defense['defense_result']) . ']';
                                        } else {
                                            // Check if defense date has passed
                                            $defense_date = new DateTime($defense['defense_date']);
                                            $current_date = new DateTime();
                                            if ($defense_date < $current_date) {
                                                $status_indicator = ' [PENDING RESULT]';
                                            } else {
                                                $status_indicator = ' [SCHEDULED]';
                                            }
                                        }
                                    ?>
                                        <option value="<?php echo $defense['id']; ?>">
                                            <?php echo htmlspecialchars($defense['group_name'] . ' - ' . date('M j, Y', strtotime($defense['defense_date'])) . ' (' . $defense['defense_type'] . ')' . $status_indicator); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Please select a defense session.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold">
                                    <i class="fas fa-user-tie me-2"></i>
                                    Panelist
                                </label>
                                <select name="panelist_id" class="form-select" required>
                                    <option value="">Select Panelist</option>
                                    <?php 
                                    // Fixed: Only show users with panelist role
                                    $panelists = $conn->query("SELECT id, full_name, role FROM users WHERE role = 'panelist' ORDER BY full_name")->fetchAll();
                                    foreach ($panelists as $panelist): 
                                    ?>
                                        <option value="<?php echo $panelist['id']; ?>">
                                            <?php echo htmlspecialchars($panelist['full_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Please select a panelist.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold">
                                    <i class="fas fa-clipboard-check me-2"></i>
                                    Attendance Status
                                </label>
                                <select name="status" class="form-select" required>
                                    <option value="">Select Status</option>
                                    <option value="Present">✅ Present</option>
                                    <option value="Late">⏰ Late</option>
                                    <option value="Absent">❌ Absent</option>
                                    <option value="Excused">📝 Excused</option>
                                </select>
                                <div class="invalid-feedback">Please select attendance status.</div>
                            </div>
                        </div>
                       
                        <div class="mt-4">
                            <button type="submit" name="log_attendance" class="btn btn-primary-custom btn-custom">
                                <i class="fas fa-save me-2"></i>
                                Log Attendance
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Search and Filter Section -->
            <div class="search-section animate__animated animate__fadeInRight">
                <form method="GET" class="row g-3" id="filterForm">
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Search</label>
                        <input type="text" name="search" class="form-control auto-filter" placeholder="Search panelist or group..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Status Filter</label>
                        <select name="status" class="form-select auto-filter">
                            <option value="">All Statuses</option>
                            <option value="Present" <?php echo $status_filter === 'Present' ? 'selected' : ''; ?>>Present</option>
                            <option value="Late" <?php echo $status_filter === 'Late' ? 'selected' : ''; ?>>Late</option>
                            <option value="Absent" <?php echo $status_filter === 'Absent' ? 'selected' : ''; ?>>Absent</option>
                            <option value="Excused" <?php echo $status_filter === 'Excused' ? 'selected' : ''; ?>>Excused</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Defense Type Filter</label>
                        <select name="defense_type" class="form-select auto-filter">
                            <option value="">All Defense Types</option>
                            <option value="title_hearing" <?php echo $defense_type_filter === 'title_hearing' ? 'selected' : ''; ?>>Title Hearing</option>
                            <option value="proposal" <?php echo $defense_type_filter === 'proposal' ? 'selected' : ''; ?>>Proposal Defense</option>
                            <option value="final" <?php echo $defense_type_filter === 'final' ? 'selected' : ''; ?>>Final Defense</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="filter-status-container">
                            <div id="filterStatus" class="filter-status-indicator" style="display: none;">
                                <i class="fas fa-spinner fa-spin me-2"></i>
                                <span>Filtering...</span>
                            </div>
                        </div>
                        
                        <button type="button" id="resetBtn" class="btn btn-outline-secondary btn-custom">
                            <i class="fas fa-undo me-2"></i>Reset
                        </button>
                    </div>
                </form>
            </div>

            <!-- Attendance Records Cards -->
            <div class="table-card animate__animated animate__fadeInUp">
                <div class="card-header-custom">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-table me-2"></i>
                            Attendance Records
                            <?php if ($defense_type_filter): ?>
                                <span class="badge bg-info ms-2">
                                    <i class="fas fa-filter me-1"></i>
                                    <?php 
                                    $defense_type_labels = [
                                        'title_hearing' => 'Title Hearing',
                                        'proposal' => 'Proposal Defense', 
                                        'final' => 'Final Defense'
                                    ];
                                    echo $defense_type_labels[$defense_type_filter] ?? $defense_type_filter;
                                    ?>
                                </span>
                            <?php endif; ?>
                        </h5>
                        <span class="badge bg-primary fs-6"><?php echo $totalRecords; ?> Total Records</span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="research-groups-container">
                        <?php if (empty($groupedAttendance)): ?>
                            <div class="no-records-container text-center">
                                <div class="no-records-icon mb-4">
                                    <i class="fas fa-search fa-4x text-muted mb-3"></i>
                                </div>
                                <h4 class="text-muted mb-3">No Attendance Records Found</h4>
                                <p class="text-muted mb-4">
                                    <?php if ($search || $status_filter || $defense_type_filter): ?>
                                        No records match your current filter criteria. Try adjusting your search terms or clearing the filters.
                                    <?php else: ?>
                                        There are no attendance records in the system yet. Start by logging attendance for defense sessions.
                                    <?php endif; ?>
                                </p>
                                <div class="no-records-actions">
                                    <?php if ($search || $status_filter || $defense_type_filter): ?>
                                        <a href="panelist_attendance.php" class="btn btn-primary me-2">
                                            <i class="fas fa-times me-2"></i>Clear All Filters
                                        </a>
                                    <?php endif; ?>
                                    <a href="#" class="btn btn-outline-primary" onclick="document.querySelector('form[method=POST]').scrollIntoView({behavior: 'smooth'});">
                                        <i class="fas fa-plus me-2"></i>Log New Attendance
                                    </a>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php foreach ($groupedAttendance as $groupKey => $groupData): ?>
                                <div class="research-group-container mb-4 animate__animated animate__fadeInUp">
                                    <div class="card border-0 shadow-lg">
                                        <!-- Enhanced Research Group Header -->
                        <div class="research-group-header">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <div class="group-title-container">
                                        <h2 class="group-name-display">
                                            <i class="fas fa-users"></i>
                                            <?php echo htmlspecialchars($groupData['group_info']['group_name']); ?>
                                        </h2>
                                        <div class="research-title-display">
                                            <?php echo htmlspecialchars($groupData['group_info']['research_title'] ?? 'No research title specified'); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="defense-info-enhanced">
                                        <div class="defense-type-badge">
                                            <?php echo htmlspecialchars(strtoupper($groupData['group_info']['defense_type'])); ?>
                                        </div>
                                        <div class="defense-datetime">
                                            <i class="fas fa-calendar-alt"></i>
                                            <?php echo date('F j, Y', strtotime($groupData['group_info']['defense_date'])); ?>
                                            <?php if ($groupData['group_info']['defense_time']): ?>
                                                <br>
                                                <i class="fas fa-clock"></i>
                                                <?php echo date('g:i A', strtotime($groupData['group_info']['defense_time'])); ?>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <!-- Defense Status Indicator -->
                                        <?php if (!empty($groupData['group_info']['defense_result']) && $groupData['group_info']['defense_result'] !== 'Pending'): ?>
                                            <div class="defense-status-indicator mt-2">
                                                <span class="badge bg-success">
                                                    <i class="fas fa-check-circle me-1"></i>
                                                    COMPLETED - <?php echo strtoupper($groupData['group_info']['defense_result']); ?>
                                                </span>
                                            </div>
                                        <?php else: ?>
                                            <div class="defense-status-indicator mt-2">
                                                <span class="badge bg-warning text-dark">
                                                    <i class="fas fa-clock me-1"></i>
                                                    ACTIVE SESSION
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                                        
                                        <div class="card-body p-0">
                                            <!-- Group Details Section -->
                                            <div class="group-details-header p-3 bg-light border-bottom">
                                                <div class="row">
                                                    <div class="col-md-4">
                                                        <div class="info-item">
                                                            <i class="fas fa-user-tie text-success me-2"></i>
                                                            <strong>Advisor:</strong> <?php echo htmlspecialchars($groupData['group_info']['advisor_name'] ?? 'Not assigned'); ?>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <div class="info-item">
                                                            <i class="fas fa-building text-muted me-2"></i>
                                                            <strong>Department:</strong> <?php echo htmlspecialchars($groupData['group_info']['department_name'] ?? 'Not specified'); ?>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <div class="info-item">
                                                            <i class="fas fa-clipboard-check text-primary me-2"></i>
                                                            <strong>Panelists:</strong> <?php echo count($groupData['panelists']); ?> attending
                                                        </div>
                                                    </div>
                                                </div>
                                                
                                                <?php if ($groupData['group_info']['group_members']): ?>
                                                    <div class="mt-3">
                                                        <div class="group-members-section">
                                                            <i class="fas fa-users text-primary me-2"></i>
                                                            <strong>Group Members:</strong>
                                                            <div class="members-list mt-2 p-2 bg-white rounded border">
                                                                <?php 
                                                                $members = explode(', ', $groupData['group_info']['group_members']);
                                                                foreach ($members as $member): 
                                                                ?>
                                                                    <span class="badge bg-secondary me-1 mb-1"><?php echo htmlspecialchars($member); ?></span>
                                                                <?php endforeach; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            
                                            <!-- Panelists Attendance Section -->
                                            <div class="panelists-section p-3">
                                                <h6 class="section-title mb-3">
                                                    <i class="fas fa-clipboard-check me-2 text-success"></i>
                                                    Panelist Attendance Records
                                                </h6>
                                                
                                                <div class="row">
                                                    <?php foreach ($groupData['panelists'] as $panelist): ?>
                                                        <div class="col-lg-6 col-xl-4 mb-3">
                                                            <div class="panelist-card h-100">
                                                                <div class="card border">
                                                                    <div class="card-body p-3">
                                                                        <!-- Panelist Info -->
                                                                        <div class="d-flex align-items-center mb-3">
                                                                            <?php if (!empty($panelist['profile_picture']) && file_exists('../uploads/profile_pictures/' . $panelist['profile_picture'])): ?>
                                                                                <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($panelist['profile_picture']); ?>" 
                                                                                     alt="<?php echo htmlspecialchars($panelist['full_name']); ?>" 
                                                                                     class="avatar-image me-3">
                                                                            <?php else: ?>
                                                                                <div class="avatar-circle bg-primary text-white me-3">
                                                                                    <?php 
                                                                                    $nameParts = explode(' ', $panelist['full_name']);
                                                                                    $initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
                                                                                    echo $initials;
                                                                                    ?>
                                                                                </div>
                                                                            <?php endif; ?>
                                                                            <div class="flex-grow-1">
                                                                                <h6 class="mb-1"><?php echo htmlspecialchars($panelist['full_name']); ?></h6>
                                                                                <small class="text-muted">Panelist</small>
                                                                            </div>
                                                                        </div>
                                                                        
                                                                        <!-- Status Badge -->
                                                                        <div class="text-center mb-3">
                                                                            <span class="status-badge status-<?php echo strtolower($panelist['status']); ?>">
                                                                                <?php 
                                                                                $icons = ['Present' => 'check', 'Late' => 'clock', 'Absent' => 'times', 'Excused' => 'file-alt'];
                                                                                echo '<i class="fas fa-' . $icons[$panelist['status']] . ' me-1"></i>' . htmlspecialchars($panelist['status']); 
                                                                                ?>
                                                                            </span>
                                                                        </div>
                                                                        
                                                                        <!-- Date and Time Information -->
                                                                        <div class="time-info mb-3">
                                                                            <div class="time-item mb-2">
                                                                                <div class="d-flex align-items-center justify-content-start">
                                                                                    <i class="fas fa-calendar text-primary me-2"></i>
                                                                                    <small><strong>Date:</strong></small>
                                                                                </div>
                                                                                <div class="text-center mt-1">
                                                                                    <span><?php echo date('M j, Y', strtotime($panelist['login_time'])); ?></span>
                                                                                </div>
                                                                            </div>
                                                                            
                                                                            <div class="time-item mb-2">
                                                                                <div class="d-flex align-items-center justify-content-start">
                                                                                    <i class="fas fa-clock text-info me-2"></i>
                                                                                    <small><strong>Time:</strong></small>
                                                                                </div>
                                                                                <div class="text-center mt-1">
                                                                                    <span><?php echo date('g:i A', strtotime($panelist['login_time'])); ?></span>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                        
                                                                       
                                                                        
                                                                        <!-- Actions -->
                                                                        <div class="actions-section pt-2 border-top">
                                                                            <?php if (!empty($groupData['group_info']['defense_result']) && $groupData['group_info']['defense_result'] !== 'Pending'): ?>
                                                                                <!-- Completed Defense - Limited Actions -->
                                                                                <div class="text-center">
                                                                                    <small class="text-muted">
                                                                                        <i class="fas fa-info-circle me-1"></i>
                                                                                        Defense completed - Limited editing
                                                                                    </small>
                                                                                </div>
                                                                                <div class="btn-group w-100 mt-2" role="group">
                                                                                    <a href="?edit=<?php echo $panelist['id']; ?>" class="btn btn-sm btn-outline-secondary" title="View Details">
                                                                                        <i class="fas fa-eye"></i>
                                                                                    </a>
                                                                                </div>
                                                                            <?php else: ?>
                                                                                <!-- Active Defense - Full Actions -->
                                                                                <div class="btn-group w-100" role="group">
                                                                                    <a href="?edit=<?php echo $panelist['id']; ?>" class="btn btn-sm btn-outline-warning" title="Edit">
                                                                                        <i class="fas fa-edit"></i>
                                                                                    </a>
                                                                                    
                                                                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" 
                                                                                            onclick="confirmDelete(<?php echo $panelist['id']; ?>, '<?php echo htmlspecialchars($panelist['full_name']); ?>')">
                                                                                        <i class="fas fa-trash"></i>
                                                                                    </button>
                                                                                </div>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                            
                                            <!-- Group-level Actions for Completed Defenses -->
                                            <?php if (!empty($groupData['group_info']['defense_result']) && $groupData['group_info']['defense_result'] !== 'Pending'): ?>
                                                <div class="card-footer bg-light border-top">
                                                    <div class="row align-items-center">
                                                        <div class="col-md-8">
                                                            <div class="d-flex align-items-center">
                                                                <i class="fas fa-info-circle text-info me-2"></i>
                                                                <small class="text-muted">
                                                                    <strong>Defense Status:</strong> This defense has been completed and marked as 
                                                                    <span class="badge bg-success"><?php echo htmlspecialchars($groupData['group_info']['defense_result']); ?></span>
                                                                    <br>
                                                                    <em>Attendance records are preserved for historical reference. New schedules will create separate attendance tracking.</em>
                                                                </small>
                                                            </div>
                                                        </div>
                                                        <div class="col-md-4 text-end">
                                                            <button type="button" class="btn btn-outline-primary btn-sm" 
                                                                    onclick="resetAttendanceForNewSchedule('<?php echo $groupData['group_info']['group_name']; ?>')">
                                                                <i class="fas fa-refresh me-1"></i>
                                                                Prepare for New Schedule
                                                            </button>
                                                        </div>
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

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="d-flex justify-content-center mt-4">
                    <nav>
                        <ul class="pagination pagination-custom">
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&defense_type=<?php echo urlencode($defense_type_filter); ?>">
                                        <i class="fas fa-chevron-left"></i>
                                    </a>
                                </li>
                            <?php endif; ?>
                            
                            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&defense_type=<?php echo urlencode($defense_type_filter); ?>">
                                        <?php echo $i; ?>
                                    </a>
                                </li>
                            <?php endfor; ?>
                            
                            <?php if ($page < $totalPages): ?>
                                <li class="page-item">
                                    <a href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&defense_type=<?php echo urlencode($defense_type_filter); ?>">
                                        <i class="fas fa-chevron-right"></i>
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Fetch assigned panelists for a defense session
        function fetchAssignedPanelists() {
            const defenseId = document.getElementById('defense_session').value;
            if (!defenseId) {
                document.getElementById('assigned_panelists_container').style.display = 'none';
                return;
            }
            
            fetch(`panelist_attendance.php?fetch_assigned_panelists=1&defense_id=${defenseId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayAssignedPanelists(data.panelists, defenseId);
                        document.getElementById('assigned_panelists_container').style.display = 'block';
                    }
                })
                .catch(error => console.error('Error:', error));
        }

        function displayAssignedPanelists(panelists, defenseId) {
            const container = document.getElementById('panelists_list');
            let html = '';
            
            panelists.forEach(panelist => {
                html += `
                    <div class="card mb-2">
                        <div class="card-body p-3">
                            <div class="row align-items-center">
                                <div class="col-md-3">
                                    <strong>${panelist.full_name}</strong>
                                </div>
                                <div class="col-md-3">
                                    <select class="form-select attendance-select" data-panelist-id="${panelist.panelist_id}" data-defense-id="${defenseId}">
                                        <option value="">Select Status</option>
                                        <option value="Present" ${panelist.attendance_status === 'Present' ? 'selected' : ''}>✅ Present</option>
                                        <option value="Absent" ${panelist.attendance_status === 'Absent' ? 'selected' : ''}>❌ Absent</option>
                                        <option value="Late" ${panelist.attendance_status === 'Late' ? 'selected' : ''}>⏰ Late</option>
                                        <option value="Excused" ${panelist.attendance_status === 'Excused' ? 'selected' : ''}>📝 Excused</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <span class="badge bg-${getStatusColor(panelist.attendance_status)}">
                                        ${panelist.attendance_status || 'Not Set'}
                                    </span>
                                </div>
                                <div class="col-md-3">
                                    <button class="btn btn-primary btn-sm confirm-attendance" 
                                            data-panelist-id="${panelist.panelist_id}" 
                                            data-defense-id="${defenseId}"
                                            style="display: none;">
                                        <i class="fas fa-check me-1"></i>Confirm
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            });
            
            container.innerHTML = html;
            
            // Add event listeners for the dropdowns and confirm buttons
            document.querySelectorAll('.attendance-select').forEach(select => {
                select.addEventListener('change', function() {
                    const confirmBtn = document.querySelector(`button[data-panelist-id="${this.dataset.panelistId}"]`);
                    if (this.value && this.value !== this.dataset.originalValue) {
                        confirmBtn.style.display = 'inline-block';
                    } else {
                        confirmBtn.style.display = 'none';
                    }
                });
                
                // Store original value
                select.dataset.originalValue = select.value;
            });
            
            document.querySelectorAll('.confirm-attendance').forEach(button => {
                button.addEventListener('click', function() {
                    const panelistId = this.dataset.panelistId;
                    const defenseId = this.dataset.defenseId;
                    const select = document.querySelector(`select[data-panelist-id="${panelistId}"]`);
                    const status = select.value;
                    
                    if (status) {
                        updateAttendance(panelistId, defenseId, status, this);
                    }
                });
            });
        }

        function updateAttendance(panelistId, defenseId, status, confirmButton) {
            // Disable the button and show loading state
            confirmButton.disabled = true;
            confirmButton.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Updating...';
            
            const formData = new FormData();
            formData.append('update_attendance_status', '1');
            formData.append('panelist_id', panelistId);
            formData.append('defense_id', defenseId);
            formData.append('status', status);
            
            fetch('panelist_attendance.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show success message
                    showNotification('Attendance updated successfully!', 'success');
                    // Refresh the display
                    fetchAssignedPanelists();
                } else {
                    // Show error message
                    showNotification('Failed to update attendance: ' + (data.message || 'Unknown error'), 'error');
                    // Re-enable button
                    confirmButton.disabled = false;
                    confirmButton.innerHTML = '<i class="fas fa-check me-1"></i>Confirm';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('Error updating attendance. Please try again.', 'error');
                // Re-enable button
                confirmButton.disabled = false;
                confirmButton.innerHTML = '<i class="fas fa-check me-1"></i>Confirm';
            });
        }

        // Add notification function
        function showNotification(message, type) {
            const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
            const iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle';
            
            const notification = document.createElement('div');
            notification.className = `alert ${alertClass} alert-dismissible fade show position-fixed`;
            notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
            notification.innerHTML = `
                <i class="fas ${iconClass} me-2"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            
            document.body.appendChild(notification);
            
            // Auto-remove after 5 seconds
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.remove();
                }
            }, 5000);
        }

        function getStatusColor(status) {
            switch(status) {
                case 'Present': return 'success';
                case 'Late': return 'warning';
                case 'Absent': return 'danger';
                case 'Excused': return 'info';
                default: return 'secondary';
            }
        }

        // Form validation
        (function() {
            'use strict';
            window.addEventListener('load', function() {
                var forms = document.getElementsByClassName('needs-validation');
                var validation = Array.prototype.filter.call(forms, function(form) {
                    form.addEventListener('submit', function(event) {
                        if (form.checkValidity() === false) {
                            event.preventDefault();
                            event.stopPropagation();
                        }
                        form.classList.add('was-validated');
                    }, false);
                });
            }, false);
        })();

        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            var alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                var bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            });
        }, 5000);

        // Add avatar circle styles
        const style = document.createElement('style');
        style.textContent = `
            .avatar-circle {
                width: 40px;
                height: 40px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-weight: bold;
                font-size: 14px;
                flex-shrink: 0;
            }
            
            .avatar-image {
                width: 40px;
                height: 40px;
                border-radius: 50%;
                object-fit: cover;
                border: 2px solid #e9ecef;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
                flex-shrink: 0;
            }
        `;
        document.head.appendChild(style);

        // Automatic Filter Functionality
        document.addEventListener('DOMContentLoaded', function() {
            const filterForm = document.getElementById('filterForm');
            const autoFilterElements = document.querySelectorAll('.auto-filter');
            const filterStatus = document.getElementById('filterStatus');
            const recordCount = document.getElementById('recordCount');
            let filterTimeout;

            // Add enhanced styling for filter status
            const filterStyles = document.createElement('style');
            filterStyles.textContent = `
                .filter-status-container {
                    display: flex;
                    align-items: center;
                    gap: 10px;
                }
                
                .filter-status-indicator {
                    display: flex;
                    align-items: center;
                    padding: 8px 12px;
                    background: linear-gradient(45deg, #007bff, #0056b3);
                    color: white;
                    border-radius: 20px;
                    font-size: 0.875rem;
                    font-weight: 500;
                    box-shadow: 0 2px 8px rgba(0, 123, 255, 0.3);
                    animation: pulse 1.5s infinite;
                }
                
                .no-records-container {
                    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
                    border-radius: 15px;
                    padding: 3rem 2rem;
                    margin: 2rem 0;
                    border: 2px dashed #dee2e6;
                }
                
                .no-records-icon {
                    animation: bounce 2s infinite;
                }
                
                .no-records-actions .btn {
                    border-radius: 25px;
                    padding: 10px 20px;
                    font-weight: 500;
                    transition: all 0.3s ease;
                }
                
                .no-records-actions .btn:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                }
                
                @keyframes bounce {
                    0%, 20%, 50%, 80%, 100% {
                        transform: translateY(0);
                    }
                    40% {
                        transform: translateY(-10px);
                    }
                    60% {
                        transform: translateY(-5px);
                    }
                }
                
                @keyframes pulse {
                    0% {
                        box-shadow: 0 2px 8px rgba(0, 123, 255, 0.3);
                    }
                    50% {
                        box-shadow: 0 4px 16px rgba(0, 123, 255, 0.5);
                    }
                    100% {
                        box-shadow: 0 2px 8px rgba(0, 123, 255, 0.3);
                    }
                }
                
                .auto-filter {
                    transition: all 0.3s ease;
                    border: 2px solid #e9ecef;
                }
                
                .auto-filter:focus {
                    border-color: #007bff;
                    box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
                    transform: translateY(-1px);
                }
                
                .auto-filter.filtering {
                    border-color: #28a745;
                    background-color: #f8fff9;
                }
            `;
            document.head.appendChild(filterStyles);

            // Function to show filter status
            function showFilterStatus() {
                filterStatus.style.display = 'flex';
                filterStatus.innerHTML = `
                    <div class="spinner-border spinner-border-sm me-2" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <span>Filtering records...</span>
                `;
            }

            // Function to hide filter status
            function hideFilterStatus() {
                setTimeout(() => {
                    filterStatus.style.display = 'none';
                }, 500);
            }

            // Function to apply filters automatically
            function applyFilters() {
                clearTimeout(filterTimeout);
                
                // Add visual feedback
                autoFilterElements.forEach(element => {
                    element.classList.add('filtering');
                });
                
                showFilterStatus();
                
                filterTimeout = setTimeout(() => {
                    // Submit the form automatically
                    filterForm.submit();
                }, 800); // Slight delay for better UX
            }

            // Add event listeners for automatic filtering
            autoFilterElements.forEach(element => {
                if (element.type === 'text') {
                    // For text inputs, use keyup with debouncing
                    element.addEventListener('keyup', function() {
                        clearTimeout(filterTimeout);
                        showFilterStatus();
                        
                        filterTimeout = setTimeout(() => {
                            applyFilters();
                        }, 1000); // 1 second delay for text input
                    });
                } else {
                    // For select dropdowns, apply immediately
                    element.addEventListener('change', function() {
                        applyFilters();
                    });
                }

                // Remove filtering class when focus is lost
                element.addEventListener('blur', function() {
                    this.classList.remove('filtering');
                });
            });

            // Enhanced reset functionality
            document.getElementById('resetBtn').addEventListener('click', function(e) {
                e.preventDefault();
                
                // Show loading state
                this.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Resetting...';
                this.disabled = true;
                
                // Clear all filters with animation
                autoFilterElements.forEach(element => {
                    element.value = '';
                    element.classList.add('filtering');
                });
                
                showFilterStatus();
                filterStatus.innerHTML = `
                    <div class="spinner-border spinner-border-sm me-2" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <span>Clearing all filters...</span>
                `;
                
                setTimeout(() => {
                    window.location.href = 'panelist_attendance.php';
                }, 1000);
            });

            // Add smooth transitions for record count updates
            const observer = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    if (mutation.type === 'childList' && mutation.target.id === 'recordCount') {
                        mutation.target.style.animation = 'none';
                        setTimeout(() => {
                            mutation.target.style.animation = 'pulse 0.5s ease-in-out';
                        }, 10);
                    }
                });
            });

            if (recordCount) {
                observer.observe(recordCount, { childList: true, subtree: true });
            }

            // Add notification for successful filtering
            function showFilterNotification(message, type = 'info') {
                const notification = document.createElement('div');
                notification.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
                notification.style.cssText = 'top: 80px; right: 20px; z-index: 9999; min-width: 300px;';
                notification.innerHTML = `
                    <i class="fas fa-filter me-2"></i>
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                `;
                
                document.body.appendChild(notification);
                
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.remove();
                    }
                }, 3000);
            }

            // Show notification when filters are active
            const urlParams = new URLSearchParams(window.location.search);
            const activeFilters = [];
            
            if (urlParams.get('search')) activeFilters.push('Search');
            if (urlParams.get('status')) activeFilters.push('Status');
            if (urlParams.get('defense_type')) activeFilters.push('Defense Type');
            
            if (activeFilters.length > 0) {
                showFilterNotification(`Active filters: ${activeFilters.join(', ')}`, 'info');
            }
        });
    </script>
</body>
</html>
<!-- Edit Attendance Modal -->
<?php if ($editRecord): ?>
<div class="modal fade show" id="editModal" tabindex="-1" style="display: block; background: rgba(0,0,0,0.5);">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-white">
                <h5 class="modal-title">
                    <i class="fas fa-edit me-2"></i>
                    Edit Attendance Record
                </h5>
                <a href="panelist_attendance.php" class="btn-close btn-close-white"></a>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="attendance_id" value="<?php echo $editRecord['id']; ?>">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Defense Session</label>
                            <select name="defense_id" class="form-select" required>
                                <?php 
                                $defenses = $conn->query("SELECT ds.id, rg.group_name, ds.defense_date, ds.defense_time, ds.defense_type, ds.defense_result FROM defense_schedules ds JOIN research_groups rg ON ds.group_id = rg.id ORDER BY ds.defense_date DESC")->fetchAll();
                                foreach ($defenses as $defense): 
                                    $status_indicator = '';
                                    if (!empty($defense['defense_result'])) {
                                        $status_indicator = ' [COMPLETED - ' . strtoupper($defense['defense_result']) . ']';
                                    } else {
                                        // Check if defense date has passed
                                        $defense_date = new DateTime($defense['defense_date']);
                                        $current_date = new DateTime();
                                        if ($defense_date < $current_date) {
                                            $status_indicator = ' [PENDING RESULT]';
                                        } else {
                                            $status_indicator = ' [SCHEDULED]';
                                        }
                                    }
                                ?>
                                    <option value="<?php echo $defense['id']; ?>" <?php echo $defense['id'] == $editRecord['defense_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($defense['group_name'] . ' - ' . date('M j, Y', strtotime($defense['defense_date'])) . ' (' . $defense['defense_type'] . ')' . $status_indicator); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Panelist</label>
                            <select name="panelist_id" class="form-select" required>
                                <?php 
                                $panelists = $conn->query("SELECT id, full_name FROM users WHERE role = 'panelist' ORDER BY full_name")->fetchAll();
                                foreach ($panelists as $panelist): 
                                ?>
                                    <option value="<?php echo $panelist['id']; ?>" <?php echo $panelist['id'] == $editRecord['panelist_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($panelist['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Status</label>
                            <select name="status" class="form-select" required>
                                <option value="Present" <?php echo $editRecord['status'] == 'Present' ? 'selected' : ''; ?>>✅ Present</option>
                                <option value="Late" <?php echo $editRecord['status'] == 'Late' ? 'selected' : ''; ?>>⏰ Late</option>
                                <option value="Absent" <?php echo $editRecord['status'] == 'Absent' ? 'selected' : ''; ?>>❌ Absent</option>
                                <option value="Excused" <?php echo $editRecord['status'] == 'Excused' ? 'selected' : ''; ?>>📝 Excused</option>
                            </select>
                        </div>
                        
                        
                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" name="edit_attendance" class="btn btn-warning">
                            <i class="fas fa-save me-2"></i>Update Attendance
                        </button>
                        <a href="panelist_attendance.php" class="btn btn-secondary">
                            <i class="fas fa-times me-2"></i>Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="fas fa-trash me-2"></i>
                    Delete Attendance Record
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to delete the attendance record for <strong id="deleteRecordInfo"></strong>?</p>
                <p class="text-muted">This action cannot be undone.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-2"></i>Cancel
                </button>
                <form method="POST" class="d-inline">
                    <input type="hidden" name="delete_attendance" value="1">
                    <input type="hidden" name="attendance_id" id="deleteAttendanceId">
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-trash me-2"></i>Delete
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Delete confirmation function
function confirmDelete(attendanceId, panelistName) {
    document.getElementById('deleteAttendanceId').value = attendanceId;
    document.getElementById('deleteRecordInfo').textContent = panelistName;
    
    var deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
    deleteModal.show();
}

// Enhanced form validation and interactions
(function() {
    'use strict';
    window.addEventListener('load', function() {
        var forms = document.getElementsByClassName('needs-validation');
        var validation = Array.prototype.filter.call(forms, function(form) {
            form.addEventListener('submit', function(event) {
                if (form.checkValidity() === false) {
                    event.preventDefault();
                    event.stopPropagation();
                }
                form.classList.add('was-validated');
            }, false);
        });
    }, false);
})();

// Auto-hide alerts after 5 seconds
setTimeout(function() {
    var alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        var bsAlert = new bootstrap.Alert(alert);
        bsAlert.close();
    });
}, 5000);

// Reset attendance for new schedule function
function resetAttendanceForNewSchedule(groupName) {
    if (confirm(`Are you sure you want to prepare "${groupName}" for a new schedule?\n\nThis will:\n• Archive current attendance records\n• Mark them as historical data\n• Prepare the system for new defense scheduling\n\nThis action cannot be undone.`)) {
        // Create and submit form
        const form = document.createElement('form');
        form.method = 'POST';
        form.style.display = 'none';
        
        const resetInput = document.createElement('input');
        resetInput.type = 'hidden';
        resetInput.name = 'reset_for_new_schedule';
        resetInput.value = '1';
        
        const groupInput = document.createElement('input');
        groupInput.type = 'hidden';
        groupInput.name = 'group_name';
        groupInput.value = groupName;
        
        form.appendChild(resetInput);
        form.appendChild(groupInput);
        document.body.appendChild(form);
        form.submit();
    }
}

// Enhanced table styling
const tableStyle = document.createElement('style');
tableStyle.textContent = `
    .table th {
        background-color: #f8f9fa;
        border-top: none;
        font-weight: 600;
        color: #495057;
        padding: 1rem 0.75rem;
    }
    
    .table td {
        padding: 1rem 0.75rem;
        vertical-align: middle;
        border-color: #e9ecef;
    }
    
    .table tbody tr:hover {
        background-color: #f8f9fa;
        transition: background-color 0.2s ease;
    }
    
    .status-badge {
        padding: 0.375rem 0.75rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        font-weight: 500;
        display: inline-flex;
        align-items: center;
    }
    
    .status-present {
        background-color: #d4edda;
        color: #155724;
        border: 1px solid #c3e6cb;
    }
    
    .status-late {
        background-color: #fff3cd;
        color: #856404;
        border: 1px solid #ffeaa7;
    }
    
    .status-absent {
        background-color: #f8d7da;
        color: #721c24;
        border: 1px solid #f5c6cb;
    }
    
    .status-excused {
        background-color: #d1ecf1;
        color: #0c5460;
        border: 1px solid #bee5eb;
    }
    
    .btn-group .btn {
        margin-right: 0.25rem;
    }
    
    .btn-group .btn:last-child {
        margin-right: 0;
    }
    
    .avatar-circle {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        font-size: 14px;
        flex-shrink: 0;
    }
    
    .avatar-image {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        object-fit: cover;
        flex-shrink: 0;
    }
`;
document.head.appendChild(tableStyle);
</script>
</body>
</html>
<!-- Edit Attendance Modal -->
<?php if ($editRecord): ?>
<div class="modal fade show" id="editModal" tabindex="-1" style="display: block; background: rgba(0,0,0,0.5);">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-white">
                <h5 class="modal-title">
                    <i class="fas fa-edit me-2"></i>
                    Edit Attendance Record
                </h5>
                <a href="panelist_attendance.php" class="btn-close btn-close-white"></a>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="attendance_id" value="<?php echo $editRecord['id']; ?>">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Defense Session</label>
                            <select name="defense_id" class="form-select" required>
                                <?php 
                                $defenses = $conn->query("SELECT ds.id, rg.group_name, ds.defense_date, ds.defense_time, ds.defense_type FROM defense_schedules ds JOIN research_groups rg ON ds.group_id = rg.id ORDER BY ds.defense_date DESC")->fetchAll();
                                foreach ($defenses as $defense): 
                                ?>
                                    <option value="<?php echo $defense['id']; ?>" <?php echo $defense['id'] == $editRecord['defense_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($defense['group_name'] . ' - ' . date('M j, Y', strtotime($defense['defense_date'])) . ' (' . $defense['defense_type'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Panelist</label>
                            <select name="panelist_id" class="form-select" required>
                                <?php 
                                $panelists = $conn->query("SELECT id, full_name FROM users WHERE role = 'panelist' ORDER BY full_name")->fetchAll();
                                foreach ($panelists as $panelist): 
                                ?>
                                    <option value="<?php echo $panelist['id']; ?>" <?php echo $panelist['id'] == $editRecord['panelist_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($panelist['full_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Status</label>
                            <select name="status" class="form-select" required>
                                <option value="Present" <?php echo $editRecord['status'] == 'Present' ? 'selected' : ''; ?>>✅ Present</option>
                                <option value="Late" <?php echo $editRecord['status'] == 'Late' ? 'selected' : ''; ?>>⏰ Late</option>
                                <option value="Absent" <?php echo $editRecord['status'] == 'Absent' ? 'selected' : ''; ?>>❌ Absent</option>
                                <option value="Excused" <?php echo $editRecord['status'] == 'Excused' ? 'selected' : ''; ?>>📝 Excused</option>
                            </select>
                        </div>
                      
                    
                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" name="edit_attendance" class="btn btn-warning">
                            <i class="fas fa-save me-2"></i>Update Attendance
                        </button>
                        <a href="panelist_attendance.php" class="btn btn-secondary">
                            <i class="fas fa-times me-2"></i>Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>


</script>
