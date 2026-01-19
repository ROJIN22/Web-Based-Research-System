<?php
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

session_start();
header('Content-Type: application/json');

// Check if user is admin and logged in
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

require_once('../db/database.php');

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Sanitize and validate input - using updated filters
        $systemName = filter_input(INPUT_POST, 'systemName', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $institutionName = filter_input(INPUT_POST, 'institutionName', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $systemEmail = filter_input(INPUT_POST, 'systemEmail', FILTER_SANITIZE_EMAIL);
        $timezone = filter_input(INPUT_POST, 'timezone', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $emailNotif = filter_input(INPUT_POST, 'emailNotif', FILTER_VALIDATE_INT) === 1 ? 1 : 0;
        $defenseReminder = filter_input(INPUT_POST, 'defenseReminder', FILTER_VALIDATE_INT) === 1 ? 1 : 0;
        $docUpdates = filter_input(INPUT_POST, 'docUpdates', FILTER_VALIDATE_INT) === 1 ? 1 : 0;
        $reminderDays = filter_input(INPUT_POST, 'reminderDays', FILTER_VALIDATE_INT);
        $autoBackup = filter_input(INPUT_POST, 'autoBackup', FILTER_VALIDATE_INT) === 1 ? 1 : 0;
        $backupFreq = filter_input(INPUT_POST, 'backupFreq', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $retentionDays = filter_input(INPUT_POST, 'retentionDays', FILTER_VALIDATE_INT);

        // Basic validation
        if (empty($systemName) || empty($institutionName) || !filter_var($systemEmail, FILTER_VALIDATE_EMAIL) || empty($timezone) || $reminderDays === false || $retentionDays === false) {
            $response['message'] = 'Invalid input provided.';
            echo json_encode($response);
            exit;
        }

        // Check if settings table exists and update, otherwise insert
        $tableExists = false;
        $stmt = $conn->prepare("SHOW TABLES LIKE 'system_settings'");
        $stmt->execute();
        if ($stmt->fetch()) {
            $tableExists = true;
        }

        if ($tableExists) {
            // Check if there's an existing record to update
            $stmt = $conn->prepare("SELECT COUNT(*) FROM system_settings");
            $stmt->execute();
            $count = $stmt->fetchColumn();

            if ($count > 0) {
                // Update existing settings
                $stmt = $conn->prepare("
                    UPDATE system_settings SET
                    system_name = :systemName,
                    institution_name = :institutionName,
                    system_email = :systemEmail,
                    timezone = :timezone,
                    email_notifications = :emailNotif,
                    defense_reminders = :defenseReminder,
                    document_updates = :docUpdates,
                    reminder_days = :reminderDays,
                    auto_backup = :autoBackup,
                    backup_frequency = :backupFreq,
                    retention_days = :retentionDays
                ");
            } else {
                // Insert new settings
                $stmt = $conn->prepare("
                    INSERT INTO system_settings (
                        system_name, institution_name, system_email, timezone,
                        email_notifications, defense_reminders, document_updates,
                        reminder_days, auto_backup, backup_frequency, retention_days
                    ) VALUES (
                        :systemName, :institutionName, :systemEmail, :timezone,
                        :emailNotif, :defenseReminder, :docUpdates,
                        :reminderDays, :autoBackup, :backupFreq, :retentionDays
                    )
                ");
            }
        } else {
            // If table doesn't exist, create it and then insert
            $conn->exec("
                CREATE TABLE system_settings (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    system_name VARCHAR(255) NOT NULL,
                    institution_name VARCHAR(255) NOT NULL,
                    system_email VARCHAR(255) NOT NULL,
                    timezone VARCHAR(50) NOT NULL,
                    email_notifications BOOLEAN NOT NULL,
                    defense_reminders BOOLEAN NOT NULL,
                    document_updates BOOLEAN NOT NULL,
                    reminder_days INT NOT NULL,
                    auto_backup BOOLEAN NOT NULL,
                    backup_frequency VARCHAR(50) NOT NULL,
                    retention_days INT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                )
            ");

            $stmt = $conn->prepare("
                INSERT INTO system_settings (
                    system_name, institution_name, system_email, timezone,
                    email_notifications, defense_reminders, document_updates,
                    reminder_days, auto_backup, backup_frequency, retention_days
                ) VALUES (
                    :systemName, :institutionName, :systemEmail, :timezone,
                    :emailNotif, :defenseReminder, :docUpdates,
                    :reminderDays, :autoBackup, :backupFreq, :retentionDays
                )
            ");
        }

        $stmt->bindParam(':systemName', $systemName);
        $stmt->bindParam(':institutionName', $institutionName);
        $stmt->bindParam(':systemEmail', $systemEmail);
        $stmt->bindParam(':timezone', $timezone);
        $stmt->bindParam(':emailNotif', $emailNotif, PDO::PARAM_INT);
        $stmt->bindParam(':defenseReminder', $defenseReminder, PDO::PARAM_INT);
        $stmt->bindParam(':docUpdates', $docUpdates, PDO::PARAM_INT);
        $stmt->bindParam(':reminderDays', $reminderDays, PDO::PARAM_INT);
        $stmt->bindParam(':autoBackup', $autoBackup, PDO::PARAM_INT);
        $stmt->bindParam(':backupFreq', $backupFreq);
        $stmt->bindParam(':retentionDays', $retentionDays, PDO::PARAM_INT);

        if ($stmt->execute()) {
            $response['success'] = true;
            $response['message'] = 'Settings updated successfully.';
        } else {
            $response['message'] = 'Failed to update settings.';
        }

    } catch (PDOException $e) {
        error_log("Database error: " . $e->getMessage());
        $response['message'] = 'Database error occurred.';
    } catch (Exception $e) {
        error_log("General error: " . $e->getMessage());
        $response['message'] = 'An unexpected error occurred.';
    }
} else {
    $response['message'] = 'Invalid request method.';
}

echo json_encode($response);
?>
