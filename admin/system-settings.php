<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Fetch existing settings if available
$settings = [
    'systemName' => 'Research Repository System',
    'institutionName' => 'University Name',
    'systemEmail' => 'system@university.edu',
    'timezone' => 'Asia/Manila',
    'emailNotif' => true,
    'defenseReminder' => true,
    'docUpdates' => true,
    'reminderDays' => 3,
    'autoBackup' => true,
    'backupFreq' => 'weekly',
    'retentionDays' => 30
];

try {
    // Check if settings table exists
    $tableExists = false;
    $stmt = $conn->prepare("SHOW TABLES LIKE 'system_settings'");
    $stmt->execute();
    if ($stmt->fetch()) {
        $tableExists = true;
    }
    
    if ($tableExists) {
        $stmt = $conn->prepare("SELECT * FROM system_settings LIMIT 1");
        $stmt->execute();
        $dbSettings = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($dbSettings) {
            $settings = [
                'systemName' => $dbSettings['system_name'],
                'institutionName' => $dbSettings['institution_name'],
                'systemEmail' => $dbSettings['system_email'],
                'timezone' => $dbSettings['timezone'],
                'emailNotif' => (bool)$dbSettings['email_notifications'],
                'defenseReminder' => (bool)$dbSettings['defense_reminders'],
                'docUpdates' => (bool)$dbSettings['document_updates'],
                'reminderDays' => $dbSettings['reminder_days'],
                'autoBackup' => (bool)$dbSettings['auto_backup'],
                'backupFreq' => $dbSettings['backup_frequency'],
                'retentionDays' => $dbSettings['retention_days']
            ];
        }
    }
} catch (PDOException $e) {
    // Silently fail and use defaults
    error_log("Error fetching settings: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --light-blue: #3b82f6;
            --dark-blue: #1e3a8a;
            --navy-blue: #0f172a;
            --bright-yellow: #0056b3;
            --golden-yellow: #0056b3;
            --light-yellow: #0056b3;
            --pure-white: #ffffff;
            --off-white: #f8fafc;
            --light-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-gray: #64748b;
            --shadow-blue: rgba(30, 64, 175, 0.1);
            --shadow-yellow: rgba(251, 191, 36, 0.2);
        }

        * {
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--primary-blue) 50%, var(--dark-blue) 100%);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100vh;
            padding: 20px;
            color: var(--text-dark);
            position: relative;
        }

        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: 
                radial-gradient(circle at 20% 80%, rgba(251, 191, 36, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 80% 20%, rgba(255, 255, 255, 0.1) 0%, transparent 50%);
            pointer-events: none;
            z-index: -1;
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: var(--pure-white);
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: var(--pure-white);
            color: var(--primary-blue);
            border-radius: 12px;
            border: 2px solid var(--bright-yellow);
            box-shadow: 0 4px 20px var(--shadow-blue);
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px var(--shadow-yellow);
            color: var(--dark-blue);
            background: var(--light-yellow);
            border-color: var(--golden-yellow);
        }

        .back-button i {
            color: var(--bright-yellow);
            transition: all 0.3s ease;
        }

        .back-button:hover i {
            color: var(--golden-yellow);
            transform: translateX(-3px);
        }

        .main-content {
            max-width: 1200px;
            margin: 80px auto 0;
            padding: 0 20px;
        }

        .settings-card {
            background: var(--pure-white);
            border-radius: 20px;
            box-shadow: 0 10px 40px var(--shadow-blue);
            margin-bottom: 2rem;
            border: 3px solid var(--bright-yellow);
            transition: all 0.3s ease;
            overflow: hidden;
        }

        .settings-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 60px var(--shadow-yellow);
        }

        .settings-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--light-blue) 100%);
            color: var(--pure-white);
            padding: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
        }

        .settings-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: 
                radial-gradient(circle at 80% 20%, rgba(251, 191, 36, 0.2) 0%, transparent 50%);
            pointer-events: none;
        }

        .settings-header h4 {
            margin: 0;
            font-weight: 700;
            font-size: 1.8rem;
            position: relative;
            z-index: 1;
        }

        .settings-header i {
            color: var(--bright-yellow);
            margin-right: 0.5rem;
        }

        .form-control, .form-select {
            background: var(--pure-white);
            border: 2px solid var(--light-gray);
            color: var(--text-dark);
            border-radius: 12px;
            padding: 1rem 1.2rem;
            transition: all 0.3s ease;
            font-weight: 500;
        }

        .form-control:focus, .form-select:focus {
            background: var(--pure-white);
            border-color: var(--bright-yellow);
            box-shadow: 0 0 0 0.25rem rgba(251, 191, 36, 0.25);
            color: var(--text-dark);
            transform: translateY(-2px);
        }

        .form-label {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 0.75rem;
            font-size: 1rem;
        }

        .form-check-label {
            color: var(--text-dark);
            font-weight: 500;
        }

        .form-switch .form-check-input {
            background-color: var(--light-gray);
            border-color: var(--light-gray);
            width: 3.5em;
            height: 1.75em;
            margin-right: 1rem;
            transition: all 0.3s ease;
        }

        .form-switch .form-check-input:checked {
            background-color: var(--bright-yellow);
            border-color: var(--golden-yellow);
            box-shadow: 0 0 0 0.25rem rgba(251, 191, 36, 0.25);
        }

        .form-switch .form-check-input:focus {
            box-shadow: 0 0 0 0.25rem rgba(251, 191, 36, 0.25);
        }

        .btn-save {
            background: linear-gradient(135deg, var(--bright-yellow) 0%, var(--golden-yellow) 100%);
            color: var(--pure-white);
            padding: 1rem 2.5rem;
            border-radius: 12px;
            border: none;
            transition: all 0.3s ease;
            font-weight: 600;
            font-size: 1.1rem;
            box-shadow: 0 4px 15px var(--shadow-yellow);
            position: relative;
            z-index: 1;
        }

        .btn-save:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px var(--shadow-yellow);
            background: linear-gradient(135deg, var(--golden-yellow) 0%, #d97706 100%);
            color: var(--pure-white);
        }

        .btn-save:active {
            transform: translateY(-1px);
        }

        .setting-group {
            margin-bottom: 3rem;
            padding-bottom: 2.5rem;
            border-bottom: 2px solid var(--light-yellow);
            position: relative;
        }

        .setting-group::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 60px;
            height: 2px;
            background: var(--bright-yellow);
        }

        .setting-group h5 {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 1.4rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
        }

        .setting-group h5 i {
            color: var(--bright-yellow);
            margin-right: 0.75rem;
            font-size: 1.2rem;
        }

        .settings-section {
            padding: 3rem;
        }

        .setting-group:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .setting-group:last-child::after {
            display: none;
        }

        .alert {
            border-radius: 12px;
            border: none;
            padding: 1rem 1.5rem;
            font-weight: 500;
        }

        .alert-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: var(--pure-white);
        }

        .alert-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: var(--pure-white);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important;
            border: none !important;
        }

        .btn-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%) !important;
            border: none !important;
        }

        @media (max-width: 768px) {
            .back-button {
                position: static;
                margin-bottom: 1rem;
                width: 100%;
                justify-content: center;
            }

            .main-content {
                margin-top: 0;
                padding: 1rem;
            }

            .settings-header {
                flex-direction: column;
                text-align: center;
                gap: 1.5rem;
                padding: 1.5rem;
            }

            .settings-header h4 {
                font-size: 1.5rem;
            }

            .btn-save {
                width: 100%;
                padding: 1.2rem;
            }

            .settings-section {
                padding: 2rem 1.5rem;
            }

            .setting-group h5 {
                font-size: 1.2rem;
            }
        }

        @media (max-width: 576px) {
            .form-switch .form-check-input {
                width: 3em;
                height: 1.5em;
            }

            .settings-section {
                padding: 1.5rem 1rem;
            }
        }

        /* Loading animation */
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .fa-spin {
            animation: spin 1s linear infinite;
        }

        /* Smooth transitions for form elements */
        .form-control, .form-select, .form-check-input {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        /* Enhanced focus states */
        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: var(--bright-yellow);
            box-shadow: 0 0 0 0.25rem rgba(251, 191, 36, 0.25), 0 4px 12px rgba(251, 191, 36, 0.15);
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
    </a>

    <div class="main-content">
        <div class="settings-card">
            <div class="settings-header">
                <h4 class="mb-0"><i class="fas fa-cogs"></i>System Settings</h4>
                <button class="btn btn-save" id="saveSettings">
                    <i class="fas fa-save me-2"></i> Save Changes
                </button>
            </div>
            
            <div class="settings-section">
                <form id="settingsForm">
                    <div class="setting-group">
                        <h5 class="mb-4"><i class="fas fa-globe"></i>General Settings</h5>
                        <div class="row g-4">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">System Name</label>
                                    <input type="text" class="form-control" name="systemName" value="<?php echo htmlspecialchars($settings['systemName']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Institution Name</label>
                                    <input type="text" class="form-control" name="institutionName" value="<?php echo htmlspecialchars($settings['institutionName']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">System Email</label>
                                    <input type="email" class="form-control" name="systemEmail" value="<?php echo htmlspecialchars($settings['systemEmail']); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Time Zone</label>
                                    <select class="form-select" name="timezone">
                                        <option value="UTC" <?php echo $settings['timezone'] === 'UTC' ? 'selected' : ''; ?>>UTC</option>
                                        <option value="Asia/Manila" <?php echo $settings['timezone'] === 'Asia/Manila' ? 'selected' : ''; ?>>Asia/Manila</option>
                                        <option value="America/New_York" <?php echo $settings['timezone'] === 'America/New_York' ? 'selected' : ''; ?>>America/New_York</option>
                                        <option value="Europe/London" <?php echo $settings['timezone'] === 'Europe/London' ? 'selected' : ''; ?>>Europe/London</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="setting-group">
                        <h5 class="mb-4"><i class="fas fa-bell"></i>Notification Preferences</h5>
                        <div class="row g-4">
                            <div class="col-md-6">
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" name="emailNotif" <?php echo $settings['emailNotif'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label">Email Notifications</label>
                                </div>
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" name="defenseReminder" <?php echo $settings['defenseReminder'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label">Defense Reminders</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" name="docUpdates" <?php echo $settings['docUpdates'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label">Document Updates</label>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Reminder Lead Time (days)</label>
                                    <input type="number" class="form-control" name="reminderDays" value="<?php echo (int)$settings['reminderDays']; ?>" min="1" required>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="setting-group">
                        <h5 class="mb-4"><i class="fas fa-database"></i>Backup Configuration</h5>
                        <div class="row g-4">
                            <div class="col-md-6">
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" name="autoBackup" <?php echo $settings['autoBackup'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label">Automatic Backups</label>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Backup Frequency</label>
                                    <select class="form-select" name="backupFreq">
                                        <option value="daily" <?php echo $settings['backupFreq'] === 'daily' ? 'selected' : ''; ?>>Daily</option>
                                        <option value="weekly" <?php echo $settings['backupFreq'] === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                                        <option value="monthly" <?php echo $settings['backupFreq'] === 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Retention Period (days)</label>
                                    <input type="number" class="form-control" name="retentionDays" value="<?php echo (int)$settings['retentionDays']; ?>" min="1" required>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const saveButton = document.getElementById('saveSettings');
            const settingsForm = document.getElementById('settingsForm');
            const mainContent = document.querySelector('.main-content');

            // Function to display a temporary alert message
            function showAlert(message, type) {
                const alertDiv = document.createElement('div');
                alertDiv.className = `alert alert-${type} alert-dismissible fade show mt-3`;
                alertDiv.setAttribute('role', 'alert');
                alertDiv.innerHTML = `
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                `;
                mainContent.prepend(alertDiv);
                setTimeout(() => {
                    bootstrap.Alert.getInstance(alertDiv)?.close();
                }, 5000);
            }

            saveButton.addEventListener('click', function() {
                const formData = new FormData(settingsForm);
                
                // Convert checkbox values to boolean (true/false) for PHP
                formData.set('emailNotif', settingsForm.elements.emailNotif.checked ? '1' : '0');
                formData.set('defenseReminder', settingsForm.elements.defenseReminder.checked ? '1' : '0');
                formData.set('docUpdates', settingsForm.elements.docUpdates.checked ? '1' : '0');
                formData.set('autoBackup', settingsForm.elements.autoBackup.checked ? '1' : '0');

                // Show loading state
                saveButton.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Saving...';
                saveButton.disabled = true;

                fetch('process_settings.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        showAlert('Settings saved successfully!', 'success');
                        saveButton.innerHTML = '<i class="fas fa-check me-2"></i>Saved!';
                        saveButton.classList.add('btn-success');
                    } else {
                        showAlert('Error saving settings: ' + (data.message || 'Unknown error'), 'danger');
                        saveButton.innerHTML = '<i class="fas fa-times me-2"></i>Failed!';
                        saveButton.classList.add('btn-danger');
                    }
                })
                .catch(error => {
                    console.error('Fetch error:', error);
                    showAlert('An error occurred: ' + error.message, 'danger');
                    saveButton.innerHTML = '<i class="fas fa-times me-2"></i>Failed!';
                    saveButton.classList.add('btn-danger');
                })
                .finally(() => {
                    // Reset button after a short delay
                    setTimeout(() => {
                        saveButton.innerHTML = '<i class="fas fa-save me-2"></i>Save Changes';
                        saveButton.classList.remove('btn-success', 'btn-danger');
                        saveButton.disabled = false;
                    }, 2000);
                });
            });
        });
    </script>
</body>
</html>