<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get filter parameters
$selected_department = isset($_GET['department']) ? $_GET['department'] : '';
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';

// Fetch departments for dropdown
$dept_stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Build the main query with filters
$query = "
    SELECT 
        ia.*,
        rg.group_name,
        rg.research_title as group_research_title,
        rg.department_id,
        rg.research_type,
        d.name as department_name,
        u_member.full_name as member_name,
        u_member.email as member_email,
        u_panelist.full_name as panelist_name,
        u_panelist.email as panelist_email
    FROM individual_assessments ia
    JOIN research_groups rg ON ia.group_id = rg.id
    LEFT JOIN departments d ON rg.department_id = d.id
    JOIN users u_member ON ia.member_id = u_member.id
    JOIN users u_panelist ON ia.panelist_id = u_panelist.id
    WHERE 1=1
";

$params = [];

// Add department filter
if ($selected_department) {
    $query .= " AND rg.department_id = ?";
    $params[] = $selected_department;
}

// Add search filter
if ($search_query) {
    $query .= " AND (rg.group_name LIKE ? OR rg.research_title LIKE ? OR u_member.full_name LIKE ? OR u_panelist.full_name LIKE ? OR d.name LIKE ?)";
    $search_param = "%$search_query%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$query .= " ORDER BY ia.created_at DESC";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$assessments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group assessments by group for better organization
$grouped_assessments = [];
foreach ($assessments as $assessment) {
    $group_id = $assessment['group_id'];
    if (!isset($grouped_assessments[$group_id])) {
        $grouped_assessments[$group_id] = [
            'group_info' => [
                'group_name' => $assessment['group_name'],
                'research_title' => $assessment['group_research_title'],
                'department_name' => $assessment['department_name']
            ],
            'assessments' => [],
            'members' => []
        ];
        
        // Get group members
        $member_stmt = $conn->prepare("
            SELECT u.full_name, u.email 
            FROM users u 
            JOIN group_members gm ON u.id = gm.user_id 
            WHERE gm.group_id = ?
        ");
        $member_stmt->execute([$group_id]);
        $grouped_assessments[$group_id]['members'] = $member_stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $grouped_assessments[$group_id]['assessments'][] = $assessment;
}

// Define criteria for reference based on research type
$all_criteria = [
    'MIXED METHOD RESEARCH' => [
        1 => [
            'name' => 'Knowledge and Understanding',
            'excellent' => 'The researcher demonstrates comprehensive, in-depth knowledge of all aspects of the research proposal including the research problem, literature review, theoretical framework, research objectives/hypotheses, methodology, and data analysis plan. Responses reveal thorough understanding and mastery of the proposed work.',
            'very_good' => 'The researcher demonstrates good knowledge of most aspects of the research proposal. Responses indicate a solid understanding of the proposed work.',
            'good' => 'The researcher demonstrates adequate knowledge of some aspects of the research proposal. Responses show a basic understanding but may lack depth.',
            'fair' => 'The researcher demonstrates limited knowledge of the research proposal. Responses indicate a superficial understanding.',
            'poor' => 'The researcher demonstrates a lack of knowledge regarding the research proposal. Responses are unclear or incorrect.'
        ],
        2 => [
            'name' => 'Communication and Presentation Skills',
            'excellent' => 'The researcher presents the proposal clearly, logically, and coherently. Explanations of research objectives, design choices, and methodology are well organized and appropriate for the audience. The researcher speaks with confidence, uses proper terminology, and articulates complex concepts with precision and clarity.',
            'very_good' => 'The researcher presents the proposal clearly and logically. Explanations are generally well organized and appropriate. The researcher speaks with confidence and uses proper terminology.',
            'good' => 'The researcher presents the proposal with some clarity. Explanations may lack organization or be less appropriate for the audience. The researcher generally speaks with confidence.',
            'fair' => 'The researcher presents the proposal with limited clarity. Explanations are disorganized or inappropriate. The researcher may lack confidence or use improper terminology.',
            'poor' => 'The researcher presents the proposal unclearly and illogically. Explanations are disorganized and inappropriate. The researcher lacks confidence and uses improper terminology.'
        ],
        3 => [
            'name' => 'Critical Thinking and Justification',
            'excellent' => 'The researcher demonstrates strong critical thinking by analyzing questions thoughtfully, justifying methodological choices, explaining the rationale for research design decisions, and recognizing potential limitations and challenges. The researcher synthesizes literature to support proposal decisions.',
            'very_good' => 'The researcher demonstrates good critical thinking by analyzing questions and justifying methodological choices. The rationale for research design decisions is generally clear.',
            'good' => 'The researcher demonstrates adequate critical thinking by analyzing some questions and providing basic justifications for methodological choices. The rationale for research design decisions may be less clear.',
            'fair' => 'The researcher demonstrates limited critical thinking by superficially analyzing questions or providing weak justifications for methodological choices. The rationale for research design decisions is unclear.',
            'poor' => 'The researcher demonstrates a lack of critical thinking by failing to analyze questions or justify methodological choices. The rationale for research design decisions is absent or incorrect.'
        ],
        4 => [
            'name' => 'Responsiveness and Engagement with Questions',
            'excellent' => 'The researcher directly addresses questions posed about the proposal, provides complete and substantive answers, and demonstrates flexibility in addressing follow-up inquiries and suggestions. The researcher acknowledges areas needing refinement appropriately and remains open to feedback.',
            'very_good' => 'The researcher generally addresses questions posed about the proposal, provides complete answers, and demonstrates some flexibility in addressing follow-up inquiries. The researcher acknowledges feedback.',
            'good' => 'The researcher addresses some questions posed about the proposal, provides basic answers, and demonstrates limited flexibility in addressing follow-up inquiries. The researcher may or may not acknowledge feedback.',
            'fair' => 'The researcher struggles to address questions posed about the proposal, provides incomplete answers, and demonstrates little flexibility in addressing follow-up inquiries. The researcher may resist feedback.',
            'poor' => 'The researcher fails to address questions posed about the proposal, provides incorrect answers, and demonstrates no flexibility in addressing follow-up inquiries. The researcher rejects feedback.'
        ],
        5 => [
            'name' => 'Proposal Quality and Research Readiness',
            'excellent' => 'The researcher clearly articulates the significance of the proposed research, demonstrates feasibility of the study, explains how the research addresses identified gaps, and conveys confidence in the proposal\'s quality and readiness for implementation.',
            'very_good' => 'The researcher articulates the significance of the proposed research, demonstrates good feasibility of the study, explains how the research addresses some identified gaps, and conveys confidence in the proposal\'s quality.',
            'good' => 'The researcher articulates the significance of the proposed research, demonstrates adequate feasibility of the study, and provides a basic explanation of how the research addresses identified gaps. Confidence in the proposal\'s quality may be limited.',
            'fair' => 'The researcher struggles to articulate the significance of the proposed research, demonstrates limited feasibility of the study, and provides a weak explanation of how the research addresses identified gaps. Confidence in the proposal\'s quality is low.',
            'poor' => 'The researcher fails to articulate the significance of the proposed research, demonstrates no feasibility of the study, and provides no explanation of how the research addresses identified gaps. Confidence in the proposal\'s quality is absent.'
        ]
    ],
    'QUANTITATIVE RESEARCH' => [
        1 => [
            'name' => 'Knowledge and Understanding',
            'excellent' => 'The researcher demonstrates comprehensive, in-depth knowledge of all aspects of the quantitative research proposal, including statistical methods and data analysis.',
            'very_good' => 'The researcher demonstrates good knowledge of most aspects of the quantitative research proposal, including statistical methods and data analysis.',
            'good' => 'The researcher demonstrates adequate knowledge of some aspects of the quantitative research proposal, but may lack depth in statistical methods or data analysis.',
            'fair' => 'The researcher demonstrates limited knowledge of the quantitative research proposal, particularly in statistical methods or data analysis.',
            'poor' => 'The researcher demonstrates a lack of knowledge regarding the quantitative research proposal, with significant gaps in understanding statistical methods or data analysis.'
        ],
        2 => [
            'name' => 'Communication and Presentation Skills',
            'excellent' => 'The researcher presents the quantitative proposal clearly, logically, and coherently, effectively explaining complex statistical concepts and findings.',
            'very_good' => 'The researcher presents the quantitative proposal clearly and logically, generally explaining statistical concepts and findings effectively.',
            'good' => 'The researcher presents the quantitative proposal with some clarity, but explanations of statistical concepts or findings may be less effective.',
            'fair' => 'The researcher presents the quantitative proposal with limited clarity, struggling to explain statistical concepts or findings.',
            'poor' => 'The researcher presents the quantitative proposal unclearly and illogically, failing to explain statistical concepts or findings.'
        ],
        3 => [
            'name' => 'Critical Thinking and Justification',
            'excellent' => 'The researcher demonstrates strong critical thinking by thoughtfully analyzing quantitative methods, justifying statistical choices, and recognizing potential limitations.',
            'very_good' => 'The researcher demonstrates good critical thinking by analyzing quantitative methods and justifying statistical choices.',
            'good' => 'The researcher demonstrates adequate critical thinking by analyzing some quantitative methods and providing basic justifications for statistical choices.',
            'fair' => 'The researcher demonstrates limited critical thinking by superficially analyzing quantitative methods or providing weak justifications for statistical choices.',
            'poor' => 'The researcher demonstrates a lack of critical thinking by failing to analyze quantitative methods or justify statistical choices.'
        ],
        4 => [
            'name' => 'Responsiveness and Engagement with Questions',
            'excellent' => 'The researcher directly addresses questions about quantitative methods and findings, providing complete and substantive answers.',
            'very_good' => 'The researcher generally addresses questions about quantitative methods and findings, providing complete answers.',
            'good' => 'The researcher addresses some questions about quantitative methods and findings, providing basic answers.',
            'fair' => 'The researcher struggles to address questions about quantitative methods and findings, providing incomplete answers.',
            'poor' => 'The researcher fails to address questions about quantitative methods and findings, providing incorrect answers.'
        ],
        5 => [
            'name' => 'Proposal Quality and Research Readiness',
            'excellent' => 'The researcher clearly articulates the significance of the quantitative research, demonstrates feasibility, and conveys confidence in its quality and readiness for implementation.',
            'very_good' => 'The researcher articulates the significance of the quantitative research, demonstrates good feasibility, and conveys confidence in its quality.',
            'good' => 'The researcher articulates the significance of the quantitative research, demonstrates adequate feasibility, and provides a basic explanation of its quality.',
            'fair' => 'The researcher struggles to articulate the significance of the quantitative research, demonstrates limited feasibility, and conveys low confidence in its quality.',
            'poor' => 'The researcher fails to articulate the significance of the quantitative research, demonstrates no feasibility, and conveys no confidence in its quality.'
        ]
    ],
    'QUALITATIVE RESEARCH' => [
        1 => [
            'name' => 'Knowledge and Understanding',
            'excellent' => 'The researcher demonstrates comprehensive, in-depth knowledge of all aspects of the qualitative research proposal, including qualitative methodologies and data analysis techniques.',
            'very_good' => 'The researcher demonstrates good knowledge of most aspects of the qualitative research proposal, including qualitative methodologies and data analysis techniques.',
            'good' => 'The researcher demonstrates adequate knowledge of some aspects of the qualitative research proposal, but may lack depth in qualitative methodologies or data analysis techniques.',
            'fair' => 'The researcher demonstrates limited knowledge of the qualitative research proposal, particularly in qualitative methodologies or data analysis techniques.',
            'poor' => 'The researcher demonstrates a lack of knowledge regarding the qualitative research proposal, with significant gaps in understanding qualitative methodologies or data analysis techniques.'
        ],
        2 => [
            'name' => 'Communication and Presentation Skills',
            'excellent' => 'The researcher presents the qualitative proposal clearly, logically, and coherently, effectively explaining complex qualitative concepts and findings.',
            'very_good' => 'The researcher presents the qualitative proposal clearly and logically, generally explaining qualitative concepts and findings effectively.',
            'good' => 'The researcher presents the qualitative proposal with some clarity, but explanations of qualitative concepts or findings may be less effective.',
            'fair' => 'The researcher presents the qualitative proposal with limited clarity, struggling to explain qualitative concepts or findings.',
            'poor' => 'The researcher presents the qualitative proposal unclearly and illogically, failing to explain qualitative concepts or findings.'
        ],
        3 => [
            'name' => 'Critical Thinking and Justification',
            'excellent' => 'The researcher demonstrates strong critical thinking by thoughtfully analyzing qualitative methods, justifying interpretive choices, and recognizing potential limitations.',
            'very_good' => 'The researcher demonstrates good critical thinking by analyzing qualitative methods and justifying interpretive choices.',
            'good' => 'The researcher demonstrates adequate critical thinking by analyzing some qualitative methods and providing basic justifications for interpretive choices.',
            'fair' => 'The researcher demonstrates limited critical thinking by superficially analyzing qualitative methods or providing weak justifications for interpretive choices.',
            'poor' => 'The researcher demonstrates a lack of critical thinking by failing to analyze qualitative methods or justify interpretive choices.'
        ],
        4 => [
            'name' => 'Responsiveness and Engagement with Questions',
            'excellent' => 'The researcher directly addresses questions about qualitative methods and findings, providing complete and substantive answers.',
            'very_good' => 'The researcher generally addresses questions about qualitative methods and findings, providing complete answers.',
            'good' => 'The researcher addresses some questions about qualitative methods and findings, providing basic answers.',
            'fair' => 'The researcher struggles to address questions about qualitative methods and findings, providing incomplete answers.',
            'poor' => 'The researcher fails to address questions about qualitative methods and findings, providing incorrect answers.'
        ],
        5 => [
            'name' => 'Proposal Quality and Research Readiness',
            'excellent' => 'The researcher clearly articulates the significance of the qualitative research, demonstrates feasibility, and conveys confidence in its quality and readiness for implementation.',
            'very_good' => 'The researcher articulates the significance of the qualitative research, demonstrates good feasibility, and conveys confidence in its quality.',
            'good' => 'The researcher articulates the significance of the qualitative research, demonstrates adequate feasibility, and provides a basic explanation of its quality.',
            'fair' => 'The researcher struggles to articulate the significance of the qualitative research, demonstrates limited feasibility, and conveys low confidence in its quality.',
            'poor' => 'The researcher fails to articulate the significance of the qualitative research, demonstrates no feasibility, and conveys no confidence in its quality.'
        ]
    ],
    'DEVELOPMENTAL RESEARCH' => [
        1 => [
            'name' => 'Knowledge and Understanding',
            'excellent' => 'The researcher demonstrates comprehensive, in-depth knowledge of all aspects of the developmental research proposal, including design, development, and evaluation phases.',
            'very_good' => 'The researcher demonstrates good knowledge of most aspects of the developmental research proposal, including design, development, and evaluation phases.',
            'good' => 'The researcher demonstrates adequate knowledge of some aspects of the developmental research proposal, but may lack depth in design, development, or evaluation phases.',
            'fair' => 'The researcher demonstrates limited knowledge of the developmental research proposal, particularly in design, development, or evaluation phases.',
            'poor' => 'The researcher demonstrates a lack of knowledge regarding the developmental research proposal, with significant gaps in understanding design, development, or evaluation phases.'
        ],
        2 => [
            'name' => 'Communication and Presentation Skills',
            'excellent' => 'The researcher presents the developmental proposal clearly, logically, and coherently, effectively explaining the product/intervention and its development process.',
            'very_good' => 'The researcher presents the developmental proposal clearly and logically, generally explaining the product/intervention and its development process effectively.',
            'good' => 'The researcher presents the developmental proposal with some clarity, but explanations of the product/intervention or its development process may be less effective.',
            'fair' => 'The researcher presents the developmental proposal with limited clarity, struggling to explain the product/intervention or its development process.',
            'poor' => 'The researcher presents the developmental proposal unclearly and illogically, failing to explain the product/intervention or its development process.'
        ],
        3 => [
            'name' => 'Critical Thinking and Justification',
            'excellent' => 'The researcher demonstrates strong critical thinking by thoughtfully analyzing developmental methods, justifying design choices, and recognizing potential limitations.',
            'very_good' => 'The researcher demonstrates good critical thinking by analyzing developmental methods and justifying design choices.',
            'good' => 'The researcher demonstrates adequate critical thinking by analyzing some developmental methods and providing basic justifications for design choices.',
            'fair' => 'The researcher demonstrates limited critical thinking by superficially analyzing developmental methods or providing weak justifications for design choices.',
            'poor' => 'The researcher demonstrates a lack of critical thinking by failing to analyze developmental methods or justify design choices.'
        ],
        4 => [
            'name' => 'Responsiveness and Engagement with Questions',
            'excellent' => 'The researcher directly addresses questions about the developed product/intervention and its development process, providing complete and substantive answers.',
            'very_good' => 'The researcher generally addresses questions about the developed product/intervention and its development process, providing complete answers.',
            'good' => 'The researcher addresses some questions about the developed product/intervention and its development process, providing basic answers.',
            'fair' => 'The researcher struggles to address questions about the developed product/intervention and its development process, providing incomplete answers.',
            'poor' => 'The researcher fails to address questions about the developed product/intervention and its development process, providing incorrect answers.'
        ],
        5 => [
            'name' => 'Proposal Quality and Research Readiness',
            'excellent' => 'The researcher clearly articulates the significance of the developmental research, demonstrates feasibility, and conveys confidence in the product/intervention\'s quality and readiness for implementation.',
            'very_good' => 'The researcher articulates the significance of the developmental research, demonstrates good feasibility, and conveys confidence in the product/intervention\'s quality.',
            'good' => 'The researcher articulates the significance of the developmental research, demonstrates adequate feasibility, and provides a basic explanation of the product/intervention\'s quality.',
            'fair' => 'The researcher struggles to articulate the significance of the developmental research, demonstrates limited feasibility, and conveys low confidence in the product/intervention\'s quality.',
            'poor' => 'The researcher fails to articulate the significance of the developmental research, demonstrates no feasibility, and conveys no confidence in the product/intervention\'s quality.'
        ]
    ]
];

// Get the appropriate criteria based on the research type of the current assessment
// Default to an empty array if research type is not found or not set
$criteria = $all_criteria[$assessment['research_type']] ?? [];

$rating_labels = [
    5 => 'Excellent',
    4 => 'Very Good',
    3 => 'Good',
    2 => 'Fair',
    1 => 'Poor'
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proposal Defense Individual Assessment Results - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #0056b3;
            --light-blue: #3b82f6;
            --dark-blue: #1e3a8a;
            --gold: #fbbf24;
            --dark-gold: #d97706;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-gray: #64748b;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background: var(--light-gray);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--text-dark);
            margin: 0;
            padding: 0;
        }

        .main-content {
            padding: 2rem;
            min-height: 100vh;
            width: 100%;
        }

        .page-header {
            background: var(--white);
            padding: 3rem;
            border-radius: 18px;
            box-shadow: 0 5px 3px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            border-left: 4px solid var(--gold);
        }

        .page-header h1 {
            color: var(--primary-blue);
            margin: 0;
            font-weight: 700;
        }

        .filters-section {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .filter-row {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            gap: 1rem;
            align-items: end;
        }

        .form-group {
            margin-bottom: 0;
        }

        .form-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }

        .form-control, .form-select {
            border: 2px solid var(--border-gray);
            border-radius: 8px;
            padding: 0.75rem;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 86, 179, 0.25);
        }

        .btn-filter {
            background: var(--primary-blue);
            color: var(--white);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-filter:hover {
            background: var(--dark-blue);
            transform: translateY(-1px);
        }

        .btn-clear {
            background: var(--text-gray);
            color: var(--white);
            border: none;
            padding: 0.75rem 1rem;
            border-radius: 8px;
            margin-left: 0.5rem;
            transition: all 0.3s ease;
        }

        .btn-clear:hover {
            background: var(--text-dark);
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
            background: var(--white);
            border-radius: 8px;
            border: none;
            box-shadow: 0 4px 15px rgba(10, 45, 163, 0.2);
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--white);
            background: var(--primary-blue);
        }

        .group-card {
            background: var(--white);
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            margin-bottom: 1.5rem;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .group-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        .group-header {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--dark-blue) 100%);
            color: var(--white);
            padding: 1.5rem;
            border-bottom: 3px solid var(--gold);
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .group-header:hover {
            background: linear-gradient(135deg, var(--dark-blue) 0%, #1e3a8a 100%);
        }

        .group-body {
            padding: 1.5rem;
            display: none;
        }

        .group-body.show {
            display: block;
        }

        .assessment-item {
            background: var(--light-gray);
            padding: 1.5rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            border-left: 4px solid var(--gold);
        }

        .criteria-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }

        .criterion-item {
            background: var(--white);
            padding: 1rem;
            border-radius: 8px;
            border-left: 4px solid var(--primary-blue);
        }

        .score-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.875rem;
        }

        .grade-badge {
            display: inline-block;
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-weight: 700;
            font-size: 1rem;
        }

        .score-excellent, .grade-a { background: #dcfce7; color: #166534; }
        .score-good, .grade-b { background: #dbeafe; color: #1e40af; }
        .score-poor, .grade-c { background: #fecaca; color: #dc2626; }
        .grade-d { background: #fed7aa; color: #c2410c; }
        .grade-f { background: #fecaca; color: #dc2626; }

        .stats-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            text-align: center;
            border-left: 4px solid var(--primary-blue);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-blue);
        }

        .stat-label {
            color: var(--text-gray);
            font-weight: 500;
        }

        .members-list {
            background: var(--white);
            padding: 1rem;
            border-radius: 8px;
            margin-top: 1rem;
        }

        .member-item {
            padding: 0.5rem 0;
            border-bottom: 1px solid var(--border-gray);
        }

        .member-item:last-child {
            border-bottom: none;
        }

        .toggle-icon {
            transition: transform 0.3s ease;
        }

        .toggle-icon.rotated {
            transform: rotate(180deg);
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .filter-row {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .criteria-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
        </a>

        <div class="page-header">
            <h1><i class="fas fa-user-check me-3"></i>Proposal Defense Individual Assessment Results</h1>
            <p class="mb-0 text-muted">View and filter individual defense assessments by department and search criteria</p>
        </div>

        <!-- Filters Section -->
        <div class="filters-section">
            <form method="GET" action="" id="filterForm">
                <div class="filter-row">
                    <div class="form-group">
                        <label for="search" class="form-label">
                            <i class="fas fa-search me-2"></i>Search
                        </label>
                        <input type="text" id="search" name="search" class="form-control" 
                               placeholder="Search by group name, research title, member, panelist, or department..." 
                               value="<?php echo htmlspecialchars($search_query); ?>"
                               oninput="debounceSearch();">
                    </div>
                    <div class="form-group">
                        <label for="department" class="form-label">
                            <i class="fas fa-building me-2"></i>Department
                        </label>
                        <select id="department" name="department" class="form-select" onchange="submitFilterForm();">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>" 
                                        <?php echo ($selected_department == $dept['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <a href="individual_assessment_results.php" class="btn btn-clear">
                            <i class="fas fa-times"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <div class="stats-summary">
            <div class="stat-card">
                <div class="stat-number"><?php echo count($assessments); ?></div>
                <div class="stat-label">Total Assessments</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count(array_unique(array_column($assessments, 'member_id'))); ?></div>
                <div class="stat-label">Students Assessed</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count(array_unique(array_column($assessments, 'panelist_id'))); ?></div>
                <div class="stat-label">Active Panelists</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo !empty($assessments) ? number_format(array_sum(array_column($assessments, 'average_percentage')) / count($assessments), 1) : 0; ?>%</div>
                <div class="stat-label">Average Score</div>
            </div>
        </div>

        <?php if (empty($grouped_assessments)): ?>
            <div class="group-card">
                <div class="group-body" style="display: block;">
                    <div class="text-center py-5">
                        <i class="fas fa-user-graduate fa-3x text-muted mb-3"></i>
                        <h4 class="text-muted">No Assessment Results Found</h4>
                        <p class="text-muted">
                            <?php if ($selected_department || $search_query): ?>
                                No assessments match your current filters. Try adjusting your search criteria.
                            <?php else: ?>
                                No individual defense assessments have been submitted yet.
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($grouped_assessments as $group_id => $group_data): ?>
                <div class="group-card">
                    <div class="group-header" onclick="toggleGroup(<?php echo $group_id; ?>)">
                        <div class="row align-items-center">
                            <div class="col-md-10">
                                <h4 class="mb-1">
                                    <i class="fas fa-users me-2"></i>
                                    <?php echo htmlspecialchars($group_data['group_info']['group_name']); ?>
                                    <span class="badge bg-light text-dark ms-2">
                                        <?php echo htmlspecialchars($group_data['group_info']['department_name']); ?>
                                    </span>
                                </h4>
                                <p class="mb-0 opacity-75">
                                    <i class="fas fa-book me-2"></i>
                                    <?php echo htmlspecialchars($group_data['group_info']['research_title']); ?>
                                </p>
                            </div>
                            <div class="col-md-2 text-end">
                                <i class="fas fa-chevron-down toggle-icon" id="icon-<?php echo $group_id; ?>"></i>
                            </div>
                        </div>
                    </div>
                    <div class="group-body" id="body-<?php echo $group_id; ?>">
                        <!-- Group Members -->
                        <?php if (!empty($group_data['members'])): ?>
                            <div class="members-section mb-4">
                                <h6><i class="fas fa-users me-2"></i>Group Members:</h6>
                                <div class="members-list">
                                    <?php foreach ($group_data['members'] as $member): ?>
                                        <div class="member-item">
                                            <i class="fas fa-user me-2"></i>
                                            <strong><?php echo htmlspecialchars($member['full_name']); ?></strong>
                                            <span class="text-muted ms-2"><?php echo htmlspecialchars($member['email']); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Individual Assessment Results -->
                        <h6><i class="fas fa-user-check me-2"></i>Individual Assessment Results:</h6>
                        <?php foreach ($group_data['assessments'] as $assessment): ?>
                            <div class="assessment-item">
                                <div class="row mb-3">
                                    <div class="col-md-4">
                                        <strong><i class="fas fa-user-graduate me-2"></i>Student:</strong> 
                                        <?php echo htmlspecialchars($assessment['member_name']); ?>
                                    </div>
                                    <div class="col-md-4">
                                        <strong><i class="fas fa-user-tie me-2"></i>Panelist:</strong> 
                                        <?php echo htmlspecialchars($assessment['panelist_name']); ?>
                                    </div>
                                    <div class="col-md-2">
                                        <strong><i class="fas fa-calendar me-2"></i>Date:</strong> 
                                        <?php echo date('M d, Y', strtotime($assessment['date'])); ?>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="grade-badge grade-<?php echo strtolower(substr($assessment['grade_equivalent'] ?? '', 0, 1)); ?>">
                                            <?php echo htmlspecialchars($assessment['grade_equivalent'] ?? 'N/A'); ?>
                                        </div>
                                        <div class="score-badge score-<?php 
                                            $score = $assessment['average_percentage'] ?? 0;
                                            if ($score >= 85) echo 'excellent';
                                            elseif ($score >= 70) echo 'good';
                                            else echo 'poor';
                                        ?> mt-2">
                                            <?php echo number_format($assessment['average_percentage'] ?? 0, 1); ?>%
                                        </div>
                                    </div>
                                </div>
                                
                                <h6><i class="fas fa-list-check me-2"></i>Criteria Scores:</h6>
                                <div class="criteria-grid">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <div class="criterion-item">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div class="flex-grow-1">
                                                    <strong><?php echo htmlspecialchars($criteria[$i]['name']); ?>:</strong>
                                                    <small class="d-block text-muted mt-1">
                                                        <?php 
                                                        $score = $assessment["criterion_$i"];
                                                        if ($score == 3) echo $criteria[$i]['excellent'];
                                                        elseif ($score == 2) echo $criteria[$i]['good'];
                                                        else echo $criteria[$i]['poor'];
                                                        ?>
                                                    </small>
                                                </div>
                                                <div class="score-badge score-<?php 
                                                    $score = $assessment["criterion_$i"];
                                                    if ($score == 3) echo 'excellent';
                                                    elseif ($score == 2) echo 'good';
                                                    else echo 'poor';
                                                ?>">
                                                    <?php echo $rating_labels[$assessment["criterion_$i"]] ?? 'N/A'; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                                
                                <?php if (!empty($assessment['comments'])): ?>
                                    <div class="mt-3">
                                        <h6><i class="fas fa-comment me-2"></i>Comments:</h6>
                                        <div class="bg-light p-3 rounded">
                                            <?php echo nl2br(htmlspecialchars($assessment['comments'])); ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>

            function toggleGroup(groupId) {
                const body = document.getElementById('body-' + groupId);
                const icon = document.getElementById('icon-' + groupId);
                
                if (body.classList.contains('show')) {
                    body.classList.remove('show');
                    icon.classList.remove('rotated');
                } else {
                    body.classList.add('show');
                    icon.classList.add('rotated');
                }
            }
        
            // Function to submit the filter form
            function submitFilterForm() {
                document.getElementById('filterForm').submit();
            }
        
            // Debounced search function
            let searchTimeout;
            function debounceSearch() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(function() {
                    submitFilterForm();
                }, 500);
            }
        
            // Auto-submit form when department changes (kept for backward compatibility)
            document.getElementById('department').addEventListener('change', function() {
                this.form.submit();
            });
        
            // Submit form on Enter key in search field (kept for backward compatibility)
            document.getElementById('search').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    this.form.submit();
                }
            });
        </script>
    </script>
</body>
</html>