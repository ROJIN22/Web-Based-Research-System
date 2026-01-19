<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get research details including documents
$stmt = $conn->prepare("
    SELECT rg.*, ds.defense_type, ds.defense_date, ds.status
    FROM research_groups rg
    INNER JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN defense_schedules ds ON rg.id = ds.group_id
    WHERE gm.user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$research = $stmt->fetch(PDO::FETCH_ASSOC);

// Add this check after fetching research
if (!$research) {
    // Handle case where no research group is found
    $documents = [];
} else {
    // Get uploaded documents only if research group exists
    $stmt = $conn->prepare("
        SELECT rd.*, u.full_name as uploader
        FROM research_documents rd
        LEFT JOIN users u ON u.id = rd.uploaded_by
        WHERE rd.group_id = ?
        ORDER BY rd.uploaded_at DESC
    ");
    $stmt->execute([$research['id']]);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Research - Student Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-color: #e5e7eb;
            --success-green: #10b981;
            --warning-orange: #f59e0b;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--white) 50%, var(--light-yellow) 100%);
            min-height: 100vh;
            color: var(--text-dark);
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem;
        }

        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--white);
            color: var(--primary-blue);
            text-decoration: none;
            border-radius: 50px;
            border: 2px solid var(--primary-blue);
            font-weight: 500;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .btn-back:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(37, 99, 235, 0.3);
        }

        .research-card {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            border: 1px solid var(--border-color);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .research-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow));
        }

        .research-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.15);
        }

        .card-title {
            font-size: 1.75rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .card-title i {
            color: var(--primary-blue);
        }

        .research-header {
            background: linear-gradient(135deg, var(--light-blue), var(--light-yellow));
            padding: 1.5rem;
            border-radius: 15px;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--primary-blue);
        }

        .research-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }

        .research-subtitle {
            font-size: 1.125rem;
            color: var(--text-light);
            margin-bottom: 0;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-top: 1.5rem;
        }

        .info-item {
            background: var(--light-gray);
            padding: 1rem;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .info-item:hover {
            background: var(--white);
            border-color: var(--primary-blue);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .info-label {
            font-weight: 600;
            color: var(--text-dark);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
        }

        .info-label i {
            color: var(--primary-blue);
            width: 16px;
        }

        .info-value {
            color: var(--text-light);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 500;
            font-size: 0.875rem;
        }

        .status-badge.bg-success {
            background: linear-gradient(135deg, var(--success-green), #059669);
            color: var(--white);
        }

        .status-badge.bg-warning {
            background: linear-gradient(135deg, var(--warning-orange), #d97706);
            color: var(--white);
        }

        .documents-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .btn-upload {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--white);
            text-decoration: none;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: none;
        }

        .btn-upload:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(37, 99, 235, 0.4);
            color: var(--white);
        }

        .table-container {
            background: var(--white);
            border-radius: 15px;
            overflow: hidden;
            border: 1px solid var(--border-color);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .table {
            margin-bottom: 0;
        }

        .table thead {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
        }

        .table thead th {
            color: var(--white);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 1rem;
            border: none;
            font-size: 0.875rem;
        }

        .table tbody tr {
            transition: all 0.3s ease;
            border-bottom: 1px solid var(--border-color);
        }

        .table tbody tr:hover {
            background: var(--light-blue);
            transform: scale(1.01);
        }

        .table tbody tr:last-child {
            border-bottom: none;
        }

        .table td {
            padding: 1rem;
            vertical-align: middle;
            color: var(--text-dark);
        }

        .btn-download {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: linear-gradient(135deg, var(--accent-yellow), #f59e0b);
            color: var(--white);
            text-decoration: none;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.875rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .btn-download:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px -5px rgba(251, 191, 36, 0.4);
            color: var(--white);
        }

        .empty-state {
            text-align: center;
            padding: 3rem 2rem;
            background: linear-gradient(135deg, var(--light-blue), var(--light-yellow));
            border-radius: 15px;
            border: 2px dashed var(--primary-blue);
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--primary-blue);
            margin-bottom: 1rem;
            opacity: 0.7;
        }

        .empty-state h5 {
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .empty-state p {
            color: var(--text-light);
            margin-bottom: 1.5rem;
        }

        @media (max-width: 768px) {
            .container {
                padding: 1rem;
            }

            .research-card {
                padding: 1.5rem;
                margin-bottom: 1.5rem;
            }

            .card-title {
                font-size: 1.5rem;
            }

            .research-title {
                font-size: 1.25rem;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .documents-header {
                flex-direction: column;
                align-items: stretch;
            }

            .table-container {
                overflow-x: auto;
            }

            .table thead th,
            .table tbody td {
                padding: 0.75rem 0.5rem;
                font-size: 0.875rem;
            }

            .btn-download {
                padding: 0.375rem 0.75rem;
                font-size: 0.75rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="dashboard.php" class="btn-back">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <div class="research-card">
            <h3 class="card-title">
                <i class="fas fa-microscope"></i>
                Research Details
            </h3>
            
            <?php if ($research): ?>
                <div class="research-header">
                    <h4 class="research-title"><?php echo htmlspecialchars($research['group_name'] ?? ''); ?></h4>
                    <p class="research-subtitle"><?php echo htmlspecialchars($research['research_title'] ?? ''); ?></p>
                </div>

                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">
                            <i class="fas fa-shield-alt"></i>
                            Defense Type
                        </div>
                        <div class="info-value">
                            <?php echo htmlspecialchars($research['defense_type'] ?? 'Not set'); ?>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="info-label">
                            <i class="fas fa-calendar-alt"></i>
                            Defense Date
                        </div>
                        <div class="info-value">
                            <?php 
                            echo (is_array($research) && !empty($research['defense_date'])) 
                                ? date('F j, Y', strtotime($research['defense_date'])) 
                                : 'Not scheduled'; 
                            ?>
                        </div>
                    </div>

                    <div class="info-item">
                        <div class="info-label">
                            <i class="fas fa-info-circle"></i>
                            Status
                        </div>
                        <span class="status-badge bg-<?php echo (is_array($research) && ($research['status'] ?? '') === 'completed') ? 'success' : 'warning'; ?>">
                            <i class="fas fa-circle" style="font-size: 0.5rem;"></i>
                            <?php echo ucfirst($research['status'] ?? 'Pending'); ?>
                        </span>
                    </div>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-search"></i>
                    <h5>No Research Group Found</h5>
                    <p>You haven't been assigned to a research group yet.</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="research-card">
            <div class="documents-header">
                <h3 class="card-title">
                    <i class="fas fa-file-alt"></i>
                    Research Documents
                </h3>
                <a href="research_group.php" class="btn-upload">
                    <i class="fas fa-upload"></i>
                    Upload New
                </a>
            </div>
            
            <?php if (!empty($documents)): ?>
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Document Title</th>
                                <th>Uploaded By</th>
                                <th>Upload Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($documents as $doc): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <i class="fas fa-file-pdf text-danger"></i>
                                            <?php echo htmlspecialchars($doc['title']); ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($doc['uploader']); ?></td>
                                    <td><?php echo date('M d, Y h:i A', strtotime($doc['uploaded_at'])); ?></td>
                                    <td>
                                        <a href="../uploads/research_documents/<?php echo $doc['file_name']; ?>" 
                                           class="btn-download" target="_blank">
                                            <i class="fas fa-download"></i>
                                            Download
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-file-alt"></i>
                    <h5>No Documents Available</h5>
                    <p>No research documents have been uploaded yet.</p>
                    <a href="research_group.php" class="btn-upload">
                        <i class="fas fa-upload"></i>
                        Upload Document
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>