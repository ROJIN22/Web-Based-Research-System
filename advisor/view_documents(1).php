<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'advisor') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Handle document actions (approve, endorse_to_coordinator and decline)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $document_id = $_POST['document_id'] ?? null;
    $action = $_POST['action'];
    $advisor_id = $_SESSION['user_id'];
    
    if ($document_id && $action === 'approve') {
        try {
            // Approve document and endorse to coordinator - use existing approved_date column
            $stmt = $conn->prepare("UPDATE documents SET status = 'advisor_approved', advisor_id = ?, approved_date = NOW() WHERE id = ?");
            $stmt->execute([$advisor_id, $document_id]);
            
            // Get coordinator info for notification
            $coord_stmt = $conn->prepare("
                SELECT rg.coordinator_id, u.email, u.full_name, d.title, rg.group_name
                FROM documents d 
                JOIN research_groups rg ON d.group_id = rg.id 
                LEFT JOIN users u ON rg.coordinator_id = u.id 
                WHERE d.id = ?
            ");
            $coord_stmt->execute([$document_id]);
            $coord_info = $coord_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Send notification to coordinator if coordinator exists
            if ($coord_info && $coord_info['coordinator_id']) {
                $notification_stmt = $conn->prepare("
                    INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                    VALUES (?, 'Document Approved by Advisor', 'A document has been approved by an advisor and requires your review for final approval.', 'document_approved', ?, NOW())
                ");
                $notification_stmt->execute([$coord_info['coordinator_id'], $document_id]);
            } else {
                // If no specific coordinator, notify all coordinators
                $coordinator_stmt = $conn->prepare("SELECT id FROM users WHERE role = 'coordinator'");
                $coordinator_stmt->execute();
                $coordinators = $coordinator_stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($coordinators as $coordinator) {
                    $notification_stmt = $conn->prepare("
                        INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                        VALUES (?, 'Document Approved by Advisor', 'A document has been approved by an advisor and requires your review for final approval.', 'document_approved', ?, NOW())
                    ");
                    $notification_stmt->execute([$coordinator['id'], $document_id]);
                }
            }
            
            $_SESSION['success_message'] = "Document has been approved and sent to coordinator for final review.";
            
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "Error approving document: " . $e->getMessage();
        }
    } elseif ($document_id && $action === 'endorse_to_coordinator') {
        try {
            // Endorse to coordinator - keep status as pending until coordinator's final decision
            $stmt = $conn->prepare("UPDATE documents SET status = 'pending', advisor_endorsed_at = NOW(), advisor_id = ? WHERE id = ?");
            $stmt->execute([$advisor_id, $document_id]);
            
            // Get coordinator info for notification
            $coord_stmt = $conn->prepare("
                SELECT rg.coordinator_id, u.email, u.full_name, d.title, rg.group_name
                FROM documents d 
                JOIN research_groups rg ON d.group_id = rg.id 
                LEFT JOIN users u ON rg.coordinator_id = u.id 
                WHERE d.id = ?
            ");
            $coord_stmt->execute([$document_id]);
            $coord_info = $coord_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Send notification to coordinator if coordinator exists
            if ($coord_info && $coord_info['coordinator_id']) {
                $notification_stmt = $conn->prepare("
                    INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                    VALUES (?, 'Document Approved by Advisor', 'A document has been approved by an advisor and is ready for coordinator review if needed.', 'document_approved', ?, NOW())
                ");
                $notification_stmt->execute([$coord_info['coordinator_id'], $document_id]);
            } else {
                // If no specific coordinator, notify all coordinators
                $coordinator_stmt = $conn->prepare("SELECT id FROM users WHERE role = 'coordinator'");
                $coordinator_stmt->execute();
                $coordinators = $coordinator_stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($coordinators as $coordinator) {
                    $notification_stmt = $conn->prepare("
                        INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                        VALUES (?, 'Document Endorsed by Advisor', 'A document has been endorsed by an advisor and requires your review.', 'document_endorsed', ?, NOW())
                    ");
                    $notification_stmt->execute([$coordinator['id'], $document_id]);
                }
            }
            
            $_SESSION['success_message'] = "Document has been endorsed to Subject Teacher for review.";
            
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "Error processing document: " . $e->getMessage();
        }
    } elseif ($document_id && $action === 'decline') {
        try {
            // Decline document - set status to rejected
            $stmt = $conn->prepare("UPDATE documents SET status = 'rejected', advisor_id = ?, approved_date = NOW() WHERE id = ?");
            $stmt->execute([$advisor_id, $document_id]);
            
            $_SESSION['success_message'] = "Document has been declined.";
            
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "Error processing document: " . $e->getMessage();
        }
    }
    
    header("Location: view_documents.php");
    exit;
}

// Get documents from advisor's assigned groups with coordinator comments
$stmt = $conn->prepare("
    SELECT d.*, rg.group_name, rg.research_title,
           (SELECT u.full_name 
            FROM group_members gm 
            INNER JOIN users u ON gm.user_id = u.id 
            WHERE gm.group_id = d.group_id AND gm.role = 'leader' 
            LIMIT 1) as submitted_by,
           COALESCE(d.status, 'pending') as status,
           coord.full_name as coordinator_name,
           advisor.full_name as advisor_name,
           d.submission_date,
           d.approved_date,
           d.advisor_endorsed_at,
           d.coordinator_comments,
           approver.full_name as approved_by_name
    FROM documents d
    INNER JOIN research_groups rg ON d.group_id = rg.id
    LEFT JOIN users coord ON rg.coordinator_id = coord.id
    LEFT JOIN users advisor ON d.advisor_id = advisor.id
    LEFT JOIN users approver ON d.approved_by = approver.id
    WHERE rg.advisor_id = ? AND (d.file_path LIKE 'https://docs.google.com/%' OR d.file_path LIKE 'https://drive.google.com/%')
    ORDER BY d.submission_date DESC
");
$stmt->execute([$_SESSION['user_id']]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Ensure all documents have a proper status
foreach ($documents as &$doc) {
    if (empty($doc['status']) || !in_array($doc['status'], ['pending', 'approved', 'rejected', 'pending_coordinator_review', 'advisor_approved', 'coordinator_approved'])) {
        $doc['status'] = 'pending';
    }
    
    // Add additional status context for better display
    if ($doc['status'] === 'coordinator_approved') {
        $doc['status'] = 'approved'; // Show as fully approved for advisor view
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Review - Advisor Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #0056b3;
            --secondary-blue: #007bff;
            --accent-yellow: #ffc107;
            --light-yellow: #fff8e1;
            --dark-yellow: #ff8f00;
            --white: #ffffff;
            --light-gray: #f8f9fa;
            --border-gray: #e9ecef;
            --text-dark: #212529;
            --text-muted: #6c757d;
            --success-color: #28a745;
            --danger-color: #dc3545;
            --shadow-sm: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            --shadow-md: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            --shadow-lg: 0 1rem 3rem rgba(0, 0, 0, 0.175);
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            color: var(--text-dark);
            padding: 2rem;
        }

        .back-button {
            background: linear-gradient(135deg, #0056b3 0%, #007bff 100%);
            color: var(--white);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 2rem;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-md);
        }

        .back-button:hover {
            background: linear-gradient(135deg, #004494 0%, #0056b3 100%);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .coordinator-feedback {
            background: #f8f9fa;
            padding: 0.75rem;
            border-radius: 8px;
            border-left: 4px solid var(--primary-blue);
            max-width: 250px;
        }

        .coordinator-feedback p {
            font-size: 0.9rem;
            color: var(--text-dark);
        }

        .page-header {
            background: var(--white);
            padding: 2rem;
            border-radius: 15px;
            box-shadow: var(--shadow-md);
            margin-bottom: 2rem;
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }

        .page-subtitle {
            color: var(--text-muted);
            font-size: 1.1rem;
        }

        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 15px;
            box-shadow: var(--shadow-md);
            text-align: center;
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-blue);
        }

        .stat-label {
            color: var(--text-muted);
            font-weight: 500;
            margin-top: 0.5rem;
        }

        .documents-container {
            background: var(--white);
            border-radius: 15px;
            box-shadow: var(--shadow-md);
            overflow: hidden;
        }

        .documents-table {
            width: 100%;
            margin: 0;
        }

        .documents-table th {
            background: linear-gradient(135deg, #0056b3 0%, #007bff 100%);
            color: var(--white);
            padding: 1rem;
            font-weight: 600;
            border: none;
        }

        .documents-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--border-gray);
            vertical-align: middle;
        }

        .documents-table tr:hover {
            background: var(--light-gray);
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pending {
            background: var(--light-yellow);
            color: var(--dark-yellow);
            border: 1px solid var(--accent-yellow);
        }

        .status-approved {
            background: #d4edda;
            color: var(--success-color);
            border: 1px solid var(--success-color);
        }

        .status-rejected {
            background: #f8d7da;
            color: var(--danger-color);
            border: 1px solid var(--danger-color);
        }

        .status-pending_coordinator_review {
            background: #cce5ff;
            color: var(--primary-blue);
            border: 1px solid var(--primary-blue);
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }

        .action-btn {
            padding: 0.5rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 35px;
            height: 35px;
        }

        .btn-view {
            background: var(--primary-blue);
            color: var(--white);
        }

        .btn-view:hover {
            background: var(--secondary-blue);
            color: var(--white);
        }

        .btn-approve {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: var(--white);
        }

        .btn-approve:hover {
            background: linear-gradient(135deg, #218838 0%, #1ea080 100%);
            transform: translateY(-1px);
        }

        .btn-decline {
            background: linear-gradient(135deg, #dc3545 0%, #e74c3c 100%);
            color: var(--white);
        }

        .btn-decline:hover {
            background: linear-gradient(135deg, #c82333 0%, #dc2626 100%);
            transform: translateY(-1px);
        }

        .status-advisor_approved {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .status-approved {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border: 1px solid #28a745;
        }

        .btn-reject {
            background: var(--danger-color);
            color: var(--white);
        }

        .btn-reject:hover {
            background: #c82333;
        }

        .btn-endorse {
            background: var(--accent-yellow);
            color: var(--text-dark);
        }

        .btn-endorse:hover {
            background: var(--dark-yellow);
        }

        .alert {
            border-radius: 10px;
            border: none;
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--text-muted);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: var(--border-gray);
        }

        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .page-title {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <!-- Back to Dashboard Button -->
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i>
        BACK TO DASHBOARD
    </a>

    <!-- Page Header -->
    <div class="page-header">
        <h1 class="page-title">
            <i class="fas fa-file-alt me-3"></i>
            Document Review
        </h1>
        <p class="page-subtitle">Review and approve documents from your assigned research groups</p>
    </div>

    <!-- Success/Error Messages -->
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
        </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stats-container">
        <?php
        $stats = [
            'total' => count($documents),
            'pending' => count(array_filter($documents, fn($d) => ($d['status'] ?? 'pending') === 'pending')),
            'approved' => count(array_filter($documents, fn($d) => in_array(($d['status'] ?? 'pending'), ['approved', 'advisor_approved']))),
            'endorsed' => count(array_filter($documents, fn($d) => ($d['status'] ?? 'pending') === 'pending_coordinator_review')),
            'rejected' => count(array_filter($documents, fn($d) => ($d['status'] ?? 'pending') === 'rejected'))
        ];
        ?>
        <div class="stat-card">
            <div class="stat-number"><?php echo $stats['total']; ?></div>
            <div class="stat-label">Total Documents</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo $stats['pending']; ?></div>
            <div class="stat-label">Pending Review</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo $stats['approved']; ?></div>
            <div class="stat-label">Approved</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo $stats['endorsed']; ?></div>
            <div class="stat-label">Endorsed</div>
        </div>
    </div>

    <!-- Documents Table -->
    <div class="documents-container">
        <?php if ($documents): ?>
            <div class="table-responsive">
                <table class="documents-table">
                    <thead>
                        <tr>
                            <th>Document Title</th>
                            <th>Group Name</th>
                            <th>Research Title</th>
                            <th>Submitted By</th>
                            <th>Date/Time Submitted</th>
                            <th>Status</th>
                            <th>Coordinator Feedback</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($documents as $doc): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($doc['title'] ?? 'Untitled Document'); ?></strong>
                                    <br><small class="text-muted"><?php echo htmlspecialchars($doc['document_type'] ?? 'PROPOSAL'); ?></small>
                                </td>
                                <td>
                                    <i class="fas fa-users me-2"></i>
                                    <?php echo htmlspecialchars($doc['group_name'] ?? 'Unknown Group'); ?>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($doc['research_title'] ?? 'No title set'); ?>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($doc['submitted_by'] ?? 'Unknown'); ?>
                                </td>
                                <td>
                                    <?php 
        if ($doc['submission_date']) {
            echo date('M d, Y', strtotime($doc['submission_date']));
            echo '<br><small class="text-muted">' . date('h:i A', strtotime($doc['submission_date'])) . '</small>';
        } else {
            echo 'Unknown Date';
        }
    ?>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $doc['status'] ?? 'pending'; ?>">
                                        <?php if (($doc['status'] ?? 'pending') === 'pending_coordinator_review'): ?>
                                            <i class="fas fa-paper-plane me-1"></i>
                                        <?php elseif (($doc['status'] ?? 'pending') === 'advisor_approved'): ?>
                                            <i class="fas fa-check-circle me-1"></i>
                                        <?php elseif (($doc['status'] ?? 'pending') === 'approved'): ?>
                                            <i class="fas fa-check-double me-1"></i>
                                        <?php endif; ?>
                                        <?php 
                                        $status_display = $doc['status'] ?? 'pending';
                                        if ($status_display === 'pending_coordinator_review') {
                                            echo 'Endorsed to Coordinator';
                                        } elseif ($status_display === 'advisor_approved') {
                                            echo 'Approved by Advisor - Pending Coordinator';
                                        } elseif ($status_display === 'approved') {
                                            echo 'Approved by Advisor';
                                        } elseif ($status_display === 'coordinator_approved') {
                                            echo 'Approved by Coordinator';
                                        } elseif ($status_display === 'admin_approved') {
                                            echo 'Fully Approved by Admin';
                                        } else {
                                            echo ucfirst(string: $status_display);
                                        }
                                        ?>
                                    </span>
                                    <?php if ($doc['approved_date']): ?>
                                        <br><small class="text-muted"><?php echo date('M d, Y', strtotime($doc['approved_date'])); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($doc['coordinator_comments'])): ?>
                                        <div class="coordinator-feedback">
                                            <small class="text-muted"><strong>Coordinator Feedback:</strong></small>
                                            <p class="mb-0 mt-1"><?php echo nl2br(htmlspecialchars($doc['coordinator_comments'])); ?></p>
                                        </div>
                                    <?php else: ?>
                                        <small class="text-muted">No feedback yet</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <?php if (!empty($doc['file_path'])): ?>
                                            <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" 
                                               class="action-btn btn-view" 
                                               target="_blank"
                                               title="View Document">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        <?php endif; ?>
                                        
                                        <?php if (($doc['status'] ?? 'pending') === 'pending'): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="document_id" value="<?php echo $doc['id']; ?>">
                                                <input type="hidden" name="action" value="approve">
                                                <button type="submit" class="action-btn btn-approve" title="Approve Document" 
                                                        onclick="return confirm('Are you sure you want to approve this document?')">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                            </form>
                                            
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="document_id" value="<?php echo $doc['id']; ?>">
                                                <input type="hidden" name="action" value="endorse_to_coordinator">
                                                <button type="submit" class="action-btn btn-endorse" title="Endorse Document" 
                                                        onclick="return confirm('Are you sure you want to endorse and approve this document?')">
                                                    <i class="fas fa-thumbs-up"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-file-alt"></i>
                <h4>No Documents Found</h4>
                <p>No documents have been submitted by your assigned research groups yet.</p>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
