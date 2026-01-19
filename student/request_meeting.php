<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get student's group_id
$stmt = $conn->prepare("SELECT group_id FROM group_members WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);
$group_id = $result ? $result['group_id'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$group_id) {
        $_SESSION['error'] = "You must be part of a research group to request meetings.";
    } else {
        try {
            $stmt = $conn->prepare("
                INSERT INTO meeting_requests (
                    group_id, purpose, preferred_date, preferred_time, 
                    venue, additional_notes, status
                ) VALUES (?, ?, ?, ?, ?, ?, 'pending')
            ");
            
            $stmt->execute([
                $group_id,
                $_POST['purpose'],
                $_POST['preferred_date'],
                $_POST['preferred_time'],
                $_POST['venue'],
                $_POST['additional_notes']
            ]);
            
            $_SESSION['success'] = "Meeting request submitted successfully!";
            header("Location: schedule.php");
            exit;
        } catch (PDOException $e) {
            $_SESSION['error'] = "Error submitting meeting request. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Meeting - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/student-style.css">
    <style>
        :root {
            --primary-color: #1c1c1c;
            --secondary-color: #c8a45c;
            --accent-color: #8b7355;
            --dark-gold: #b8860b;
            --light-gold: #daa520;
            --bg-gradient: linear-gradient(135deg, #1c1c1c 0%, #2d2d2d 100%);
            --card-bg: rgba(28, 28, 28, 0.95);
        }
    
        body {
            background: #f8f9fa;
            font-family: 'Montserrat', sans-serif;
            min-height: 100vh;
            padding: 20px;
        }
    
        .glass-card {
            background: white;
            border-radius: 20px;
            border: 2px solid var(--secondary-color);
            box-shadow: 8px 8px 0 rgba(200, 164, 92, 0.2),
                        16px 16px 0 rgba(0, 0, 0, 0.1);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            padding: 30px;
        }
    
        .glass-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, transparent, rgba(200, 164, 92, 0.05));
            pointer-events: none;
        }
    
        .glass-card:hover {
            transform: translate(-5px, -5px);
            box-shadow: 12px 12px 0 rgba(200, 164, 92, 0.3),
                        20px 20px 0 rgba(0, 0, 0, 0.15);
        }
    
        .card-title {
            color: var(--primary-color);
            font-size: 1.8rem;
            font-weight: 600;
            margin-bottom: 25px;
            position: relative;
            padding-bottom: 15px;
        }
    
        .card-title::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 60px;
            height: 3px;
            background: var(--secondary-color);
            border-radius: 2px;
        }
    
        /* Form Controls */
        .form-label {
            color: var(--primary-color);
            font-weight: 500;
            margin-bottom: 8px;
        }
    
        .form-control {
            border: 2px solid rgba(200, 164, 92, 0.2);
            border-radius: 10px;
            padding: 12px 15px;
            transition: all 0.3s ease;
            background: white;
        }
    
        .form-control:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 0.2rem rgba(200, 164, 92, 0.25);
        }
    
        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }
    
        /* Premium Buttons */
        .btn {
            padding: 12px 25px;
            font-weight: 500;
            letter-spacing: 0.5px;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
    
        .btn-primary {
            background: var(--secondary-color);
            border: none;
            color: white;
            box-shadow: 0 5px 15px rgba(200, 164, 92, 0.2);
        }
    
        .btn-primary:hover {
            background: var(--dark-gold);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(200, 164, 92, 0.3);
        }
    
        .btn-light {
            background: white;
            border: 2px solid var(--secondary-color);
            color: var(--secondary-color);
        }
    
        .btn-light:hover {
            background: rgba(200, 164, 92, 0.1);
            color: var(--dark-gold);
            transform: translateY(-2px);
        }
    
        /* Alert Styling */
        .alert {
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            border: none;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }
    
        .alert-danger {
            background: linear-gradient(to right, #ff6b6b10, #ff6b6b20);
            border-left: 4px solid #ff6b6b;
            color: #dc3545;
        }
    
        .alert-warning {
            background: linear-gradient(to right, #ffd93d10, #ffd93d20);
            border-left: 4px solid #ffd93d;
            color: #856404;
        }
    
        .alert i {
            margin-right: 10px;
            font-size: 1.1rem;
        }
    
        /* Date and Time Inputs */
        input[type="date"],
        input[type="time"] {
            cursor: pointer;
            color: var(--primary-color);
        }
    
        input[type="date"]::-webkit-calendar-picker-indicator,
        input[type="time"]::-webkit-calendar-picker-indicator {
            cursor: pointer;
            opacity: 0.6;
            transition: all 0.3s ease;
        }
    
        input[type="date"]::-webkit-calendar-picker-indicator:hover,
        input[type="time"]::-webkit-calendar-picker-indicator:hover {
            opacity: 1;
        }
    
        /* Responsive Adjustments */
        @media (max-width: 768px) {
            .glass-card {
                padding: 20px;
            }
    
            .btn {
                width: 100%;
                margin: 5px 0;
            }
        }
    </style>
</head>
<body>
    <!-- ... similar structure to other pages ... -->
    
    <!-- Main Content -->
    <div class="container-fluid p-4">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="glass-card">
                    <div class="card-body">
                        <h4 class="card-title">Request Meeting</h4>
                        
                        <?php if (isset($_SESSION['error'])): ?>
                            <div class="alert alert-danger">
                                <?php 
                                    echo $_SESSION['error'];
                                    unset($_SESSION['error']);
                                ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!$group_id): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                You must be part of a research group to request meetings. Please contact your administrator.
                            </div>
                        <?php else: ?>
                            <form method="POST" class="mt-4">
                                <div class="mb-3">
                                    <label class="form-label">Purpose of Meeting</label>
                                    <input type="text" class="form-control" name="purpose" required>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Preferred Date</label>
                                        <input type="date" class="form-control" name="preferred_date" 
                                               min="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Preferred Time</label>
                                        <input type="time" class="form-control" name="preferred_time" required>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Venue</label>
                                    <input type="text" class="form-control" name="venue" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Additional Notes</label>
                                    <textarea class="form-control" name="additional_notes" rows="4"></textarea>
                                </div>
                                
                                <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                    <a href="schedule.php" class="btn btn-light me-md-2">Cancel</a>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-calendar-plus me-2"></i>Submit Request
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>