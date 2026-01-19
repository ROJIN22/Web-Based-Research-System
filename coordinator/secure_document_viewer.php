<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/session_tracker.php');
require_once('../includes/page_visit_tracker.php');

if (isset($_SESSION['user_id'])) {
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
    
    // Mark this page as visited
    $visitTracker = new PageVisitTracker($conn);
    $visitTracker->markPageVisited($_SESSION['user_id'], 'secure_document_viewer');
}

// Get and validate parameters
$document_id = isset($_GET['doc_id']) ? intval($_GET['doc_id']) : 0;
$group_id = isset($_GET['group_id']) ? intval($_GET['group_id']) : 0;

if (!$document_id || !$group_id) {
    header("Location: dashboard.php");
    exit;
}

// Get current coordinator's information and course assignment
$stmt = $conn->prepare("SELECT full_name, coordinator_course FROM users WHERE id = ? AND role = 'coordinator'");
$stmt->execute([$_SESSION['user_id']]);
$coordinator_data = $stmt->fetch(PDO::FETCH_ASSOC);
$coordinator_course = $coordinator_data['coordinator_course'] ?? null;

// Verify access: Check if document belongs to a group in coordinator's course
$access_query = "
    SELECT d.*, rg.group_name, rg.research_title,
           CONCAT(u.first_name, ' ', u.last_name) as student_name,
           u.student_id, c.course_code, c.course_name
    FROM documents d
    JOIN research_groups rg ON d.group_id = rg.id
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u ON gm.user_id = u.id
    JOIN courses c ON u.course_id = c.id
    WHERE d.id = ? AND d.group_id = ? AND c.course_code = ?
";

$stmt = $conn->prepare($access_query);
$stmt->execute([$document_id, $group_id, 'BSIS']); // Hardcoded to BSIS as per existing logic
$document = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$document) {
    // Access denied - document not found or not authorized
    header("Location: dashboard.php?error=access_denied");
    exit;
}

// Log document access for security audit
$audit_stmt = $conn->prepare("
    INSERT INTO document_access_log (document_id, accessed_by, access_time, access_type, ip_address) 
    VALUES (?, ?, NOW(), 'secure_view', ?)
");
$audit_stmt->execute([$document_id, $_SESSION['user_id'], $_SERVER['REMOTE_ADDR'] ?? 'unknown']);

// Handle status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $new_status = $_POST['status'] ?? 'pending';
    $comments = $_POST['comments'] ?? '';
    $rejection_reason = $_POST['rejection_reason'] ?? '';

    try {
        if ($new_status === 'approved') {
            $stmt = $conn->prepare("UPDATE documents SET status = ?, coordinator_comments = ?, rejection_reason = NULL, approved_by = ?, approved_date = NOW() WHERE id = ?");
            $stmt->execute([$new_status, $comments, $_SESSION['user_id'], $document_id]);
        } elseif ($new_status === 'rejected') {
            $stmt = $conn->prepare("UPDATE documents SET status = ?, coordinator_comments = NULL, rejection_reason = ?, approved_by = ?, approved_date = NOW() WHERE id = ?");
            $stmt->execute([$new_status, $rejection_reason, $_SESSION['user_id'], $document_id]);
        } else {
            $stmt = $conn->prepare("UPDATE documents SET status = ?, coordinator_comments = ?, rejection_reason = NULL WHERE id = ?");
            $stmt->execute([$new_status, $comments, $document_id]);
        }
        
        // Refresh document data
        $stmt = $conn->prepare($access_query);
        $stmt->execute([$document_id, $group_id, 'BSIS']);
        $document = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $success_message = "Document status updated successfully.";
    } catch (Exception $e) {
        $error_message = "Error updating document status: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Document Viewer - <?php echo htmlspecialchars($document['title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1E40AF;
            --light-blue: #e6f3ff;
            --yellow: #ffd700;
            --white: #ffffff;
            --text-dark: #333333;
            --text-muted: #666666;
            --shadow: 0 2px 10px rgba(0, 102, 204, 0.1);
            --danger-red: #dc3545;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--white) 100%);
            min-height: 100vh;
            color: var(--text-dark);
        }

        .secure-header {
            background: var(--primary-blue);
            color: white;
            padding: 1rem 0;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .secure-badge {
            background: var(--danger-red);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .document-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        .document-card {
            background: white;
            border-radius: 15px;
            box-shadow: var(--shadow);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .document-header {
            background: var(--primary-blue);
            color: white;
            padding: 1.5rem;
        }

        .document-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .document-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            font-size: 0.9rem;
            opacity: 0.9;
        }

        .document-content {
            padding: 2rem;
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-weight: 600;
            font-size: 0.85rem;
            text-transform: uppercase;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
        }

        .status-approved {
            background: #d1edff;
            color: #0c5460;
        }

        .status-rejected {
            background: #f8d7da;
            color: #721c24;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }

        .btn-secure {
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
        }

        .btn-back {
            background: var(--text-muted);
            color: white;
        }

        .btn-back:hover {
            background: var(--text-dark);
            color: white;
        }

        .btn-download {
            background: var(--primary-blue);
            color: white;
        }

        .btn-download:hover {
            background: #1e3a8a;
            color: white;
        }

        .review-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-top: 2rem;
        }

        .alert-secure {
            background: linear-gradient(135deg, var(--danger-red), #e74c3c);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 2rem;
        }

        .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(30, 64, 175, 0.25);
        }

        .btn-primary {
            background: var(--primary-blue);
            border-color: var(--primary-blue);
        }

        .btn-primary:hover {
            background: #1e3a8a;
            border-color: #1e3a8a;
        }

        @media (max-width: 768px) {
            .document-meta {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Secure Header -->
    <div class="secure-header">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="mb-0">
                        <i class="fas fa-shield-alt me-2"></i>
                        Secure Document Viewer
                    </h4>
                </div>
                <div class="secure-badge">
                    <i class="fas fa-lock"></i>
                    RESTRICTED ACCESS
                </div>
            </div>
        </div>
    </div>

    <div class="document-container">
        <!-- Security Alert -->
        <div class="alert alert-secure">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <strong>Security Notice:</strong> This is a secure document viewing session. You can only access the selected document. All access is logged for security purposes.
        </div>

        <?php if (isset($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <!-- Document Card -->
        <div class="document-card">
            <div class="document-header">
                <div class="document-title">
                    <?php echo htmlspecialchars($document['title']); ?>
                </div>
                <div class="document-meta">
                    <span><i class="fas fa-file-alt me-1"></i><?php echo htmlspecialchars($document['document_type']); ?></span>
                    <span><i class="fas fa-users me-1"></i><?php echo htmlspecialchars($document['group_name']); ?></span>
                    <span><i class="fas fa-user me-1"></i><?php echo htmlspecialchars($document['student_name']); ?> (<?php echo htmlspecialchars($document['student_id']); ?>)</span>
                    <span><i class="fas fa-calendar me-1"></i><?php echo date('M j, Y', strtotime($document['submission_date'])); ?></span>
                </div>
            </div>

            <div class="document-content">
                <div class="row">
                    <div class="col-md-8">
                        <h5>Document Information</h5>
                        
                        <?php if ($document['description']): ?>
                            <div class="mb-3">
                                <strong>Description:</strong>
                                <p class="mb-0 text-muted"><?php echo htmlspecialchars($document['description']); ?></p>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <strong>Research Title:</strong>
                            <p class="mb-0 text-muted"><?php echo htmlspecialchars($document['research_title']); ?></p>
                        </div>

                        <div class="mb-3">
                            <strong>Course:</strong>
                            <p class="mb-0 text-muted"><?php echo htmlspecialchars($document['course_name']); ?> (<?php echo htmlspecialchars($document['course_code']); ?>)</p>
                        </div>

                        <?php if ($document['coordinator_comments']): ?>
                            <div class="mb-3">
                                <strong>Coordinator Comments:</strong>
                                <p class="mb-0 text-muted"><?php echo htmlspecialchars($document['coordinator_comments']); ?></p>
                            </div>
                        <?php endif; ?>

                        <?php if ($document['rejection_reason']): ?>
                            <div class="mb-3">
                                <strong class="text-danger">Rejection Reason:</strong>
                                <p class="mb-0 text-danger"><?php echo htmlspecialchars($document['rejection_reason']); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="text-center">
                            <h6>Current Status</h6>
                            <span class="status-badge status-<?php echo $document['status']; ?>">
                                <?php echo ucfirst($document['status']); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="action-buttons">
                    <a href="secure_document_selector.php?group_id=<?php echo $document['group_id']; ?>" class="btn-secure btn-back">
                        <i class="fas fa-arrow-left"></i>
                        Back to Selection
                    </a>
                    <a href="dashboard.php" class="btn-secure btn-back">
                        <i class="fas fa-home"></i>
                        Dashboard
                    </a>
                    
                    <?php if ($document['file_path']): ?>
                        <a href="<?php echo htmlspecialchars($document['file_path']); ?>" 
                           class="btn-secure btn-download" target="_blank">
                            <i class="fas fa-download"></i>
                            Download Document
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Review Section -->
                <div class="review-section">
                    <h5><i class="fas fa-edit me-2"></i>Review Document</h5>
                    <form method="POST">
                        <input type="hidden" name="update_status" value="1">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="status" class="form-label fw-bold">Status</label>
                                    <select name="status" id="status" class="form-select" required onchange="toggleReasonField()">
                                        <option value="pending" <?php echo $document['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                        <option value="approved" <?php echo $document['status'] === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                        <option value="rejected" <?php echo $document['status'] === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3" id="commentsField">
                            <label for="comments" class="form-label fw-bold">Comments</label>
                            <textarea name="comments" id="comments" class="form-control" rows="3" 
                                      placeholder="Add your comments here..."><?php echo htmlspecialchars($document['coordinator_comments'] ?? ''); ?></textarea>
                        </div>

                        <div class="mb-3" id="rejectionField" style="display: none;">
                            <label for="rejection_reason" class="form-label fw-bold text-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>Reason for Rejection
                            </label>
                            <textarea name="rejection_reason" id="rejection_reason" class="form-control" rows="4" 
                                      placeholder="Please provide a detailed reason for rejecting this document..."><?php echo htmlspecialchars($document['rejection_reason'] ?? ''); ?></textarea>
                            <div class="form-text text-danger">
                                <i class="fas fa-info-circle me-1"></i>
                                This reason will be visible to the student and advisor.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i> Update Status
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleReasonField() {
            const status = document.getElementById('status').value;
            const rejectionField = document.getElementById('rejectionField');
            const commentsField = document.getElementById('commentsField');
            
            if (status === 'rejected') {
                rejectionField.style.display = 'block';
                commentsField.style.display = 'none';
                document.getElementById('rejection_reason').required = true;
                document.getElementById('comments').required = false;
            } else {
                rejectionField.style.display = 'none';
                commentsField.style.display = 'block';
                document.getElementById('rejection_reason').required = false;
                document.getElementById('comments').required = false;
            }
        }

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            toggleReasonField();
        });

        // Prevent right-click context menu for security
        document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
        });

        // Disable certain keyboard shortcuts for security
        document.addEventListener('keydown', function(e) {
            // Disable F12, Ctrl+Shift+I, Ctrl+U, Ctrl+S
            if (e.key === 'F12' || 
                (e.ctrlKey && e.shiftKey && e.key === 'I') ||
                (e.ctrlKey && e.key === 'u') ||
                (e.ctrlKey && e.key === 's')) {
                e.preventDefault();
            }
        });

        // Session timeout warning
        let sessionTimeout = setTimeout(function() {
            alert('Your secure session will expire in 5 minutes. Please save any changes.');
        }, 25 * 60 * 1000); // 25 minutes (assuming 30-minute session)
    </script>
</body>
</html>