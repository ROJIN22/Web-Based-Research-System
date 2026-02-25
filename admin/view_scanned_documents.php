<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once '../db/database.php';

// Mark page as visited for navigation tracking
require_once '../includes/page_visit_tracker.php';
$pageTracker = new PageVisitTracker($conn);
$pageTracker->markPageVisited($_SESSION['user_id'], 'scanned_documents', 'admin');

// Update session activity
if (isset($_SESSION['user_id'])) {
    require_once '../includes/session_tracker.php';
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get search query and department filter
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$selected_dept = isset($_GET['dept']) ? intval($_GET['dept']) : 0;

// Get all departments for dropdown
$dept_stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Build the SQL query with optional filters
$sql = "
    SELECT DISTINCT d.*, rg.group_name, rg.research_title, rg.id as group_id,
           CONCAT(leader.first_name, ' ', leader.last_name) as group_leader_name,
           leader.email as group_leader_email,
           leader.id as group_leader_id,
           COALESCE(d.status, 'pending') as status,
           COUNT(d.id) OVER (PARTITION BY rg.id) as group_document_count,
           dept.id as department_id, dept.name as department_name
    FROM documents d
    INNER JOIN research_groups rg ON d.group_id = rg.id
    INNER JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    INNER JOIN users leader ON gm.user_id = leader.id
    LEFT JOIN departments dept ON rg.department_id = dept.id
    WHERE d.submission_type = 'scanned'
";

$params = [];

// Add search filter if provided
if ($search_query) {
    $sql .= " AND (rg.group_name LIKE ? OR rg.research_title LIKE ? OR 
              d.document_type LIKE ? OR leader.first_name LIKE ? OR 
              leader.last_name LIKE ? OR dept.name LIKE ?)"; 
    $search_param = '%' . $search_query . '%';
    $params = array_merge($params, [$search_param, $search_param, $search_param, 
                                  $search_param, $search_param, $search_param]);
}

// Add department filter if selected
if ($selected_dept) {
    $sql .= " AND dept.id = ?";
    $params[] = $selected_dept;
}

$sql .= " ORDER BY rg.group_name ASC, d.document_type ASC, d.submission_date DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$all_documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group documents by research group
$grouped_documents = [];
foreach ($all_documents as $doc) {
    $group_id = $doc['group_id'];
    if (!isset($grouped_documents[$group_id])) {
        $grouped_documents[$group_id] = [
            'group_info' => [
                'id' => $group_id,
                'name' => $doc['group_name'],
                'research_title' => $doc['research_title'],
                'leader_name' => $doc['group_leader_name'],
                'leader_email' => $doc['group_leader_email'],
                'leader_id' => $doc['group_leader_id'],
                'document_count' => $doc['group_document_count'],
                'department_id' => $doc['department_id'],
                'department_name' => $doc['department_name']
            ],
            'documents' => []
        ];
    }
    $grouped_documents[$group_id]['documents'][] = $doc;
}

// Calculate overall statistics
$total_documents = count($all_documents);
$total_groups = count($grouped_documents);
$pending_docs = count(array_filter($all_documents, fn($d) => ($d['status'] ?? 'pending') === 'pending'));
$approved_docs = count(array_filter($all_documents, fn($d) => ($d['status'] ?? 'pending') === 'approved'));
$rejected_docs = count(array_filter($all_documents, fn($d) => ($d['status'] ?? 'pending') === 'rejected'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scanned Documents by Groups</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-blue: #60a5fa;
            --primary-yellow: #fbbf24;
            --secondary-yellow: #fcd34d;
            --light-yellow:rgb(255, 255, 255);
            --accent-yellow: #f59e0b;
            --pure-white: #ffffff;
            --off-white: #f8fafc;
            --light-gray: #f1f5f9;
            --medium-gray: #64748b;
            --dark-gray: #1e293b;
            --border-gray: #e2e8f0;
            --success-color: #10b981;
            --danger-color: #ef4444;
            --warning-color: #f59e0b;
            --shadow-sm: 0 2px 4px rgba(30, 64, 175, 0.1);
            --shadow-md: 0 4px 12px rgba(30, 64, 175, 0.15);
            --shadow-lg: 0 8px 25px rgba(30, 64, 175, 0.2);
            --border-radius: 16px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--light-yellow) 100%);
            color: var(--dark-gray);
            min-height: 100vh;
            padding: 2rem 0;
        }

        .main-container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.875rem 1.5rem;
            background: var(--pure-white);
            color: var(--primary-blue);
            text-decoration: none;
            border-radius: var(--border-radius);
            font-weight: 600;
            box-shadow: var(--shadow-md);
            border: 2px solid var(--primary-yellow);
            margin-bottom: 2rem;
            transition: var(--transition);
        }

        .back-button:hover {
            background: var(--primary-yellow);
            color: var(--dark-gray);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .header-section {
            background: linear-gradient(135deg, var(--pure-white), var(--off-white));
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-lg);
            padding: 2.5rem;
            margin-bottom: 2rem;
            border: 2px solid var(--light-blue);
            position: relative;
            overflow: hidden;
        }

        .header-section::before {
            content: '';
            position: absolute;
            top: -50px;
            right: -50px;
            width: 150px;
            height: 150px;
            background: var(--primary-yellow);
            border-radius: 50%;
            opacity: 0.1;
        }

        .header-title {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }

        .header-subtitle {
            color: var(--medium-gray);
            font-size: 1.2rem;
            font-weight: 500;
        }

      

        .header-section::before {
            content: '';
            position: absolute;
            top: -50px;
           
        }
        
        /* Add styles for search and filter components */
        .filter-container {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin-top: 1.5rem;
            align-items: center;
        }
        
        .search-input-group {
            flex: 1;
            min-width: 300px;
            position: relative;
        }
        
        .search-input {
            width: 100%;
            padding: 0.875rem 1rem 0.875rem 3rem;
            border: 2px solid var(--border-gray);
            border-radius: var(--border-radius);
            font-size: 1rem;
            transition: var(--transition);
            background: var(--pure-white);
        }
        
        .search-input:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.2);
            outline: none;
        }
        
        .search-icon {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--medium-gray);
        }
        
        .filter-select {
            min-width: 200px;
            padding: 0.875rem 1rem;
            border: 2px solid var(--border-gray);
            border-radius: var(--border-radius);
            font-size: 1rem;
            background: var(--pure-white);
            transition: var(--transition);
        }
        
        .filter-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.2);
            outline: none;
        }
        
        .filter-button {
            padding: 0.875rem 1.5rem;
            background: var(--primary-blue);
            color: var(--pure-white);
            border: none;
            border-radius: var(--border-radius);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .filter-button:hover {
            background: var(--secondary-blue);
            transform: translateY(-2px);
        }
        
        .filter-reset {
            padding: 0.875rem 1.5rem;
            background: var(--light-gray);
            color: var(--dark-gray);
            border: 1px solid var(--border-gray);
            border-radius: var(--border-radius);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .filter-reset:hover {
            background: var(--border-gray);
        }
        
        .filter-info {
            background: var(--light-blue);
            border-left: 4px solid var(--primary-blue);
            padding: 1rem 1.5rem;
            border-radius: 0 var(--border-radius) var(--border-radius) 0;
            margin-top: 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .filter-info-text {
            font-weight: 500;
        }
        
        .filter-badge {
            background: var(--primary-blue);
            color: var(--pure-white);
            padding: 0.25rem 0.75rem;
            border-radius: 50px;
            font-size: 0.875rem;
            font-weight: 600;
            margin-left: 0.5rem;
        }

        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-top: 2rem;
        }

        .stat-card {
            background: linear-gradient(135deg, var(--pure-white), var(--off-white));
            border-radius: var(--border-radius);
            padding: 2rem;
            box-shadow: var(--shadow-md);
            text-align: center;
            transition: var(--transition);
            border: 2px solid transparent;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .stat-card.groups { 
            border-color: var(--primary-blue);
            background: linear-gradient(135deg, var(--light-blue), var(--pure-white));
        }
        .stat-card.total { 
            border-color: var(--medium-gray);
            background: linear-gradient(135deg, var(--light-gray), var(--pure-white));
        }
        .stat-card.pending { 
            border-color: var(--primary-yellow);
            background: linear-gradient(135deg, var(--light-yellow), var(--pure-white));
        }
        .stat-card.approved { 
            border-color: var(--success-color);
            background: linear-gradient(135deg, #ecfdf5, var(--pure-white));
        }
        .stat-card.rejected { 
            border-color: var(--danger-color);
            background: linear-gradient(135deg, #fef2f2, var(--pure-white));
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: var(--medium-gray);
            font-size: 0.9rem;
            text-transform: uppercase;
            font-weight: 600;
            letter-spacing: 0.5px;
        }

        .group-container {
            background: linear-gradient(135deg, var(--pure-white), var(--off-white));
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-lg);
            margin-bottom: 2rem;
            border: 2px solid var(--light-blue);
            overflow: hidden;
        }

        .group-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--pure-white);
            padding: 2rem;
            position: relative;
            overflow: hidden;
        }

        .group-proposal-actions {
            position: absolute;
            top: 1rem;
            right: 1rem;
            display: flex;
            gap: 0.5rem;
            z-index: 10;
        }

        .btn-proposal {
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.85rem;
            border: none;
            transition: var(--transition);
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }

        .btn-proposal-approve {
            background: rgba(16, 185, 129, 0.9);
            color: white;
        }

        .btn-proposal-approve:hover {
            background: var(--success-color);
            transform: translateY(-2px);
        }

        .btn-proposal-reject {
            background: rgba(239, 68, 68, 0.9);
            color: white;
        }

        .btn-proposal-reject:hover {
            background: var(--danger-color);
            transform: translateY(-2px);
        }

        .group-header::before {
            content: '';
            position: absolute;
            top: -30px;
            right: -30px;
            width: 100px;
            height: 100px;
            background: var(--primary-yellow);
            border-radius: 50%;
            opacity: 0.2;
        }

        .group-title {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .group-research-title {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-bottom: 1rem;
            font-style: italic;
        }

        .group-leader-info {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            padding: 1rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .leader-avatar {
            width: 50px;
            height: 50px;
            background: var(--primary-yellow);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            color: var(--dark-gray);
            font-size: 1.2rem;
        }

        .leader-details h6 {
            margin: 0;
            font-weight: 600;
        }

        .leader-details small {
            opacity: 0.8;
        }

        .documents-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            padding: 2rem;
        }

        .document-card {
            border: 2px solid var(--border-gray);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-sm);
            transition: var(--transition);
            background: var(--pure-white);
            overflow: hidden;
        }

        .document-card:hover {
            transform: translateY(-5px);
            border-color: var(--primary-yellow);
            box-shadow: var(--shadow-md);
        }

        .document-header {
            background: linear-gradient(135deg, var(--light-blue), var(--pure-white));
            padding: 1.5rem;
            border-bottom: 2px solid var(--border-gray);
        }

        .document-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .status-badge {
            padding: 0.3rem 0.8rem;
            border-radius: var(--border-radius);
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-pending { 
            background: var(--light-yellow); 
            color: var(--accent-yellow);
            border: 1px solid var(--primary-yellow);
        }
        .status-approved { 
            background: #ecfdf5; 
            color: var(--success-color);
            border: 1px solid var(--success-color);
        }
        .status-rejected { 
            background: #fef2f2; 
            color: var(--danger-color);
            border: 1px solid var(--danger-color);
        }

        .document-body {
            padding: 1.5rem;
        }

        .document-info {
            margin-bottom: 1rem;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            font-size: 0.9rem;
        }

        .info-label {
            font-weight: 600;
            color: var(--medium-gray);
        }

        .action-btn {
            padding: 0.75rem 1.5rem;
            border-radius: var(--border-radius);
            font-weight: 600;
            width: 100%;
            text-align: center;
            border: none;
            transition: var(--transition);
            text-decoration: none;
            display: inline-block;
            margin-bottom: 0.5rem;
        }

        .btn-view {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-blue));
            color: var(--pure-white);
        }

        .btn-view:hover {
            background: linear-gradient(135deg, var(--accent-blue), var(--primary-blue));
            transform: translateY(-2px);
            color: var(--pure-white);
        }

        .btn-approve {
            background: linear-gradient(135deg, var(--success-color), #22c55e);
            color: var(--pure-white);
        }

        .btn-approve:hover {
            background: linear-gradient(135deg, #22c55e, var(--success-color));
            transform: translateY(-2px);
        }

        .btn-reject {
            background: linear-gradient(135deg, var(--danger-color), #f87171);
            color: var(--pure-white);
        }

        .btn-reject:hover {
            background: linear-gradient(135deg, #f87171, var(--danger-color));
            transform: translateY(-2px);
        }

        .empty-state {
            text-align: center;
            padding: 4rem;
            color: var(--medium-gray);
        }

        .empty-state i {
            color: var(--primary-blue);
            margin-bottom: 1rem;
        }

        .scanned-badge {
            background: linear-gradient(135deg, var(--primary-yellow), var(--secondary-yellow));
            color: var(--dark-gray);
            padding: 0.3rem 0.6rem;
            border-radius: var(--border-radius);
            font-size: 0.7rem;
            font-weight: 700;
            margin-left: 0.5rem;
        }

        @media (max-width: 768px) {
            .documents-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }

            .group-leader-info {
                flex-direction: column;
                text-align: center;
            }
            
            
        }
    </style>
</head>
<body>
    <div class="main-container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>

        <div class="header-section">
            <h1 class="mb-2">Scanned Documents by Research Groups</h1>
            <p class="text-muted mb-4">Review and manage all scanned documents submitted by research groups.</p>
            
            <!-- Add search and filter form -->
            <form action="" method="GET" class="filter-container" id="filterForm">
                <div class="search-input-group">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" name="search" class="search-input" placeholder="Search by group name, research title, document type..." value="<?php echo htmlspecialchars($search_query); ?>" oninput="debounceSearch();">
                </div>
                
                <select name="dept" class="filter-select" onchange="submitFilterForm();">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?php echo $dept['id']; ?>" <?php echo $selected_dept == $dept['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($dept['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <?php if ($search_query || $selected_dept): ?>
                    <a href="view_scanned_documents.php" class="filter-reset">
                        <i class="fas fa-times me-2"></i> Reset
                    </a>
                <?php endif; ?>
            </form>
            
            <?php if ($search_query || $selected_dept): ?>
                <div class="filter-info">
                    <div class="filter-info-text">
                        <i class="fas fa-info-circle me-2"></i>
                        Showing filtered results
                        <?php if ($search_query): ?>
                            <span class="filter-badge">Search: <?php echo htmlspecialchars($search_query); ?></span>
                        <?php endif; ?>
                        <?php if ($selected_dept): ?>
                            <?php foreach ($departments as $dept): ?>
                                <?php if ($dept['id'] == $selected_dept): ?>
                                    <span class="filter-badge">Department: <?php echo htmlspecialchars($dept['name']); ?></span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div>
                        <strong><?php echo count($grouped_documents); ?></strong> groups with
                        <strong><?php echo $total_documents; ?></strong> documents found
                    </div>
                </div>
            <?php endif; ?>
            
            
    </style>
</head>
<body>
    

        <div class="header-section">
            <h1 class="header-title">
                <i class="fas fa-users me-2"></i>
                Scanned Documents by Groups
                <span class="scanned-badge">GROUP VIEW</span>
            </h1>
            <p class="header-subtitle">Review and manage scanned PDF documents organized by research groups and their leaders</p>
            
            <div class="stats-container">
                <div class="stat-card groups">
                    <div class="stat-number"><?php echo $total_groups; ?></div>
                    <div class="stat-label">Research Groups</div>
                </div>
                <div class="stat-card total">
                    <div class="stat-number"><?php echo $total_documents; ?></div>
                    <div class="stat-label">Total Documents</div>
                </div>
                <div class="stat-card pending">
                    <div class="stat-number"><?php echo $pending_docs; ?></div>
                    <div class="stat-label">Pending</div>
                </div>
                <div class="stat-card approved">
                    <div class="stat-number"><?php echo $approved_docs; ?></div>
                    <div class="stat-label">Approved</div>
                </div>
                <div class="stat-card rejected">
                    <div class="stat-number"><?php echo $rejected_docs; ?></div>
                    <div class="stat-label">Rejected</div>
                </div>
            </div>
        </div>

        <?php if ($grouped_documents): ?>
            <?php foreach ($grouped_documents as $group_data): ?>
                <div class="group-container">
                    <div class="group-header">
                        <!-- Group Proposal Phase Approval Buttons - Only for Admin -->
                        <div class="group-proposal-actions">
                            <?php 
                            // Check if this group's proposal has already been approved/rejected
                            $group_status = 'pending'; // You might want to add this to your database query
                            if ($group_status === 'pending'): 
                            ?>
                                <button class="btn-proposal btn-proposal-approve" 
                                        onclick="updateGroupProposalStatus(<?php echo $group_data['group_info']['id']; ?>, 'approved')">
                                    <i class="fas fa-check"></i>Approve Proposal
                                </button>
                                <button class="btn-proposal btn-proposal-reject" 
                                        onclick="updateGroupProposalStatus(<?php echo $group_data['group_info']['id']; ?>, 'rejected')">
                                    <i class="fas fa-times"></i>Reject Proposal
                                </button>
                            <?php else: ?>
                                <span class="badge bg-<?php echo $group_status === 'approved' ? 'success' : 'danger'; ?> fs-6">
                                    Proposal <?php echo ucfirst($group_status); ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="group-title">
                            <i class="fas fa-users me-2"></i>
                            <?php echo htmlspecialchars($group_data['group_info']['name']); ?>
                            <span class="badge bg-light text-dark ms-2">
                                <?php echo count($group_data['documents']); ?> Documents
                            </span>
                        </div>
                        <div class="group-research-title">
                            <?php echo htmlspecialchars($group_data['group_info']['research_title'] ?? 'No research title specified'); ?>
                        </div>
                        <div class="group-leader-info">
                            <div class="leader-avatar">
                                <?php 
                                $leader_name = $group_data['group_info']['leader_name'] ?? 'No Leader';
                                if ($leader_name && $leader_name !== 'No Leader') {
                                    $name_parts = explode(' ', $leader_name);
                                    echo strtoupper(substr($name_parts[0], 0, 1) . (isset($name_parts[1]) ? substr($name_parts[1], 0, 1) : ''));
                                } else {
                                    echo 'NL'; // No Leader initials
                                }
                                ?>
                            </div>
                            <div class="leader-details">
                                <h6><i class="fas fa-crown me-1"></i> Group Leader</h6>
                                <div><?php echo htmlspecialchars($group_data['group_info']['leader_name'] ?? 'No leader assigned'); ?></div>
                                <small><?php echo htmlspecialchars($group_data['group_info']['leader_email'] ?? 'No email available'); ?></small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="documents-grid">
                        <?php foreach ($group_data['documents'] as $doc): ?>
                            <div class="document-card">
                                <div class="document-header">
                                    <div class="document-title">
                                        <i class="fas fa-file-pdf text-danger"></i>
                                        <?php echo htmlspecialchars($doc['title'] ?? 'Untitled Document'); ?>
                                        <span class="scanned-badge">SCANNED</span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="status-badge status-<?php echo $doc['status'] ?? 'pending'; ?>">
                                            <?php 
                                            $status = $doc['status'] ?? 'pending';
                                            if ($status === 'approved') {
                                                echo 'Approved by Subject Teacher';
                                            } else {
                                                echo ucfirst($status);
                                            }
                                            ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="document-body">
                                    <div class="document-info">
                                        <div class="info-row">
                                            <span class="info-label">Document Type:</span>
                                            <span><?php echo htmlspecialchars($doc['document_type'] ?? 'Unknown'); ?></span>
                                        </div>
                                        <div class="info-row">
                                            <span class="info-label">Date Submitted:</span>
                                            <span><?php echo $doc['submission_date'] ? date('M d, Y', strtotime($doc['submission_date'])) : 'N/A'; ?></span>
                                        </div>
                                        <?php if (!empty($doc['original_filename'])): ?>
                                            <div class="info-row">
                                                <span class="info-label">Original Filename:</span>
                                                <span><?php echo htmlspecialchars($doc['original_filename']); ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($doc['file_size'])): ?>
                                            <div class="info-row">
                                                <span class="info-label">File Size:</span>
                                                <span><?php echo number_format($doc['file_size'] / 1024 / 1024, 2); ?> MB</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (($doc['status'] ?? 'pending') === 'approved'): ?>
                                            <div class="info-row">
                                                <span class="info-label">Approved By:</span>
                                                <span>Subject Teacher</span>
                                            </div>
                                        <?php elseif (($doc['status'] ?? 'pending') === 'pending'): ?>
                                            <div class="info-row">
                                                <span class="info-label">Status:</span>
                                                <span>PENDING</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($doc['approved_date']) && ($doc['status'] ?? 'pending') === 'approved'): ?>
                                            <div class="info-row">
                                                <span class="info-label">Approved Date:</span>
                                                <span><?php echo date('M d, Y', strtotime($doc['approved_date'])); ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if (!empty($doc['file_path']) && file_exists($doc['file_path'])): ?>
                                        <a href="../<?php echo htmlspecialchars($doc['file_path']); ?>" 
                                           class="action-btn btn-view" target="_blank">
                                            <i class="fas fa-file-pdf me-2"></i>View Documents
                                        </a>
                                    <?php else: ?>
                                        <div class="action-btn" style="background: #f1f5f9; color: #64748b; cursor: not-allowed;">
                                            <i class="fas fa-exclamation-triangle me-2"></i>File not available
                                        </div>
                                    <?php endif; ?>
                                    
                                    <!-- Remove individual document approval buttons -->
                                    <!-- Individual documents don't need approval - only the group proposal needs approval -->
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="group-container">
                <div class="empty-state">
                    <i class="fas fa-folder-open fa-4x"></i>
                    <h3>No Scanned Documents Found</h3>
                    <p>No scanned documents have been submitted by any research groups yet.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Checklist Approval Modal -->
    <div class="modal fade" id="checklistApprovalModal" tabindex="-1" aria-labelledby="checklistApprovalModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius: var(--border-radius); border: none; box-shadow: var(--shadow-lg);">
                <div class="modal-header" style="background: linear-gradient(135deg, var(--success-color), #22c55e); color: white; border-radius: var(--border-radius) var(--border-radius) 0 0;">
                    <h5 class="modal-title" id="checklistApprovalModalLabel">
                        <i class="fas fa-check-circle me-2"></i>Document & Checklist Approved
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="padding: 2rem;">
                    <div class="text-center mb-3">
                        <div class="success-icon" style="width: 80px; height: 80px; background: linear-gradient(135deg, var(--success-color), #22c55e); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1rem;">
                            <i class="fas fa-check" style="font-size: 2rem; color: white;"></i>
                        </div>
                        <h4 style="color: var(--success-color); margin-bottom: 1rem;">Approval Successful!</h4>
                    </div>
                    
                    <div class="approval-details" style="background: var(--light-gray); padding: 1.5rem; border-radius: var(--border-radius); margin-bottom: 1rem;">
                        <h6 style="color: var(--dark-gray); margin-bottom: 1rem;"><i class="fas fa-file-pdf me-2"></i>Document Approved:</h6>
                        <p id="approvedDocumentTitle" style="font-weight: 600; color: var(--primary-blue); margin-bottom: 1rem;"></p>
                        
                        <h6 style="color: var(--dark-gray); margin-bottom: 1rem;"><i class="fas fa-tasks me-2"></i>Checklist Item Automatically Approved:</h6>
                        <div class="checklist-item" style="background: white; padding: 1rem; border-radius: 8px; border-left: 4px solid var(--success-color);">
                            <i class="fas fa-check-circle text-success me-2"></i>
                            <span id="approvedChecklistItem" style="font-weight: 500;"></span>
                        </div>
                    </div>
                    
                    <div class="alert alert-info" style="border-radius: var(--border-radius); border: none; background: var(--light-blue);">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Note:</strong> The corresponding checklist item has been automatically marked as completed for this research group.
                    </div>
                </div>
                <div class="modal-footer" style="border-top: 1px solid var(--border-gray); padding: 1rem 2rem;">
                    <button type="button" class="btn" data-bs-dismiss="modal" style="background: linear-gradient(135deg, var(--primary-blue), var(--accent-blue)); color: white; padding: 0.75rem 2rem; border-radius: var(--border-radius); border: none; font-weight: 600;">
                        <i class="fas fa-thumbs-up me-2"></i>Great!
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateDocumentStatus(documentId, status) {
            if (confirm(`Are you sure you want to ${status} this document?`)) {
                // Get document details before approval for the modal
                const documentCard = event.target.closest('.document-card');
                
                // More robust way to get document title and type
                const documentTitleElement = documentCard.querySelector('.document-title');
                const documentTitle = documentTitleElement ? documentTitleElement.textContent.trim().replace('SCANNED', '').trim() : 'Unknown Document';
                
                // Find the document type more reliably
                const infoRows = documentCard.querySelectorAll('.info-row');
                let documentType = 'Unknown Type';
                
                infoRows.forEach(row => {
                    const label = row.querySelector('.info-label');
                    if (label && label.textContent.includes('Document Type:')) {
                        const typeSpan = row.querySelector('span:last-child');
                        if (typeSpan) {
                            documentType = typeSpan.textContent.trim();
                        }
                    }
                });
                
                console.log('Document Title:', documentTitle); // Debug log
                console.log('Document Type:', documentType);   // Debug log
                
                fetch('update_document_status.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `document_id=${documentId}&status=${status}`
                })
                .then(response => response.json())
                .then(data => {
                    console.log('Server response:', data); // Debug log
                    if (data.success) {
                        if (status === 'approved') {
                            // Show the checklist approval modal
                            const titleElement = document.getElementById('approvedDocumentTitle');
                            const typeElement = document.getElementById('approvedChecklistItem');
                            
                            if (titleElement) titleElement.textContent = documentTitle;
                            if (typeElement) typeElement.textContent = documentType;
                            
                            const modalElement = document.getElementById('checklistApprovalModal');
                            if (modalElement) {
                                const modal = new bootstrap.Modal(modalElement);
                                modal.show();
                                
                                // Reload page after modal is closed
                                modalElement.addEventListener('hidden.bs.modal', function () {
                                    location.reload();
                                }, { once: true }); // Use once: true to prevent multiple listeners
                            } else {
                                console.error('Modal element not found');
                                location.reload(); // Fallback
                            }
                        } else {
                            location.reload();
                        }
                    } else {
                        alert('Error updating document status: ' + (data.message || 'Unknown error'));
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error updating document status');
                });
            }
        }

        function updateGroupProposalStatus(groupId, status) {
            const actionText = status === 'approved' ? 'approve' : 'reject';
            const confirmMessage = `Are you sure you want to ${actionText} this entire group's proposal?\n\nThis will ${actionText} all documents in this group as a complete proposal package.`;
            
            if (confirm(confirmMessage)) {
                fetch('update_group_proposal_status.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `group_id=${groupId}&proposal_status=${status}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert(`Group proposal ${status} successfully!\n\nAll documents in this group have been ${status}.`);
                        location.reload();
                    } else {
                        alert('Error updating group proposal status: ' + (data.message || 'Unknown error'));
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error updating group proposal status');
                });
            }
        }

        // Function to automatically submit the filter form
        function submitFilterForm() {
            document.getElementById('filterForm').submit();
        }

        // Debounce function for search input
        let searchTimeout;
        function debounceSearch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                submitFilterForm();
            }, 500); // Wait 500ms after user stops typing
        }
    </script>
</body>
</html>