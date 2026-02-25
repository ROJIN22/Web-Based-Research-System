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

// Fetch upcoming defenses - Fixed SQL syntax with DISTINCT to prevent duplicates
$stmt = $conn->prepare("SELECT DISTINCT s.*, rg.group_name, rg.research_title, d.name as department_name 
                       FROM defense_schedules s 
                       JOIN research_groups rg ON s.group_id = rg.id 
                       LEFT JOIN departments d ON rg.department_id = d.id
                       LEFT JOIN panel_assignments pa ON s.id = pa.defense_id
                       WHERE s.defense_date >= CURRENT_DATE 
                       AND (s.status IN ('pending', 'scheduled') OR s.status IS NULL)
                       GROUP BY s.id, s.defense_date, s.defense_time
                       ORDER BY s.defense_date ASC 
                       LIMIT 5");
$stmt->execute();
$upcoming_defenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch all research groups with advisor and department information
// Prioritize groups that have submitted manuscripts and titles
// Sort by creation date (first sent first) and exclude groups based on defense progression logic
$stmt = $conn->prepare("
    SELECT DISTINCT rg.id, rg.group_name, rg.research_title, 
           u.full_name as advisor_name, u.id as advisor_id,
           d.id as department_id, d.name as department_name,
           rg.created_at,
           title_dates.first_title_submission,
           doc_dates.first_document_submission,
           CASE 
               WHEN (doc_count.total_docs > 0 AND title_count.total_titles >= 5) THEN 1
               WHEN title_count.total_titles >= 5 THEN 2
               WHEN doc_count.total_docs > 0 THEN 3
               ELSE 4
           END as priority_order,
           COALESCE(doc_count.total_docs, 0) as document_count,
           COALESCE(title_count.total_titles, 0) as title_count
    FROM research_groups rg
    LEFT JOIN users u ON rg.advisor_id = u.id
    LEFT JOIN departments d ON rg.department_id = d.id
    LEFT JOIN (
        SELECT group_id, MIN(created_at) as first_title_submission
        FROM student_title_submissions 
        WHERE approval_status IN ('pending', 'coordinator_approved', 'coordinator_rejected')
        GROUP BY group_id
    ) title_dates ON rg.id = title_dates.group_id
    LEFT JOIN (
        SELECT group_id, MIN(created_at) as first_document_submission
        FROM documents 
        WHERE status IN ('pending', 'approved', 'pending_advisor_review', 'advisor_approved', 'pending_coordinator_review', 'coordinator_approved')
        GROUP BY group_id
    ) doc_dates ON rg.id = doc_dates.group_id
    LEFT JOIN (
        SELECT group_id, COUNT(*) as total_docs
        FROM documents 
        WHERE status IN ('pending', 'approved', 'pending_advisor_review', 'advisor_approved', 'pending_coordinator_review', 'coordinator_approved')
        GROUP BY group_id
    ) doc_count ON rg.id = doc_count.group_id
    LEFT JOIN (
        SELECT group_id, COUNT(*) as total_titles
        FROM student_title_submissions
        WHERE approval_status IN ('pending', 'coordinator_approved', 'coordinator_rejected')
        GROUP BY group_id
    ) title_count ON rg.id = title_count.group_id
    WHERE (rg.status != 'deleted' OR rg.status IS NULL)
    AND rg.id NOT IN (
        -- Exclude groups that have scheduled Title Hearing (they should disappear once scheduled)
        SELECT DISTINCT group_id 
        FROM defense_schedules 
        WHERE defense_type = 'title_hearing' 
        AND status IN ('pending', 'scheduled')
    )
    AND rg.id NOT IN (
        -- Exclude groups that have successfully completed Title Hearing defense
        SELECT DISTINCT group_id 
        FROM defense_schedules 
        WHERE defense_type = 'title_hearing' 
        AND status = 'completed'
        AND defense_result = 'Passed'
    )
    AND rg.id NOT IN (
        -- Exclude groups that have scheduled Proposal defense but haven't passed Title Hearing
        SELECT DISTINCT ds.group_id 
        FROM defense_schedules ds
        WHERE ds.defense_type = 'proposal' 
        AND ds.status IN ('pending', 'scheduled')
        AND ds.group_id NOT IN (
            SELECT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'title_hearing' 
            AND defense_result = 'Passed'
        )
    )
   
    ORDER BY 
        priority_order ASC,
        CASE 
            WHEN title_dates.first_title_submission IS NOT NULL AND doc_dates.first_document_submission IS NOT NULL 
            THEN LEAST(title_dates.first_title_submission, doc_dates.first_document_submission)
            WHEN title_dates.first_title_submission IS NOT NULL 
            THEN title_dates.first_title_submission
            WHEN doc_dates.first_document_submission IS NOT NULL 
            THEN doc_dates.first_document_submission
            ELSE rg.created_at
        END ASC,
        rg.group_name ASC
");
$stmt->execute();
$groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Preload all checklist data for instant display
$checklist_data = [];
foreach ($groups as $group) {
    $group_id = $group['id'];
    
    // Get checklist headers and items
    $stmt = $conn->prepare("
        SELECT h.id, h.header_title, h.header_order,
               ci.id as item_id, ci.item_text, ci.is_completed, ci.completed_at
        FROM checklist_multiple_headers h
        LEFT JOIN checklist_items ci ON h.id = ci.header_id
        WHERE h.group_id = ?
        ORDER BY h.header_order, ci.id
    ");
    $stmt->execute([$group_id]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Group results by header
    $headers = [];
    $total_items = 0;
    $completed_items = 0;
    
    foreach ($results as $row) {
        $header_id = $row['id'];
        
        if (!isset($headers[$header_id])) {
            $headers[$header_id] = [
                'id' => $header_id,
                'title' => $row['header_title'],
                'order' => $row['header_order'],
                'items' => []
            ];
        }
        
        if ($row['item_id']) {
            $headers[$header_id]['items'][] = [
                'id' => $row['item_id'],
                'text' => $row['item_text'],
                'is_completed' => $row['is_completed'],
                'completed_at' => $row['completed_at']
            ];
            
            $total_items++;
            if ($row['is_completed']) {
                $completed_items++;
            }
        }
    }
    
    // Only add to checklist_data if there are actual custom headers
    if (!empty($headers)) {
        // Calculate progress
        $progress = [
            'total' => $total_items,
            'completed' => $completed_items,
            'percentage' => $total_items > 0 ? round(($completed_items / $total_items) * 100, 1) : 0
        ];
        
        $checklist_data[$group_id] = [
            'headers' => array_values($headers),
            'progress' => $progress
        ];
    }
    // Remove the default checklist creation entirely
}

// Fetch all panelists - Removed status check
$stmt = $conn->prepare("SELECT id, full_name as name FROM users WHERE role = 'panelist'");
$stmt->execute();
$panelists = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Management - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            /* Blue, White, Yellow Color Scheme */
            --primary-blue: #1e40af;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --primary-yellow: #fbbf24;
            --secondary-yellow: #fcd34d;
            --light-yellow: #fef3c7;
            --white: #ffffff;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
            --success-color: #10b981;
            --danger-color: #ef4444;
            --warning-color: #f59e0b;
            
            /* Gradients */
            --blue-gradient: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            --yellow-gradient: linear-gradient(135deg, var(--primary-yellow) 0%, var(--secondary-yellow) 100%);
            --bg-gradient: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            
            /* Shadows */
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            
            /* Transitions */
            --transition-fast: all 0.15s ease;
            --transition-normal: all 0.3s ease;
            --transition-slow: all 0.5s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg-gradient);
            min-height: 100vh;
            color: var(--gray-800);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Loading Animation */
        .page-loader {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 1;
            transition: opacity 0.5s ease;
        }

        .page-loader.fade-out {
            opacity: 0;
            pointer-events: none;
        }

        .loader-spinner {
            width: 50px;
            height: 50px;
            border: 4px solid var(--light-blue);
            border-top: 4px solid var(--primary-blue);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Back Button */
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
            box-shadow: 0 4px 15px #0a2da3;
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--white);
            background: var(--primary-blue);
        }

        /* Main Content */
        .main-content {
            padding: 2rem 1rem;
            max-width: 1400px;
            margin: 80px auto 0;
            opacity: 0;
            transform: translateY(20px);
            animation: fadeInUp 0.8s ease forwards;
        }

        @keyframes fadeInUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Top Bar */
        .top-bar {
            background: var(--white);
            padding: 2rem;
            border-radius: 16px;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-lg);
            border-left: 6px solid var(--primary-yellow);
            display: flex;
            justify-content: space-between;
            align-items: center;
            transform: translateY(20px);
            opacity: 0;
            animation: slideInUp 0.8s ease 0.2s forwards;
        }

        @keyframes slideInUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .top-bar h4 {
            color: var(--gray-800);
            margin: 0;
            font-weight: 700;
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .top-bar h4::before {
            content: '\f073';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            color: var(--primary-blue);
            background: var(--light-blue);
            padding: 0.5rem;
            border-radius: 8px;
            font-size: 1.2rem;
        }

        /* Cards */
        .card {
            border: none;
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
            background: var(--white);
            overflow: hidden;
            transition: var(--transition-normal);
            transform: translateY(20px);
            opacity: 0;
            animation: slideInUp 0.8s ease forwards;
        }

        .card:nth-child(1) { animation-delay: 0.3s; }
        .card:nth-child(2) { animation-delay: 0.4s; }

        .card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-xl);
        }

        .card-header {
            background: var(--blue-gradient);
            color: var(--white);
            padding: 1.5rem;
            border-bottom: 3px solid var(--primary-yellow);
            font-weight: 600;
        }

        .card-body {
            padding: 1.5rem;
        }

        /* Calendar Styles */
        #calendar {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 12px;
            min-height: 600px;
        }

        .fc-toolbar {
            margin-bottom: 1.5rem !important;
        }

        .fc-toolbar-title {
            color: var(--gray-800) !important;
            font-weight: 700 !important;
            font-size: 1.5rem !important;
        }

        .fc-button {
            background: var(--primary-blue) !important;
            border: none !important;
            color: var(--white) !important;
            border-radius: 8px !important;
            padding: 0.5rem 1rem !important;
            font-weight: 600 !important;
            transition: var(--transition-normal) !important;
        }

        .fc-button:hover {
            background: var(--secondary-blue) !important;
            transform: translateY(-1px) !important;
            box-shadow: var(--shadow-md) !important;
        }

        .fc-button-active {
            background: var(--primary-yellow) !important;
            color: var(--gray-800) !important;
        }

        .fc-event {
            background: var(--blue-gradient) !important;
            border: none !important;
            border-radius: 6px !important;
            padding: 0.25rem 0.5rem !important;
            font-weight: 500 !important;
            transition: var(--transition-fast) !important;
            cursor: pointer !important;
        }

        .fc-event:hover {
            transform: scale(1.02) !important;
            box-shadow: var(--shadow-md) !important;
        }

        .fc-daygrid-day {
            transition: var(--transition-fast) !important;
        }

        .fc-daygrid-day:hover {
            background: var(--light-blue) !important;
        }

        /* Upcoming Events */
        .upcoming-event {
            padding: 1.5rem;
            border-bottom: 1px solid var(--gray-200);
            transition: var(--transition-normal);
            border-radius: 8px;
            margin-bottom: 1rem;
        }

        .upcoming-event:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }

        .upcoming-event:hover {
            background: var(--light-blue);
            transform: translateX(4px);
        }

        .upcoming-event h6 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 0.5rem;
            font-size: 1.1rem;
        }

        .upcoming-event p {
            color: var(--gray-600);
            margin-bottom: 0.5rem;
            font-size: 0.95rem;
        }

        .upcoming-event small {
            color: var(--gray-500);
            font-weight: 500;
        }

        /* Buttons */
        .btn {
            border-radius: 8px;
            font-weight: 600;
            padding: 0.5rem 1rem;
            transition: var(--transition-normal);
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary {
            background: var(--blue-gradient);
            color: var(--white);
            box-shadow: var(--shadow-sm);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .btn-success {
            background: var(--success-color);
            color: var(--white);
            box-shadow: var(--shadow-sm);
        }

        .btn-success:hover {
            background: #059669;
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .btn-danger {
            background: var(--danger-color);
            color: var(--white);
            box-shadow: var(--shadow-sm);
        }

        .btn-danger:hover {
            background: #dc2626;
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .btn-secondary {
            background: var(--gray-500);
            color: var(--white);
            box-shadow: var(--shadow-sm);
        }

        .btn-secondary:hover {
            background: var(--gray-600);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .btn-sm {
            padding: 0.375rem 0.75rem;
            font-size: 0.875rem;
        }

        /* Modal Enhancements */
        .modal-content {
            border: none;
            border-radius: 16px;
            box-shadow: var(--shadow-xl);
            overflow: hidden;
        }

        .modal-header {
            background: var(--blue-gradient);
            color: var(--white);
            border-bottom: 3px solid var(--primary-yellow);
            padding: 1.5rem;
        }

        .modal-title {
            font-weight: 700;
            font-size: 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .modal-title::before {
            content: '\f073';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
            background: var(--white);
            color: var(--primary-blue);
            padding: 0.5rem;
            border-radius: 8px;
            font-size: 1rem;
        }

        .modal-body {
            padding: 2rem;
        }

        .modal-footer {
            padding: 1.5rem 2rem;
            background: var(--gray-50);
            border-top: 1px solid var(--gray-200);
        }

        /* Form Elements */
        .form-label {
            font-weight: 600;
            color: var(--gray-700);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-label i {
            color: var(--primary-yellow);
            font-size: 1rem;
        }

        .form-control, .form-select {
            border: 2px solid var(--gray-300);
            border-radius: 8px;
            padding: 0.75rem 1rem;
            font-size: 1rem;
            transition: var(--transition-normal);
            background: var(--white);
            color: var(--gray-800);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 4px rgba(30, 64, 175, 0.1);
            background: var(--white);
            outline: none;
            transform: translateY(-1px);
        }

        .form-control:hover, .form-select:hover {
            border-color: var(--secondary-blue);
            box-shadow: var(--shadow-sm);
        }

        .form-control::placeholder {
            color: var(--gray-400);
            font-style: italic;
        }

        .form-check {
            margin-bottom: 0.75rem;
        }

        .form-check-input {
            border: 2px solid var(--gray-300);
            border-radius: 4px;
            transition: var(--transition-normal);
        }

        .form-check-input:checked {
            background-color: var(--primary-blue);
            border-color: var(--primary-blue);
        }

        .form-check-input:focus {
            box-shadow: 0 0 0 4px rgba(30, 64, 175, 0.1);
        }

        .form-check-label {
            color: var(--gray-700);
            font-weight: 500;
            margin-left: 0.5rem;
        }

        /* Panelist Selection */
        .panelist-selection {
            max-height: 200px;
            overflow-y: auto;
            border: 2px solid var(--gray-200);
            border-radius: 8px;
            padding: 1rem;
            background: var(--gray-50);
        }

        .panelist-selection::-webkit-scrollbar {
            width: 6px;
        }

        .panelist-selection::-webkit-scrollbar-track {
            background: var(--gray-200);
            border-radius: 3px;
        }

        .panelist-selection::-webkit-scrollbar-thumb {
            background: var(--primary-blue);
            border-radius: 3px;
        }

        /* Status Indicators */
        .status-indicator {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 0.5rem;
            box-shadow: var(--shadow-sm);
        }
        
        .status-scheduled { background: var(--primary-blue); }
        .status-pending { background: var(--primary-yellow); }
        .status-conflict { background: var(--danger-color); }

        /* Responsive Design */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem 0.5rem;
                margin-top: 100px;
            }
            
            .top-bar {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
                padding: 1.5rem;
            }
            
            .top-bar h4 {
                font-size: 1.25rem;
            }
            
            .row {
                flex-direction: column;
            }
            
            .col-md-9, .col-md-3 {
                width: 100%;
                margin-bottom: 1.5rem;
            }
            
            .fc-toolbar {
                flex-direction: column !important;
                gap: 1rem !important;
            }
            
            .fc-toolbar-chunk {
                display: flex !important;
                justify-content: center !important;
                gap: 0.5rem !important;
            }
            
            .modal-body {
                padding: 1.5rem;
            }
            
            .back-button {
                position: relative;
                top: auto;
                left: auto;
                margin-bottom: 1rem;
                width: 100%;
                justify-content: center;
            }
        }

        @media (max-width: 480px) {
            .upcoming-event {
                padding: 1rem;
            }
            
            .btn-sm {
                padding: 0.25rem 0.5rem;
                font-size: 0.8rem;
            }
            
            .card-body {
                padding: 1rem;
            }
        }

        /* Animation Enhancements */
        .upcoming-event {
            transform: translateX(-20px);
            opacity: 0;
            animation: slideInRight 0.6s ease forwards;
        }

        .upcoming-event:nth-child(1) { animation-delay: 0.1s; }
        .upcoming-event:nth-child(2) { animation-delay: 0.2s; }
        .upcoming-event:nth-child(3) { animation-delay: 0.3s; }
        .upcoming-event:nth-child(4) { animation-delay: 0.4s; }
        .upcoming-event:nth-child(5) { animation-delay: 0.5s; }

        @keyframes slideInRight {
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        /* Loading States */
        .btn.loading {
            pointer-events: none;
            opacity: 0.8;
        }

        .btn.loading i {
            animation: spin 1s linear infinite;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--gray-100);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb {
            background: var(--primary-blue);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--secondary-blue);
        }

        /* Research Section Styling */
        .research-section {
            margin-bottom: 2rem;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            overflow: hidden;
            background: var(--white);
        }

        .research-section-header {
            padding: 1.5rem;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            border-bottom: 2px solid #e5e7eb;
        }

        .research-section-title {
            margin: 0;
            font-weight: 700;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
        }

        .research1-title {
            color: #1e40af;
        }

        .research1-title i {
            color: #3b82f6;
        }

        .research2-title {
            color: #059669;
        }

        .research2-title i {
            color: #10b981;
        }

        .research-content {
            padding: 1.5rem;
        }

        .phase-section {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 1.5rem;
        }

        .research1-phase {
            border-left: 4px solid #3b82f6;
        }

        .research2-phase {
            border-left: 4px solid #10b981;
        }

        .phase-header {
            padding: 1rem 1.5rem;
            background: rgba(255, 255, 255, 0.8);
            border-bottom: 1px solid #e5e7eb;
        }

        .phase-title {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 600;
            color: #374151;
        }

        .phase-items {
            padding: 1rem;
        }

        /* Group Cards */
        .group-card {
            cursor: pointer;
            transition: var(--transition-normal);
            border: 2px solid var(--gray-200);
        }

        .group-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-blue);
        }

        .group-card .card-body {
            padding: 1.25rem;
        }

        .group-card .card-title {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .groups-section .card-header {
            background: var(--blue-gradient);
            color: var(--white);
            border-bottom: 3px solid var(--primary-yellow);
        }

        /* Checklist Modal */
        .checklist-item {
            padding: 1rem;
            border: 1px solid var(--gray-200);
            border-radius: 8px;
            margin-bottom: 0.75rem;
            background: var(--white);
            transition: var(--transition-normal);
        }

        .checklist-item:hover {
            box-shadow: var(--shadow-sm);
            border-color: var(--primary-blue);
        }

        .checklist-item.completed {
            background: var(--light-blue);
            border-color: var(--success-color);
        }

        .checklist-item .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .checklist-item .status-badge.completed {
            background: var(--success-color);
            color: var(--white);
        }

        .checklist-item .status-badge.pending {
            background: var(--primary-yellow);
            color: var(--gray-800);
        }

        .checklist-item .status-badge.missing {
            background: var(--danger-color);
            color: var(--white);
        }
        
        /* Inline Checklist Styles */
        #groupChecklistSection {
            animation: slideInDown 0.3s ease;
        }
        
        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .bg-light-success {
            background-color: rgba(16, 185, 129, 0.1) !important;
        }

        /* Micro-interactions */
        .card-body > * {
            transition: var(--transition-normal);
        }

        .form-control:hover,
        .form-select:hover {
            transform: translateY(-1px);
        }

        .btn:active {
            transform: translateY(0) !important;
        }

        /* Enhanced Progress Overview Styles */
        .progress-overview {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid #e2e8f0;
        }

        .progress-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .progress-title {
            font-weight: 600;
            color: var(--gray-700);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .progress-bar-container {
            background: #e5e7eb;
            border-radius: 10px;
            height: 12px;
            overflow: hidden;
            margin-bottom: 8px;
        }

        .progress-bar {
            background: linear-gradient(90deg, #10b981, #059669);
            height: 100%;
            border-radius: 10px;
            transition: width 0.5s ease;
        }

        /* Enhanced Checklist Styles */
        .checklist-enhanced {
            max-height: 400px;
            overflow-y: auto;
            padding-right: 8px;
        }

        .checklist-enhanced::-webkit-scrollbar {
            width: 6px;
        }

        .checklist-enhanced::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 3px;
        }

        .checklist-enhanced::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 3px;
        }

        .checklist-enhanced::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        .research-phase-section {
            margin-bottom: 20px;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .phase-header {
            padding: 12px 16px;
            font-weight: 600;
            color: white;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.95rem;
        }

        .phase-header.research1-phase {
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
        }

        .phase-header.research2-phase {
            background: linear-gradient(135deg, #10b981, #059669);
        }

        .checklist-item-enhanced {
            display: flex;
            align-items: flex-start;
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
            background: white;
            transition: all 0.2s ease;
        }

        .checklist-item-enhanced:hover {
            background: #f8fafc;
        }

        .checklist-item-enhanced.item-completed {
            background: #f0fdf4;
            border-left: 3px solid #10b981;
        }

        .item-status-icon {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            margin-top: 2px;
            flex-shrink: 0;
        }

        .item-status-icon.completed {
            background: #10b981;
            color: white;
        }

        .item-status-icon.pending {
            background: #e5e7eb;
            border: 2px solid #d1d5db;
        }

        .item-content {
            flex: 1;
        }

        .item-text {
            font-size: 0.9rem;
            color: var(--gray-700);
            line-height: 1.4;
        }

        .item-completed .item-text {
            text-decoration: line-through;
            color: var(--gray-500);
        }

        .item-date {
            font-size: 0.8rem;
            color: #10b981;
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .checklist-header {
            border-left: 3px solid #007bff;
            padding-left: 12px;
        }

        .checklist-items {
            max-height: 200px;
            overflow-y: auto;
            padding: 8px;
            background: #f8f9fa;
            border-radius: 6px;
        }

        .checklist-items::-webkit-scrollbar {
            width: 4px;
        }

        .checklist-items::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 2px;
        }

        .checklist-items::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 2px;
        }

        .checklist-items::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }

        #groupChecklistSection .card {
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <!-- Page Loader -->
    <div class="page-loader" id="pageLoader">
        <div class="loader-spinner"></div>
    </div>

    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i> Back to Dashboard
    </a>

    <div class="main-content">
        <div class="top-bar">
            <h4>Defense Schedule Management</h4>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addScheduleModal">
                <i class="fas fa-plus"></i> Schedule Defense
            </button>
        </div>

        <!-- Groups Section -->
        
        <div class="row">
            <div class="col-md-9">
                <div class="card">
                    <div class="card-body">
                        <div id="calendar"></div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-clock me-2"></i>
                            Upcoming Defenses
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($upcoming_defenses)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No upcoming defenses scheduled</p>
                            </div>
                        <?php else: ?>
                            <?php foreach($upcoming_defenses as $index => $defense): ?>
                                <div class="upcoming-event">
                                    <h6>
                                        <i class="fas fa-users me-2"></i>
                                        <?php echo htmlspecialchars($defense['group_name']); ?>
                                    </h6>
                                    <p class="mb-1">
                                        <i class="fas fa-building me-2"></i>
                                        <?php echo htmlspecialchars($defense['department_name'] ?? 'No Department'); ?>
                                    </p>
                                    <p class="mb-1">
                                        <i class="fas fa-graduation-cap me-2"></i>
                                        <?php echo htmlspecialchars(ucfirst($defense['defense_type']) . ' Defense'); ?>
                                    </p>
                                    <small class="text-muted">
                                        <i class="fas fa-calendar-alt me-2"></i>
                                        <?php 
                                            $date = new DateTime($defense['defense_date'] . ' ' . $defense['defense_time']);
                                            echo $date->format('F j, Y - g:i A'); 
                                        ?>
                                    </small>
                                    <div class="mt-3 d-flex gap-1 justify-content-center flex-nowrap">
                                        <button class="btn btn-sm btn-primary flex-shrink-0" onclick="editDefense(<?php echo $defense['id']; ?>)">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <button class="btn btn-sm btn-danger flex-shrink-0" onclick="deleteDefense(<?php echo $defense['id']; ?>)">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                        <a href="approve_defense.php?defense_id=<?php echo $defense['id']; ?>" class="btn btn-sm btn-success flex-shrink-0">
                                            <i class="fas fa-check"></i> Approve
                                        </a>
                                        <?php if ($defense['defense_type'] === 'final'): ?>
                                            <a href="individual_evaluation.php?defense_id=<?php echo $defense['id']; ?>" 
                                               class="btn btn-warning btn-sm flex-shrink-0">
                                                <i class="fas fa-user-graduate me-1"></i>Individual Evaluation
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($index < count($upcoming_defenses) - 1): ?>
                                    <hr class="my-3">
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Checklist Modal -->
    <div class="modal fade" id="checklistModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="checklistModalTitle">
                        <i class="fas fa-clipboard-list"></i> Checklist for <span id="groupName"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <a href="#" id="manageChecklistBtn" class="btn btn-primary" target="_blank">
                        <i class="fas fa-edit"></i> Manage Checklist
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Enhanced Schedule Modal -->
    <div class="modal fade" id="addScheduleModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Schedule Defense</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="scheduleForm" method="POST" action="process_schedule.php">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">
                                    <i class="fas fa-users"></i>
                                    Research Group
                                </label>
                                <select class="form-select" name="group_id" id="group_id" required onchange="loadGroupChecklist(this.value)">
                                    <option value="">Select Group</option>
                                    <?php foreach($groups as $group): ?>
                                        <option value="<?php echo $group['id']; ?>"
                                                data-first-title="<?php echo $group['first_title_submission'] ?? ''; ?>"
                                                data-first-doc="<?php echo $group['first_document_submission'] ?? ''; ?>"
                                                data-created="<?php echo $group['created_at']; ?>">
                                            <?php 
                                            $display_text = htmlspecialchars($group['group_name'] . ' - ' . $group['department_name']);
                                            
                                            // Add submission status and date
                                            if ($group['first_title_submission'] && $group['first_document_submission']) {
                                                $earliest_date = min($group['first_title_submission'], $group['first_document_submission']);
                                                $display_text .= ' (Ready for Defense - First Submitted: ' . date('M j, Y', strtotime($earliest_date)) . ')';
                                            } elseif ($group['title_count'] >= 5) {
                                                $display_text .= ' (5 Titles Submitted: ' . date('M j, Y', strtotime($group['first_title_submission'])) . ')';
                                            } elseif ($group['first_document_submission']) {
                                                $display_text .= ' (Documents Submitted: ' . date('M j, Y', strtotime($group['first_document_submission'])) . ')';
                                            } else {
                                                $display_text .= ' (Created: ' . date('M j, Y', strtotime($group['created_at'])) . ')';
                                            }
                                            
                                            echo $display_text;
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="text" id="groupSearch" class="form-control mt-2" placeholder="Search groups...">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">
                                    <i class="fas fa-graduation-cap"></i>
                                    Defense Type
                                </label>
                                <select class="form-select" name="defense_type" id="defense_type" required>
                                    <option value="">Select Defense Type</option>
                                    <option value="title_hearing">TITLE HEARING</option>
                                    <option value="proposal">PROPOSAL</option>
                                    <option value="final">FINAL ORAL DEFENSE</option>
                                </select>
                            </div>
                        </div>
                        
                        <!-- Group Checklist Display -->
                        <div id="groupChecklistSection" class="mb-4" style="display: none;">
                            <div class="card border-primary">
                                <div class="card-header bg-primary text-white">
                                    <h6 class="mb-0">
                                        <i class="fas fa-clipboard-list"></i> 
                                        Research Progress Checklist
                                        <span id="selectedGroupName" class="fw-normal"></span>
                                    </h6>
                                    <small class="opacity-75">Review group progress before scheduling defense</small>
                                </div>
                                <div class="card-body p-3">
                                    <div id="checklistContent">
                                        <div class="text-center py-3">
                                            <div class="spinner-border spinner-border-sm text-primary" role="status">
                                                <span class="visually-hidden">Loading...</span>
                                            </div>
                                            <span class="ms-2">Loading checklist...</span>
                                        </div>
                                    </div> 
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">
                                    <i class="fas fa-calendar-alt"></i>
                                    Date
                                </label>
                                <input type="date" class="form-control" name="defense_date" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">
                                    <i class="fas fa-clock"></i>
                                    Time
                                </label>
                                <input type="time" class="form-control" name="defense_time" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-12 mb-3">
                                <label class="form-label">
                                    <i class="fas fa-map-marker-alt"></i>
                                    Venue
                                </label>
                                <input type="text" class="form-control" name="venue" required placeholder="Enter venue location">
                            </div>
                        </div>
                        
                        
                        
                        <div class="mb-3">
                            <label class="form-label">
                                <i class="fas fa-user-tie"></i>
                                Panel Members
                            </label>
                            <div class="panelist-selection">
                                <?php foreach($panelists as $panelist): ?>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="panelists[]" 
                                               value="<?php echo $panelist['id']; ?>" id="panelist<?php echo $panelist['id']; ?>">
                                        <label class="form-check-label" for="panelist<?php echo $panelist['id']; ?>">
                                            <?php echo htmlspecialchars($panelist['name']); ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="send_notifications" id="sendNotifications" checked>
                                <label class="form-check-label" for="sendNotifications">
                                    <i class="fas fa-bell me-2"></i>
                                    Send notifications to all participants
                                </label>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" form="scheduleForm" class="btn btn-primary">
                        <i class="fas fa-calendar-plus"></i> Schedule Defense
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
    <script>
        // Page Loading Animation
        window.addEventListener('load', function() {
            setTimeout(() => {
                document.getElementById('pageLoader').classList.add('fade-out');
            }, 500);
        });

        // Declare calendar variable in global scope
        let calendar;

        // Edit defense function
        async function editDefense(id) {
            try {
                const response = await fetch('get_defense.php?id=' + id);
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                
                const data = await response.json();
                
                if(data.success) {
                    const defense = data.defense;
                    
                    // Update modal title and form
                    document.querySelector('#addScheduleModal .modal-title').textContent = 'Edit Defense';
                    document.querySelector('#scheduleForm').setAttribute('data-id', id);
                    document.querySelector('#addScheduleModal button[type="submit"]').innerHTML = '<i class="fas fa-save"></i> Update Defense';
                    
                    // Populate form fields - defense type first, then group
                    // (group population is handled above with filtering logic)
                    
                    // Set defense type first to filter groups properly
                    document.querySelector('select[name="defense_type"]').value = defense.defense_type;
                    
                    // Filter groups based on defense type (but allow current group)
                    filterGroupsByDefenseType();
                    
                    // Set the group (no need to add back since all groups are available)
                    const groupSelect = document.getElementById('group_id');
                    
                    // Set the group
                    document.getElementById('group_id').value = defense.group_id;
                    
                    // Load checklist for selected group
                    if (defense.group_id) {
                        loadGroupChecklist(defense.group_id);
                    }
                    document.querySelector('input[name="defense_date"]').value = defense.defense_date;
                    document.querySelector('input[name="defense_time"]').value = defense.defense_time;
                    document.querySelector('input[name="venue"]').value = defense.venue;
                    
                    // Reset all panelist checkboxes
                    document.querySelectorAll('input[name="panelists[]"]').forEach(checkbox => {
                        checkbox.checked = false;
                    });
                    
                    // Check selected panelists
                    if (defense.panelists && Array.isArray(defense.panelists)) {
                        defense.panelists.forEach(panelistId => {
                            const checkbox = document.querySelector(`input[name="panelists[]"][value="${panelistId}"]`);
                            if (checkbox) {
                                checkbox.checked = true;
                            }
                        });
                    }
                    
                    // Show the modal
                    const modal = new bootstrap.Modal(document.getElementById('addScheduleModal'));
                    modal.show();
                } else {
                    throw new Error(data.message || 'Failed to load defense details');
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Error loading defense details: ' + error.message);
            }
        }

        // Delete defense function
        async function deleteDefense(id) {
            if (confirm('Are you sure you want to delete this defense schedule?')) {
                try {
                    const response = await fetch('delete_defense.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({ id: id })
                    });

                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }

                    const data = await response.json();
                    
                    if (data.success) {
                        // Refresh the page instead of using calendar.refetchEvents()
                        window.location.reload();
                        alert('Defense schedule has been deleted successfully!');
                    } else {
                        throw new Error(data.message || 'Failed to delete defense schedule');
                    }
                } catch (error) {
                    console.error('Error:', error);
                    alert('Error deleting defense schedule: ' + error.message);
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            var calendarEl = document.getElementById('calendar');
            // Assign to global calendar variable
            calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridMonth',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay'
                },
                events: 'get_schedules.php',
                editable: true,
                selectable: true,
                select: function(info) {
                    // Open schedule modal with selected date
                    var modal = new bootstrap.Modal(document.getElementById('addScheduleModal'));
                    document.querySelector('input[name="defense_date"]').value = info.startStr;
                    modal.show();
                },
                eventClick: function(info) {
                    // Handle event click
                    window.location.href = 'view_schedule.php?id=' + info.event.id;
                },
                eventDrop: function(info) {
                    // Handle event drag and drop
                    updateSchedule(info.event);
                }
            });
            calendar.render();
            
            // Enable responsive calendar
            window.addEventListener('resize', function() {
                calendar.updateSize();
            });

            // Form submission handler
            document.getElementById('scheduleForm').addEventListener('submit', async function(e) {
                e.preventDefault();
                
                const submitBtn = document.querySelector('#addScheduleModal button[type="submit"]');
                const originalText = submitBtn.innerHTML;
                
                try {
                    // Add loading state
                    submitBtn.classList.add('loading');
                    submitBtn.innerHTML = '<i class="fas fa-spinner"></i> Processing...';
                    submitBtn.disabled = true;
                    
                    // Time format validation function
                    function validateTimeFormat(timeString) {
                        // Check if it's a valid time format
                        const timeRegex = /^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/;
                        return timeRegex.test(timeString);
                    }
                    
                    // Basic form validation
                    const requiredFields = ['group_id', 'defense_type', 'defense_date', 'defense_time', 'venue'];
                    let isValid = true;
                    
                    requiredFields.forEach(field => {
                        const input = this.querySelector(`[name="${field}"]`) || this.querySelector(`#${field}`);
                        if (!input.value.trim()) {
                            isValid = false;
                            input.classList.add('is-invalid');
                        } else {
                            input.classList.remove('is-invalid');
                        }
                    });
                    
                    // Validate time format
                    const defenseTime = this.querySelector('[name="defense_time"]').value;
                    if (defenseTime && !validateTimeFormat(defenseTime)) {
                        isValid = false;
                        this.querySelector('[name="defense_time"]').classList.add('is-invalid');
                        throw new Error('Please enter a valid time in HH:MM format (e.g., 14:30)');
                    }
                    
                    // Check if at least one panelist is selected
                    const selectedPanelists = this.querySelectorAll('input[name="panelists[]"]:checked');
                    if (selectedPanelists.length === 0) {
                        throw new Error('Please select at least one panel member');
                    }
                    
                    // Validate Phase completion based on defense type
                    const groupId = this.querySelector('[name="group_id"]').value;
                    const defenseType = this.querySelector('[name="defense_type"]').value;
                    
                    if (groupId && defenseType) {
                        const phaseValidationResponse = await fetch(`validate_phase1_completion.php?group_id=${groupId}&defense_type=${defenseType}`);
                        const phaseData = await phaseValidationResponse.json();
                        
                        if (!phaseData.success || !phaseData.all_phases_completed) {
                            let errorMessage = 'Cannot schedule defense: ';
                            
                            if (defenseType === 'title_hearing') {
                                errorMessage += 'Phase 1 (Title Hearing) checklist must be fully completed before scheduling.';
                            } else if (defenseType === 'proposal') {
                                errorMessage += 'Phase 1 (Title Hearing) and Phase 3 (Proposal) checklists must be fully completed before scheduling.';
                            } else if (defenseType === 'final') {
                                errorMessage += 'Phase 1 (Title Hearing), Phase 3 (Proposal), and Phase 4 (Final Oral Defense) checklists must be fully completed before scheduling.';
                            } else {
                                errorMessage += 'Required checklist phases must be fully completed before scheduling.';
                            }
                            
                            if (phaseData.blocking_phases && phaseData.blocking_phases.length > 0) {
                                errorMessage += ' Incomplete phases: ' + phaseData.blocking_phases.join(', ');
                            }
                            
                            throw new Error(errorMessage);
                        }
                    }
                    
                    if (!isValid) {
                        throw new Error('Please fill in all required fields');
                    }

                    const formData = new FormData(this);
                    const defenseId = this.getAttribute('data-id');
                    
                    if(defenseId) {
                        formData.append('id', defenseId);
                    }

                    const response = await fetch(defenseId ? 'update_defense.php' : 'process_schedule.php', {
                        method: 'POST',
                        body: formData
                    });

                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }

                    const data = await response.json();
                    
                    if(data.success) {
                        // Refresh calendar events
                        calendar.refetchEvents();
                        
                        // Close modal and reset form
                        const modal = bootstrap.Modal.getInstance(document.getElementById('addScheduleModal'));
                        modal.hide();
                        this.reset();
                        this.removeAttribute('data-id');
                        
                        // Reset modal title and button
                        document.querySelector('#addScheduleModal .modal-title').textContent = 'Schedule Defense';
                        submitBtn.innerHTML = '<i class="fas fa-calendar-plus"></i> Schedule Defense';
                        
                        // Hide checklist section
                        document.getElementById('groupChecklistSection').style.display = 'none';
                        
                        // Show success message
                        alert(defenseId ? 'Defense schedule has been updated successfully!' : 'Defense schedule has been added successfully!');
                        
                        // Refresh page to update upcoming defenses
                        setTimeout(() => {
                            window.location.reload();
                        }, 1000);
                    } else {
                        throw new Error(data.message || 'An error occurred while processing your request');
                    }
                } catch (error) {
                    console.error('Error:', error);
                    alert(error.message || 'An error occurred while processing your request');
                } finally {
                    // Remove loading state
                    submitBtn.classList.remove('loading');
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                }
            });
            
            // Filter groups based on defense type and eligibility
        function filterGroupsByDefenseType() {
            const groupSelect = document.getElementById('group_id');
            const defenseTypeSelect = document.getElementById('defense_type');
            const selectedDefenseType = defenseTypeSelect.value;
            const currentSelection = groupSelect.value;
            
            // If no defense type is selected, reload all groups from server
            if (!selectedDefenseType) {
                // Fetch all groups from server instead of using cached options
                fetch('get_eligible_groups.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        defense_type: 'all' // Special case to get all groups
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Clear current options
                        groupSelect.innerHTML = '<option value="">Select Group</option>';
                        
                        // Add all groups
                        data.groups.forEach(group => {
                            const option = document.createElement('option');
                            option.value = group.id;
                            
                            let display_text = group.group_name;
                            if (group.research_title) {
                                display_text += ' - ' + group.research_title;
                            }
                            
                            // Add submission info
                            if (group.document_count > 0 && group.title_count >= 5) {
                                display_text += ' (Documents & 5 Titles Submitted)';
                            } else if (group.title_count >= 5) {
                                display_text += ' (5 Titles Submitted)';
                            } else if (group.document_count > 0) {
                                display_text += ' (Documents Submitted)';
                            }
                            
                            option.textContent = display_text;
                            groupSelect.appendChild(option);
                        });
                    }
                })
                .catch(error => {
                    console.error('Error fetching all groups:', error);
                });
                
                if (!currentSelection) {
                    document.getElementById('groupChecklistSection').style.display = 'none';
                }
                return;
            }
            
            // Filter groups based on defense type and eligibility
            // This will be handled by a new AJAX call to get eligible groups
            fetch('get_eligible_groups.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    defense_type: selectedDefenseType
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Clear current options
                    groupSelect.innerHTML = '<option value="">Select Group</option>';
                    
                    // Add eligible groups
                    data.groups.forEach(group => {
                        const option = document.createElement('option');
                        option.value = group.id;
                        
                        let display_text = group.group_name;
                        if (group.research_title) {
                            display_text += ' - ' + group.research_title;
                        }
                        
                        // Add submission info
                        if (group.document_count > 0 && group.title_count >= 5) {
                            display_text += ' (Documents & 5 Titles Submitted)';
                        } else if (group.title_count >= 5 && group.first_title_submission) {
                            display_text += ' (5 Titles Submitted: ' + new Date(group.first_title_submission).toLocaleDateString() + ')';
                        } else if (group.first_document_submission) {
                            display_text += ' (Documents Submitted: ' + new Date(group.first_document_submission).toLocaleDateString() + ')';
                        } else {
                            display_text += ' (Created: ' + new Date(group.created_at).toLocaleDateString() + ')';
                        }
                        
                        option.textContent = display_text;
                        groupSelect.appendChild(option);
                    });
                    
                    // Restore selection if it's still valid
                    if (currentSelection && Array.from(groupSelect.options).some(opt => opt.value === currentSelection)) {
                        groupSelect.value = currentSelection;
                    } else {
                        document.getElementById('groupChecklistSection').style.display = 'none';
                    }
                }
            })
            .catch(error => {
                console.error('Error fetching eligible groups:', error);
            });
        }

        // Make function globally accessible for edit functionality
        window.filterGroupsByDefenseType = filterGroupsByDefenseType;

        // Add event listener for defense type change
        document.getElementById('defense_type').addEventListener('change', filterGroupsByDefenseType);

        // Store original options for filtering
        // Remove duplicate declaration - originalGroupOptions is already declared below
        
        // Group search functionality
        const groupSearchInput = document.getElementById('groupSearch');
        const groupSelect = document.getElementById('group_id');
        
        // Initialize original options - fetch fresh data instead of using cached HTML
        let originalGroupOptions = [];
        let originalOptions = [];
        
        // Function to refresh original options from server
        function refreshOriginalOptions() {
            return fetch('get_eligible_groups.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    defense_type: 'all'
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Clear and rebuild original options
                    originalOptions = [groupSelect.options[0]]; // Keep placeholder
                    originalGroupOptions = [];
                    
                    data.groups.forEach(group => {
                        const option = document.createElement('option');
                        option.value = group.id;
                        
                        let display_text = group.group_name;
                        if (group.research_title) {
                            display_text += ' - ' + group.research_title;
                        }
                        
                        // Add submission info
                        if (group.document_count > 0 && group.title_count >= 5) {
                            display_text += ' (Documents & 5 Titles Submitted)';
                        } else if (group.title_count >= 5) {
                            display_text += ' (5 Titles Submitted)';
                        } else if (group.document_count > 0) {
                            display_text += ' (Documents Submitted)';
                        }
                        
                        option.textContent = display_text;
                        originalOptions.push(option);
                        originalGroupOptions.push(option);
                    });
                }
            })
            .catch(error => {
                console.error('Error refreshing original options:', error);
            });
        }
        
        // Initialize original options on page load
        refreshOriginalOptions();

        groupSearchInput.addEventListener('input', function() {
            const searchTerm = groupSearchInput.value.toLowerCase();
            const defenseTypeSelect = document.getElementById('defense_type');
            const selectedDefenseType = defenseTypeSelect.value;

            // Clear current options except the default 'Select Group'
            groupSelect.innerHTML = '';
            groupSelect.appendChild(originalOptions[0]); // Add back the default option

            // Get the appropriate options based on defense type filter
            let optionsToSearch = originalOptions.slice(1); // Exclude placeholder
            
            // All groups are already filtered by SQL query, so no additional filtering needed

            optionsToSearch.forEach((option) => {
                const optionText = option.text.toLowerCase();
                if (optionText.includes(searchTerm)) {
                    const clonedOption = option.cloneNode(true);
                    groupSelect.appendChild(clonedOption); // Add matching options
                }
            });
            
            // Reset checklist if search is active
            if (searchTerm && groupSelect.value) {
                loadGroupChecklist(groupSelect.value);
            } else if (!searchTerm) {
                document.getElementById('groupChecklistSection').style.display = 'none';
            }
        });

            // Enhanced form interactions - FIXED VERSION
            const formElements = document.querySelectorAll('.form-control, .form-select');
            formElements.forEach(element => {
                element.addEventListener('focus', function(e) {
                    // Prevent event bubbling that might trigger unwanted resets
                    e.stopPropagation();
                    this.parentElement.style.transform = 'translateX(4px)';
                });
                
                element.addEventListener('blur', function(e) {
                    // Prevent event bubbling that might trigger unwanted resets
                    e.stopPropagation();
                    this.parentElement.style.transform = 'translateX(0)';
                });
                
                // Prevent click events from bubbling up and causing form resets
                element.addEventListener('click', function(e) {
                    e.stopPropagation();
                });
            });

            // Store the selected group value to preserve it
            let selectedGroupValue = '';

            // Modify the group selection to preserve the value
            document.getElementById('group_id').addEventListener('change', function() {
                selectedGroupValue = this.value;
            });

            // Modify the venue input to not interfere with group selection
            document.querySelector('input[name="venue"]').addEventListener('focus', function(e) {
                // Prevent any interference with group selection
                e.stopPropagation();
            });

            document.querySelector('input[name="venue"]').addEventListener('click', function(e) {
                // Prevent click from bubbling and causing unwanted resets
                e.stopPropagation();
            });

            // Modal reset on close
            document.getElementById('addScheduleModal').addEventListener('hidden.bs.modal', function() {
                const form = document.getElementById('scheduleForm');
                form.reset();
                form.removeAttribute('data-id');
                document.querySelector('#addScheduleModal .modal-title').textContent = 'Schedule Defense';
                document.querySelector('#addScheduleModal button[type="submit"]').innerHTML = '<i class="fas fa-calendar-plus"></i> Schedule Defense';
                
                // Hide checklist section
                document.getElementById('groupChecklistSection').style.display = 'none';
                
                // Reset group options to show all available groups - fetch fresh data
                const groupSelect = document.getElementById('group_id');
                groupSelect.innerHTML = '<option value="">Select Group</option>';
                
                // Refresh and show all groups
                refreshOriginalOptions().then(() => {
                    originalGroupOptions.forEach(option => {
                        groupSelect.appendChild(option.cloneNode(true));
                    });
                });
                
                // Clear search input
                document.getElementById('groupSearch').value = '';
            });
        });

        // Preloaded checklist data from PHP
        const checklistData = <?php echo json_encode($checklist_data); ?>;
        
        // Enhanced load group checklist function
        function loadGroupChecklist(groupId) {
            const checklistSection = document.getElementById('groupChecklistSection');
            const checklistContent = document.getElementById('checklistContent');
            const groupNameSpan = document.getElementById('selectedGroupName');
            
            if (!groupId) {
                checklistSection.style.display = 'none';
                return;
            }
            
            // Show the section
            checklistSection.style.display = 'block';
            
            // Show loading state
            checklistContent.innerHTML = `
                <div class="text-center py-3">
                    <div class="spinner-border spinner-border-sm text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <span class="ms-2">Loading checklist...</span>
                </div>
            `;
            
            // Fetch checklist data and validate phase completion
            Promise.all([
                fetch(`get_group_checklist.php?group_id=${groupId}`),
                fetch(`validate_phase1_completion.php?group_id=${groupId}&defense_type=${document.getElementById('defense_type').value || ''}`)
            ])
            .then(responses => Promise.all(responses.map(r => r.json())))
            .then(([checklistData, phaseData]) => {
                if (checklistData.success) {
                    displayEnhancedChecklist(checklistData, phaseData);
                } else {
                    checklistContent.innerHTML = `
                        <div class="text-center py-3">
                            <i class="fas fa-exclamation-triangle text-warning mb-2"></i>
                            <p class="text-muted mb-0">Error loading checklist: ${checklistData.message}</p>
                        </div>
                    `;
                }
            })
            .catch(error => {
                console.error('Error:', error);
                checklistContent.innerHTML = `
                    <div class="text-center py-3">
                        <i class="fas fa-exclamation-triangle text-danger mb-2"></i>
                        <p class="text-muted mb-0">Failed to load checklist</p>
                    </div>
                `;
            });
        }
        
        // Enhanced display function
        function displayEnhancedChecklist(data, phaseData = null) {
            const checklistContent = document.getElementById('checklistContent');
            
            if (!data || !data.headers || data.headers.length === 0) {
                checklistContent.innerHTML = `
                    <div class="text-center py-4">
                        <i class="fas fa-clipboard fa-2x text-muted mb-3"></i>
                        <p class="text-muted mb-0 fw-bold">No CHECKLIST</p>
                        <small class="text-muted">No checklist available for this group</small>
                    </div>
                `;
                return;
            }
            
            let html = '';
            
            // Add Phase validation alerts if available
            if (phaseData && phaseData.success) {
                const alertClass = phaseData.all_phases_completed ? 'alert-success' : 'alert-warning';
                const iconClass = phaseData.all_phases_completed ? 'fas fa-check-circle' : 'fas fa-exclamation-triangle';
                const statusText = phaseData.all_phases_completed ? 'All Required Phases Complete - Ready for Scheduling' : 'Required Phases Incomplete - Scheduling Blocked';
                
                html += `
                    <div class="alert ${alertClass} mb-3" role="alert">
                        <div class="d-flex align-items-center">
                            <i class="${iconClass} me-2"></i>
                            <div>
                                <strong>${statusText}</strong>
                                <br><small>${phaseData.message}</small>
                            </div>
                        </div>
                    </div>
                `;
                
                // Show detailed phase status if there are validation results
                if (phaseData.validation_results && phaseData.validation_results.length > 0) {
                    html += `
                        <div class="card mb-3">
                            <div class="card-header">
                                <h6 class="mb-0"><i class="fas fa-tasks me-2"></i>Phase Completion Status</h6>
                            </div>
                            <div class="card-body">
                    `;
                    
                    phaseData.validation_results.forEach(phase => {
                        const statusBadge = phase.completed ? 'bg-success' : 'bg-warning';
                        const statusIcon = phase.completed ? 'fas fa-check' : 'fas fa-clock';
                        
                        html += `
                            <div class="d-flex justify-content-between align-items-center mb-2 p-2 border rounded">
                                <div>
                                    <i class="${statusIcon} me-2"></i>
                                    <strong>${phase.phase}</strong>
                                </div>
                                <div class="d-flex align-items-center">
                                    <span class="me-2">${phase.completed_items}/${phase.total_items}</span>
                                    <span class="badge ${statusBadge}">${phase.completed ? 'Complete' : 'Incomplete'}</span>
                                </div>
                            </div>
                        `;
                    });
                    
                    html += `
                            </div>
                        </div>
                    `;
                }
            }
            
            // Progress overview
            if (data.progress) {
                const percentage = data.progress.percentage || 0;
                html += `
                    <div class="progress-overview">
                        <div class="progress-header">
                            <div class="progress-title">
                                <i class="fas fa-chart-line text-primary"></i>
                                Progress Overview
                            </div>
                            <span class="badge bg-primary">
                                ${data.progress.completed}/${data.progress.total} completed
                            </span>
                        </div>
                        <div class="progress-bar-container">
                            <div class="progress-bar" style="width: ${percentage}%"></div>
                        </div>
                        <small class="text-muted mt-1 d-block">${percentage}% completed</small>
                    </div>
                `;
            }
            
            // Define research phases
            const research1_phases = [
                'Phase 1: Title Hearing',
                'Phase 2: Pre-proposal (PREPARATION)',
                'Phase 3: Proposal Defense',
                'Phase 4: Post-proposal'
            ];
            
            const research2_phases = [
                'Phase 1: Conduct of Research Proper / System Development',
                'Phase 2: Pre-Oral Defense (PREPARATION)',
                'Phase 3: Final Oral Defense',
                'Phase 4: Post-Oral Defense'
            ];
            
            // Group headers by research type
            const research1_headers = [];
            const research2_headers = [];
            const other_headers = [];
            
            data.headers.forEach(header => {
                if (research1_phases.includes(header.title)) {
                    research1_headers.push(header);
                } else if (research2_phases.includes(header.title)) {
                    research2_headers.push(header);
                } else {
                    other_headers.push(header);
                }
            });
            
            html += '<div class="checklist-enhanced">';
            
            // Research 1 sections
            if (research1_headers.length > 0) {
                research1_headers.forEach(header => {
                    html += `
                        <div class="research-phase-section">
                            <div class="phase-header research1-phase">
                                <i class="fas fa-flask"></i>
                                ${header.title}
                            </div>
                    `;
                    
                    if (header.items && header.items.length > 0) {
                        header.items.forEach(item => {
                            const isCompleted = item.is_completed == 1;
                            const iconClass = isCompleted ? 'completed' : 'pending';
                            const itemClass = isCompleted ? 'completed item-completed' : '';
                            
                            html += `
                                <div class="checklist-item-enhanced ${itemClass}">
                                    <div class="item-status-icon ${iconClass}">
                                        ${isCompleted ? '<i class="fas fa-check"></i>' : ''}
                                    </div>
                                    <div class="item-content">
                                        <div class="item-text">${item.text}</div>
                                        ${item.completed_at ? `<div class="item-date"><i class="fas fa-calendar-check"></i> Completed: ${new Date(item.completed_at).toLocaleDateString()}</div>` : ''}
                                    </div>
                                </div>
                            `;
                        });
                    }
                    
                    html += '</div>';
                });
            }
            
            // Research 2 sections
            if (research2_headers.length > 0) {
                research2_headers.forEach(header => {
                    html += `
                        <div class="research-phase-section">
                            <div class="phase-header research2-phase">
                                <i class="fas fa-microscope"></i>
                                ${header.title}
                            </div>
                    `;
                    
                    if (header.items && header.items.length > 0) {
                        header.items.forEach(item => {
                            const isCompleted = item.is_completed == 1;
                            const iconClass = isCompleted ? 'completed' : 'pending';
                            const itemClass = isCompleted ? 'completed item-completed' : '';
                            
                            html += `
                                <div class="checklist-item-enhanced ${itemClass}">
                                    <div class="item-status-icon ${iconClass}">
                                        ${isCompleted ? '<i class="fas fa-check"></i>' : ''}
                                    </div>
                                    <div class="item-content">
                                        <div class="item-text">${item.text}</div>
                                        ${item.completed_at ? `<div class="item-date"><i class="fas fa-calendar-check"></i> Completed: ${new Date(item.completed_at).toLocaleDateString()}</div>` : ''}
                                    </div>
                                </div>
                            `;
                        });
                    }
                    
                    html += '</div>';
                });
            }
            
            // Other headers (if any)
            if (other_headers.length > 0) {
                other_headers.forEach(header => {
                    html += `
                        <div class="research-phase-section">
                            <div class="phase-header" style="background: linear-gradient(135deg, #6b7280, #4b5563);">
                                <i class="fas fa-list-ul"></i>
                                ${header.title}
                            </div>
                    `;
                    
                    if (header.items && header.items.length > 0) {
                        header.items.forEach(item => {
                            const isCompleted = item.is_completed == 1;
                            const iconClass = isCompleted ? 'completed' : 'pending';
                            const itemClass = isCompleted ? 'completed item-completed' : '';
                            
                            html += `
                                <div class="checklist-item-enhanced ${itemClass}">
                                    <div class="item-status-icon ${iconClass}">
                                        ${isCompleted ? '<i class="fas fa-check"></i>' : ''}
                                    </div>
                                    <div class="item-content">
                                        <div class="item-text">${item.text}</div>
                                        ${item.completed_at ? `<div class="item-date"><i class="fas fa-calendar-check"></i> Completed: ${new Date(item.completed_at).toLocaleDateString()}</div>` : ''}
                                    </div>
                                </div>
                            `;
                        });
                    }
                    
                    html += '</div>';
                });
            }
            
            html += '</div>';
            
            checklistContent.innerHTML = html;
        }
        
        // Show group checklist function (now instant with preloaded data)
        function showGroupChecklist(groupId, groupName) {
            // Update modal title
            document.getElementById('groupName').textContent = groupName;
            
            // Update manage checklist button
            document.getElementById('manageChecklistBtn').href = `checklist_management.php?group_id=${groupId}`;
            
            // Show modal
            const modal = new bootstrap.Modal(document.getElementById('checklistModal'));
            modal.show();
            
            // Get preloaded checklist data
            const data = checklistData[groupId];
            
            if (data && data.headers) {
                displayChecklistModal(data);
            } else {
                document.getElementById('checklistContent').innerHTML = `
                    <div class="text-center py-4">
                        <i class="fas fa-clipboard fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No checklist items found for this group.</p>
                    </div>
                `;
            }
        }
        
        // Display inline checklist function
        function displayInlineChecklist(checklist) {
            const checklistContent = document.getElementById('checklistContent');
            
            if (!checklist || checklist.length === 0) {
                checklistContent.innerHTML = `
                    <div class="text-center py-3">
                        <i class="fas fa-clipboard text-muted mb-2"></i>
                        <p class="text-muted mb-0">No checklist items found for this group.</p>
                    </div>
                `;
                return;
            }
            
            let html = '<div class="row">';
            
            checklist.forEach((item, index) => {
                const statusClass = item.status === 'completed' ? 'completed' : 
                                  item.status === 'pending' ? 'pending' : 'missing';
                const statusIcon = item.status === 'completed' ? 'fas fa-check-circle text-success' : 
                                 item.status === 'pending' ? 'fas fa-clock text-warning' : 
                                 'fas fa-times-circle text-danger';
                
                html += `
                    <div class="col-md-6 mb-2">
                        <div class="d-flex align-items-center p-2 border rounded ${item.status === 'completed' ? 'bg-light-success' : ''}">
                            <i class="${statusIcon} me-2"></i>
                            <div class="flex-grow-1">
                                <small class="fw-medium">${item.title}</small>
                            </div>
                            <span class="badge bg-${item.status === 'completed' ? 'success' : item.status === 'pending' ? 'warning' : 'danger'} ms-2">
                                ${item.status.charAt(0).toUpperCase() + item.status.slice(1)}
                            </span>
                        </div>
                    </div>
                `;
            });
            
            html += '</div>';
            
            // Add summary
            const completedCount = checklist.filter(item => item.status === 'completed').length;
            const totalCount = checklist.length;
            const progressPercentage = Math.round((completedCount / totalCount) * 100);
            
            html += `
                <div class="mt-3 pt-3 border-top">
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-muted">
                            Progress: ${completedCount}/${totalCount} items completed (${progressPercentage}%)
                        </small>
                        <div class="progress" style="width: 100px; height: 8px;">
                            <div class="progress-bar bg-success" role="progressbar" style="width: ${progressPercentage}%"></div>
                        </div>
                    </div>
                </div>
            `;
            
            checklistContent.innerHTML = html;
        }
        
        // Display checklist function for modal
        function displayChecklistModal(data) {
            if (!data || !data.headers || data.headers.length === 0) {
                document.getElementById('checklistContent').innerHTML = `
                    <div class="text-center py-4">
                        <i class="fas fa-clipboard fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No checklist items found for this group.</p>
                    </div>
                `;
                return;
            }
            
            let html = '';
            
            // Progress overview
            if (data.progress) {
                const percentage = data.progress.percentage || 0;
                html += `
                    <div class="progress-overview mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="mb-0">
                                <i class="fas fa-chart-line text-primary"></i> Progress Overview
                            </h6>
                            <span class="badge bg-primary">
                                ${data.progress.completed}/${data.progress.total} completed
                            </span>
                        </div>
                        <div class="progress mb-2" style="height: 12px;">
                            <div class="progress-bar bg-success" 
                                 style="width: ${percentage}%" 
                                 title="${percentage}% completed"></div>
                        </div>
                        <small class="text-muted">${percentage}% completed</small>
                    </div>
                `;
            }
            
            // Define research type phases
            const research1_phases = [
                'Phase 1: Title Hearing',
                'Phase 2: Pre-proposal (PREPARATION)',
                'Phase 3: Proposal Defense',
                'Phase 4: Post-proposal'
            ];
            
            const research2_phases = [
                'Phase 1: Conduct of Research Proper / System Development',
                'Phase 2: Pre-Oral Defense (PREPARATION)',
                'Phase 3: Final Oral Defense',
                'Phase 4: Post-Oral'
            ];
            
            // Separate headers by research type
            const research1_headers = [];
            const research2_headers = [];
            const custom_headers = [];
            
            data.headers.forEach(header => {
                if (research1_phases.includes(header.title)) {
                    research1_headers.push(header);
                } else if (research2_phases.includes(header.title)) {
                    research2_headers.push(header);
                } else {
                    custom_headers.push(header);
                }
            });
            
            // Research 1 Section
            if (research1_headers.length > 0) {
                html += `
                    <div class="research-section mb-4">
                        <div class="research-section-header">
                            <h4 class="research-section-title research1-title">
                                <i class="fas fa-flask me-2"></i>RESEARCH 1 Checklist
                            </h4>
                        </div>
                        <div class="research-content">
                `;
                
                research1_headers.forEach(header => {
                    html += `
                        <div class="phase-section research1-phase mb-3">
                            <div class="phase-header">
                                <h6 class="phase-title">
                                    <i class="fas fa-list me-2"></i>${header.title}
                                </h6>
                            </div>
                            <div class="phase-items">
                    `;
                    
                    if (header.items && header.items.length > 0) {
                        header.items.forEach(item => {
                            const isCompleted = item.is_completed == 1;
                            const statusIcon = isCompleted ? 'fas fa-check-circle text-success' : 'far fa-circle text-muted';
                            const textClass = isCompleted ? 'text-decoration-line-through text-muted' : '';
                            const statusBadge = isCompleted ? 'completed' : 'pending';
                            
                            html += `
                                <div class="d-flex justify-content-between align-items-start mb-3 p-3 border rounded ${isCompleted ? 'bg-light' : ''}">
                                    <div class="flex-grow-1">
                                        <div class="d-flex align-items-start">
                                            <i class="${statusIcon} me-2 mt-1"></i>
                                            <div>
                                                <span class="${textClass}">${item.text}</span>
                                                ${item.completed_at ? `<br><small class="text-success"><i class="fas fa-calendar-check"></i> Completed: ${new Date(item.completed_at).toLocaleDateString()}</small>` : ''}
                                            </div>
                                        </div>
                                    </div>
                                    <span class="status-badge ${statusBadge} ms-3">
                                        ${isCompleted ? 'Completed' : 'Pending'}
                                    </span>
                                </div>
                            `;
                        });
                    } else {
                        html += '<p class="text-muted"><i class="fas fa-info-circle"></i> No items in this section</p>';
                    }
                    
                    html += `
                            </div>
                        </div>
                    `;
                });
                
                html += `
                        </div>
                    </div>
                `;
            }
            
            // Research 2 Section
            if (research2_headers.length > 0) {
                html += `
                    <div class="research-section mb-4">
                        <div class="research-section-header">
                            <h4 class="research-section-title research2-title">
                                <i class="fas fa-microscope me-2"></i>RESEARCH 2 Checklist
                            </h4>
                        </div>
                        <div class="research-content">
                `;
                
                research2_headers.forEach(header => {
                    html += `
                        <div class="phase-section research2-phase mb-3">
                            <div class="phase-header">
                                <h6 class="phase-title">
                                    <i class="fas fa-list me-2"></i>${header.title}
                                </h6>
                            </div>
                            <div class="phase-items">
                    `;
                    
                    if (header.items && header.items.length > 0) {
                        header.items.forEach(item => {
                            const isCompleted = item.is_completed == 1;
                            const statusIcon = isCompleted ? 'fas fa-check-circle text-success' : 'far fa-circle text-muted';
                            const textClass = isCompleted ? 'text-decoration-line-through text-muted' : '';
                            const statusBadge = isCompleted ? 'completed' : 'pending';
                            
                            html += `
                                <div class="d-flex justify-content-between align-items-start mb-3 p-3 border rounded ${isCompleted ? 'bg-light' : ''}">
                                    <div class="flex-grow-1">
                                        <div class="d-flex align-items-start">
                                            <i class="${statusIcon} me-2 mt-1"></i>
                                            <div>
                                                <span class="${textClass}">${item.text}</span>
                                                ${item.completed_at ? `<br><small class="text-success"><i class="fas fa-calendar-check"></i> Completed: ${new Date(item.completed_at).toLocaleDateString()}</small>` : ''}
                                            </div>
                                        </div>
                                    </div>
                                    <span class="status-badge ${statusBadge} ms-3">
                                        ${isCompleted ? 'Completed' : 'Pending'}
                                    </span>
                                </div>
                            `;
                        });
                    } else {
                        html += '<p class="text-muted"><i class="fas fa-info-circle"></i> No items in this section</p>';
                    }
                    
                    html += `
                            </div>
                        </div>
                    `;
                });
                
                html += `
                        </div>
                    </div>
                `;
            }
            
            // Custom Headers Section
            if (custom_headers.length > 0) {
                html += `
                    <div class="research-section mb-4">
                        <div class="research-section-header">
                            <h4 class="research-section-title" style="color: #6366f1;">
                                <i class="fas fa-cogs me-2"></i>Custom Checklist
                            </h4>
                        </div>
                        <div class="research-content">
                `;
                
                custom_headers.forEach(header => {
                    html += `
                        <div class="phase-section mb-3" style="border-left: 4px solid #6366f1;">
                            <div class="phase-header">
                                <h6 class="phase-title">
                                    <i class="fas fa-list me-2"></i>${header.title}
                                </h6>
                            </div>
                            <div class="phase-items">
                    `;
                    
                    if (header.items && header.items.length > 0) {
                        header.items.forEach(item => {
                            const isCompleted = item.is_completed == 1;
                            const statusIcon = isCompleted ? 'fas fa-check-circle text-success' : 'far fa-circle text-muted';
                            const textClass = isCompleted ? 'text-decoration-line-through text-muted' : '';
                            const statusBadge = isCompleted ? 'completed' : 'pending';
                            
                            html += `
                                <div class="d-flex justify-content-between align-items-start mb-3 p-3 border rounded ${isCompleted ? 'bg-light' : ''}">
                                    <div class="flex-grow-1">
                                        <div class="d-flex align-items-start">
                                            <i class="${statusIcon} me-2 mt-1"></i>
                                            <div>
                                                <span class="${textClass}">${item.text}</span>
                                                ${item.completed_at ? `<br><small class="text-success"><i class="fas fa-calendar-check"></i> Completed: ${new Date(item.completed_at).toLocaleDateString()}</small>` : ''}
                                            </div>
                                        </div>
                                    </div>
                                    <span class="status-badge ${statusBadge} ms-3">
                                        ${isCompleted ? 'Completed' : 'Pending'}
                                    </span>
                                </div>
                            `;
                        });
                    } else {
                        html += '<p class="text-muted"><i class="fas fa-info-circle"></i> No items in this section</p>';
                    }
                    
                    html += `
                            </div>
                        </div>
                    `;
                });
                
                html += `
                        </div>
                    </div>
                `;
            }
            
            document.getElementById('checklistContent').innerHTML = html;
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl/Cmd + N to open new schedule modal
            if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
                e.preventDefault();
                const modal = new bootstrap.Modal(document.getElementById('addScheduleModal'));
                modal.show();
            }
            
            // Escape to close modal
            if (e.key === 'Escape') {
                const modal = bootstrap.Modal.getInstance(document.getElementById('addScheduleModal'));
                if (modal) {
                    modal.hide();
                }
            }
        });
    </script>
</body>
</html>