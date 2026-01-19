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

// Handle PDF upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf_file'])) {
    $title = $_POST['title'];
    $description = $_POST['description'];
    $department_id = $_POST['department_id'];
    $keywords = $_POST['keywords'];
    
    $file = $_FILES['pdf_file'];
    
    // Validate file type
    if ($file['type'] !== 'application/pdf') {
        $error = "Only PDF files are allowed.";
    } else {
        $upload_dir = '../uploads/published_pdfs/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $filename = time() . '_' . basename($file['name']);
        $file_path = $upload_dir . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $file_path)) {
            // Insert into database
            $stmt = $conn->prepare("
                INSERT INTO published_pdfs (title, description, file_path, department_id, keywords, published_by, published_at) 
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$title, $description, $file_path, $department_id, $keywords, $_SESSION['user_id']]);
            $success = "PDF published successfully!";
        } else {
            $error = "Failed to upload file.";
        }
    }
}

// Get departments
$stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get published PDFs
$stmt = $conn->query("
    SELECT pp.*, d.name as department_name, u.full_name as published_by_name
    FROM published_pdfs pp
    LEFT JOIN departments d ON pp.department_id = d.id
    LEFT JOIN users u ON pp.published_by = u.id
    ORDER BY pp.published_at DESC
");
$published_pdfs = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Publish PDF Documents - Admin Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            /* Premium Blue, White, Yellow Color Palette */
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-blue: #60a5fa;
            --dark-blue: #1e3a8a;
            
            --primary-yellow:  #60a5fa;
            --secondary-yellow: #f59e0b;
            --light-yellow: #f8fafc;
            --accent-yellow: #fcd34d;
            --dark-yellow: #d97706;
            
            --pure-white: #ffffff;
            --off-white: #fefefe;
            --light-gray: #f8fafc;
            --medium-gray: #64748b;
            --dark-gray: #1e293b;
            --border-gray: #e2e8f0;
            
            /* Enhanced Shadows */
            --shadow-xs: 0 1px 2px 0 rgba(30, 64, 175, 0.05);
            --shadow-sm: 0 1px 3px 0 rgba(30, 64, 175, 0.1), 0 1px 2px 0 rgba(30, 64, 175, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(30, 64, 175, 0.1), 0 2px 4px -1px rgba(30, 64, 175, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(30, 64, 175, 0.1), 0 4px 6px -2px rgba(30, 64, 175, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(30, 64, 175, 0.1), 0 10px 10px -5px rgba(30, 64, 175, 0.04);
            
            /* Enhanced Gradients */
            --gradient-blue: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            --gradient-yellow: linear-gradient(135deg, var(--primary-yellow) 0%, var(--secondary-yellow) 100%);
            --gradient-premium: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 50%, var(--primary-yellow) 100%);
            
            --border-radius-sm: 8px;
            --border-radius: 12px;
            --border-radius-lg: 16px;
            --border-radius-xl: 20px;
            
            --transition-fast: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            --transition-slow: all 0.5s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--light-yellow) 100%);
            min-height: 100vh;
            color: var(--dark-gray);
            line-height: 1.6;
        }

        /* Premium Header with Back Button */
        .premium-header {
            background: var(--gradient-premium);
            padding: 2rem 0;
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }

        .premium-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><defs><pattern id="grain" width="100" height="100" patternUnits="userSpaceOnUse"><circle cx="50" cy="50" r="1" fill="%23ffffff" opacity="0.1"/></pattern></defs><rect width="100" height="100" fill="url(%23grain)"/></svg>') repeat;
            opacity: 0.3;
        }

        .back-button {
            background: rgba(255, 255, 255, 0.2);
            border: 2px solid rgba(255, 255, 255, 0.3);
            color: var(--pure-white);
            padding: 0.75rem 1.5rem;
            border-radius: var(--border-radius-lg);
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition);
            backdrop-filter: blur(10px);
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            position: relative;
            z-index: 2;
        }

        .back-button:hover {
            background: rgba(255, 255, 255, 0.3);
            border-color: rgba(255, 255, 255, 0.5);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .header-content {
            position: relative;
            z-index: 2;
            text-align: center;
            color: var(--pure-white);
        }

        .header-title {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .header-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            font-weight: 400;
        }

        /* Premium Cards */
        .premium-card {
            background: var(--pure-white);
            border-radius: var(--border-radius-xl);
            box-shadow: var(--shadow-xl);
            border: 1px solid var(--border-gray);
            overflow: hidden;
            transition: var(--transition);
            position: relative;
        }

        .premium-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 25px 50px -12px rgba(30, 64, 175, 0.15);
        }

        .premium-card-header {
            background: var(--gradient-blue);
            color: var(--pure-white);
            padding: 1.5rem 2rem;
            border-bottom: none;
            position: relative;
        }

        .premium-card-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--gradient-yellow);
        }

        .premium-card-header h4 {
            margin: 0;
            font-weight: 700;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .premium-card-body {
            padding: 2rem;
        }

        /* Premium Form Styling */
        .form-label {
            font-weight: 600;
            color: var(--dark-blue);
            margin-bottom: 0.5rem;
            font-size: 0.95rem;
        }

        .form-control, .form-select {
            border: 2px solid var(--border-gray);
            border-radius: var(--border-radius);
            padding: 0.75rem 1rem;
            font-size: 0.95rem;
            transition: var(--transition);
            background: var(--pure-white);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
            outline: none;
        }

        .form-control:hover, .form-select:hover {
            border-color: var(--accent-blue);
        }

        /* Premium Buttons */
        .btn-premium {
            background: var(--gradient-blue);
            border: none;
            color: var(--pure-white);
            padding: 0.875rem 2rem;
            border-radius: var(--border-radius-lg);
            font-weight: 600;
            font-size: 0.95rem;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }

        .btn-premium:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            color: var(--pure-white);
        }

        .btn-premium:active {
            transform: translateY(0);
        }

        .btn-premium-outline {
            background: transparent;
            border: 2px solid var(--primary-blue);
            color: var(--primary-blue);
            padding: 0.75rem 1.5rem;
            border-radius: var(--border-radius);
            font-weight: 600;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }

        .btn-premium-outline:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            transform: translateY(-1px);
        }

        .btn-danger-outline {
            background: transparent;
            border: 2px solid #dc2626;
            color: #dc2626;
            padding: 0.5rem 1rem;
            border-radius: var(--border-radius-sm);
            font-weight: 500;
            transition: var(--transition);
            font-size: 0.875rem;
        }

        .btn-danger-outline:hover {
            background: #dc2626;
            color: var(--pure-white);
        }

        /* Premium Alerts */
        .alert-premium-success {
            background: linear-gradient(135deg, #10b981, #059669);
            color: var(--pure-white);
            border: none;
            border-radius: var(--border-radius-lg);
            padding: 1rem 1.5rem;
            font-weight: 500;
            box-shadow: var(--shadow-md);
        }

        .alert-premium-danger {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: var(--pure-white);
            border: none;
            border-radius: var(--border-radius-lg);
            padding: 1rem 1.5rem;
            font-weight: 500;
            box-shadow: var(--shadow-md);
        }

        /* Premium List Group */
        .premium-list-group {
            border-radius: var(--border-radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }

        .premium-list-item {
            border: none;
            border-bottom: 1px solid var(--border-gray);
            padding: 1.5rem;
            transition: var(--transition);
            background: var(--pure-white);
        }

        .premium-list-item:hover {
            background: var(--light-gray);
            transform: translateX(4px);
        }

        .premium-list-item:last-child {
            border-bottom: none;
        }

        .pdf-title {
            font-weight: 600;
            color: var(--dark-blue);
            margin-bottom: 0.25rem;
            font-size: 1.1rem;
        }

        .pdf-description {
            color: var(--medium-gray);
            margin-bottom: 0.5rem;
            line-height: 1.5;
        }

        .pdf-meta {
            font-size: 0.875rem;
            color: var(--medium-gray);
            margin-bottom: 1rem;
        }

        .pdf-actions {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
        }

        /* File Upload Styling */
        .file-upload-wrapper {
            position: relative;
            overflow: hidden;
            border: 2px dashed var(--primary-blue);
            border-radius: var(--border-radius-lg);
            background: var(--light-blue);
            padding: 2rem;
            text-align: center;
            transition: var(--transition);
            cursor: pointer;
        }

        .file-upload-wrapper:hover {
            border-color: var(--dark-blue);
            background: rgba(30, 64, 175, 0.05);
        }

        .file-upload-wrapper input[type="file"] {
            position: absolute;
            left: -9999px;
        }

        .file-upload-label {
            color: var(--primary-blue);
            font-weight: 600;
            cursor: pointer;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.5rem;
        }

        .file-upload-icon {
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .header-title {
                font-size: 2rem;
            }
            
            .premium-card-body {
                padding: 1.5rem;
            }
            
            .pdf-actions {
                flex-direction: column;
            }
        }

        /* Loading Animation */
        .loading {
            opacity: 0.7;
            pointer-events: none;
        }

        .loading::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 20px;
            height: 20px;
            margin: -10px 0 0 -10px;
            border: 2px solid var(--primary-blue);
            border-top: 2px solid transparent;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <!-- Premium Header with Back Button -->
    <div class="premium-header">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-start mb-4">
                        <a href="dashboard.php" class="back-button">
                            <i class="fas fa-arrow-left"></i>
                            Back to Dashboard
                        </a>
                    </div>
                    <div class="header-content">
                        <h1 class="header-title">
                            <i class="fas fa-file-pdf me-3"></i>
                            PDF Publishing Center
                        </h1>
                        <p class="header-subtitle">
                            Publish and manage PDF documents for student access
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <div class="row g-4">
            <!-- Upload Form -->
            <div class="col-lg-6">
                <div class="premium-card">
                    <div class="premium-card-header">
                        <h4>
                            <i class="fas fa-cloud-upload-alt"></i>
                            Publish New PDF
                        </h4>
                    </div>
                    <div class="premium-card-body">
                        <?php if (isset($success)): ?>
                            <div class="alert alert-premium-success mb-4">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo $success; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (isset($error)): ?>
                            <div class="alert alert-premium-danger mb-4">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" enctype="multipart/form-data" id="uploadForm">
                            <div class="mb-4">
                                <label for="title" class="form-label">
                                    <i class="fas fa-heading me-2"></i>Document Title
                                </label>
                                <input type="text" class="form-control" id="title" name="title" required 
                                       placeholder="Enter a descriptive title for your PDF">
                            </div>
                            
                            <div class="mb-4">
                                <label for="description" class="form-label">
                                    <i class="fas fa-align-left me-2"></i>Description
                                </label>
                                <textarea class="form-control" id="description" name="description" rows="4" 
                                          placeholder="Provide a detailed description of the document content"></textarea>
                            </div>
                            
                            <div class="mb-4">
                                <label for="department_id" class="form-label">
                                    <i class="fas fa-building me-2"></i>Department
                                </label>
                                <select class="form-select" id="department_id" name="department_id" required>
                                    <option value="">Select Department</option>
                                    <?php foreach ($departments as $dept): ?>
                                        <option value="<?php echo $dept['id']; ?>">
                                            <?php echo htmlspecialchars($dept['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-4">
                                <label for="keywords" class="form-label">
                                    <i class="fas fa-tags me-2"></i>Keywords
                                </label>
                                <input type="text" class="form-control" id="keywords" name="keywords" 
                                       placeholder="research, thesis, analysis, methodology">
                                <small class="text-muted">Separate keywords with commas for better searchability</small>
                            </div>
                            
                            <div class="mb-4">
                                <label class="form-label">
                                    <i class="fas fa-file-pdf me-2"></i>PDF File
                                </label>
                                <div class="file-upload-wrapper" onclick="document.getElementById('pdf_file').click()">
                                    <input type="file" id="pdf_file" name="pdf_file" accept=".pdf" required 
                                           onchange="updateFileName(this)">
                                    <div class="file-upload-label">
                                        <i class="fas fa-cloud-upload-alt file-upload-icon"></i>
                                        <span id="file-label">Click to select PDF file</span>
                                        <small class="text-muted">Maximum file size: 10MB</small>
                                    </div>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn-premium w-100">
                                <i class="fas fa-rocket"></i>
                                Publish PDF Document
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Published PDFs List -->
            <div class="col-lg-6">
                <div class="premium-card">
                    <div class="premium-card-header">
                        <h4>
                            <i class="fas fa-library"></i>
                            Published Documents
                        </h4>
                    </div>
                    <div class="premium-card-body">
                        <?php if (!empty($published_pdfs)): ?>
                            <div class="premium-list-group">
                                <?php foreach ($published_pdfs as $pdf): ?>
                                    <div class="premium-list-item">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <h6 class="pdf-title"><?php echo htmlspecialchars($pdf['title']); ?></h6>
                                            <small class="text-muted">
                                                <?php echo date('M j, Y', strtotime($pdf['published_at'])); ?>
                                            </small>
                                        </div>
                                        
                                        <?php if ($pdf['description']): ?>
                                            <p class="pdf-description">
                                                <?php echo htmlspecialchars($pdf['description']); ?>
                                            </p>
                                        <?php endif; ?>
                                        
                                        <div class="pdf-meta">
                                            <i class="fas fa-building me-1"></i>
                                            Department: <?php echo htmlspecialchars($pdf['department_name']); ?>
                                            <?php if ($pdf['keywords']): ?>
                                                <br>
                                                <i class="fas fa-tags me-1"></i>
                                                <?php echo htmlspecialchars($pdf['keywords']); ?>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="pdf-actions">
                                            <a href="<?php echo $pdf['file_path']; ?>" 
                                               class="btn-premium-outline" target="_blank">
                                                <i class="fas fa-eye"></i> Preview
                                            </a>
                                            <a href="<?php echo $pdf['file_path']; ?>" 
                                               class="btn-premium-outline" download>
                                                <i class="fas fa-download"></i> Download
                                            </a>
                                            <button class="btn-danger-outline" 
                                                    onclick="deletePDF(<?php echo $pdf['id']; ?>)">
                                                <i class="fas fa-trash-alt"></i> Delete
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="fas fa-file-pdf" style="font-size: 3rem; color: var(--medium-gray); margin-bottom: 1rem;"></i>
                                <h5 class="text-muted">No PDFs Published Yet</h5>
                                <p class="text-muted">Start by uploading your first PDF document using the form on the left.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateFileName(input) {
            const label = document.getElementById('file-label');
            if (input.files && input.files[0]) {
                label.innerHTML = `
                    <i class="fas fa-file-pdf me-2"></i>
                    ${input.files[0].name}
                `;
            } else {
                label.innerHTML = 'Click to select PDF file';
            }
        }

        function deletePDF(id) {
            if (confirm('Are you sure you want to delete this PDF? This action cannot be undone.')) {
                const button = event.target.closest('button');
                button.classList.add('loading');
                
                fetch('delete_published_pdf.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'pdf_id=' + id
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('Error deleting PDF: ' + data.message);
                        button.classList.remove('loading');
                    }
                })
                .catch(error => {
                    alert('Network error occurred. Please try again.');
                    button.classList.remove('loading');
                });
            }
        }

        // Form submission loading state
        document.getElementById('uploadForm').addEventListener('submit', function() {
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.classList.add('loading');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Publishing...';
        });

        // File drag and drop functionality
        const fileWrapper = document.querySelector('.file-upload-wrapper');
        const fileInput = document.getElementById('pdf_file');

        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            fileWrapper.addEventListener(eventName, preventDefaults, false);
        });

        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }

        ['dragenter', 'dragover'].forEach(eventName => {
            fileWrapper.addEventListener(eventName, highlight, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            fileWrapper.addEventListener(eventName, unhighlight, false);
        });

        function highlight(e) {
            fileWrapper.style.borderColor = 'var(--dark-blue)';
            fileWrapper.style.backgroundColor = 'rgba(30, 64, 175, 0.1)';
        }

        function unhighlight(e) {
            fileWrapper.style.borderColor = 'var(--primary-blue)';
            fileWrapper.style.backgroundColor = 'var(--light-blue)';
        }

        fileWrapper.addEventListener('drop', handleDrop, false);

        function handleDrop(e) {
            const dt = e.dataTransfer;
            const files = dt.files;
            
            if (files.length > 0 && files[0].type === 'application/pdf') {
                fileInput.files = files;
                updateFileName(fileInput);
            } else {
                alert('Please drop a valid PDF file.');
            }
        }
    </script>
</body>
</html>