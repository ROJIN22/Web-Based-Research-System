<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/notification_handler.php');
require_once('../includes/activity_logger.php');

// Update user activity
if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get pending endorsements from coordinators with document information
$stmt = $conn->prepare("
    SELECT 
        d.id as document_id,
        d.title,
        d.document_type,
        d.submission_date,
        d.coordinator_endorsed_at,
        rg.group_name,
        rg.research_title,
        c.course_code,
        dept.name as department,
        u_coord.full_name as coordinator_name,
        u_leader.full_name as group_leader,
        u_advisor.full_name as advisor_name
    FROM documents d
    JOIN research_groups rg ON d.group_id = rg.id
    JOIN group_members gm_leader ON rg.id = gm_leader.group_id AND gm_leader.role = 'leader'
    JOIN users u_leader ON gm_leader.user_id = u_leader.id
    LEFT JOIN users u_coord ON d.coordinator_id = u_coord.id
    LEFT JOIN users u_advisor ON d.advisor_id = u_advisor.id
    LEFT JOIN departments dept ON rg.department_id = dept.id
    LEFT JOIN courses c ON u_leader.course_id = c.id
    WHERE d.status = 'pending_admin_review'
    ORDER BY d.coordinator_endorsed_at DESC
");
$stmt->execute();
$pending_endorsements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get approved endorsements
$stmt_approved = $conn->prepare("
    SELECT 
        rg.id,
        rg.group_name,
        rg.research_title,
        c.course_code,
        d.name as department,
        ca.assessment_date,
        ca.endorsement_status,
        ca.endorsement_date,
        ca.admin_approval_date,
        ca.approved_by_admin,
        u_coord.full_name as coordinator_name,
        u_leader.full_name as group_leader,
        u_admin.full_name as approved_by_name
    FROM research_groups rg
    LEFT JOIN coordinator_assessments ca ON rg.id = ca.group_id
    LEFT JOIN users u_coord ON ca.endorsed_by = u_coord.id
    LEFT JOIN group_members gm_leader ON rg.id = gm_leader.group_id AND gm_leader.role = 'leader'
    LEFT JOIN users u_leader ON gm_leader.user_id = u_leader.id
    LEFT JOIN users u_admin ON ca.approved_by_admin = u_admin.id
    LEFT JOIN departments d ON rg.department_id = d.id
    LEFT JOIN courses c ON u_leader.course_id = c.id
    WHERE ca.endorsement_status IN ('admin_approved', 'admin_rejected')
    ORDER BY ca.admin_approval_date DESC
");
$stmt->execute();
$processed_endorsements = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Endorsement Management - Admin Dashboard</title>
    <link rel="icon" href="../assets/images/mmaci_logo.png" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #0056b3;
            --light-blue: #3b82f6;
            --dark-blue: #1e3a8a;
            --gold: #fbbf24;
            --dark-gold: #d97706;
            --light-gold: #fef3c7;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --success-color: #10b981;
            --danger-color: #ef4444;
            --warning-color: #f59e0b;
        }

        body {
            background: var(--light-gray);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--text-dark);
        }

        .sidebar {
            background: var(--white);
            border-right: 3px solid var(--gold);
            min-height: 100vh;
            position: fixed;
            width: 280px;
            left: 0;
            top: 0;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            overflow-y: auto;
            z-index: 1000;
        }

        .logo {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
            color: var(--white);
            padding: 1.5rem;
            text-align: center;
            border-bottom: 3px solid var(--gold);
        }

        .logo h3 {
            margin: 0;
            font-weight: 700;
            font-size: 1.2rem;
        }

        .nav-link {
            color: var(--text-dark);
            padding: 0.75rem 1.5rem;
            border-radius: 0;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }

        .nav-link:hover, .nav-link.active {
            background: linear-gradient(90deg, var(--light-gold) 0%, rgba(251, 191, 36, 0.1) 100%);
            color: var(--dark-gold);
            border-left-color: var(--gold);
        }

        .main-content {
            margin-left: 0;
            padding: 2rem;
            min-height: 100vh;
        }

        .page-header {
            background: var(--white);
            padding: 2rem;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            border-left: 4px solid var(--gold);
        }

        .endorsement-card {
            background: var(--white);
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 1.5rem;
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .endorsement-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
        }

        .endorsement-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
            color: var(--white);
            padding: 1.5rem;
        }

        .endorsement-body {
            padding: 1.5rem;
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.875rem;
        }

        .status-pending {
            background: var(--warning-color);
            color: var(--white);
        }

        .status-approved {
            background: var(--success-color);
            color: var(--white);
        }

        .status-rejected {
            background: var(--danger-color);
            color: var(--white);
        }

        .action-btn {
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            border: none;
            margin: 0.25rem;
        }

        .btn-approve {
            background: var(--success-color);
            color: var(--white);
        }

        .btn-approve:hover {
            background: #059669;
            transform: translateY(-1px);
        }

        .btn-reject {
            background: var(--danger-color);
            color: var(--white);
        }

        .btn-reject:hover {
            background: #dc2626;
            transform: translateY(-1px);
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin: 1rem 0;
        }

        .info-item {
            background: var(--light-gray);
            padding: 1rem;
            border-radius: 8px;
            border-left: 3px solid var(--gold);
        }

        .info-label {
            font-weight: 600;
            color: var(--text-dark);
            font-size: 0.875rem;
            margin-bottom: 0.25rem;
        }

        .info-value {
            color: var(--primary-blue);
            font-weight: 500;
        }

        .members-list {
            background: var(--light-gold);
            padding: 1rem;
            border-radius: 8px;
            margin-top: 1rem;
        }

        .tab-content {
            margin-top: 2rem;
        }

        .nav-tabs .nav-link {
            border: none;
            border-radius: 8px 8px 0 0;
            margin-right: 0.5rem;
            background: var(--border-gray);
            color: var(--text-dark);
        }

        .nav-tabs .nav-link.active {
            background: var(--primary-blue);
            color: var(--white);
        }

        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .main-content {
                margin-left: 0;
                padding: 1rem;
            }
            .info-grid {
                grid-template-columns: 1fr;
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
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

    <!-- Main Content -->
    <div class="main-content">
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h2><i class="fas fa-stamp me-2"></i>Endorsement Management</h2>
                    <p class="mb-0 text-muted">Review and approve coordinator endorsements for research groups</p>
                </div>
                <div class="text-end">
                    <div class="badge bg-warning fs-6">
                        <?php echo count($pending_endorsements); ?> Pending
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabs -->
        <ul class="nav nav-tabs" id="endorsementTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="pending-tab" data-bs-toggle="tab" data-bs-target="#pending" type="button" role="tab">
                    <i class="fas fa-clock me-2"></i>Pending Endorsements (<?php echo count($pending_endorsements); ?>)
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="processed-tab" data-bs-toggle="tab" data-bs-target="#processed" type="button" role="tab">
                    <i class="fas fa-check-circle me-2"></i>Processed Endorsements
                </button>
            </li>
        </ul>

        <div class="tab-content" id="endorsementTabContent">
            <!-- Pending Endorsements Tab -->
            <div class="tab-pane fade show active" id="pending" role="tabpanel">
                <?php if (empty($pending_endorsements)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                        <h4 class="text-muted">No Pending Endorsements</h4>
                        <p class="text-muted">All coordinator endorsements have been processed.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($pending_endorsements as $endorsement): ?>
                        <div class="endorsement-card" id="endorsement-<?php echo $endorsement['id']; ?>">
                            <div class="endorsement-header">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <h5 class="mb-1"><?php echo htmlspecialchars($endorsement['group_name']); ?></h5>
                                        <p class="mb-0 opacity-75"><?php echo htmlspecialchars($endorsement['research_title']); ?></p>
                                    </div>
                                    <span class="status-badge status-pending">
                                        <i class="fas fa-clock me-1"></i>Pending Review
                                    </span>
                                </div>
                            </div>
                            <div class="endorsement-body">
                                <div class="info-grid">
                                    <div class="info-item">
                                        <div class="info-label">Course Code</div>
                                        <div class="info-value"><?php echo htmlspecialchars($endorsement['course_code']); ?></div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">Department</div>
                                        <div class="info-value"><?php echo htmlspecialchars($endorsement['department']); ?></div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">Group Leader</div>
                                        <div class="info-value"><?php echo htmlspecialchars($endorsement['group_leader']); ?></div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">Endorsed By</div>
                                        <div class="info-value"><?php echo htmlspecialchars($endorsement['coordinator_name']); ?></div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">Assessment Date</div>
                                        <div class="info-value"><?php echo date('M d, Y', strtotime($endorsement['assessment_date'])); ?></div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">Endorsement Date</div>
                                        <div class="info-value"><?php echo date('M d, Y g:i A', strtotime($endorsement['endorsement_date'])); ?></div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">Approved Documents</div>
                                        <div class="info-value"><?php echo $endorsement['document_count']; ?> document(s)</div>
                                    </div>
                                </div>

                                <?php if (!empty($endorsement['members'])): ?>
                                    <div class="members-list">
                                        <div class="info-label mb-2">
                                            <i class="fas fa-users me-1"></i>Group Members
                                        </div>
                                        <div class="info-value"><?php echo htmlspecialchars($endorsement['members']); ?></div>
                                    </div>
                                <?php endif; ?>

                                <div class="d-flex justify-content-end mt-3">
                                    <button onclick="processEndorsement(<?php echo $endorsement['id']; ?>, 'admin_rejected')" 
                                            class="action-btn btn-reject">
                                        <i class="fas fa-times me-1"></i>Reject
                                    </button>
                                    <button onclick="processEndorsement(<?php echo $endorsement['id']; ?>, 'admin_approved')" 
                                            class="action-btn btn-approve">
                                        <i class="fas fa-check me-1"></i>Approve
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Processed Endorsements Tab -->
            <div class="tab-pane fade" id="processed" role="tabpanel">
                <?php if (empty($processed_endorsements)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-history fa-4x text-muted mb-3"></i>
                        <h4 class="text-muted">No Processed Endorsements</h4>
                        <p class="text-muted">No endorsements have been processed yet.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($processed_endorsements as $endorsement): ?>
                        <div class="endorsement-card">
                            <div class="endorsement-header">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <h5 class="mb-1"><?php echo htmlspecialchars($endorsement['group_name']); ?></h5>
                                        <p class="mb-0 opacity-75"><?php echo htmlspecialchars($endorsement['research_title']); ?></p>
                                    </div>
                                    <span class="status-badge <?php echo $endorsement['endorsement_status'] === 'admin_approved' ? 'status-approved' : 'status-rejected'; ?>">
                                        <i class="fas <?php echo $endorsement['endorsement_status'] === 'admin_approved' ? 'fa-check' : 'fa-times'; ?> me-1"></i>
                                        <?php echo $endorsement['endorsement_status'] === 'admin_approved' ? 'Approved' : 'Rejected'; ?>
                                    </span>
                                </div>
                            </div>
                            <div class="endorsement-body">
                                <div class="info-grid">
                                    <div class="info-item">
                                        <div class="info-label">Course Code</div>
                                        <div class="info-value"><?php echo htmlspecialchars($endorsement['course_code']); ?></div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">Endorsed By</div>
                                        <div class="info-value"><?php echo htmlspecialchars($endorsement['coordinator_name']); ?></div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">Processed By</div>
                                        <div class="info-value"><?php echo htmlspecialchars($endorsement['admin_name']); ?></div>
                                    </div>
                                    <div class="info-item">
                                        <div class="info-label">Decision Date</div>
                                        <div class="info-value"><?php echo date('M d, Y g:i A', strtotime($endorsement['admin_approval_date'])); ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function processEndorsement(groupId, action) {
            const actionText = action === 'admin_approved' ? 'approve' : 'reject';
            const confirmMessage = `Are you sure you want to ${actionText} this endorsement?`;
            
            if (confirm(confirmMessage)) {
                fetch('process_endorsement.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        group_id: groupId,
                        action: action
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Remove the endorsement card from pending tab
                        const endorsementCard = document.getElementById(`endorsement-${groupId}`);
                        if (endorsementCard) {
                            endorsementCard.style.transition = 'opacity 0.3s ease';
                            endorsementCard.style.opacity = '0';
                            setTimeout(() => {
                                endorsementCard.remove();
                                // Update pending count
                                updatePendingCount();
                            }, 300);
                        }
                        
                        alert(data.message);
                        
                        // Refresh the page to update both tabs
                        setTimeout(() => {
                            window.location.reload();
                        }, 1000);
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred while processing the endorsement.');
                });
            }
        }

        function updatePendingCount() {
            const pendingCards = document.querySelectorAll('#pending .endorsement-card');
            const pendingTab = document.getElementById('pending-tab');
            const newCount = pendingCards.length;
            pendingTab.innerHTML = `<i class="fas fa-clock me-2"></i>Pending Endorsements (${newCount})`;
        }
    </script>
</body>
</html>
