<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/page_visit_tracker.php');

// Mark page as visited
$pageTracker = new PageVisitTracker($conn);
$pageTracker->markPageVisited($_SESSION['user_id'], 'checklist', 'student');

// Get view mode - 'wizard' or 'list' (default: wizard)
$view_mode = isset($_GET['view']) ? $_GET['view'] : 'wizard';

// Get checklist for the student's group
$stmt = $conn->prepare("
    SELECT g.id as group_id, g.group_name, g.research_title 
    FROM research_groups g
    INNER JOIN group_members gm ON g.id = gm.group_id
    WHERE gm.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);
$group_id = $result ? $result['group_id'] : null;
$group_name = $result ? $result['group_name'] : 'No Group Assigned';
$research_title = $result ? $result['research_title'] : '';

// Get checklist headers and items for the group
$headers_with_items = [];
$all_items = [];
if ($group_id) {
    // Get all headers for this group
    $stmt = $conn->prepare("
        SELECT id, header_title 
        FROM checklist_multiple_headers 
        WHERE group_id = ?
        ORDER BY id ASC
    ");
    $stmt->execute([$group_id]);
    $headers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get all items for this group with their header information
    $stmt = $conn->prepare("
        SELECT ci.id, ci.item_text, ci.is_completed, ci.completed_at, ci.header_id,
               cmh.header_title
        FROM checklist_items ci
        LEFT JOIN checklist_multiple_headers cmh ON ci.header_id = cmh.id
        WHERE ci.group_id = ?
        ORDER BY ci.header_id ASC, ci.id ASC
    ");
    $stmt->execute([$group_id]);
    $all_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Group items by header
    foreach ($headers as $header) {
        $headers_with_items[$header['id']] = [
            'header_title' => $header['header_title'],
            'items' => []
        ];
    }
    
    foreach ($all_items as $item) {
        if ($item['header_id'] && isset($headers_with_items[$item['header_id']])) {
            $headers_with_items[$item['header_id']]['items'][] = $item;
        }
    }
}

// Calculate progress
$total_items = count($all_items);
$completed_items = array_filter($all_items, function($item) {
    return $item['is_completed'];
});
$completed_count = count($completed_items);
$progress_percentage = $total_items > 0 ? round(($completed_count / $total_items) * 100) : 0;

// Determine research type and organize phases
$research_type = null;
$research1_phases = ['Phase 1: Title Hearing', 'Phase 2: Pre-Proposal (PREPARATION)', 'Phase 3: Proposal Defense', 'Phase 4: Post-Proposal'];
$research2_phases = ['Phase 1: Conduct of Research Proper / System Development', 'Phase 2: Pre-Oral Defense (PREPARATION)', 'Phase 3: Final Oral Defense', 'Phase 4: Post-Oral'];

$organized_phases = [];
$phase_completion = [];

// Check if research type is specified in URL parameter
$requested_type = isset($_GET['type']) ? $_GET['type'] : null;

if (!empty($headers_with_items)) {
    $header_titles = array_column($headers_with_items, 'header_title');
    
    $research1_match = 0;
    $research2_match = 0;
    
    foreach ($header_titles as $title) {
        if (in_array($title, $research1_phases)) $research1_match++;
        if (in_array($title, $research2_phases)) $research2_match++;
    }
    
    // Prioritize URL parameter, then auto-detect
    if ($requested_type === 'research1' && $research1_match > 0) {
        $research_type = 'RESEARCH 1';
        $phases_order = $research1_phases;
    } elseif ($requested_type === 'research2' && $research2_match > 0) {
        $research_type = 'RESEARCH 2';
        $phases_order = $research2_phases;
    } elseif ($research2_match > $research1_match && $research2_match > 0) {
        $research_type = 'RESEARCH 2';
        $phases_order = $research2_phases;
    } elseif ($research1_match > 0) {
        $research_type = 'RESEARCH 1';
        $phases_order = $research1_phases;
    }
    
    // Organize phases in order
    if (isset($phases_order)) {
        foreach ($phases_order as $phase_title) {
            foreach ($headers_with_items as $header_id => $header_data) {
                if ($header_data['header_title'] === $phase_title) {
                    $organized_phases[] = [
                        'id' => $header_id,
                        'title' => $phase_title,
                        'items' => $header_data['items']
                    ];
                    
                    // Calculate phase completion
                    $phase_total = count($header_data['items']);
                    $phase_completed = array_filter($header_data['items'], function($item) {
                        return $item['is_completed'];
                    });
                    $phase_completion[] = [
                        'total' => $phase_total,
                        'completed' => count($phase_completed),
                        'percentage' => $phase_total > 0 ? round((count($phase_completed) / $phase_total) * 100) : 0,
                        'is_complete' => $phase_total > 0 && count($phase_completed) === $phase_total
                    ];
                    break;
                }
            }
        }
    }
}

// Determine current accessible step for wizard mode
$current_step = 0;
if ($view_mode === 'wizard' && isset($_GET['step']) && is_numeric($_GET['step'])) {
    $requested_step = (int)$_GET['step'];
    if ($requested_step >= 0 && $requested_step < count($organized_phases)) {
        $current_step = $requested_step;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $view_mode === 'wizard' ? 'Research Checklist Wizard' : 'Research Checklist'; ?> - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --accent-yellow: #fbbf24;
            --light-yellow:rgb(255, 255, 255);
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --medium-gray: #64748b;
            --dark-gray: #1e293b;
            --success-green: #10b981;
            --danger-red: #ef4444;
            --warning-orange: #f59e0b;
            --research1-blue: #3b82f6;
            --research1-light: #dbeafe;
            --research2-green: #10b981;
            --research2-light: #d1fae5;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-gray) 0%, #e2e8f0 100%);
            min-height: 100vh;
            color: var(--dark-gray);
            line-height: 1.6;
        }

        .main-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
            position: relative;
        }

        /* Back Button */
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--pure-white);
            color: var(--primary-blue);
            text-decoration: none;
            border-radius: 50px;
            border: 2px solid var(--primary-blue);
            font-weight: 500;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -3px rgba(37, 99, 235, 0.3);
        }

        /* View Toggle */
        .view-toggle {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 2rem;
            justify-content: center;
        }

        .toggle-btn {
            padding: 0.75rem 1.5rem;
            border: 2px solid var(--primary-blue);
            background: var(--pure-white);
            color: var(--primary-blue);
            text-decoration: none;
            border-radius: 50px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .toggle-btn.active {
            background: var(--primary-blue);
            color: var(--pure-white);
        }

        .toggle-btn:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            text-decoration: none;
        }

        /* Page Header */
        .page-header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
        }

        .page-subtitle {
            color: var(--medium-gray);
            font-size: 1.1rem;
            font-weight: 400;
        }

        /* Progress Section */
        .progress-section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 25px -3px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .progress-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .progress-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark-gray);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .progress-stats {
            display: flex;
            align-items: center;
            gap: 1rem;
            font-size: 0.9rem;
            color: var(--medium-gray);
        }

        .progress-bar-container {
            background: #e2e8f0;
            border-radius: 50px;
            height: 12px;
            overflow: hidden;
            position: relative;
        }

        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow));
            border-radius: 50px;
            transition: width 0.6s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }

        /* Group Info */
        .group-info {
            background: linear-gradient(135deg, var(--light-yellow),rgb(255, 255, 255));
            border: 1px solid var(--accent-yellow);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }

        .group-info-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .group-info-item i {
            color: var(--secondary-blue);
            width: 20px;
            text-align: center;
        }

        .group-info-label {
            font-weight: 600;
            color: var(--dark-gray);
            min-width: 80px;
        }

        .group-info-value {
            color: var(--dark-gray);
        }

        /* Two Column Layout for Research Templates */
        .research-columns {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .research-column {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            overflow: hidden;
            height: fit-content;
        }

        .research1-column {
            border-top: 4px solid var(--research1-blue);
        }

        .research2-column {
            border-top: 4px solid var(--research2-green);
        }

        .research-header {
            padding: 1.5rem 2rem;
            position: relative;
            overflow: hidden;
        }

        .research1-header {
            background: linear-gradient(135deg, var(--research1-blue), #1d4ed8);
            color: var(--pure-white);
        }

        .research2-header {
            background: linear-gradient(135deg, var(--research2-green), #059669);
            color: var(--pure-white);
        }

        .research-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            position: relative;
            z-index: 1;
        }

        .research-title i {
            color: var(--accent-yellow);
        }

        .research-subtitle {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.9rem;
            margin-top: 0.5rem;
            position: relative;
            z-index: 1;
        }

        .research-body {
            padding: 2rem;
        }

        /* Wizard Button */
        .wizard-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border-radius: 50px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            margin-top: 1rem;
        }
        
        .wizard-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -3px rgba(0, 0, 0, 0.3);
            text-decoration: none;
        }

        /* Phase Sections */
        .phase-section {
            margin-bottom: 2rem;
        }

        .phase-section:last-child {
            margin-bottom: 0;
        }

        .phase-header {
            padding: 0.75rem 1rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .research1-phase {
            background: var(--research1-light);
            color: var(--research1-blue);
            border-left: 4px solid var(--research1-blue);
        }

        .research2-phase {
            background: var(--research2-light);
            color: var(--research2-green);
            border-left: 4px solid var(--research2-green);
        }

        /* Checklist Items */
        .checklist-container {
            max-height: 50vh;
            overflow-y: auto;
            padding-right: 0.5rem;
        }

        .checklist-container::-webkit-scrollbar {
            width: 6px;
        }

        .checklist-container::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 3px;
        }

        .checklist-container::-webkit-scrollbar-thumb {
            background: var(--accent-yellow);
            border-radius: 3px;
        }

        .checklist-item {
            background: var(--pure-white);
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .checklist-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(to bottom, var(--primary-blue), var(--accent-yellow));
            transform: scaleY(0);
            transition: transform 0.3s ease;
        }

        .checklist-item:hover {
            transform: translateX(8px);
            box-shadow: 0 10px 25px -3px rgba(37, 99, 235, 0.1);
            border-color: var(--primary-blue);
        }

        .checklist-item:hover::before {
            transform: scaleY(1);
        }

        .checklist-item.completed {
            background: linear-gradient(135deg, #f0fdf4, #dcfce7);
            border-color: var(--success-green);
        }

        .checklist-content {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
        }

        .custom-checkbox {
            position: relative;
            width: 24px;
            height: 24px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .custom-checkbox input {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            margin: 0;
            pointer-events: none;
        }

        .checkmark {
            position: absolute;
            top: 0;
            left: 0;
            width: 24px;
            height: 24px;
            background: var(--pure-white);
            border: 2px solid var(--primary-blue);
            border-radius: 6px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: default;
        }

        .custom-checkbox input:checked ~ .checkmark {
            background: var(--success-green);
            border-color: var(--success-green);
        }

        .checkmark::after {
            content: '';
            position: absolute;
            display: none;
            width: 6px;
            height: 10px;
            border: solid white;
            border-width: 0 2px 2px 0;
            transform: rotate(45deg);
        }

        .custom-checkbox input:checked ~ .checkmark::after {
            display: block;
        }

        .bullet-point {
            width: 24px;
            height: 24px;
            flex-shrink: 0;
            margin-top: 2px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            font-weight: bold;
            color: var(--primary-blue);
        }

        .item-content {
            flex: 1;
        }

        .item-text {
            font-size: 0.95rem;
            font-weight: 500;
            color: var(--dark-gray);
            margin-bottom: 0.25rem;
            line-height: 1.4;
        }

        .item-completed .item-text {
            text-decoration: line-through;
            color: var(--medium-gray);
        }

        .item-date {
            font-size: 0.8rem;
            color: var(--success-green);
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .readonly-notice {
            background: linear-gradient(135deg, #fef3c7, #fbbf24);
            color: var(--dark-gray);
            padding: 0.75rem 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            font-weight: 500;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--accent-yellow);
            margin-bottom: 1.5rem;
        }

        .empty-state h3 {
            color: var(--dark-gray);
            margin-bottom: 1rem;
            font-weight: 600;
        }

        .empty-state p {
            color: var(--medium-gray);
            margin-bottom: 0.5rem;
        }

        /* Wizard Specific Styles */
        .step-navigation {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 25px -3px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .steps-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
            margin-bottom: 2rem;
        }

        .step-connector {
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 4px;
            background: #e2e8f0;
            z-index: 1;
            transform: translateY(-50%);
        }

        .step-item {
            position: relative;
            z-index: 2;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
            transition: all 0.3s ease;
            padding: 0.5rem;
            border-radius: 10px;
        }

        .step-item.accessible:hover {
            background: rgba(37, 99, 235, 0.1);
        }

        .step-number {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }

        .step-item.completed .step-number {
            background: var(--success-green);
            color: white;
        }

        .step-item.current .step-number {
            background: var(--primary-blue);
            color: white;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.2);
        }

        .step-item.locked .step-number {
            background: #e2e8f0;
            color: var(--medium-gray);
        }

        .step-item.accessible .step-number {
            background: var(--light-yellow);
            color: var(--dark-gray);
            border: 2px solid var(--accent-yellow);
        }

        .step-label {
            font-size: 0.8rem;
            font-weight: 500;
            text-align: center;
            max-width: 120px;
            line-height: 1.2;
        }

        .step-item.completed .step-label {
            color: var(--success-green);
        }

        .step-item.current .step-label {
            color: var(--primary-blue);
            font-weight: 600;
        }

        .step-item.locked .step-label {
            color: var(--medium-gray);
        }

        .step-item.accessible .step-label {
            color: var(--dark-gray);
        }

        /* Phase Content */
        .phase-content {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 25px -3px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            min-height: 400px;
        }

        .phase-header-wizard {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid #e2e8f0;
        }

        .phase-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
        }

        .research1-icon {
            background: linear-gradient(135deg, var(--research1-blue), #1d4ed8);
        }

        .research2-icon {
            background: linear-gradient(135deg, var(--research2-green), #059669);
        }

        .phase-info h2 {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--dark-gray);
            margin-bottom: 0.25rem;
        }

        .phase-progress {
            font-size: 0.9rem;
            color: var(--medium-gray);
        }

        /* Navigation Buttons */
        .wizard-navigation {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 2rem;
        }

        .nav-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 50px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
        }

        .nav-button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }

        .nav-button.primary {
            background: var(--primary-blue);
            color: white;
        }

        .nav-button.primary:hover:not(:disabled) {
            background: var(--secondary-blue);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -3px rgba(37, 99, 235, 0.3);
        }

        .nav-button.secondary {
            background: var(--pure-white);
            color: var(--primary-blue);
            border: 2px solid var(--primary-blue);
        }

        .nav-button.secondary:hover:not(:disabled) {
            background: var(--primary-blue);
            color: white;
            transform: translateY(-2px);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .research-columns {
                grid-template-columns: 1fr;
            }
            
            .steps-container {
                flex-direction: column;
                gap: 1rem;
            }
            
            .step-connector {
                display: none;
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

        <!-- View Toggle -->
        <div class="view-toggle">
            <a href="?view=wizard<?php echo $requested_type ? '&type=' . $requested_type : ''; ?>" class="toggle-btn <?php echo $view_mode === 'wizard' ? 'active' : ''; ?>">
                <i class="fas fa-magic"></i> Wizard View
            </a>
            <a href="?view=list<?php echo $requested_type ? '&type=' . $requested_type : ''; ?>" class="toggle-btn <?php echo $view_mode === 'list' ? 'active' : ''; ?>">
                <i class="fas fa-list"></i> List View
            </a>
        </div>

        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-<?php echo $view_mode === 'wizard' ? 'magic' : 'clipboard-list'; ?>"></i>
                <?php echo $research_type ? $research_type . ' ' : ''; ?>Research Checklist <?php echo $view_mode === 'wizard' ? 'Wizard' : ''; ?>
            </h1>
            <p class="page-subtitle">
                <?php if ($view_mode === 'wizard'): ?>
                    <?php if ($research_type === 'RESEARCH 1'): ?>
                        Complete your proposal development requirements step by step
                    <?php elseif ($research_type === 'RESEARCH 2'): ?>
                        Complete your research implementation and final defense requirements step by step
                    <?php else: ?>
                        Complete your research requirements step by step
                    <?php endif; ?>
                <?php else: ?>
                    View your research progress - Only administrators can mark items as complete
                <?php endif; ?>
            </p>
        </div>

        <!-- Progress Overview -->
        <div class="progress-section">
            <div class="progress-header">
                <div class="progress-title">
                    <i class="fas fa-chart-line"></i>
                    Overall Progress
                </div>
                <div class="progress-stats">
                    <span><?php echo $completed_count; ?> of <?php echo $total_items; ?> completed</span>
                    <span>•</span>
                    <span><?php echo $progress_percentage; ?>%</span>
                </div>
            </div>
            <div class="progress-bar-container">
                <div class="progress-bar" style="width: <?php echo $progress_percentage; ?>%;"></div>
            </div>
        </div>

        <!-- Group Info -->
        <div class="group-info">
            <div class="group-info-item">
                <i class="fas fa-users"></i>
                <span class="group-info-label">Group:</span>
                <span class="group-info-value"><?php echo htmlspecialchars($group_name); ?></span>
            </div>
            <?php if ($research_title): ?>
            <div class="group-info-item">
                <i class="fas fa-book"></i>
                <span class="group-info-label">Title:</span>
                <span class="group-info-value"><?php echo htmlspecialchars($research_title); ?></span>
            </div>
            <?php endif; ?>
            <?php if ($research_type): ?>
            <div class="group-info-item">
                <i class="fas fa-tag"></i>
                <span class="group-info-label">Type:</span>
                <span class="group-info-value"><?php echo htmlspecialchars($research_type); ?></span>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($view_mode === 'wizard' && !empty($organized_phases)): ?>
            <!-- WIZARD VIEW -->
            <!-- Step Navigation -->
            <div class="step-navigation">
                <div class="steps-container">
                    <div class="step-connector"></div>
                    <?php foreach ($organized_phases as $index => $phase): ?>
                        <div class="step-item <?php echo $index === $current_step ? 'current' : ($index < $current_step ? 'completed' : 'accessible'); ?>" 
                             onclick="navigateToStep(<?php echo $index; ?>)">
                            <div class="step-number">
                                <?php if ($index < $current_step): ?>
                                    <i class="fas fa-check"></i>
                                <?php else: ?>
                                    <?php echo $index + 1; ?>
                                <?php endif; ?>
                            </div>
                            <div class="step-label"><?php echo htmlspecialchars($phase['title']); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Phase Content -->
            <?php if (isset($organized_phases[$current_step])): ?>
                <?php $current_phase = $organized_phases[$current_step]; ?>
                <div class="phase-content">
                    <div class="phase-header-wizard">
                        <div class="phase-icon <?php echo $research_type === 'RESEARCH 1' ? 'research1-icon' : 'research2-icon'; ?>">
                            <i class="fas fa-<?php echo $research_type === 'RESEARCH 1' ? 'flask' : 'microscope'; ?>"></i>
                        </div>
                        <div class="phase-info">
                            <h2><?php echo htmlspecialchars($current_phase['title']); ?></h2>
                            <div class="phase-progress">
                                <?php 
                                $phase_total = count($current_phase['items']);
                                $phase_completed = array_filter($current_phase['items'], function($item) {
                                    return $item['is_completed'];
                                });
                                $phase_completed_count = count($phase_completed);
                                $phase_percentage = $phase_total > 0 ? round(($phase_completed_count / $phase_total) * 100) : 0;
                                ?>
                                <?php echo $phase_completed_count; ?> of <?php echo $phase_total; ?> items completed (<?php echo $phase_percentage; ?>%)
                            </div>
                        </div>
                    </div>

                    <div class="readonly-notice">
                        <i class="fas fa-info-circle"></i>
                        <span>This checklist is read-only. Contact your administrator to update completion status.</span>
                    </div>

                    <div class="checklist-container">
                        <?php if (!empty($current_phase['items'])): ?>
                            <?php foreach ($current_phase['items'] as $item): ?>
                                <div class="checklist-item <?php echo $item['is_completed'] ? 'completed item-completed' : ''; ?>">
                                    <div class="checklist-content">
                                        <?php 
                                        // Check if this is Phase 2: Pre-Proposal (PREPARATION)
                                        $is_phase2_preparation = ($current_phase['title'] === 'Phase 2: Pre-Proposal (PREPARATION)');
                                        
                                        $is_sub_item = (
                                                $is_phase2_preparation || // Force bullet points for Phase 2: Pre-Proposal (PREPARATION)
                                                strpos($item['item_text'], '• Step') === 0 ||
                                                strpos($item['item_text'], 'Step') === 0 ||
                                                preg_match('/^\s*•\s*Step/', $item['item_text']) ||
                                                strpos($item['item_text'], 'Certificates (Original)') !== false ||
                                                strpos($item['item_text'], 'Forms (Original)') !== false ||
                                                strpos($item['item_text'], 'Approved Proposal Manuscript') !== false ||
                                                strpos($item['item_text'], 'Step 11 - Submission of the Approved Proposal Manuscript to the Research Teacher/ Instructor') !== false ||
                                                strpos($item['item_text'], 'Step 10 - Submission of:') !== false ||
                                                strpos($item['item_text'], 'Step 9 - Submission of the Revised Proposal Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                strpos($item['item_text'], 'Step 1 - Submission of the Revised Proposal Manuscript to the Adviser') !== false ||
                                                strpos($item['item_text'], 'Step 2 - Submission of the Revised Proposal Manuscript to the Department Research Coordinator') !== false ||
                                                strpos($item['item_text'], 'Step 3 - Ethics Compliance (Research Ethics Committee)') !== false ||
                                                strpos($item['item_text'], 'Step 4 - Literature Compliance (Head Library Services)') !== false ||
                                                strpos($item['item_text'], 'Step 5 - Submission of the Revised Proposal Manuscript to the Panelists') !== false ||
                                                strpos($item['item_text'], 'Step 6 - Submission of the Revised Proposal Manuscript to the Dean/Principal') !== false ||
                                                strpos($item['item_text'], 'Step 7 - Submission of the Revised Proposal Manuscript to the VPAA') !== false ||
                                                strpos($item['item_text'], 'Step 8 - Submission of the Revised Proposal Manuscript to the School President') !== false ||
                                                // Research 2 specific steps
                                                strpos($item['item_text'], 'Step 1 - Submission of the Revised Final Manuscript to the Adviser') !== false ||
                                                strpos($item['item_text'], 'Step 2 - Submission of the Revised Final Manuscript to the Department Research Coordinator') !== false ||
                                                strpos($item['item_text'], 'Step 3 - Submission of the Revised Final Manuscript to the Panelists') !== false ||
                                                strpos($item['item_text'], 'Step 4 - Submission of the Revised Final Manuscript to the Dean/Principal') !== false ||
                                                strpos($item['item_text'], 'Step 5 - Submission of the Revised Final Manuscript to the VPAA') !== false ||
                                                strpos($item['item_text'], 'Step 6 - Submission of the Revised Final Manuscript to the School President') !== false ||
                                                strpos($item['item_text'], 'Step 7 - Submission of the Revised Final Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                strpos($item['item_text'], 'Step 8 - Submission of:') !== false ||
                                                strpos($item['item_text'], 'Step 9 - Submission of the Approved Final Manuscript to the Research Teacher/ Instructor') !== false
                                            );
                                        
                                        if ($is_sub_item): ?>
                                            <span class="bullet-point">•</span>
                                        <?php else: ?>
                                            <label class="custom-checkbox">
                                                <input type="checkbox" 
                                                       <?php echo $item['is_completed'] ? 'checked' : ''; ?>
                                                       disabled>
                                                <span class="checkmark"></span>
                                            </label>
                                        <?php endif; ?>
                                        <div class="item-content">
                                            <div class="item-text">
                                                <?php echo htmlspecialchars($item['item_text']); ?>
                                            </div>
                                            <?php if ($item['completed_at']): ?>
                                                <div class="item-date">
                                                    <i class="fas fa-check-circle"></i>
                                                    Completed: <?php echo date('M j, Y \\a\\t g:i A', strtotime($item['completed_at'])); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-clipboard-list"></i>
                                <h3>No Items in This Phase</h3>
                                <p>This phase doesn't have any checklist items yet.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Navigation Buttons -->
                <div class="wizard-navigation">
                    <button class="nav-button secondary" 
                            onclick="navigateToStep(<?php echo $current_step - 1; ?>)"
                            <?php echo $current_step === 0 ? 'disabled' : ''; ?>>
                        <i class="fas fa-arrow-left"></i>
                        Previous
                    </button>
                    
                    <button class="nav-button primary" 
                            onclick="navigateToStep(<?php echo $current_step + 1; ?>)"
                            <?php echo $current_step >= count($organized_phases) - 1 ? 'disabled' : ''; ?>>
                        Next
                        <i class="fas fa-arrow-right"></i>
                    </button>
                </div>
            <?php endif; ?>

        <?php elseif ($view_mode === 'list' && !empty($headers_with_items)): ?>
            <!-- LIST VIEW -->
            <?php if ($research_type === 'RESEARCH 1' || $research_type === 'RESEARCH 2'): ?>
                <!-- Two Column Layout for Research Templates -->
                <div class="research-columns">
                    <?php 
                    // Group headers by research type phases
                    $research1_headers = [];
                    $research2_headers = [];
                    
                    foreach ($headers_with_items as $header_id => $header_data) {
                        $title = $header_data['header_title'];
                        if (in_array($title, $research1_phases)) {
                            $research1_headers[$header_id] = $header_data;
                        } elseif (in_array($title, $research2_phases)) {
                            $research2_headers[$header_id] = $header_data;
                        }
                    }
                    ?>
                    
                    <!-- Research 1 Column -->
                    <?php if (!empty($research1_headers) || $research_type === 'RESEARCH 1'): ?>
                    <div class="research-column research1-column">
                        <div class="research-header research1-header">
                            <h2 class="research-title">
                                <i class="fas fa-flask"></i>
                                RESEARCH 1
                            </h2>
                            <p class="research-subtitle">Proposal Development & Defense</p>
                            <div class="wizard-button-container">
                                <a href="?view=wizard&type=research1" class="btn btn-primary wizard-btn">
                                    <i class="fas fa-magic"></i> Research 1 Wizard
                                </a>
                            </div>
                        </div>
                        <div class="research-body">
                            <div class="readonly-notice">
                                <i class="fas fa-info-circle"></i>
                                <span>This checklist is read-only. Contact your administrator to update completion status.</span>
                            </div>
                            
                            <div class="checklist-container">
                                <?php if (!empty($research1_headers)): ?>
                                    <?php foreach ($research1_headers as $header_id => $header_data): ?>
                                        <?php if (!empty($header_data['items'])): ?>
                                            <div class="phase-section">
                                                <div class="phase-header research1-phase">
                                                    <i class="fas fa-list-ul"></i>
                                                    <?php echo htmlspecialchars($header_data['header_title']); ?>
                                                </div>
                                                
                                                <?php foreach ($header_data['items'] as $item): ?>
                                                    <div class="checklist-item <?php echo $item['is_completed'] ? 'completed item-completed' : ''; ?>">
                                                        <div class="checklist-content">
                                                            <?php 
                                                            // Check if this is Phase 2: Pre-Proposal (PREPARATION)
                                                            $is_phase2_preparation = ($header_data['header_title'] === 'Phase 2: Pre-Proposal (PREPARATION)');
                                                            
                                                            $is_sub_item = (
                                                                $is_phase2_preparation || // Force bullet points for Phase 2: Pre-Proposal (PREPARATION)
                                                                strpos($item['item_text'], '• Step') === 0 ||
                                                                strpos($item['item_text'], 'Step') === 0 ||
                                                                preg_match('/^\s*•\s*Step/', $item['item_text']) ||
                                                                strpos($item['item_text'], 'Certificates (Original)') !== false ||
                                                                strpos($item['item_text'], 'Forms (Original)') !== false ||
                                                                strpos($item['item_text'], 'Approved Proposal Manuscript') !== false ||
                                                                strpos($item['item_text'], 'Step 11 - Submission of the Approved Proposal Manuscript to the Research Teacher/ Instructor') !== false ||
                                                                strpos($item['item_text'], 'Step 10 - Submission of:') !== false ||
                                                                strpos($item['item_text'], 'Step 9 - Submission of the Revised Proposal Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                                strpos($item['item_text'], 'Step 1 - Submission of the Revised Proposal Manuscript to the Adviser') !== false ||
                                                                strpos($item['item_text'], 'Step 2 - Submission of the Revised Proposal Manuscript to the Department Research Coordinator') !== false ||
                                                                strpos($item['item_text'], 'Step 3 - Ethics Compliance (Research Ethics Committee)') !== false ||
                                                                strpos($item['item_text'], 'Step 4 - Literature Compliance (Head Library Services)') !== false ||
                                                                strpos($item['item_text'], 'Step 5 - Submission of the Revised Proposal Manuscript to the Panelists') !== false ||
                                                                strpos($item['item_text'], 'Step 6 - Submission of the Revised Proposal Manuscript to the Dean/Principal') !== false ||
                                                                strpos($item['item_text'], 'Step 7 - Submission of the Revised Proposal Manuscript to the VPAA') !== false ||
                                                                strpos($item['item_text'], 'Step 8 - Submission of the Revised Proposal Manuscript to the School President') !== false ||
                                                                // Research 2 specific steps
                                                                strpos($item['item_text'], 'Step 1 - Submission of the Revised Final Manuscript to the Adviser') !== false ||
                                                                strpos($item['item_text'], 'Step 2 - Submission of the Revised Final Manuscript to the Department Research Coordinator') !== false ||
                                                                strpos($item['item_text'], 'Step 3 - Submission of the Revised Final Manuscript to the Panelists') !== false ||
                                                                strpos($item['item_text'], 'Step 4 - Submission of the Revised Final Manuscript to the Dean/Principal') !== false ||
                                                                strpos($item['item_text'], 'Step 5 - Submission of the Revised Final Manuscript to the VPAA') !== false ||
                                                                strpos($item['item_text'], 'Step 6 - Submission of the Revised Final Manuscript to the School President') !== false ||
                                                                strpos($item['item_text'], 'Step 7 - Submission of the Revised Final Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                                strpos($item['item_text'], 'Step 8 - Submission of:') !== false ||
                                                                strpos($item['item_text'], 'Step 9 - Submission of the Approved Final Manuscript to the Research Teacher/ Instructor') !== false
                                                            );
                                                            
                                                            if ($is_sub_item): ?>
                                                                <span class="bullet-point">•</span>
                                                            <?php else: ?>
                                                                <label class="custom-checkbox">
                                                                    <input type="checkbox" 
                                                                           <?php echo $item['is_completed'] ? 'checked' : ''; ?>
                                                                           disabled>
                                                                    <span class="checkmark"></span>
                                                                </label>
                                                            <?php endif; ?>
                                                            <div class="item-content">
                                                                <div class="item-text">
                                                                    <?php echo htmlspecialchars($item['item_text']); ?>
                                                                </div>
                                                                <?php if ($item['completed_at']): ?>
                                                                    <div class="item-date">
                                                                        <i class="fas fa-check-circle"></i>
                                                                        Completed: <?php echo date('M j, Y \\a\\t g:i A', strtotime($item['completed_at'])); ?>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-state">
                                        <i class="fas fa-flask"></i>
                                        <h3>No RESEARCH 1 Items</h3>
                                        <p>RESEARCH 1 checklist items will appear here once assigned.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Research 2 Column -->
                    <?php if (!empty($research2_headers) || $research_type === 'RESEARCH 2'): ?>
                    <div class="research-column research2-column">
                        <div class="research-header research2-header">
                            <h2 class="research-title">
                                <i class="fas fa-microscope"></i>
                                RESEARCH 2
                            </h2>
                            <p class="research-subtitle">Research Implementation & Final Defense</p>
                            <div class="wizard-button-container">
                                <a href="?view=wizard&type=research2" class="btn btn-success wizard-btn">
                                    <i class="fas fa-magic"></i> Research 2 Wizard
                                </a>
                            </div>
                        </div>
                        <div class="research-body">
                            <div class="readonly-notice">
                                <i class="fas fa-info-circle"></i>
                                <span>This checklist is read-only. Contact your administrator to update completion status.</span>
                            </div>
                            
                            <div class="checklist-container">
                                <?php if (!empty($research2_headers)): ?>
                                    <?php foreach ($research2_headers as $header_id => $header_data): ?>
                                        <?php if (!empty($header_data['items'])): ?>
                                            <div class="phase-section">
                                                <div class="phase-header research2-phase">
                                                    <i class="fas fa-list-ul"></i>
                                                    <?php echo htmlspecialchars($header_data['header_title']); ?>
                                                </div>
                                                
                                                <?php foreach ($header_data['items'] as $item): ?>
                                                    <div class="checklist-item <?php echo $item['is_completed'] ? 'completed item-completed' : ''; ?>">
                                                        <div class="checklist-content">
                                                            <?php 
                                                            // Check if this is Phase 2: Pre-Proposal (PREPARATION)
                                                            $is_phase2_preparation = ($header_data['header_title'] === 'Phase 2: Pre-Proposal (PREPARATION)');
                                                            
                                                            $is_sub_item = (
                                                                $is_phase2_preparation || // Force bullet points for Phase 2: Pre-Proposal (PREPARATION)
                                                                strpos($item['item_text'], '• Step') === 0 ||
                                                                strpos($item['item_text'], 'Step') === 0 ||
                                                                preg_match('/^\s*•\s*Step/', $item['item_text']) ||
                                                                strpos($item['item_text'], 'Certificates (Original)') !== false ||
                                                                strpos($item['item_text'], 'Forms (Original)') !== false ||
                                                                strpos($item['item_text'], 'Approved Proposal Manuscript') !== false ||
                                                                strpos($item['item_text'], 'Step 11 - Submission of the Approved Proposal Manuscript to the Research Teacher/ Instructor') !== false ||
                                                                strpos($item['item_text'], 'Step 10 - Submission of:') !== false ||
                                                                strpos($item['item_text'], 'Step 9 - Submission of the Revised Proposal Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                                strpos($item['item_text'], 'Step 1 - Submission of the Revised Proposal Manuscript to the Adviser') !== false ||
                                                                strpos($item['item_text'], 'Step 2 - Submission of the Revised Proposal Manuscript to the Department Research Coordinator') !== false ||
                                                                strpos($item['item_text'], 'Step 3 - Ethics Compliance (Research Ethics Committee)') !== false ||
                                                                strpos($item['item_text'], 'Step 4 - Literature Compliance (Head Library Services)') !== false ||
                                                                strpos($item['item_text'], 'Step 5 - Submission of the Revised Proposal Manuscript to the Panelists') !== false ||
                                                                strpos($item['item_text'], 'Step 6 - Submission of the Revised Proposal Manuscript to the Dean/Principal') !== false ||
                                                                strpos($item['item_text'], 'Step 7 - Submission of the Revised Proposal Manuscript to the VPAA') !== false ||
                                                                strpos($item['item_text'], 'Step 8 - Submission of the Revised Proposal Manuscript to the School President') !== false ||
                                                                // Research 2 specific steps
                                                                strpos($item['item_text'], 'Step 1 - Submission of the Revised Final Manuscript to the Adviser') !== false ||
                                                                strpos($item['item_text'], 'Step 2 - Submission of the Revised Final Manuscript to the Department Research Coordinator') !== false ||
                                                                strpos($item['item_text'], 'Step 3 - Submission of the Revised Final Manuscript to the Panelists') !== false ||
                                                                strpos($item['item_text'], 'Step 4 - Submission of the Revised Final Manuscript to the Dean/Principal') !== false ||
                                                                strpos($item['item_text'], 'Step 5 - Submission of the Revised Final Manuscript to the VPAA') !== false ||
                                                                strpos($item['item_text'], 'Step 6 - Submission of the Revised Final Manuscript to the School President') !== false ||
                                                                strpos($item['item_text'], 'Step 7 - Submission of the Revised Final Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                                strpos($item['item_text'], 'Step 8 - Submission of:') !== false ||
                                                                strpos($item['item_text'], 'Step 9 - Submission of the Approved Final Manuscript to the Research Teacher/ Instructor') !== false
                                                            );
                                                            
                                                            if ($is_sub_item): ?>
                                                                <span class="bullet-point">•</span>
                                                            <?php else: ?>
                                                                <label class="custom-checkbox">
                                                                    <input type="checkbox" 
                                                                           <?php echo $item['is_completed'] ? 'checked' : ''; ?>
                                                                           disabled>
                                                                    <span class="checkmark"></span>
                                                                </label>
                                                            <?php endif; ?>
                                                            <div class="item-content">
                                                                <div class="item-text">
                                                                    <?php echo htmlspecialchars($item['item_text']); ?>
                                                                </div>
                                                                <?php if ($item['completed_at']): ?>
                                                                    <div class="item-date">
                                                                        <i class="fas fa-check-circle"></i>
                                                                        Completed: <?php echo date('M j, Y \\a\\t g:i A', strtotime($item['completed_at'])); ?>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-state">
                                        <i class="fas fa-microscope"></i>
                                        <h3>No RESEARCH 2 Items</h3>
                                        <p>RESEARCH 2 checklist items will appear here once assigned.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <!-- Single Column Layout for Custom/Mixed Checklists -->
                <div class="checklist-card">
                    <div class="card-header">
                        <h2 class="card-title">
                            <i class="fas fa-clipboard-list"></i>
                            Requirements Checklist
                        </h2>
                        <p class="card-subtitle">View your research progress - Only administrators can mark items as complete</p>
                    </div>
                    <div class="card-body">
                        <div class="readonly-notice">
                            <i class="fas fa-info-circle"></i>
                            <span>This checklist is read-only. Contact your administrator to update completion status.</span>
                        </div>
                        
                        <div class="checklist-container">
                            <?php foreach ($headers_with_items as $header_id => $header_data): ?>
                                <?php if (!empty($header_data['items'])): ?>
                                    <div class="header-section" style="margin-bottom: 2rem;">
                                        <h4 style="color: var(--primary-blue); font-weight: 600; margin-bottom: 1rem; padding: 0.75rem; background: linear-gradient(135deg, var(--light-yellow), #fef3c7); border-radius: 10px; border-left: 4px solid var(--accent-yellow);">
                                            <i class="fas fa-list-ul" style="margin-right: 0.5rem;"></i>
                                            <?php echo htmlspecialchars($header_data['header_title']); ?>
                                        </h4>
                                        
                                        <?php foreach ($header_data['items'] as $item): ?>
                                            <div class="checklist-item <?php echo $item['is_completed'] ? 'completed item-completed' : ''; ?>">
                                                <div class="checklist-content">
                                                    <?php 
                                                    // Check if this is Phase 2: Pre-Proposal (PREPARATION)
                                                    $is_phase2_preparation = ($header_data['header_title'] === 'Phase 2: Pre-Proposal (PREPARATION)');
                                                    
                                                    $is_sub_item = (
                                                        $is_phase2_preparation || // Force bullet points for Phase 2: Pre-Proposal (PREPARATION)
                                                        strpos($item['item_text'], '• Step') === 0 ||
                                                        strpos($item['item_text'], 'Step') === 0 ||
                                                        preg_match('/^\s*•\s*Step/', $item['item_text']) ||
                                                        strpos($item['item_text'], 'Certificates (Original)') !== false ||
                                                        strpos($item['item_text'], 'Forms (Original)') !== false ||
                                                        strpos($item['item_text'], 'Approved Proposal Manuscript') !== false ||
                                                        strpos($item['item_text'], 'Step 11 - Submission of the Approved Proposal Manuscript to the Research Teacher/ Instructor') !== false ||
                                                        strpos($item['item_text'], 'Step 10 - Submission of:') !== false ||
                                                        strpos($item['item_text'], 'Step 9 - Submission of the Revised Proposal Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                        strpos($item['item_text'], 'Step 1 - Submission of the Revised Proposal Manuscript to the Adviser') !== false ||
                                                        strpos($item['item_text'], 'Step 2 - Submission of the Revised Proposal Manuscript to the Department Research Coordinator') !== false ||
                                                        strpos($item['item_text'], 'Step 3 - Ethics Compliance (Research Ethics Committee)') !== false ||
                                                        strpos($item['item_text'], 'Step 4 - Literature Compliance (Head Library Services)') !== false ||
                                                        strpos($item['item_text'], 'Step 5 - Submission of the Revised Proposal Manuscript to the Panelists') !== false ||
                                                        strpos($item['item_text'], 'Step 6 - Submission of the Revised Proposal Manuscript to the Dean/Principal') !== false ||
                                                        strpos($item['item_text'], 'Step 7 - Submission of the Revised Proposal Manuscript to the VPAA') !== false ||
                                                        strpos($item['item_text'], 'Step 8 - Submission of the Revised Proposal Manuscript to the School President') !== false ||
                                                        // Research 2 specific steps
                                                        strpos($item['item_text'], 'Step 1 - Submission of the Revised Final Manuscript to the Adviser') !== false ||
                                                        strpos($item['item_text'], 'Step 2 - Submission of the Revised Final Manuscript to the Department Research Coordinator') !== false ||
                                                        strpos($item['item_text'], 'Step 3 - Submission of the Revised Final Manuscript to the Panelists') !== false ||
                                                        strpos($item['item_text'], 'Step 4 - Submission of the Revised Final Manuscript to the Dean/Principal') !== false ||
                                                        strpos($item['item_text'], 'Step 5 - Submission of the Revised Final Manuscript to the VPAA') !== false ||
                                                        strpos($item['item_text'], 'Step 6 - Submission of the Revised Final Manuscript to the School President') !== false ||
                                                        strpos($item['item_text'], 'Step 7 - Submission of the Revised Final Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                        strpos($item['item_text'], 'Step 8 - Submission of:') !== false ||
                                                        strpos($item['item_text'], 'Step 9 - Submission of the Approved Final Manuscript to the Research Teacher/ Instructor') !== false
                                                    );
                                                    
                                                    if ($is_sub_item): ?>
                                                        <span class="bullet-point">•</span>
                                                    <?php else: ?>
                                                        <label class="custom-checkbox">
                                                            <input type="checkbox" 
                                                                   <?php echo $item['is_completed'] ? 'checked' : ''; ?>
                                                                   disabled>
                                                            <span class="checkmark"></span>
                                                        </label>
                                                    <?php endif; ?>
                                                    <div class="item-content">
                                                        <div class="item-text">
                                                            <?php echo htmlspecialchars($item['item_text']); ?>
                                                        </div>
                                                        <?php if ($item['completed_at']): ?>
                                                            <div class="item-date">
                                                                <i class="fas fa-check-circle"></i>
                                                                Completed: <?php echo date('M j, Y \\a\\t g:i A', strtotime($item['completed_at'])); ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <!-- Empty State -->
            <div class="empty-state">
                <i class="fas fa-clipboard-list"></i>
                <h3>No Checklist Items Yet</h3>
                <p>Your research checklist will appear here once it's assigned by the administrator.</p>
                <p>This checklist will help you track your research progress and ensure all requirements are met.</p>
                <small>Please contact your advisor if you believe this is an error.</small>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function navigateToStep(stepIndex) {
            if (stepIndex >= 0 && stepIndex < <?php echo count($organized_phases); ?>) {
                const urlParams = new URLSearchParams(window.location.search);
                urlParams.set('step', stepIndex);
                urlParams.set('view', 'wizard');
                window.location.href = `checklist_wizard.php?${urlParams.toString()}`;
            }
        }
    </script>
</body>
</html>