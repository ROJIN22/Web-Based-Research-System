<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

$group_id = $_GET['group'] ?? null;
if (!$group_id) {
    header('Location: assigned_groups.php');
    exit();
}

// Add attendance check before allowing access to group assessment
$stmt = $conn->prepare("
    SELECT pa.status 
    FROM panelist_attendance pa
    JOIN defense_schedules ds ON pa.defense_id = ds.id
    WHERE ds.group_id = ? AND pa.panelist_id = ?
    ORDER BY pa.login_time DESC
    LIMIT 1
");
$stmt->execute([$group_id, $_SESSION['user_id']]);
$attendance = $stmt->fetch();

// Restrict access for absent panelists
if (!$attendance || $attendance['status'] === 'Absent') {
    header("Location: assigned_groups.php?error=Access+denied.+You+must+be+marked+as+Present+to+access+group+assessments.");
    exit;
}

// Get group details
$stmt = $conn->prepare("SELECT * FROM research_groups WHERE id = ?");
$stmt->execute([$group_id]);
$group = $stmt->fetch();

if (!$group) {
    header('Location: assigned_groups.php');
    exit();
}

// Check for existing assessment
$stmt = $conn->prepare("SELECT * FROM group_assessments WHERE group_id = ? AND panelist_id = ?");
$stmt->execute([$group_id, $_SESSION['user_id']]);
$assessment = $stmt->fetch();

// Check if assessment is already submitted (read-only mode)
$is_submitted = $assessment ? true : false;

// Handle form submission - only allow if not already submitted
if ($_POST && !$is_submitted) {
    $criteria_scores = [];
    $total_score = 0;

    for ($i = 1; $i <= 15; $i++) {
        if (isset($_POST["criterion_$i"])) {
            $score = (int)$_POST["criterion_$i"];
            $criteria_scores[] = $score;
            $total_score += $score;
        }
    }

    $max_possible_score = 15 * 5;
    $percentage = ($total_score / $max_possible_score) * 100;

    try {
        if ($assessment) {
            $stmt = $conn->prepare("UPDATE group_assessments SET 
                date = ?, research_title = ?, total_percentage = ?, average_percentage = ?, 
                criterion_1 = ?, criterion_2 = ?, criterion_3 = ?, criterion_4 = ?, criterion_5 = ?,
                criterion_6 = ?, criterion_7 = ?, criterion_8 = ?, criterion_9 = ?, criterion_10 = ?,
                criterion_11 = ?, criterion_12 = ?, criterion_13 = ?, criterion_14 = ?, criterion_15 = ?,
                comments = ?, updated_at = NOW()
                WHERE group_id = ? AND panelist_id = ?");

            $params = [
                $_POST['date'], $_POST['research_title'], $total_score, $percentage
            ];
            for ($i = 1; $i <= 15; $i++) {
                $params[] = $_POST["criterion_$i"] ?? 0;
            }
            $params[] = $_POST['comments'] ?? '';
            $params[] = $group_id;
            $params[] = $_SESSION['user_id'];

            $stmt->execute($params);
        } else {
            $stmt = $conn->prepare("INSERT INTO group_assessments 
                (group_id, panelist_id, date, research_title, total_percentage, average_percentage,
                criterion_1, criterion_2, criterion_3, criterion_4, criterion_5, criterion_6, criterion_7, criterion_8,
                criterion_9, criterion_10, criterion_11, criterion_12, criterion_13, criterion_14, criterion_15,
                comments, created_at) VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");

            $params = [
                $group_id, $_SESSION['user_id'], $_POST['date'], $_POST['research_title'],
                $total_score, $percentage
            ];
            for ($i = 1; $i <= 15; $i++) {
                $params[] = $_POST["criterion_$i"] ?? 0;
            }
            $params[] = $_POST['comments'] ?? '';

            $stmt->execute($params);
        }

        $success_message = "Group assessment submitted successfully!";

        $stmt = $conn->prepare("SELECT * FROM group_assessments WHERE group_id = ? AND panelist_id = ?");
        $stmt->execute([$group_id, $_SESSION['user_id']]);
        $assessment = $stmt->fetch();

    } catch (Exception $e) {
        $error_message = "Error submitting assessment: " . $e->getMessage();
    }
}


/* -------------------------------------------------------------------
   FIXED SECTION: SMART RESEARCH TYPE DETECTION + NORMALIZATION
---------------------------------------------------------------------*/

$raw_type = trim($group['research_type'] ?? '');
$research_type = strtoupper($raw_type);

// map aliases (database variations)
$aliases = [
    'DEVELOPMENTAL' => 'DEVELOPMENTAL RESEARCH',
    'DEVELOPMENTAL RESEARCH' => 'DEVELOPMENTAL RESEARCH',
    'DEVELOPMENT RESEARCH' => 'DEVELOPMENTAL RESEARCH',

    'MIXED METHOD' => 'MIXED METHOD RESEARCH',
    'MIXED METHODS' => 'MIXED METHOD RESEARCH',
    'MIXED METHOD RESEARCH' => 'MIXED METHOD RESEARCH',

    'QUALITATIVE' => 'QUALITATIVE RESEARCH',
    'QUALITATIVE RESEARCH' => 'QUALITATIVE RESEARCH',

    'QUANTITATIVE' => 'QUANTITATIVE RESEARCH',
    'QUANTITATIVE RESEARCH' => 'QUANTITATIVE RESEARCH'
];

if (isset($aliases[$research_type])) {
    $research_type = $aliases[$research_type];
}

/* -------------------------------------------------------------------
   CRITERIA SETS
---------------------------------------------------------------------*/

$criteria_sets = [
    'DEVELOPMENTAL RESEARCH' => [
        1 => 'Background: The proposal provides a clear and comprehensive introduction with discussion of international, national, and local background/context relevant to the product, system, or solution being developed. The need and context for development are clearly articulated.',
        2 => 'Gap and Rationale: The gap or problem being addressed is clearly identified and articulated, explaining what product, system, tool, method, or solution is needed and why. The rationale for developing this specific solution is clearly justified based on identified needs and its importance to the field or community.',
        3 => 'Significance of the Study: The significance and expected contributions of the project are clearly articulated, including practical applications, innovations, improvements to existing systems/processes, and potential impact on the field or community.',
        4 => 'Literature Review: Relevant peer-reviewed sources (international and national) are systematically reviewed to establish understanding of existing solutions, best practices, theoretical foundations, and prior development projects. The literature provides justification for the proposed development approach and design choices.',
        5 => 'Framework and Design Principles (if applicable): If used, the framework, design principles, or underlying concepts guiding the development are clearly described and justified. The framework provides foundation for the development approach and design decisions.',
        6 => 'Project Objectives and Expected Outcomes: Clear, specific, and measurable project objectives are stated. Expected outcomes or deliverables of the project are explicitly described. Objectives and outcomes are aligned with the identified need and logically derived from the literature review and framework (if applicable).',
        7 => 'Product, System, or Solution Specifications: The product, system, tool, method, or solution to be developed is clearly described with specific features, components, and specifications. Key functionalities, characteristics, or properties of the final product/system are clearly articulated. Design choices are justified.',
        8 => 'Development Methodology and Design Process: The development process, design methodology, or iterative approach is clearly described and appropriate for the type of product/system being developed. Design stages, phases, or cycles are explained with rationale. Integration of user feedback or testing phases is addressed if applicable.',
        9 => 'Target Users/Participants or Implementation Context: The intended users, beneficiaries, or implementation context for the product/system is clearly defined and described. Characteristics of the target population or context are specified. The relevance and appropriateness of the product/system for the target users/context are justified.',
        10 => 'Data Collection or User Testing Methods: Methods for gathering requirements, testing the product/system, or evaluating its effectiveness are clearly described. User feedback mechanisms, pilot testing, or evaluation procedures are specified. Timelines for testing and revision are realistic and feasible.',
        11 => 'Evaluation Criteria and Assessment Tools: Clear evaluation criteria for assessing the success or effectiveness of the developed product/system are specified. Instruments, rubrics, or methods for measuring whether objectives are achieved are described. Metrics for evaluating functionality, usability, or impact are identified.',
        12 => 'Resource Requirements and Feasibility: Required resources (materials, technology, personnel, budget, facilities) for development are clearly identified and justified. The feasibility of obtaining and utilizing these resources is demonstrated. Timeline for project completion is realistic given available resources.',
        13 => 'Quality Assurance and Validation Procedures: Procedures for ensuring quality, reliability, and validity of the product/system are described. Quality control measures, testing protocols, and validation procedures are specified. Plans for validation with end-users or stakeholders are addressed.',
        14 => 'Ethical Considerations and Compliance: Relevant ethical considerations for the development project are identified and addressed. If human participants are involved in testing or evaluation, informed consent and research ethics protocols are clearly described. Compliance with institutional or professional standards is addressed.',
        15 => 'Documentation: References are complete, accurate, and consistently formatted according to a recognized citation style. Project documentation includes clear instructions, user manuals, and technical specifications as required.'
    ],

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

    'QUALITATIVE RESEARCH' => [
        1 => 'Background: The study provides a clear and comprehensive introduction with discussion of international, national, and local background/context relevant to the research phenomenon. The context and relevance of the phenomenon across different levels are clearly articulated.',
        2 => 'Gap and Rationale: The research gap is clearly identified and articulated, explaining what is unknown or underdeveloped in current understanding of the phenomenon. The rationale for conducting the study is clearly justified based on the identified gap and its importance to the field.',
        3 => 'Significance of the Study: The significance and expected contributions of the study are clearly articulated, including theoretical contributions, practical implications, and/or contributions to understanding lived experiences or social phenomena.',
        4 => 'Literature Review: Relevant peer-reviewed sources (international and national) are systematically reviewed to establish understanding of the phenomenon and relevant theoretical perspectives. The literature provides context and justification for exploring the research objectives in depth.',
        5 => 'Framework (if applicable): If used, the framework is clearly described and justified. It provides foundation for the qualitative inquiry and guides interpretation of findings.',
        6 => 'Research Objectives: The main research objective is clearly stated and specific. Sub-objectives are logically derived from the main objective and collectively address the research focus. Each sub-objective is designed to be explored through the study.',
        7 => 'Definition of Terms: Key concepts, phenomena, and terms central to the study are clearly and operationally defined. Definitions provide clarity on how terms are understood and used within the context of the study, particularly terminology related to objectives.',
        8 => 'Population: The target population is clearly defined with specific inclusion and exclusion criteria, population characteristics, and accessibility described.',
        9 => 'Participant Selection and Sampling Method: Criteria for participant selection and estimated number of participants are clearly justified. The sampling method (purposive, convenience, snowball, theoretical, etc.) is appropriate and thoroughly described.',
        10 => 'Research Design: The qualitative research approach (phenomenology, grounded theory, ethnography, case study, narrative inquiry, or other) is appropriate for exploring the research objectives and is clearly justified. Design decisions are explained with rationale.',
        11 => 'Interview Guide: The interview guide is clearly presented with open-ended questions that are exploratory in nature. Each open-ended question is directly aligned with a specific sub-objective, and the guide is structured so that responses to all sub-objective questions collectively answer the main objective.',
        12 => 'Data Collection Methods: Data collection methods (interviews, focus groups, observations, documents, artifacts, etc.) are clearly described and appropriate for the research objectives. Data collection procedures, duration, and frequency are realistic and feasible. Multiple data sources strengthen the study.',
        13 => 'Data Analysis Procedures: The qualitative data analysis approach is clearly described (thematic analysis, phenomenological analysis, grounded theory coding, narrative analysis, etc.). The process for organizing, coding, and interpreting data is clearly explained with transparency in analytical procedures.',
        14 => 'Research Ethics: There is clear compliance with research ethics protocols. Informed consent and procedures are thoroughly described. Ethical considerations for sensitivity and privacy safeguards for participants are adequately addressed. Ethical considerations specific to the qualitative context are explicitly described.',
        15 => 'Citation Standards: References are complete, accurate, and properly formatted according to the required citation style (APA, MLA, Chicago, etc.). All sources cited in the text appear in the reference list and vice versa.'
    ],

    'QUANTITATIVE RESEARCH' => [
        1 => 'Background: The study provides a clear and comprehensive introduction with discussion of international, national, and local background/context relevant to the research problem. The context and significance of the issue across different levels are clearly articulated.',
        2 => 'Gap and Rationale: The research gap is clearly identified and articulated, explaining what is missing or unknown in the current literature. The rationale for conducting the study is clearly justified based on the identified gap and its importance to the field.',
        3 => 'Significance of the Study: The significance and expected contributions of the study are clearly articulated, including theoretical contributions, practical applications, and/or methodological implications for the field.',
        4 => 'Literature Review: Relevant peer-reviewed sources (international and national) are systematically reviewed to establish the theoretical and empirical foundation for each variable in the study. The literature comprehensively supports the conceptual framework, variable selection, and relationships among variables.',
        5 => 'Theoretical and Conceptual Framework: The theoretical framework is clearly described and justified. The conceptual model is clear and illustrates the relationships among all study variables, providing a solid basis for hypothesis/research question development.',
        6 => 'Problem Statement and Hypotheses: The main problem and sub-problems are clearly and specifically stated. Research hypotheses or research questions are testable and logically derived from the problem statement.',
        7 => 'Definition of Terms: All variables, concepts, and constructs are clearly and operationally defined.',
        8 => 'Population: The target population is clearly defined with specific inclusion and exclusion criteria, population characteristics, and accessibility described.',
        9 => 'Sampling Size and Sampling Method: The sample size is justified with statistical calculations or clear justification for the number of participants/observations. The sampling method is appropriate and thoroughly described.',
        10 => 'Research Design: The quantitative research design is appropriate for addressing the research problem and clearly justified based on the nature of variables, hypotheses/questions, and research context.',
        11 => 'Instrument: All measurement instruments are described with evidence of established reliability and validity, or new instruments demonstrate appropriate development procedures. Psychometric properties (Cronbach\'s alpha, test-retest reliability, construct validity) are provided or justified.',
        12 => 'Data Collection Procedures: Data collection procedures are clearly specified with detailed protocols, methods, and timeline. Data collection is feasible, realistic, and resource requirements are identified.',
        13 => 'Statistical Analysis Plan: The statistical analysis plan is appropriate for the research design, variables measured, and data characteristics. Statistical tests are aligned with research hypotheses/questions, assumptions are addressed, and analysis procedures are clearly described.',
        14 => 'Research Ethics: There is clear compliance with research ethics protocols, informed consent procedures are thoroughly described, and confidentiality safeguards and institutional requirements are adequately addressed.',
        15 => 'Citation Standards: References are complete, accurate, and properly formatted according to the required citation style (APA, MLA, Chicago, etc.). All sources cited in the text appear in the reference list and vice versa.'
    ]
];



$criteria = $criteria_sets[$research_type] ?? $default_criteria;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Proposal Assessment Form - <?php echo htmlspecialchars($group['research_title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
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
        
        @keyframes slideInLeft {
            from {
                opacity: 0;
                transform: translateX(-50px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        
        @keyframes pulse {
            0% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
            100% {
                transform: scale(1);
            }
        }
        
        @keyframes shimmer {
            0% {
                background-position: -200px 0;
            }
            100% {
                background-position: calc(200px + 100%) 0;
            }
        }
        
        body {
            background: #f8f9fa;
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            padding: 20px;
            animation: fadeInUp 1s ease-out;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            animation: slideInLeft 1.2s ease-out;
        }
        
        .back-button {
            background: #FFD700;
            color: #1e3c72;
            border: 3px solid #FFFFFF;
            padding: 12px 25px;
            border-radius: 30px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            margin-bottom: 20px;
            transition: all 0.4s ease;
            box-shadow: 0 8px 25px rgba(255, 215, 0, 0.3);
            font-weight: 600;
        }
        
        .back-button:hover {
            background: #FFA500;
            color: #1e3c72;
            transform: translateY(-3px) scale(1.05);
            box-shadow: 0 12px 35px rgba(255, 215, 0, 0.5);
            animation: pulse 0.6s ease-in-out;
        }
        
        .assessment-card {
            background: #FFFFFF;
            border-radius: 25px;
            box-shadow: 0 25px 50px rgba(65, 105, 225, 0.2);
            overflow: hidden;
            margin-bottom: 30px;
            border: 3px solid #FFD700;
            animation: fadeInUp 1.5s ease-out;
        }
        
        .card-header {
            background: #4169E1;
            color: white;
            padding: 40px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        
        .card-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: -200px;
            width: 200px;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            animation: shimmer 3s infinite;
        }
        
        .card-header h1 {
            font-size: 2.2rem;
            margin-bottom: 10px;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.3);
        }
        
        .card-header h2 {
            font-size: 1.5rem;
            margin-bottom: 8px;
            color: #FFD700;
        }
        
        .card-header h3 {
            font-size: 1.8rem;
            margin-top: 20px;
            color: #FFD700;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.3);
        }
        
        .card-body {
            padding: 40px;
            background: #FFFFFF;
        }
        
        .form-header {
            border: 3px solid #4169E1;
            margin-bottom: 30px;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 25px rgba(65, 105, 225, 0.1);
            animation: fadeInUp 1.8s ease-out;
        }
        
        .form-header table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .form-header td {
            border: 2px solid #4169E1;
            padding: 15px;
            font-weight: bold;
            background: #FFFFFF;
            transition: all 0.3s ease;
        }
        
        .form-header td:hover {
            background: #FFD700;
            transform: scale(1.02);
        }
        
        .control-no {
            background: #FFD700 !important;
            text-align: center;
            color: #1e3c72;
            font-weight: bold;
        }
        
        .assessment-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            border: 3px solid #4169E1;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 15px 35px rgba(65, 105, 225, 0.2);
            animation: fadeInUp 2s ease-out;
        }
        
        .assessment-table th {
            background: #4169E1;
            border: 2px solid #FFD700;
            padding: 15px;
            text-align: center;
            font-weight: bold;
            color: white;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.3);
        }
        
        .assessment-table td {
            border: 2px solid #4169E1;
            padding: 15px;
            vertical-align: middle;
            background: #FFFFFF;
            transition: all 0.3s ease;
        }
        
        .assessment-table tr:hover td {
            background: #FFD700;
            transform: scale(1.01);
            color: #1e3c72;
            font-weight: 600;
        }
        
        .score-summary {
            background: #4169E1;
            color: white;
            padding: 30px;
            border-radius: 20px;
            margin: 30px 0;
            text-align: center;
            box-shadow: 0 15px 35px rgba(255, 215, 0, 0.3);
            border: 3px solid #FFFFFF;
            animation: fadeInUp 2.2s ease-out;
        }
        
        .score-item {
            display: inline-block;
            margin: 0 30px;
            padding: 20px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 15px;
            transition: all 0.3s ease;
        }
        
        .score-item:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
        }
        
        .form-control {
            border: 3px solid #4169E1;
            border-radius: 15px;
            padding: 15px;
            transition: all 0.3s ease;
            background: #FFFFFF;
        }
        
        .form-control:focus {
            border-color: #FFD700;
            box-shadow: 0 0 20px rgba(255, 215, 0, 0.5);
            background: #FFFACD;
            transform: scale(1.02);
        }
        
        .submit-btn {
            background: #FFD700;
            color: #1e3c72;
            border: 3px solid #FFFFFF;
            padding: 20px 50px;
            border-radius: 30px;
            font-size: 1.3rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.4s ease;
            width: 100%;
            margin-top: 30px;
            box-shadow: 0 15px 35px rgba(255, 215, 0, 0.3);
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.3);
            animation: fadeInUp 2.8s ease-out;
        }
        
        .submit-btn:hover {
            background: #4169E1;
            color: white;
            transform: translateY(-5px) scale(1.02);
            box-shadow: 0 20px 45px rgba(65, 105, 225, 0.4);
            animation: pulse 0.8s ease-in-out;
        }
        
        .alert-success {
            background: #90EE90;
            border-color: #228B22;
            color: #006400;
        }
        
        .alert-danger {
            background: #FFB6C1;
            border-color: #DC143C;
            color: #8B0000;
        }
        
        .percentage-conversion {
            background: #F0F8FF;
            border: 3px solid #4169E1;
            padding: 25px;
            margin: 25px 0;
            border-radius: 20px;
            box-shadow: 0 10px 25px rgba(65, 105, 225, 0.1);
            animation: fadeInUp 2s ease-out;
        }
        
        .conversion-table td {
            padding: 8px 12px;
            border: 2px solid #4169E1;
            background: #FFFFFF;
            transition: all 0.3s ease;
        }
        
        .conversion-table td:hover {
            background: #FFD700;
            color: #1e3c72;
            font-weight: bold;
            transform: scale(1.05);
        }
        
        /* Responsive animations */
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }
            
            .score-item {
                display: block;
                margin: 10px 0;
            }
            
            .card-header h1 {
                font-size: 1.8rem;
            }
            
        /* Submitted notice styling */
        .submitted-notice {
            background: #10b981;
            color: #ffffff;
            padding: 16px 24px;
            border-radius: 12px;
            text-align: center;
            font-weight: 600;
            margin-top: 24px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        /* Disabled radio buttons styling */
        .rating-checkbox:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        textarea[readonly] {
            background-color: #f8fafc;
            cursor: not-allowed;
            opacity: 0.8;
        }
        
        .form-control-plaintext {
            padding: 0.375rem 0;
            margin-bottom: 0;
            font-size: 1rem;
            line-height: 1.5;
            color: #212529;
            background-color: transparent;
            border: solid transparent;
            border-width: 1px 0;
        }
        
        .alert-info {
            background: linear-gradient(135deg, #dbeafe 0%, #f0f9ff 100%);
            border: 2px solid #3b82f6;
            color: #1e40af;
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 20px;
        }
}
        
    </style>
</head>
<body>
    <div class="container">
        <a href="proposal_assessment.php?group=<?php echo $group_id; ?>" class="back-button">
            <i class="fas fa-arrow-left me-2"></i>Back to Assessment Options
        </a>
        
        <div class="assessment-card">
            <div class="card-header">
                <hr style="border-color: #FFD700; margin: 20px 0; border-width: 2px;">
                <h3>RESEARCH PROPOSAL ASSESSMENT FORM<?php echo $research_type ? ' - ' . htmlspecialchars($research_type) : ''; ?></h3>
            </div>
            
            <div class="card-body">
                <?php if ($is_submitted): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Assessment Completed:</strong> This assessment has been submitted and cannot be modified to maintain evaluation integrity.
                    </div>
                <?php endif; ?>

                <?php if (isset($success_message)): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i><?php echo $success_message; ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_message; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="assessment-form">
                    <div class="form-group mb-4">
                        <label for="date" class="form-label">Date:</label>
                        <?php if ($is_submitted): ?>
                            <span class="form-control-plaintext"><?php echo htmlspecialchars($assessment['date']); ?></span>
                            <input type="hidden" name="date" value="<?php echo htmlspecialchars($assessment['date']); ?>">
                        <?php else: ?>
                            <input type="date" name="date" id="date" class="form-control" 
                                   value="<?php echo $assessment['date'] ?? date('Y-m-d'); ?>" readonly>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group mb-4">
                        <label for="research_title" class="form-label">Research Title:</label>
                        <?php if ($is_submitted): ?>
                            <span class="form-control-plaintext"><?php echo htmlspecialchars($assessment['research_title'] ?? $group['research_title']); ?></span>
                            <input type="hidden" name="research_title" value="<?php echo htmlspecialchars($assessment['research_title'] ?? $group['research_title']); ?>">
                        <?php else: ?>
                            <input type="text" name="research_title" id="research_title" class="form-control" 
                                   value="<?php echo htmlspecialchars($assessment['research_title'] ?? $group['research_title']); ?>" readonly>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Assessment Table -->
                    <table class="assessment-table">
                        <thead>
                            <tr>
                                <th rowspan="2">No.</th>
                                <th rowspan="2">Review Parameters</th>
                                <th colspan="5">Rating Scale</th>
                            </tr>
                            <tr>
                                <th>5<br>Excellent</th>
                                <th>4<br>Very Good</th>
                                <th>3<br>Good</th>
                                <th>2<br>Fair</th>
                                <th>1<br>Poor</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($criteria as $num => $criterion): ?>
                            <tr>
                                <td style="text-align: center; font-weight: bold; color: #1e3c72;"><?php echo $num; ?></td>
                                <td class="criteria-cell"><?php echo $criterion; ?></td>
                                <?php for ($rating = 5; $rating >= 1; $rating--): ?>
                                <td class="rating-cell">
                                    <div class="checkbox-container">
                                        <input type="radio" name="criterion_<?php echo $num; ?>" 
                                               value="<?php echo $rating; ?>" 
                                               class="rating-checkbox"
                                               <?php echo (isset($assessment["criterion_$num"]) && $assessment["criterion_$num"] == $rating) ? 'checked' : ''; ?>
                                               <?php echo $is_submitted ? 'disabled' : ''; ?>
                                               onchange="calculateTotal()" required>
                                    </div>
                                </td>
                                <?php endfor; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- Score Summary (without grade) -->
                    <div class="score-summary" id="score-summary" style="display: none;">
                        <h5><i class="fas fa-chart-line me-2"></i>Assessment Summary</h5>
                        <div class="score-item">
                            <div class="score-value" id="total-score">0</div>
                            <div>Total Score (out of 75)</div>
                        </div>
                        <div class="score-item">
                            <div class="score-value" id="percentage-score">0%</div>
                            <div>Percentage</div>
                        </div>
                    </div>

                    <!-- Comments Section -->
                    

                    <?php if (!$is_submitted): ?>
                        <button type="submit" class="submit-btn">
                            <i class="fas fa-save me-2"></i>Submit Assessment
                        </button>
                    <?php else: ?>
                        <div class="submitted-notice">
                            <i class="fas fa-check-circle me-2"></i>
                            Assessment submitted successfully. No further changes allowed.
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <script>
        function calculateTotal() {
            let totalScore = 0;
            let completedCriteria = 0;
            
            for (let i = 1; i <= 15; i++) {
                const radios = document.querySelectorAll(`input[name="criterion_${i}"]:checked`);
                if (radios.length > 0) {
                    totalScore += parseInt(radios[0].value);
                    completedCriteria++;
                }
            }
            
            if (completedCriteria > 0) {
                const maxScore = 75; // 15 criteria × 5 points
                const percentage = (totalScore / maxScore) * 100;
                
                document.getElementById('total-score').textContent = totalScore;
                document.getElementById('percentage-score').textContent = percentage.toFixed(1) + '%';
                document.getElementById('score-summary').style.display = 'block';
                
                // Add animation to score summary when it appears
                const scoreSummary = document.getElementById('score-summary');
                scoreSummary.style.animation = 'fadeInUp 0.8s ease-out';
            } else {
                document.getElementById('score-summary').style.display = 'none';
            }
        }
        
        // Calculate on page load if there are existing values
        document.addEventListener('DOMContentLoaded', function() {
            calculateTotal();
            
            // Add staggered animation to table rows
            const rows = document.querySelectorAll('.assessment-table tbody tr');
            rows.forEach((row, index) => {
                row.style.animation = `fadeInUp ${0.5 + (index * 0.1)}s ease-out`;
            });
        });
        
        // Add click animation to radio buttons
        document.querySelectorAll('.rating-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                this.style.animation = 'pulse 0.5s ease-in-out';
                setTimeout(() => {
                    this.style.animation = '';
                }, 500);
            });
        });
    </script>
</body>
</html>
