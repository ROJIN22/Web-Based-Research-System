<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// First get the student's group_id and role
$stmt = $conn->prepare("
    SELECT gm.group_id, gm.role
    FROM group_members gm
    WHERE gm.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);
$group_id = $result ? $result['group_id'] : null;
$is_leader = $result && $result['role'] === 'leader';

// Get documents with more detailed information
$stmt = $conn->prepare("
    SELECT d.*, u.full_name as uploaded_by, d.document_type as type, d.coordinator_comments, d.rejection_reason
    FROM documents d
    LEFT JOIN users u ON d.user_id = u.id
    WHERE d.group_id = ?
    ORDER BY d.uploaded_at DESC
");
$stmt->execute([$group_id]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get title submissions for this group
$title_stmt = $conn->prepare("
    SELECT sts.*, u.full_name as submitted_by_name
    FROM student_title_submissions sts
    LEFT JOIN users u ON sts.submitted_by = u.id
    WHERE sts.group_id = ?
    ORDER BY sts.submission_order ASC
");
$title_stmt->execute([$group_id]);
$title_submissions = $title_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Documents - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --warning-orange: #f59e0b;
            --light-yellow: #f8fafc;
            --success-green: #10b981;
            --danger-red: #ef4444;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-color: #e2e8f0;
            --text-dark: #1e293b;
            --text-light: #64748b;
            --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
            --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1);
            --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--light-yellow) 100%);
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            color: var(--text-dark);
            line-height: 1.6;
        }

        .main-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
            position: relative;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--white);
            color: var(--primary-blue);
            text-decoration: none;
            border-radius: 12px;
            font-weight: 500;
            box-shadow: var(--shadow-md);
            border: 2px solid var(--primary-blue);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            margin-bottom: 2rem;
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .glass-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 24px;
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: var(--shadow-xl);
            padding: 2.5rem;
            position: relative;
            overflow: hidden;
        }

        .glass-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow));
        }

        .card-title {
            color: var(--text-dark);
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 2rem;
            position: relative;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .card-title i {
            color: var(--primary-blue);
            background: var(--light-blue);
            padding: 1rem;
            border-radius: 15px;
            font-size: 1.5rem;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--accent-yellow), var(--warning-orange));
            border: none;
            padding: 0.875rem 2rem;
            font-weight: 600;
            border-radius: 12px;
            color: var(--white);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: var(--shadow-md);
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            background: linear-gradient(135deg, var(--warning-orange), var(--accent-yellow));
            color: var(--white);
        }

        .table-container {
            background: var(--white);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-color);
        }

        .table {
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table thead th {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--white);
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.875rem;
            letter-spacing: 0.5px;
            padding: 1.25rem 1.5rem;
            border: none;
            position: relative;
        }

        .table thead th:first-child {
            border-top-left-radius: 20px;
        }

        .table thead th:last-child {
            border-top-right-radius: 20px;
        }

        .table tbody tr {
            transition: all 0.3s ease;
            border-bottom: 1px solid var(--border-color);
        }

        .table tbody tr:hover {
            background: linear-gradient(135deg, var(--light-blue), var(--light-yellow));
            transform: scale(1.01);
        }

        .table tbody tr:last-child {
            border-bottom: none;
        }

        .table tbody td {
            padding: 1.25rem 1.5rem;
            vertical-align: middle;
            border: none;
            color: var(--text-dark);
            font-weight: 500;
        }

        .document-type {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: linear-gradient(135deg, var(--light-blue), var(--light-yellow));
            border-radius: 10px;
            font-weight: 600;
            color: var(--primary-blue);
            border: 1px solid var(--primary-blue);
        }

        .uploaded-by {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
            color: var(--text-dark);
        }

        .uploaded-by i {
            color: var(--primary-blue);
            background: var(--light-blue);
            padding: 0.5rem;
            border-radius: 8px;
            font-size: 0.875rem;
        }

        .badge {
            padding: 0.5rem 1rem;
            font-weight: 600;
            border-radius: 10px;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .bg-success {
            background: linear-gradient(135deg, var(--success-green), #059669) !important;
            color: var(--white);
        }

        .bg-warning {
            background: linear-gradient(135deg, var(--accent-yellow), var(--warning-orange)) !important;
            color: var(--white);
        }

        .bg-danger {
            background: linear-gradient(135deg, var(--danger-red), #dc2626) !important;
            color: var(--white);
        }

        .btn-info {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            border: none;
            color: var(--white);
            padding: 0.5rem 1rem;
            border-radius: 8px;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-info:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            background: linear-gradient(135deg, var(--secondary-blue), var(--primary-blue));
            color: var(--white);
        }

        .alert {
            background: linear-gradient(135deg, var(--light-blue), var(--light-yellow));
            border: 2px solid var(--primary-blue);
            border-radius: 15px;
            padding: 1.5rem;
            color: var(--text-dark);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .alert i {
            color: var(--primary-blue);
            font-size: 1.25rem;
        }

        .document-title {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.25rem;
        }

        .document-subtitle {
            font-size: 0.875rem;
            color: var(--text-light);
        }

        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }
            
            .glass-card {
                padding: 1.5rem;
            }
            
            .table-responsive {
                border-radius: 15px;
            }
        }

        /* Modal fixes for clicking and brightness issues */
        .modal-backdrop {
            z-index: 1040 !important;
        }
        
        .modal {
            z-index: 1050 !important;
        }
        
        .modal-dialog {
            z-index: 1060 !important;
        }
        
        /* Ensure buttons are clickable */
        .btn {
            position: relative;
            z-index: 1;
        }
        
        /* Fix modal backdrop opacity */
        .modal-backdrop.show {
            opacity: 0.5 !important;
        }
        
        /* Ensure modal content is bright and visible */
        .modal-content {
            background-color: #ffffff !important;
            opacity: 1 !important;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3) !important;
        }
        
        /* Fix button brightness */
        .btn-warning {
            background-color: #ffc107 !important;
            border-color: #ffc107 !important;
            color: #000 !important;
            opacity: 1 !important;
        }
        
        .btn-warning:hover {
            background-color: #e0a800 !important;
            border-color: #d39e00 !important;
            color: #000 !important;
        }
            
        /* Additional modal fixes for better interaction */
        .modal-backdrop {
            z-index: 1040 !important;
            background-color: rgba(0, 0, 0, 0.5) !important;
        }
        
        .modal {
            z-index: 1055 !important;
            background: none !important;
        }
        
        .modal-dialog {
            z-index: 1060 !important;
            margin: 1.75rem auto !important;
        }
        
        .modal-content {
            background-color: #ffffff !important;
            opacity: 1 !important;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3) !important;
            border: none !important;
            border-radius: 15px !important;
        }
        
        /* Ensure all buttons are fully clickable */
        .btn {
            position: relative !important;
            z-index: 10 !important;
            pointer-events: auto !important;
        }
        
        /* Fix table container z-index */
        .table-responsive {
            position: relative;
            z-index: 1;
        }
        
        /* Ensure modal header and footer are bright */
        .modal-header, .modal-footer {
            background-color: #f8f9fa !important;
            border-color: #dee2e6 !important;
        }
        
        /* Fix modal body */
        .modal-body {
            background-color: #ffffff !important;
            color: #212529 !important;
        }
        
        /* Override any glass-card effects on modal */
        .modal .glass-card {
            background: #ffffff !important;
            backdrop-filter: none !important;
        }
        
        /* Ensure close button works - COMPLETE FIX */
        .btn-close {
            z-index: 1070 !important;
            opacity: 1 !important;
            position: relative !important;
            pointer-events: auto !important;
            background: none !important;
            border: none !important;
            font-size: 1.25rem !important;
            width: 1em !important;
            height: 1em !important;
            padding: 0.25em 0.25em !important;
            color: #000 !important;
            background: transparent url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23000'%3e%3cpath d='m.235 1.027 1.027-.235 6.738 6.738 6.738-6.738 1.027.235-6.738 6.738 6.738 6.738-1.027.235-6.738-6.738-6.738 6.738-1.027-.235 6.738-6.738-6.738-6.738z'/%3e%3c/svg%3e") center/1em auto no-repeat !important;
        }
        
        .btn-close:hover {
            opacity: 0.75 !important;
        }
        
        .btn-close:focus {
            outline: 0 !important;
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25) !important;
            opacity: 1 !important;
        }
        
        /* Fix modal header to ensure close button is accessible */
        .modal-header {
            display: flex !important;
            flex-shrink: 0 !important;
            align-items: center !important;
            justify-content: space-between !important;
            padding: 1rem 1rem !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-top-left-radius: calc(0.3rem - 1px) !important;
            border-top-right-radius: calc(0.3rem - 1px) !important;
        }
        
        /* Ensure modal is properly layered */
        .modal {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            z-index: 1055 !important;
            display: none !important;
            width: 100% !important;
            height: 100% !important;
            overflow-x: hidden !important;
            overflow-y: auto !important;
            outline: 0 !important;
        }
        
        .modal.show {
            display: block !important;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>

        <div class="glass-card">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h4 class="card-title mb-0">
                    <i class="fas fa-file-alt"></i>
                    Research Documents & Titles
                </h4>
                <?php if ($is_leader): ?>
                    
                <?php else: ?>
                    <div class="alert alert-warning mb-0 py-2 px-3">
                        <i class="fas fa-info-circle me-2"></i>
                        <small>Only group leaders can upload documents</small>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Title Submissions Section -->
            <?php if (!empty($title_submissions)): ?>
                <div class="mb-5">
                    <h5 class="mb-3">
                        <i class="fas fa-heading text-primary me-2"></i>
                        Research Title Submissions
                    </h5>
                    <div class="table-container">
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th><i class="fas fa-hashtag me-2"></i>Order</th>
                                        <th><i class="fas fa-heading me-2"></i>Research Title</th>
                                        <th><i class="fas fa-calendar me-2"></i>Submitted</th>
                                        <th><i class="fas fa-check-circle me-2"></i>Status</th>
                                        <th><i class="fas fa-user me-2"></i>Submitted By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($title_submissions as $title): ?>
                                        <tr>
                                            <td>
                                                <span class="badge bg-primary"><?php echo $title['submission_order']; ?></span>
                                            </td>
                                            <td>
                                                <div class="document-title"><?php echo htmlspecialchars($title['title']); ?></div>
                                                <div class="document-subtitle">Research Title</div>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <i class="fas fa-calendar-alt text-primary"></i>
                                                    <?php echo date('M j, Y', strtotime($title['created_at'])); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?php
                                                $status = $title['approval_status'] ?? 'pending';
                                                $status_class = '';
                                                $status_text = '';
                                                $status_icon = '';
                                                
                                                switch ($status) {
                                                    case 'coordinator_approved':
                                                        $status_class = 'bg-success';
                                                        $status_text = 'APPROVED BY SUBJECT TEACHER';
                                                        $status_icon = 'fas fa-check-circle';
                                                        break;
                                                    case 'coordinator_rejected':
                                                        $status_class = 'bg-danger';
                                                        $status_text = 'REJECTED BY SUBJECT TEACHER';
                                                        $status_icon = 'fas fa-times-circle';
                                                        break;
                                                    case 'pending':
                                                    default:
                                                        $status_class = 'bg-warning';
                                                        $status_text = 'PENDING SUBJECT TEACHER REVIEW';
                                                        $status_icon = 'fas fa-clock';
                                                        break;
                                                }
                                                ?>
                                                <span class="badge <?php echo $status_class; ?>">
                                                    <i class="<?php echo $status_icon; ?> me-1"></i>
                                                    <?php echo $status_text; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="uploaded-by">
                                                    <i class="fas fa-user"></i>
                                                    <?php echo htmlspecialchars($title['submitted_by_name'] ?? 'Unknown'); ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Documents Section -->
            <div class="mb-3">
                <h5 class="mb-3">
                    <i class="fas fa-file-alt text-primary me-2"></i>
                    Research Documents
                </h5>
            </div>
            
            <?php if (!empty($documents)): ?>
                <div class="table-container">
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th><i class="fas fa-file-text me-2"></i>Document Title</th>
                                    <th><i class="fas fa-tag me-2"></i>Document Type</th>
                                    <th><i class="fas fa-calendar me-2"></i>Date</th>
                                    <th><i class="fas fa-check-circle me-2"></i>Status</th>
                                    <th><i class="fas fa-cog me-2"></i>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($documents as $doc): ?>
                                    <tr>
                                        <td>
                                            <div class="document-title"><?php echo htmlspecialchars($doc['title']); ?></div>
                                            <div class="document-subtitle">Research Document</div>
                                        </td>
                                        <td>
                                            <span class="document-type">
                                                <i class="fas fa-file-alt"></i>
                                                <?php echo htmlspecialchars($doc['document_type'] ?? $doc['type'] ?? 'Document'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <i class="fas fa-calendar-alt text-primary"></i>
                                                <?php echo date('M j, Y', strtotime($doc['uploaded_at'])); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php
                                            $status = $doc['status'] ?? 'pending';
                                            $status_class = '';
                                            $status_text = '';
                                            $status_icon = '';
                                            
                                            switch ($status) {
                                                case 'approved':
                                                    $status_class = 'bg-success';
                                                    $status_text = 'APPROVED';
                                                    $status_icon = 'fas fa-check-circle';
                                                    break;
                                                case 'rejected':
                                                    $status_class = 'bg-danger';
                                                    $status_text = 'REJECTED';
                                                    $status_icon = 'fas fa-times-circle';
                                                    break;
                                                case 'pending_advisor_review':
                                                    $status_class = 'bg-info';
                                                    $status_text = 'PENDING ADVISOR REVIEW';
                                                    $status_icon = 'fas fa-clock';
                                                    break;
                                                case 'pending_coordinator_review':
                                                    $status_class = 'bg-warning';
                                                    $status_text = 'PENDING COORDINATOR REVIEW';
                                                    $status_icon = 'fas fa-clock';
                                                    break;
                                                case 'advisor_approved':
                                                    $status_class = 'bg-primary';
                                                    $status_text = 'ADVISOR APPROVED';
                                                    $status_icon = 'fas fa-check';
                                                    break;
                                                default:
                                                    $status_class = 'bg-warning';
                                                    $status_text = 'PENDING';
                                                    $status_icon = 'fas fa-clock';
                                                    break;
                                            }
                                            ?>
                                            <span class="badge <?php echo $status_class; ?> d-flex align-items-center gap-1">
                                                <i class="<?php echo $status_icon; ?>"></i>
                                                <?php echo $status_text; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-2 flex-wrap">
                                                <a href="<?php echo htmlspecialchars($doc['drive_link'] ?? $doc['file_path']); ?>" 
                                                   class="btn btn-info btn-sm" target="_blank" 
                                                   title="Open in Google Drive">
                                                    <i class="fab fa-google-drive"></i>
                                                    View
                                                </a>
                                                <?php if (!empty($doc['advisor_comments']) || !empty($doc['rejection_reason']) || !empty($doc['coordinator_comments'])): ?>
                                                    <button type="button" class="btn btn-warning btn-sm" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#commentsModal<?php echo $doc['id']; ?>"
                                                            title="View Comments">
                                                        <i class="fas fa-comments"></i>
                                                        Comments
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-secondary btn-sm" disabled
                                                            title="No comments available">
                                                        <i class="fas fa-comments"></i>
                                                        No Comments
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Comments Modals -->
                <?php foreach ($documents as $doc): ?>
                    <?php if (!empty($doc['coordinator_comments']) || !empty($doc['rejection_reason']) || !empty($doc['advisor_comments'])): ?>
                        <div class="modal fade" id="commentsModal<?php echo $doc['id']; ?>" tabindex="-1" aria-labelledby="commentsModalLabel<?php echo $doc['id']; ?>" aria-hidden="true">
                            <div class="modal-dialog modal-lg">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="commentsModalLabel<?php echo $doc['id']; ?>">
                                            <i class="fas fa-comments me-2"></i>
                                            Advisor Comments
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="document-info mb-3">
                                            <h6 class="text-muted">Document: <?php echo htmlspecialchars($doc['title']); ?></h6>
                                            <small class="text-muted">Type: <?php echo htmlspecialchars($doc['document_type'] ?? $doc['type'] ?? 'Document'); ?></small>
                                        </div>
                                        <div class="alert alert-info">
                                            <h6><i class="fas fa-user-tie me-2"></i>Subject Teacher Feedback:</h6>
                                            <div class="alert alert-info">
                                                <?php echo nl2br(htmlspecialchars($doc['coordinator_comments'] ?? '')); ?>
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <h6><i class="fas fa-user-graduate me-2"></i>Advisor Feedback:</h6>
                                            <div class="alert alert-warning">
                                                <?php echo nl2br(htmlspecialchars($doc['rejection_reason'] ?? '')); ?>
                                            </div>
                                        </div>
                                        <?php if (empty($doc['coordinator_comments']) && empty($doc['rejection_reason'])): ?>
                                            <p class="text-muted">No feedback available yet.</p>
                                        <?php endif; ?>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                            <i class="fas fa-times me-1"></i>Close
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="alert">
                    <i class="fas fa-info-circle"></i>
                    <div>
                        <strong>No documents available.</strong><br>
                        <small>Upload your first research document to get started.</small>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Additional JavaScript to ensure modal close functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Get all close buttons
            const closeButtons = document.querySelectorAll('.btn-close');
            const modalCloseButtons = document.querySelectorAll('[data-bs-dismiss="modal"]');
            
            // Add click event listeners to all close buttons
            closeButtons.forEach(function(button) {
                button.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    
                    // Find the closest modal
                    const modal = button.closest('.modal');
                    if (modal) {
                        // Use Bootstrap's modal instance to hide
                        const modalInstance = bootstrap.Modal.getInstance(modal) || new bootstrap.Modal(modal);
                        modalInstance.hide();
                    }
                });
            });
            
            // Add click event listeners to all modal close buttons
            modalCloseButtons.forEach(function(button) {
                button.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    
                    // Find the closest modal
                    const modal = button.closest('.modal');
                    if (modal) {
                        // Use Bootstrap's modal instance to hide
                        const modalInstance = bootstrap.Modal.getInstance(modal) || new bootstrap.Modal(modal);
                        modalInstance.hide();
                    }
                });
            });
            
            // Add escape key functionality
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    const openModal = document.querySelector('.modal.show');
                    if (openModal) {
                        const modalInstance = bootstrap.Modal.getInstance(openModal);
                        if (modalInstance) {
                            modalInstance.hide();
                        }
                    }
                }
            });
            
            // Add backdrop click functionality
            document.addEventListener('click', function(e) {
                if (e.target.classList.contains('modal')) {
                    const modalInstance = bootstrap.Modal.getInstance(e.target);
                    if (modalInstance) {
                        modalInstance.hide();
                    }
                }
            });
        });
    </script>
</body>
</html>
