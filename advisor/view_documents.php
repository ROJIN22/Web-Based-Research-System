<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'advisor') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Handle document actions (endorse_to_coordinator and reject)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $document_id = $_POST['document_id'] ?? null;
    $action = $_POST['action'];
    $advisor_id = $_SESSION['user_id'];
    
    if ($document_id && $action === 'endorse_to_coordinator') {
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
                    VALUES (?, 'Document Endorsed by Advisor', 'A document has been endorsed by an advisor and requires your review.', 'document_endorsed', ?, NOW())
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
    } elseif ($document_id && $action === 'reject') {
        $rejection_reason = $_POST['rejection_reason'] ?? '';
        
        try {
            // Reject document - set status to rejected and save rejection reason
            // FIXED: Added proper WHERE condition to ensure only advisor's assigned documents can be rejected
            $stmt = $conn->prepare("UPDATE documents d 
                                   INNER JOIN research_groups rg ON d.group_id = rg.id 
                                   SET d.status = 'rejected', d.advisor_id = ?, d.approved_date = NOW(), d.rejection_reason = ? 
                                   WHERE d.id = ? AND rg.advisor_id = ?");
            $stmt->execute([$advisor_id, $rejection_reason, $document_id, $_SESSION['user_id']]);
            
            // Check if any row was actually updated
            if ($stmt->rowCount() === 0) {
                throw new Exception("Document not found or you don't have permission to reject this document.");
            }
            
            // Get document and group info for student notification
            $doc_stmt = $conn->prepare("
                SELECT d.title, d.document_type, rg.group_name, rg.research_title,
                       GROUP_CONCAT(DISTINCT u.id) as student_ids,
                       GROUP_CONCAT(DISTINCT u.full_name SEPARATOR ', ') as student_names
                FROM documents d 
                JOIN research_groups rg ON d.group_id = rg.id 
                JOIN group_members gm ON rg.id = gm.group_id
                JOIN users u ON gm.user_id = u.id
                WHERE d.id = ? AND u.role = 'student' AND rg.advisor_id = ?
                GROUP BY d.id
            ");
            $doc_stmt->execute([$document_id, $_SESSION['user_id']]);
            $doc_info = $doc_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Send notification to all students in the group
            if ($doc_info && $doc_info['student_ids']) {
                $student_ids = explode(',', $doc_info['student_ids']);
                $advisor_name = $_SESSION['full_name'] ?? 'Your Advisor';
                
                foreach ($student_ids as $student_id) {
                    $notification_stmt = $conn->prepare("
                        INSERT INTO notifications (user_id, title, message, type, related_id, created_at) 
                        VALUES (?, 'Document Rejected by Advisor', ?, 'document_rejected', ?, NOW())
                    ");
                    
                    $message = "Your document '" . $doc_info['title'] . "' has been rejected by " . $advisor_name . ".";
                    if (!empty($rejection_reason)) {
                        $message .= "\n\nReason: " . $rejection_reason;
                    }
                    $message .= "\n\nPlease review the feedback and resubmit your document.";
                    
                    $notification_stmt->execute([$student_id, $message, $document_id]);
                }
            }
            
            $_SESSION['success_message'] = "Document has been rejected and students have been notified.";
            
        } catch (PDOException $e) {
            $_SESSION['error_message'] = "Error rejecting document: " . $e->getMessage();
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
           d.rejection_reason,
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
    if (empty($doc['status']) || !in_array($doc['status'], ['pending', 'approved', 'rejected', 'pending_coordinator_review', 'advisor_approved', 'coordinator_approved', 'admin_review', 'admin_approved'])) {
        $doc['status'] = 'pending';
    }
    
    // Keep original status for proper display logic - don't modify here
    // The display logic will handle showing the correct text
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

        .rejection-feedback {
            background: #f8d7da;
            padding: 0.75rem;
            border-radius: 8px;
            border-left: 4px solid var(--danger-color);
            max-width: 250px;
        }

        .rejection-feedback p {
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
            flex-wrap: wrap;
            align-items: center;
        }

        .action-btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            font-weight: 500;
            white-space: nowrap;
            min-width: auto;
            height: auto;
        }

        .btn-view {
            background: var(--primary-blue);
            color: var(--white);
            padding: 0.4rem 0.8rem;
        }

        .btn-view:hover {
            background: var(--secondary-blue);
            color: var(--white);
            transform: translateY(-1px);
        }

        .btn-reject {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
            color: var(--white);
            padding: 0.4rem 0.8rem;
        }

        .btn-reject:hover {
            background: linear-gradient(135deg, #c82333 0%, #a71e2a 100%);
            transform: translateY(-1px);
        }

        .btn-endorse {
            background: var(--accent-yellow);
            color: var(--text-dark);
            padding: 0.4rem 0.8rem;
        }

        .btn-endorse:hover {
            background: var(--dark-yellow);
            color: var(--white);
            transform: translateY(-1px);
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

        .modal-content {
            border-radius: 15px;
            border: none;
            box-shadow: var(--shadow-lg);
        }

        .modal-header {
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
            color: var(--white);
            border-radius: 15px 15px 0 0;
            border-bottom: none;
        }

        .modal-title {
            font-weight: 600;
        }

        .btn-close {
            filter: invert(1);
        }

        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 0.3rem;
            }
            
            .action-btn {
                width: 100%;
                justify-content: center;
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
        <p class="page-subtitle">Review and manage documents from your assigned research groups</p>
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
            <div class="stat-number"><?php echo $stats['rejected']; ?></div>
            <div class="stat-label">Rejected</div>
        </div>
    </div>

    <!-- Documents Table -->
    <div class="documents-container">
        <?php if ($documents): ?>
            <!-- Search and Filter Section -->
            <div class="search-filter-section" style="background: var(--white); padding: 1.5rem; border-radius: 15px; box-shadow: var(--shadow-md); margin-bottom: 1.5rem;">
                <div class="row g-3 align-items-end">
                    <!-- Search Bar -->
                    <div class="col-md-4">
                        <label for="searchInput" class="form-label fw-semibold">
                            <i class="fas fa-search me-2"></i>Search Documents
                        </label>
                        <input type="text" 
                               class="form-control" 
                               id="searchInput" 
                               placeholder="Search by title, group name, or research title..."
                               style="border-radius: 10px; border: 2px solid var(--border-gray); padding: 0.75rem;">
                    </div>
                    
                    <!-- Status Filter -->
                    <div class="col-md-2">
                        <label for="statusFilter" class="form-label fw-semibold">
                            <i class="fas fa-filter me-2"></i>Status
                        </label>
                        <select class="form-select" 
                                id="statusFilter"
                                style="border-radius: 10px; border: 2px solid var(--border-gray); padding: 0.75rem;">
                            <option value="">All Status</option>
                            <option value="pending">Pending Review</option>
                            <option value="approved">Approved</option>
                            <option value="advisor_approved">Advisor Approved</option>
                            <option value="pending_coordinator_review">Endorsed to Subject Teacher</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>
                    
                    <!-- Group Filter -->
                    <div class="col-md-3">
                        <label for="groupFilter" class="form-label fw-semibold">
                            <i class="fas fa-users me-2"></i>Research Group
                        </label>
                        <select class="form-select" 
                                id="groupFilter"
                                style="border-radius: 10px; border: 2px solid var(--border-gray); padding: 0.75rem;">
                            <option value="">All Groups</option>
                            <?php
                            $groups = array_unique(array_column($documents, 'group_name'));
                            sort($groups);
                            foreach ($groups as $group): 
                                if (!empty($group)):
                            ?>
                                <option value="<?php echo htmlspecialchars($group); ?>">
                                    <?php echo htmlspecialchars($group); ?>
                                </option>
                            <?php 
                                endif;
                            endforeach; 
                            ?>
                        </select>
                    </div>
                    
                    <!-- Document Type Filter -->
                    <div class="col-md-2">
                        <label for="typeFilter" class="form-label fw-semibold">
                            <i class="fas fa-file-alt me-2"></i>Type
                        </label>
                        <select class="form-select" 
                                id="typeFilter"
                                style="border-radius: 10px; border: 2px solid var(--border-gray); padding: 0.75rem;">
                            <option value="">All Types</option>
                            <?php
                            $types = array_unique(array_column($documents, 'document_type'));
                            sort($types);
                            foreach ($types as $type): 
                                if (!empty($type)):
                            ?>
                                <option value="<?php echo htmlspecialchars($type); ?>">
                                    <?php echo htmlspecialchars($type); ?>
                                </option>
                            <?php 
                                endif;
                            endforeach; 
                            ?>
                        </select>
                    </div>
                    
                    <!-- Clear Filters Button -->
                    <div class="col-md-1">
                        <button type="button" 
                                class="btn btn-outline-secondary w-100" 
                                id="clearFilters"
                                style="border-radius: 10px; padding: 0.75rem;">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
                
                <!-- Results Count -->
                <div class="mt-3">
                    <small class="text-muted">
                        <span id="resultsCount"><?php echo count($documents); ?></span> document(s) found
                    </small>
                </div>
            </div>
            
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
                            <th>Feedback</th>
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
                                        <?php 
                                        $status_display = $doc['status'] ?? 'pending';
                                        if ($status_display === 'pending_coordinator_review') {
                                            echo 'Endorsed to Coordinator';
                                        } elseif ($status_display === 'advisor_approved') {
                                            echo 'Approved by Advisor - Pending Coordinator';
                                        } elseif ($status_display === 'approved') {
                                            echo 'APPROVED';
                                        } elseif ($status_display === 'coordinator_approved') {
                                            echo 'APPROVED';
                                        } elseif ($status_display === 'admin_review') {
                                            echo 'Approved by Coordinator';
                                        } elseif ($status_display === 'admin_approved') {
                                            echo 'FULLY APPROVED';
                                        } else {
                                            echo ucfirst($status_display);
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
                                            <small class="text-muted"><strong>Subject Teacher Feedback:</strong></small>
                                            <p class="mb-0 mt-1"><?php echo nl2br(htmlspecialchars($doc['coordinator_comments'])); ?></p>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($doc['rejection_reason'])): ?>
                                        <div class="rejection-feedback">
                                            <small class="text-muted"><strong>Rejection Reason:</strong></small>
                                            <p class="mb-0 mt-1"><?php echo nl2br(htmlspecialchars($doc['rejection_reason'])); ?></p>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if (empty($doc['coordinator_comments']) && empty($doc['rejection_reason'])): ?>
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
                                                View Google Drive Link
                                            </a>
                                        <?php endif; ?>
                                        
                                        <?php if (($doc['status'] ?? 'pending') === 'pending'): ?>
                                            <button type="button" 
                                                    class="action-btn btn-reject" 
                                                    title="Reject Document"
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#rejectModal"
                                                    data-document-id="<?php echo $doc['id']; ?>"
                                                    data-document-title="<?php echo htmlspecialchars($doc['title'] ?? 'Untitled Document'); ?>">
                                                Reject Document
                                            </button>
                                            
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="document_id" value="<?php echo $doc['id']; ?>">
                                                <input type="hidden" name="action" value="endorse_to_coordinator">
                                                <button type="submit" class="action-btn btn-endorse" title="Endorse Document" 
                                                        onclick="return confirm('Are you sure you want to endorse and approve this document?')">
                                                    Endorsed Document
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

    <!-- Reject Modal -->
    <div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="rejectModalLabel">
                        <i class="fas fa-times-circle me-2"></i>
                        Reject Document
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" id="rejectForm">
                    <div class="modal-body">
                        <input type="hidden" name="document_id" id="rejectDocumentId">
                        <input type="hidden" name="action" value="reject">
                        
                        <p>You are about to reject the document: <strong id="documentTitle"></strong></p>
                        
                        <div class="mb-3">
                            <label for="rejectionReason" class="form-label">Reason for Rejection <span class="text-danger">*</span></label>
                            <textarea class="form-control" 
                                      id="rejectionReason" 
                                      name="rejection_reason" 
                                      rows="4" 
                                      placeholder="Please provide a detailed reason for rejecting this document. This will help the students understand what needs to be improved."
                                      required></textarea>
                        </div>
                        
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Note:</strong> All students in the group will be notified about this rejection and the reason provided.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-times-circle me-2"></i>
                            Reject Document
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle reject modal
        document.addEventListener('DOMContentLoaded', function() {
            const rejectModal = document.getElementById('rejectModal');
            const rejectButtons = document.querySelectorAll('[data-bs-target="#rejectModal"]');
            
            rejectButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const documentId = this.getAttribute('data-document-id');
                    const documentTitle = this.getAttribute('data-document-title');
                    
                    document.getElementById('rejectDocumentId').value = documentId;
                    document.getElementById('documentTitle').textContent = documentTitle;
                });
            });
            
            // Clear form when modal is hidden
            rejectModal.addEventListener('hidden.bs.modal', function() {
                document.getElementById('rejectionReason').value = '';
            });

            // Search and Filter functionality
            const searchInput = document.getElementById('searchInput');
            const statusFilter = document.getElementById('statusFilter');
            const groupFilter = document.getElementById('groupFilter');
            const typeFilter = document.getElementById('typeFilter');
            const clearFiltersBtn = document.getElementById('clearFilters');
            const resultsCount = document.getElementById('resultsCount');
            const tableRows = document.querySelectorAll('.documents-table tbody tr');

            function filterTable() {
                const searchTerm = searchInput.value.toLowerCase();
                const statusValue = statusFilter.value.toLowerCase();
                const groupValue = groupFilter.value.toLowerCase();
                const typeValue = typeFilter.value.toLowerCase();
                
                let visibleCount = 0;

                tableRows.forEach(row => {
                    const cells = row.querySelectorAll('td');
                    if (cells.length === 0) return;

                    // Get text content from relevant cells
                    const documentTitle = cells[0].textContent.toLowerCase();
                    const groupName = cells[1].textContent.toLowerCase();
                    const researchTitle = cells[2].textContent.toLowerCase();
                    const submittedBy = cells[3].textContent.toLowerCase();
                    
                    // Get status from status badge
                    const statusBadge = cells[5].querySelector('.status-badge');
                    const status = statusBadge ? statusBadge.className.toLowerCase() : '';
                    
                    // Get document type from first cell small text
                    const typeElement = cells[0].querySelector('small');
                    const docType = typeElement ? typeElement.textContent.toLowerCase() : '';

                    // Check search term (searches in title, group name, research title, submitted by)
                    const matchesSearch = searchTerm === '' || 
                        documentTitle.includes(searchTerm) ||
                        groupName.includes(searchTerm) ||
                        researchTitle.includes(searchTerm) ||
                        submittedBy.includes(searchTerm);

                    // Check status filter
                    const matchesStatus = statusValue === '' || status.includes(`status-${statusValue}`);

                    // Check group filter
                    const matchesGroup = groupValue === '' || groupName.includes(groupValue);

                    // Check type filter
                    const matchesType = typeValue === '' || docType.includes(typeValue);

                    // Show/hide row based on all filters
                    if (matchesSearch && matchesStatus && matchesGroup && matchesType) {
                        row.style.display = '';
                        visibleCount++;
                    } else {
                        row.style.display = 'none';
                    }
                });

                // Update results count
                resultsCount.textContent = visibleCount;
            }

            // Add event listeners
            searchInput.addEventListener('input', filterTable);
            statusFilter.addEventListener('change', filterTable);
            groupFilter.addEventListener('change', filterTable);
            typeFilter.addEventListener('change', filterTable);

            // Clear filters functionality
            clearFiltersBtn.addEventListener('click', function() {
                searchInput.value = '';
                statusFilter.value = '';
                groupFilter.value = '';
                typeFilter.value = '';
                filterTable();
            });

            // Add some styling for better UX
            const style = document.createElement('style');
            style.textContent = `
                .search-filter-section .form-control:focus,
                .search-filter-section .form-select:focus {
                    border-color: var(--primary-blue);
                    box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
                }
                
                .search-filter-section .btn-outline-secondary {
                    border-color: var(--border-gray);
                    color: var(--text-muted);
                }
                
                .search-filter-section .btn-outline-secondary:hover {
                    background-color: var(--danger-color);
                    border-color: var(--danger-color);
                    color: white;
                }
                
                .form-label {
                    color: var(--text-dark);
                    margin-bottom: 0.5rem;
                }
            `;
            document.head.appendChild(style);
        });
    </script>
</body>
</html>
