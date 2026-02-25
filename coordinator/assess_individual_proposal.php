<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/notification_handler.php');
require_once('../includes/activity_logger.php');
require_once('../includes/session_tracker.php');

if (isset($_SESSION['user_id'])) {
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if (!isset($_GET['group_id'])) {
    header("Location: assess_proposal.php");
    exit;
}

$group_id = (int)$_GET['group_id'];

// Get current coordinator's information and course assignment
$stmt = $conn->prepare("SELECT full_name, coordinator_course FROM users WHERE id = ? AND role = 'coordinator'");
$stmt->execute([$_SESSION['user_id']]);
$coordinator_data = $stmt->fetch(PDO::FETCH_ASSOC);
$coordinator_course = $coordinator_data['coordinator_course'] ?? null;
$coordinator_name = $coordinator_data['full_name'] ?? 'Coordinator';

// Course mapping for filtering
$course_mapping = [
    'Basic Ed' => ['BSED'],
    'BPED' => ['BPED'],
    'Psych' => ['BSPSYCH'],
    'Education' => ['BEED'],
    'BSMT' => ['BSMT'],
    'BSMarE' => ['BSMarE'],
    'CBTM' => ['BSTM'],
    'CJE' => ['BSCJE'],
    'BSIS' => ['BSIS'],
    'BLIS' => ['BLIS']
];

$course_codes = $course_mapping[$coordinator_course] ?? [];
$course_filter = "";
$course_params = [$group_id];

if (!empty($course_codes)) {
    $placeholders = str_repeat('?,', count($course_codes) - 1) . '?';
    $course_filter = " AND c.course_code IN ($placeholders)";
    $course_params = array_merge($course_params, $course_codes);
}

// Get group details with course filtering
$stmt = $conn->prepare("
    SELECT rg.*, d.name as department_name, u.full_name as advisor_name,
           ca.assessment_comments, ca.assessment_date, ca.proposal_manuscript_status,
           ca.endorsement_status, c.course_code, c.course_name,
           GROUP_CONCAT(CONCAT(ug.full_name, ' (', ug.student_id, ')') SEPARATOR ', ') as group_members,
           ul.full_name as leader_name, ul.student_id as leader_student_id, ul.email as leader_email
    FROM research_groups rg
    LEFT JOIN departments d ON rg.department_id = d.id
    LEFT JOIN users u ON rg.advisor_id = u.id
    LEFT JOIN coordinator_assessments ca ON rg.id = ca.group_id
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN users ug ON gm.user_id = ug.id
    LEFT JOIN courses c ON ug.course_id = c.id
    LEFT JOIN users ul ON rg.leader_id = ul.id
    WHERE rg.id = ? AND rg.stage = 'proposal' 
    AND rg.advisor_approval_status = 'approved'
    $course_filter
    GROUP BY rg.id
");
$stmt->execute($course_params);
$group = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group) {
    $_SESSION['error_message'] = 'Group not found or not eligible for assessment.';
    header("Location: assess_proposal.php");
    exit;
}

// Get group documents
$stmt = $conn->prepare("
    SELECT * FROM documents 
    WHERE group_id = ? 
    ORDER BY submission_date DESC
");
$stmt->execute([$group_id]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $conn->beginTransaction();
        
        $assessment_decision = $_POST['assessment_decision'];
        $assessment_comments = $_POST['assessment_comments'];
        $next_phase_recommendation = $_POST['next_phase_recommendation'] ?? '';
        $special_requirements = $_POST['special_requirements'] ?? '';
        
        // Validate required fields
        if (empty($assessment_decision) || empty($assessment_comments)) {
            throw new Exception('Assessment decision and comments are required.');
        }
        
        // Insert or update coordinator assessment
        $stmt = $conn->prepare("
            INSERT INTO coordinator_assessments 
            (group_id, coordinator_id, proposal_manuscript_status, assessment_comments, 
             next_phase_recommendation, special_requirements, assessment_date, endorsement_status)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), 'pending')
            ON DUPLICATE KEY UPDATE
            proposal_manuscript_status = VALUES(proposal_manuscript_status),
            assessment_comments = VALUES(assessment_comments),
            next_phase_recommendation = VALUES(next_phase_recommendation),
            special_requirements = VALUES(special_requirements),
            assessment_date = NOW(),
            endorsement_status = 'pending'
        ");
        $stmt->execute([
            $group_id, 
            $_SESSION['user_id'], 
            $assessment_decision,
            $assessment_comments,
            $next_phase_recommendation,
            $special_requirements
        ]);
        
        // Update research group status based on assessment
        $new_stage = 'proposal';
        $coordinator_approval_status = $assessment_decision;
        
        if ($assessment_decision === 'approved') {
            $new_stage = 'post_proposal';
        } elseif ($assessment_decision === 'revision_required') {
            $new_stage = 'proposal_revision';
        } elseif ($assessment_decision === 'rejected') {
            $new_stage = 'proposal_rejected';
        }
        
        $stmt = $conn->prepare("
            UPDATE research_groups 
            SET stage = ?, coordinator_approval_status = ?
            WHERE id = ?
        ");
        $stmt->execute([$new_stage, $coordinator_approval_status, $group_id]);
        
        // Send notifications
        $action_text = '';
        switch ($assessment_decision) {
            case 'approved':
                $action_text = 'approved';
                break;
            case 'conditional':
                $action_text = 'conditionally approved';
                break;
            case 'revision_required':
                $action_text = 'returned for revision';
                break;
            case 'rejected':
                $action_text = 'rejected';
                break;
        }
        
        // Notify group leader
        $leader_message = "Your research proposal '{$group['research_title']}' has been {$action_text} by the coordinator. Comments: {$assessment_comments}";
        sendNotification($group['leader_id'], $leader_message, 'student', "Proposal Assessment - " . ucfirst($action_text));
        
        // Notify group members
        if (!empty($group['member_ids'])) {
            $member_ids = explode(',', $group['member_ids']);
            foreach ($member_ids as $member_id) {
                if (!empty(trim($member_id)) && $member_id != $group['leader_id']) {
                    sendNotification(trim($member_id), $leader_message, 'student', "Proposal Assessment - " . ucfirst($action_text));
                }
            }
        }
        
        // Notify advisor
        if ($group['advisor_id']) {
            $advisor_message = "Research group '{$group['group_name']}' proposal has been {$action_text} by the coordinator.";
            sendNotification($group['advisor_id'], $advisor_message, 'advisor', "Proposal Assessment - " . ucfirst($action_text));
        }
        
        // Log the activity
$logger = new ActivityLogger($conn);
$logger->logActivity($_SESSION['user_id'], 'proposal_assessment', "Assessed proposal for group: {$group['group_name']} - Decision: {$assessment_decision}");
        
        $conn->commit();
        $_SESSION['success_message'] = 'Proposal assessment submitted successfully!';
        header("Location: assess_proposal.php");
        exit;
        
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = 'Error submitting assessment: ' . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assess Proposal - <?php echo htmlspecialchars($group['group_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .navbar {
            background: linear-gradient(135deg, #0056b3, #003d82) !important;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .assessment-header {
            background: linear-gradient(135deg, #0056b3, #003d82);
            color: white;
            padding: 2rem 0;
            margin-bottom: 2rem;
        }
        
        .assessment-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            margin-bottom: 2rem;
        }
        
        .card-header {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border-bottom: 2px solid #0056b3;
            border-radius: 15px 15px 0 0 !important;
            padding: 1.5rem;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .info-item {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 10px;
            border-left: 4px solid #0056b3;
        }
        
        .info-label {
            font-weight: 600;
            color: #495057;
            font-size: 0.9rem;
            margin-bottom: 0.25rem;
        }
        
        .info-value {
            color: #212529;
            font-size: 1rem;
        }
        
        .form-section {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
        }
        
        .section-title {
            color: #0056b3;
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
        }
        
        .section-title i {
            margin-right: 0.5rem;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #0056b3, #003d82);
            border: none;
            border-radius: 10px;
            padding: 0.75rem 2rem;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,86,179,0.3);
        }
        
        .btn-secondary {
            border-radius: 10px;
            padding: 0.75rem 2rem;
            font-weight: 600;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            padding: 0.75rem;
            transition: all 0.3s ease;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #0056b3;
            box-shadow: 0 0 0 0.2rem rgba(0,86,179,0.25);
        }
        
        .document-item {
            background: white;
            border: 1px solid #e9ecef;
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 0.5rem;
            transition: all 0.3s ease;
        }
        
        .document-item:hover {
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
        }
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .status-approved {
            background-color: #d1edff;
            color: #0c5460;
        }
        
        .alert {
            border-radius: 10px;
            border: none;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container">
            <a class="navbar-brand fw-bold" href="dashboard.php">
                <i class="fas fa-graduation-cap me-2"></i>Research Repository
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">
                            <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="review_documents.php">
                            <i class="fas fa-file-alt me-1"></i> Review Documents
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="assess_proposal.php">
                            <i class="fas fa-clipboard-check me-1"></i> Assess Proposals
                        </a>
                    </li>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($coordinator_name); ?>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-1"></i> Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Header -->
    <div class="assessment-header">
        <div class="container">
            <h1 class="assessment-title">
                <i class="fas fa-clipboard-check me-3"></i>
                Assess Proposal
            </h1>
            <p class="lead mb-0">Review and assess the research proposal for <?php echo htmlspecialchars($group['group_name']); ?></p>
        </div>
    </div>

    <div class="container">
        <!-- Display Messages -->
        <?php if (isset($_SESSION['success_message'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Group Information -->
        <div class="card">
            <div class="card-header">
                <h3 class="mb-0">
                    <i class="fas fa-users me-2"></i>
                    Group Information
                </h3>
            </div>
            <div class="card-body">
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Group Name</div>
                        <div class="info-value"><?php echo htmlspecialchars($group['group_name']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Research Title</div>
                        <div class="info-value"><?php echo htmlspecialchars($group['research_title']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Course</div>
                        <div class="info-value"><?php echo htmlspecialchars($group['course_code'] . ' - ' . $group['course_name']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Department</div>
                        <div class="info-value"><?php echo htmlspecialchars($group['department_name'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Advisor</div>
                        <div class="info-value"><?php echo htmlspecialchars($group['advisor_name'] ?? 'N/A'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Group Leader</div>
                        <div class="info-value"><?php echo htmlspecialchars($group['leader_name'] . ' (' . $group['leader_student_id'] . ')'); ?></div>
                    </div>
                </div>
                
                <?php if (!empty($group['group_members'])): ?>
                <div class="mt-3">
                    <div class="info-label">Group Members</div>
                    <div class="info-value"><?php echo htmlspecialchars($group['group_members']); ?></div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Documents -->
        <?php if (!empty($documents)): ?>
        <div class="card">
            <div class="card-header">
                <h3 class="mb-0">
                    <i class="fas fa-file-alt me-2"></i>
                    Submitted Documents
                </h3>
            </div>
            <div class="card-body">
                <?php foreach ($documents as $doc): ?>
                <div class="document-item">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1"><?php echo htmlspecialchars($doc['document_name']); ?></h6>
                            <small class="text-muted">
                                Type: <?php echo htmlspecialchars($doc['document_type']); ?> • 
                                Submitted: <?php echo date('M d, Y g:i A', strtotime($doc['submission_date'])); ?>
                            </small>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="status-badge status-<?php echo $doc['status']; ?>">
                                <?php echo ucfirst($doc['status']); ?>
                            </span>
                            <?php if (!empty($doc['file_path'])): ?>
                            <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-eye me-1"></i>View
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Assessment Form -->
        <div class="card">
            <div class="card-header">
                <h3 class="mb-0">
                    <i class="fas fa-clipboard-check me-2"></i>
                    Proposal Assessment
                </h3>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <!-- Assessment Decision -->
                    <div class="form-section">
                        <h4 class="section-title">
                            <i class="fas fa-gavel"></i>
                            Assessment Decision
                        </h4>
                        
                        <div class="mb-3">
                            <label for="assessment_decision" class="form-label"><strong>Assessment Decision *</strong></label>
                            <select class="form-select" id="assessment_decision" name="assessment_decision" required>
                                <option value="">Select Assessment Decision</option>
                                <option value="approved">Approved - Proceed to Next Phase</option>
                                <option value="conditional">Conditional Approval - Minor Corrections Required</option>
                                <option value="revision_required">Revision Required - Return to Student</option>
                                <option value="rejected">Rejected - Major Issues Identified</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="assessment_comments" class="form-label"><strong>Assessment Comments *</strong></label>
                            <textarea class="form-control" id="assessment_comments" name="assessment_comments" rows="5" required 
                                      placeholder="Provide detailed comments on the proposal assessment, including strengths, weaknesses, and specific recommendations..."></textarea>
                        </div>
                    </div>

                    <!-- Additional Recommendations -->
                    <div class="form-section">
                        <h4 class="section-title">
                            <i class="fas fa-lightbulb"></i>
                            Additional Recommendations
                        </h4>
                        
                        <div class="mb-3">
                            <label for="next_phase_recommendation" class="form-label"><strong>Next Phase Recommendation</strong></label>
                            <textarea class="form-control" id="next_phase_recommendation" name="next_phase_recommendation" rows="3" 
                                      placeholder="Provide recommendations for the next phase of the research..."></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label for="special_requirements" class="form-label"><strong>Special Requirements</strong></label>
                            <textarea class="form-control" id="special_requirements" name="special_requirements" rows="3" 
                                      placeholder="Any special requirements, conditions, or additional steps needed..."></textarea>
                        </div>
                    </div>

                    <!-- Workflow Information -->
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Assessment Workflow:</strong>
                        <ul class="mb-0 mt-2">
                            <li><strong>Approved:</strong> Group proceeds to post-proposal stage and becomes eligible for endorsement</li>
                            <li><strong>Conditional:</strong> Group can proceed with minor corrections to be addressed</li>
                            <li><strong>Revision Required:</strong> Proposal returns to student for significant revisions</li>
                            <li><strong>Rejected:</strong> Proposal is rejected and group must restart the process</li>
                        </ul>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-check me-1"></i>Submit Assessment
                        </button>
                        <a href="assess_proposal.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left me-1"></i>Back to Proposals
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Form validation and enhancement
        document.getElementById('assessment_decision').addEventListener('change', function() {
            const decision = this.value;
            const commentsField = document.getElementById('assessment_comments');
            
            // Update placeholder based on decision
            switch(decision) {
                case 'approved':
                    commentsField.placeholder = 'Provide positive feedback and any final recommendations for the approved proposal...';
                    break;
                case 'conditional':
                    commentsField.placeholder = 'Specify the minor corrections required and conditions for approval...';
                    break;
                case 'revision_required':
                    commentsField.placeholder = 'Detail the specific revisions needed and areas that require improvement...';
                    break;
                case 'rejected':
                    commentsField.placeholder = 'Explain the major issues identified and reasons for rejection...';
                    break;
                default:
                    commentsField.placeholder = 'Provide detailed comments on the proposal assessment...';
            }
        });
        
        // Form submission confirmation
        document.querySelector('form').addEventListener('submit', function(e) {
            const decision = document.getElementById('assessment_decision').value;
            const comments = document.getElementById('assessment_comments').value;
            
            if (!decision || !comments.trim()) {
                e.preventDefault();
                alert('Please fill in all required fields.');
                return;
            }
            
            const confirmMessage = `Are you sure you want to submit this assessment?\n\nDecision: ${decision.replace('_', ' ').toUpperCase()}\n\nThis action cannot be undone.`;
            
            if (!confirm(confirmMessage)) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>