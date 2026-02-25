<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Mark page as visited for navigation tracking
require_once('../includes/page_visit_tracker.php');
$pageTracker = new PageVisitTracker($conn);
$pageTracker->markPageVisited($_SESSION['user_id'], 'view_documents', 'admin');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get filter parameters
$department_filter = isset($_GET['department']) ? $_GET['department'] : '';
$course_filter = isset($_GET['course']) ? $_GET['course'] : '';

// Build WHERE clause for filters
$where_conditions = [];
$params = [];

if (!empty($department_filter)) {
    $where_conditions[] = "dept.id = ?";
    $params[] = $department_filter;
}

if (!empty($course_filter)) {
    $where_conditions[] = "c.id = ?";
    $params[] = $course_filter;
}

$where_clause = "WHERE (d.status = 'admin_review' OR d.status = 'coordinator_approved' OR d.status = 'endorsed_to_admin' OR d.status = 'approved' OR d.status = 'rejected')";
if (!empty($where_conditions)) {
    $where_clause .= " AND " . implode(" AND ", $where_conditions);
}

$stmt = $conn->prepare("SELECT d.id, d.title, d.document_type, d.file_path, d.submission_date, 
           rg.group_name, rg.research_title,
           (SELECT CONCAT(u.first_name, ' ', u.last_name) 
            FROM group_members gm 
            INNER JOIN users u ON gm.user_id = u.id 
            WHERE gm.group_id = d.group_id AND gm.role = 'leader' 
            LIMIT 1) as submitted_by,
           COALESCE(d.status, 'pending') as status,
           coord.full_name as coordinator_name,
           CASE 
               WHEN coord.coordinator_course REGEXP '^[0-9]+$' THEN coord_courses.course_code
               ELSE coord.coordinator_course
           END as coordinator_program,
           advisor.full_name as advisor_name,
           d.advisor_endorsed_at,
           ca.assessment_date as coordinator_approval_date,
           d.submission_date as admin_approval_date,
           d.approved_date,
           d.coordinator_endorsed_at,
           approver.full_name as approved_by_name,
           approver.role as approved_by_role,
           dept.name as department_name,
           c.course_code, c.course_name,
           CASE 
               WHEN d.coordinator_approval_date IS NOT NULL THEN d.coordinator_approval_date
               ELSE d.coordinator_endorsed_at
           END as coordinator_document_approval_date
    FROM documents d
    INNER JOIN research_groups rg ON d.group_id = rg.id
    LEFT JOIN users coord ON rg.coordinator_id = coord.id
    LEFT JOIN courses coord_courses ON coord.coordinator_course = coord_courses.id
    LEFT JOIN users advisor ON d.advisor_id = advisor.id
    LEFT JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    LEFT JOIN users student ON gm.user_id = student.id
    LEFT JOIN courses c ON student.course_id = c.id
    LEFT JOIN departments dept ON c.department_id = dept.id
    LEFT JOIN users approver ON d.approved_by = approver.id
    LEFT JOIN coordinator_assessments ca ON rg.id = ca.group_id
    $where_clause
    ORDER BY d.submission_date DESC");
$stmt->execute($params);    
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all departments for dropdown
$dept_stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all courses for dropdown
$course_stmt = $conn->query("SELECT c.id, c.course_code, c.course_name, c.department_id, d.name as department_name FROM courses c JOIN departments d ON c.department_id = d.id ORDER BY d.name, c.course_code");
$courses = $course_stmt->fetchAll(PDO::FETCH_ASSOC);

// Ensure all documents have a proper status
foreach ($documents as &$doc) {
    if (empty($doc['status']) || !in_array($doc['status'], ['pending', 'approved', 'rejected'])) {
        $doc['status'] = 'pending';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            /* Enhanced Blue, White, Yellow Color Palette */
            --primary-blue: #0056b3;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-blue: #60a5fa;
            --dark-blue: #1e40af;
            
            --primary-yellow: #0056b3;
            --secondary-yellow: #0056b3;
            --light-yellow: #f8fafc;
            --accent-yellow: #fcd34d;
            --dark-yellow: #d97706;
            
            --pure-white: #ffffff;
            --off-white: #fefefe;
            --light-gray: #f8fafc;
            --medium-gray: #64748b;
            --dark-gray: #1e293b;
            --border-gray: #e2e8f0;
            
            --success-color: #0056b3;
            --danger-color: #0056b3;
            --warning-color: #0056b3;
            
            /* Enhanced Shadows */
            --shadow-xs: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-sm: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            
            /* Enhanced Gradients */
            --gradient-blue: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            --gradient-yellow: linear-gradient(135deg, var(--primary-yellow) 0%, var(--secondary-yellow) 100%);
            --gradient-success: linear-gradient(135deg, #10b981 0%, #059669 100%);
            --gradient-danger: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            
            --border-radius-sm: 8px;
            --border-radius: 12px;
            --border-radius-lg: 16px;
            --border-radius-xl: 20px;
            
            --transition-fast: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            --transition-slow: all 0.5s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-gray) 0%, var(--off-white) 100%);
            color: var(--dark-gray);
            line-height: 1.6;
            min-height: 100vh;
            padding: 2rem 0;
            overflow-x: hidden;
        }

        /* Enhanced Animations */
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

        @keyframes slideInRight {
            from {
                opacity: 0;
                transform: translateX(30px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
        }

        @keyframes shimmer {
            0% {
                background-position: -200px 0;
            }
            100% {
                background-position: calc(200px + 100%) 0;
            }
        }

        @keyframes bounce {
            0%, 20%, 53%, 80%, 100% {
                transform: translate3d(0, 0, 0);
            }
            40%, 43% {
                transform: translate3d(0, -8px, 0);
            }
            70% {
                transform: translate3d(0, -4px, 0);
            }
            90% {
                transform: translate3d(0, -2px, 0);
            }
        }

        .main-container {
            max-width: none;
            width: 100%;
            margin: 80px 0 0; /* Remove auto centering, keep top margin */
            padding: 0 2rem; /* Increase padding for better spacing on full width */
            animation: fadeInUp 0.8s ease-out;
        }

        .header-section {
            background: var(--pure-white);
            border-radius: var(--border-radius-lg);
            box-shadow: var(--shadow-lg);
            padding: 3rem;
            margin-bottom: 2rem;
            border: 1px solid var(--border-gray);
            position: relative;
            overflow: hidden;
            animation: fadeInUp 0.6s ease-out;
        }

        .header-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-blue);
        }

        .header-title {
            background: var(--gradient-blue);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-weight: 800;
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            animation: slideInRight 0.8s ease-out 0.2s both;
        }

        .header-title i {
            background: var(--gradient-yellow);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            animation: bounce 2s infinite;
        }

        .header-subtitle {
            color: var(--medium-gray);
            font-size: 1.2rem;
            margin-bottom: 2.5rem;
            font-weight: 500;
            animation: fadeInUp 0.8s ease-out 0.4s both;
        }

        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--pure-white);
            border-radius: var(--border-radius-lg);
            padding: 2rem;
            box-shadow: var(--shadow-md);
            transition: var(--transition);
            border: 2px solid transparent;
            position: relative;
            overflow: hidden;
            animation: fadeInUp 0.6s ease-out calc(0.1s * var(--delay)) both;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.4), transparent);
            transition: var(--transition);
        }

        .stat-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: var(--shadow-xl);
        }

        .stat-card:hover::before {
            left: 100%;
        }

        .stat-card.pending {
            border-color: var(--primary-yellow);
            background: linear-gradient(135deg, var(--light-yellow) 0%, var(--pure-white) 100%);
            --delay: 1;
        }

        .stat-card.approved {
            border-color: var(--success-color);
            background: linear-gradient(135deg, #ecfdf5 0%, var(--pure-white) 100%);
            --delay: 2;
        }

        .stat-card.rejected {
            border-color: var(--danger-color);
            background: linear-gradient(135deg, #fef2f2 0%, var(--pure-white) 100%);
            --delay: 3;
        }

        .stat-card.total {
            border-color: var(--primary-blue);
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 100%);
            --delay: 0;
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
            background: var(--gradient-blue);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            transition: var(--transition);
        }

        .stat-card:hover .stat-number {
            animation: pulse 1s ease-in-out;
        }

        .stat-label {
            color: var(--medium-gray);
            font-size: 1rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .controls-section {
            background: var(--pure-white);
            border-radius: var(--border-radius-lg);
            box-shadow: var(--shadow-lg);
            padding: 2.5rem;
            margin-bottom: 2rem;
            display: flex;
            flex-wrap: wrap;
            gap: 1.5rem;
            align-items: center;
            justify-content: space-between;
            border: 1px solid var(--border-gray);
            animation: fadeInUp 0.8s ease-out 0.6s both;
        }

        .search-container {
            flex: 1;
            min-width: 320px;
            position: relative;
        }

        .search-input {
            width: 100%;
            padding: 1rem 1.5rem 1rem 3rem;
            border: 2px solid var(--border-gray);
            border-radius: var(--border-radius-lg);
            font-size: 1rem;
            transition: var(--transition);
            background: var(--pure-white);
            font-weight: 500;
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 4px rgba(30, 58, 138, 0.1);
            transform: translateY(-2px);
        }

        .search-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--medium-gray);
            font-size: 1.1rem;
            transition: var(--transition);
        }

        .search-input:focus + .search-icon {
            color: var(--primary-blue);
        }

        .filter-buttons {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        .filter-btn {
            padding: 0.75rem 1.5rem;
            border: 2px solid var(--border-gray);
            border-radius: var(--border-radius-xl);
            font-weight: 600;
            transition: var(--transition);
            background: var(--pure-white);
            color: var(--dark-gray);
            cursor: pointer;
            position: relative;
            overflow: hidden;
        }

        .filter-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: var(--gradient-blue);
            transition: var(--transition);
            z-index: -1;
        }

        .filter-btn:hover {
            transform: translateY(-3px);
            border-color: var(--primary-blue);
            color: var(--primary-blue);
            box-shadow: var(--shadow-md);
        }

        .filter-btn.active {
            background: var(--gradient-yellow);
            color: var(--dark-gray);
            border-color: var(--primary-yellow);
            box-shadow: var(--shadow-lg);
            transform: translateY(-2px);
        }

        .filter-btn.active::before {
            left: 0;
        }

        .documents-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 2rem;
            animation: fadeInUp 1s ease-out 0.8s both;
        }

        .document-card {
            background: var(--pure-white);
            border-radius: var(--border-radius-lg);
            box-shadow: var(--shadow-md);
            transition: var(--transition);
            overflow: hidden;
            border: 1px solid var(--border-gray);
            position: relative;
            animation: fadeInUp 0.6s ease-out calc(0.1s * var(--card-delay)) both;
        }

        .document-card:nth-child(odd) {
            --card-delay: 1;
        }

        .document-card:nth-child(even) {
            --card-delay: 2;
        }

        .document-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-blue);
            transform: scaleX(0);
            transition: var(--transition);
        }

        .document-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: var(--shadow-xl);
        }

        .document-card:hover::before {
            transform: scaleX(1);
        }

        .card-header-custom {
            padding: 2rem;
            border-bottom: 1px solid var(--border-gray);
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 100%);
            position: relative;
        }

        .document-title {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 1rem;
            line-height: 1.4;
            transition: var(--transition);
        }

        .document-card:hover .document-title {
            color: var(--dark-blue);
        }

        .document-meta {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--medium-gray);
            font-size: 0.95rem;
            font-weight: 500;
        }

        .meta-item i {
            color: var(--primary-yellow);
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: var(--border-radius-xl);
            font-size: 0.85rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: var(--transition);
        }

        .status-pending {
            background: var(--gradient-yellow);
            color: var(--dark-yellow);
            border: 1px solid var(--primary-yellow);
        }

        .status-approved {
            background: var(--gradient-success);
            color: var(--pure-white);
            border: 1px solid var(--success-color);
        }

        .status-rejected {
            background: var(--gradient-danger);
            color: var(--pure-white);
            border: 1px solid var(--danger-color);
        }

        .card-body-custom {
            padding: 2rem;
        }

        .document-info {
            margin-bottom: 2rem;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--border-gray);
            transition: var(--transition);
        }

        .info-row:hover {
            background: var(--light-gray);
            margin: 0 -1rem;
            padding-left: 1rem;
            padding-right: 1rem;
            border-radius: var(--border-radius-sm);
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: 600;
            color: var(--medium-gray);
            font-size: 0.95rem;
        }

        .info-value {
            color: var(--dark-gray);
            font-weight: 600;
            text-align: right;
        }

        .action-buttons {
            display: flex;
            gap: 0.75rem;
            margin-top: 1.5rem;
        }

        .action-btn {
            flex: 1;
            padding: 1rem;
            border: none;
            border-radius: var(--border-radius);
            font-weight: 600;
            transition: var(--transition);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            text-decoration: none;
            position: relative;
            overflow: hidden;
        }

        .action-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.2);
            transition: var(--transition);
        }

        .action-btn:hover::before {
            left: 100%;
        }

        .btn-approve {
            background: var(--gradient-success);
            color: var(--pure-white);
            border: 1px solid var(--success-color);
        }

        .btn-approve:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .btn-reject {
            background: var(--gradient-danger);
            color: var(--pure-white);
            border: 1px solid var(--danger-color);
        }

        .btn-reject:hover {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .btn-view {
            background: var(--gradient-blue);
            color: var(--pure-white);
            text-decoration: none;
            margin-bottom: 1rem;
            border: 1px solid var(--primary-blue);
        }

        .btn-view:hover {
            background: linear-gradient(135deg, var(--dark-blue) 0%, var(--primary-blue) 100%);
            color: var(--pure-white);
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .empty-state {
            text-align: center;
            padding: 5rem 2rem;
            background: var(--pure-white);
            border-radius: var(--border-radius-lg);
            box-shadow: var(--shadow-lg);
            animation: fadeInUp 1s ease-out;
        }

        .empty-icon {
            font-size: 5rem;
            color: var(--medium-gray);
            margin-bottom: 2rem;
            animation: bounce 2s infinite;
        }

        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            backdrop-filter: blur(8px);
        }

        .loading-spinner {
            width: 60px;
            height: 60px;
            border: 4px solid var(--border-gray);
            border-top: 4px solid var(--primary-blue);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .fade-in {
            animation: fadeInUp 0.8s ease-out;
        }

        .success-notification {
            position: fixed;
            top: 2rem;
            right: 2rem;
            background: var(--gradient-success);
            color: var(--pure-white);
            padding: 1.5rem 2rem;
            border-radius: var(--border-radius-lg);
            box-shadow: var(--shadow-xl);
            z-index: 1000;
            animation: slideIn 0.4s ease-out;
            font-weight: 600;
        }

        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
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
            box-shadow: 0 14px 15px rgba(10, 45, 163, 0.3);
            z-index: 9999;
            font-weight: 600;
        }

        .back-button:hover {
            background: #004494;
            color: #ffffff;
            text-decoration: none;
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
        }

        .back-button i {
            transition: var(--transition);
        }

        .back-button:hover i {
            transform: translateX(-3px);
        }

        /* Enhanced Responsive Design */
        @media (max-width: 768px) {
            .header-title {
                font-size: 2rem;
                flex-direction: column;
                text-align: center;
            }
            
            .documents-grid {
                grid-template-columns: 1fr;
            }
            
            .controls-section {
                flex-direction: column;
                align-items: stretch;
            }
            
            .search-container {
                min-width: auto;
            }
            
            .filter-buttons {
                justify-content: center;
            }
            
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }

        @media (max-width: 480px) {
            .stats-container {
                grid-template-columns: 1fr;
            }
            
            .header-section {
                padding: 2rem;
            }
            
            .controls-section {
                padding: 1.5rem;
            }
        }

        /* Scroll animations */
        @media (prefers-reduced-motion: no-preference) {
            .document-row {
                opacity: 0;
                transform: translateY(20px);
                animation: fadeInUp 0.6s ease-out forwards;
            }
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        
        .filter-group .form-label {
            margin-bottom: 0;
            color: var(--medium-gray);
            font-size: 0.9rem;
        }
        
        .filter-group .form-select {
            border: 2px solid var(--border-gray);
            border-radius: var(--border-radius);
            padding: 0.75rem;
            font-weight: 500;
            transition: var(--transition);
        }
        
        .filter-group .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 4px rgba(30, 58, 138, 0.1);
        }

        /* Enhanced hover effects for better interactivity */
        .stat-card:hover .stat-number {
            transform: scale(1.1);
        }

        .document-card:hover .status-badge {
            transform: scale(1.05);
        }

        /* Improved focus states for accessibility */
        .filter-btn:focus,
        .action-btn:focus,
        .search-input:focus {
            outline: 2px solid var(--primary-blue);
            outline-offset: 2px;
        }

        /* Table Styling with Blue, White, and Yellow Theme */
        .table-responsive {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow-x: auto;
            margin-top: 2rem;
        }
        
        .documents-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 0.9rem;
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        
        .documents-table thead {
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
            color: white;
        }
        
        .documents-table thead th {
            padding: 1.25rem 1rem;
            text-align: left;
            font-weight: 600;
            border-bottom: 3px solid #fbbf24;
            position: sticky;
            top: 0;
            z-index: 10;
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
            color: white;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
            cursor: pointer;
            user-select: none;
            transition: all 0.3s ease;
            position: relative;
        }

        .documents-table thead th:hover {
            background: linear-gradient(135deg, #1e40af 0%, #2563eb 100%);
            transform: translateY(-1px);
        }

        .documents-table thead th.sortable::after {
            content: '\f0dc';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            opacity: 0.5;
            transition: all 0.3s ease;
        }

        .documents-table thead th.sortable:hover::after {
            opacity: 1;
        }

        .documents-table thead th.sort-asc::after {
            content: '\f0de';
            opacity: 1;
            color: #fbbf24;
        }

        .documents-table thead th.sort-desc::after {
            content: '\f0dd';
            opacity: 1;
            color: #fbbf24;
        }
        
        .documents-table tbody tr {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border-bottom: 1px solid #e2e8f0;
        }
        
        .documents-table tbody tr:nth-child(even) {
            background-color: #fffbeb;
        }
        
        .documents-table tbody tr:nth-child(odd) {
            background-color: white;
        }
        
        .documents-table tbody tr:hover {
            background: linear-gradient(135deg, #f0f9ff 0%, #fefce8 100%);
            transform: translateY(-1px);
            box-shadow: 0 8px 25px rgba(59, 130, 246, 0.15);
        }
        
        .documents-table td {
            padding: 1.25rem 1rem;
            vertical-align: middle;
            border-right: 1px solid #f1f5f9;
            transition: all 0.2s ease;
        }
        
        .documents-table td:last-child {
            border-right: none;
        }
        
        /* Cell-specific styling */
        .document-title-cell {
            font-weight: 600;
            color: #1e3a8a;
            max-width: 200px;
            word-wrap: break-word;
        }
        
        .group-name-cell {
            color: #374151;
            font-weight: 500;
        }
        
        .group-name-cell i {
            color: #3b82f6;
            margin-right: 0.5rem;
        }
        
        .research-title-cell {
            max-width: 250px;
            word-wrap: break-word;
            line-height: 1.4;
        }
        
        .document-type-cell {
            font-weight: 600;
            color: #7c2d12;
            background: #fef3c7;
            border-radius: 4px;
            padding: 0.25rem 0.5rem;
            text-align: center;
        }
        
        .department-cell,
        .course-cell {
            font-size: 0.85rem;
            color: #4b5563;
        }
        
        .coordinator-cell {
            font-weight: 500;
            color: #1f2937;
        }
        
        .date-cell {
            font-family: 'Courier New', monospace;
            color: #6b7280;
            white-space: nowrap;
        }
        
        .status-cell {
            text-align: center;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.75px;
            margin-bottom: 0.25rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            position: relative;
            overflow: hidden;
        }
        
        .status-badge::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s;
        }
        
        .status-badge:hover::before {
            left: 100%;
        }
        
        .status-pending {
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            color: #92400e;
            border: 2px solid #fcd34d;
        }
        
        .status-approved {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border: 2px solid #34d399;
        }
        
        .status-rejected {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            border: 2px solid #f87171;
        }
        
        .status-endorsed {
            background: linear-gradient(135deg, #3b82f6 0%, #1e40af 100%);
            color: white;
        }
        
        .approval-info {
            display: flex;
            flex-direction: column;
            gap: 0.125rem;
        }
        
        .approval-date {
            color: #6b7280;
            font-size: 0.7rem;
        }
        
        .approval-by {
            color: #10b981;
            font-size: 0.7rem;
            font-weight: 500;
        }
        
        .actions-cell {
            text-align: center;
            white-space: nowrap;
            vertical-align: middle;
            padding: 1rem 0.75rem;
        }
        
        .action-buttons {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            justify-content: center;
            align-items: center;
            height: 100%;
            min-height: 80px;
        }
        
        .action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 80px;
            height: 32px;
            border: none;
            border-radius: 8px;
            font-size: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            flex-shrink: 0;
            position: relative;
            overflow: hidden;
        }
        
        .action-btn::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            background: rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            transform: translate(-50%, -50%);
            transition: width 0.3s, height 0.3s;
        }
        
        .action-btn:hover::before {
            width: 100%;
            height: 100%;
        }
        
        .btn-view {
            background: linear-gradient(135deg, #3b82f6 0%, #1e40af 100%);
            color: white;
        }
        
        .btn-view:hover {
            background: linear-gradient(135deg, #1e40af 0%, #1e3a8a 100%);
            transform: translateY(-2px) scale(1.05);
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.4);
        }
        
        .btn-view.disabled {
            background: #6b7280;
            cursor: not-allowed;
            opacity: 0.6;
        }
        
        .btn-approve {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }
        
        .btn-approve:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            transform: translateY(-2px) scale(1.05);
            box-shadow: 0 8px 20px rgba(16, 185, 129, 0.4);
        }
        
        .btn-reject {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }
        
        .btn-reject:hover {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            transform: translateY(-2px) scale(1.05);
            box-shadow: 0 8px 20px rgba(239, 68, 68, 0.4);
        }
        
        /* Responsive table */
        @media (max-width: 1200px) {
            .documents-table {
                font-size: 0.8rem;
            }
            
            .documents-table th,
            .documents-table td {
                padding: 0.75rem 0.5rem;
            }
        }
        
        @media (max-width: 768px) {
            .table-responsive {
                margin: 1rem;
            }
            
            .documents-table {
                font-size: 0.75rem;
            }
            
            .documents-table th,
            .documents-table td {
                padding: 0.5rem 0.25rem;
            }
            
            .action-btn {
                width: 2rem;
                height: 2rem;
                font-size: 0.75rem;
            }
        }
        
        /* Animation for table rows */
        .document-row {
            opacity: 0;
            transform: translateY(20px);
            animation: fadeInUp 0.6s ease-out forwards;
        }
        
        .document-row:nth-child(even) {
            animation-delay: 0.1s;
        }
        
        .document-row:nth-child(odd) {
            animation-delay: 0.2s;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <!-- Back to Dashboard Button -->
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <!-- Header Section -->
        <div class="header-section fade-in">
            <h1 class="header-title">
                <i class="fas fa-file-alt"></i>
                Document Management System
            </h1>
            <p class="header-subtitle">Review and manage research documents submitted by groups with enhanced workflow</p>
            
            <!-- Statistics Cards -->
            <div class="stats-container">
                <?php
                $stats = [
                    'total' => count($documents),
                    'pending' => count(array_filter($documents, fn($d) => ($d['status'] ?? 'pending') === 'pending')),
                    'approved' => count(array_filter($documents, fn($d) => ($d['status'] ?? 'pending') === 'approved')),
                    'rejected' => count(array_filter($documents, fn($d) => ($d['status'] ?? 'pending') === 'rejected'))
                ];
                ?>
                <div class="stat-card total">
                    <div class="stat-number"><?php echo $stats['total']; ?></div>
                    <div class="stat-label">Total Documents</div>
                </div>
                <div class="stat-card pending">
                    <div class="stat-number"><?php echo $stats['pending']; ?></div>
                    <div class="stat-label">Pending Review</div>
                </div>
                <div class="stat-card approved">
                    <div class="stat-number"><?php echo $stats['approved']; ?></div>
                    <div class="stat-label">Approved</div>
                </div>
                <div class="stat-card rejected">
                    <div class="stat-number"><?php echo $stats['rejected']; ?></div>
                    <div class="stat-label">Rejected</div>
                </div>
            </div>
        </div>

        <!-- Controls Section -->
        <div class="controls-section fade-in">
            <!-- Filter Form -->
            <form method="GET" class="d-flex flex-wrap gap-3 align-items-end mb-3" id="filterForm">
                <div class="filter-group">
                    <label for="department" class="form-label fw-bold">Department</label>
                    <select name="department" id="department" class="form-select" style="min-width: 200px;" onchange="handleDepartmentChange();">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo $dept['id']; ?>" <?php if ($department_filter == $dept['id']) echo 'selected'; ?>>
                                <?php echo htmlspecialchars($dept['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label for="course" class="form-label fw-bold">Course</label>
                    <select name="course" id="course" class="form-select" style="min-width: 250px;" onchange="submitFilterForm();">
                        <option value="">All Courses</option>
                        <?php foreach ($courses as $course): ?>
                            <option value="<?php echo $course['id']; ?>" 
                                    data-department="<?php echo $course['department_id']; ?>"
                                    <?php if ($course_filter == $course['id']) echo 'selected'; ?>
                                    <?php if (!empty($department_filter) && $department_filter != $course['department_id']) echo 'style="display:none;"'; ?>>
                                <?php echo htmlspecialchars($course['course_code'] . ' - ' . $course['course_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <?php if (!empty($department_filter) || !empty($course_filter)): ?>
                        <a href="view_documents.php" class="btn btn-outline-secondary">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    <?php endif; ?>
                </div>
            </form>
            
            <div class="search-container">
                <input type="text" class="search-input" placeholder="Search documents, groups, or research titles...">
                <i class="fas fa-search search-icon"></i>
            </div>
            <div class="filter-buttons">
                <button class="filter-btn active" data-filter="all">All Documents</button>
                <button class="filter-btn" data-filter="pending">Pending</button>
                <button class="filter-btn" data-filter="approved">Approved</button>
                <button class="filter-btn" data-filter="rejected">Rejected</button>
            </div>
        </div>

        <!-- Documents Table -->
        <div class="documents-container">
            <?php if ($documents): ?>
                <div class="table-responsive">
                    <table class="documents-table" id="documentsTable">
                        <thead>
                            <tr>
                                <th class="sortable" data-column="title">Document Title</th>
                                <th class="sortable" data-column="group_name">Group Name</th>
                                <th class="sortable" data-column="research_title">Research Title</th>
                                <th class="sortable" data-column="document_type">Document Type</th>
                                <th class="sortable" data-column="department_name">Department</th>
                                <th class="sortable" data-column="course_code">Course</th>
                                <th class="sortable" data-column="coordinator_name">Subject Teacher</th>
                                <th class="sortable" data-column="submission_date">Date Submitted</th>
                                <th class="sortable" data-column="status">Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($documents as $doc): ?>
                                <tr class="document-row fade-in" data-status="<?php echo htmlspecialchars($doc['status'] ?? 'pending'); ?>">
                                    <td class="document-title-cell">
                                        <?php echo htmlspecialchars($doc['title'] ?? 'Untitled Document'); ?>
                                    </td>
                                    <td class="group-name-cell">
                                        <i class="fas fa-users"></i>
                                        <?php echo htmlspecialchars($doc['group_name'] ?? 'Unknown Group'); ?>
                                    </td>
                                    <td class="research-title-cell">
                                        <?php if (!empty($doc['research_title'])): ?>
                                            <?php echo htmlspecialchars($doc['research_title']); ?>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars($doc['title'] ?? 'No title available'); ?>
                                            <small class="text-muted"><br>(Document Title)</small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="document-type-cell">
                                        <?php echo htmlspecialchars($doc['document_type'] ?? 'PROPOSAL'); ?>
                                    </td>
                                    <td class="department-cell">
                                        <?php echo htmlspecialchars($doc['department_name'] ?? 'N/A'); ?>
                                    </td>
                                    <td class="course-cell">
                                        <?php if ($doc['course_code'] && $doc['course_name']): ?>
                                            <?php echo htmlspecialchars($doc['course_code'] . ' - ' . $doc['course_name']); ?>
                                        <?php else: ?>
                                            N/A
                                        <?php endif; ?>
                                    </td>
                                    <td class="coordinator-cell">
                                        <?php if ($doc['coordinator_name']): ?>
                                            <?php echo htmlspecialchars($doc['coordinator_name']); ?>
                                            <?php if ($doc['coordinator_program']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($doc['coordinator_program']); ?></small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            N/A
                                        <?php endif; ?>
                                    </td>
                                    <td class="date-cell">
                                        <?php echo $doc['submission_date'] ? date('M d, Y', strtotime($doc['submission_date'])) : 'Unknown Date'; ?>
                                    </td>
                                    <td class="status-cell">
                                        <?php 
                                        $status = $doc['status'] ?? 'pending';
                                        switch($status) {
                                            case 'admin_review':
                                                echo '<span class="status-badge status-endorsed">ENDORSED BY COORDINATOR</span>';
                                                if (!empty($doc['coordinator_endorsed_at'])) {
                                                    echo '<br><small class="text-muted">Endorsed on ' . date('M d, Y', strtotime($doc['coordinator_endorsed_at'])) . '</small>';
                                                }
                                                if (!empty($doc['coordinator_endorsed_by_name'])) {
                                                    echo '<br><small class="text-muted">by ' . htmlspecialchars($doc['coordinator_endorsed_by_name']) . '</small>';
                                                } elseif (!empty($doc['coordinator_name'])) {
                                                    echo '<br><small class="text-muted">by ' . htmlspecialchars($doc['coordinator_name']) . '</small>';
                                                }
                                                break;
                                            case 'coordinator_approved':
                                                echo '<span class="status-badge status-approved">Approved by Coordinator</span>';
                                                break;
                                            case 'approved':
                                                echo '<span class="status-badge status-approved">Approved</span>';
                                                break;
                                            case 'rejected':
                                                echo '<span class="status-badge status-rejected">Rejected</span>';
                                                break;
                                            case 'pending':
                                            default:
                                                echo '<span class="status-badge status-pending">Pending</span>';
                                                break;
                                        }
                                        ?>
                                        <?php if ($doc['status'] === 'approved' || $doc['status'] === 'rejected' || $doc['status'] === 'admin_review'): ?>
                                            <div class="approval-info">
                                                <small class="approval-date">
                                                    <?php 
                                                    if ($doc['status'] === 'admin_review' && $doc['coordinator_endorsed_at']) {
                                                        echo date('M d, Y', strtotime($doc['coordinator_endorsed_at']));
                                                    } else {
                                                        $approval_date = $doc['approved_date'] ?: $doc['coordinator_approval_date'] ?: $doc['admin_approval_date'];
                                                        echo $approval_date ? date('M d, Y', strtotime($approval_date)) : date('M d, Y');
                                                    }
                                                    ?>
                                                </small>
                                                <small class="approval-by">
                                                    <?php 
                                                    if ($doc['status'] === 'admin_review'): ?>
                                                        Endorsed by <?php echo htmlspecialchars($doc['coordinator_name'] ?: 'Coordinator'); ?>
                                                    <?php else:
                                                        $action_text = $doc['status'] === 'approved' ? 'Approved' : 'Rejected';
                                                        
                                                        // Check role-based approval display - prioritize actual approver over endorser
                                                        if ($doc['approved_by_role'] === 'admin' && $doc['approved_by_name']): ?>
                                                            <?php echo $action_text; ?> by Admin <?php echo htmlspecialchars($doc['approved_by_name']); ?>
                                                        <?php elseif ($doc['approved_by_role'] === 'coordinator' && $doc['approved_by_name']): ?>
                                                            <?php echo $action_text; ?> by Subject Teacher <?php echo htmlspecialchars($doc['approved_by_name']); ?>
                                                        <?php elseif ($doc['coordinator_name'] && ($doc['coordinator_approval_date'] || $doc['coordinator_document_approval_date'])): ?>
                                                            <?php echo $action_text; ?> by Subject Teacher <?php echo htmlspecialchars($doc['coordinator_name']); ?>
                                                        <?php elseif ($doc['advisor_endorsed_at'] && $doc['advisor_name']): ?>
                                                            <?php echo $action_text; ?> by Advisor <?php echo htmlspecialchars($doc['advisor_name']); ?>
                                                        <?php elseif ($doc['approved_by_name']): ?>
                                                            <?php echo $action_text; ?> by <?php echo htmlspecialchars($doc['approved_by_name']); ?>
                                                        <?php else: ?>
                                                            <?php echo $action_text; ?> <?php echo htmlspecialchars($doc['approved_by_name'] ?: 'Administrator'); ?>
                                                        <?php endif;
                                                    endif; ?>
                                                </small>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="actions-cell">
                                        <div class="action-buttons">
                                            <?php if (!empty($doc['file_path'])): ?>
                                                <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" 
                                                   class="action-btn btn-view" 
                                                   target="_blank"
                                                   title="View Document">
                                                    VIEW
                                                </a>
                                            <?php else: ?>
                                                <span class="action-btn btn-view disabled" title="No File Available">
                                                    VIEW
                                                </span>
                                            <?php endif; ?>
                                            
                                            <?php if ($doc['status'] === 'admin_review' || $doc['status'] === 'coordinator_approved' || $doc['status'] === 'endorsed_to_admin'): ?>
                                            <button class="action-btn btn-approve" 
                                                    data-id="<?php echo $doc['id'] ?? 0; ?>" 
                                                    data-action="approve"
                                                    title="Final Approve Document">
                                                FINAL APPROVE
                                            </button>
                                            <button class="action-btn btn-reject" 
                                                    data-id="<?php echo $doc['id'] ?? 0; ?>" 
                                                    data-action="reject"
                                                    title="Reject Document">
                                                REJECT
                                            </button>
                                            <?php elseif ($doc['status'] === 'approved'): ?>
                                                <span class="action-btn btn-approved disabled">APPROVED</span>
                                            <?php elseif ($doc['status'] === 'rejected'): ?>
                                                <span class="action-btn btn-rejected disabled">REJECTED</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state fade-in">
                    <i class="fas fa-inbox empty-icon"></i>
                    <h3>No Documents Found</h3>
                    <p>There are no documents submitted for review at this time.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay" style="display: none;">
        <div class="loading-spinner"></div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            // Enhanced search functionality with debouncing for table
            let searchTimeout;
            $('.search-input').on('input', function() {
                clearTimeout(searchTimeout);
                const searchTerm = $(this).val().toLowerCase();
                
                searchTimeout = setTimeout(() => {
                    $('.document-row').each(function() {
                        const rowText = $(this).text().toLowerCase();
                        if (rowText.includes(searchTerm)) {
                            $(this).show().addClass('fade-in');
                        } else {
                            $(this).hide().removeClass('fade-in');
                        }
                    });
                }, 300);
            });

            // Enhanced filter functionality with animations for table
            $('.filter-btn[data-filter]').on('click', function() {
                $('.filter-btn[data-filter]').removeClass('active');
                $(this).addClass('active');
                
                const filter = $(this).data('filter');
                $('.document-row').each(function() {
                    const $row = $(this);
                    if (filter === 'all' || $row.data('status') === filter) {
                        $row.show().addClass('fade-in');
                    } else {
                        $row.hide().removeClass('fade-in');
                    }
                });
            });
            
            // Department filter change handler
            $('#department').on('change', function() {
                const selectedDept = $(this).val();
                const $courseSelect = $('#course');
                
                // Reset course selection
                $courseSelect.val('');
                
                // Show/hide course options based on department
                $courseSelect.find('option').each(function() {
                    const $option = $(this);
                    if ($option.val() === '' || !selectedDept || $option.data('department') == selectedDept) {
                        $option.show();
                    } else {
                        $option.hide();
                    }
                });
            });
            
            // Initialize department filter on page load
            $('#department').trigger('change');
            
            // Add updateCourseOptions function for inline onchange
            window.updateCourseOptions = function() {
                $('#department').trigger('change');
            };

            // Enhanced action buttons with improved feedback
            $('.action-btn[data-action]').on('click', function(e) {
                e.preventDefault();
                
                const $btn = $(this);
                const documentId = $btn.data('id');
                const action = $btn.data('action');
                const $row = $btn.closest('.document-row');
                
                // Validate inputs
                if (!documentId || !action) {
                    showNotification('Invalid document or action', 'error');
                    return;
                }
                
                // Add loading state to button
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Processing...');
                
                // Show loading overlay
                $('#loadingOverlay').show();
                
                const statusToSend = action === 'approve' ? 'approved' : 'rejected';
                
                $.ajax({
                    url: 'update_document_status.php',
                    type: 'POST',
                    data: {
                        document_id: parseInt(documentId),
                        status: statusToSend
                    },
                    timeout: 10000,
                    success: function(response) {
                        $('#loadingOverlay').hide();
                        
                        let result;
                        if (typeof response === 'string') {
                            try {
                                result = JSON.parse(response);
                            } catch (e) {
                                result = { success: response.includes('success') || response.includes('Success') };
                            }
                        } else {
                            result = response;
                        }
                        
                        if (result.success || result.status === 'success') {
                            // Update status badge with animation
                            const $statusBadge = $row.find('.status-badge');
                            $statusBadge.removeClass('status-pending status-approved status-rejected')
                                       .addClass('status-' + statusToSend)
                                       .text(statusToSend.charAt(0).toUpperCase() + statusToSend.slice(1));
                            
                            // Update row data attribute
                            $row.attr('data-status', statusToSend);
                            
                            // Add success animation to row
                            $row.addClass('pulse');
                            setTimeout(() => $row.removeClass('pulse'), 1000);
                            
                            // Show success notification
                            showNotification('Document ' + statusToSend + ' successfully!');
                            
                            // Update statistics with animation
                            updateStats();
                            
                        } else {
                            const errorMsg = result.message || result.error || 'Unknown error occurred';
                            showNotification('Error: ' + errorMsg, 'error');
                        }
                        
                        // Reset button state
                        resetButtonState($btn, action);
                    },
                    error: function(xhr, status, error) {
                        $('#loadingOverlay').hide();
                        
                        let errorMessage = 'Connection error';
                        if (xhr.status === 404) {
                            errorMessage = 'update_document_status.php file not found';
                        } else if (xhr.status === 500) {
                            errorMessage = 'Server error - check your PHP file';
                        } else if (status === 'timeout') {
                            errorMessage = 'Request timed out';
                        }
                        
                        showNotification(errorMessage, 'error');
                        resetButtonState($btn, action);
                    }
                });
            });

            function resetButtonState($btn, action) {
                $btn.prop('disabled', false);
                if (action === 'approve') {
                    $btn.html('APPROVE');
                } else {
                    $btn.html('REJECTED');
                }
            }

            function showNotification(message, type = 'success') {
                const $notification = $('<div class="success-notification">' + message + '</div>');
                if (type === 'error') {
                    $notification.css('background', 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)');
                }
                
                $('body').append($notification);
                
                setTimeout(function() {
                    $notification.fadeOut(function() {
                        $(this).remove();
                    });
                }, 4000);
            }

            function updateStats() {
                const total = $('.document-row').length;
                const pending = $('.document-row[data-status="pending"]').length;
                const approved = $('.document-row[data-status="approved"]').length;
                const rejected = $('.document-row[data-status="rejected"]').length;
                
                // Animate number changes
                animateNumber('.stat-card.total .stat-number', total);
                animateNumber('.stat-card.pending .stat-number', pending);
                animateNumber('.stat-card.approved .stat-number', approved);
                animateNumber('.stat-card.rejected .stat-number', rejected);
            }

            function animateNumber(selector, newValue) {
                const $element = $(selector);
                const currentValue = parseInt($element.text()) || 0;
                
                $({ value: currentValue }).animate({ value: newValue }, {
                    duration: 800,
                    easing: 'swing',
                    step: function() {
                        $element.text(Math.floor(this.value));
                    },
                    complete: function() {
                        $element.text(newValue);
                    }
                });
            }

            // Add scroll animations
            const observerOptions = {
                threshold: 0.1,
                rootMargin: '0px 0px -50px 0px'
            };

            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.animationDelay = '0s';
                        entry.target.classList.add('fade-in');
                    }
                });
            }, observerOptions);

            // Observe all document rows
            $('.document-row').each(function() {
                observer.observe(this);
            });
        });
        
        // Function to automatically submit the filter form
        function submitFilterForm() {
            // Add a small delay to allow course options to update first
            setTimeout(function() {
                document.getElementById('filterForm').submit();
            }, 100);
        }
        
        // Function to update course options based on selected department
        function updateCourseOptions() {
            const departmentSelect = document.getElementById('department');
            const courseSelect = document.getElementById('course');
            const selectedDepartment = departmentSelect.value;
            
            // Show all courses if no department is selected
            if (!selectedDepartment) {
                Array.from(courseSelect.options).forEach(option => {
                    if (option.value !== '') {
                        option.style.display = 'block';
                    }
                });
            } else {
                // Hide/show courses based on department
                Array.from(courseSelect.options).forEach(option => {
                    if (option.value === '') {
                        option.style.display = 'block'; // Always show "All Courses" option
                    } else {
                        const courseDepartment = option.getAttribute('data-department');
                        option.style.display = courseDepartment === selectedDepartment ? 'block' : 'none';
                    }
                });
                
                // Reset course selection if current selection is not visible
                const currentCourse = courseSelect.value;
                if (currentCourse) {
                    const currentOption = courseSelect.querySelector(`option[value="${currentCourse}"]`);
                    if (currentOption && currentOption.style.display === 'none') {
                        courseSelect.value = '';
                    }
                }
            }
        }
        
        // Initialize course options on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateCourseOptions();
            initializeTableSorting();
        });

        // Table sorting functionality
        function initializeTableSorting() {
            const table = document.getElementById('documentsTable');
            const headers = table.querySelectorAll('th.sortable');
            
            headers.forEach(header => {
                header.addEventListener('click', function() {
                    const column = this.getAttribute('data-column');
                    const currentSort = this.classList.contains('sort-asc') ? 'asc' : 
                                       this.classList.contains('sort-desc') ? 'desc' : 'none';
                    
                    // Remove sort classes from all headers
                    headers.forEach(h => h.classList.remove('sort-asc', 'sort-desc'));
                    
                    // Determine new sort direction
                    let newSort = 'asc';
                    if (currentSort === 'asc') {
                        newSort = 'desc';
                        this.classList.add('sort-desc');
                    } else {
                        this.classList.add('sort-asc');
                    }
                    
                    sortTable(column, newSort);
                });
            });
        }

        function sortTable(column, direction) {
            const table = document.getElementById('documentsTable');
            const tbody = table.querySelector('tbody');
            const rows = Array.from(tbody.querySelectorAll('tr'));
            
            rows.sort((a, b) => {
                let aVal = getCellValue(a, column);
                let bVal = getCellValue(b, column);
                
                // Handle dates
                if (column === 'submission_date') {
                    aVal = new Date(aVal || '1970-01-01');
                    bVal = new Date(bVal || '1970-01-01');
                }
                
                // Handle numbers and strings
                if (!isNaN(aVal) && !isNaN(bVal)) {
                    aVal = parseFloat(aVal);
                    bVal = parseFloat(bVal);
                } else {
                    aVal = aVal.toString().toLowerCase();
                    bVal = bVal.toString().toLowerCase();
                }
                
                if (direction === 'asc') {
                    return aVal > bVal ? 1 : aVal < bVal ? -1 : 0;
                } else {
                    return aVal < bVal ? 1 : aVal > bVal ? -1 : 0;
                }
            });
            
            // Clear tbody and append sorted rows
            tbody.innerHTML = '';
            rows.forEach((row, index) => {
                // Add position indicator
                const positionCell = document.createElement('span');
                positionCell.className = 'position-indicator';
                positionCell.textContent = `#${index + 1}`;
                positionCell.style.cssText = `
                    background: linear-gradient(135deg, #fbbf24, #f59e0b);
                    color: white;
                    padding: 2px 6px;
                    border-radius: 10px;
                    font-size: 0.7rem;
                    font-weight: bold;
                    margin-right: 8px;
                    display: inline-block;
                `;
                
                // Add position to the first cell
                const firstCell = row.querySelector('td');
                if (firstCell && !firstCell.querySelector('.position-indicator')) {
                    firstCell.insertBefore(positionCell, firstCell.firstChild);
                }
                
                tbody.appendChild(row);
            });
        }

        function getCellValue(row, column) {
            const columnMap = {
                'title': 0,
                'group_name': 1,
                'research_title': 2,
                'document_type': 3,
                'department_name': 4,
                'course_code': 5,
                'coordinator_name': 6,
                'submission_date': 7,
                'status': 8
            };
            
            const cellIndex = columnMap[column];
            const cell = row.cells[cellIndex];
            return cell ? cell.textContent.trim() : '';
        }
    </script>
</body>
</html>