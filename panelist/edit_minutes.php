<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (!isset($_GET['id'])) {
    header("Location: minutes.php");
    exit;
}

$minutes_id = $_GET['id'];

// Fetch minutes details
$stmt = $conn->prepare("
    SELECT m.*, ds.defense_date, ds.defense_type, rg.group_name, rg.research_title
    FROM minutes m
    INNER JOIN defense_schedules ds ON m.defense_id = ds.id
    INNER JOIN research_groups rg ON ds.group_id = rg.id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    WHERE m.id = ? AND pa.panelist_id = ?
");
$stmt->execute([$minutes_id, $_SESSION['user_id']]);
$minute = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$minute) {
    header("Location: minutes.php");
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $notes = $_POST['notes'];
    $recommendations = $_POST['recommendations'];
    $status = $_POST['status'];
    
    $stmt = $conn->prepare("UPDATE minutes SET notes = ?, recommendations = ?, status = ? WHERE id = ?");
    $stmt->execute([$notes, $recommendations, $status, $minutes_id]);
    
    header("Location: minutes.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Minutes - Research System</title>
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
        }

        .container-fluid {
            padding: 0;
        }

        .header {
            background: var(--gradient-primary);
            padding: 3rem 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-large);
            position: relative;
            overflow: hidden;
        }

        .header::before {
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

        .header h1 {
            color: var(--pure-white);
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0;
            position: relative;
            z-index: 2;
        }

        .breadcrumb {
            background: transparent;
            padding: 0;
            margin: 1rem 0 0 0;
            position: relative;
            z-index: 2;
        }

        .breadcrumb-item a {
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .breadcrumb-item a:hover {
            color: var(--pure-white);
        }

        .breadcrumb-item.active {
            color: var(--accent-yellow);
        }

        .breadcrumb-item + .breadcrumb-item::before {
            color: rgba(255, 255, 255, 0.6);
        }

        main {
            padding: 0 2rem 2rem;
        }

        .form-card {
            background: var(--pure-white);
            border-radius: 20px;
            padding: 3rem;
            box-shadow: var(--shadow-large);
            border: 1px solid var(--border-light);
            position: relative;
            overflow: hidden;
            animation: slideInUp 0.6s ease-out;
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

        .defense-info {
            background: var(--light-blue);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            border-left: 4px solid var(--secondary-blue);
        }

        .defense-info h4 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .defense-info p {
            color: var(--text-light);
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }

        .badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.85rem;
        }

        .badge.bg-primary {
            background: var(--gradient-primary) !important;
            color: var(--pure-white);
        }

        .badge.bg-secondary {
            background: var(--gradient-secondary) !important;
            color: var(--text-dark);
        }

        .form-label {
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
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
            min-height: 150px;
        }

        .btn {
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 1rem;
            transition: all 0.3s ease;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: var(--gradient-secondary);
            color: var(--text-dark);
            box-shadow: var(--shadow-soft);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: var(--text-dark);
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        .btn-outline-secondary {
            background: transparent;
            color: var(--text-light);
            border: 2px solid var(--border-light);
        }

        .btn-outline-secondary:hover {
            background: var(--text-light);
            color: var(--pure-white);
            border-color: var(--text-light);
        }

        .text-muted {
            color: var(--text-light) !important;
        }

        .mb-3 {
            margin-bottom: 1.5rem !important;
        }

        .mb-4 {
            margin-bottom: 2rem !important;
        }

        .d-flex {
            display: flex;
        }

        .gap-2 {
            gap: 0.5rem;
        }

        /* Form animations */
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

        /* Custom select styling */
        .form-select {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23343a40' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m1 6 7 7 7-7'/%3e%3c/svg%3e");
        }

        .form-select:focus {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%233b82f6' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m1 6 7 7 7-7'/%3e%3c/svg%3e");
        }

        /* Responsive design */
        @media (max-width: 768px) {
            .header {
                padding: 2rem 1rem;
            }

            .header h1 {
                font-size: 2rem;
            }

            main {
                padding: 0 1rem 2rem;
            }

            .form-card {
                padding: 2rem 1.5rem;
            }

            .defense-info {
                padding: 1.5rem;
            }

            .d-flex {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                justify-content: center;
                margin-bottom: 0.5rem;
            }
        }

        /* Enhanced status indicators */
        .status-draft {
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            color: var(--text-dark);
        }

        .status-final {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: var(--pure-white);
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <div class="header">
                    <h1><i class="fas fa-edit me-3"></i>Edit Defense Minutes</h1>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb">
                            <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                            <li class="breadcrumb-item"><a href="minutes.php">Minutes</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Edit</li>
                        </ol>
                    </nav>
                </div>

                <div class="form-card">
                    <div class="defense-info">
                        <h4><i class="fas fa-users me-2"></i><?php echo htmlspecialchars($minute['group_name']); ?></h4>
                        <p><i class="fas fa-book me-2"></i><?php echo htmlspecialchars($minute['research_title']); ?></p>
                        <div class="d-flex gap-2">
                            <span class="badge bg-primary">
                                <i class="fas fa-shield-alt me-1"></i><?php echo htmlspecialchars($minute['defense_type']); ?>
                            </span>
                            <span class="badge bg-secondary">
                                <i class="fas fa-calendar me-1"></i><?php echo date('F j, Y', strtotime($minute['defense_date'])); ?>
                            </span>
                        </div>
                    </div>

                    <form method="POST">
                        <div class="mb-3">
                            <label for="notes" class="form-label">
                                <i class="fas fa-sticky-note"></i>Notes
                            </label>
                            <textarea class="form-control" id="notes" name="notes" rows="6" required placeholder="Enter detailed notes about the defense proceedings..."><?php echo htmlspecialchars($minute['notes']); ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label for="recommendations" class="form-label">
                                <i class="fas fa-lightbulb"></i>Recommendations
                            </label>
                            <textarea class="form-control" id="recommendations" name="recommendations" rows="6" required placeholder="Enter each recommendation on a new line..."><?php echo htmlspecialchars($minute['recommendations']); ?></textarea>
                            <small class="text-muted"><i class="fas fa-info-circle me-1"></i>Enter each recommendation on a new line</small>
                        </div>

                        <div class="mb-4">
                            <label for="status" class="form-label">
                                <i class="fas fa-flag"></i>Status
                            </label>
                            <select class="form-select" id="status" name="status" required>
                                <option value="draft" <?php echo $minute['status'] === 'draft' ? 'selected' : ''; ?>>Draft</option>
                                <option value="final" <?php echo $minute['status'] === 'final' ? 'selected' : ''; ?>>Final</option>
                            </select>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i>Save Changes
                            </button>
                            <a href="minutes.php" class="btn btn-outline-secondary">
                                <i class="fas fa-times"></i>Cancel
                            </a>
                        </div>
                    </form>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>