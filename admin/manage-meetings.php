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

// Handle meeting request actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && isset($_POST['meeting_id'])) {
        $meeting_id = $_POST['meeting_id'];
        $status = $_POST['action'] === 'approve' ? 'approved' : 'rejected';
        
        $stmt = $conn->prepare("UPDATE meeting_requests SET status = ? WHERE id = ?");
        $stmt->execute([$status, $meeting_id]);

        // Add notification for the group
        $stmt = $conn->prepare("
            INSERT INTO notifications (user_id, message, type, created_at)
            SELECT gm.user_id,
                   CONCAT('Your meeting request has been ', ?, '.'),
                   'meeting_update',
                   CURRENT_TIMESTAMP
            FROM meeting_requests mr
            JOIN group_members gm ON mr.group_id = gm.group_id
            WHERE mr.id = ?
        ");
        $stmt->execute([$status, $meeting_id]);
        
        $_SESSION['success'] = "Meeting request has been " . $status;
        header("Location: manage-meetings.php");
        exit;
    }
}

// Get all meeting requests with group details
$stmt = $conn->prepare("
    SELECT 
        mr.*,
        rg.group_name,
        GROUP_CONCAT(DISTINCT u.full_name) as members
    FROM meeting_requests mr
    JOIN research_groups rg ON mr.group_id = rg.id
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN users u ON gm.user_id = u.id
    GROUP BY mr.id
    ORDER BY mr.created_at DESC
");
$stmt->execute();
$meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Meetings - Research Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #1a1a1a 0%, #363636 100%);
            --secondary-gradient: linear-gradient(135deg, #363636 0%, #1a1a1a 100%);
            --gold-accent: #D4AF37;
            --gold-hover: #BF9B30;
            --text-dark: #1F1F1F;
            --text-light: #FFFFFF;
            --border-color: rgba(212, 175, 55, 0.2);
        }

        body {
            background: #F5F5F5;
            min-height: 100vh;
            padding: 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: var(--text-light);
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: var(--primary-gradient);
            border-radius: 8px;
            border: 1px solid var(--gold-accent);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            z-index: 1000;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.3);
            color: var(--gold-accent);
        }

        .main-content {
            margin: 60px auto 0;
            max-width: 1200px;
            padding: 2rem;
        }

        .meeting-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
            border: 1px solid var(--border-color);
        }

        .meeting-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 25px rgba(0, 0, 0, 0.15);
            border-color: var(--gold-accent);
        }

        .status-badge {
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            font-weight: 500;
            border: 1px solid var(--gold-accent);
        }

        .status-pending {
            background: linear-gradient(135deg, #fff3cd 0%, #ffd700 100%);
            color: #856404;
        }

        .status-approved {
            background: linear-gradient(135deg, #d4edda 0%, #28a745 100%);
            color: #155724;
        }

        .status-rejected {
            background: linear-gradient(135deg, #f8d7da 0%, #dc3545 100%);
            color: #721c24;
        }

        .btn-success {
            background: var(--primary-gradient);
            border: 1px solid var(--gold-accent);
            color: var(--text-light);
            transition: all 0.3s ease;
        }

        .btn-success:hover {
            background: var(--secondary-gradient);
            color: var(--gold-accent);
            transform: translateY(-2px);
        }

        .btn-danger {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
            border: 1px solid var(--gold-accent);
            color: var(--text-light);
        }

        .btn-danger:hover {
            background: linear-gradient(135deg, #c82333 0%, #dc3545 100%);
            color: var(--gold-accent);
            transform: translateY(-2px);
        }

        @media (max-width: 768px) {
            .back-button {
                position: static;
                margin-bottom: 1rem;
                width: 100%;
                justify-content: center;
            }

            .main-content {
                margin-top: 0;
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
    </a>

    <div class="sidebar">
        <!-- ... existing sidebar code ... -->
    </div>

    <div class="main-content">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="mb-0">Manage Meeting Requests</h2>
                <div class="date text-muted">
                    <?php echo date('l, F j, Y'); ?>
                </div>
            </div>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php 
                        echo $_SESSION['success'];
                        unset($_SESSION['success']);
                    ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="row">
                <?php foreach ($meetings as $meeting): ?>
                    <div class="col-12">
                        <div class="meeting-card p-4">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h5 class="mb-1"><?php echo htmlspecialchars($meeting['purpose']); ?></h5>
                                    <p class="mb-2 text-muted">
                                        <i class="fas fa-users me-2"></i>
                                        <?php echo htmlspecialchars($meeting['group_name']); ?>
                                    </p>
                                    <p class="mb-2">
                                        <i class="fas fa-calendar me-2"></i>
                                        <?php echo date('F j, Y', strtotime($meeting['preferred_date'])); ?> at 
                                        <?php echo date('g:i A', strtotime($meeting['preferred_time'])); ?>
                                    </p>
                                    <p class="mb-2">
                                        <i class="fas fa-map-marker-alt me-2"></i>
                                        <?php echo htmlspecialchars($meeting['venue']); ?>
                                    </p>
                                    <?php if ($meeting['additional_notes']): ?>
                                        <p class="mb-2">
                                            <i class="fas fa-sticky-note me-2"></i>
                                            <?php echo htmlspecialchars($meeting['additional_notes']); ?>
                                        </p>
                                    <?php endif; ?>
                                    <small class="text-muted">
                                        Requested on <?php echo date('M j, Y g:i A', strtotime($meeting['created_at'])); ?>
                                    </small>
                                </div>
                                <div class="text-end">
                                    <span class="status-badge status-<?php echo strtolower($meeting['status']); ?> d-block mb-3">
                                        <?php echo ucfirst($meeting['status']); ?>
                                    </span>
                                    <?php if ($meeting['status'] === 'pending'): ?>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="meeting_id" value="<?php echo $meeting['id']; ?>">
                                            <button type="submit" name="action" value="approve" class="btn btn-success btn-sm">
                                                <i class="fas fa-check me-1"></i> Approve
                                            </button>
                                            <button type="submit" name="action" value="reject" class="btn btn-danger btn-sm">
                                                <i class="fas fa-times me-1"></i> Reject
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if (empty($meetings)): ?>
                    <div class="col-12">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>No meeting requests found.
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>