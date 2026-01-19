<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get student's research group
$stmt = $conn->prepare("
    SELECT rg.*, ds.defense_type, ds.defense_date 
    FROM research_groups rg
    INNER JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN defense_schedules ds ON rg.id = ds.group_id
    WHERE gm.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);

// Add this block after fetching $group
$user_role = null;
$is_leader = false;
if ($group) {
    $stmt = $conn->prepare("
        SELECT role FROM group_members 
        WHERE group_id = ? AND user_id = ?
    ");
    $stmt->execute([$group['id'], $_SESSION['user_id']]);
    $user_role = $stmt->fetchColumn();
    $is_leader = ($user_role === 'leader');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Group - Student Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/student-style.css">
    <style>
        :root {
            --primary-color: #1c1c1c;
            --secondary-color: #c8a45c;
            --accent-color: #8b7355;
            --dark-gold: #b8860b;
            --light-gold: #daa520;
            --bg-gradient: linear-gradient(135deg, #1c1c1c 0%, #2d2d2d 100%);
            --card-bg: rgba(28, 28, 28, 0.95);
            --gold-gradient: linear-gradient(135deg, var(--dark-gold) 0%, var(--light-gold) 100%);
        }

        .upload-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 8px 8px 0 rgba(200, 164, 92, 0.2);
            border: 2px solid var(--secondary-color);
            transition: all 0.3s ease;
        }

        .upload-card:hover {
            transform: translate(-5px, -5px);
            box-shadow: 12px 12px 0 rgba(200, 164, 92, 0.3);
        }

        .custom-file-upload {
            border: 2px dashed var(--secondary-color);
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .custom-file-upload:hover {
            background: rgba(200, 164, 92, 0.1);
        }

        .upload-icon {
            font-size: 3rem;
            color: var(--secondary-color);
            margin-bottom: 15px;
        }

        .btn-upload {
            background: var(--bg-gradient);
            color: var(--secondary-color);
            border: 2px solid var(--secondary-color);
            padding: 10px 25px;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .btn-upload:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(200, 164, 92, 0.3);
            color: var(--light-gold);
        }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--secondary-color);
            text-decoration: none;
            padding: 8px 20px;
            border-radius: 25px;
            border: 1px solid var(--secondary-color);
            margin-bottom: 20px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-back:hover {
            background: rgba(200, 164, 92, 0.1);
            color: var(--dark-gold);
        }

        .btn-back i {
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Main Content -->
            <div class="col-12 main-content">
                <div class="container py-4">
                    <a href="dashboard.php" class="btn-back">
                        <i class="fas fa-arrow-left"></i> Back to Dashboard
                    </a>
                    <?php if ($group): ?>
                        <?php if ($is_leader): ?>
                            <div class="alert alert-info mb-3">
                                <i class="fas fa-crown"></i> You are the group leader and can upload documents.
                            </div>
                            <div class="upload-card">
                                <h3 class="mb-4">Submit Google Drive Link</h3>
                                <form action="submit_drive_link.php" method="POST">
                                    <input type="hidden" name="group_id" value="<?php echo $group['id']; ?>">
                                    <div class="mb-4">
                                        <label class="form-label">Document Title</label>
                                        <input type="text" name="title" class="form-control" required>
                                    </div>
                                    <div class="mb-4">
                                        <label class="form-label">Google Drive Link</label>
                                        <input type="url" name="drive_link" class="form-control" placeholder="https://drive.google.com/..." required pattern="https://drive\.google\.com/.*">
                                        <small class="text-muted">Paste the shareable Google Drive link to your document.</small>
                                    </div>
                                    <div class="text-end">
                                        <button type="submit" class="btn btn-upload">
                                            <i class="fas fa-paper-plane me-2"></i>Submit Link
                                        </button>
                                    </div>
                                </form>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning mb-3">
                                <i class="fas fa-info-circle"></i> Only the group leader can upload documents.
                            </div>
                        <?php endif; ?>
                        <div class="upload-card">
                            <h3 class="mb-4">Research Group Details</h3>
                            <div class="row">
                                <div class="col-md-6">
                                    <p><strong>Group Name:</strong> <?php echo htmlspecialchars($group['group_name']); ?></p>
                                    <p><strong>Research Title:</strong> <?php echo htmlspecialchars($group['research_title']); ?></p>
                                </div>
                                <div class="col-md-6">
                                    <p><strong>Defense Type:</strong> <?php echo htmlspecialchars($group['defense_type'] ?? 'Not set'); ?></p>
                                    <p><strong>Defense Date:</strong> <?php echo $group['defense_date'] ? date('F j, Y', strtotime($group['defense_date'])) : 'Not scheduled'; ?></p>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info">
                            You are not currently assigned to any research group.
                            Please contact your advisor or department coordinator.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // File upload preview
        document.querySelector('input[type="file"]').addEventListener('change', function(e) {
            const fileName = e.target.files[0]?.name;
            if (fileName) {
                const uploadText = this.closest('.custom-file-upload').querySelector('h5');
                uploadText.textContent = fileName;
            }
        });
    </script>
</body>
</html>
