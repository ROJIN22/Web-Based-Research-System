<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

$minutes_id = $_GET['id'] ?? null;
if (!$minutes_id) {
    header("Location: defense_minutes.php");
    exit;
}

// First, let's check if the required columns exist and add them if they don't
try {
    $stmt = $conn->query("SHOW COLUMNS FROM minutes LIKE 'approved_at'");
    if ($stmt->rowCount() == 0) {
        $conn->exec("ALTER TABLE minutes 
                     ADD COLUMN approved_at TIMESTAMP NULL,
                     ADD COLUMN approved_by INT NULL,
                     ADD COLUMN rejection_reason TEXT NULL");
    }
    
    $stmt = $conn->query("SHOW COLUMNS FROM minutes LIKE 'created_at'");
    if ($stmt->rowCount() == 0) {
        $conn->exec("ALTER TABLE minutes ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        $conn->exec("UPDATE minutes SET created_at = CURRENT_TIMESTAMP WHERE created_at IS NULL");
    }
} catch (PDOException $e) {
    error_log("Error adding columns to minutes table: " . $e->getMessage());
}

// Get detailed minutes information
try {
    $stmt = $conn->prepare("
        SELECT m.id, m.defense_id, m.panelist_id, m.start_time, m.end_time, m.venue,
               m.notes, m.recommendations, m.status,
               COALESCE(m.created_at, NOW()) as created_at,
               m.approved_at, m.rejection_reason,
               ds.defense_date, ds.defense_type, ds.defense_result,
               rg.group_name, rg.research_title, rg.id as group_id,
               CONCAT(p.first_name, ' ', p.last_name) as panelist_name,
               p.email as panelist_email,
               CONCAT(a.first_name, ' ', a.last_name) as approved_by_name
        FROM minutes m
        INNER JOIN defense_schedules ds ON m.defense_id = ds.id
        INNER JOIN research_groups rg ON ds.group_id = rg.id
        INNER JOIN users p ON m.panelist_id = p.id
        LEFT JOIN users a ON m.approved_by = a.id
        WHERE m.id = ?
    ");
    $stmt->execute([$minutes_id]);
    $minute = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Fallback query if new columns don't exist yet
    $stmt = $conn->prepare("
        SELECT m.id, m.defense_id, m.panelist_id, m.start_time, m.end_time, m.venue,
               m.notes, m.recommendations, m.status,
               NOW() as created_at,
               NULL as approved_at, NULL as rejection_reason,
               ds.defense_date, ds.defense_type, ds.defense_result,
               rg.group_name, rg.research_title, rg.id as group_id,
               CONCAT(p.first_name, ' ', p.last_name) as panelist_name,
               p.email as panelist_email,
               NULL as approved_by_name
        FROM minutes m
        INNER JOIN defense_schedules ds ON m.defense_id = ds.id
        INNER JOIN research_groups rg ON ds.group_id = rg.id
        INNER JOIN users p ON m.panelist_id = p.id
        WHERE m.id = ?
    ");
    $stmt->execute([$minutes_id]);
    $minute = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$minute) {
    header("Location: defense_minutes.php");
    exit;
}

// Get group members
$stmt = $conn->prepare("
    SELECT CONCAT(u.first_name, ' ', u.last_name) as name, u.email, u.role
    FROM group_members gm
    INNER JOIN users u ON gm.user_id = u.id
    WHERE gm.group_id = ?
    ORDER BY u.role, u.last_name
");
$stmt->execute([$minute['group_id']]);
$group_members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get other panel members for this defense
$stmt = $conn->prepare("
    SELECT CONCAT(u.first_name, ' ', u.last_name) as name, u.email
    FROM panel_assignments pa
    INNER JOIN users u ON pa.panelist_id = u.id
    WHERE pa.defense_id = ? AND pa.panelist_id != ?
");
$stmt->execute([$minute['defense_id'], $minute['panelist_id']]);
$other_panelists = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defense Minutes Details - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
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
            --blue-gradient: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            --yellow-gradient: linear-gradient(135deg, var(--primary-yellow) 0%, var(--secondary-yellow) 100%);
            --bg-gradient: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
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
        }

        .main-container {
            padding: 2rem 1rem;
            max-width: 1200px;
            margin: 0 auto;
        }

        .back-button {
            background: var(--white);
            color: var(--primary-blue);
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            margin-bottom: 2rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-md);
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .back-button i {
            margin-right: 8px;
        }

        .minutes-header {
            background: var(--blue-gradient);
            border-radius: 20px;
            padding: 3rem;
            margin-bottom: 2rem;
            color: var(--white);
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-xl);
        }

        .minutes-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: var(--yellow-gradient);
            border-radius: 50%;
            opacity: 0.1;
            transform: translate(50%, -50%);
        }

        .header-content {
            position: relative;
            z-index: 1;
        }

        .header-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }

        .header-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 2rem;
            margin-top: 1.5rem;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1.1rem;
        }

        .meta-item i {
            color: var(--primary-yellow);
        }

        .status-badge {
            position: absolute;
            top: 2rem;
            right: 2rem;
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            font-size: 0.875rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            z-index: 2;
        }

        .status-badge.draft {
            background: var(--warning-color);
            color: var(--white);
        }

        .status-badge.approved {
            background: var(--success-color);
            color: var(--white);
        }

        .status-badge.rejected {
            background: var(--danger-color);
            color: var(--white);
        }

        .content-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .content-card {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--gray-200);
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--gray-900);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .card-title i {
            color: var(--primary-blue);
        }

        .content-section {
            margin-bottom: 2rem;
        }

        .section-title {
            font-weight: 600;
            color: var(--gray-700);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1.1rem;
        }

        .section-title i {
            color: var(--primary-blue);
        }

        .section-content {
            color: var(--gray-600);
            line-height: 1.7;
            padding: 1.5rem;
            background: var(--gray-50);
            border-radius: 12px;
            border-left: 4px solid var(--primary-blue);
        }

        .info-list {
            list-style: none;
            padding: 0;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
            border-bottom: 1px solid var(--gray-200);
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: 600;
            color: var(--gray-700);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-value {
            color: var(--gray-600);
            text-align: right;
        }

        .members-list {
            list-style: none;
            padding: 0;
        }

        .member-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem;
            background: var(--gray-50);
            border-radius: 8px;
            margin-bottom: 0.5rem;
        }

        .member-info {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .member-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--blue-gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 600;
        }

        .member-details h6 {
            margin: 0;
            color: var(--gray-900);
            font-weight: 600;
        }

        .member-details p {
            margin: 0;
            color: var(--gray-600);
            font-size: 0.875rem;
        }

        .role-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .role-badge.student {
            background: var(--light-blue);
            color: var(--primary-blue);
        }

        .role-badge.advisor {
            background: var(--light-yellow);
            color: var(--warning-color);
        }

        .role-badge.panelist {
            background: #d1fae5;
            color: var(--success-color);
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }

        .btn-action {
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            border: none;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .btn-primary {
            background: var(--primary-blue);
            color: var(--white);
        }

        .btn-primary:hover {
            background: var(--secondary-blue);
            color: var(--white);
            transform: translateY(-2px);
        }

        .btn-success {
            background: var(--success-color);
            color: var(--white);
        }

        .btn-success:hover {
            background: #059669;
            color: var(--white);
            transform: translateY(-2px);
        }

        .btn-danger {
            background: var(--danger-color);
            color: var(--white);
        }

        .btn-danger:hover {
            background: #dc2626;
            color: var(--white);
            transform: translateY(-2px);
        }

        .print-button {
            background: var(--gray-600);
            color: var(--white);
        }

        .print-button:hover {
            background: var(--gray-700);
            color: var(--white);
            transform: translateY(-2px);
        }

        .full-width-card {
            grid-column: 1 / -1;
        }

        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }

            .minutes-header {
                padding: 2rem;
            }

            .header-title {
                font-size: 2rem;
            }

            .header-meta {
                flex-direction: column;
                gap: 1rem;
            }

            .content-grid {
                grid-template-columns: 1fr;
                gap: 1rem;
            }

            .status-badge {
                position: static;
                margin-top: 1rem;
                align-self: flex-start;
            }

            .action-buttons {
                flex-direction: column;
            }

            .btn-action {
                justify-content: center;
            }
        }

        @media print {
            .back-button,
            .action-buttons,
            .status-badge {
                display: none !important;
            }

            .minutes-header {
                background: var(--gray-100) !important;
                color: var(--gray-900) !important;
            }

            .content-card {
                box-shadow: none !important;
                border: 1px solid var(--gray-300) !important;
            }
        }
    </style>
</head>
<body>
    <div class="main-container">
        <!-- Back Button -->
        <a href="defense_minutes.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Minutes List
        </a>

        <!-- Minutes Header -->
        <div class="minutes-header">
            <div class="status-badge <?php echo $minute['status']; ?>">
                <?php echo ucfirst($minute['status']); ?>
            </div>
            <div class="header-content">
                <h1 class="header-title">
                    <i class="fas fa-file-alt"></i>
                    Defense Minutes
                </h1>
                <h3><?php echo htmlspecialchars($minute['group_name']); ?></h3>
                <div class="header-meta">
                    <div class="meta-item">
                        <i class="fas fa-user"></i>
                        Panelist: <?php echo htmlspecialchars($minute['panelist_name']); ?>
                    </div>
                    <div class="meta-item">
                        <i class="fas fa-calendar"></i>
                        <?php echo date('F j, Y', strtotime($minute['defense_date'])); ?>
                    </div>
                    <div class="meta-item">
                        <i class="fas fa-clock"></i>
                        <?php echo date('g:i A', strtotime($minute['start_time'])) . ' - ' . date('g:i A', strtotime($minute['end_time'])); ?>
                    </div>
                    <div class="meta-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <?php echo htmlspecialchars($minute['venue']); ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Content Grid -->
        <div class="content-grid">
            <!-- Main Content -->
            <div class="content-card">
                <h2 class="card-title">
                    <i class="fas fa-file-text"></i>
                    Minutes Content
                </h2>

                <!-- Research Title -->
                <div class="content-section">
                    <div class="section-title">
                        <i class="fas fa-book-open"></i>
                        Research Title
                    </div>
                    <div class="section-content">
                        <?php echo htmlspecialchars($minute['research_title']); ?>
                    </div>
                </div>

                <!-- Session Notes -->
                <div class="content-section">
                    <div class="section-title">
                        <i class="fas fa-sticky-note"></i>
                        Session Notes
                    </div>
                    <div class="section-content">
                        <?php echo nl2br(htmlspecialchars($minute['notes'])); ?>
                    </div>
                </div>

                <!-- Recommendations -->
                <div class="content-section">
                    <div class="section-title">
                        <i class="fas fa-lightbulb"></i>
                        Recommendations
                    </div>
                    <div class="section-content">
                        <?php echo nl2br(htmlspecialchars($minute['recommendations'])); ?>
                    </div>
                </div>

                <?php if ($minute['status'] === 'rejected' && $minute['rejection_reason']): ?>
                    <!-- Rejection Reason -->
                    <div class="content-section">
                        <div class="section-title">
                            <i class="fas fa-exclamation-triangle"></i>
                            Rejection Reason
                        </div>
                        <div class="section-content">
                            <?php echo nl2br(htmlspecialchars($minute['rejection_reason'])); ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Sidebar -->
            <div class="content-card">
                <h3 class="card-title">
                    <i class="fas fa-info-circle"></i>
                    Details
                </h3>

                <ul class="info-list">
                    <li class="info-item">
                        <span class="info-label">
                            <i class="fas fa-shield-alt"></i>
                            Defense Type
                        </span>
                        <span class="info-value"><?php echo ucfirst($minute['defense_type']); ?></span>
                    </li>
                    <li class="info-item">
                        <span class="info-label">
                            <i class="fas fa-calendar-plus"></i>
                            Submitted
                        </span>
                        <span class="info-value"><?php echo date('M j, Y g:i A', strtotime($minute['created_at'])); ?></span>
                    </li>
                    <?php if ($minute['approved_at']): ?>
                        <li class="info-item">
                            <span class="info-label">
                                <i class="fas fa-check-circle"></i>
                                <?php echo ucfirst($minute['status']); ?>
                            </span>
                            <span class="info-value"><?php echo date('M j, Y g:i A', strtotime($minute['approved_at'])); ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if ($minute['approved_by_name']): ?>
                        <li class="info-item">
                            <span class="info-label">
                                <i class="fas fa-user-check"></i>
                                Reviewed By
                            </span>
                            <span class="info-value"><?php echo htmlspecialchars($minute['approved_by_name']); ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if ($minute['defense_result']): ?>
                        <li class="info-item">
                            <span class="info-label">
                                <i class="fas fa-clipboard-check"></i>
                                Defense Result
                            </span>
                            <span class="info-value"><?php echo htmlspecialchars($minute['defense_result']); ?></span>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- Group Members -->
            <div class="content-card">
                <h3 class="card-title">
                    <i class="fas fa-users"></i>
                    Group Members
                </h3>

                <ul class="members-list">
                    <?php foreach ($group_members as $member): ?>
                        <li class="member-item">
                            <div class="member-info">
                                <div class="member-avatar">
                                    <?php echo strtoupper(substr($member['name'], 0, 1)); ?>
                                </div>
                                <div class="member-details">
                                    <h6><?php echo htmlspecialchars($member['name']); ?></h6>
                                    <p><?php echo htmlspecialchars($member['email']); ?></p>
                                </div>
                            </div>
                            <span class="role-badge <?php echo $member['role']; ?>">
                                <?php echo ucfirst($member['role']); ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <?php if (!empty($other_panelists)): ?>
                <!-- Other Panelists -->
                <div class="content-card">
                    <h3 class="card-title">
                        <i class="fas fa-user-tie"></i>
                        Other Panelists
                    </h3>

                    <ul class="members-list">
                        <?php foreach ($other_panelists as $panelist): ?>
                            <li class="member-item">
                                <div class="member-info">
                                    <div class="member-avatar">
                                        <?php echo strtoupper(substr($panelist['name'], 0, 1)); ?>
                                    </div>
                                    <div class="member-details">
                                        <h6><?php echo htmlspecialchars($panelist['name']); ?></h6>
                                        <p><?php echo htmlspecialchars($panelist['email']); ?></p>
                                    </div>
                                </div>
                                <span class="role-badge panelist">Panelist</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons">
            <?php if ($minute['status'] === 'draft'): ?>
                <form method="POST" action="defense_minutes.php" style="display: inline;">
                    <input type="hidden" name="minutes_id" value="<?php echo $minute['id']; ?>">
                    <input type="hidden" name="action" value="approve">
                    <button type="submit" class="btn-action btn-success" onclick="return confirm('Are you sure you want to approve these minutes?')">
                        <i class="fas fa-check"></i>
                        Approve Minutes
                    </button>
                </form>
                <button type="button" class="btn-action btn-danger" onclick="showRejectModal()">
                    <i class="fas fa-times"></i>
                    Reject Minutes
                </button>
            <?php endif; ?>
            <button type="button" class="btn-action print-button" onclick="window.print()">
                <i class="fas fa-print"></i>
                Print Minutes
            </button>
            <a href="view_group.php?id=<?php echo $minute['group_id']; ?>" class="btn-action btn-primary">
                <i class="fas fa-users"></i>
                View Group
            </a>
        </div>
    </div>

    <!-- Reject Modal -->
    <div class="modal fade" id="rejectModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-times"></i>
                        Reject Defense Minutes
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="defense_minutes.php">
                    <div class="modal-body">
                        <input type="hidden" name="minutes_id" value="<?php echo $minute['id']; ?>">
                        <input type="hidden" name="action" value="reject">
                        <div class="mb-3">
                            <label for="rejectionReason" class="form-label">
                                <i class="fas fa-comment"></i>
                                Reason for Rejection
                            </label>
                            <textarea class="form-control" id="rejectionReason" name="rejection_reason" rows="4" required placeholder="Please provide a detailed reason for rejecting these minutes..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-times"></i>
                            Reject Minutes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showRejectModal() {
            const modal = new bootstrap.Modal(document.getElementById('rejectModal'));
            modal.show();
        }

        // Auto-resize textarea
        document.getElementById('rejectionReason').addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = this.scrollHeight + 'px';
        });
    </script>
</body>
</html>