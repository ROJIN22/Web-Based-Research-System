<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

include '../db/database.php';

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Enhanced POST handler with comprehensive minutes storage and result processing
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get POST data with validation and sanitization
    $defense_id = trim($_POST['defense_id'] ?? '');
    $result = trim($_POST['result'] ?? '');
    $minutes = trim($_POST['minutes'] ?? '');
    $admin_feedback = trim($_POST['admin_feedback'] ?? '');
    $recommendations = trim($_POST['recommendations'] ?? '');
    $next_steps = trim($_POST['next_steps'] ?? '');
    
    // Enhanced validation
    $errors = [];
    
    if (empty($defense_id)) {
        $errors[] = 'Defense ID is required';
    }
    
    if (empty($result)) {
        $errors[] = 'Defense result is required';
    }
    
    if (empty($minutes)) {
        $errors[] = 'Defense minutes are required';
    }
    
    if (!empty($errors)) {
        $_SESSION['error_message'] = "Validation errors: " . implode(', ', $errors);
        $error_occurred = true;
    } else {
        $transaction_started = false;
        try {
            // Start transaction for data consistency
            $conn->beginTransaction();
            $transaction_started = true;
            
            // Ensure required columns exist in defense_schedules table
            $columns_to_add = [
                'admin_minutes' => 'TEXT',
                'recommendations' => 'TEXT',
                'next_steps' => 'TEXT',
                'detailed_feedback' => 'TEXT'
            ];
            
            foreach ($columns_to_add as $column => $type) {
                try {
                    $stmt = $conn->prepare("SHOW COLUMNS FROM defense_schedules LIKE ?");
                    $stmt->execute([$column]);
                    if ($stmt->rowCount() == 0) {
                        $conn->exec("ALTER TABLE defense_schedules ADD COLUMN $column $type");
                        error_log("Added $column column to defense_schedules table");
                    }
                } catch (Exception $e) {
                    error_log("Error adding $column column: " . $e->getMessage());
                }
            }

            // Update defense schedule with comprehensive result data
            $stmt = $conn->prepare("
                UPDATE defense_schedules 
                SET defense_result = ?, 
                    status = 'completed',
                    result_date = CURRENT_TIMESTAMP,
                    notification_sent = TRUE,
                    feedback = ?,
                    admin_minutes = ?,
                    recommendations = ?,
                    next_steps = ?,
                    detailed_feedback = ?
                WHERE id = ?
            ");
            
            $detailed_feedback = json_encode([
                'minutes' => $minutes,
                'admin_feedback' => $admin_feedback,
                'recommendations' => $recommendations,
                'next_steps' => $next_steps,
                'recorded_by' => $_SESSION['full_name'] ?? 'Administrator',
                'recorded_at' => date('Y-m-d H:i:s')
            ]);
            
            $stmt->execute([
                $result, 
                $admin_feedback, 
                $minutes, 
                $recommendations, 
                $next_steps, 
                $detailed_feedback, 
                $defense_id
            ]);

            // Update research group stage based on defense result and type
            if ($result === 'Passed') {
                // Get defense details to determine stage progression
                $stmt = $conn->prepare("
                    SELECT ds.defense_type, ds.group_id 
                    FROM defense_schedules ds 
                    WHERE ds.id = ?
                ");
                $stmt->execute([$defense_id]);
                $defense_info = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($defense_info) {
                    $new_stage = null;
                    
                    // Determine next stage based on defense type
                    switch ($defense_info['defense_type']) {
                        case 'title_hearing':
                            $new_stage = 'proposal';
                            break;
                        case 'proposal':
                        case 'proposal_defense':
                            $new_stage = 'final_defense';
                            break;
                        case 'final':
                        case 'final_defense':
                            $new_stage = 'completed';
                            break;
                    }
                    
                    // Update the group stage if a new stage is determined
                    if ($new_stage) {
                        $update_stmt = $conn->prepare("UPDATE research_groups SET stage = ? WHERE id = ?");
                        $update_stmt->execute([$new_stage, $defense_info['group_id']]);
                    }
                }
            }
            // Note: If defense result is 'Failed' or 'Revision Required', stage remains unchanged

            // Get defense details for comprehensive record keeping
            $stmt = $conn->prepare("
                SELECT ds.*, rg.group_name, rg.research_title, rg.id as group_id
                FROM defense_schedules ds
                LEFT JOIN research_groups rg ON ds.group_id = rg.id
                WHERE ds.id = ?
            ");
            $stmt->execute([$defense_id]);
            $defense_details = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($defense_details) {
                // Ensure minutes table has required columns
                $minutes_columns = [
                    'minute_type' => "VARCHAR(50) DEFAULT 'regular'",
                    'defense_id' => 'INT',
                    'defense_result' => 'VARCHAR(50)',
                    'admin_notes' => 'TEXT',
                    'student_visible' => 'BOOLEAN DEFAULT TRUE'
                ];
                
                foreach ($minutes_columns as $column => $definition) {
                    try {
                        $stmt = $conn->prepare("SHOW COLUMNS FROM minutes LIKE ?");
                        $stmt->execute([$column]);
                        if ($stmt->rowCount() == 0) {
                            $conn->exec("ALTER TABLE minutes ADD COLUMN $column $definition");
                            error_log("Added $column column to minutes table");
                        }
                    } catch (Exception $e) {
                        error_log("Error adding $column to minutes table: " . $e->getMessage());
                    }
                }

                // Create comprehensive minutes record for student access
                $stmt = $conn->prepare("
                    INSERT INTO minutes (
                        defense_id, panelist_id, start_time, end_time, venue, 
                        notes, recommendations, status, created_at, minute_type,
                        defense_result, admin_notes, student_visible
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'approved', NOW(), 'admin_defense', ?, ?, TRUE)
                ");
                
                $start_time = $defense_details['defense_time'] ?? '09:00:00';
                $end_time = date('H:i:s', strtotime($start_time . ' +2 hours'));
                $venue = $defense_details['venue'] ?? 'Conference Room';
                
                // Combine all feedback into comprehensive notes
                $comprehensive_notes = "DEFENSE MINUTES\n\n";
                $comprehensive_notes .= "Defense Date: " . date('F d, Y', strtotime($defense_details['defense_date'])) . "\n";
                $comprehensive_notes .= "Defense Time: " . date('g:i A', strtotime($start_time)) . " - " . date('g:i A', strtotime($end_time)) . "\n";
                $comprehensive_notes .= "Venue: " . $venue . "\n";
                $comprehensive_notes .= "Group: " . $defense_details['group_name'] . "\n";
                $comprehensive_notes .= "Research Title: " . $defense_details['research_title'] . "\n\n";
                $comprehensive_notes .= "DETAILED MINUTES:\n" . $minutes . "\n\n";
                
                if (!empty($admin_feedback)) {
                    $comprehensive_notes .= "ADMINISTRATOR FEEDBACK:\n" . $admin_feedback . "\n\n";
                }
                
                if (!empty($recommendations)) {
                    $comprehensive_notes .= "RECOMMENDATIONS:\n" . $recommendations . "\n\n";
                }
                
                if (!empty($next_steps)) {
                    $comprehensive_notes .= "NEXT STEPS:\n" . $next_steps . "\n\n";
                }
                
                $comprehensive_notes .= "RESULT: " . $result . "\n";
                $comprehensive_notes .= "Recorded by: " . ($_SESSION['full_name'] ?? 'Administrator') . "\n";
                $comprehensive_notes .= "Date Recorded: " . date('F d, Y g:i A');
                
                $stmt->execute([
                    $defense_id,
                    $_SESSION['user_id'],
                    $start_time,
                    $end_time,
                    $venue,
                    $comprehensive_notes,
                    $recommendations,
                    $result,
                    $admin_feedback
                ]);
            }

            // Enhanced notification system based on result
            if ($result === 'Failed') {
                // Log failed attempt
                $stmt = $conn->prepare("
                
                    INSERT INTO defense_attempts (group_id, defense_id, attempt_number, defense_date, defense_result, feedback)
                    SELECT group_id, id, 
                           COALESCE((SELECT MAX(attempt_number) FROM defense_attempts WHERE group_id = defense_schedules.group_id), 0) + 1,
                           defense_date, ?, ?
                    FROM defense_schedules WHERE id = ?
                ");
                $stmt->execute([$result, $admin_feedback, $defense_id]);
                
                // Create detailed notification for failed defense
                $notification_message = "Defense Result: FAILED - Your research defense did not meet the required standards. Please review the detailed feedback and recommendations provided. You may schedule a new defense after addressing the concerns mentioned in the minutes.";
            } elseif ($result === 'Passed') {
                $notification_message = "Congratulations! Defense Result: PASSED - Your research defense has been successfully completed. You can now view the complete defense minutes and proceed with your final requirements.";
            } elseif ($result === 'Revision Required') {
                $notification_message = "Defense Result: REVISION REQUIRED - Your defense shows promise but requires specific revisions. Please review the detailed recommendations and resubmit after making the necessary changes.";
            } else {
                $notification_message = "Your defense result has been recorded. Please check your dashboard for detailed feedback and next steps.";
            }
            
            // Send notifications to all group members
            $stmt = $conn->prepare("
                INSERT INTO notifications (user_id, message, type, created_at, is_read)
                SELECT gm.user_id, ?, 'defense_result', NOW(), FALSE
                FROM group_members gm
                JOIN defense_schedules ds ON gm.group_id = ds.group_id
                WHERE ds.id = ?
            ");
            $stmt->execute([$notification_message, $defense_id]);

            // Commit transaction
            $conn->commit();
            $transaction_started = false;
            
            header("Location: scheduling.php");
            exit;
            
        } catch(PDOException $e) {
            // Only rollback if transaction was actually started
            if ($transaction_started && $conn->inTransaction()) {
                $conn->rollback();
            }
            $_SESSION['error_message'] = "Error recording defense result: " . $e->getMessage();
            error_log("Database error in approve_defense.php: " . $e->getMessage());
            $error_occurred = true;
        } catch(Exception $e) {
            // Handle any other exceptions
            if ($transaction_started && $conn->inTransaction()) {
                $conn->rollback();
            }
            $_SESSION['error_message'] = "An unexpected error occurred: " . $e->getMessage();
            error_log("General error in approve_defense.php: " . $e->getMessage());
            $error_occurred = true;
        }
    }
}

// Get defense details
$defense_id = $_GET['defense_id'] ?? null;
if (!$defense_id) {
    header("Location: scheduling.php");
    exit;
}

$stmt = $conn->prepare("
    SELECT s.*, rg.group_name, rg.research_title, rg.id as group_id
    FROM defense_schedules s
    LEFT JOIN research_groups rg ON s.group_id = rg.id
    WHERE s.id = ?
");
$stmt->execute([$defense_id]);
$defense = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$defense) {
    header("Location: scheduling.php");
    exit;
}

// Get group members
$stmt = $conn->prepare("
    SELECT u.full_name, u.email, u.student_id, u.id as user_id
    FROM group_members gm
    JOIN users u ON gm.user_id = u.id
    WHERE gm.group_id = ?
    ORDER BY u.full_name
");
$stmt->execute([$defense['group_id']]);
$group_members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get any existing defense attempts
$stmt = $conn->prepare("
    SELECT attempt_number, defense_result, feedback, defense_date
    FROM defense_attempts
    WHERE group_id = ?
    ORDER BY attempt_number DESC
");
$stmt->execute([$defense['group_id']]);
$previous_attempts = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enhanced Defense Approval - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --primary-yellow: #fbbf24;
            --secondary-yellow: #fcd34d;
            --light-yellow: #fef3c7;
            --white: #ffffff;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
            --success-color: #10b981;
            --danger-color: #ef4444;
            --warning-color: #f59e0b;
            --blue-gradient: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            --yellow-gradient: linear-gradient(135deg, var(--primary-yellow) 0%, var(--secondary-yellow) 100%);
            --bg-gradient: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --shadow-2xl: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            --transition-fast: all 0.15s ease;
            --transition-normal: all 0.3s ease;
            --transition-slow: all 0.5s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg-gradient);
            min-height: 100vh;
            color: var(--gray-800);
            line-height: 1.6;
            overflow-x: hidden;
        }

        .page-loader {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 1;
            transition: opacity 0.5s ease;
        }

        .page-loader.fade-out {
            opacity: 0;
            pointer-events: none;
        }

        .loader-spinner {
            width: 60px;
            height: 60px;
            border: 4px solid var(--light-blue);
            border-top: 4px solid var(--primary-blue);
            border-radius: 50%;
            animation: spin 1s linear infinite;
            box-shadow: var(--shadow-lg);
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .main-container {
            padding: 2rem 1rem;
            max-width: 1400px;
            margin: 0 auto;
            opacity: 0;
            transform: translateY(20px);
            animation: fadeInUp 0.8s ease forwards;
        }

        @keyframes fadeInUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            background: var(--white);
            color: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            padding: 1rem 2rem;
            border-radius: 16px;
            text-decoration: none;
            font-weight: 600;
            font-size: 1rem;
            transition: var(--transition-normal);
            box-shadow: var(--shadow-md);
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
            background: linear-gradient(90deg, transparent, rgba(30, 64, 175, 0.1), transparent);
            transition: left 0.5s ease;
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--white);
            transform: translateY(-3px);
            box-shadow: var(--shadow-xl);
            text-decoration: none;
        }

        .back-button:hover::before {
            left: 100%;
        }

        .defense-form-card {
            background: var(--white);
            border-radius: 24px;
            padding: 3rem;
            box-shadow: var(--shadow-2xl);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
            transform: translateY(20px);
            opacity: 0;
            animation: slideInUp 0.8s ease 0.2s forwards;
        }

        .defense-form-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: var(--blue-gradient);
            background-size: 200% 100%;
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes shimmer {
            0%, 100% { background-position: 200% 0; }
            50% { background-position: -200% 0; }
        }

        @keyframes slideInUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .form-header {
            margin-bottom: 3rem;
            padding-bottom: 2rem;
            border-bottom: 3px solid var(--light-blue);
            text-align: center;
        }

        .form-title {
            color: var(--primary-blue);
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 1rem;
        }

        .form-title i {
            background: var(--blue-gradient);
            color: var(--white);
            padding: 1rem;
            border-radius: 16px;
            font-size: 1.5rem;
            box-shadow: var(--shadow-lg);
        }

        .form-subtitle {
            color: var(--gray-600);
            font-size: 1.1rem;
            font-weight: 400;
        }

        .defense-info {
            background: var(--light-blue);
            border-radius: 20px;
            padding: 2.5rem;
            margin-bottom: 3rem;
            border-left: 6px solid var(--primary-blue);
            transform: translateX(-20px);
            opacity: 0;
            animation: slideInRight 0.8s ease 0.4s forwards;
            position: relative;
            overflow: hidden;
        }

        .defense-info::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 200%;
            background: radial-gradient(circle, rgba(30, 64, 175, 0.05) 0%, transparent 70%);
            pointer-events: none;
        }

        @keyframes slideInRight {
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .defense-info h5 {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 1.4rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .defense-info p {
            color: var(--gray-700);
            font-size: 1.1rem;
            margin: 0.5rem 0;
            line-height: 1.6;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .defense-info i {
            color: var(--primary-yellow);
            font-size: 1.2rem;
            width: 20px;
        }

        .group-members {
            background: var(--gray-50);
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 3rem;
            border: 1px solid var(--gray-200);
        }

        .group-members h6 {
            color: var(--gray-700);
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .member-list {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }

        .member-item {
            background: var(--white);
            padding: 1rem;
            border-radius: 12px;
            border: 1px solid var(--gray-200);
            transition: var(--transition-normal);
        }

        .member-item:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .member-name {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }

        .member-id {
            font-size: 0.875rem;
            color: var(--gray-500);
        }

        .previous-attempts {
            background: var(--light-yellow);
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 3rem;
            border-left: 6px solid var(--warning-color);
        }

        .previous-attempts h6 {
            color: var(--warning-color);
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .attempt-item {
            background: var(--white);
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            border: 1px solid rgba(245, 158, 11, 0.2);
        }

        .form-group {
            margin-bottom: 2.5rem;
            transform: translateY(20px);
            opacity: 0;
            animation: fadeInUp 0.6s ease forwards;
        }

        .form-group:nth-child(1) { animation-delay: 0.6s; }
        .form-group:nth-child(2) { animation-delay: 0.7s; }
        .form-group:nth-child(3) { animation-delay: 0.8s; }
        .form-group:nth-child(4) { animation-delay: 0.9s; }
        .form-group:nth-child(5) { animation-delay: 1.0s; }

        .form-label {
            font-weight: 600;
            color: var(--gray-700);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 1.1rem;
        }

        .form-label i {
            color: var(--primary-yellow);
            font-size: 1.2rem;
            width: 20px;
        }

        .form-label .required {
            color: var(--danger-color);
            margin-left: 0.25rem;
        }

        .form-control, .form-select {
            background: var(--white);
            border: 2px solid var(--gray-300);
            color: var(--gray-800);
            border-radius: 16px;
            padding: 1.25rem 1.5rem;
            font-size: 1rem;
            transition: var(--transition-normal);
            box-shadow: var(--shadow-sm);
            width: 100%;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 4px rgba(30, 64, 175, 0.1), var(--shadow-lg);
            background: var(--white);
            outline: none;
            transform: translateY(-2px);
        }

        .form-control:hover, .form-select:hover {
            border-color: var(--secondary-blue);
            box-shadow: var(--shadow-md);
            transform: translateY(-1px);
        }

        .form-control::placeholder {
            color: var(--gray-400);
            font-style: italic;
        }

        .form-select {
            cursor: pointer;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 1rem center;
            background-repeat: no-repeat;
            background-size: 1.5em 1.5em;
            padding-right: 3rem;
        }

        textarea.form-control {
            resize: vertical;
            min-height: 150px;
            font-family: inherit;
            line-height: 1.6;
        }

        .char-counter {
            font-size: 0.875rem;
            color: var(--gray-500);
            text-align: right;
            margin-top: 0.5rem;
            transition: var(--transition-fast);
        }

        .char-counter.warning {
            color: var(--warning-color);
        }

        .char-counter.error {
            color: var(--danger-color);
        }

        .action-buttons {
            display: flex;
            gap: 1.5rem;
            justify-content: space-between;
            align-items: center;
            margin-top: 4rem;
            padding-top: 2.5rem;
            border-top: 3px solid var(--light-blue);
        }

        .btn-cancel {
            background: var(--white);
            color: var(--gray-600);
            border: 2px solid var(--gray-300);
            padding: 1rem 2.5rem;
            border-radius: 16px;
            font-weight: 600;
            font-size: 1rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            transition: var(--transition-normal);
            box-shadow: var(--shadow-sm);
        }

        .btn-cancel:hover {
            background: var(--gray-100);
            color: var(--gray-700);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            text-decoration: none;
        }

        .btn-submit {
            background: var(--blue-gradient);
            color: var(--white);
            border: none;
            padding: 1rem 3rem;
            border-radius: 16px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            transition: var(--transition-normal);
            box-shadow: var(--shadow-lg);
            position: relative;
            overflow: hidden;
        }

        .btn-submit::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-submit:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-2xl);
            background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
        }

        .btn-submit:hover::before {
            left: 100%;
        }

        .btn-submit:active {
            transform: translateY(-1px);
        }

        .btn-submit:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .btn-submit.loading {
            pointer-events: none;
            opacity: 0.8;
        }

        .btn-submit.loading i {
            animation: spin 1s linear infinite;
        }

        .alert {
            border-radius: 16px;
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
            border: none;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 1rem;
            box-shadow: var(--shadow-md);
            transform: translateY(-10px);
            opacity: 0;
            animation: slideDown 0.5s ease forwards;
        }

        @keyframes slideDown {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-success {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            border-left: 4px solid var(--success-color);
        }

        .alert-danger {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            border-left: 4px solid var(--danger-color);
        }

        .alert i {
            font-size: 1.25rem;
        }

        .form-control.is-invalid,
        .form-select.is-invalid {
            border-color: var(--danger-color);
            box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.1);
        }

        .form-control.is-valid,
        .form-select.is-valid {
            border-color: var(--success-color);
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.1);
        }

        .invalid-feedback {
            color: var(--danger-color);
            font-size: 0.875rem;
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .valid-feedback {
            color: var(--success-color);
            font-size: 0.875rem;
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        @media (max-width: 768px) {
            .main-container {
                padding: 1rem 0.5rem;
            }

            .defense-form-card {
                padding: 2rem 1.5rem;
                margin: 0 0.5rem;
                border-radius: 20px;
            }

            .form-title {
                font-size: 2rem;
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }

            .defense-info {
                padding: 2rem 1.5rem;
                margin-bottom: 2rem;
            }

            .group-members {
                padding: 1.5rem;
            }

            .member-list {
                grid-template-columns: 1fr;
            }

            .action-buttons {
                flex-direction: column-reverse;
                gap: 1rem;
            }

            .btn-cancel,
            .btn-submit {
                width: 100%;
                justify-content: center;
                padding: 1.25rem 2rem;
            }

            .form-control,
            .form-select {
                padding: 1rem 1.25rem;
            }
        }

        @media (max-width: 480px) {
            .defense-form-card {
                padding: 1.5rem 1rem;
            }

            .form-title {
                font-size: 1.75rem;
            }

            .defense-info h5 {
                font-size: 1.2rem;
            }

            .defense-info p {
                font-size: 1rem;
            }
        }

        .form-group {
            transition: var(--transition-normal);
        }

        .form-group:hover {
            transform: translateX(4px);
        }

        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--gray-100);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb {
            background: var(--primary-blue);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--secondary-blue);
        }
    </style>
</head>
<body>
    <div class="page-loader" id="pageLoader">
        <div class="loader-spinner"></div>
    </div>

    <div class="main-container">
        <a href="scheduling.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Scheduling
        </a>

        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
            </div>
        <?php endif; ?>

        <div class="defense-form-card">
            <div class="form-header">
                <h2 class="form-title">
                    <i class="fas fa-gavel"></i>
                    Enhanced Defense Result Recording
                </h2>
                <p class="form-subtitle">Complete comprehensive defense evaluation with detailed minutes and feedback for student review</p>
            </div>
            
            <div class="defense-info">
                <h5>
                    <i class="fas fa-users"></i>
                    <?php echo htmlspecialchars($defense['group_name']); ?>
                </h5>
                <p>
                    <i class="fas fa-book-open"></i>
                    <strong>Research Title:</strong> <?php echo htmlspecialchars($defense['research_title']); ?>
                </p>
                <p>
                    <i class="fas fa-calendar-alt"></i>
                    <strong>Defense Date:</strong> <?php echo date('F d, Y', strtotime($defense['defense_date'])); ?>
                </p>
                <p>
                    <i class="fas fa-clock"></i>
                    <strong>Defense Time:</strong> <?php echo date('g:i A', strtotime($defense['defense_time'])); ?>
                </p>
                <?php if (!empty($defense['venue'])): ?>
                <p>
                    <i class="fas fa-map-marker-alt"></i>
                    <strong>Venue:</strong> <?php echo htmlspecialchars($defense['venue']); ?>
                </p>
                <?php endif; ?>
            </div>

            <?php if (!empty($group_members)): ?>
            <div class="group-members">
                <h6>
                    <i class="fas fa-user-graduate"></i>
                    Group Members (<?php echo count($group_members); ?>)
                </h6>
                <div class="member-list">
                    <?php foreach ($group_members as $member): ?>
                    <div class="member-item">
                        <div class="member-name"><?php echo htmlspecialchars($member['full_name']); ?></div>
                       
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($previous_attempts)): ?>
            <div class="previous-attempts">
                <h6>
                    <i class="fas fa-history"></i>
                    Previous Defense Attempts (<?php echo count($previous_attempts); ?>)
                </h6>
                <?php foreach ($previous_attempts as $attempt): ?>
                <div class="attempt-item">
                    <strong>Attempt <?php echo $attempt['attempt_number']; ?>:</strong> 
                    <?php echo htmlspecialchars($attempt['defense_result']); ?> 
                    (<?php echo date('M d, Y', strtotime($attempt['defense_date'])); ?>)
                    <?php if (!empty($attempt['feedback'])): ?>
                    <br><small class="text-muted"><?php echo htmlspecialchars(substr($attempt['feedback'], 0, 100)) . '...'; ?></small>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <form method="POST" action="" id="defenseForm" novalidate>
                <input type="hidden" name="defense_id" value="<?php echo $defense_id; ?>">
                
                <div class="form-group">
                    <label for="result" class="form-label">
                        <i class="fas fa-clipboard-check"></i>
                        Defense Result <span class="required">*</span>
                    </label>
                    <select class="form-select" id="result" name="result" required>
                        <option value="">Select Defense Result</option>
                        <option value="Passed">Passed</option>
                        <option value="Failed">Failed</option>
                        <option value="Revision Required">Revision Required</option>
                    </select>
                    <div class="invalid-feedback">
                        <i class="fas fa-exclamation-triangle"></i>
                        Please select a defense result.
                    </div>
                </div>

                <div class="form-group">
                    <label for="minutes" class="form-label">
                        <i class="fas fa-file-alt"></i>
                        Comprehensive Defense Minutes <span class="required">*</span>
                    </label>
                    <textarea class="form-control" id="minutes" name="minutes" rows="10" required 
                              placeholder="Enter detailed minutes of the defense session including:
• Opening remarks and introductions
• Presentation summary and key points
• Questions raised by panel members
• Student responses and explanations
• Technical discussions and clarifications
• Panel observations and assessments
• Areas of strength and improvement
• Specific feedback on methodology, content, and presentation
• Overall evaluation and recommendations"></textarea>
                    <div class="char-counter" id="minutesCounter">0 characters</div>
                    <div class="invalid-feedback">
                        <i class="fas fa-exclamation-triangle"></i>
                        Please provide detailed defense minutes.
                    </div>
                </div>

                <div class="form-group">
                    <label for="admin_feedback" class="form-label">
                        <i class="fas fa-comment-alt"></i>
                        Administrator Feedback & Comments
                    </label>
                    <textarea class="form-control" id="admin_feedback" name="admin_feedback" rows="5" 
                              placeholder="Enter additional administrative feedback, observations, or comments about the defense process..."></textarea>
                    <div class="char-counter" id="feedbackCounter">0 characters</div>
                </div>

                

                <div class="action-buttons">
                    <a href="scheduling.php" class="btn-cancel">
                        <i class="fas fa-times"></i>
                        Cancel
                    </a>
                    <button type="submit" class="btn-submit" id="submitBtn" disabled>
                        <i class="fas fa-check"></i>
                        Submit Defense Result & Minutes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        window.addEventListener('load', function() {
            setTimeout(() => {
                document.getElementById('pageLoader').classList.add('fade-out');
            }, 500);
        });

        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('defenseForm');
            const submitBtn = document.getElementById('submitBtn');
            const resultSelect = document.getElementById('result');
            const minutesTextarea = document.getElementById('minutes');
            const feedbackTextarea = document.getElementById('admin_feedback');
            const recommendationsTextarea = document.getElementById('recommendations');
            const nextStepsTextarea = document.getElementById('next_steps');
            
            const counters = {
                minutes: document.getElementById('minutesCounter'),
                feedback: document.getElementById('feedbackCounter'),
                recommendations: document.getElementById('recommendationsCounter'),
                nextSteps: document.getElementById('nextStepsCounter')
            };

            function validateForm() {
                const result = resultSelect.value;
                const minutes = minutesTextarea.value.trim();
                
                let isValid = true;
                
                if (!result) {
                    resultSelect.classList.add('is-invalid');
                    resultSelect.classList.remove('is-valid');
                    isValid = false;
                } else {
                    resultSelect.classList.remove('is-invalid');
                    resultSelect.classList.add('is-valid');
                }
                
                if (minutes.length === 0) {
                    minutesTextarea.classList.add('is-invalid');
                    minutesTextarea.classList.remove('is-valid');
                    isValid = false;
                } else {
                    minutesTextarea.classList.remove('is-invalid');
                    minutesTextarea.classList.add('is-valid');
                }
                
                if (isValid) {
                    submitBtn.disabled = false;
                    submitBtn.style.opacity = '1';
                } else {
                    submitBtn.disabled = true;
                    submitBtn.style.opacity = '0.6';
                }
                
                return isValid;
            }

            function updateCharCounter(textarea, counter) {
                const length = textarea.value.length;
                let text = `${length} characters`;
                
                if (textarea === minutesTextarea) {
                    if (length < 100) {
                        counter.className = 'char-counter warning';
                    } else {
                        counter.className = 'char-counter';
                    }
                } else {
                    counter.className = 'char-counter';
                }
                
                counter.textContent = text;
            }

            function autoResize(textarea) {
                textarea.style.height = 'auto';
                textarea.style.height = textarea.scrollHeight + 'px';
            }

            // Event listeners
            resultSelect.addEventListener('change', function() {
                validateForm();
                updatePlaceholders();
            });
            
            minutesTextarea.addEventListener('input', function() {
                validateForm();
                updateCharCounter(this, counters.minutes);
                autoResize(this);
            });
            
            feedbackTextarea.addEventListener('input', function() {
                updateCharCounter(this, counters.feedback);
                autoResize(this);
            });
            
            recommendationsTextarea.addEventListener('input', function() {
                updateCharCounter(this, counters.recommendations);
                autoResize(this);
            });
            
            nextStepsTextarea.addEventListener('input', function() {
                updateCharCounter(this, counters.nextSteps);
                autoResize(this);
            });

            function updatePlaceholders() {
                const selectedValue = resultSelect.value;
                
                if (selectedValue === 'Failed') {
                    minutesTextarea.placeholder = `Enter comprehensive minutes of the defense session including:
• Specific areas where the defense was insufficient
• Questions that were not adequately answered
• Technical issues or gaps identified
• Detailed feedback for improvement
• Panel concerns and observations
• Recommendations for the next defense attempt`;
                    
                    nextStepsTextarea.placeholder = `Enter next steps for failed defense:
• Timeline for resubmission
• Required improvements or revisions
• Additional requirements before next attempt
• Recommended resources or support`;
                    
                } else if (selectedValue === 'Revision Required') {
                    minutesTextarea.placeholder = `Enter comprehensive minutes of the defense session including:
• Areas requiring revision or improvement
• Specific feedback on research methodology
• Suggestions for strengthening the work
• Panel recommendations and observations
• Timeline expectations for revisions`;
                    
                    nextStepsTextarea.placeholder = `Enter next steps for revision required:
• Specific revisions needed
• Timeline for resubmission
• Requirements for approval
• Additional documentation needed`;
                    
                } else if (selectedValue === 'Passed') {
                    minutesTextarea.placeholder = `Enter comprehensive minutes of the defense session including:
• Key discussions and questions raised
• Student responses and explanations
• Panel observations and commendations
• Technical aspects reviewed
• Strengths of the research work
• Final recommendations and congratulations`;
                    
                    nextStepsTextarea.placeholder = `Enter next steps for passed defense:
• Final documentation requirements
• Graduation procedures
• Publication recommendations
• Certificate or diploma processing`;
                }
            }

            // Initial setup
            validateForm();
            Object.keys(counters).forEach(key => {
                const textarea = document.getElementById(key === 'nextSteps' ? 'next_steps' : key);
                updateCharCounter(textarea, counters[key]);
                autoResize(textarea);
            });

            // Form submission
            form.addEventListener('submit', function(e) {
                if (!validateForm()) {
                    e.preventDefault();
                    const firstError = document.querySelector('.is-invalid');
                    if (firstError) {
                        firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        firstError.focus();
                    }
                    return;
                }
                
                submitBtn.classList.add('loading');
                submitBtn.innerHTML = '<i class="fas fa-spinner"></i> Submitting Defense Result...';
                submitBtn.disabled = true;
                
                const formElements = form.querySelectorAll('input, select, textarea, button');
                formElements.forEach(element => element.disabled = true);
            });

            // Enhanced interactions
            const formGroups = document.querySelectorAll('.form-group');
            formGroups.forEach((group, index) => {
                group.style.animationDelay = `${0.6 + (index * 0.1)}s`;
            });

            // Keyboard shortcuts
            document.addEventListener('keydown', function(e) {
                if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                    e.preventDefault();
                    if (!submitBtn.disabled) {
                        submitBtn.click();
                    }
                }
                
                if (e.key === 'Escape') {
                    if (confirm('Are you sure you want to cancel? Any unsaved changes will be lost.')) {
                        window.location.href = 'scheduling.php';
                    }
                }
            });

            // Prevent accidental page leave
            let formModified = false;
            document.querySelectorAll('#defenseForm input, #defenseForm select, #defenseForm textarea').forEach(element => {
                element.addEventListener('change', () => formModified = true);
                element.addEventListener('input', () => formModified = true);
            });

            window.addEventListener('beforeunload', function(e) {
                if (formModified && !submitBtn.classList.contains('loading')) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });

            form.addEventListener('submit', function() {
                formModified = false;
            });
        });
    </script>
</body>
</html>