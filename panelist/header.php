<!-- Add this to your panelist's header/navigation -->
<?php
// Get unread notifications count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = FALSE");
$stmt->execute([$_SESSION['user_id']]);
$notification_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
?>

<div class="notification-icon position-relative">
    <a href="notifications.php" class="nav-link">
        <i class="fas fa-bell"></i>
        <?php if ($notification_count > 0): ?>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                <?php echo $notification_count; ?>
            </span>
        <?php endif; ?>
    </a>
</div>