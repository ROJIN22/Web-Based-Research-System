<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get search query
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// Get all departments with document counts
$stmt = $conn->query("
    SELECT d.id, d.name, COUNT(doc.id) as doc_count
    FROM departments d
    LEFT JOIN research_groups rg ON d.id = rg.department_id
    LEFT JOIN documents doc ON rg.id = doc.group_id AND doc.status = 'approved'
    GROUP BY d.id, d.name
    ORDER BY d.name
");
$departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected department
$selected_dept = isset($_GET['dept']) ? intval($_GET['dept']) : 0;
$selected_dept_name = '';

// Get approved documents for the selected department with more details
$documents = [];
if ($selected_dept || $search_query) {
    if ($selected_dept) {
        // Get department name
        $stmt = $conn->prepare("SELECT name FROM departments WHERE id = ?");
        $stmt->execute([$selected_dept]);
        $selected_dept_name = $stmt->fetchColumn();
    }
    
    // Build query based on search or department filter
    $sql = "
        SELECT 
            d.id,
            d.drive_link, 
            d.document_type, 
            d.created_at,
            d.approved_at,
            u.full_name as student_name,
            u.email as student_email,
            rg.group_name,
            rg.research_title,
            dept.name as department_name
        FROM documents d
        JOIN users u ON d.user_id = u.id
        JOIN research_groups rg ON d.group_id = rg.id
        JOIN departments dept ON rg.department_id = dept.id
        WHERE d.status = 'approved'
    ";
    
    $params = [];
    
    if ($selected_dept) {
        $sql .= " AND rg.department_id = ?";
        $params[] = $selected_dept;
    }
    
    if ($search_query) {
        $sql .= " AND (rg.research_title LIKE ? OR rg.group_name LIKE ? OR d.document_type LIKE ? OR dept.name LIKE ?)";
        $search_param = '%' . $search_query . '%';
        $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
    }
    
    $sql .= " ORDER BY d.approved_at DESC, u.full_name";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get document type icon
function getDocumentIcon($type) {
    $icons = [
        'Research Proposal' => 'fas fa-lightbulb',
        'Thesis' => 'fas fa-graduation-cap',
        'Research Paper' => 'fas fa-file-alt',
        'Project Report' => 'fas fa-clipboard-list',
        'Literature Review' => 'fas fa-book-open',
        'Data Analysis' => 'fas fa-chart-bar',
        'Presentation' => 'fas fa-presentation',
        'Other' => 'fas fa-file'
    ];
    return $icons[$type] ?? 'fas fa-file';
}

// Function to format file ID from Google Drive link
function extractFileId($driveLink) {
    if ($driveLink && preg_match('/\/file\/d\/([a-zA-Z0-9-_]+)/', $driveLink, $matches)) {
        return $matches[1];
    }
    return null;
}

// Function to create preview URL
function createPreviewUrl($driveLink) {
    $fileId = extractFileId($driveLink);
    if ($fileId) {
        return "https://drive.google.com/file/d/{$fileId}/preview";
    }
    return $driveLink;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Department Documents - Research Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-color: #e5e7eb;
            --success-green: #10b981;
            --warning-orange: #f59e0b;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--white) 50%, var(--light-yellow) 100%);
            min-height: 100vh;
            color: var(--text-dark);
            line-height: 1.6;
        }

        .header-section {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--white);
            padding: 2rem 0;
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }

        .header-section::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            transform: rotate(45deg);
            animation: shimmer 3s infinite;
        }

        @keyframes shimmer {
            0% { transform: translateX(-100%) rotate(45deg); }
            100% { transform: translateX(100%) rotate(45deg); }
        }

        .main-content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 1rem;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: rgba(255, 255, 255, 0.2);
            border: 2px solid rgba(255, 255, 255, 0.3);
            color: var(--white);
            text-decoration: none;
            border-radius: 50px;
            font-weight: 500;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .back-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            color: var(--white);
            transform: translateY(-2px);
        }

        .search-section {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            border: 1px solid var(--border-color);
            position: relative;
            overflow: hidden;
        }

        .search-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow));
        }

        .search-form {
            display: flex;
            gap: 1rem;
            align-items: end;
            flex-wrap: wrap;
        }

        .search-input-group {
            flex: 1;
            min-width: 300px;
        }

        .search-input {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .search-btn {
            padding: 0.75rem 2rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--white);
            border: none;
            border-radius: 10px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .search-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(37, 99, 235, 0.4);
        }

        .clear-btn {
            padding: 0.75rem 1.5rem;
            background: var(--white);
            color: var(--text-light);
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .clear-btn:hover {
            border-color: var(--accent-yellow);
            color: var(--accent-yellow);
        }

        .department-selector {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            border: 1px solid var(--border-color);
            position: relative;
            overflow: hidden;
        }

        .department-selector::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow));
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .section-title i {
            color: var(--primary-blue);
        }

        .department-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1rem;
        }

        .dept-card {
            background: var(--light-gray);
            border: 2px solid var(--border-color);
            border-radius: 15px;
            padding: 1.5rem;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            color: inherit;
            position: relative;
            overflow: hidden;
        }

        .dept-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, transparent, rgba(37, 99, 235, 0.05));
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .dept-card:hover {
            border-color: var(--primary-blue);
            transform: translateY(-5px);
            box-shadow: 0 15px 30px -5px rgba(37, 99, 235, 0.2);
            color: inherit;
            text-decoration: none;
        }

        .dept-card:hover::before {
            opacity: 1;
        }

        .dept-card.active {
            border-color: var(--accent-yellow);
            background: linear-gradient(135deg, var(--light-yellow), var(--white));
            box-shadow: 0 10px 20px -5px rgba(251, 191, 36, 0.3);
        }

        .dept-card-content {
            position: relative;
            z-index: 1;
        }

        .dept-name {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }

        .dept-count {
            color: var(--text-light);
            font-size: 0.875rem;
        }

        .dept-icon {
            color: var(--primary-blue);
            font-size: 2rem;
        }

        .document-card {
            background: var(--white);
            border-radius: 20px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            border: 1px solid var(--border-color);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .document-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow));
        }

        .document-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.15);
        }

        .document-header {
            display: flex;
            align-items: center;
            margin-bottom: 1.5rem;
            gap: 1rem;
        }

        .document-icon {
            font-size: 2.5rem;
            color: var(--primary-blue);
            background: var(--light-blue);
            padding: 1rem;
            border-radius: 15px;
        }

        .document-title {
            color: var(--text-dark);
            margin: 0;
            font-weight: 600;
            font-size: 1.25rem;
        }

        .document-subtitle {
            color: var(--text-light);
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }

        .research-info {
            background: linear-gradient(135deg, var(--light-blue), var(--light-yellow));
            padding: 1.5rem;
            border-radius: 15px;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--primary-blue);
        }

        .research-title {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }

        .research-group {
            color: var(--text-light);
            font-size: 0.875rem;
        }

        .document-meta {
            background: var(--light-gray);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .meta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .meta-icon {
            color: var(--primary-blue);
            width: 20px;
            text-align: center;
        }

        .meta-label {
            font-weight: 600;
            color: var(--text-dark);
            min-width: 100px;
        }

        .meta-value {
            color: var(--text-light);
        }

        .meta-value a {
            color: var(--primary-blue);
            text-decoration: none;
        }

        .meta-value a:hover {
            text-decoration: underline;
        }

        .action-buttons {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .btn-view {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: linear-gradient(135deg, var(--accent-yellow), var(--warning-orange));
            color: var(--white);
            text-decoration: none;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            border: none;
        }

        .btn-view:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(251, 191, 36, 0.4);
            color: var(--white);
        }

        .btn-preview {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: linear-gradient(135deg, var(--success-green), #059669);
            color: var(--white);
            border: none;
            border-radius: 10px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .btn-preview:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(16, 185, 129, 0.4);
        }

        .stats-card {
            background: var(--white);
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            border: 1px solid var(--border-color);
        }

        .stats-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }

        .stats-label {
            color: var(--text-light);
            font-weight: 500;
        }

        .no-documents {
            text-align: center;
            padding: 4rem 2rem;
            background: linear-gradient(135deg, var(--light-blue), var(--light-yellow));
            border-radius: 20px;
            border: 2px dashed var(--primary-blue);
        }

        .no-documents i {
            font-size: 4rem;
            color: var(--primary-blue);
            margin-bottom: 1.5rem;
            opacity: 0.7;
        }

        .no-documents h4 {
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .no-documents p {
            color: var(--text-light);
            margin-bottom: 0;
        }

        .modal-content {
            border-radius: 20px;
            border: none;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }

        .modal-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--white);
            border-radius: 20px 20px 0 0;
            border-bottom: none;
        }

        .modal-body iframe {
            width: 100%;
            height: 600px;
            border: none;
            border-radius: 10px;
        }

        .search-highlight {
            background: linear-gradient(135deg, var(--light-yellow), rgba(251, 191, 36, 0.2));
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--accent-yellow);
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 0 0.5rem;
            }

            .search-form {
                flex-direction: column;
                align-items: stretch;
            }

            .search-input-group {
                min-width: auto;
            }

            .department-grid {
                grid-template-columns: 1fr;
            }

            .document-card {
                padding: 1.5rem;
            }

            .document-header {
                flex-direction: column;
                text-align: center;
            }

            .meta-grid {
                grid-template-columns: 1fr;
            }

            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="header-section">
        <div class="container-fluid">
            <div class="main-content">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <div>
                        <h1 class="h2 mb-2">Research Published Repository</h1>
                        <p class="mb-0">Search and browse approved research documents by department</p>
                    </div>
                    <a href="dashboard.php" class="back-btn">
                        <i class="fas fa-arrow-left"></i>
                        Back to Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="container-fluid">
        <div class="main-content">
            <!-- Search Section -->
            <div class="search-section">
                <h3 class="section-title">
                    <i class="fas fa-search"></i>
                    Search Research Published
                </h3>
                
                <form method="GET" class="search-form">
                    <div class="search-input-group">
                        <label for="search" class="form-label fw-semibold">Search by research title, group name, document type, or department:</label>
                        <input type="text" 
                               id="search" 
                               name="search" 
                               class="search-input" 
                               placeholder="Enter keywords to search research published..."
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>
                    <button type="submit" class="search-btn">
                        <i class="fas fa-search me-2"></i>
                        Search
                    </button>
                    <?php if ($search_query || $selected_dept): ?>
                        <a href="?" class="clear-btn">
                            <i class="fas fa-times me-2"></i>
                            Clear
                        </a>
                    <?php endif; ?>
                </form>
                
                <?php if ($search_query): ?>
                    <div class="search-highlight mt-3">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Search Results for:</strong> "<?php echo htmlspecialchars($search_query); ?>"
                        <span class="text-muted ms-2">(<?php echo count($documents); ?> document(s) found)</span>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Department Selection -->
            <?php if (!$search_query): ?>
                <div class="department-selector">
                    <h3 class="section-title">
                        <i class="fas fa-building"></i>
                        Browse by Department
                    </h3>
                    
                    <div class="department-grid">
                        <?php foreach ($departments as $dept): ?>
                            <a href="?dept=<?php echo $dept['id']; ?>" 
                               class="dept-card <?php echo $selected_dept === $dept['id'] ? 'active' : ''; ?>">
                                <div class="dept-card-content">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h5 class="dept-name"><?php echo htmlspecialchars($dept['name']); ?></h5>
                                            <div class="dept-count">
                                                <i class="fas fa-file-alt me-1"></i>
                                                <?php echo $dept['doc_count']; ?> published document(s)
                                            </div>
                                        </div>
                                        <i class="fas fa-folder-open dept-icon"></i>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Documents Display -->
            <?php if ($selected_dept || $search_query): ?>
                <div class="mb-4">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h2 class="section-title">
                                <i class="fas fa-file-alt"></i>
                                <?php if ($search_query): ?>
                                    Search Results
                                <?php else: ?>
                                    Research Published from <?php echo htmlspecialchars($selected_dept_name); ?>
                                <?php endif; ?>
                            </h2>
                        </div>
                        <div class="col-md-4">
                            <div class="stats-card">
                                <div class="stats-number"><?php echo count($documents); ?></div>
                                <div class="stats-label">Published Documents</div>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (empty($documents)): ?>
                    <div class="no-documents">
                        <i class="fas fa-search"></i>
                        <h4>No Documents Found</h4>
                        <?php if ($search_query): ?>
                            <p>No research documents match your search criteria. Try different keywords or browse by department.</p>
                        <?php else: ?>
                            <p>No approved research documents are available for this department yet.</p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($documents as $doc): ?>
                        <div class="document-card">
                            <div class="document-header">
                                <div class="document-icon">
                                    <i class="<?php echo getDocumentIcon($doc['document_type']); ?>"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <h3 class="document-title"><?php echo htmlspecialchars($doc['document_type']); ?></h3>
                                    <div class="document-subtitle">
                                        Uploaded by <strong><?php echo htmlspecialchars($doc['student_name']); ?></strong>
                                        • Published on <?php echo $doc['approved_at'] ? date('F j, Y', strtotime($doc['approved_at'])) : 'Not available'; ?>
                                        • Department: <?php echo htmlspecialchars($doc['department_name']); ?>
                                    </div>
                                </div>
                            </div>
                            
                            <?php if ($doc['research_title']): ?>
                                <div class="research-info">
                                    <div class="research-title">
                                        <i class="fas fa-microscope me-2"></i>
                                        <?php echo htmlspecialchars($doc['research_title']); ?>
                                    </div>
                                    <div class="research-group">
                                        Research Group: <?php echo htmlspecialchars($doc['group_name']); ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <div class="document-meta">
                                <div class="meta-grid">
                                    <div class="meta-item">
                                        <i class="fas fa-file-alt meta-icon"></i>
                                        <span class="meta-label">Document Type:</span>
                                        <span class="meta-value"><strong><?php echo htmlspecialchars($doc['document_type']); ?></strong></span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-user-upload meta-icon"></i>
                                        <span class="meta-label">Uploaded By:</span>
                                        <span class="meta-value"><strong><?php echo htmlspecialchars($doc['student_name']); ?></strong></span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-envelope meta-icon"></i>
                                        <span class="meta-label">Email:</span>
                                        <span class="meta-value">
                                            <a href="mailto:<?php echo htmlspecialchars($doc['student_email']); ?>">
                                                <?php echo htmlspecialchars($doc['student_email']); ?>
                                            </a>
                                        </span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-users meta-icon"></i>
                                        <span class="meta-label">Group:</span>
                                        <span class="meta-value"><?php echo htmlspecialchars($doc['group_name']); ?></span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-building meta-icon"></i>
                                        <span class="meta-label">Department:</span>
                                        <span class="meta-value"><?php echo htmlspecialchars($doc['department_name']); ?></span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-calendar-check meta-icon"></i>
                                        <span class="meta-label">Published:</span>
                                        <span class="meta-value"><?php echo $doc['approved_at'] ? date('F j, Y \\a\\t g:i A', strtotime($doc['approved_at'])) : 'Not available'; ?></span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="action-buttons">
                                <a href="<?php echo htmlspecialchars($doc['drive_link'] ?? ''); ?>" 
                                   target="_blank" 
                                   class="btn-view">
                                    <i class="fab fa-google-drive"></i>
                                    Open in Google Drive
                                </a>
                                
                                <?php if (extractFileId($doc['drive_link'])): ?>
                                    <button type="button" 
                                            class="btn-preview" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#previewModal"
                                            data-preview-url="<?php echo htmlspecialchars(createPreviewUrl($doc['drive_link'])); ?>"
                                            data-document-title="<?php echo htmlspecialchars($doc['document_type'] . ' - ' . $doc['student_name']); ?>">
                                        <i class="fas fa-eye"></i>
                                        Quick Preview
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Preview Modal -->
    <div class="modal fade" id="previewModal" tabindex="-1" aria-labelledby="previewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="previewModalLabel">
                        <i class="fas fa-eye me-2"></i>
                        Document Preview
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2">Loading document preview...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle preview modal
        const previewModal = document.getElementById('previewModal');
        previewModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const previewUrl = button.getAttribute('data-preview-url');
            const documentTitle = button.getAttribute('data-document-title');
            
            const modalTitle = previewModal.querySelector('.modal-title');
            const modalBody = previewModal.querySelector('.modal-body');
            
            modalTitle.innerHTML = `<i class="fas fa-eye me-2"></i>${documentTitle}`;
            
            // Create iframe for preview
            const iframe = document.createElement('iframe');
            iframe.src = previewUrl;
            iframe.onload = function() {
                const spinner = modalBody.querySelector('.spinner-border');
                if (spinner && spinner.parentElement) {
                    spinner.parentElement.style.display = 'none';
                }
            };
            
            modalBody.innerHTML = `
                <div class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading document preview...</p>
                </div>
            `;
            modalBody.appendChild(iframe);
        });

        // Clear modal content when closed
        previewModal.addEventListener('hidden.bs.modal', function (event) {
            const modalBody = previewModal.querySelector('.modal-body');
            modalBody.innerHTML = `
                <div class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading document preview...</p>
                </div>
            `;
        });

        // Auto-focus search input
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('search');
            if (searchInput && !searchInput.value) {
                searchInput.focus();
            }
        });
    </script>
</body>
</html>