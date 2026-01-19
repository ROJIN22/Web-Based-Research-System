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
        ga.*,
        rg.group_name,
        rg.research_title as group_research_title,
        rg.department_id,
        rg.research_type,
        d.name as department_name,
        u.full_name as panelist_name,
        u.email as panelist_email
    FROM group_assessments ga
    JOIN research_groups rg ON ga.group_id = rg.id
    LEFT JOIN departments d ON rg.department_id = d.id
    JOIN users u ON ga.panelist_id = u.id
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
    $query .= " AND (rg.group_name LIKE ? OR rg.research_title LIKE ? OR u.full_name LIKE ? OR d.name LIKE ?)";
    $search_param = "%$search_query%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$query .= " ORDER BY ga.created_at DESC";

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
                'department_name' => $assessment['department_name'],
                'research_type' => $assessment['research_type']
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
        1 => 'Background: The study provides a clear and comprehensive introduction with discussion of international, national, and local background/context relevant to the research problem. The context and significance of the issue across different levels are clearly articulated.',
        2 => 'Gap and Rationale: The research gap is clearly identified and articulated, explaining what is missing or unknown in current knowledge or understanding of the research problem. The rationale for conducting a mixed-method study is clearly justified, explaining why integrating multiple data types is needed.',
        3 => 'Significance of the Study: The significance and expected contributions of the study are clearly articulated, including theoretical, practical, and/or methodological implications. The added value of integrating multiple data sources and methodologies is explained.',
        4 => 'Literature Review: Relevant peer-reviewed sources (international and national) are systematically reviewed to establish the theoretical and empirical foundation for the study. The literature supports the use of mixed-method approach and justifies the integration of multiple methodologies.',
        5 => 'Theoretical and Conceptual Framework (if applicable): If used, the theoretical and/or conceptual frameworks are clearly described and justified. The framework guides the research and illustrates how the multiple components will be integrated.',
        6 => 'Research Objectives/Problem Statement and Hypotheses: Research objectives or problem statement are clearly stated and specific. Research objectives or research problem are clearly articulated across all methodological components. These are aligned with the literature review and framework (if applicable).',
        7 => 'Definition of terms: All variables, concepts, phenomena, and key terms central to the study are clearly and operationally defined across all methodological components. Measurement protocols, measurement scales, and specific definitions are provided.',
        8 => 'Population (Respondents/Participants): The target population, participant groups, and/or research respondents are clearly defined and described. Inclusion/exclusion criteria, participant characteristics, and contextual boundaries are specified across all methodological components. The populations are appropriate and justified.',
        9 => 'Sampling Method and Sample Size: Sampling methods and strategies are clearly described and appropriate for each methodological component. Sample sizes or Participant selection are justified with clear reasoning.',
        10 => 'Research Design: The mixed-method design is clearly identified and appropriate for addressing research objectives. The design approach (convergent parallel, explanatory sequential, exploratory sequential, embedded, and transformative) is clearly explained with rationale. The strategy for integrating or sequencing different methodological components is explicitly described.',
        11 => 'Instruments: Instruments and data collection tools used across all methodological components are clearly described and appropriate. Evidence of reliability, validity, and appropriateness is provided for each component. Instruments are complementary and aligned with research objectives.',
        12 => 'Data Collection Procedures: Data collection procedures for all methodological components are clearly specified with detailed protocols and realistic timelines. The sequence or timing of data collection across components is explained. Feasibility and resource requirements are addressed.',
        13 => 'Data Analysis: Data analysis procedures for all methodological components are clearly described. The strategy for analyzing, integrating, and synthesizing findings from different components is explicitly articulated. The process for combining or comparing results across methodologies is transparent.',
        14 => 'Research Ethics: There is clear compliance with research ethics protocols. Informed consent and ethical procedures for all methodological components are thoroughly described. Confidentiality, privacy safeguards, and ethical considerations specific to the mixed-methods approach are adequately addressed.',
        15 => 'Citation Standards: References are complete, accurate, and properly formatted according to the required citation style (APA, MLA, Chicago, etc.). Consistency and correctness in the text appear in the reference list and vice versa.'
    ],
    'QUANTITATIVE RESEARCH' => [
        1 => 'Background: The study provides a clear and comprehensive introduction with discussion of international, national, and local background/context relevant to the research problem. The context and significance of the issue across different levels are clearly articulated.',
        2 => 'Gap and Rationale: The research gap is clearly identified and articulated, explaining what is missing or unknown in current knowledge or understanding of the research problem. The rationale for conducting a quantitative study is clearly justified, explaining why this approach is suitable.',
        3 => 'Significance of the Study: The significance and expected contributions of the study are clearly articulated, including theoretical, practical, and/or methodological implications. The potential for generalizability and impact is explained.',
        4 => 'Literature Review: Relevant peer-reviewed sources (international and national) are systematically reviewed to establish the theoretical and empirical foundation for the study. The literature supports the chosen quantitative approach and justifies the hypotheses.',
        5 => 'Theoretical and Conceptual Framework (if applicable): If used, the theoretical and/or conceptual frameworks are clearly described and justified. The framework guides the research and illustrates how the variables will be measured and analyzed.',
        6 => 'Research Objectives/Problem Statement and Hypotheses: Research objectives or problem statement are clearly stated and specific, measurable, achievable, relevant, and time-bound (SMART). Hypotheses are clearly formulated and testable.',
        7 => 'Definition of terms: All variables, concepts, phenomena, and key terms central to the study are clearly and operationally defined. Measurement protocols, measurement scales, and specific definitions are provided.',
        8 => 'Population (Respondents/Participants): The target population and sample are clearly defined and described. Inclusion/exclusion criteria, participant characteristics, and sampling procedures are specified. The representativeness of the sample is justified.',
        9 => 'Sampling Method and Sample Size: Sampling methods and strategies are clearly described and appropriate for the quantitative design. Sample sizes are justified with clear reasoning and power analysis (if applicable).',
        10 => 'Research Design: The quantitative design (e.g., experimental, quasi-experimental, correlational, descriptive) is clearly identified and appropriate for addressing research objectives. The design is explained with rationale, and potential threats to validity are addressed.',
        11 => 'Instruments: Instruments and data collection tools are clearly described and appropriate for measuring variables. Evidence of reliability and validity (e.g., psychometric properties) is provided. Instruments are aligned with research objectives.',
        12 => 'Data Collection Procedures: Data collection procedures are clearly specified with detailed protocols and realistic timelines. The sequence or timing of data collection is explained. Feasibility and resource requirements are addressed.',
        13 => 'Data Analysis: Data analysis procedures (e.g., statistical tests, software) are clearly described. The strategy for analyzing data to test hypotheses and answer research questions is explicitly articulated. Assumptions of statistical tests are addressed.',
        14 => 'Research Ethics: There is clear compliance with research ethics protocols. Informed consent and ethical procedures are thoroughly described. Confidentiality, privacy safeguards, and ethical considerations specific to quantitative research are adequately addressed.',
        15 => 'Citation Standards: References are complete, accurate, and properly formatted according to the required citation style (APA, MLA, Chicago, etc.). Consistency and correctness in the text appear in the reference list and vice versa.'
    ],
    'QUALITATIVE RESEARCH' => [
        1 => 'Background: The study provides a clear and comprehensive introduction with discussion of international, national, and local background/context relevant to the research problem. The context and significance of the issue across different levels are clearly articulated.',
        2 => 'Gap and Rationale: The research gap is clearly identified and articulated, explaining what is missing or unknown in current knowledge or understanding of the research problem. The rationale for conducting a qualitative study is clearly justified, explaining why this approach is suitable for exploring the phenomenon.',
        3 => 'Significance of the Study: The significance and expected contributions of the study are clearly articulated, including theoretical, practical, and/or methodological implications. The potential for in-depth understanding and rich description is explained.',
        4 => 'Literature Review: Relevant peer-reviewed sources (international and national) are systematically reviewed to establish the theoretical and empirical foundation for the study. The literature supports the chosen qualitative approach and informs the research questions.',
        5 => 'Theoretical and Conceptual Framework (if applicable): If used, the theoretical and/or conceptual frameworks are clearly described and justified. The framework guides the research and illustrates how the phenomena will be explored and interpreted.',
        6 => 'Research Objectives/Problem Statement and Questions: Research objectives or problem statement are clearly stated and specific. Research questions are clearly formulated to explore the phenomenon in depth.',
        7 => 'Definition of terms: All concepts, phenomena, and key terms central to the study are clearly and operationally defined. Specific definitions are provided to ensure clarity and consistency.',
        8 => 'Population (Respondents/Participants): The target population and participants are clearly defined and described. Inclusion/exclusion criteria, participant characteristics, and selection procedures are specified. The rationale for participant selection is justified.',
        9 => 'Sampling Method and Sample Size: Sampling methods and strategies (e.g., purposeful, snowball) are clearly described and appropriate for the qualitative design. Sample sizes are justified with clear reasoning, focusing on data saturation.',
        10 => 'Research Design: The qualitative design (e.g., phenomenology, ethnography, case study, grounded theory) is clearly identified and appropriate for addressing research objectives. The design is explained with rationale, and the philosophical underpinnings are discussed.',
        11 => 'Instruments: Data collection tools (e.g., interview protocols, observation guides, document analysis) are clearly described and appropriate for gathering rich, in-depth data. The role of the researcher as an instrument is discussed.',
        12 => 'Data Collection Procedures: Data collection procedures are clearly specified with detailed protocols and realistic timelines. The sequence or timing of data collection is explained. Feasibility and resource requirements are addressed.',
        13 => 'Data Analysis: Data analysis procedures (e.g., thematic analysis, content analysis, discourse analysis) are clearly described. The strategy for analyzing and interpreting qualitative data to identify patterns, themes, and meanings is explicitly articulated. Trustworthiness and rigor are addressed.',
        14 => 'Research Ethics: There is clear compliance with research ethics protocols. Informed consent and ethical procedures are thoroughly described. Confidentiality, privacy safeguards, and ethical considerations specific to qualitative research are adequately addressed.',
        15 => 'Citation Standards: References are complete, accurate, and properly formatted according to the required citation style (APA, MLA, Chicago, etc.). Consistency and correctness in the text appear in the reference list and vice versa.'
    ],
    'DEVELOPMENTAL RESEARCH' => [
        1 => 'Background: The study provides a clear and comprehensive introduction with discussion of international, national, and local background/context relevant to the research problem. The context and significance of the issue across different levels are clearly articulated.',
        2 => 'Gap and Rationale: The research gap is clearly identified and articulated, explaining what is missing or unknown in current knowledge or understanding of the research problem. The rationale for conducting a developmental study is clearly justified, explaining the need for developing or improving a product/intervention.',
        3 => 'Significance of the Study: The significance and expected contributions of the study are clearly articulated, including theoretical, practical, and/or methodological implications. The potential impact of the developed product/intervention is explained.',
        4 => 'Literature Review: Relevant peer-reviewed sources (international and national) are systematically reviewed to establish the theoretical and empirical foundation for the study. The literature informs the design and development of the product/intervention.',
        5 => 'Theoretical and Conceptual Framework (if applicable): If used, the theoretical and/or conceptual frameworks are clearly described and justified. The framework guides the development process and illustrates how the components will be integrated.',
        6 => 'Research Objectives/Problem Statement and Goals: Research objectives or problem statement are clearly stated and specific. Goals for the development of the product/intervention are clearly formulated.',
        7 => 'Definition of terms: All concepts, phenomena, and key terms central to the study are clearly and operationally defined. Specific definitions are provided for the product/intervention and its components.',
        8 => 'Population (Respondents/Participants): The target users or beneficiaries of the developed product/intervention are clearly defined and described. Inclusion/exclusion criteria and participant characteristics for testing/evaluation are specified.',
        9 => 'Sampling Method and Sample Size: Sampling methods and strategies for selecting participants for testing/evaluation are clearly described and appropriate for the developmental design. Sample sizes are justified with clear reasoning.',
        10 => 'Research Design: The developmental design (e.g., ADDIE, Design-Based Research) is clearly identified and appropriate for addressing research objectives. The design is explained with rationale, outlining the phases of development, testing, and refinement.',
        11 => 'Instruments: Instruments and data collection tools (e.g., surveys, interviews, observation protocols, rubrics) are clearly described and appropriate for evaluating the developed product/intervention. Evidence of validity and reliability is provided.',
        12 => 'Data Collection Procedures: Data collection procedures for gathering data during the development and evaluation phases are clearly specified with detailed protocols and realistic timelines. The sequence or timing of data collection is explained.',
        13 => 'Data Analysis: Data analysis procedures for evaluating the developed product/intervention are clearly described. The strategy for analyzing data to assess the effectiveness, usability, and impact of the product/intervention is explicitly articulated.',
        14 => 'Research Ethics: There is clear compliance with research ethics protocols. Informed consent and ethical procedures are thoroughly described. Confidentiality, privacy safeguards, and ethical considerations specific to developmental research are adequately addressed.',
        15 => 'Citation Standards: References are complete, accurate, and properly formatted according to the required citation style (APA, MLA, Chicago, etc.). Consistency and correctness in the text appear in the reference list and vice versa.'
    ]
];

// Get the appropriate criteria based on the research type of the current assessment
// Default to an empty array if research type is not found or not set
$criteria = $all_criteria[$assessment['research_type']] ?? [];

$rating_scale = [
    1 => 'Poor',
    2 => 'Fair', 
    3 => 'Good',
    4 => 'Very Good',
    5 => 'Excellent'
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Proposal Assessment Results - Admin Dashboard</title>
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
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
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

        .score-excellent { background: #dcfce7; color: #166534; }
        .score-very-good { background: #dbeafe; color: #1e40af; }
        .score-good { background: #fef3c7; color: #92400e; }
        .score-fair { background: #fed7aa; color: #c2410c; }
        .score-poor { background: #fecaca; color: #dc2626; }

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
            box-shadow: 0 4px 15px #0a2da3;
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--white);
            background: var(--primary-blue);
        }

        .back-button {
    position: fixed;
    top: 20px;
    left: 20px;
    z-index: 1000;
}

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
                <h1><i class="fas fa-clipboard-check me-3"></i>Research Proposal Assessment Results</h1>
                <p class="mb-0 text-muted">View and filter research proposal assessments by department and search criteria</p>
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
                                   placeholder="Search by group name, research title, panelist, or department..." 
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
                            <a href="group_assessment_results.php" class="btn btn-clear">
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
                    <div class="stat-number"><?php echo count($grouped_assessments); ?></div>
                    <div class="stat-label">Groups with Assessments</div>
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
                            <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                            <h4 class="text-muted">No Assessment Results Found</h4>
                            <p class="text-muted">
                                <?php if ($selected_department || $search_query): ?>
                                    No assessments match your current filters. Try adjusting your search criteria.
                                <?php else: ?>
                                    No research proposal assessments have been submitted yet.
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
                                        <span class="badge bg-info text-dark ms-2">
                                            <?php echo htmlspecialchars($group_data['group_info']['research_type']); ?>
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

                            <!-- Assessment Results -->
                            <h6><i class="fas fa-clipboard-check me-2"></i>Assessment Results:</h6>
                            <?php foreach ($group_data['assessments'] as $assessment): ?>
                                <div class="assessment-item">
                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <strong><i class="fas fa-user-tie me-2"></i>Panelist:</strong> 
                                            <?php echo htmlspecialchars($assessment['panelist_name']); ?>
                                        </div>
                                        <div class="col-md-3">
                                            <strong><i class="fas fa-tag me-2"></i>Type:</strong> 
                                            <?php echo htmlspecialchars($assessment['research_type'] ?? 'N/A'); ?>
                                        </div>
                                        <div class="col-md-3">
                                            <strong><i class="fas fa-calendar me-2"></i>Date:</strong> 
                                            <?php echo date('M d, Y', strtotime($assessment['date'])); ?>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="score-badge score-<?php 
                                                $score = $assessment['average_percentage'];
                                                if ($score >= 90) echo 'excellent';
                                                elseif ($score >= 80) echo 'very-good';
                                                elseif ($score >= 70) echo 'good';
                                                elseif ($score >= 60) echo 'fair';
                                                else echo 'poor';
                                            ?>">
                                                <?php echo number_format($assessment['average_percentage'], 1); ?>%
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <h6><i class="fas fa-list-check me-2"></i>Criteria Scores:</h6>
                                    <div class="criteria-grid">
                                        <?php for ($i = 1; $i <= 15; $i++): ?>
                                            <div class="criterion-item">
                                                <div class="d-flex justify-content-between align-items-start mb-2">
                                                    <small class="text-muted fw-bold">Criterion <?php echo $i; ?></small>
                                                    <span class="score-badge score-<?php 
                                                        $score = $assessment['criterion_' . $i];
                                                        if ($score == 5) echo 'excellent';
                                                        elseif ($score == 4) echo 'very-good';
                                                        elseif ($score == 3) echo 'good';
                                                        elseif ($score == 2) echo 'fair';
                                                        else echo 'poor';
                                                    ?>">
                                                        <?php echo $rating_scale[$assessment['criterion_' . $i]]; ?>
                                                    </span>
                                                </div>
                                                <p class="mb-0 small"><?php 
                                                    $current_research_type = $assessment['research_type'] ?? 'UNKNOWN';
                                                    $display_criteria = $all_criteria[$current_research_type] ?? [];
                                                    echo htmlspecialchars($display_criteria[$i] ?? 'N/A'); 
                                                ?></p>
                                            </div>
                                        <?php endfor; ?>
                                    </div>
                                    
                                    <?php if (!empty($assessment['comments'])): ?>
                                        <div class="mt-3">
                                            <h6><i class="fas fa-comment me-2"></i>Comments:</h6>
                                            <div class="bg-light p-3 rounded">
                                                <p class="mb-0"><?php echo nl2br(htmlspecialchars($assessment['comments'])); ?></p>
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
 
</body>
</html>