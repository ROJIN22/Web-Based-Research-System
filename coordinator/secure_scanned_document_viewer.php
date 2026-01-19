<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/session_tracker.php');

// Verify CSRF token and document ID
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || 
    !isset($_POST['csrf_token']) || 
    !isset($_POST['document_id']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    header("Location: secure_scanned_document_selector.php");
    exit;
}

$document_id = (int)$_POST['document_id'];

// Store the document ID in session for secure access
$_SESSION['secure_scanned_document_id'] = $document_id;
$_SESSION['secure_scanned_document_access_time'] = time();

if (isset($_SESSION['user_id'])) {
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get coordinator information
$coordinator_stmt = $conn->prepare("SELECT full_name, coordinator_course FROM users WHERE id = ? AND role = 'coordinator'");
$coordinator_stmt->execute([$_SESSION['user_id']]);
$coordinator = $coordinator_stmt->fetch(PDO::FETCH_ASSOC);

if (!$coordinator) {
    header("Location: dashboard.php");
    exit;
}

// Verify document access and get document details
$document_query = "SELECT d.*, u.full_name as submitter_name, u.student_id, 
                          rg.group_name, rg.id as group_id,
                          c.course_code, c.course_name
                  FROM documents d 
                  LEFT JOIN users u ON d.submitted_by = u.id 
                  LEFT JOIN research_groups rg ON d.group_id = rg.id
                  LEFT JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
                  LEFT JOIN users leader ON gm.user_id = leader.id
                  LEFT JOIN courses c ON leader.course_id = c.id
                  WHERE d.id = ? AND d.submission_type = 'scanned' AND c.course_code = 'BSIS'";

$document_stmt = $conn->prepare($document_query);
$document_stmt->execute([$document_id]);
$document = $document_stmt->fetch(PDO::FETCH_ASSOC);

if (!$document) {
    header("Location: secure_scanned_document_selector.php");
    exit;
}

// Log document access
try {
    $log_stmt = $conn->prepare("INSERT INTO document_access_log (document_id, user_id, access_time, access_type) VALUES (?, ?, NOW(), 'scanned_view')");
    $log_stmt->execute([$document_id, $_SESSION['user_id']]);
} catch (Exception $e) {
    error_log("Failed to log document access: " . $e->getMessage());
}

// Handle status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $new_status = $_POST['status'];
    $comments = $_POST['comments'] ?? '';
    
    try {
        $update_stmt = $conn->prepare("UPDATE documents SET status = ?, coordinator_comments = ?, coordinator_approval_date = NOW() WHERE id = ?");
        $update_stmt->execute([$new_status, $comments, $document_id]);
        
        // Log the status update
        $log_stmt = $conn->prepare("INSERT INTO document_status_log (document_id, user_id, old_status, new_status, comments, updated_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $log_stmt->execute([$document_id, $_SESSION['user_id'], $document['status'], $new_status, $comments]);
        
        $success_message = "Document status updated successfully.";
        $document['status'] = $new_status;
        
    } catch (Exception $e) {
        $error_message = "Failed to update document status: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Scanned Document Viewer - <?php echo htmlspecialchars($document['title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --royal-blue: #1e3a8a;
            --bright-yellow: #fbbf24;
            --text-dark: #1f2937;
            --text-gray: #6b7280;
            --bg-light: #f8fafc;
            --border-light: #e5e7eb;
            --success-green: #10b981;
            --warning-orange: #f59e0b;
            --danger-red: #ef4444;
        }

        body {
            background: linear-gradient(135deg, var(--bg-light) 0%, #e0e7ff 100%);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100vh;
            margin: 0;
            padding: 0;
        }

        .secure-header {
            background: linear-gradient(135deg, var(--danger-red) 0%, #dc2626 100%);
            color: white;
            padding: 1rem 0;
            box-shadow: 0 2px 10px rgba(239, 68, 68, 0.2);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .secure-header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 1rem;
        }

        .secure-title {
            font-size: 1.25rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .secure-warning {
            font-size: 0.9rem;
            opacity: 0.9;
        }

        .document-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        .document-info-card {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--border-light);
            margin-bottom: 2rem;
        }

        .document-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--border-light);
        }

        .document-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem;
            background: var(--bg-light);
            border-radius: 8px;
        }

        .meta-item i {
            color: var(--royal-blue);
            width: 20px;
        }

        .meta-label {
            font-weight: 600;
            color: var(--text-dark);
        }

        .meta-value {
            color: var(--text-gray);
        }

        .status-section {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--border-light);
            margin-bottom: 2rem;
        }

        .current-status {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.9rem;
        }

        .status-pending_advisor_review,
        .status-pending_coordinator_review {
            background: #fef3c7;
            color: #92400e;
        }

        .status-approved {
            background: #d1fae5;
            color: #065f46;
        }

        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
        }

        .document-viewer {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--border-light);
            margin-bottom: 2rem;
            text-align: center;
        }

        .file-icon {
            font-size: 4rem;
            color: var(--royal-blue);
            margin-bottom: 1rem;
        }

        .download-btn {
            background: var(--royal-blue);
            color: white;
            border: none;
            padding: 1rem 2rem;
            border-radius: 8px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
        }

        .download-btn:hover {
            background: #1e40af;
            color: white;
            transform: translateY(-1px);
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
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border: none;
        }

        .btn-back {
            background: var(--text-gray);
            color: white;
        }

        .btn-back:hover {
            background: #4b5563;
            color: white;
        }

        .btn-dashboard {
            background: var(--royal-blue);
            color: white;
        }

        .btn-dashboard:hover {
            background: #1e40af;
            color: white;
        }

        .status-update-form {
            margin-top: 2rem;
            padding: 1.5rem;
            background: var(--bg-light);
            border-radius: 8px;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
            display: block;
        }

        .form-control {
            border: 1px solid var(--border-light);
            border-radius: 6px;
            padding: 0.75rem;
            width: 100%;
        }

        .btn-update {
            background: var(--success-green);
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 6px;
            font-weight: 600;
        }

        .btn-update:hover {
            background: #059669;
        }

        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #10b981;
        }

        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #ef4444;
        }

        /* Security measures */
        .no-select {
            -webkit-user-select: none;
            -moz-user-select: none;
            -ms-user-select: none;
            user-select: none;
        }

        @media (max-width: 768px) {
            .secure-header-content {
                flex-direction: column;
                gap: 0.5rem;
                text-align: center;
            }

            .document-meta {
                grid-template-columns: 1fr;
            }

            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body class="no-select">
    <div class="secure-header">
        <div class="secure-header-content">
            <div class="secure-title">
                <i class="fas fa-shield-alt"></i>
                SECURE DOCUMENT VIEWER
            </div>
            <div class="secure-warning">
                <i class="fas fa-exclamation-triangle"></i>
                Restricted Access Mode - Single Document View Only
            </div>
        </div>
    </div>

    <div class="document-container">
        <?php if (isset($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
            </div>
        <?php endif; ?>

        <div class="document-info-card">
            <div class="document-title">
                <i class="fas fa-file-alt"></i>
                <?php echo htmlspecialchars($document['title']); ?>
            </div>

            <div class="document-meta">
                <div class="meta-item">
                    <i class="fas fa-user"></i>
                    <div>
                        <div class="meta-label">Submitted By</div>
                        <div class="meta-value"><?php echo htmlspecialchars($document['submitter_name'] ?? 'Unknown'); ?></div>
                    </div>
                </div>
                <div class="meta-item">
                    <i class="fas fa-users"></i>
                    <div>
                        <div class="meta-label">Research Group</div>
                        <div class="meta-value"><?php echo htmlspecialchars($document['group_name'] ?? 'N/A'); ?></div>
                    </div>
                </div>
                <div class="meta-item">
                    <i class="fas fa-id-card"></i>
                    <div>
                        <div class="meta-label">Student ID</div>
                        <div class="meta-value"><?php echo htmlspecialchars($document['student_id'] ?? 'N/A'); ?></div>
                    </div>
                </div>
                <div class="meta-item">
                    <i class="fas fa-calendar"></i>
                    <div>
                        <div class="meta-label">Submission Date</div>
                        <div class="meta-value"><?php echo date('M d, Y g:i A', strtotime($document['submission_date'])); ?></div>
                    </div>
                </div>
                <div class="meta-item">
                    <i class="fas fa-graduation-cap"></i>
                    <div>
                        <div class="meta-label">Course</div>
                        <div class="meta-value"><?php echo htmlspecialchars($document['course_code'] ?? 'BSIS'); ?></div>
                    </div>
                </div>
                <div class="meta-item">
                    <i class="fas fa-scanner"></i>
                    <div>
                        <div class="meta-label">Document Type</div>
                        <div class="meta-value">Scanned Document</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="status-section">
            <h4><i class="fas fa-info-circle"></i> Document Status</h4>
            <div class="current-status status-<?php echo $document['status']; ?>">
                <i class="fas fa-circle"></i>
                <?php echo ucfirst(str_replace('_', ' ', $document['status'])); ?>
            </div>

            <form method="POST" class="status-update-form">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="hidden" name="update_status" value="1">
                
                <div class="form-group">
                    <label class="form-label">Update Status</label>
                    <select name="status" class="form-control" required>
                        <option value="">Select Status</option>
                        <option value="approved" <?php echo $document['status'] === 'approved' ? 'selected' : ''; ?>>Approved</option>
                        <option value="rejected" <?php echo $document['status'] === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        <option value="pending_coordinator_review" <?php echo $document['status'] === 'pending_coordinator_review' ? 'selected' : ''; ?>>Pending Review</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Comments</label>
                    <textarea name="comments" class="form-control" rows="3" placeholder="Add your comments here..."><?php echo htmlspecialchars($document['coordinator_comments'] ?? ''); ?></textarea>
                </div>
                
                <button type="submit" class="btn-update">
                    <i class="fas fa-save"></i> Update Status
                </button>
            </form>
        </div>

        <div class="document-viewer">
            <div class="file-icon">
                <i class="fas fa-file-pdf"></i>
            </div>
            <h4>Scanned Document</h4>
            <p class="text-muted">Click below to download and view the scanned document</p>
            
            <?php if (!empty($document['file_path']) && file_exists($document['file_path'])): ?>
                <a href="<?php echo htmlspecialchars($document['file_path']); ?>" 
                   class="download-btn" 
                   target="_blank" 
                   rel="noopener noreferrer">
                    <i class="fas fa-download"></i>
                    Download Document
                </a>
            <?php else: ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle"></i>
                    Document file not found or unavailable.
                </div>
            <?php endif; ?>
        </div>

        <div class="action-buttons">
            <a href="secure_scanned_document_selector.php" class="btn-action btn-back">
                <i class="fas fa-arrow-left"></i> Back to Selection
            </a>
            <a href="dashboard.php" class="btn-action btn-dashboard">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
        </div>
    </div>

    <script>
        // Enhanced security measures
        
        // Disable right-click context menu
        document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
            return false;
        });

        // Disable text selection
        document.addEventListener('selectstart', function(e) {
            e.preventDefault();
            return false;
        });

        // Disable drag and drop
        document.addEventListener('dragstart', function(e) {
            e.preventDefault();
            return false;
        });

        // Disable certain keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Disable F12, Ctrl+Shift+I, Ctrl+U, Ctrl+S, Ctrl+A, Ctrl+C, Ctrl+V, Ctrl+P
            if (e.key === 'F12' || 
                (e.ctrlKey && e.shiftKey && e.key === 'I') ||
                (e.ctrlKey && e.key === 'u') ||
                (e.ctrlKey && e.key === 's') ||
                (e.ctrlKey && e.key === 'a') ||
                (e.ctrlKey && e.key === 'c') ||
                (e.ctrlKey && e.key === 'v') ||
                (e.ctrlKey && e.key === 'p')) {
                e.preventDefault();
                return false;
            }
        });

        // Clear session storage and local storage
        sessionStorage.clear();
        localStorage.clear();

        // Disable console access (basic deterrent)
        setInterval(function() {
            console.clear();
        }, 1000);

        // Session timeout warning
        let sessionTimeout = setTimeout(function() {
            alert('Session will expire soon. Please complete your review.');
        }, 25 * 60 * 1000); // 25 minutes

        // Auto-logout after 30 minutes
        setTimeout(function() {
            alert('Session expired for security reasons. Redirecting to dashboard.');
            window.location.href = 'dashboard.php';
        }, 30 * 60 * 1000); // 30 minutes

        // Prevent back button access to other documents
        window.history.pushState(null, null, window.location.href);
        window.onpopstate = function() {
            window.history.pushState(null, null, window.location.href);
        };
    </script>
</body>
</html>