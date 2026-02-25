<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Students cannot modify checklist - removed all POST handling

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

// Determine if this is a RESEARCH 1 or RESEARCH 2 template based on headers
$research_type = null;
$research1_phases = ['Phase 1: Title Hearing', 'Phase 2: Pre-Proposal', 'Phase 3: Proposal Defense', 'Phase 4: Post-Proposal'];
$research2_phases = ['Phase 1: Conduct of Research Proper / System Development', 'Phase 2: Pre-Oral Defense (PREPARATION)', 'Phase 3: Final Oral Defense', 'Phase 4: Post-Oral'];

if (!empty($headers_with_items)) {
    $header_titles = array_column($headers_with_items, 'header_title');
    
    $research1_match = 0;
    $research2_match = 0;
    
    foreach ($header_titles as $title) {
        if (in_array($title, $research1_phases)) $research1_match++;
        if (in_array($title, $research2_phases)) $research2_match++;
    }
    
    if ($research1_match >= $research2_match && $research1_match > 0) {
        $research_type = 'RESEARCH 1';
    } elseif ($research2_match > 0) {
        $research_type = 'RESEARCH 2';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Checklist - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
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

        .progress-bar::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            animation: shimmer 2s infinite;
        }

        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }

        /* Group Info */
        .group-info {
            background: linear-gradient(135deg, var(--light-yellow), #fef3c7);
            border: 1px solid var(--accent-yellow);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .group-info-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.75rem;
        }

        .group-info-item:last-child {
            margin-bottom: 0;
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

        .research-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            background: var(--accent-yellow);
            border-radius: 50%;
            transform: translate(30px, -30px);
            opacity: 0.1;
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

        /* Bullet Point Style */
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

        /* Single Column Fallback */
        .checklist-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            overflow: hidden;
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--pure-white);
            padding: 1.5rem 2rem;
            border: none;
            position: relative;
            overflow: hidden;
        }

        .card-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100px;
            height: 100px;
            background: var(--accent-yellow);
            border-radius: 50%;
            transform: translate(30px, -30px);
            opacity: 0.1;
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            position: relative;
            z-index: 1;
        }

        .card-title i {
            color: var(--accent-yellow);
        }

        .card-subtitle {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.9rem;
            margin-top: 0.5rem;
            position: relative;
            z-index: 1;
        }

        .card-body {
            padding: 2rem;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            background: var(--pure-white);
            border-radius: 20px;
            box-shadow: 0 10px 25px -3px rgba(0, 0, 0, 0.1);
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

        .empty-state small {
            color: var(--medium-gray);
            font-style: italic;
        }

        /* Read-only notice */
        .readonly-notice {
            background: linear-gradient(135deg, #e0f2fe, #b3e5fc);
            border: 1px solid #29b6f6;
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: #0277bd;
            font-weight: 500;
        }

        .readonly-notice i {
            color: #0288d1;
            font-size: 1.1rem;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .research-columns {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }
        }

        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }

            .page-title {
                font-size: 2rem;
                flex-direction: column;
                gap: 0.5rem;
            }

            .progress-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .progress-stats {
                align-self: stretch;
                justify-content: space-between;
            }

            .research-body, .card-body {
                padding: 1.5rem;
            }

            .checklist-item {
                padding: 1rem;
            }

            .group-info-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.25rem;
            }
        }

        /* Animation */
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

        .research-column, .checklist-card, .progress-section, .group-info {
            animation: fadeInUp 0.6s ease-out;
        }

        .checklist-item {
            animation: fadeInUp 0.4s ease-out;
        }

        .checklist-item:nth-child(1) { animation-delay: 0.1s; }
        .checklist-item:nth-child(2) { animation-delay: 0.2s; }
        .checklist-item:nth-child(3) { animation-delay: 0.3s; }
        .checklist-item:nth-child(4) { animation-delay: 0.4s; }
        .checklist-item:nth-child(5) { animation-delay: 0.5s; }
    </style>
</head>
<body>
    <div class="main-container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-tasks"></i>
                Research Checklist
            </h1>
            <p class="page-subtitle">Track your research progress and requirements</p>
        </div>

        <?php if ($total_items > 0): ?>
        <div class="progress-section">
            <div class="progress-header">
                <div class="progress-title">
                    <i class="fas fa-chart-line"></i>
                    Progress Overview
                </div>
                <div class="progress-stats">
                    <span><strong><?php echo $completed_count; ?></strong> of <strong><?php echo $total_items; ?></strong> completed</span>
                    <span class="badge" style="background: linear-gradient(135deg, var(--primary-blue), var(--accent-yellow)); color: white; padding: 0.5rem 1rem; border-radius: 50px;">
                        <?php echo $progress_percentage; ?>%
                    </span>
                </div>
            </div>
            <div class="progress-bar-container">
                <div class="progress-bar" style="width: <?php echo $progress_percentage; ?>%;"></div>
            </div>
        </div>
        <?php endif; ?>

        <div class="group-info">
            <div class="group-info-item">
                <i class="fas fa-users"></i>
                <span class="group-info-label">Group:</span>
                <span class="group-info-value"><?php echo htmlspecialchars($group_name); ?></span>
            </div>
            <?php if ($research_title): ?>
            <div class="group-info-item">
                <i class="fas fa-book"></i>
                <span class="group-info-label">Research:</span>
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

        <?php if (!empty($headers_with_items)): ?>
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
                                                            // Check if this is a sub-item (step) that should have bullet points
                                                            $is_sub_item = (
                                                                strpos($item['item_text'], '• Step') === 0 ||
                                                                strpos($item['item_text'], 'Step') === 0 ||
                                                                preg_match('/^\s*•\s*Step/', $item['item_text']) ||
                                                                // Add specific RENID Form 10 items
                                                                strpos($item['item_text'], 'Certificates (Original)') !== false ||
                                                                strpos($item['item_text'], 'Forms (Original)') !== false ||
                                                                strpos($item['item_text'], 'Approved Proposal Manuscript') !== false ||
                                                                strpos($item['item_text'], 'Step 11 - Submission of the Approved Proposal Manuscript to the Research Teacher/ Instructor') !== false
                                                            );
                                                            
                                                            if ($is_sub_item): ?>
                                                                <!-- Bullet point for sub-items/steps -->
                                                                <span class="bullet-point">•</span>
                                                            <?php else: ?>
                                                                <!-- Checkbox for main items -->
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
                                                            // Check if this is a sub-item (step) that should have bullet points
                                                            $is_sub_item = (
                                                                strpos($item['item_text'], '• Step') === 0 ||
                                                                strpos($item['item_text'], 'Step') === 0 ||
                                                                preg_match('/^\s*•\s*Step/', $item['item_text']) ||
                                                                // Add specific RENID Form 10 items
                                                                strpos($item['item_text'], 'Certificates (Original)') !== false ||
                                                                strpos($item['item_text'], 'Forms (Original)') !== false ||
                                                                strpos($item['item_text'], 'Approved Proposal Manuscript') !== false ||
                                                                strpos($item['item_text'], 'Step 11 - Submission of the Approved Proposal Manuscript to the Research Teacher/ Instructor') !== false
                                                            );
                                                            
                                                            if ($is_sub_item): ?>
                                                                <!-- Bullet point for sub-items/steps -->
                                                                <span class="bullet-point">•</span>
                                                            <?php else: ?>
                                                                <!-- Checkbox for main items -->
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
                                                    // Check if this is a sub-item (step) that should have bullet points
                                                    $is_sub_item = (
                                                        strpos($item['item_text'], '• Step') === 0 ||
                                                        strpos($item['item_text'], 'Step') === 0 ||
                                                        preg_match('/^\s*•\s*Step/', $item['item_text']) ||
                                                        // Add specific RENID Form 10 items
                                                        strpos($item['item_text'], 'Certificates (Original)') !== false ||
                                                        strpos($item['item_text'], 'Forms (Original)') !== false ||
                                                        strpos($item['item_text'], 'Approved Proposal Manuscript') !== false ||
                                                        strpos($item['item_text'], 'Step 11 - Submission of the Approved Proposal Manuscript to the Research Teacher/ Instructor') !== false
                                                    );
                                                    
                                                    if ($is_sub_item): ?>
                                                        <!-- Bullet point for sub-items/steps -->
                                                        <span class="bullet-point">•</span>
                                                    <?php else: ?>
                                                        <!-- Checkbox for main items -->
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
</body>
</html>