<?php
session_start();

// Enhanced security check
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

// Generate CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once('../db/database.php');

// Get group ID from URL
$group_id = isset($_GET['group_id']) ? intval($_GET['group_id']) : 0;

if ($group_id <= 0) {
    header("Location: dashboard.php");
    exit;
}

// Get coordinator information
$coordinator_id = $_SESSION['user_id'];
$coordinator_query = "SELECT full_name, coordinator_course FROM users WHERE id = ? AND role = 'coordinator'";
$coordinator_stmt = $conn->prepare($coordinator_query);
$coordinator_stmt->execute([$coordinator_id]);
$coordinator = $coordinator_stmt->fetch(PDO::FETCH_ASSOC);

if (!$coordinator) {
    header("Location: ../index.php");
    exit;
}

// Get group information with course details through group leader
$group_query = "SELECT rg.*, c.course_name, c.course_code
                FROM research_groups rg 
                LEFT JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
                LEFT JOIN users u ON gm.user_id = u.id
                LEFT JOIN courses c ON u.course_id = c.id 
                WHERE rg.id = ?";
$group_stmt = $conn->prepare($group_query);
$group_stmt->execute([$group_id]);
$group = $group_stmt->fetch(PDO::FETCH_ASSOC);

if (!$group) {
    header("Location: dashboard.php");
    exit;
}

// Get documents for this group with submitter information
$documents_query = "SELECT d.*, u.full_name as submitter_name, u.student_id 
                   FROM documents d 
                   LEFT JOIN users u ON d.submitted_by = u.id 
                   WHERE d.group_id = ? 
                   ORDER BY d.submission_date DESC";
$documents_stmt = $conn->prepare($documents_query);
$documents_stmt->execute([$group_id]);
$documents = $documents_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Select Document - Research Repository</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg,rgb(255, 255, 255) 0%,rgb(255, 255, 255) 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .main-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
            margin: 20px auto;
            max-width: 1200px;
            padding: 30px;
        }
        
        .header-section {
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            color: white;
            padding: 25px;
            border-radius: 15px;
            margin-bottom: 30px;
            text-align: center;
        }
        
        .document-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .document-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            border-color: #4f46e5;
        }
        
        .document-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 10px;
        }
        
        .document-meta {
            color: #6b7280;
            font-size: 0.9rem;
            margin-bottom: 15px;
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-pending {
            background-color: #fef3c7;
            color: #92400e;
        }
        
        .status-approved {
            background-color: #d1fae5;
            color: #065f46;
        }
        
        .status-rejected {
            background-color: #fee2e2;
            color: #991b1b;
        }
        
        .btn-view-document {
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .btn-view-document:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.4);
            color: white;
        }
        
        .back-btn {
            background: #6b7280;
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            display: inline-block;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }
        
        .back-btn:hover {
            background: #4b5563;
            color: white;
            text-decoration: none;
        }
        
        .no-documents {
            text-align: center;
            padding: 40px;
            color: #6b7280;
        }
        
        .security-notice {
            background: #fef3c7;
            border: 1px solid #f59e0b;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .security-notice i {
            color: #f59e0b;
            margin-right: 10px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="main-container">
            <a href="dashboard.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
            
            <div class="header-section">
                <h2><i class="fas fa-file-alt"></i> Select Document to View</h2>
                <p class="mb-0">Group: <?php echo htmlspecialchars($group['group_name']); ?> | Course: <?php echo htmlspecialchars($group['course_name']); ?></p>
            </div>
            
            <div class="security-notice">
                <i class="fas fa-shield-alt"></i>
                <strong>Security Notice:</strong> You will only be able to view the selected document. Access to other documents will be restricted during your viewing session.
            </div>
            
            <?php if (empty($documents)): ?>
                <div class="no-documents">
                    <i class="fas fa-folder-open fa-3x mb-3"></i>
                    <h4>No Documents Found</h4>
                    <p>This group has not submitted any documents yet.</p>
                </div>
            <?php else: ?>
                <div class="row">
                    <?php foreach ($documents as $document): ?>
                        <div class="col-md-6 col-lg-4">
                            <div class="document-card" onclick="viewSecureDocument(<?php echo $document['id']; ?>)">
                                <div class="document-title">
                                    <?php echo htmlspecialchars($document['title']); ?>
                                </div>
                                <div class="document-meta">
                                    <div><i class="fas fa-user"></i> <?php echo htmlspecialchars($document['submitter_name'] ?? 'Unknown'); ?></div>
                                    <div><i class="fas fa-id-card"></i> <?php echo htmlspecialchars($document['student_id'] ?? 'N/A'); ?></div>
                                    <div><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($document['submission_date'])); ?></div>
                                    <div><i class="fas fa-file"></i> <?php echo htmlspecialchars($document['original_filename'] ?? $document['title']); ?></div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="status-badge status-<?php echo $document['status']; ?>">
                                        <?php echo ucfirst($document['status']); ?>
                                    </span>
                                    <button class="btn btn-view-document btn-sm">
                                        <i class="fas fa-eye"></i> View Document
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewSecureDocument(documentId) {
            // Create a secure session for this document
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'secure_document_viewer.php';
            
            const docInput = document.createElement('input');
            docInput.type = 'hidden';
            docInput.name = 'document_id';
            docInput.value = documentId;
            
            const csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = 'csrf_token';
            csrfInput.value = '<?php echo $_SESSION['csrf_token']; ?>';
            
            form.appendChild(docInput);
            form.appendChild(csrfInput);
            document.body.appendChild(form);
            form.submit();
        }
        
        // Prevent right-click context menu
        document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
        });
        
        // Prevent certain keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Prevent F12, Ctrl+Shift+I, Ctrl+U, Ctrl+S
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