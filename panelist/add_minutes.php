<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/notification_handler.php');

// Get available defenses for the panelist
$stmt = $conn->prepare("
    SELECT ds.id, ds.defense_date, ds.defense_type,
           rg.group_name, rg.research_title
    FROM defense_schedules ds
    INNER JOIN research_groups rg ON ds.group_id = rg.id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    WHERE pa.panelist_id = ?
    AND ds.id NOT IN (SELECT defense_id FROM minutes)
    ORDER BY ds.defense_date DESC
");
$stmt->execute([$_SESSION['user_id']]);
$available_defenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $defense_id = $_POST['defense_id'];
        $start_time = $_POST['start_time'];
        $end_time = $_POST['end_time'];
        $venue = $_POST['venue'];
        $notes = $_POST['notes'];
        $recommendations = $_POST['recommendations'];

        // Get panelist name for notification
        $panelist_name = $_SESSION['full_name'] ?? 'A panelist';
        
        $stmt = $conn->prepare("
            INSERT INTO minutes (defense_id, panelist_id, start_time, end_time, venue, notes, recommendations, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'draft')
        ");
        
        $stmt->execute([
            $defense_id,
            $_SESSION['user_id'], // Add panelist ID
            $start_time,
            $end_time,
            $venue,
            $notes,
            $recommendations
        ]);

        // --- Notification Logic --- //
        // Get the group_id for the defense
        $stmt_group = $conn->prepare("SELECT group_id FROM defense_schedules WHERE id = ?");
        $stmt_group->execute([$defense_id]);
        $group_data = $stmt_group->fetch(PDO::FETCH_ASSOC);
        $group_id = $group_data ? $group_data['group_id'] : null;

         if ($group_id) {
            // Get all students in the group
            $stmt_students = $conn->prepare("SELECT u.id FROM users u INNER JOIN group_members gm ON u.id = gm.user_id WHERE gm.group_id = ? AND u.role = 'student'");
            $stmt_students->execute([$group_id]);
            $students = $stmt_students->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($students)) {
                $notification_data = [
                    'defense_id' => $defense_id,
                    'group_id' => $group_id,
                    'panelist_name' => $panelist_name
                ];
                sendAutomaticNotification('minutes_submitted', json_encode($notification_data), $students);
            }
        }
        // --- End Notification Logic --- //

        // Add admin notification for minutes submission
        require_once('../includes/notification_handler.php');
        
        // Get panelist name
        $stmt_panelist = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
        $stmt_panelist->execute([$_SESSION['user_id']]);
        $panelist_name = $stmt_panelist->fetchColumn();
        
        // Get group name
        $stmt_group = $conn->prepare("
            SELECT rg.group_name 
            FROM defense_schedules ds 
            JOIN research_groups rg ON ds.group_id = rg.id 
            WHERE ds.id = ?
        ");
        $stmt_group->execute([$defense_id]);
        $group_name = $stmt_group->fetchColumn();
        
        // Get admin users
        $stmt_admin = $conn->prepare("SELECT id FROM users WHERE role = 'admin'");
        $stmt_admin->execute();
        $admin_users = $stmt_admin->fetchAll(PDO::FETCH_ASSOC);
        
        // Send notification to all admin users
        foreach ($admin_users as $admin) {
            $message = "Defense minutes submitted by panelist {$panelist_name} for {$group_name}. Venue: {$venue}, Duration: {$start_time} - {$end_time}";
            sendNotification($admin['id'], $message, 'admin', 'Minutes Submitted');
        }
        header("Location: minutes.php?success=1");
        exit;
    } catch (PDOException $e) {
        $error = "Error adding minutes: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Defense Minutes - Research System</title>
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
            --shadow-soft: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-medium: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-large: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --gradient-primary: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
            --gradient-secondary: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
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
            padding: 2rem 1rem;
        }

        .container {
            max-width: 800px;
            margin: 0 auto;
        }

        .back-button {
            background: var(--gradient-primary);
            color: var(--pure-white);
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            margin-bottom: 2rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-soft);
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        .back-button i {
            margin-right: 8px;
        }

        .form-card {
            background: var(--pure-white);
            border-radius: 20px;
            padding: 3rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-large);
            border: 1px solid var(--border-light);
            position: relative;
            overflow: hidden;
        }

        .form-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-secondary);
        }

        .form-card h2 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 2rem;
            font-size: 2rem;
            position: relative;
        }

        .form-card h2::after {
            content: '';
            position: absolute;
            bottom: -8px;
            left: 0;
            width: 60px;
            height: 3px;
            background: var(--gradient-secondary);
            border-radius: 2px;
        }

        .form-label {
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 0.95rem;
        }

        .form-control, .form-select {
            border: 2px solid var(--border-light);
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background-color: var(--pure-white);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
            outline: none;
        }

        .form-control:hover, .form-select:hover {
            border-color: var(--secondary-blue);
        }

        textarea.form-control {
            resize: vertical;
            min-height: 120px;
        }

        .btn-submit {
            background: var(--gradient-secondary);
            color: var(--text-dark);
            border: none;
            padding: 16px 32px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-soft);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-submit:hover {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: var(--text-dark);
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        .btn-submit:active {
            transform: translateY(0);
        }

        .alert {
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 2rem;
            border: none;
            font-weight: 500;
        }

        .alert-danger {
            background-color: #fef2f2;
            color: #dc2626;
            border-left: 4px solid #dc2626;
        }

        .mb-3 {
            margin-bottom: 1.5rem !important;
        }

        .row .col-md-6:first-child {
            padding-right: 12px;
        }

        .row .col-md-6:last-child {
            padding-left: 12px;
        }

        /* Form animations */
        .form-card {
            animation: slideInUp 0.6s ease-out;
        }

        @keyframes slideInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Responsive design */
        @media (max-width: 768px) {
            body {
                padding: 1rem 0.5rem;
            }

            .form-card {
                padding: 2rem 1.5rem;
                margin: 0 0.5rem 2rem;
            }

            .form-card h2 {
                font-size: 1.75rem;
            }

            .row .col-md-6 {
                padding-left: 15px;
                padding-right: 15px;
                margin-bottom: 1rem;
            }

            .btn-submit {
                width: 100%;
                justify-content: center;
            }
        }

        /* Enhanced form styling */
        .form-floating {
            position: relative;
        }

        .form-floating > .form-control:focus ~ label,
        .form-floating > .form-control:not(:placeholder-shown) ~ label {
            color: var(--secondary-blue);
        }

        /* Custom select styling */
        .form-select {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23343a40' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m1 6 7 7 7-7'/%3e%3c/svg%3e");
        }

        .form-select:focus {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%233b82f6' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m1 6 7 7 7-7'/%3e%3c/svg%3e");
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="minutes.php" class="back-button">
            <i class="fas fa-arrow-left"></i>Back to Minutes
        </a>

        <div class="form-card">
            <h2><i class="fas fa-file-alt me-3"></i>Add Defense Minutes</h2>

            <?php if (isset($error)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-3">
                    <label class="form-label">
                        <i class="fas fa-calendar-check me-2"></i>Select Defense
                    </label>
                    <select name="defense_id" class="form-select" required>
                        <option value="">Choose a defense...</option>
                        <?php foreach ($available_defenses as $defense): ?>
                            <option value="<?php echo $defense['id']; ?>">
                                <?php echo htmlspecialchars($defense['group_name'] . ' - ' . $defense['research_title'] . 
                                    ' (' . date('F j, Y', strtotime($defense['defense_date'])) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="row mb-3">
                    <div class="col-md-6">
                        <label class="form-label">
                            <i class="fas fa-clock me-2"></i>Start Time
                        </label>
                        <input type="time" name="start_time" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">
                            <i class="fas fa-clock me-2"></i>End Time
                        </label>
                        <input type="time" name="end_time" class="form-control" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">
                        <i class="fas fa-map-marker-alt me-2"></i>Venue
                    </label>
                    <input type="text" name="venue" class="form-control" required placeholder="Enter defense venue">
                </div>

                <div class="mb-3">
                    <label class="form-label">
                        <i class="fas fa-sticky-note me-2"></i>Notes
                    </label>
                    <textarea name="notes" class="form-control" rows="5" required placeholder="Enter detailed notes about the defense proceedings..."></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label">
                        <i class="fas fa-lightbulb me-2"></i>Recommendations
                    </label>
                    <textarea name="recommendations" class="form-control" rows="5" required
                        placeholder="Enter each recommendation on a new line..."></textarea>
                </div>

                <button type="submit" class="btn btn-submit">
                    <i class="fas fa-save"></i>Save Minutes
                </button>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>