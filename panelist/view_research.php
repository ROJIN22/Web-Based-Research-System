<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

$research_id = isset($_GET['id']) ? $_GET['id'] : null;

if (!$research_id) {
    header("Location: assigned_groups.php");
    exit;
}

// Add similar attendance check
$stmt = $conn->prepare("
    SELECT pa.status 
    FROM panelist_attendance pa
    JOIN defense_schedules ds ON pa.defense_id = ds.id
    WHERE ds.group_id = ? AND pa.panelist_id = ?
    ORDER BY pa.login_time DESC
    LIMIT 1
");
$stmt->execute([$research_id, $_SESSION['user_id']]);
$attendance = $stmt->fetch();

if (!$attendance || $attendance['status'] === 'Absent') {
    header("Location: assigned_groups.php?error=Access+denied.+You+must+be+marked+as+Present+to+access+research+details.");
    exit;
}

// Get research details
$stmt = $conn->prepare("
    SELECT rg.*, ds.defense_type, ds.defense_date, ds.status,
           GROUP_CONCAT(DISTINCT u.full_name) as members
    FROM research_groups rg
    INNER JOIN defense_schedules ds ON rg.id = ds.group_id
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN users u ON gm.user_id = u.id
    WHERE rg.id = ?
    GROUP BY rg.id
");
$stmt->execute([$research_id]);
$research = $stmt->fetch(PDO::FETCH_ASSOC);

// If no research found, redirect
if (!$research) {
    header("Location: assigned_groups.php?error=Research+not+found");
    exit;
}

// Get approved Google Drive documents only
$stmt = $conn->prepare("
    SELECT id, title, file_path as drive_link, document_type, submission_date, uploaded_at
    FROM documents 
    WHERE group_id = ? 
    AND status = 'approved' 
    AND (file_path LIKE 'https://docs.google.com/%' OR file_path LIKE 'https://drive.google.com/%')
    ORDER BY submission_date DESC
");
$stmt->execute([$research_id]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Research - <?php echo htmlspecialchars($research['group_name'] ?? ''); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --bright-yellow: #fde047;
            --pure-white: #ffffff;
            --off-white: #f8fafc;
            --text-dark: #1e293b;
            --text-light: #64748b;
            --shadow-blue: rgba(30, 58, 138, 0.15);
            --shadow-yellow: rgba(251, 191, 36, 0.25);
            --gradient-blue: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
            --gradient-yellow: linear-gradient(135deg, #fbbf24 0%, #fde047 100%);
            --gradient-card: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
        }

        body {
            background: linear-gradient(135deg, #dbeafe 0%, #f8fafc 50%,#ffffff 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            color: var(--text-dark);
        }

        .page-header {
            background: var(--gradient-blue);
            color: var(--pure-white);
            padding: 2.5rem;
            border-radius: 20px;
            margin-top: 70px;
            box-shadow: 0 8px 32px var(--shadow-blue);
            border: 2px solid var(--accent-yellow);
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 100%;
            background: var(--gradient-yellow);
            opacity: 0.1;
            border-radius: 50%;
            transform: rotate(45deg);
        }

        .research-card {
            background: var(--gradient-card);
            border-radius: 20px;
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 8px 32px var(--shadow-blue);
            border: 2px solid var(--light-blue);
            transition: all 0.3s ease;
            position: relative;
        }

        .research-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 40px var(--shadow-blue);
            border-color: var(--accent-yellow);
        }

        .research-card h2 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 1.5rem;
            position: relative;
        }

        .research-card h2::after {
            content: '';
            position: absolute;
            bottom: -8px;
            left: 0;
            width: 60px;
            height: 4px;
            background: var(--gradient-yellow);
            border-radius: 2px;
        }

        .status-badge {
            padding: 0.8rem 2rem;
            border-radius: 30px;
            font-weight: 700;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            box-shadow: 0 4px 15px var(--shadow-yellow);
        }

        .status-pending {
            background: var(--gradient-yellow);
            color: var(--primary-blue);
            border: 2px solid var(--accent-yellow);
        }

        .status-completed {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: var(--pure-white);
            border: 2px solid #10b981;
        }

        .status-approved {
            background: var(--gradient-blue);
            color: var(--pure-white);
            border: 2px solid var(--secondary-blue);
        }

        .member-list {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin-top: 1.5rem;
        }

        .member-tag {
            background: var(--gradient-blue);
            color: var(--pure-white);
            padding: 0.8rem 1.5rem;
            border-radius: 25px;
            font-size: 0.95rem;
            font-weight: 600;
            border: 2px solid var(--accent-yellow);
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px var(--shadow-blue);
        }

        .member-tag:hover {
            transform: translateY(-2px);
            background: var(--gradient-yellow);
            color: var(--primary-blue);
            border-color: var(--secondary-blue);
        }

        .document-card {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 1.5rem;
            border: 2px solid var(--light-blue);
            transition: all 0.3s ease;
            box-shadow: 0 4px 20px var(--shadow-blue);
        }

        .document-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px var(--shadow-blue);
            border-color: var(--accent-yellow);
        }

        .btn-action {
            background: var(--gradient-yellow);
            color: var(--primary-blue);
            border: 2px solid var(--accent-yellow);
            padding: 1rem 2rem;
            border-radius: 12px;
            font-weight: 700;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.8rem;
            box-shadow: 0 4px 15px var(--shadow-yellow);
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .btn-action:hover {
            transform: translateY(-3px);
            background: var(--gradient-blue);
            color: var(--pure-white);
            border-color: var(--secondary-blue);
            box-shadow: 0 8px 25px var(--shadow-blue);
        }

        .back-btn {
            position: fixed;
            top: 20px;
            left: 20px;
            color: var(--primary-blue);
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: var(--white);
            border-radius: 8px;
            border: none;
            box-shadow: 0 4px 15px #0a2da3;
            z-index: 20000; /* Increased from 1000 to 9999 to ensure it stays on top */
            font-weight: 600;
        }


        .back-btn:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--white);
            background: var(--primary-blue);
        }

        .back-button i {
            transition: transform 0.3s ease;
        }

        .back-button:hover i {
            transform: translateX(-3px);
        }

        .info-section {
            background: var(--light-blue);
            padding: 1.5rem;
            border-radius: 12px;
            margin-bottom: 1rem;
            border-left: 5px solid var(--accent-yellow);
        }

        .info-section h5 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .info-section p {
            color: var(--text-dark);
            margin-bottom: 0;
            font-weight: 500;
        }

        .no-documents {
            text-align: center;
            padding: 3rem;
            background: var(--light-blue);
            border-radius: 15px;
            border: 2px dashed var(--secondary-blue);
        }

        .no-documents i {
            color: var(--accent-yellow);
            margin-bottom: 1rem;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }

        /* Google Drive specific styling */
        .btn-google-drive {
            background: #4285f4;
            color: var(--pure-white);
            border: 2px solid #4285f4;
            padding: 1rem 2rem;
            border-radius: 12px;
            font-weight: 700;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.8rem;
            box-shadow: 0 4px 15px rgba(66, 133, 244, 0.3);
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .btn-google-drive:hover {
            transform: translateY(-3px);
            background: #3367d6;
            color: var(--pure-white);
            border-color: #3367d6;
            box-shadow: 0 8px 25px rgba(66, 133, 244, 0.4);
        }

        .document-type-badge {
            background: rgba(66, 133, 244, 0.1);
            color: #4285f4;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        @media (max-width: 768px) {
            .member-list {
                flex-direction: column;
            }
            
            .member-tag {
                text-align: center;
            }

            .action-buttons {
                flex-direction: column;
            }

            .page-header {
                padding: 1.5rem;
            }

            .research-card {
                padding: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container py-5">
        <a href="assigned_groups.php" class="back-btn">
            <i class="fas fa-arrow-left"></i> Back to Assigned Groups
        </a>

        <div class="page-header">
            <div class="d-flex justify-content-between align-items-start flex-wrap">
                <div class="mb-3 mb-md-0">
                    <h1 class="h2 mb-3 fw-bold"><?php echo htmlspecialchars($research['group_name'] ?? ''); ?></h1>
                    <p class="h5 mb-0 opacity-90"><?php echo htmlspecialchars($research['research_title'] ?? ''); ?></p>
                </div>
                <span class="status-badge status-<?php echo strtolower($research['status'] ?? 'pending'); ?>">
                    <i class="fas fa-circle me-2"></i>
                    <?php echo ucfirst($research['status'] ?? 'Pending'); ?>
                </span>
            </div>
        </div>

        <div class="research-card">
            <h2><i class="fas fa-info-circle me-3"></i>Research Details</h2>
            <div class="row">
                <div class="col-md-6 mb-4">
                    <div class="info-section">
                        <h5><i class="fas fa-gavel me-2"></i>Defense Type</h5>
                        <p><?php echo htmlspecialchars($research['defense_type'] ?? 'Not specified'); ?></p>
                    </div>
                </div>
                <div class="col-md-6 mb-4">
                    <div class="info-section">
                        <h5><i class="fas fa-calendar-alt me-2"></i>Defense Date</h5>
                        <p><?php echo $research['defense_date'] ? date('F j, Y', strtotime($research['defense_date'])) : 'Not scheduled'; ?></p>
                    </div>
                </div>
            </div>

            <h5 class="mb-3 text-primary fw-bold"><i class="fas fa-users me-2"></i>Group Members</h5>
            <div class="member-list">
                <?php if (!empty($research['members'])): ?>
                    <?php foreach (explode(',', $research['members']) as $member): ?>
                        <span class="member-tag">
                            <i class="fas fa-user me-2"></i>
                            <?php echo htmlspecialchars(trim($member)); ?>
                        </span>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted mb-0 fst-italic">No members assigned</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="research-card">
            <h2><i class="fab fa-google-drive me-3"></i>Approved Google Drive Documents</h2>
            <?php if (empty($documents)): ?>
                <div class="no-documents">
                    <i class="fab fa-google-drive fa-4x"></i>
                    <h4 class="text-primary mt-3 mb-2">No Approved Google Drive Documents</h4>
                    <p class="text-muted mb-0">No approved Google Drive documents are available for this research yet.</p>
                </div>
            <?php else: ?>
                <?php foreach ($documents as $doc): ?>
                    <div class="document-card">
                        <div class="d-flex justify-content-between align-items-center flex-wrap">
                            <div class="mb-3 mb-md-0">
                                <h5 class="mb-2 text-primary fw-bold">
                                    <i class="fab fa-google-drive me-2"></i>
                                    <?php echo htmlspecialchars($doc['title'] ?? ''); ?>
                                </h5>
                                <div class="d-flex align-items-center gap-3 flex-wrap">
                                    <span class="document-type-badge"><?php echo htmlspecialchars($doc['document_type'] ?? 'Document'); ?></span>
                                    <p class="text-muted mb-0">
                                        <i class="fas fa-clock me-2"></i>
                                        Uploaded on <?php echo $doc['submission_date'] ? date('F j, Y \\a\\t g:i A', strtotime($doc['submission_date'])) : 'Unknown date'; ?>
                                    </p>
                                </div>
                                <p class="text-success mb-0 mt-2">
                                    <i class="fas fa-check-circle me-2"></i>
                                    Status: Approved
                                </p>
                            </div>
                            <div class="d-flex gap-2">
                                <a href="<?php echo htmlspecialchars($doc['drive_link'] ?? ''); ?>" 
                                   class="btn-google-drive" target="_blank">
                                    <i class="fab fa-google-drive"></i> Open in Google Drive
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            
            <div class="action-buttons">
                <a href="evaluation.php?group=<?php echo $research_id; ?>" class="btn-action">
                    <i class="fas fa-clipboard-check"></i> Submit Evaluation
                </a>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>