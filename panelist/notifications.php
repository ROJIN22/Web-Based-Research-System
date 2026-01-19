<?php
session_start();
require_once('../db/database.php');

// Get all notifications for the current panelist
$stmt = $conn->prepare("
    SELECT n.*, ds.defense_date, ds.defense_time, ds.venue,
           rg.group_name, rg.research_title, ds.defense_type
    FROM notifications n
    JOIN defense_schedules ds ON n.defense_id = ds.id
    JOIN research_groups rg ON ds.group_id = rg.id
    WHERE n.user_id = ?
    ORDER BY n.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get unread notifications count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$_SESSION['user_id']]);
$unread_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - Research Repository System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --pure-white: #ffffff;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --border-light: #e5e7eb;
            --success-green: #10b981;
            --light-green: #d1fae5;
            --warning-orange: #f59e0b;
            --light-orange: #fed7aa;
            --error-red: #ef4444;
            --light-red: #fecaca;
            --shadow-soft: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-medium: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-large: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --gradient-primary: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
            --gradient-secondary: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            --gradient-success: linear-gradient(135deg, #10b981 0%, #059669 100%);
            --gradient-background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: var(--gradient-background);
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: var(--text-dark);
            min-height: 100vh;
            padding: 2rem 0;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            padding: 0 1rem;
        }

        .page-header {
            background: var(--gradient-primary);
            padding: 3rem 2rem;
            border-radius: 20px;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-large);
            position: relative;
            overflow: hidden;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: var(--gradient-secondary);
            border-radius: 50%;
            transform: translate(50%, -50%);
            opacity: 0.1;
        }

        .page-header h2 {
            color: var(--pure-white);
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0;
            position: relative;
            z-index: 2;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .mark-all-read-btn {
            background: var(--gradient-secondary);
            color: var(--text-dark);
            border: none;
            padding: 0.875rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-medium);
            position: relative;
            z-index: 2;
        }

        .mark-all-read-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-large);
            background: var(--warning-orange);
        }

        .mark-all-read-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .notifications-container {
            background: var(--pure-white);
            border-radius: 20px;
            box-shadow: var(--shadow-large);
            overflow: hidden;
            border: 1px solid var(--border-light);
        }

        .notifications-header {
            background: var(--light-blue);
            padding: 1.5rem 2rem;
            border-bottom: 1px solid var(--border-light);
        }

        .notifications-header h4 {
            color: var(--primary-blue);
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .notification-item {
            padding: 1.5rem 2rem;
            border-bottom: 1px solid var(--border-light);
            transition: all 0.3s ease;
            position: relative;
            background: var(--pure-white);
        }

        .notification-item:last-child {
            border-bottom: none;
        }

        .notification-item:hover {
            background: var(--light-blue);
            transform: translateX(5px);
        }

        .notification-item.unread {
            background: var(--light-yellow);
            border-left: 4px solid var(--accent-yellow);
        }

        .notification-item.unread::before {
            content: '';
            position: absolute;
            top: 1rem;
            right: 1rem;
            width: 10px;
            height: 10px;
            background: var(--accent-yellow);
            border-radius: 50%;
            box-shadow: 0 0 10px rgba(251, 191, 36, 0.5);
        }

        .notification-content {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
        }

        .notification-icon {
            width: 50px;
            height: 50px;
            background: var(--gradient-secondary);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-dark);
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .notification-details {
            flex: 1;
        }

        .notification-message {
            color: var(--text-dark);
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 0.5rem;
            line-height: 1.4;
        }

        .notification-meta {
            display: flex;
            align-items: center;
            gap: 1rem;
            color: var(--text-light);
            font-size: 0.9rem;
        }

        .notification-meta i {
            color: var(--secondary-blue);
        }

        .notification-time {
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }

        .notification-type {
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }

        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--text-light);
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--secondary-blue);
            margin-bottom: 1rem;
            opacity: 0.5;
        }

        .empty-state h4 {
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }

        .empty-state p {
            margin: 0;
        }

        .alert {
            border-radius: 12px;
            padding: 1.5rem;
            border: none;
            font-weight: 500;
        }

        .alert-info {
            background: var(--light-blue);
            color: var(--primary-blue);
            border-left: 4px solid var(--secondary-blue);
        }

        .alert-success {
            background: var(--light-green);
            color: var(--success-green);
            border-left: 4px solid var(--success-green);
        }

        /* Notification animations */
        .notification-item {
            animation: slideInLeft 0.5s ease-out;
        }

        .notification-item:nth-child(even) {
            animation-delay: 0.1s;
        }

        .notification-item:nth-child(odd) {
            animation-delay: 0.2s;
        }

        @keyframes slideInLeft {
            from {
                opacity: 0;
                transform: translateX(-30px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        /* Responsive design */
        @media (max-width: 768px) {
            body {
                padding: 1rem 0;
            }

            .page-header {
                padding: 2rem 1.5rem;
                margin-bottom: 1.5rem;
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }

            .page-header h2 {
                font-size: 2rem;
            }

            .notification-item {
                padding: 1rem 1.5rem;
            }

            .notification-content {
                flex-direction: column;
                gap: 0.8rem;
            }

            .notification-icon {
                width: 40px;
                height: 40px;
                font-size: 1rem;
            }

            .notification-meta {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }

            .empty-state {
                padding: 3rem 1.5rem;
            }

            .empty-state i {
                font-size: 3rem;
            }
        }

        /* Badge styles */
        .notification-badge {
            background: var(--gradient-primary);
            color: var(--pure-white);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        /* Status indicators */
        .status-new {
            background: var(--gradient-secondary);
            color: var(--text-dark);
        }

        .status-read {
            background: var(--border-light);
            color: var(--text-light);
        }

        .back-button {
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
            background: var(--pure-white);
            border-radius: 8px;
            border: none;
            box-shadow: 0 4px 15px rgba(10, 45, 163, 0.2);
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--pure-white);
            background: var(--primary-blue);
        }

        .back-button i {
            transition: transform 0.3s ease;
        }

        .back-button:hover i {
            transform: translateX(-3px);
        }

        /* Loading spinner */
        .spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            <span>Back to Dashboard</span>
        </a>
        
        <div class="page-header">
            <h2>
                <i class="fas fa-bell"></i>
                Notifications
            </h2>
            <?php if ($unread_count > 0): ?>
            <button id="markAllReadBtn" class="mark-all-read-btn">
                <i class="fas fa-check-double"></i>
                <span>Mark All as Read (<?php echo $unread_count; ?>)</span>
            </button>
            <?php endif; ?>
        </div>
        
        <!-- Success/Error Messages -->
        <div id="alertContainer"></div>
        
        <div class="notifications-container">
            <?php if (empty($notifications)): ?>
                <div class="empty-state">
                    <i class="fas fa-bell-slash"></i>
                    <h4>No Notifications</h4>
                    <p>You don't have any notifications at the moment.</p>
                </div>
            <?php else: ?>
                <div class="notifications-header">
                    <h4>
                        <i class="fas fa-list"></i>
                        Recent Notifications
                        <?php if ($unread_count > 0): ?>
                            <span class="notification-badge status-new"><?php echo $unread_count; ?> Unread</span>
                        <?php endif; ?>
                    </h4>
                </div>
                
                <?php foreach ($notifications as $index => $notif): ?>
                    <div class="notification-item <?php echo !$notif['is_read'] ? 'unread' : ''; ?>" data-notification-id="<?php echo $notif['id']; ?>">
                        <div class="notification-content">
                            <div class="notification-icon">
                                <i class="fas fa-info-circle"></i>
                            </div>
                            <div class="notification-details">
                                <div class="notification-message">
                                    <strong><?php echo htmlspecialchars($notif['title'] ?? 'Notification'); ?></strong><br>
                                    <?php echo htmlspecialchars($notif['message']); ?>
                                </div>
                                <div class="notification-meta">
                                    <div class="notification-time">
                                        <i class="fas fa-clock"></i>
                                        <?php echo date('F j, Y g:i A', strtotime($notif['created_at'])); ?>
                                    </div>
                                    <?php if (isset($notif['defense_type'])): ?>
                                        <div class="notification-type">
                                            <i class="fas fa-shield-alt"></i>
                                            <?php echo htmlspecialchars($notif['defense_type']); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (isset($notif['group_name'])): ?>
                                        <div class="notification-type">
                                            <i class="fas fa-users"></i>
                                            <?php echo htmlspecialchars($notif['group_name']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if (!$notif['is_read']): ?>
                                <span class="notification-badge status-new">New</span>
                            <?php else: ?>
                                <span class="notification-badge status-read">Read</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const markAllReadBtn = document.getElementById('markAllReadBtn');
            const alertContainer = document.getElementById('alertContainer');
            
            // Mark All as Read functionality
            if (markAllReadBtn) {
                markAllReadBtn.addEventListener('click', function() {
                    const button = this;
                    const originalContent = button.innerHTML;
                    
                    // Show loading state
                    button.disabled = true;
                    button.innerHTML = '<div class="spinner"></div><span>Marking as read...</span>';
                    
                    fetch('mark_all_notifications_read.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        }
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Show success message
                            showAlert('success', data.message || 'All notifications marked as read!');
                            
                            // Remove unread styling from all notification items
                            document.querySelectorAll('.notification-item.unread').forEach(item => {
                                item.classList.remove('unread');
                                const badge = item.querySelector('.status-new');
                                if (badge) {
                                    badge.textContent = 'Read';
                                    badge.classList.remove('status-new');
                                    badge.classList.add('status-read');
                                }
                            });
                            
                            // Hide the Mark All as Read button
                            button.style.display = 'none';
                            
                            // Update notifications header
                            const unreadBadge = document.querySelector('.notification-badge.status-new');
                            if (unreadBadge && unreadBadge.textContent.includes('Unread')) {
                                unreadBadge.style.display = 'none';
                            }
                            
                        } else {
                            showAlert('error', data.message || 'Failed to mark notifications as read');
                            button.disabled = false;
                            button.innerHTML = originalContent;
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        showAlert('error', 'An error occurred while marking notifications as read');
                        button.disabled = false;
                        button.innerHTML = originalContent;
                    });
                });
            }
            
            // Function to show alert messages
            function showAlert(type, message) {
                const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
                const iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle';
                
                const alertHtml = `
                    <div class="alert ${alertClass} alert-dismissible fade show" role="alert">
                        <i class="fas ${iconClass} me-2"></i>
                        ${message}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                `;
                
                alertContainer.innerHTML = alertHtml;
                
                // Auto-dismiss after 5 seconds
                setTimeout(() => {
                    const alert = alertContainer.querySelector('.alert');
                    if (alert) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 5000);
            }
            
            // Add click animation to notification items
            const notificationItems = document.querySelectorAll('.notification-item');
            
            notificationItems.forEach(item => {
                item.addEventListener('click', function() {
                    this.style.transform = 'scale(0.98)';
                    setTimeout(() => {
                        this.style.transform = '';
                    }, 150);
                });
            });

            // Auto-refresh notifications every 30 seconds
            setInterval(() => {
                console.log('Checking for new notifications...');
                // You can implement AJAX refresh here if needed
            }, 30000);
        });
    </script>
</body>
</html>
<style>
    :root {
        --primary-blue: #1e3a8a;
        --secondary-blue: #3b82f6;
        --light-blue: #dbeafe;
        --accent-yellow: #fbbf24;
        --light-yellow: #fef3c7;
        --pure-white: #ffffff;
        --text-dark: #1f2937;
        --text-light: #6b7280;
        --border-light: #e5e7eb;
        --success-green: #10b981;
        --light-green: #d1fae5;
        --warning-orange: #f59e0b;
        --light-orange: #fed7aa;
        --error-red: #ef4444;
        --light-red: #fecaca;
        --shadow-soft: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        --shadow-medium: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        --shadow-large: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        --gradient-primary: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
        --gradient-secondary: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
        --gradient-success: linear-gradient(135deg, #10b981 0%, #059669 100%);
        --gradient-background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
    }

    /* Dashboard Notification Dropdown Styles */
    .notification-dropdown .btn-notification {
        background: var(--gradient-primary);
        border: none;
        color: white;
        padding: 12px 16px;
        border-radius: 12px;
        transition: all 0.3s ease;
        box-shadow: var(--shadow-medium);
    }

    .notification-dropdown .btn-notification:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-large);
    }

    .notification-count {
        position: absolute;
        top: -8px;
        right: -8px;
        background: var(--gradient-secondary);
        color: white;
        border-radius: 50%;
        width: 24px;
        height: 24px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        font-weight: 600;
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0% { transform: scale(1); }
        50% { transform: scale(1.1); }
        100% { transform: scale(1); }
    }

    .notification-dropdown-menu {
        width: 380px;
        border: none;
        border-radius: 16px;
        box-shadow: var(--shadow-large);
        padding: 0;
        overflow: hidden;
    }

    .dropdown-header {
        background: var(--gradient-primary);
        color: white;
        padding: 1rem 1.5rem;
        border-bottom: none;
    }

    .dropdown-header h6 {
        margin: 0;
        font-weight: 600;
    }

    .notification-item-dropdown {
        padding: 1rem 1.5rem;
        border-bottom: 1px solid var(--border-light);
        display: flex;
        align-items: flex-start;
        gap: 12px;
        transition: all 0.3s ease;
        position: relative;
    }

    .notification-item-dropdown:hover {
        background: var(--light-blue);
        transform: translateX(4px);
    }

    .notification-icon-small {
        width: 40px;
        height: 40px;
        background: var(--gradient-secondary);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        flex-shrink: 0;
    }

    .notification-content-small {
        flex: 1;
        min-width: 0;
    }

    .notification-text {
        font-size: 0.9rem;
        font-weight: 500;
        color: var(--text-dark);
        line-height: 1.4;
        margin-bottom: 4px;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .notification-time-small {
        font-size: 0.75rem;
        color: var(--text-light);
    }

    .notification-dot {
        width: 8px;
        height: 8px;
        background: var(--accent-yellow);
        border-radius: 50%;
        position: absolute;
        top: 1rem;
        right: 1rem;
        animation: glow 2s infinite;
    }

    @keyframes glow {
        0%, 100% { box-shadow: 0 0 5px var(--accent-yellow); }
        50% { box-shadow: 0 0 15px var(--accent-yellow), 0 0 25px var(--accent-yellow); }
    }

    .view-all-btn {
        background: var(--light-blue);
        color: var(--primary-blue);
        font-weight: 600;
        padding: 0.75rem;
        transition: all 0.3s ease;
    }

    .view-all-btn:hover {
        background: var(--secondary-blue);
        color: white;
    }

    /* Enhanced Notification Page Styles */
    .notifications-container {
        background: var(--pure-white);
        border-radius: 20px;
        box-shadow: var(--shadow-large);
        overflow: hidden;
        border: 1px solid var(--border-light);
    }

    .notifications-header {
        background: var(--gradient-primary);
        padding: 2rem;
        color: white;
        position: relative;
        overflow: hidden;
    }

    .notifications-header::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -20%;
        width: 200px;
        height: 200px;
        background: var(--gradient-secondary);
        border-radius: 50%;
        opacity: 0.1;
    }

    .notifications-header h4 {
        color: white;
        font-weight: 700;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        font-size: 1.5rem;
        position: relative;
        z-index: 2;
    }

    .notification-item {
        padding: 2rem;
        border-bottom: 1px solid var(--border-light);
        transition: all 0.4s ease;
        position: relative;
        background: var(--pure-white);
        cursor: pointer;
    }

    .notification-item:last-child {
        border-bottom: none;
    }

    .notification-item:hover {
        background: var(--light-blue);
        transform: translateX(8px);
        box-shadow: inset 4px 0 0 var(--secondary-blue);
    }

    .notification-item.unread {
        background: linear-gradient(90deg, var(--light-yellow) 0%, var(--pure-white) 100%);
        border-left: 6px solid var(--accent-yellow);
        position: relative;
    }

    .notification-item.unread::before {
        content: 'NEW';
        position: absolute;
        top: 1rem;
        right: 1rem;
        background: var(--gradient-secondary);
        color: white;
        padding: 0.25rem 0.75rem;
        border-radius: 20px;
        font-size: 0.7rem;
        font-weight: 700;
        letter-spacing: 0.5px;
        animation: bounce 2s infinite;
    }

    @keyframes bounce {
        0%, 20%, 50%, 80%, 100% { transform: translateY(0); }
        40% { transform: translateY(-5px); }
        60% { transform: translateY(-3px); }
    }

    .notification-content {
        display: flex;
        align-items: flex-start;
        gap: 1.5rem;
    }

    .notification-icon {
        width: 60px;
        height: 60px;
        background: var(--gradient-secondary);
        border-radius: 16px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 1.5rem;
        flex-shrink: 0;
        box-shadow: var(--shadow-medium);
        transition: all 0.3s ease;
    }

    .notification-item:hover .notification-icon {
        transform: scale(1.1) rotate(5deg);
    }

    .notification-details {
        flex: 1;
    }

    .notification-message {
        color: var(--text-dark);
        font-weight: 600;
        font-size: 1.2rem;
        margin-bottom: 0.75rem;
        line-height: 1.5;
    }

    .notification-meta {
        display: flex;
        align-items: center;
        gap: 1.5rem;
        color: var(--text-light);
        font-size: 0.95rem;
        flex-wrap: wrap;
    }

    .notification-meta i {
        color: var(--secondary-blue);
        margin-right: 0.5rem;
    }

    .notification-time,
    .notification-type {
        display: flex;
        align-items: center;
        background: var(--light-blue);
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-weight: 500;
    }

    .empty-state {
        text-align: center;
        padding: 5rem 2rem;
        color: var(--text-light);
    }

    .empty-state i {
        font-size: 5rem;
        color: var(--secondary-blue);
        margin-bottom: 2rem;
        opacity: 0.3;
        animation: float 3s ease-in-out infinite;
    }

    @keyframes float {
        0%, 100% { transform: translateY(0px); }
        50% { transform: translateY(-10px); }
    }

    .empty-state h4 {
        color: var(--text-dark);
        margin-bottom: 1rem;
        font-size: 1.5rem;
    }

    .empty-state p {
        margin: 0;
        font-size: 1.1rem;
    }

    /* Notification animations */
    .notification-item {
        animation: slideInRight 0.6s ease-out;
    }

    .notification-item:nth-child(even) {
        animation-delay: 0.1s;
    }

    .notification-item:nth-child(odd) {
        animation-delay: 0.2s;
    }

    @keyframes slideInRight {
        from {
            opacity: 0;
            transform: translateX(50px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }

    /* Responsive design */
    @media (max-width: 768px) {
        .notification-dropdown-menu {
            width: 320px;
        }
        
        .notification-item {
            padding: 1.5rem;
        }

        .notification-content {
            gap: 1rem;
        }

        .notification-icon {
            width: 50px;
            height: 50px;
            font-size: 1.2rem;
        }

        .notification-meta {
            gap: 1rem;
            flex-direction: column;
            align-items: flex-start;
        }
    }
    </style>