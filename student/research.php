<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// First get the student's group_id
$stmt = $conn->prepare("
    SELECT group_id 
    FROM group_members 
    WHERE user_id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);
$group_id = $result ? $result['group_id'] : null;

// Initialize $research as null
$research = null;

// Get research details only if group_id exists
if ($group_id) {
    try {
        $stmt = $conn->prepare("
            SELECT rg.*, u.full_name as advisor_name 
            FROM research_groups rg
            LEFT JOIN users u ON rg.advisor_id = u.id
            WHERE rg.id = ?
        ");
        $stmt->execute([$group_id]);
        $research = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Handle the error appropriately
        error_log("Database error: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Research - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #0056b3;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow: #e5e7eb;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-color: #e5e7eb;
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

        .main-container {
            max-width: 1200px;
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
            border-radius: 50px;
            border: 2px solid var(--primary-blue);
            font-weight: 500;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(37, 99, 235, 0.3);
        }

        .research-card {
            background: var(--white);
            border-radius: 20px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            border: 1px solid var(--border-color);
            overflow: hidden;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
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

        .card-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--white);
            padding: 2rem;
            border: none;
            position: relative;
            overflow: hidden;
        }

        .card-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            transform: rotate(45deg);
            animation: shimmer 3s infinite;
        }

        @keyframes shimmer {
            0% { transform: translateX(-100%) rotate(45deg); }
            100% { transform: translateX(100%) rotate(45deg); }
        }

        .card-title {
            font-size: 1.75rem;
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .card-body {
            padding: 2rem;
        }

        .research-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 1.5rem;
            padding: 1rem;
            background: linear-gradient(135deg, var(--light-blue), var(--light-yellow));
            border-radius: 12px;
            border-left: 4px solid var(--primary-blue);
        }

        .research-content {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-top: 1.5rem;
        }

        .abstract-section {
            background: var(--light-gray);
            padding: 1.5rem;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .abstract-section:hover {
            background: var(--white);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            transform: translateY(-2px);
        }

        .abstract-title {
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .abstract-text {
            color: var(--text-light);
            line-height: 1.7;
        }

        .info-section {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .info-item {
            background: var(--white);
            padding: 1rem;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .info-item:hover {
            border-color: var(--primary-blue);
            box-shadow: 0 2px 4px rgba(37, 99, 235, 0.1);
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
            margin-left: 1.5rem;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--white);
            border-radius: 20px;
            font-weight: 500;
            font-size: 0.875rem;
            margin-left: 1.5rem;
        }

        .no-research-alert {
            background: linear-gradient(135deg, var(--light-yellow), var(--white));
            border: 2px solid var(--accent-yellow);
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            color: var(--text-dark);
        }

        .no-research-alert i {
            font-size: 3rem;
            color: var(--accent-yellow);
            margin-bottom: 1rem;
        }

        .no-research-alert h5 {
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }

            .research-content {
                grid-template-columns: 1fr;
                gap: 1rem;
            }

            .card-header,
            .card-body {
                padding: 1.5rem;
            }

            .card-title {
                font-size: 1.5rem;
            }

            .research-title {
                font-size: 1.25rem;
            }
        }
    </style>
</head>
<body>
    <div class="main-container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <div class="research-card">
            <div class="card-header">
                <h4 class="card-title">
                    <i class="fas fa-microscope"></i>
                    Research Details
                </h4>
            </div>
            
            <div class="card-body">
                <?php if ($research): ?>
                    <div class="research-title">
                        <?php echo htmlspecialchars($research['research_title']); ?>
                    </div>
                    
                    <div class="research-content">
                        <div class="abstract-section">
                            <div class="abstract-title">
                                <i class="fas fa-file-alt"></i>
                                Abstract
                            </div>
                            <div class="abstract-text">
                                <?php echo nl2br(htmlspecialchars($research['abstract'] ?? 'No abstract available')); ?>
                            </div>
                        </div>
                        
                        <div class="info-section">
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-tags"></i>
                                    Keywords
                                </div>
                                <div class="info-value">
                                    <?php echo htmlspecialchars($research['keywords'] ?? 'No keywords specified'); ?>
                                </div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-user-tie"></i>
                                    Research Advisor
                                </div>
                                <div class="info-value">
                                    <?php echo htmlspecialchars($research['advisor_name'] ?? 'Not assigned'); ?>
                                </div>
                            </div>
                            
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-info-circle"></i>
                                    Status
                                </div>
                                <span class="status-badge">
                                    <i class="fas fa-circle" style="font-size: 0.5rem;"></i>
                                    <?php echo htmlspecialchars($research['status'] ?? 'Unknown'); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="no-research-alert">
                        <i class="fas fa-search"></i>
                        <h5>No Research Information Available</h5>
                        <p class="mb-0">You haven't been assigned to a research group yet. Please contact your administrator for more information.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>