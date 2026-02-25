<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

$group_id = $_GET['group'] ?? null;
$member_id = $_GET['member'] ?? null;

if (!$group_id || !$member_id) {
    header('Location: assigned_groups.php');
    exit();
}

// Get group and member details
$stmt = $conn->prepare("SELECT * FROM research_groups WHERE id = ?");
$stmt->execute([$group_id]);
$group = $stmt->fetch();

$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$member_id]);
$member = $stmt->fetch();

if (!$group || !$member) {
    header('Location: assigned_groups.php');
    exit();
}

// Check for existing assessment
$stmt = $conn->prepare("SELECT * FROM individual_assessments WHERE group_id = ? AND member_id = ? AND panelist_id = ?");
$stmt->execute([$group_id, $member_id, $_SESSION['user_id']]);
$assessment = $stmt->fetch();

// Check if assessment is already submitted (read-only mode)
$is_submitted = $assessment ? true : false;

// Handle form submission - only allow if not already submitted
if ($_POST && !$is_submitted) {
    // New validation: require a selection for all criteria (1–5)
    $missingCriteria = [];
    for ($i = 1; $i <= 5; $i++) {
        if (!isset($_POST["criterion_$i"]) || $_POST["criterion_$i"] === '') {
            $missingCriteria[] = $i;
        }
    }
    if (!empty($missingCriteria)) {
        $error_message = "Please select a score for all criteria before submitting.";
    }

    $criteria_scores = [];
    $total_score = 0;
    
    // Calculate total score from radio button selections
    for ($i = 1; $i <= 5; $i++) {
        $score = isset($_POST["criterion_$i"]) ? (int)$_POST["criterion_$i"] : 0;
        $criteria_scores[] = $score;
        $total_score += $score;
    }
    
    $max_possible = 25;
    $total_percentage = ($total_score / $max_possible) * 100;
    $average_percentage = $total_percentage;
    
    // Determine grade based on total percentage
    $grade = '';
    if ($total_percentage >= 95) $grade = 'A+';
    else if ($total_percentage >= 90) $grade = 'A';
    else if ($total_percentage >= 85) $grade = 'B+';
    else if ($total_percentage >= 80) $grade = 'B';
    else if ($total_percentage >= 75) $grade = 'C+';
    else if ($total_percentage >= 70) $grade = 'C';
    else if ($total_percentage >= 65) $grade = 'D+';
    else if ($total_percentage >= 60) $grade = 'D';
    else $grade = 'F';
    
    // Only proceed with DB write if validation passed
    if (!isset($error_message)) {
        try {
            if ($assessment) {
                // Update existing assessment
                $stmt = $conn->prepare("UPDATE individual_assessments SET 
                    date = ?, average_percentage = ?, grade_equivalent = ?, 
                    criterion_1 = ?, criterion_2 = ?, criterion_3 = ?, criterion_4 = ?, criterion_5 = ?,
                    comments = ?, updated_at = NOW()
                    WHERE group_id = ? AND member_id = ? AND panelist_id = ?");
                
                $params = [
                    $_POST['date'], $average_percentage, $grade
                ];
                for ($i = 1; $i <= 5; $i++) {
                    $params[] = isset($_POST["criterion_$i"]) ? (int)$_POST["criterion_$i"] : 0;
                }
                $params[] = $_POST['comments'] ?? '';
                $params[] = $group_id;
                $params[] = $member_id;
                $params[] = $_SESSION['user_id'];
                
                $stmt->execute($params);
            } else {
                // Insert new assessment
                $stmt = $conn->prepare("INSERT INTO individual_assessments 
                    (group_id, member_id, panelist_id, date, average_percentage, grade_equivalent,
                    criterion_1, criterion_2, criterion_3, criterion_4, criterion_5, comments, created_at) VALUES 
                    (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                
                $params = [
                    $group_id, $member_id, $_SESSION['user_id'], $_POST['date'], 
                    $average_percentage, $grade
                ];
                for ($i = 1; $i <= 5; $i++) {
                    $params[] = isset($_POST["criterion_$i"]) ? (int)$_POST["criterion_$i"] : 0;
                }
                $params[] = $_POST['comments'] ?? '';
                
                $stmt->execute($params);
            }
            
            $success_message = "Individual assessment submitted successfully!";
            
            // Refresh assessment data
            $stmt = $conn->prepare("SELECT * FROM individual_assessments WHERE group_id = ? AND member_id = ? AND panelist_id = ?");
            $stmt->execute([$group_id, $member_id, $_SESSION['user_id']]);
            $assessment = $stmt->fetch();
            
        } catch (Exception $e) {
            $error_message = "Error submitting assessment: " . $e->getMessage();
        }
    }
}

// Define criteria for individual assessment
$criteria = [
    1 => [
        'name' => 'Knowledge and Understanding',
        'description' => 'The researcher demonstrates comprehensive, in-depth knowledge of all aspects of the research proposal including the research problem, literature review, theoretical framework, research objectives/hypotheses, methodology, and data analysis plan. Responses reveal thorough understanding and mastery of the proposed work.'
    ],
    2 => [
        'name' => 'Communication and Presentation Skills',
        'description' => 'The researcher presents the proposal clearly, logically, and coherently. Explanations of research objectives, design choices, and methodology are well-organized and appropriate for the audience. The researcher speaks with confidence, uses proper terminology, and articulates complex concepts with precision and clarity.'
    ],
    3 => [
        'name' => 'Critical Thinking and Justification',
        'description' => 'The researcher demonstrates strong critical thinking by analyzing questions thoughtfully, justifying methodological choices, explaining the rationale for research design decisions, and recognizing potential limitations and challenges. The researcher synthesizes literature to support proposal decisions.'
    ],
    4 => [
        'name' => 'Responsiveness and Engagement with Questions',
        'description' => 'The researcher directly addresses questions posed about the proposal, provides complete and substantive answers, and demonstrates flexibility in addressing follow-up inquiries and suggestions. The researcher acknowledges areas needing refinement appropriately and remains open to feedback.'
    ],
    5 => [
        'name' => 'Proposal Quality and Research Readiness',
        'description' => 'The researcher clearly articulates the significance of the proposed research, demonstrates feasibility of the study, explains how the research addresses identified gaps, and conveys confidence in the proposal\'s quality and readiness for implementation.'
    ]
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Individual Assessment - <?php echo htmlspecialchars($member['full_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --navy-blue: #1e40af;
            --bright-yellow: #fbbf24;
            --golden-yellow: #f59e0b;
            --light-yellow: #e3e650ff;
            --white: #ffffff;
            --off-white: #f8fafc;
            --text-dark: #1f2937;
            --text-gray: #6b7280;
            --border-light: #e5e7eb; 
            --success: #10b981;
            --danger: #ef4444;
            --shadow-light: rgba(0, 0, 0, 0.1);
            --shadow-medium: rgba(0, 0, 0, 0.15);
        }

        body {
            background: var(--off-white);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text-dark);
            line-height: 1.6;
        }
        
        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 24px;
        }
        
        .back-button {
            background: var(--primary-blue);
            color: var(--white);
            border: none;
            padding: 12px 24px;
            border-radius: 10px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            margin-bottom: 24px;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            box-shadow: 0 3px 6px var(--shadow-light);
        }
        
        .back-button:hover {
            background: var(--navy-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: 0 5px 12px var(--shadow-medium);
        }
        
        .back-button i {
            color: var(--bright-yellow);
        }
        
        .assessment-card {
            background: var(--white);
            border: none;
            border-radius: 16px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px var(--shadow-light);
            overflow: hidden;
            border-top: 5px solid var(--bright-yellow);
        }
        
        .form-header {
            background: var(--primary-blue);
            color: var(--white);
            padding: 32px 24px;
            text-align: center;
            position: relative;
        }
        
        .form-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--bright-yellow);
        }
        
        .form-title {
            font-weight: 700;
            font-size: 20px;
            margin-bottom: 28px;
            color: var(--white);
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        }
        
        .form-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .info-row {
            display: grid;
            grid-template-columns: 130px 1fr;
            border: 2px solid var(--border-light);
            border-radius: 10px;
            overflow: hidden;
            background: var(--white);
            box-shadow: 0 2px 4px var(--shadow-light);
        }
        
        .info-label {
            background: var(--light-yellow);
            padding: 14px 12px;
            border-right: 2px solid var(--border-light);
            font-weight: 600;
            color: var(--navy-blue);
            display: flex;
            align-items: center;
            font-size: 13px;
        }
        
        .info-value {
            padding: 14px 12px;
            background: var(--white);
            color: var(--text-dark);
            font-weight: 500;
        }
        
        .research-title-row {
            display: grid;
            grid-template-columns: 130px 1fr;
            border: 2px solid var(--border-light);
            border-radius: 10px;
            margin-bottom: 0;
            overflow: hidden;
            background: var(--white);
            box-shadow: 0 2px 4px var(--shadow-light);
        }
        
        .assessment-table {
            width: 100%;
            border-collapse: collapse;
            border: 2px solid var(--border-light);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 8px var(--shadow-light);
            margin: 20px 0;
        }
        
        .assessment-table th {
            background: var(--primary-blue);
            color: var(--white);
            border: 1px solid var(--secondary-blue);
            padding: 16px 12px;
            text-align: center;
            font-weight: 700;
            font-size: 14px;
        }
        
        .assessment-table td {
            border: 1px solid var(--border-light);
            padding: 16px 12px;
            vertical-align: top;
            background: var(--white);
            width: 12%;
            text-align: center;
        }
        
        .parameter-header {
            background: var(--light-yellow) !important;
            color: var(--navy-blue) !important;
            font-weight: 700;
            text-align: left;
            width: 40%;
            font-size: 13px;
            padding-left: 20px;
        }
        
        .score-column {
            width: 12%;
            text-align: center;
            background: var(--secondary-blue) !important;
            color: var(--white) !important;
            font-weight: 600;
        }
        
        .criteria-description {
            width: 40%;
            font-size: 13px;
            line-height: 1.6;
            text-align: justify;
            color: var(--text-dark);
            padding: 8px 15px;
        }
        
        .radio-container {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100%;
            margin-top: 12px;
            padding: 8px;
        }
        
        .custom-radio {
            width: 22px;
            height: 22px;
            cursor: pointer;
            accent-color: var(--bright-yellow);
            transform: scale(1.2);
        }
        
        .assessment-summary {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            border: 2px solid var(--primary-blue);
            border-radius: 12px;
            padding: 20px;
            margin: 20px 0;
            text-align: center;
        }
        
        .summary-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 15px;
        }
        
        .summary-content {
            display: flex;
            justify-content: space-around;
            align-items: center;
        }
        
        .summary-score, .summary-percentage {
            font-size: 16px;
            font-weight: 600;
            color: var(--dark-gray);
        }
        
        .summary-score span, .summary-percentage span {
            color: var(--primary-blue);
            font-size: 18px;
        }
        
        .summary-score {
            font-size: 18px;
            font-weight: 600;
            color: var(--navy-blue);
        }
        
        .summary-percentage {
            font-size: 18px;
            font-weight: 600;
            color: var(--primary-blue);
            margin-top: 8px;
            text-align: center;
        }
        
        .summary-range {
            font-size: 18px;
            font-weight: 600;
            color: var(--navy-blue);
        }
        
        .comments-section {
            margin: 28px 0;
            padding: 20px;
            background: var(--light-blue);
            border-radius: 12px;
            border-left: 5px solid var(--primary-blue);
        }
        
        .comments-header {
            display: flex;
            align-items: center;
            margin-bottom: 16px;
            font-size: 18px;
            font-weight: 700;
            color: var(--primary-blue);
        }
        
        .comments-header i {
            color: var(--bright-yellow);
            margin-right: 8px;
            font-size: 20px;
        }
        
        .form-control {
            border: 2px solid var(--border-light);
            border-radius: 10px;
            padding: 14px 16px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: var(--white);
        }
        
        .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.15);
            outline: none;
            background: var(--white);
        }
        
        .submit-btn {
            background: var(--primary-blue);
            color: var(--white);
            border: none;
            padding: 18px 40px;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            width: 100%;
            margin-top: 28px;
            transition: all 0.3s ease;
            box-shadow: 0 6px 15px var(--shadow-medium);
            position: relative;
            overflow: hidden;
        }
        
        .submit-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }
        
        .submit-btn:hover::before {
            left: 100%;
        }
        
        .submit-btn:hover {
            background: var(--navy-blue);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px var(--shadow-medium);
        }
        
        .submit-btn i {
            color: var(--bright-yellow);
        }
        
        .alert {
            border-radius: 10px;
            padding: 16px 20px;
            margin-bottom: 24px;
            border: none;
            font-weight: 600;
            box-shadow: 0 3px 6px var(--shadow-light);
        }
        
        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
            border-left: 5px solid var(--success);
        }
        
        .alert-danger {
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border-left: 5px solid var(--danger);
        }
        
        /* Enhanced hover effects */
        .assessment-table tbody tr:hover {
            background: var(--light-blue);
            transition: background-color 0.2s ease;
        }
        
        .custom-radio:hover {
            transform: scale(1.3);
            transition: transform 0.2s ease;
        }
        
        /* Enhanced responsive design */
        @media (max-width: 768px) {
            .container {
                padding: 16px;
            }
            
            .form-info {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            
            .info-row,
            .research-title-row {
                grid-template-columns: 1fr;
            }
            
            .info-label {
                border-right: none;
                border-bottom: 2px solid var(--border-light);
            }
            
            .assessment-table {
                font-size: 12px;
            }
            
            .assessment-table th,
            .assessment-table td {
                padding: 12px 8px;
            }
            
            .summary-score {
                font-size: 40px;
            }
            
            .form-title {
                font-size: 18px;
            }
        }
        
        /* Additional visual enhancements */
        .assessment-card {
            transition: transform 0.3s ease;
        }
        
        .assessment-card:hover {
            transform: translateY(-2px);
        }
        
        .info-row:hover,
        .research-title-row:hover {
            box-shadow: 0 4px 8px var(--shadow-light);
            transition: box-shadow 0.3s ease;
        }

        /* Submitted notice styling */
.submitted-notice {
    background: var(--success);
    color: var(--white);
    padding: 16px 24px;
    border-radius: 12px;
    text-align: center;
    font-weight: 600;
    margin-top: 24px;
    box-shadow: 0 4px 8px var(--shadow-medium);
}

/* Disabled form elements styling */
.custom-radio[type="radio"]:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

textarea[readonly] {
    background-color: var(--off-white);
    cursor: not-allowed;
    opacity: 0.8;
}

.alert-info {
    background: linear-gradient(135deg, #dbeafe 0%, #f0f9ff 100%);
    border: 2px solid var(--primary-blue);
    color: var(--primary-blue);
    border-radius: 12px;
    padding: 16px 20px;
    margin-bottom: 20px;
}
    </style>
</head>
<body>
    <div class="container">
        <a href="proposal_assessment.php?group=<?php echo $group_id; ?>" class="back-button">
            <i class="fas fa-arrow-left me-2"></i>Back to Assessment Options
        </a>
        
        <div class="assessment-card">
            <div class="form-header">
                <div class="form-title">PROPOSAL DEFENSE INDIVIDUAL ASSESSMENT FORM</div>
                
                <div class="form-info">
                    <div class="info-row">
                        <div class="info-label">Date</div>
                        <div class="info-value">
                            <?php if ($is_submitted): ?>
                                <span><?php echo htmlspecialchars($assessment['date']); ?></span>
                            <?php else: ?>
                                <input type="date" name="date" class="form-control" 
                                       value="<?php echo $assessment['date'] ?? date('Y-m-d'); ?>" 
                                       style="border: none; background: transparent;" required>
                            <?php endif; ?>
                        </div>
                    </div>
                   
                </div>
                
                <div class="info-row">
                    <div class="info-label">Presentor</div>
                    <div class="info-value"><?php echo htmlspecialchars($member['full_name']); ?></div>
                </div>
                
                <div class="research-title-row">
                    <div class="info-label">Research Title</div>
                    <div class="info-value"><?php echo htmlspecialchars($group['research_title'] ?? 'Research Title Not Set'); ?></div>
                </div>
            </div>
            
            <div style="padding: 20px;">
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

                <!-- Client-side validation error -->
                <div id="validation-error" class="alert alert-danger" style="display: none;">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    Please select a score for all criteria before submitting.
                </div>

                <form method="POST" class="assessment-form">
                    <input type="hidden" name="date" value="<?php echo $assessment['date'] ?? date('Y-m-d'); ?>">
                    
                    <table class="assessment-table">
                        <thead>
                            <tr>
                                <th class="parameter-header">Assessment Parameters</th>
                                <th class="score-column">Excellent (5)</th>
                                <th class="score-column">Very Good (4)</th>
                                <th class="score-column">Good (3)</th>
                                <th class="score-column">Fair (2)</th>
                                <th class="score-column">Poor (1)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($criteria as $num => $criterion): ?>
                            <tr>
                                <td class="criteria-description">
                                    <div style="font-weight:700;color:var(--navy-blue)"><?php echo $criterion['name']; ?></div>
                                    <div><?php echo $criterion['description']; ?></div>
                                </td>
                                <td>
                                    <div class="radio-container">
                                        <input type="radio" name="criterion_<?php echo $num; ?>" 
                                               class="custom-radio" value="5"
                                               <?php echo (isset($assessment["criterion_$num"]) && $assessment["criterion_$num"] == 5) ? 'checked' : ''; ?>
                                               <?php echo $is_submitted ? 'disabled' : ''; ?>
                                               onchange="calculateTotal()"
                                               <?php echo !$is_submitted ? 'required' : ''; ?>>
                                    </div>
                                </td>
                                <td>
                                    <div class="radio-container">
                                        <input type="radio" name="criterion_<?php echo $num; ?>" 
                                               class="custom-radio" value="4"
                                               <?php echo (isset($assessment["criterion_$num"]) && $assessment["criterion_$num"] == 4) ? 'checked' : ''; ?>
                                               <?php echo $is_submitted ? 'disabled' : ''; ?>
                                               onchange="calculateTotal()">
                                    </div>
                                </td>
                                <td>
                                    <div class="radio-container">
                                        <input type="radio" name="criterion_<?php echo $num; ?>" 
                                               class="custom-radio" value="3"
                                               <?php echo (isset($assessment["criterion_$num"]) && $assessment["criterion_$num"] == 3) ? 'checked' : ''; ?>
                                               <?php echo $is_submitted ? 'disabled' : ''; ?>
                                               onchange="calculateTotal()">
                                    </div>
                                </td>
                                <td>
                                    <div class="radio-container">
                                        <input type="radio" name="criterion_<?php echo $num; ?>" 
                                               class="custom-radio" value="2"
                                               <?php echo (isset($assessment["criterion_$num"]) && $assessment["criterion_$num"] == 2) ? 'checked' : ''; ?>
                                               <?php echo $is_submitted ? 'disabled' : ''; ?>
                                               onchange="calculateTotal()">
                                    </div>
                                </td>
                                <td>
                                    <div class="radio-container">
                                        <input type="radio" name="criterion_<?php echo $num; ?>" 
                                               class="custom-radio" value="1"
                                               <?php echo (isset($assessment["criterion_$num"]) && $assessment["criterion_$num"] == 1) ? 'checked' : ''; ?>
                                               <?php echo $is_submitted ? 'disabled' : ''; ?>
                                               onchange="calculateTotal()">
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- Assessment Summary -->
                    <div class="assessment-summary" id="assessment-summary">
                        <div class="summary-title">Assessment Summary</div>
                        <div class="summary-content">
                            <div class="summary-score">Score: <span id="total-score">0</span></div>
                            <div class="summary-percentage">Percentage: <span id="percentage-display">0.00%</span></div>
                        </div>
                    </div>

                    <!-- Comments Section -->
                    

                    <?php if (!$is_submitted): ?>
                        <button type="submit" class="submit-btn">
                            <i class="fas fa-save me-2"></i>Submit Individual Assessment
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
            let selectedCount = 0;
            
            for (let i = 1; i <= 5; i++) {
                const radios = document.querySelectorAll(`input[name="criterion_${i}"]`);
                for (let radio of radios) {
                    if (radio.checked) {
                        totalScore += parseInt(radio.value);
                        selectedCount++;
                        break;
                    }
                }
            }
            
            const percentage = (totalScore / 25) * 100;
            
            document.getElementById('total-score').textContent = totalScore;
            document.getElementById('percentage-display').textContent = percentage.toFixed(2) + '%';
            
            // Always show the assessment summary
            document.getElementById('assessment-summary').style.display = 'block';
        }
        
        // Calculate on page load if there are existing values
        document.addEventListener('DOMContentLoaded', function() {
            calculateTotal();
        
        
            // Client-side validation: ensure all 5 criteria have a selection
            const form = document.querySelector('.assessment-form');
            if (form) {
                form.addEventListener('submit', function(e) {
                    let allSelected = true;
                    for (let i = 1; i <= 5; i++) {
                        const selected = document.querySelector(`input[name="criterion_${i}"]:checked`);
                        if (!selected) {
                            allSelected = false;
                            break;
                        }
                    }
                    if (!allSelected) {
                        e.preventDefault();
                        const errorBox = document.getElementById('validation-error');
                        if (errorBox) {
                            errorBox.style.display = 'block';
                            errorBox.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i>Please select a score for all criteria before submitting.';
                        }
                        // Focus the first missing criterion group
                        for (let i = 1; i <= 5; i++) {
                            const selected = document.querySelector(`input[name="criterion_${i}"]:checked`);
                            if (!selected) {
                                const firstRadio = document.querySelector(`input[name="criterion_${i}"]`);
                                if (firstRadio) firstRadio.focus();
                                break;
                            }
                        }
                    }
            });
        }
    });
</script>
</body>
</html>
