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

// Get defense schedule details
$defense_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$stmt = $conn->prepare("
    SELECT 
        ds.*,
        rg.group_name,
        rg.research_title,
        d.name as department_name
    FROM defense_schedules ds
    JOIN research_groups rg ON ds.group_id = rg.id
    LEFT JOIN departments d ON rg.department_id = d.id
    WHERE ds.id = ?
");
$stmt->execute([$defense_id]);
$defense = $stmt->fetch(PDO::FETCH_ASSOC);

// Get assigned panelists
$stmt = $conn->prepare("
    SELECT u.id, u.full_name, u.email
    FROM panel_assignments pa
    JOIN users u ON pa.panelist_id = u.id
    WHERE pa.defense_id = ?
");
$stmt->execute([$defense_id]);
$panelists = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get group members
$stmt = $conn->prepare("
    SELECT u.full_name, u.email, gm.role
    FROM group_members gm
    JOIN users u ON gm.user_id = u.id
    WHERE gm.group_id = ?
");
$stmt->execute([$defense['group_id']]);
$group_members = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defense Schedule Details - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #0056b3;
            --secondary-blue: #007bff;
            --light-blue: #e3f2fd;
            --yellow: #ffc107;
            --light-yellow:rgb(255, 255, 255);
            --white: #ffffff;
            --text-dark: #2c3e50;
            --text-light: #6c757d;
            --border-gray: #dee2e6;
            --shadow: rgba(0, 86, 179, 0.1);
            --hover-blue: #004494;
            --success: #28a745;
            --warning: #ffc107;
            --danger: #dc3545;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--white) 50%, var(--light-yellow) 100%);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
            animation: pageLoad 0.8s ease-out;
        }

        @keyframes pageLoad {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .main-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1rem;
            animation: slideInUp 0.6s ease-out 0.2s both;
        }

        @keyframes slideInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .defense-card {
            background: var(--white);
            border: 2px solid var(--primary-blue);
            border-radius: 20px;
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: 
                0 10px 30px var(--shadow),
                0 1px 8px rgba(0, 0, 0, 0.1);
            position: relative;
            overflow: hidden;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            animation: cardSlideIn 0.8s ease-out 0.4s both;
        }

        @keyframes cardSlideIn {
            from {
                opacity: 0;
                transform: translateY(40px) scale(0.95);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .defense-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--yellow));
            animation: shimmer 2s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.7; }
        }

        .defense-card:hover {
            transform: translateY(-5px);
            box-shadow: 
                0 20px 40px var(--shadow),
                0 5px 15px rgba(0, 0, 0, 0.15);
        }

        .defense-header {
            border-bottom: 3px solid var(--yellow);
            padding-bottom: 1.5rem;
            margin-bottom: 2rem;
            position: relative;
            animation: headerSlide 0.6s ease-out 0.6s both;
        }

        @keyframes headerSlide {
            from {
                opacity: 0;
                transform: translateX(-30px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .defense-title {
            color: var(--primary-blue);
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .defense-subtitle {
            color: var(--text-light);
            font-size: 1.3rem;
            font-weight: 400;
            margin-bottom: 1rem;
        }

        .info-section {
            background: linear-gradient(135deg, var(--light-blue), var(--white));
            border: 1px solid var(--border-gray);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
            animation: sectionFadeIn 0.6s ease-out calc(0.8s + var(--delay, 0s)) both;
        }

        @keyframes sectionFadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .info-section:nth-child(2) { --delay: 0.1s; }
        .info-section:nth-child(3) { --delay: 0.2s; }
        .info-section:nth-child(4) { --delay: 0.3s; }

        .info-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(180deg, var(--primary-blue), var(--yellow));
            transition: width 0.3s ease;
        }

        .info-section:hover::before {
            width: 8px;
        }

        .info-section:hover {
            transform: translateX(5px);
            box-shadow: 0 8px 25px var(--shadow);
        }

        .info-title {
            color: var(--primary-blue);
            font-size: 1.4rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.8rem;
        }

        .info-title i {
            color: var(--yellow);
            font-size: 1.2rem;
            animation: iconPulse 2s ease-in-out infinite;
        }

        @keyframes iconPulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }

        .info-item {
            display: flex;
            align-items: center;
            margin-bottom: 1rem;
            padding: 0.8rem;
            border-radius: 10px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .info-item::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 193, 7, 0.1), transparent);
            transition: left 0.5s ease;
        }

        .info-item:hover {
            background: var(--light-yellow);
            transform: translateX(10px);
            box-shadow: 0 4px 15px rgb(249, 248, 245);
        }

        .info-item:hover::before {
            left: 100%;
        }

        .info-label {
            color: var(--primary-blue);
            font-weight: 600;
            min-width: 150px;
            position: relative;
        }

        .info-value {
            color: var(--text-dark);
            font-weight: 500;
        }

        .member-card {
            background: var(--white);
            border: 1px solid var(--border-gray);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            animation: memberSlideIn 0.5s ease-out calc(0.2s * var(--index, 0)) both;
        }

        @keyframes memberSlideIn {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .member-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: var(--yellow);
            transform: scaleY(0);
            transition: transform 0.3s ease;
        }

        .member-card:hover {
            transform: translateY(-3px) translateX(8px);
            box-shadow: 0 8px 25px var(--shadow);
            border-color: var(--primary-blue);
        }

        .member-card:hover::before {
            transform: scaleY(1);
        }

        .member-card h5 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .member-card p {
            color: var(--text-light);
            margin-bottom: 0.3rem;
        }

        .member-card i {
            color: var(--yellow);
            margin-right: 0.5rem;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2.5rem;
            animation: buttonsSlideUp 0.6s ease-out 1.2s both;
        }

        @keyframes buttonsSlideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .btn-custom {
            padding: 1rem 2rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 1rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: none;
            cursor: pointer;
        }

        .btn-custom::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-custom:hover::before {
            left: 100%;
        }

        .btn-edit {
            background: linear-gradient(135deg, var(--primary-blue), var(--hover-blue));
            color: var(--white);
            box-shadow: 0 4px 15px rgba(0, 86, 179, 0.3);
        }

        .btn-edit:hover {
            background: linear-gradient(135deg, var(--hover-blue), var(--primary-blue));
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 86, 179, 0.4);
            color: var(--white);
        }

        .btn-back {
            background: transparent;
            border: 2px solid var(--primary-blue);
            color: var(--primary-blue);
        }

        .btn-back:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 86, 179, 0.3);
        }

        .btn-approve {
            background: linear-gradient(135deg, var(--success), #1e7e34);
            color: var(--white);
            box-shadow: 0 4px 15px rgba(40, 167, 69, 0.3);
        }

        .btn-approve:hover {
            background: linear-gradient(135deg, #1e7e34, var(--success));
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(40, 167, 69, 0.4);
            color: var(--white);
        }

        .status-badge {
            padding: 0.6rem 1.2rem;
            border-radius: 25px;
            font-size: 0.9rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            animation: badgePulse 2s ease-in-out infinite;
        }

        @keyframes badgePulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        .status-pending {
            background: linear-gradient(135deg, var(--light-yellow), #fff3cd);
            color: #856404;
            border: 2px solid var(--yellow);
        }

        .status-approved {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            color: #155724;
            border: 2px solid var(--success);
        }

        /* Loading Animation */
        .loading {
            position: relative;
        }

        .loading::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.4), transparent);
            animation: loading 1.5s infinite;
        }

        @keyframes loading {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--light-blue);
        }

        ::-webkit-scrollbar-thumb {
            background: linear-gradient(180deg, var(--primary-blue), var(--yellow));
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: linear-gradient(180deg, var(--hover-blue), var(--yellow));
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .main-container {
                margin: 1rem;
                padding: 0 0.5rem;
            }

            .defense-card {
                padding: 1.5rem;
            }

            .defense-title {
                font-size: 1.8rem;
            }

            .defense-subtitle {
                font-size: 1.1rem;
            }

            .info-section {
                padding: 1.5rem;
            }

            .info-item {
                flex-direction: column;
                align-items: flex-start;
                padding: 1rem;
            }

            .info-label {
                min-width: auto;
                margin-bottom: 0.5rem;
                font-size: 0.9rem;
            }

            .info-value {
                font-size: 0.95rem;
            }

            .action-buttons {
                flex-direction: column;
            }

            .btn-custom {
                width: 100%;
                padding: 1rem;
            }

            .member-card {
                padding: 1rem;
            }
        }

        @media (max-width: 480px) {
            .defense-title {
                font-size: 1.5rem;
            }

            .info-title {
                font-size: 1.2rem;
            }

            .btn-custom {
                font-size: 0.9rem;
                padding: 0.8rem;
            }
        }

        /* Accessibility Improvements */
        .btn-custom:focus,
        .info-item:focus {
            outline: 3px solid var(--yellow);
            outline-offset: 2px;
        }

        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }

        /* Enhanced Modal Styling */
        .modal-content {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
            overflow: hidden;
        }

        .modal-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--hover-blue));
            color: var(--white);
            border-bottom: none;
            padding: 1.5rem 2rem;
        }

        .modal-title {
            font-weight: 600;
            font-size: 1.3rem;
        }

        .btn-close {
            filter: invert(1);
            opacity: 0.8;
        }

        .btn-close:hover {
            opacity: 1;
        }

        .modal-body {
            padding: 2rem;
            background: var(--white);
        }

        .modal-footer {
            background: var(--light-blue);
            border-top: 1px solid var(--border-gray);
            padding: 1.5rem 2rem;
        }

        .form-label {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .form-control, .form-select {
            border: 2px solid var(--border-gray);
            border-radius: 8px;
            padding: 0.75rem 1rem;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 86, 179, 0.25);
        }

        .panel-selection {
            max-height: 200px;
            overflow-y: auto;
            border: 1px solid var(--border-gray);
            border-radius: 8px;
            padding: 1rem;
            background: var(--light-blue);
        }

        .form-check {
            margin-bottom: 0.75rem;
            padding: 0.5rem;
            border-radius: 6px;
            transition: background-color 0.2s ease;
        }

        .form-check:hover {
            background: rgba(255, 193, 7, 0.1);
        }

        .form-check-input:checked {
            background-color: var(--primary-blue);
            border-color: var(--primary-blue);
        }

        .form-check-label {
            color: var(--text-dark);
            font-weight: 500;
            cursor: pointer;
        }

        /* Loading state for form */
        .form-loading {
            position: relative;
            pointer-events: none;
        }

        .form-loading::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.8);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10;
        }

        /* Print Styles */
        @media print {
            body {
                background: white;
                color: black;
            }

            .defense-card {
                box-shadow: none;
                border: 1px solid #000;
            }

            .action-buttons {
                display: none;
            }
        }
    </style>
</head>
<body>
    <div class="main-container">
        <div class="defense-card">
            <div class="defense-header">
                <h1 class="defense-title"><?php echo htmlspecialchars($defense['group_name']); ?></h1>
                <p class="defense-subtitle"><?php echo htmlspecialchars($defense['research_title']); ?></p>
                <span class="status-badge <?php echo $defense['status'] === 'pending' ? 'status-pending' : 'status-approved'; ?>">
                    <?php echo ucfirst($defense['status']); ?>
                </span>
            </div>

            <div class="info-section">
                <h2 class="info-title">
                    <i class="fas fa-info-circle"></i> Defense Details
                </h2>
                <div class="info-item">
                    <span class="info-label">Defense Type:</span>
                    <span class="info-value"><?php echo ucfirst($defense['defense_type']); ?> Defense</span>
                </div>
                <div class="info-item">
                    <span class="info-label">Department:</span>
                    <span class="info-value"><?php echo htmlspecialchars($defense['department_name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Date:</span>
                    <span class="info-value"><?php echo date('F j, Y', strtotime($defense['defense_date'])); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Time:</span>
                    <span class="info-value"><?php echo date('g:i A', strtotime($defense['defense_time'])); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Venue:</span>
                    <span class="info-value"><?php echo htmlspecialchars($defense['venue']); ?></span>
                </div>
            </div>

            <div class="info-section">
                <h2 class="info-title">
                    <i class="fas fa-users"></i> Panel Members
                </h2>
                <?php foreach ($panelists as $index => $panelist): ?>
                    <div class="member-card" style="--index: <?php echo $index; ?>">
                        <h5><?php echo htmlspecialchars($panelist['full_name']); ?></h5>
                        <p class="mb-0">
                            <i class="fas fa-envelope"></i>
                            <?php echo htmlspecialchars($panelist['email']); ?>
                        </p>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="info-section">
                <h2 class="info-title">
                    <i class="fas fa-user-graduate"></i> Research Group Members
                </h2>
                <?php foreach ($group_members as $index => $member): ?>
                    <div class="member-card" style="--index: <?php echo $index; ?>">
                        <h5><?php echo htmlspecialchars($member['full_name']); ?></h5>
                        <p class="mb-0">
                            <i class="fas fa-user"></i>
                            <?php echo ucfirst($member['role']); ?>
                        </p>
                        <p class="mb-0">
                            <i class="fas fa-envelope"></i>
                            <?php echo htmlspecialchars($member['email']); ?>
                        </p>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="action-buttons">
                <a href="scheduling.php" class="btn btn-custom btn-back">
                    <i class="fas fa-arrow-left me-2"></i> Back to Schedule
                </a>
                <button class="btn btn-custom btn-edit" data-bs-toggle="modal" data-bs-target="#editDefenseModal">
                    <i class="fas fa-edit me-2"></i> Edit Schedule
                </button>
                <?php if ($defense['status'] === 'pending'): ?>
                    <a href="approve_defense.php?defense_id=<?php echo $defense_id; ?>" class="btn btn-custom btn-approve">
                        <i class="fas fa-check me-2"></i> Approve Defense
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Edit Defense Modal -->
    <div class="modal fade" id="editDefenseModal" tabindex="-1" aria-labelledby="editDefenseModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editDefenseModalLabel">
                        <i class="fas fa-edit me-2"></i>Edit Defense Schedule
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editDefenseForm">
                    <div class="modal-body">
                        <input type="hidden" id="defense_id" value="<?php echo $defense_id; ?>">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="defense_date" class="form-label">Defense Date</label>
                                <input type="date" class="form-control" id="defense_date" 
                                       value="<?php echo $defense['defense_date']; ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="defense_time" class="form-label">Defense Time</label>
                                <input type="time" class="form-control" id="defense_time" 
                                       value="<?php echo $defense['defense_time']; ?>" required>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="venue" class="form-label">Venue</label>
                            <input type="text" class="form-control" id="venue" 
                                   value="<?php echo htmlspecialchars($defense['venue']); ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="defense_type" class="form-label">Defense Type</label>
                            <select class="form-control" id="defense_type" required>
                                <option value="proposal" <?php echo $defense['defense_type'] === 'proposal' ? 'selected' : ''; ?>>Proposal Defense</option>
                                <option value="final" <?php echo $defense['defense_type'] === 'final' ? 'selected' : ''; ?>>Final Defense</option>
                                <option value="title_hearing" <?php echo $defense['defense_type'] === 'title_hearing' ? 'selected' : ''; ?>>Title Hearing</option>
                            </select>
                        </div>
                        
                       
                        
                        <div class="mb-3">
                            <label class="form-label">Panel Members</label>
                            <div class="panel-selection">
                                <?php 
                                // Get all available panelists
                                $stmt = $conn->prepare("SELECT id, full_name FROM users WHERE role = 'panelist'");
                                $stmt->execute();
                                $all_panelists = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                
                                // Get currently assigned panelist IDs
                                $assigned_ids = array_column($panelists, 'id');
                                
                                foreach ($all_panelists as $panelist): 
                                ?>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" 
                                               name="panelists[]" value="<?php echo $panelist['id']; ?>"
                                               id="panelist_<?php echo $panelist['id']; ?>"
                                               <?php echo in_array($panelist['id'], $assigned_ids) ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="panelist_<?php echo $panelist['id']; ?>">
                                            <?php echo htmlspecialchars($panelist['full_name']); ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times me-2"></i>Cancel
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Update Schedule
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enhanced notification system
        function showNotification(message, type = 'info') {
            // Remove existing notifications
            const existingNotifications = document.querySelectorAll('.custom-notification');
            existingNotifications.forEach(notification => notification.remove());
            
            const notification = document.createElement('div');
            notification.className = `custom-notification alert alert-${type === 'success' ? 'success' : 'danger'} alert-dismissible fade show`;
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 9999;
                min-width: 300px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                border-radius: 8px;
                animation: slideInRight 0.3s ease-out;
            `;
            
            notification.innerHTML = `
                <div class="d-flex align-items-center">
                    <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
                    <span>${message}</span>
                    <button type="button" class="btn-close ms-auto" onclick="this.parentElement.parentElement.remove()"></button>
                </div>
            `;
            
            document.body.appendChild(notification);
            
            // Auto-remove after 5 seconds
            setTimeout(() => {
                if (notification.parentElement) {
                    notification.remove();
                }
            }, 5000);
        }

        // Enhanced edit defense form submission with better validation
        document.getElementById('editDefenseForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            // Client-side validation
            const defenseDate = document.getElementById('defense_date').value;
            const defenseTime = document.getElementById('defense_time').value;
            const venue = document.getElementById('venue').value.trim();
            const defenseType = document.getElementById('defense_type').value;
            const notesField = document.getElementById('notes');
            
            // Validate required fields
            if (!defenseDate || !defenseTime || !venue || !defenseType) {
                showNotification('Please fill in all required fields.', 'error');
                return;
            }
            
            // Validate date is not in the past (date-only comparison)
            const selectedDate = new Date(defenseDate + 'T' + defenseTime);
            const now = new Date();
            const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
            const selectedDateOnly = new Date(selectedDate.getFullYear(), selectedDate.getMonth(), selectedDate.getDate());

            if (selectedDateOnly < today) {
                showNotification('Defense date cannot be in the past.', 'error');
                return;
            } else if (selectedDateOnly.getTime() === today.getTime() && selectedDate < now) {
                showNotification('Defense time cannot be in the past for today\'s date.', 'error');
                return;
            }
            
            // Validate at least one panelist is selected
            const selectedPanelists = document.querySelectorAll('input[name="panelists[]"]:checked');
            if (selectedPanelists.length === 0) {
                showNotification('Please select at least one panel member.', 'error');
                return;
            }
            
            const formData = new FormData();
            formData.append('id', document.getElementById('defense_id').value);
            formData.append('group_id', <?php echo $defense['group_id']; ?>);
            formData.append('defense_type', defenseType);
            formData.append('defense_date', defenseDate);
            formData.append('defense_time', defenseTime);
            formData.append('venue', venue);
            formData.append('notes', notesField ? notesField.value.trim() : '');
            
            // Add selected panelists
            selectedPanelists.forEach(checkbox => {
                formData.append('panelists[]', checkbox.value);
            });
            
            // Show loading state
            const submitBtn = this.querySelector('button[type="submit"]');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Updating...';
            submitBtn.disabled = true;
            
            // Disable form inputs during submission
            const formInputs = this.querySelectorAll('input, select, textarea, button');
            formInputs.forEach(input => input.disabled = true);
            
            fetch('update_defense.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    // Show success message with better styling
                    showNotification('Defense schedule updated successfully!', 'success');
                    // Close modal and reload page after a short delay
                    setTimeout(() => {
                        const modal = bootstrap.Modal.getInstance(document.getElementById('editDefenseModal'));
                        if (modal) {
                            modal.hide();
                        }
                        window.location.reload();
                    }, 1500);
                } else {
                    showNotification('Error: ' + (data.message || 'Unknown error occurred'), 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('Network error occurred. Please check your connection and try again.', 'error');
            })
            .finally(() => {
                // Restore button and form state
                submitBtn.innerHTML = originalText;
                formInputs.forEach(input => input.disabled = false);
            });
        });

        // Add staggered animation to member cards
        document.addEventListener('DOMContentLoaded', function() {
            const memberCards = document.querySelectorAll('.member-card');
            memberCards.forEach((card, index) => {
                card.style.setProperty('--index', index);
            });

            // Add intersection observer for scroll animations
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.animationPlayState = 'running';
                    }
                });
            }, {
                threshold: 0.1
            });

            document.querySelectorAll('.info-section, .member-card').forEach(el => {
                observer.observe(el);
            });
        });

        // Add smooth scrolling for better UX
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Add loading animation to buttons
        document.querySelectorAll('.btn-custom').forEach(btn => {
            btn.addEventListener('click', function() {
                if (!this.classList.contains('btn-back')) {
                    this.classList.add('loading');
                }
            });
        });

        // Performance optimization: Debounce resize events
        let resizeTimeout;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimeout);
            resizeTimeout = setTimeout(function() {
                // Handle responsive adjustments if needed
            }, 250);
        });

        // Add CSS for notification animation
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideInRight {
                from {
                    transform: translateX(100%);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
            
            .custom-notification {
                animation: slideInRight 0.3s ease-out;
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>