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

// Get all schedules - Modified to exclude completed/passed defenses
$stmt = $conn->prepare("
    SELECT ds.*, 
           GROUP_CONCAT(DISTINCT u.full_name) as panelists
    FROM defense_schedules ds
    LEFT JOIN panel_assignments pa ON ds.id = pa.defense_id
    LEFT JOIN users u ON pa.panelist_id = u.id
    WHERE ds.group_id = ? 
    AND ds.defense_date >= CURRENT_DATE
    AND (ds.defense_result IS NULL OR ds.defense_result != 'Passed')
    AND ds.status != 'completed'
    GROUP BY ds.id
    ORDER BY ds.defense_date ASC
");
$stmt->execute([$group_id]);
$schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defense Schedules - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --light-blue: #3b82f6;
            --accent-yellow: #fbbf24;
            --dark-yellow: #f59e0b;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --medium-gray: #64748b;
            --dark-gray: #1e293b;
            --success-green: #10b981;
            --warning-orange: #f97316;
            --error-red: #ef4444;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-gray) 0%, #e2e8f0 100%);
            min-height: 100vh;
            color: var(--dark-gray);
            line-height: 1.6;
        }

        .main-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem;
            position: relative;
        }

        /* Enhanced Back Button */
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--pure-white);
            color: var(--primary-blue);
            text-decoration: none;
            border-radius: 50px;
            border: 2px solid var(--primary-blue);
            font-weight: 500;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }

        .back-button::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(59, 130, 246, 0.1), transparent);
            transition: left 0.5s;
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(30, 64, 175, 0.3);
        }

        .back-button:hover::before {
            left: 100%;
        }

        /* Glass Card Design */
        .glass-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 24px;
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 
                0 20px 25px -5px rgba(0, 0, 0, 0.1),
                0 10px 10px -5px rgba(0, 0, 0, 0.04),
                inset 0 1px 0 rgba(255, 255, 255, 0.1);
            padding: 2.5rem;
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .glass-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow), var(--primary-blue));
            background-size: 200% 100%;
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { background-position: 200% 0; }
            50% { background-position: -200% 0; }
        }

        .glass-card:hover {
            transform: translateY(-5px);
            box-shadow: 
                0 25px 50px -12px rgba(0, 0, 0, 0.15),
                0 20px 25px -5px rgba(30, 64, 175, 0.1);
        }

        /* Header Styling */
        .page-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-yellow));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
            position: relative;
        }

        .page-subtitle {
            color: var(--medium-gray);
            font-size: 1.1rem;
            font-weight: 400;
        }

        /* Enhanced Table Styling */
        .table-container {
            background: var(--pure-white);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(226, 232, 240, 0.8);
        }

        .table {
            margin: 0;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table thead {
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
        }

        .table thead th {
            color: var(--pure-white);
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 1.25rem 1rem;
            border: none;
            position: relative;
        }

        .table thead th:first-child {
            border-top-left-radius: 16px;
        }

        .table thead th:last-child {
            border-top-right-radius: 16px;
        }

        .table tbody tr {
            transition: all 0.2s ease;
            border-bottom: 1px solid rgba(226, 232, 240, 0.5);
        }

        .table tbody tr:hover {
            background: linear-gradient(90deg, rgba(59, 130, 246, 0.02), rgba(251, 191, 36, 0.02));
            transform: scale(1.01);
        }

        .table tbody tr:last-child {
            border-bottom: none;
        }

        .table tbody td {
            padding: 1.25rem 1rem;
            vertical-align: middle;
            border: none;
            font-weight: 500;
        }

        /* Defense Type Styling */
        .defense-type {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
            color: var(--pure-white);
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        /* Date and Time Styling */
        .schedule-date {
            font-weight: 600;
            color: var(--dark-gray);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .schedule-time {
            color: var(--medium-gray);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        /* Venue Styling */
        .venue-info {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--dark-gray);
            font-weight: 500;
        }

        /* Panelists Styling */
        .panelists-list {
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: var(--medium-gray);
            font-weight: 500;
        }

        /* Status Badge */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .status-upcoming {
            background: linear-gradient(135deg, var(--accent-yellow), var(--dark-yellow));
            color: var(--dark-gray);
            box-shadow: 0 2px 4px rgba(251, 191, 36, 0.3);
        }

        .status-completed {
            background: linear-gradient(135deg, var(--success-green), #059669);
            color: var(--pure-white);
            box-shadow: 0 2px 4px rgba(16, 185, 129, 0.3);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--medium-gray);
        }

        .empty-state-icon {
            font-size: 4rem;
            color: var(--accent-yellow);
            margin-bottom: 1.5rem;
            opacity: 0.7;
        }

        .empty-state-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--dark-gray);
            margin-bottom: 0.5rem;
        }

        .empty-state-message {
            font-size: 1rem;
            line-height: 1.6;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }

            .glass-card {
                padding: 1.5rem;
            }

            .page-title {
                font-size: 2rem;
            }

            .table-container {
                overflow-x: auto;
            }

            .table {
                min-width: 800px;
            }

            .panelists-list {
                max-width: 150px;
            }
        }

        /* Loading Animation */
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }

        .loading {
            animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            <span>Back to Dashboard</span>
        </a>

        <div class="glass-card">
            <div class="page-header">
                <h1 class="page-title">
                    <i class="fas fa-calendar-alt me-3"></i>
                    Defense Schedules
                </h1>
                <p class="page-subtitle">View your upcoming defense schedules and panel assignments</p>
            </div>

            <?php if (!empty($schedules)): ?>
                <div class="table-container">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>
                                    <i class="fas fa-shield-alt me-2"></i>
                                    Defense Type
                                </th>
                                <th>
                                    <i class="fas fa-calendar me-2"></i>
                                    Date
                                </th>
                                <th>
                                    <i class="fas fa-clock me-2"></i>
                                    Time
                                </th>
                                <th>
                                    <i class="fas fa-map-marker-alt me-2"></i>
                                    Venue
                                </th>
                                <th>
                                    <i class="fas fa-users me-2"></i>
                                    Panelists
                                </th>
                                <th>
                                    <i class="fas fa-info-circle me-2"></i>
                                    Status
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($schedules as $schedule): ?>
                                <tr>
                                    <td>
                                        <div class="defense-type">
                                            <i class="fas fa-graduation-cap"></i>
                                            <?php echo htmlspecialchars($schedule['defense_type']); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="schedule-date">
                                            <i class="fas fa-calendar-day text-primary"></i>
                                            <?php echo date('M j, Y', strtotime($schedule['defense_date'])); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="schedule-time">
                                            <i class="fas fa-clock text-warning"></i>
                                            <?php echo date('g:i A', strtotime($schedule['defense_time'])); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="venue-info">
                                            <i class="fas fa-location-dot text-success"></i>
                                            <?php echo htmlspecialchars($schedule['venue']); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="panelists-list" title="<?php echo htmlspecialchars($schedule['panelists'] ?? 'No panelists assigned'); ?>">
                                            <?php echo htmlspecialchars($schedule['panelists'] ?? 'No panelists assigned'); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-badge status-upcoming">
                                            <i class="fas fa-clock"></i>
                                            Upcoming
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon">
                        <i class="fas fa-calendar-times"></i>
                    </div>
                    <h3 class="empty-state-title">No Schedules Available</h3>
                    <p class="empty-state-message">
                        You don't have any upcoming defense schedules at the moment.<br>
                        Check back later or contact your advisor for more information.
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add loading animation on page load
        document.addEventListener('DOMContentLoaded', function() {
            const tableRows = document.querySelectorAll('.table tbody tr');
            tableRows.forEach((row, index) => {
                row.style.opacity = '0';
                row.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    row.style.transition = 'all 0.5s ease';
                    row.style.opacity = '1';
                    row.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });

        // Add tooltip functionality for long panelist names
        document.querySelectorAll('.panelists-list').forEach(element => {
            if (element.scrollWidth > element.clientWidth) {
                element.style.cursor = 'help';
            }
        });
    </script>
</body>
</html>