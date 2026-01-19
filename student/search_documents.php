<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get search parameters
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$department_filter = isset($_GET['department']) ? intval($_GET['department']) : 0;
$document_type = isset($_GET['type']) ? $_GET['type'] : 'all';

// Get departments for filter
$stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build search query for published PDFs
$pdf_sql = "
    SELECT 
        pp.id,
        pp.title,
        pp.description,
        pp.file_path,
        pp.keywords,
        pp.published_at,
        d.name as department_name,
        u.full_name as published_by,
        'published_pdf' as source_type
    FROM published_pdfs pp
    LEFT JOIN departments d ON pp.department_id = d.id
    LEFT JOIN users u ON pp.published_by = u.id
    WHERE 1=1
";

// Build search query for approved research documents (PDFs only)
$doc_sql = "
    SELECT 
        doc.id,
        doc.title,
        doc.description,
        doc.file_path,
        doc.document_type as keywords,
        doc.approved_at as published_at,
        dept.name as department_name,
        u.full_name as published_by,
        'research_document' as source_type
    FROM documents doc
    JOIN research_groups rg ON doc.group_id = rg.id
    JOIN departments dept ON rg.department_id = dept.id
    JOIN users u ON doc.user_id = u.id
    WHERE doc.status = 'approved' 
    AND (doc.file_path LIKE '%.pdf' OR doc.drive_link IS NOT NULL)
";

$params = [];

// Add search filters
if ($search_query) {
    $search_param = '%' . $search_query . '%';
    $pdf_sql .= " AND (pp.title LIKE ? OR pp.description LIKE ? OR pp.keywords LIKE ? OR d.name LIKE ?)";
    $doc_sql .= " AND (doc.title LIKE ? OR doc.description LIKE ? OR doc.document_type LIKE ? OR dept.name LIKE ?)";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

if ($department_filter) {
    $pdf_sql .= " AND pp.department_id = ?";
    $doc_sql .= " AND rg.department_id = ?";
    $params[] = $department_filter;
}

// Execute queries based on document type filter
$all_documents = [];

if ($document_type === 'all' || $document_type === 'published') {
    $pdf_sql .= " ORDER BY pp.published_at DESC";
    $stmt = $conn->prepare($pdf_sql);
    $stmt->execute($params);
    $all_documents = array_merge($all_documents, $stmt->fetchAll(PDO::FETCH_ASSOC));
}

if ($document_type === 'all' || $document_type === 'research') {
    $doc_sql .= " ORDER BY doc.approved_at DESC";
    $stmt = $conn->prepare($doc_sql);
    $stmt->execute($params);
    $all_documents = array_merge($all_documents, $stmt->fetchAll(PDO::FETCH_ASSOC));
}

// Sort all documents by date
usort($all_documents, function($a, $b) {
    $time_a = !empty($a['published_at']) ? strtotime($a['published_at']) : 0;
    $time_b = !empty($b['published_at']) ? strtotime($b['published_at']) : 0;
    return $time_b - $time_a;
});
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Search - Premium Repository</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-muted: #64748b;
            --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
            --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
            --shadow-xl: 0 20px 25px -5px rgb(0 0 0 / 0.1), 0 8px 10px -6px rgb(0 0 0 / 0.1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-gray) 0%, #e0e7ff 100%);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* Premium Header */
        .premium-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            color: var(--pure-white);
            padding: 2rem 0;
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
            opacity: 0.1;
        }

        .premium-header .container {
            position: relative;
            z-index: 2;
        }

        .back-button {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: var(--pure-white);
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .back-button:hover {
            background: rgba(255, 255, 255, 0.2);
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .header-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 1rem 0 0.5rem 0;
            background: linear-gradient(135deg, var(--pure-white) 0%, var(--accent-yellow) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .header-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            font-weight: 400;
        }

        /* Premium Cards */
        .premium-card {
            background: var(--pure-white);
            border-radius: 16px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-gray);
            transition: all 0.3s ease;
            overflow: hidden;
            position: relative;
        }

        .premium-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-xl);
        }

        .premium-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue) 0%, var(--accent-yellow) 100%);
        }

        /* Search Form Styling */
        .search-form {
            padding: 2rem;
        }

        .form-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
            font-size: 0.9rem;
        }

        .form-control, .form-select {
            border: 2px solid var(--border-gray);
            border-radius: 12px;
            padding: 0.75rem 1rem;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            background: var(--pure-white);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
            outline: none;
        }

        .premium-btn {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            border: none;
            color: var(--pure-white);
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            cursor: pointer;
        }

        .premium-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            color: var(--pure-white);
        }

        .premium-btn-outline {
            background: transparent;
            border: 2px solid var(--secondary-blue);
            color: var(--secondary-blue);
            padding: 0.5rem 1rem;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .premium-btn-outline:hover {
            background: var(--secondary-blue);
            color: var(--pure-white);
            transform: translateY(-1px);
        }

        /* Document Cards */
        .document-card {
            background: var(--pure-white);
            border-radius: 16px;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-gray);
            transition: all 0.3s ease;
            margin-bottom: 1.5rem;
            overflow: hidden;
            position: relative;
        }

        .document-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-xl);
        }

        .document-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--accent-yellow) 0%, var(--primary-blue) 100%);
        }

        .document-card .card-body {
            padding: 1.5rem;
        }

        .document-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .document-badge {
            background: linear-gradient(135deg, var(--accent-yellow) 0%, #f59e0b 100%);
            color: var(--text-dark);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .document-badge.research {
            background: linear-gradient(135deg, var(--secondary-blue) 0%, var(--primary-blue) 100%);
            color: var(--pure-white);
        }

        .document-meta {
            color: var(--text-muted);
            font-size: 0.9rem;
            margin: 0.75rem 0;
        }

        .document-meta i {
            width: 16px;
            text-align: center;
            margin-right: 0.5rem;
        }

        .document-keywords {
            background: var(--light-yellow);
            color: var(--text-dark);
            padding: 0.5rem 0.75rem;
            border-radius: 8px;
            font-size: 0.85rem;
            margin-top: 0.75rem;
        }

        /* Results Header */
        .results-header {
            background: var(--pure-white);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-sm);
            border: 1px solid var(--border-gray);
        }

        .results-count {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--text-dark);
        }

        /* Alert Styling */
        .premium-alert {
            background: linear-gradient(135deg, #dbeafe 0%, #e0e7ff 100%);
            border: 1px solid #93c5fd;
            color: var(--primary-blue);
            padding: 1.5rem;
            border-radius: 12px;
            margin: 2rem 0;
        }

        /* Animations */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .fade-in-up {
            animation: fadeInUp 0.6s ease-out;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .header-title {
                font-size: 2rem;
            }
            
            .premium-card {
                margin-bottom: 1rem;
            }
            
            .search-form {
                padding: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <!-- Premium Header -->
    <div class="premium-header">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <a href="dashboard.php" class="back-button">
                        <i class="fas fa-arrow-left"></i>
                        Back to Dashboard
                    </a>
                    <h1 class="header-title">
                        <i class="fas fa-search"></i>
                        Document Search
                    </h1>
                    <p class="header-subtitle">Discover and access published PDFs and approved research documents</p>
                </div>
            </div>
        </div>
    </div>

    <div class="container" style="margin-top: -1rem; position: relative; z-index: 10;">
        <!-- Search Form -->
        <div class="premium-card fade-in-up mb-4">
            <div class="search-form">
                <form method="GET" class="row g-4" id="filterForm">
                    <div class="col-md-4">
                        <label for="search" class="form-label">
                            <i class="fas fa-search text-primary"></i> Search Keywords
                        </label>
                        <input type="text" class="form-control" id="search" name="search" 
                               value="<?php echo htmlspecialchars($search_query); ?>" 
                               placeholder="Enter keywords, titles, or descriptions..."
                               oninput="debounceSearch();">
                    </div>
                    <div class="col-md-3">
                        <label for="department" class="form-label">
                            <i class="fas fa-building text-primary"></i> Department
                        </label>
                        <select class="form-select" id="department" name="department" onchange="submitFilterForm();">
                            <option value="0">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>" 
                                        <?php echo $department_filter == $dept['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="type" class="form-label">
                            <i class="fas fa-file-alt text-primary"></i> Document Type
                        </label>
                        <select class="form-select" id="type" name="type" onchange="submitFilterForm();">
                            <option value="all" <?php echo $document_type === 'all' ? 'selected' : ''; ?>>All Documents</option>
                            <option value="published" <?php echo $document_type === 'published' ? 'selected' : ''; ?>>Published PDFs</option>
                            <option value="research" <?php echo $document_type === 'research' ? 'selected' : ''; ?>>Research Documents</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">&nbsp;</label>
                        <a href="search_documents.php" class="premium-btn w-100" style="text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">
                            <i class="fas fa-times"></i> Clear
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Results Header -->
        
        <!-- Document Results -->
        <div class="row">
            <div class="col-12">
                <?php if (!empty($all_documents)): ?>
                    <?php foreach ($all_documents as $index => $doc): ?>
                        <div class="document-card fade-in-up" style="animation-delay: <?php echo $index * 0.1; ?>s;">
                            <div class="card-body">
                                <div class="row align-items-center">
                                    <div class="col-md-8">
                                        <h5 class="document-title">
                                            <i class="fas fa-file-pdf text-danger"></i>
                                            <?php echo htmlspecialchars($doc['title']); ?>
                                            <span class="document-badge <?php echo $doc['source_type'] === 'published_pdf' ? '' : 'research'; ?>">
                                                <?php echo $doc['source_type'] === 'published_pdf' ? 'Published PDF' : 'Research Document'; ?>
                                            </span>
                                        </h5>
                                        
                                        <?php if ($doc['description']): ?>
                                            <p class="text-muted mb-2"><?php echo htmlspecialchars($doc['description']); ?></p>
                                        <?php endif; ?>
                                        
                                        <div class="document-meta">
                                            <i class="fas fa-building"></i> <?php echo htmlspecialchars($doc['department_name']); ?>
                                            • <i class="fas fa-user"></i> <?php echo htmlspecialchars($doc['published_by']); ?>
                                            • <i class="fas fa-calendar"></i> <?php echo !empty($doc['published_at']) ? date('M j, Y', strtotime($doc['published_at'])) : 'N/A'; ?>
                                        </div>
                                        
                                        <?php if ($doc['keywords']): ?>
                                            <div class="document-keywords">
                                                <i class="fas fa-tags"></i> <?php echo htmlspecialchars($doc['keywords']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-4 text-end mt-3 mt-md-0">
                                        <div class="d-flex flex-column gap-2">
                                            <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" 
                                             
                                            <a href="<?php echo htmlspecialchars($doc['file_path']); ?>" 
                                               class="premium-btn-outline" target="_blank">
                                                <i class="fas fa-eye"></i> Preview
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="premium-alert text-center">
                        <i class="fas fa-search fa-3x mb-3 opacity-50"></i>
                        <h5>No documents found</h5>
                        <p class="mb-0">Try adjusting your search criteria or browse documents by department.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let searchTimeout;

        function debounceSearch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                submitFilterForm();
            }, 500);
        }

        function submitFilterForm() {
            document.getElementById('filterForm').submit();
        }

        // Add smooth scrolling and enhanced interactions
        document.addEventListener('DOMContentLoaded', function() {
            // Animate cards on scroll
            const observerOptions = {
                threshold: 0.1,
                rootMargin: '0px 0px -50px 0px'
            };

            const observer = new IntersectionObserver(function(entries) {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.opacity = '1';
                        entry.target.style.transform = 'translateY(0)';
                    }
                });
            }, observerOptions);

            // Observe all document cards
            document.querySelectorAll('.document-card').forEach(card => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(30px)';
                card.style.transition = 'all 0.6s ease';
                observer.observe(card);
            });

            // Enhanced form interactions
            const formInputs = document.querySelectorAll('.form-control, .form-select');
            formInputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'translateY(-2px)';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'translateY(0)';
                });
            });
        });
    </script>
</body>
</html>