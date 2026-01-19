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
    
    $visitTracker = new PageVisitTracker($conn);
    $visitTracker->markPageVisited($_SESSION['user_id'], 'scanned_documents');
}

// Generate CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get coordinator information
$coordinator_stmt = $conn->prepare("SELECT full_name, coordinator_course FROM users WHERE id = ? AND role = 'coordinator'");
$coordinator_stmt->execute([$_SESSION['user_id']]);
$coordinator = $coordinator_stmt->fetch(PDO::FETCH_ASSOC);

if (!$coordinator) {
    header("Location: dashboard.php");
    exit;
}

$coordinator_course_value = $coordinator['coordinator_course'] ?? null;
$coordinator_name = $coordinator['full_name'] ?? 'Coordinator';

// Get group_id from URL parameter if available
$group_id_filter = isset($_GET['group_id']) ? intval($_GET['group_id']) : null;

// FIXED: Check if coordinator_course is a course ID (number) or course code (text)
$course_filter = "";
$course_params = [];
$course_display_name = "";

if (!empty($coordinator_course_value)) {
    // Check if it's numeric (course ID) or text (course code)
    if (is_numeric($coordinator_course_value)) {
        // It's a course ID - get the course code
        $course_stmt = $conn->prepare("SELECT course_code, course_name FROM courses WHERE id = ?");
        $course_stmt->execute([$coordinator_course_value]);
        $course_info = $course_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($course_info) {
            $course_display_name = $course_info['course_code'];
            $course_filter = " AND c.id = ?";
            $course_params = [$coordinator_course_value];
        }
    } else {
        // It's a course code - use it directly
        $course_display_name = $coordinator_course_value;
        $course_filter = " AND c.course_code = ?";
        $course_params = [$coordinator_course_value];
    }
}

// Add group filter if group_id is provided
$group_filter = "";
if ($group_id_filter) {
    $group_filter = " AND d.group_id = ?";
    $course_params[] = $group_id_filter;
}

// Get group information if filtering by specific group
$group_info = null;
if ($group_id_filter) {
    $group_info_stmt = $conn->prepare("
        SELECT rg.group_name, rg.research_title, u.full_name as leader_name
        FROM research_groups rg
        LEFT JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
        LEFT JOIN users u ON gm.user_id = u.id
        WHERE rg.id = ?
    ");
    $group_info_stmt->execute([$group_id_filter]);
    $group_info = $group_info_stmt->fetch(PDO::FETCH_ASSOC);
}

// FIXED: Get scanned documents for coordinator's assigned course (and optionally specific group)
$documents_query = "
    SELECT 
        d.*,
        u.full_name as submitter_name,
        u.student_id,
        rg.group_name,
        rg.id as group_id,
        c.course_code,
        c.course_name
    FROM documents d
    LEFT JOIN users u ON d.submitted_by = u.id
    LEFT JOIN research_groups rg ON d.group_id = rg.id
    LEFT JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    LEFT JOIN users leader ON gm.user_id = leader.id
    LEFT JOIN courses c ON leader.course_id = c.id
    WHERE d.submission_type = 'scanned'
    $course_filter
    $group_filter
    ORDER BY d.submission_date DESC
";

$documents_stmt = $conn->prepare($documents_query);
$documents_stmt->execute($course_params);
$documents = $documents_stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Select Scanned Document - Research Repository</title>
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
        }

        .header-section {
            background: linear-gradient(135deg, var(--royal-blue) 0%, #1e40af 100%);
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
            box-shadow: 0 4px 20px rgba(30, 58, 138, 0.15);
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .header-title {
            font-size: 1.75rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .header-title i {
            background: var(--bright-yellow);
            color: var(--royal-blue);
            padding: 0.5rem;
            border-radius: 0.5rem;
            font-size: 1.25rem;
        }

        .coordinator-info {
            text-align: right;
            opacity: 0.9;
        }

        .coordinator-name {
            font-weight: 600;
            font-size: 1.1rem;
        }

        .coordinator-course {
            font-size: 0.9rem;
            opacity: 0.8;
        }

        .group-info-banner {
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            color: #1f2937;
            padding: 1.5rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            box-shadow: 0 4px 15px rgba(251, 191, 36, 0.2);
        }

        .group-info-banner h4 {
            margin: 0 0 0.5rem 0;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .group-info-banner p {
            margin: 0;
            opacity: 0.9;
        }

        .main-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 1rem;
        }

        .documents-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-top: 2rem;
        }

        .document-card {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--border-light);
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
            overflow: hidden;
        }

        .document-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(30, 58, 138, 0.15);
            border-color: var(--royal-blue);
        }

        .document-card:before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--royal-blue), var(--bright-yellow));
        }

        .document-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 1rem;
            line-height: 1.4;
        }

        .document-meta {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .document-meta div {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            color: var(--text-gray);
        }

        .document-meta i {
            width: 16px;
            color: var(--royal-blue);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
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

        .btn-view-document {
            background: var(--royal-blue);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-view-document:hover {
            background: #1e40af;
            color: white;
            transform: translateY(-1px);
        }

        .navigation-buttons {
            display: flex;
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .btn-nav {
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .btn-dashboard {
            background: var(--royal-blue);
            color: white;
        }

        .btn-dashboard:hover {
            background: #1e40af;
            color: white;
            transform: translateY(-1px);
        }

        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--text-gray);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.3;
            color: var(--royal-blue);
        }

        .security-notice {
            background: #fef3c7;
            border: 1px solid #fbbf24;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .security-notice i {
            color: #92400e;
            font-size: 1.25rem;
        }

        .security-notice-text {
            color: #92400e;
            font-weight: 500;
        }

        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                text-align: center;
            }

            .coordinator-info {
                text-align: center;
            }

            .documents-grid {
                grid-template-columns: 1fr;
            }

            .navigation-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="header-section">
        <div class="container">
            
        </div>
    </div>

    <div class="main-container">
        <div class="navigation-buttons">
            <a href="dashboard.php" class="btn-nav btn-dashboard">
                <i class="fas fa-arrow-left"></i>
                Back to Dashboard
            </a>
        </div>

        <?php if ($group_info): ?>
            <div class="group-info-banner">
                <h4>
                    <i class="fas fa-users"></i>
                    Viewing Scanned Documents for: <?php echo htmlspecialchars($group_info['group_name']); ?>
                </h4>
                <p><strong>Leader:</strong> <?php echo htmlspecialchars($group_info['leader_name']); ?></p>
                <?php if (!empty($group_info['research_title'])): ?>
                    <p><strong>Research Title:</strong> <?php echo htmlspecialchars($group_info['research_title']); ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="security-notice">
            <i class="fas fa-shield-alt"></i>
            <div class="security-notice-text">
                Secure Document Access: You will only be able to view the selected document. Access to other documents will be restricted during the viewing session.
            </div>
        </div>

        <?php if (empty($documents)): ?>
            <div class="empty-state">
                <i class="fas fa-scanner"></i>
                <h3>No Scanned Documents Found</h3>
                <?php if ($group_info): ?>
                    <p>This research group has not submitted any scanned documents yet.</p>
                <?php else: ?>
                    <p>There are currently no scanned documents available for review from <?php echo htmlspecialchars($course_display_name); ?> students.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="documents-grid">
                <?php foreach ($documents as $document): ?>
                    <div class="col">
                        <div class="document-card">
                            <div class="document-title">
                                <?php echo htmlspecialchars($document['title']); ?>
                            </div>
                            
                            <div class="document-meta">
                                <div><i class="fas fa-user"></i> <?php echo htmlspecialchars($document['submitter_name'] ?? 'Unknown'); ?></div>
                                <div><i class="fas fa-users"></i> <?php echo htmlspecialchars($document['group_name'] ?? 'N/A'); ?></div>
                                <div><i class="fas fa-id-card"></i> <?php echo htmlspecialchars($document['student_id'] ?? 'N/A'); ?></div>
                                <div><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($document['submission_date'])); ?></div>
                                <div><i class="fas fa-graduation-cap"></i> <?php echo htmlspecialchars($document['course_code'] ?? $course_display_name); ?></div>
                            </div>
                            
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="status-badge status-<?php echo $document['status']; ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $document['status'])); ?>
                                </span>
                                <?php if (!empty($document['file_path']) && file_exists($document['file_path'])): ?>
                                    <a href="<?php echo htmlspecialchars($document['file_path']); ?>"
                                       class="btn btn-primary btn-sm download-btn"
                                       target="_blank"
                                       rel="noopener noreferrer">
                                        <i class="fas fa-download"></i>
                                        View Document
                                    </a>
                                <?php else: ?>
                                    <div class="alert alert-danger p-1 m-0" role="alert">
                                        <i class="fas fa-exclamation-triangle"></i>
                                        File not found
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function viewSecureScannedDocument(documentId) {
            // Create a form to securely pass the document ID
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'secure_scanned_document_viewer.php';
            
            // Add CSRF token
            const csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = 'csrf_token';
            csrfInput.value = '<?php echo $_SESSION['csrf_token']; ?>';
            form.appendChild(csrfInput);
            
            // Add document ID
            const docInput = document.createElement('input');
            docInput.type = 'hidden';
            docInput.name = 'document_id';
            docInput.value = documentId;
            form.appendChild(docInput);
            
            document.body.appendChild(form);
            form.submit();
        }

        // Disable right-click context menu
        document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
        });

        // Disable certain keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Disable F12, Ctrl+Shift+I, Ctrl+U, Ctrl+S
            if (e.key === 'F12' || 
                (e.ctrlKey && e.shiftKey && e.key === 'I') ||
                (e.ctrlKey && e.key === 'u') ||
                (e.ctrlKey && e.key === 's')) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>
