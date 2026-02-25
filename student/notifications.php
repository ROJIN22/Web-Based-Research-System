<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

include '../db/database.php';

$stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC");
$stmt->bindParam(1, $_SESSION['user_id'], PDO::PARAM_INT);
$stmt->execute();
$result = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get unread count
$stmt_unread = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt_unread->execute([$_SESSION['user_id']]);
$unread_count = $stmt_unread->fetch(PDO::FETCH_ASSOC)['count'];

// Group notifications by date
$grouped_notifications = [];
foreach ($result as $notification) {
    $date = date('Y-m-d', strtotime($notification['created_at']));
    $grouped_notifications[$date][] = $notification;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --medium-gray: #64748b;
            --dark-gray: #1e293b;
            --success-green: #10b981;
            --danger-red: #ef4444;
            --warning-orange: #f59e0b;
            --info-blue: #3b82f6;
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
            max-width: 900px;
            margin: 0 auto;
            padding: 2rem;
            position: relative;
        }

        /* Back Button */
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
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -3px rgba(37, 99, 235, 0.3);
        }

        /* Page Header */
        .page-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
        }

        .page-subtitle {
            color: var(--medium-gray);
            font-size: 1.1rem;
            font-weight: 400;
        }

        /* Notification Stats */
        .notification-stats {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 25px -3px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-blue);
            display: block;
        }

        .stat-label {
            font-size: 0.9rem;
            color: var(--medium-gray);
            font-weight: 500;
        }

        /* Notifications Container */
        .notifications-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            overflow: hidden;
            max-height: 70vh;
            overflow-y: auto;
        }

        .notifications-container::-webkit-scrollbar {
            width: 6px;
        }

        .notifications-container::-webkit-scrollbar-track {
            background: #f1f5f9;
        }

        .notifications-container::-webkit-scrollbar-thumb {
            background: var(--accent-yellow);
            border-radius: 3px;
        }

        /* Date Group */
        .date-group {
            border-bottom: 1px solid #e2e8f0;
        }

        .date-group:last-child {
            border-bottom: none;
        }

        .date-header {
            background: linear-gradient(135deg, var(--light-yellow), #fef3c7);
            padding: 1rem 2rem;
            border-bottom: 1px solid rgba(251, 191, 36, 0.2);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .date-title {
            font-size: 1rem;
            font-weight: 600;
            color: var(--secondary-blue);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .date-title i {
            color: var(--accent-yellow);
        }

        /* Notification Items */
        .notification-item {
            padding: 1.5rem 2rem;
            border-bottom: 1px solid #f1f5f9;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .notification-item:last-child {
            border-bottom: none;
        }

        .notification-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(to bottom, var(--primary-blue), var(--accent-yellow));
            transform: scaleY(0);
            transition: transform 0.3s ease;
        }

        .notification-item:hover {
            background: linear-gradient(135deg, #fafbff, #f8fafc);
            transform: translateX(8px);
        }

        .notification-item:hover::before {
            transform: scaleY(1);
        }

        .notification-content {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
        }

        .notification-icon {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, var(--light-yellow), var(--accent-yellow));
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            color: var(--secondary-blue);
            flex-shrink: 0;
            margin-top: 2px;
        }

        .notification-details {
            flex: 1;
        }

        .notification-message {
            font-size: 1rem;
            font-weight: 500;
            color: var(--dark-gray);
            margin-bottom: 0.5rem;
            line-height: 1.5;
        }

        .notification-time {
            font-size: 0.85rem;
            color: var(--medium-gray);
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .notification-time i {
            color: var(--accent-yellow);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            background: var(--pure-white);
            border-radius: 20px;
            box-shadow: 0 10px 25px -3px rgba(0, 0, 0, 0.1);
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--accent-yellow);
            margin-bottom: 1.5rem;
            opacity: 0.8;
        }

        .empty-state h3 {
            color: var(--dark-gray);
            margin-bottom: 1rem;
            font-weight: 600;
        }

        .empty-state p {
            color: var(--medium-gray);
            font-size: 1.1rem;
        }

        /* Notification Types */
        .notification-item[data-type="info"] .notification-icon {
            background: linear-gradient(135deg, #dbeafe, #bfdbfe);
            color: var(--info-blue);
        }

        .notification-item[data-type="success"] .notification-icon {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            color: var(--success-green);
        }

        .notification-item[data-type="warning"] .notification-icon {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: var(--warning-orange);
        }

        .notification-item[data-type="danger"] .notification-icon {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            color: var(--danger-red);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }

            .page-title {
                font-size: 2rem;
                flex-direction: column;
                gap: 0.5rem;
            }

            .notification-stats {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }

            .notification-item {
                padding: 1rem 1.5rem;
            }

            .notification-content {
                gap: 0.75rem;
            }

            .notification-icon {
                width: 35px;
                height: 35px;
                font-size: 1rem;
            }

            .date-header {
                padding: 0.75rem 1.5rem;
            }
        }

        /* Animation */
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

        .notification-item {
            animation: fadeInUp 0.4s ease-out;
        }

        .notification-item:nth-child(1) { animation-delay: 0.1s; }
        .notification-item:nth-child(2) { animation-delay: 0.2s; }
        .notification-item:nth-child(3) { animation-delay: 0.3s; }
        .notification-item:nth-child(4) { animation-delay: 0.4s; }
        .notification-item:nth-child(5) { animation-delay: 0.5s; }

        .notifications-container {
            animation: fadeInUp 0.6s ease-out;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="page-title">
                        <i class="fas fa-bell"></i>
                        Notifications
                    </h1>
                    <p class="page-subtitle">Stay updated with your research activities</p>
                </div>
                <?php if ($unread_count > 0): ?>
                <button id="markAllReadBtn" class="btn btn-primary">
                    <i class="fas fa-check-double me-2"></i>
                    Mark All as Read (<?php echo $unread_count; ?>)
                </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($result)): ?>
        <div class="notification-stats">
            <div class="stat-item">
                <span class="stat-number"><?php echo count($result); ?></span>
                <span class="stat-label">Total Notifications</span>
            </div>
            <div class="stat-item">
                <span class="stat-number"><?php echo count($grouped_notifications); ?></span>
                <span class="stat-label">Days with Activity</span>
            </div>
            <div class="stat-item">
                <span class="stat-number"><?php echo !empty($result) ? date('M j', strtotime($result[0]['created_at'])) : 'N/A'; ?></span>
                <span class="stat-label">Latest Activity</span>
            </div>
        </div>
        <?php endif; ?>

        <?php if (empty($result)): ?>
            <div class="empty-state">
                <i class="fas fa-bell-slash"></i>
                <h3>No Notifications Yet</h3>
                <p>You'll see important updates and announcements here when they become available.</p>
            </div>
        <?php else: ?>
            <div class="notifications-container">
                <?php foreach ($grouped_notifications as $date => $notifications): ?>
                    <div class="date-group">
                        <div class="date-header">
                            <h3 class="date-title">
                                <i class="fas fa-calendar-day"></i>
                                <?php 
                                    $today = date('Y-m-d');
                                    $yesterday = date('Y-m-d', strtotime('-1 day'));
                                    
                                    if ($date === $today) {
                                        echo 'Today';
                                    } elseif ($date === $yesterday) {
                                        echo 'Yesterday';
                                    } else {
                                        echo date('F j, Y', strtotime($date));
                                    }
                                ?>
                            </h3>
                        </div>
                        <?php foreach ($notifications as $notification): ?>
                            <div class="notification-item" data-type="info">
                                <div class="notification-content">
                                    <div class="notification-icon">
                                        <i class="fas fa-info-circle"></i>
                                    </div>
                                    <div class="notification-details">
                                        <div class="notification-message">
                                            <?php echo htmlspecialchars($notification['message']); ?>
                                        </div>
                                        <div class="notification-time">
                                            <i class="fas fa-clock"></i>
                                            <?php echo date('g:i A', strtotime($notification['created_at'])); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const markAllReadBtn = document.getElementById('markAllReadBtn');
            
            if (markAllReadBtn) {
                markAllReadBtn.addEventListener('click', function() {
                    if (confirm('Are you sure you want to mark all notifications as read?')) {
                        fetch('mark_all_notifications_read.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            }
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                // Reload the page to reflect changes
                                location.reload();
                            } else {
                                alert('Error: ' + data.message);
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            alert('An error occurred while marking notifications as read.');
                        });
                    }
                });
            }
        });
    </script>
</body>
</html>