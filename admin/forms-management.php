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

// Fetch forms based on category
function getForms($category) {
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM forms WHERE category = ? ORDER BY created_at DESC");
    $stmt->execute([$category]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$proposalForms = getForms('proposal');
$defenseForms = getForms('defense');
$evaluationForms = getForms('evaluation');
$redefenseForms = getForms('redefense'); // Added re-defense forms
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forms Management - Admin Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Poppins:wght@400;600&display=swap');

        /* Root color variables - Updated to Blue, White, Yellow theme */
        :root {
            --primary-blue: #1e3a8a; /* Deep Blue */
            --secondary-blue: #3b82f6; /* Medium Blue */
            --light-blue: #dbeafe; /* Light Blue */
            --yellow-accent: #fbbf24; /* Bright Yellow */
            --golden-yellow: #f59e0b; /* Golden Yellow */
            --text-dark: #1f2937; /* Dark text */
            --text-light: #ffffff; /* White text */
            --white-bg: #ffffff; /* Pure White */
            --light-bg: #f8fafc; /* Very Light Blue-Gray */
            --border-color: #e5e7eb; /* Light border */
            --blue-gradient: linear-gradient(135deg, #1e3a8a, #3b82f6); /* Blue gradient */
            --yellow-gradient: linear-gradient(135deg, #fbbf24, #f59e0b); /* Yellow gradient */
            --shadow-color: rgba(30, 58, 138, 0.15); /* Blue shadow */
        }
        
        body {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            font-family: 'Poppins', sans-serif;
            color: var(--text-dark);
            animation: fadeIn 1s ease-in-out;
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: #0056b3;
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: #ffffff;
            border-radius: 8px;
            border: none;
            box-shadow: 0 15px 15px rgba(10, 45, 163, 0.3);
            z-index: 9999;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 20px 20px rgba(30, 64, 175, 0.25);
            color: #ffffff;
            background: #0056b3;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .main-content {
            padding: 2rem;
            margin-top: 80px; /* Add this line to prevent overlap with fixed back button */
        }

        .top-bar {
            background: var(--blue-gradient);
            color: var(--text-light);
            border-radius: 15px;
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 10px 30px var(--shadow-color);
            border: 2px solid var(--yellow-accent);
            animation: slideDown 0.7s ease-out;
        }
        
        @keyframes slideDown {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .top-bar h4 {
            font-family: 'Playfair Display', serif;
            font-weight: 700;
            color: var(--yellow-accent);
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }

        .card {
            background-color: var(--white-bg);
            border: 2px solid var(--light-blue);
            border-radius: 15px;
            box-shadow: 0 8px 30px var(--shadow-color);
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px var(--shadow-color);
        }

        .card-header {
            background: var(--light-bg);
            border-bottom: 2px solid var(--yellow-accent);
        }

        .nav-tabs {
            border-bottom: 3px solid var(--yellow-accent);
        }

        .nav-tabs .nav-link {
            color: var(--text-dark);
            border: none;
            border-bottom: 3px solid transparent;
            padding: 1rem 1.5rem;
            font-weight: 600;
            transition: all 0.3s ease;
            position: relative;
            background: var(--white-bg);
            margin-right: 5px;
            border-radius: 10px 10px 0 0;
        }
        
        .nav-tabs .nav-link:before {
            content: '';
            position: absolute;
            bottom: -3px;
            left: 50%;
            width: 0;
            height: 3px;
            background: var(--yellow-gradient);
            transition: all 0.4s ease;
            transform: translateX(-50%);
        }

        .nav-tabs .nav-link.active,
        .nav-tabs .nav-link:hover {
            color: var(--text-light);
            background: var(--blue-gradient);
            border-bottom-color: var(--yellow-accent);
        }
        
        .nav-tabs .nav-link.active:before,
        .nav-tabs .nav-link:hover:before {
            width: 80%;
        }

        .table {
            color: var(--text-dark);
        }

        .table-hover > tbody > tr {
            transition: background-color 0.3s ease;
        }

        .table-hover > tbody > tr:hover {
            background-color: var(--light-blue) !important;
        }

        .table thead th {
            background: var(--blue-gradient);
            color: var(--text-light);
            border-bottom: 3px solid var(--yellow-accent);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }

        .btn-yellow {
            background: var(--yellow-gradient);
            color: var(--text-dark);
            border: none;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(251, 191, 36, 0.3);
            text-transform: uppercase;
            border-radius: 8px;
        }

        .btn-yellow:hover {
            color: var(--text-dark);
            transform: translateY(-3px);
            box-shadow: 0 7px 25px rgba(251, 191, 36, 0.5);
            background: var(--golden-yellow);
        }
        
        .btn-outline-blue {
            color: var(--primary-blue);
            border-color: var(--primary-blue);
            font-weight: 600;
            transition: all 0.3s ease;
            border-radius: 6px;
        }
        
        .btn-outline-blue:hover {
            color: var(--text-light);
            background: var(--blue-gradient);
            border-color: var(--primary-blue);
            box-shadow: 0 0 15px var(--shadow-color);
        }

        .btn-danger {
            background-color: #dc2626;
            border: none;
            transition: all 0.3s ease;
            border-radius: 6px;
        }
        .btn-danger:hover {
            background-color: #ef4444;
            transform: scale(1.05);
        }

        .btn-warning {
            background-color: #f59e0b;
            border: none;
            color: white;
            transition: all 0.3s ease;
            border-radius: 6px;
        }
        .btn-warning:hover {
            background-color: #d97706;
            color: white;
            transform: scale(1.05);
        }

        .modal.fade .modal-dialog {
            transition: transform 0.4s ease-out;
        }
        .modal.show .modal-dialog {
            transform: scale(1);
        }

        .modal-content {
            background-color: var(--white-bg);
            border: 2px solid var(--yellow-accent);
            border-radius: 15px;
            box-shadow: 0 0 40px var(--shadow-color);
        }

        .modal-header {
            background: var(--blue-gradient);
            color: var(--text-light);
            border-bottom: 2px solid var(--yellow-accent);
            font-family: 'Playfair Display', serif;
            border-radius: 13px 13px 0 0;
        }
        
        .modal-header .btn-close {
            filter: invert(1) grayscale(100%) brightness(200%);
        }

        .form-control, .form-select {
            background-color: var(--light-bg);
            color: var(--text-dark);
            border: 2px solid var(--border-color);
            border-radius: 8px;
        }
        .form-control:focus, .form-select:focus {
            background-color: var(--white-bg);
            color: var(--text-dark);
            border-color: var(--primary-blue);
            box-shadow: 0 0 15px var(--shadow-color);
        }

        .dataTables_wrapper .dataTables_filter input,
        .dataTables_wrapper .dataTables_length select,
        .dataTables_info, .dataTables_paginate .page-link {
            color: var(--text-dark) !important;
        }

        .page-item.active .page-link {
            background: var(--yellow-gradient);
            border-color: var(--yellow-accent);
            color: var(--text-dark) !important;
        }

        .page-link {
            background-color: var(--white-bg);
            border: 1px solid var(--border-color);
            color: var(--text-dark);
        }
        .page-link:hover {
            background-color: var(--light-blue);
            color: var(--primary-blue) !important;
        }
    </style>
</head>
<body>
     <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i> Back to Dashboard
    </a>
    
    <div class="main-content">
        <div class="top-bar d-flex justify-content-between align-items-center">
            <div>
                <h4 class="mb-0">Forms Management</h4>
                <p class="mb-0">Manage and organize research-related forms</p>
            </div>
            <button class="btn btn-yellow" data-bs-toggle="modal" data-bs-target="#uploadFormModal">
                <i class="fas fa-upload me-2"></i> Upload New Form
            </button>
        </div>

        <div class="card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" id="formTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="proposal-tab" data-bs-toggle="tab" data-bs-target="#proposalForms" type="button" role="tab">
                            <i class="fas fa-file-alt me-2"></i>TITLE HEARING PHASE
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="defense-tab" data-bs-toggle="tab" data-bs-target="#defenseForms" type="button" role="tab">
                            <i class="fas fa-shield-alt me-2"></i>PROPOSAL PHASE
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="evaluation-tab" data-bs-toggle="tab" data-bs-target="#evaluationForms" type="button" role="tab">
                            <i class="fas fa-clipboard-check me-2"></i>FINAL ORAL DEFENSE PHASE
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="redefense-tab" data-bs-toggle="tab" data-bs-target="#redefenseForms" type="button" role="tab">
                            <i class="fas fa-redo-alt me-2"></i>RE-DEFENSE PHASE
                        </button>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content p-2">
                    <!-- Proposal Forms Tab -->
                    <div class="tab-pane fade show active" id="proposalForms" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover" id="proposalFormsTable" style="width:100%">
                                <thead>
                                    <tr>
                                        <th>Form Name</th>
                                        <th>Description</th>
                                        <th>Last Updated</th>
                                        <th>Downloads</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($proposalForms as $form): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($form['form_name']); ?></td>
                                        <td><?php echo htmlspecialchars($form['description']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($form['created_at'])); ?></td>
                                        <td><?php echo $form['downloads']; ?></td>
                                        <td>
                                            <a href="download_form.php?id=<?php echo $form['id']; ?>" class="btn btn-sm btn-outline-blue"><i class="fas fa-download"></i></a>
                                            <button onclick="editForm(<?php echo $form['id']; ?>, '<?php echo addslashes($form['form_name']); ?>', '<?php echo addslashes($form['description']); ?>', '<?php echo $form['category']; ?>')" class="btn btn-sm btn-warning me-1"><i class="fas fa-edit"></i></button>
                                            <button onclick="deleteForm(<?php echo $form['id']; ?>)" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Defense Forms Tab -->
                    <div class="tab-pane fade" id="defenseForms" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover" id="defenseFormsTable" style="width:100%">
                                <thead>
                                    <tr>
                                        <th>Form Name</th>
                                        <th>Description</th>
                                        <th>Last Updated</th>
                                        <th>Downloads</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($defenseForms as $form): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($form['form_name']); ?></td>
                                        <td><?php echo htmlspecialchars($form['description']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($form['created_at'])); ?></td>
                                        <td><?php echo $form['downloads']; ?></td>
                                        <td>
                                            <a href="download_form.php?id=<?php echo $form['id']; ?>" class="btn btn-sm btn-outline-blue"><i class="fas fa-download"></i></a>
                                            <button onclick="editForm(<?php echo $form['id']; ?>, '<?php echo addslashes($form['form_name']); ?>', '<?php echo addslashes($form['description']); ?>', '<?php echo $form['category']; ?>')" class="btn btn-sm btn-warning me-1"><i class="fas fa-edit"></i></button>
                                            <button onclick="deleteForm(<?php echo $form['id']; ?>)" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Evaluation Forms Tab -->
                    <div class="tab-pane fade" id="evaluationForms" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover" id="evaluationFormsTable" style="width:100%">
                                <thead>
                                    <tr>
                                        <th>Form Name</th>
                                        <th>Description</th>
                                        <th>Last Updated</th>
                                        <th>Downloads</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($evaluationForms as $form): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($form['form_name']); ?></td>
                                        <td><?php echo htmlspecialchars($form['description']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($form['created_at'])); ?></td>
                                        <td><?php echo $form['downloads']; ?></td>
                                        <td>
                                            <a href="download_form.php?id=<?php echo $form['id']; ?>" class="btn btn-sm btn-outline-blue"><i class="fas fa-download"></i></a>
                                            <button onclick="editForm(<?php echo $form['id']; ?>, '<?php echo addslashes($form['form_name']); ?>', '<?php echo addslashes($form['description']); ?>', '<?php echo $form['category']; ?>')" class="btn btn-sm btn-warning me-1"><i class="fas fa-edit"></i></button>
                                            <button onclick="deleteForm(<?php echo $form['id']; ?>)" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Re-Defense Forms Tab -->
                    <div class="tab-pane fade" id="redefenseForms" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover" id="redefenseFormsTable" style="width:100%">
                                <thead>
                                    <tr>
                                        <th>Form Name</th>
                                        <th>Description</th>
                                        <th>Last Updated</th>
                                        <th>Downloads</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($redefenseForms as $form): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($form['form_name']); ?></td>
                                        <td><?php echo htmlspecialchars($form['description']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($form['created_at'])); ?></td>
                                        <td><?php echo $form['downloads']; ?></td>
                                        <td>
                                            <a href="download_form.php?id=<?php echo $form['id']; ?>" class="btn btn-sm btn-outline-blue"><i class="fas fa-download"></i></a>
                                            <button onclick="editForm(<?php echo $form['id']; ?>, '<?php echo addslashes($form['form_name']); ?>', '<?php echo addslashes($form['description']); ?>', '<?php echo $form['category']; ?>')" class="btn btn-sm btn-warning me-1"><i class="fas fa-edit"></i></button>
                                            <button onclick="deleteForm(<?php echo $form['id']; ?>)" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Upload Form Modal -->
    <div class="modal fade" id="uploadFormModal" tabindex="-1" aria-labelledby="uploadFormModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="uploadFormModalLabel"><i class="fas fa-upload me-2"></i>Upload New Form</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="uploadForm" class="needs-validation" novalidate enctype="multipart/form-data">
                        <div class="mb-3">
                            <label for="formName" class="form-label">Form Name</label>
                            <input type="text" name="form_name" class="form-control" id="formName" required>
                            <div class="invalid-feedback">Please provide a form name.</div>
                        </div>
                        <div class="mb-3">
                            <label for="formDescription" class="form-label">Description</label>
                            <textarea name="description" class="form-control" id="formDescription" rows="3" required></textarea>
                            <div class="invalid-feedback">Please provide a description.</div>
                        </div>
                        <div class="mb-3">
                            <label for="formCategory" class="form-label">Category</label>
                            <select name="category" class="form-select" id="formCategory" required>
                                <option value="">Select category</option>
                                <option value="proposal">TITLE HEARING PHASE</option>
                                <option value="defense">PROPOSAL PHASE</option>
                                <option value="evaluation">FINAL ORAL DEFENSE PHASE</option>
                                <option value="redefense">RE-DEFENSE PHASE</option>
                            </select>
                            <div class="invalid-feedback">Please select a category.</div>
                        </div>
                        <div class="mb-3">
                            <label for="formFile" class="form-label">File</label>
                            <input type="file" name="form_file" class="form-control" id="formFile" accept=".pdf,.doc,.docx" required>
                            <div class="invalid-feedback">Please upload a file.</div>
                            <small class="text-muted">Accepted formats: PDF, DOC, DOCX</small>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" form="uploadForm" class="btn btn-yellow">
                        <i class="fas fa-upload me-2"></i>Upload Form
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Form Modal -->
    <div class="modal fade" id="editFormModal" tabindex="-1" aria-labelledby="editFormModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editFormModalLabel"><i class="fas fa-edit me-2"></i>Edit Form</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="editForm" class="needs-validation" novalidate>
                        <input type="hidden" id="editFormId" name="form_id">
                        <div class="mb-3">
                            <label for="editFormName" class="form-label">Form Name</label>
                            <input type="text" name="form_name" class="form-control" id="editFormName" required>
                            <div class="invalid-feedback">Please provide a form name.</div>
                        </div>
                        <div class="mb-3">
                            <label for="editFormDescription" class="form-label">Description</label>
                            <textarea name="description" class="form-control" id="editFormDescription" rows="3" required></textarea>
                            <div class="invalid-feedback">Please provide a description.</div>
                        </div>
                        <div class="mb-3">
                            <label for="editFormCategory" class="form-label">Category</label>
                            <select name="category" class="form-select" id="editFormCategory" required>
                                <option value="">Select category</option>
                                <option value="proposal">TITLE HEARING PHASE</option>
                                <option value="defense">PROPOSAL PHASE</option>
                                <option value="evaluation">FINAL ORAL DEFENSE PHASE</option>
                                <option value="redefense">RE-DEFENSE PHASE</option>
                            </select>
                            <div class="invalid-feedback">Please select a category.</div>
                        </div>
                        <div class="mb-3">
                            <label for="editFormFile" class="form-label">Replace File (Optional)</label>
                            <input type="file" name="form_file" class="form-control" id="editFormFile" accept=".pdf,.doc,.docx">
                            <small class="text-muted">Leave empty to keep current file. Accepted formats: PDF, DOC, DOCX</small>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" form="editForm" class="btn btn-warning">
                        <i class="fas fa-save me-2"></i>Update Form
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script>
        function editForm(formId, formName, description, category) {
            $('#editFormId').val(formId);
            $('#editFormName').val(formName);
            $('#editFormDescription').val(description);
            $('#editFormCategory').val(category);
            $('#editFormModal').modal('show');
        }

        // Move deleteForm function outside document.ready to make it globally accessible
        function deleteForm(formId) {
            if (confirm('Are you sure you want to delete this form?')) {
                $.ajax({
                    url: 'delete_form.php',
                    type: 'POST',
                    data: JSON.stringify({ id: formId }),
                    contentType: 'application/json',
                    success: function(response) {
                        const result = JSON.parse(response);
                        if (result.success) {
                            location.reload();
                        } else {
                            alert('Error: ' + result.message);
                        }
                    },
                    error: function() {
                        alert('An error occurred while deleting the form.');
                    }
                });
            }
        }

        $(document).ready(function() {
            const initDataTable = (tableId) => {
                return $(tableId).DataTable({
                    pageLength: 10,
                    responsive: true,
                    language: {
                        search: "",
                        searchPlaceholder: "Search...",
                        lengthMenu: "Show _MENU_ entries",
                    },
                    dom: '<"row"<"col-sm-12 col-md-6"l><"col-sm-12 col-md-6"f>>' +
                         '<"row"<"col-sm-12"tr>>' +
                         '<"row"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7"p>>',
                });
            };

            ['#proposalFormsTable', '#defenseFormsTable', '#evaluationFormsTable', '#redefenseFormsTable'].forEach(initDataTable);

            $('#uploadForm').on('submit', function(e) {
                e.preventDefault();
                if (!this.checkValidity()) {
                    e.stopPropagation();
                    $(this).addClass('was-validated');
                    return;
                }

                const formData = new FormData(this);
                const submitBtn = $(this).find('button[type="submit"]');
                const originalText = submitBtn.html();
                
                submitBtn.html('<i class="fas fa-spinner fa-spin me-2"></i>Uploading...').prop('disabled', true);
                
                $.ajax({
                    url: 'process_form_upload.php',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(response) {
                        const result = JSON.parse(response);
                        if (result.success) {
                            location.reload();
                        } else {
                            showAlert('danger', result.message || 'Upload failed');
                        }
                    },
                    error: function() {
                        showAlert('danger', 'An error occurred during upload.');
                    },
                    complete: function() {
                        submitBtn.html(originalText).prop('disabled', false);
                    }
                });
            });

            function showAlert(type, message) {
                const alertHtml = `<div class="alert alert-${type} alert-dismissible fade show" role="alert">${message}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>`;
                $('.modal-body').prepend(alertHtml);
            }

            $('#uploadFormModal').on('hidden.bs.modal', function() {
                $(this).find('.alert').remove();
                $('#uploadForm')[0].reset();
                $('#uploadForm').removeClass('was-validated');
            });

            // Replace the edit form submission handler:
            $('#editForm').on('submit', function(e) {
                e.preventDefault();
                if (!this.checkValidity()) {
                    e.stopPropagation();
                    $(this).addClass('was-validated');
                    return;
                }
            
                const formData = new FormData(this);
                const submitBtn = $(this).find('button[type="submit"]');
                const originalText = submitBtn.html();
                
                submitBtn.html('<i class="fas fa-spinner fa-spin me-2"></i>Updating...').prop('disabled', true);
                
                $.ajax({
                    url: 'edit_form.php',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    success: function(response) {
                        try {
                            const result = typeof response === 'string' ? JSON.parse(response) : response;
                            if (result.success) {
                                $('#editFormModal').modal('hide');
                                location.reload();
                            } else {
                                showEditAlert('danger', result.message || 'Update failed');
                            }
                        } catch (e) {
                            console.error('JSON parse error:', e);
                            console.error('Raw response:', response);
                            showEditAlert('danger', 'Invalid response from server. Please check the console for details.');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('AJAX error:', xhr.responseText);
                        showEditAlert('danger', 'An error occurred during update: ' + error);
                    },
                    complete: function() {
                        submitBtn.html(originalText).prop('disabled', false);
                    }
                });
            });

            // Add this function outside the $(document).ready() block, near the editForm function:
            function showEditAlert(type, message) {
                const alertHtml = `<div class="alert alert-${type} alert-dismissible fade show" role="alert">${message}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>`;
                $('#editFormModal .modal-body').prepend(alertHtml);
            }

            $('#editFormModal').on('hidden.bs.modal', function() {
                $(this).find('.alert').remove();
                $('#editForm')[0].reset();
                $('#editForm').removeClass('was-validated');
            });
        });
    </script>
</body>
</html>


<?php if (isset($_SESSION['error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert" style="margin-top: 80px;">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>