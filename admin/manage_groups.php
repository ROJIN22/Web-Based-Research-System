<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Groups - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <i class="fas fa-university"></i>
            <span>Research Admin</span>
        </div>
        <nav class="mt-4">
            <a href="dashboard.php" class="nav-link">
                <i class="fas fa-home"></i> Dashboard
            </a>
            <a href="manage_groups.php" class="nav-link active">
                <i class="fas fa-users"></i> Research Groups
            </a>
            <a href="manage_users.php" class="nav-link">
                <i class="fas fa-user-cog"></i> Manage Users
            </a>
            <a href="view_documents.php" class="nav-link">
                <i class="fas fa-file-alt"></i> View Documents
            </a>
            <a href="publish_pdf.php" class="nav-link">
                <i class="fas fa-file-pdf"></i> Publish PDFs
            </a>
            <a href="forms.php" class="nav-link">
                <i class="fas fa-file-signature"></i> Forms
            </a>
            <a href="ranking.php" class="nav-link">
                <i class="fas fa-chart-bar"></i> Ranking
            </a>
        </nav>
    </div>

    <div class="main-content">
        <div class="top-bar d-flex justify-content-between align-items-center">
            <h4 class="mb-0">Group Management</h4>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addGroupModal">
                <i class="fas fa-plus"></i> Add New Group
            </button>
        </div>

        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Group ID</th>
                                    <th>Group Name</th>
                                    <th>Members</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- Data will be populated dynamically -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        // Add refresh functionality
        function refreshUserStatus() {
            // Update user activity
            $.post('update_activity.php');
            
            // Reload the page every 30 seconds
            setTimeout(function() {
                location.reload();
            }, 30000);
        }

        // Start the refresh cycle
        $(document).ready(function() {
            refreshUserStatus();
        });
    </script>
</body>
</html>