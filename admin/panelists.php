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

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_panelist'])) {
        $name = $_POST['name'];
        $position = $_POST['position'];
        $contact = $_POST['contact'];
        $password_raw = $_POST['password'];

        try {
            $username = strtolower(str_replace(' ', '.', $name)); // Create username from name
            $password = password_hash($password_raw, PASSWORD_DEFAULT); // Hash the provided password
            $stmt = $conn->prepare("INSERT INTO users (full_name, position, contact, role, username, password) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $position, $contact, 'panelist', $username, $password]);
            $success_message = "Panelist added successfully! Username: " . $username;
        } catch (PDOException $e) {
            $error_message = "Error adding panelist. Please try again." . $e->getMessage();
        }
    }
}

// Get all panelists with a COUNT query first
try {
    // Get total count of panelists
    $count_stmt = $conn->prepare("SELECT COUNT(*) as count FROM users WHERE role = 'panelist'");
    $count_stmt->execute();
    $count_result = $count_stmt->fetch(PDO::FETCH_ASSOC);
    $total_panelists = $count_result['count'];
    
    // Get all panelists for the list
    $stmt = $conn->prepare("SELECT * FROM users WHERE role = 'panelist' ORDER BY full_name");
    $stmt->execute();
    $panelists = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message = "Error fetching panelists.";
    $panelists = [];
    $total_panelists = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Panelists - Research Repository System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --dark-yellow: #f59e0b;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --border-color: #e5e7eb;
        }

        body {
            background: var(--light-gray);
            min-height: 100vh;
            padding: 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text-dark);
        }

        .main-content {
            max-width: 1400px;
            margin: 60px auto 0;
            padding: 20px;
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

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            background: var(--pure-white);
            margin-bottom: 30px;
            border: 2px solid var(--border-color);
            overflow: hidden;
        }

        .card-title {
            color: var(--primary-blue);
            font-weight: 700;
            border-bottom: 3px solid var(--accent-yellow);
            padding-bottom: 15px;
            margin-bottom: 25px;
            font-size: 1.5rem;
        }

        .btn-primary {
            background: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            padding: 12px 28px;
            border-radius: 8px;
            transition: all 0.3s ease;
            color: var(--pure-white);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-primary:hover {
            background: var(--secondary-blue);
            border-color: var(--secondary-blue);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.3);
            color: var(--accent-yellow);
        }

        .table {
            border-radius: 8px;
            overflow: hidden;
            border: 2px solid var(--border-color);
            background: var(--pure-white);
        }

        .table thead th {
            background: var(--primary-blue);
            color: var(--pure-white);
            border: none;
            padding: 18px 15px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.9rem;
        }

        .table tbody tr {
            transition: all 0.3s ease;
            border-bottom: 1px solid var(--border-color);
        }

        .table tbody tr:hover {
            background-color: var(--light-blue);
            transform: scale(1.01);
        }

        .table tbody td {
            padding: 15px;
            vertical-align: middle;
            color: var(--text-dark);
            font-weight: 500;
        }

        .btn-warning {
            background: var(--accent-yellow);
            border: 2px solid var(--accent-yellow);
            color: var(--text-dark);
            font-weight: 600;
            padding: 8px 12px;
            border-radius: 6px;
            transition: all 0.3s ease;
        }

        .btn-warning:hover {
            background: var(--dark-yellow);
            border-color: var(--dark-yellow);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(251, 191, 36, 0.3);
        }

        .btn-danger {
            background: #ef4444;
            border: 2px solid #ef4444;
            color: var(--pure-white);
            font-weight: 600;
            padding: 8px 12px;
            border-radius: 6px;
            transition: all 0.3s ease;
        }

        .btn-danger:hover {
            background: #dc2626;
            border-color: #dc2626;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(239, 68, 68, 0.3);
        }

        .form-control {
            border: 2px solid var(--border-color);
            border-radius: 8px;
            padding: 12px 16px;
            color: var(--text-dark);
            background: var(--pure-white);
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(30, 64, 175, 0.15);
            background: var(--pure-white);
            color: var(--text-dark);
        }

        .alert-success {
            background: var(--light-blue);
            border: 2px solid var(--secondary-blue);
            border-left: 5px solid var(--primary-blue);
            color: var(--primary-blue);
            border-radius: 8px;
            padding: 15px 20px;
            font-weight: 500;
        }

        .alert-danger {
            background: #fef2f2;
            border: 2px solid #fecaca;
            border-left: 5px solid #ef4444;
            color: #dc2626;
            border-radius: 8px;
            padding: 15px 20px;
            font-weight: 500;
        }

        .form-label {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.9rem;
        }

        .modal-content {
            background: var(--pure-white);
            border-radius: 12px;
            border: 2px solid var(--border-color);
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
        }

        .modal-header {
            background: var(--primary-blue);
            color: var(--pure-white);
            border-radius: 10px 10px 0 0;
            border-bottom: 3px solid var(--accent-yellow);
            padding: 20px;
        }

        .modal-title {
            color: var(--pure-white);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-close {
            filter: brightness(0) invert(1);
            opacity: 0.8;
        }

        .btn-close:hover {
            opacity: 1;
            transform: scale(1.1);
        }

        .btn-secondary {
            background: var(--light-gray);
            border: 2px solid var(--border-color);
            color: var(--text-dark);
            font-weight: 600;
            padding: 10px 20px;
            border-radius: 6px;
            transition: all 0.3s ease;
        }

        .btn-secondary:hover {
            background: var(--border-color);
            border-color: var(--text-light);
            color: var(--text-dark);
            transform: translateY(-2px);
        }

        .modal-body {
            padding: 25px;
        }

        .modal-footer {
            padding: 20px 25px;
            border-top: 2px solid var(--border-color);
        }

        .card-body {
            padding: 30px;
        }

        .d-flex.gap-2 {
            gap: 8px !important;
        }

        .table-responsive {
            border-radius: 8px;
            overflow: hidden;
        }

        /* Premium hover effects */
        .btn:hover {
            transform: translateY(-2px);
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
        }

        /* Yellow accent highlights */
        .fas {
            color: inherit;
        }

        .btn-warning .fas {
            color: var(--text-dark);
        }

        .btn-warning:hover .fas {
            color: var(--pure-white);
        }

        /* Mobile Responsive Design */
        @media (max-width: 768px) {
            body {
                padding: 10px;
            }
            
            .back-button {
                position: relative;
                top: 0;
                left: 0;
                margin-bottom: 20px;
                width: 100%;
                justify-content: center;
                font-size: 1rem;
                padding: 15px;
            }
            
            .main-content {
                margin: 0;
                padding: 10px;
            }
            
            .card-body {
                padding: 20px 15px;
            }
            
            .card-title {
                font-size: 1.3rem;
                text-align: center;
            }
            
            .table {
                font-size: 0.85rem;
            }
            
            .table thead th,
            .table tbody td {
                padding: 10px 8px;
            }
            
            .btn-sm {
                padding: 10px 12px;
                font-size: 0.8rem;
            }
            
            .modal-dialog {
                margin: 10px;
                max-width: calc(100% - 20px);
            }
            
            .modal-content {
                border-radius: 8px;
            }
            
            .modal-header {
                padding: 15px;
                border-radius: 6px 6px 0 0;
            }
            
            .modal-title {
                font-size: 1.1rem;
            }
            
            .modal-body {
                padding: 20px 15px;
            }
            
            .modal-footer {
                padding: 15px;
                flex-direction: column;
                gap: 10px;
            }
            
            .modal-footer .btn {
                width: 100%;
                margin: 0;
                padding: 12px;
                font-size: 1rem;
            }
            
            /* Enhanced Form Controls for Mobile */
            .form-control {
                padding: 15px 12px;
                font-size: 1rem;
                border-radius: 6px;
                margin-bottom: 15px;
            }
            
            .form-label {
                font-size: 0.9rem;
                margin-bottom: 8px;
            }
            
            /* Alert Messages Mobile Optimization */
            .alert {
                padding: 12px 15px;
                margin-bottom: 15px;
                border-radius: 6px;
                font-size: 0.9rem;
            }
        }

        /* Tablet Responsive Design */
        @media (max-width: 992px) and (min-width: 769px) {
            .back-button {
                position: relative;
                top: 0;
                left: 0;
                margin-bottom: 20px;
            }
            
            .main-content {
                margin: 20px auto 0;
                padding: 15px;
            }
            
            .table {
                font-size: 0.9rem;
            }
            
            .card-body {
                padding: 25px;
            }
        }

        /* Small Mobile Devices */
        @media (max-width: 576px) {
            /* Ultra-compact design for very small screens */
            .card-title {
                font-size: 1.2rem;
            }
            
            .table {
                font-size: 0.8rem;
            }
            
            .table thead th,
            .table tbody td {
                padding: 8px 5px;
            }
            
            /* Stack table content vertically on very small screens */
            .table thead {
                display: none;
            }
            
            .table tbody tr {
                display: block;
                border: 1px solid var(--border-color);
                border-radius: 8px;
                margin-bottom: 15px;
                padding: 15px;
                background: var(--pure-white);
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            }
            
            .table tbody td {
                display: block;
                text-align: left;
                padding: 8px 0;
                border: none;
                border-bottom: 1px solid var(--border-color);
            }
            
            .table tbody td:last-child {
                border-bottom: none;
                text-align: center;
                padding-top: 15px;
            }
            
            .table tbody td:before {
                content: attr(data-label) ": ";
                font-weight: 600;
                color: var(--primary-blue);
                text-transform: uppercase;
                font-size: 0.8rem;
                letter-spacing: 0.5px;
            }
            
            .table tbody td:last-child:before {
                content: "Actions: ";
            }
            
            /* Enhanced button layout for mobile cards */
            .d-flex.gap-2 {
                justify-content: center;
                gap: 10px !important;
            }
            
            .btn-sm {
                padding: 12px 15px;
                min-width: 50px;
                min-height: 50px;
            }
        }

        /* Landscape Mobile Orientation */
        @media (max-width: 768px) and (orientation: landscape) {
            .back-button {
                position: fixed;
                top: 10px;
                left: 10px;
                z-index: 1050;
                padding: 10px 15px;
                font-size: 0.9rem;
                width: auto;
            }
            
            .main-content {
                margin-top: 60px;
                padding: 10px;
            }
            
            .modal-dialog {
                margin: 5px;
                max-height: calc(100vh - 10px);
                overflow-y: auto;
            }
        }

        /* Touch-Friendly Enhancements */
        @media (hover: none) and (pointer: coarse) {
            /* Ensure all interactive elements are touch-friendly */
            .btn, .form-control, .table tbody tr {
                min-height: 44px;
            }
            
            .btn:active {
                transform: scale(0.98);
            }
            
            .table tbody tr:active {
                background-color: var(--light-blue);
                transform: scale(0.99);
            }
            
            /* Remove hover effects on touch devices */
            .btn:hover,
            .card:hover,
            .table tbody tr:hover {
                transform: none;
            }
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
    </a>

    <div class="main-content">
        <div class="container-fluid">
            <?php if (isset($success_message)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo $success_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo $error_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body">
                            <h4 class="card-title mb-4">Panelists List (<?php echo $total_panelists; ?> total)</h4>
                            
                           
                            
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Position</th>
                                            <th>Contact</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($panelists)): ?>
                                            <tr>
                                                <td colspan="4" class="text-center text-muted py-4">
                                                    <i class="fas fa-users fa-3x mb-3 d-block"></i>
                                                    No panelists found. Add your first panelist to get started.
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($panelists as $panelist): ?>
                                                <tr>
                                                    <td data-label="Name"><?php 
                                                        $name = trim(($panelist['first_name'] ?? '') . ' ' . ($panelist['last_name'] ?? ''));
                                                        if (empty($name)) {
                                                            $name = $panelist['full_name'] ?? '';
                                                        }
                                                        echo htmlspecialchars($name); 
                                                    ?></td>
                                                    <td data-label="Position"><?php echo htmlspecialchars($panelist['position'] ?? ''); ?></td>
                                                    <td data-label="Contact"><?php echo htmlspecialchars($panelist['contact'] ?? ''); ?></td>
                                                    <td data-label="Actions">
                                                        <div class="d-flex gap-2">
                                                            <button class="btn btn-sm btn-warning edit-btn" 
                                                                    data-bs-toggle="modal" 
                                                                    data-bs-target="#editModal"
                                                                    data-id="<?php echo $panelist['id']; ?>"
                                                                    data-first-name="<?php echo htmlspecialchars($panelist['first_name'] ?? ''); ?>"
                                                                    data-last-name="<?php echo htmlspecialchars($panelist['last_name'] ?? ''); ?>"
                                                                    data-full-name="<?php echo htmlspecialchars($panelist['full_name'] ?? ''); ?>"
                                                                    data-position="<?php echo htmlspecialchars($panelist['position'] ?? ''); ?>"
                                                                    data-contact="<?php echo htmlspecialchars($panelist['contact'] ?? ''); ?>">
                                                                <i class="fas fa-edit"></i>
                                                            </button>
                                                            <button class="btn btn-sm btn-danger delete-btn" 
                                                                    data-bs-toggle="modal" 
                                                                    data-bs-target="#deleteModal"
                                                                    data-id="<?php echo $panelist['id']; ?>"
                                                                    data-name="<?php 
                                                                        $name = trim(($panelist['first_name'] ?? '') . ' ' . ($panelist['last_name'] ?? ''));
                                                                        if (empty($name)) {
                                                                            $name = $panelist['full_name'] ?? '';
                                                                        }
                                                                        echo htmlspecialchars($name); 
                                                                    ?>">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Panelist Modal -->
    <div class="modal fade" id="addModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New Panelist</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="first_name" class="form-label">First Name</label>
                            <input type="text" class="form-control" id="first_name" name="first_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="last_name" class="form-label">Last Name</label>
                            <input type="text" class="form-control" id="last_name" name="last_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="position" class="form-label">Position</label>
                            <input type="text" class="form-control" id="position" name="position" required>
                        </div>
                        <div class="mb-3">
                            <label for="contact" class="form-label">Contact</label>
                            <input type="text" class="form-control" id="contact" name="contact" required>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control" id="password" name="password" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_panelist" class="btn btn-primary">Add Panelist</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Panelist Modal -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Panelist</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="update_panelist.php" method="POST">
                    <div class="modal-body">
                        <input type="hidden" id="edit_id" name="id">
                        <div class="mb-3">
                            <label for="edit_first_name" class="form-label">First Name</label>
                            <input type="text" class="form-control" id="edit_first_name" name="first_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_last_name" class="form-label">Last Name</label>
                            <input type="text" class="form-control" id="edit_last_name" name="last_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_position" class="form-label">Position</label>
                            <input type="text" class="form-control" id="edit_position" name="position" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_contact" class="form-label">Contact</label>
                            <input type="text" class="form-control" id="edit_contact" name="contact" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Panelist</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Panelist Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Delete Panelist</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete <strong id="delete_name"></strong>?</p>
                    <p class="text-danger"><small>This action cannot be undone.</small></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <form action="delete_panelist.php" method="POST" style="display: inline;">
                        <input type="hidden" id="delete_id" name="id">
                        <button type="submit" class="btn btn-danger">Delete</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enhanced Mobile JavaScript for Panelists Page
        document.addEventListener('DOMContentLoaded', function() {
            // Add data labels for mobile table view
            const tableRows = document.querySelectorAll('.table tbody tr');
            const headers = ['Name', 'Position', 'Contact', 'Actions'];
            
            tableRows.forEach(row => {
                const cells = row.querySelectorAll('td');
                cells.forEach((cell, index) => {
                    if (headers[index] && !cell.hasAttribute('data-label')) {
                        cell.setAttribute('data-label', headers[index]);
                    }
                });
            });
            
            // Enhanced modal handling for mobile
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                modal.addEventListener('shown.bs.modal', function() {
                    // Focus first input on mobile
                    const firstInput = modal.querySelector('input[type="text"]');
                    if (firstInput && window.innerWidth <= 768) {
                        setTimeout(() => firstInput.focus(), 300);
                    }
                });
            });
            
            // Touch feedback for buttons
            const buttons = document.querySelectorAll('.btn');
            buttons.forEach(button => {
                button.addEventListener('touchstart', function() {
                    this.style.opacity = '0.8';
                });
                
                button.addEventListener('touchend', function() {
                    this.style.opacity = '1';
                });
            });
            
            // Prevent zoom on input focus (iOS)
            const inputs = document.querySelectorAll('input, textarea, select');
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    if (window.innerWidth <= 768) {
                        const viewport = document.querySelector('meta[name="viewport"]');
                        viewport.setAttribute('content', 'width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no');
                    }
                });
                
                input.addEventListener('blur', function() {
                    if (window.innerWidth <= 768) {
                        const viewport = document.querySelector('meta[name="viewport"]');
                        viewport.setAttribute('content', 'width=device-width, initial-scale=1.0');
                    }
                });
            });

            // Edit button functionality
            document.querySelectorAll('.edit-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const id = this.getAttribute('data-id');
                    const firstName = this.getAttribute('data-first-name');
                    const lastName = this.getAttribute('data-last-name');
                    const position = this.getAttribute('data-position');
                    const contact = this.getAttribute('data-contact');
                    
                    document.getElementById('edit_id').value = id;
                    document.getElementById('edit_first_name').value = firstName;
                    document.getElementById('edit_last_name').value = lastName;
                    document.getElementById('edit_position').value = position;
                    document.getElementById('edit_contact').value = contact;
                });
            });

            // Delete button functionality
            document.querySelectorAll('.delete-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const id = this.getAttribute('data-id');
                    const name = this.getAttribute('data-name');
                    
                    document.getElementById('delete_id').value = id;
                    document.getElementById('delete_name').textContent = name;
                });
            });

            // Handle add panelist form
            const addForm = document.querySelector('#addModal form');
            if (addForm) {
                addForm.addEventListener('submit', function(e) {
                    const firstName = document.getElementById('first_name').value.trim();
                    const lastName = document.getElementById('last_name').value.trim();
                    
                    // Create the full name for the backend
                    const fullName = firstName + ' ' + lastName;
                    
                    // Create a hidden input for the full name
                    let nameInput = document.getElementById('full_name_hidden');
                    if (!nameInput) {
                        nameInput = document.createElement('input');
                        nameInput.type = 'hidden';
                        nameInput.id = 'full_name_hidden';
                        nameInput.name = 'name';
                        addForm.appendChild(nameInput);
                    }
                    nameInput.value = fullName;
                });
            }
        });
    </script>
</body>
</html>