<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'advisor') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get defense minutes for advisor's assigned groups
$stmt = $conn->prepare("
    SELECT dm.*, ds.defense_date, ds.defense_type, rg.group_name, rg.research_title,
           CONCAT(p.first_name, ' ', p.last_name) as panelist_name
    FROM defense_minutes dm
    INNER JOIN defense_schedules ds ON dm.defense_id = ds.id
    INNER JOIN research_groups rg ON ds.group_id = rg.id
    INNER JOIN users p ON dm.panelist_id = p.id
    WHERE rg.advisor_id = ?
    ORDER BY dm.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$minutes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Minutes - Advisor Dashboard</title>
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
            --shadow-sm: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            --shadow-md: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            --shadow-lg: 0 1rem 3rem rgba(0, 0, 0, 0.175);
            --gradient-primary: linear-gradient(135deg, #0056b3 0%, #007bff 100%);
            --gradient-yellow: linear-gradient(135deg, #ffc107 0%, #ff8f00 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
            padding: 2rem;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        /* Header */
        .page-header {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-gray);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .header-content h1 {
            color: var(--primary-blue);
            font-size: 2rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
        }

        .header-content h1 i {
            margin-right: 1rem;
            color: var(--accent-yellow);
        }

        .header-content p {
            color: var(--text-muted);
            margin-top: 0.5rem;
            font-size: 1.1rem;
            margin-bottom: 0;
        }

        .back-btn {
            background: var(--gradient-primary);
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 86, 179, 0.3);
            color: white;
        }

        .back-btn i {
            margin-right: 0.5rem;
        }

        /* Minutes Cards */
        .minutes-card {
            background: var(--white);
            border-radius: 20px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-gray);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            margin-bottom: 2rem;
            overflow: hidden;
        }

        .minutes-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
        }

        .card-body {
            padding: 2rem;
        }

        .card-title {
            color: var(--primary-blue);
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
        }

        .card-title i {
            margin-right: 0.75rem;
            color: var(--accent-yellow);
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .info-item {
            display: flex;
            flex-direction: column;
        }

        .info-label {
            font-weight: 600;
            color: var(--text-dark);
            font-size: 0.9rem;
            margin-bottom: 0.25rem;
        }

        .info-value {
            color: var(--text-muted);
            font-size: 0.95rem;
        }

        .notes-section {
            background: var(--light-gray);
            border-radius: 12px;
            padding: 1.5rem;
            border-left: 4px solid var(--accent-yellow);
        }

        .notes-title {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
        }

        .notes-title i {
            margin-right: 0.5rem;
            color: var(--accent-yellow);
        }

        .notes-content {
            color: var(--text-dark);
            line-height: 1.6;
        }

        .card-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 1rem;
            border-top: 1px solid var(--border-gray);
            margin-top: 1.5rem;
        }

        .meta-info {
            color: var(--text-muted);
            font-size: 0.9rem;
        }

        .download-btn {
            background: var(--gradient-yellow);
            color: var(--text-dark);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
        }

        .download-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(255, 193, 7, 0.3);
            color: var(--text-dark);
        }

        .download-btn i {
            margin-right: 0.5rem;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            background: var(--white);
            border-radius: 20px;
            box-shadow: var(--shadow-md);
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--text-muted);
            margin-bottom: 1.5rem;
        }

        .empty-state h4 {
            color: var(--text-dark);
            margin-bottom: 1rem;
        }

        .empty-state p {
            color: var(--text-muted);
            font-size: 1.1rem;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }

            .page-header {
                padding: 1.5rem;
                flex-direction: column;
                align-items: flex-start;
            }

            .header-content h1 {
                font-size: 1.5rem;
            }

            .card-body {
                padding: 1.5rem;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .card-meta {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
            }
        }

        /* Loading Animation */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .minutes-card {
            animation: fadeInUp 0.6s ease forwards;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <div class="header-content">
                <h1>
                    <i class="fas fa-clipboard-list"></i>
                    Defense Minutes
                </h1>
                <p>Review defense minutes from your assigned research groups</p>
            </div>
            <a href="dashboard.php" class="back-btn">
                <i class="fas fa-arrow-left"></i>
                Back to Dashboard
            </a>
        </div>
        
        <?php if (empty($minutes)): ?>
            <div class="empty-state">
                <i class="fas fa-clipboard-list"></i>
                <h4>No Defense Minutes Available</h4>
                <p>There are no defense minutes from your assigned groups yet.</p>
            </div>
        <?php else: ?>
            <?php foreach ($minutes as $index => $minute): ?>
                <div class="minutes-card" style="animation-delay: <?php echo ($index * 0.1); ?>s;">
                    <div class="card-body">
                        <h5 class="card-title">
                            <i class="fas fa-calendar-alt"></i>
                            <?php echo htmlspecialchars($minute['defense_type']); ?> Defense
                        </h5>
                        
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Group</span>
                                <span class="info-value"><?php echo htmlspecialchars($minute['group_name']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Research Title</span>
                                <span class="info-value"><?php echo htmlspecialchars($minute['research_title']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Defense Date</span>
                                <span class="info-value"><?php echo date('M j, Y', strtotime($minute['defense_date'])); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Panelist</span>
                                <span class="info-value"><?php echo htmlspecialchars($minute['panelist_name']); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Time</span>
                                <span class="info-value"><?php echo date('g:i A', strtotime($minute['start_time'])); ?> - <?php echo date('g:i A', strtotime($minute['end_time'])); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Venue</span>
                                <span class="info-value"><?php echo htmlspecialchars($minute['venue']); ?></span>
                            </div>
                        </div>
                        
                        <div class="notes-section">
                            <h6 class="notes-title">
                                <i class="fas fa-sticky-note"></i>
                                Notes
                            </h6>
                            <div class="notes-content">
                                <?php echo nl2br(htmlspecialchars($minute['notes'])); ?>
                            </div>
                        </div>
                        
                        <div class="card-meta">
                            <span class="meta-info">
                                <i class="fas fa-clock me-1"></i>
                                Created: <?php echo date('M j, Y g:i A', strtotime($minute['created_at'])); ?>
                            </span>
                            
                            <?php if ($minute['attachment_path']): ?>
                                <a href="<?php echo htmlspecialchars($minute['attachment_path']); ?>" target="_blank" class="download-btn">
                                    <i class="fas fa-download"></i>
                                    Download Attachment
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>