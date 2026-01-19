<?php
session_start();
require_once '../db/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'panelist') {
    header('Location: ../index.php');
    exit();
}

$group_id = $_GET['group'] ?? null;
if (!$group_id) {
    header('Location: assigned_groups.php');
    exit();
}

// Add attendance check before allowing access to evaluation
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
    header("Location: assigned_groups.php?error=Access+denied.+You+must+be+marked+as+Present+to+submit+evaluations.");
    exit;
}

// Get group details
$stmt = $pdo->prepare("SELECT * FROM research_groups WHERE id = ?");
$stmt->execute([$group_id]);
$group = $stmt->fetch();

if (!$group) {
    header('Location: assigned_groups.php');
    exit();
}

// Check for existing assessment
$stmt = $pdo->prepare("SELECT * FROM group_assessments WHERE group_id = ? AND panelist_id = ?");
$stmt->execute([$group_id, $_SESSION['user_id']]);
$assessment = $stmt->fetch();

// Handle form submission
if ($_POST) {
    $criteria_scores = [];
    $total_percentage = 0;
    
    // Calculate total percentage from all criteria
    for ($i = 1; $i <= 15; $i++) {
        if (isset($_POST["criterion_$i"])) {
            $percentage = (int)$_POST["criterion_$i"];
            $criteria_scores[] = $percentage;
            $total_percentage += $percentage;
        }
    }
    
    $average_percentage = count($criteria_scores) > 0 ? $total_percentage / count($criteria_scores) : 0;
    
    // Determine grade based on average percentage
    $grade = '';
    if ($average_percentage >= 95) $grade = 'A+';
    else if ($average_percentage >= 90) $grade = 'A';
    else if ($average_percentage >= 85) $grade = 'B+';
    else if ($average_percentage >= 80) $grade = 'B';
    else if ($average_percentage >= 75) $grade = 'C+';
    else if ($average_percentage >= 70) $grade = 'C';
    else if ($average_percentage >= 65) $grade = 'D+';
    else if ($average_percentage >= 60) $grade = 'D';
    else $grade = 'F';
    
    try {
        if ($assessment) {
            // Update existing assessment
            $stmt = $pdo->prepare("UPDATE group_assessments SET 
                date = ?, research_title = ?, total_percentage = ?, average_percentage = ?, grade_equivalent = ?, 
                criterion_1 = ?, criterion_2 = ?, criterion_3 = ?, criterion_4 = ?, criterion_5 = ?,
                criterion_6 = ?, criterion_7 = ?, criterion_8 = ?, criterion_9 = ?, criterion_10 = ?,
                criterion_11 = ?, criterion_12 = ?, criterion_13 = ?, criterion_14 = ?, criterion_15 = ?,
                comments = ?, updated_at = NOW()
                WHERE group_id = ? AND panelist_id = ?");
            
            $params = [
                $_POST['date'], $_POST['research_title'], $total_percentage, $average_percentage, $grade
            ];
            for ($i = 1; $i <= 15; $i++) {
                $params[] = $_POST["criterion_$i"] ?? 0;
            }
            $params[] = $_POST['comments'] ?? '';
            $params[] = $group_id;
            $params[] = $_SESSION['user_id'];
            
            $stmt->execute($params);
        } else {
            // Insert new assessment
            $stmt = $pdo->prepare("INSERT INTO group_assessments 
                (group_id, panelist_id, date, research_title, total_percentage, average_percentage, grade_equivalent,
                criterion_1, criterion_2, criterion_3, criterion_4, criterion_5, criterion_6, criterion_7, criterion_8,
                criterion_9, criterion_10, criterion_11, criterion_12, criterion_13, criterion_14, criterion_15,
                comments, created_at) VALUES 
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            
            $params = [
                $group_id, $_SESSION['user_id'], $_POST['date'], $_POST['research_title'], 
                $total_percentage, $average_percentage, $grade
            ];
            for ($i = 1; $i <= 15; $i++) {
                $params[] = $_POST["criterion_$i"] ?? 0;
            }
            $params[] = $_POST['comments'] ?? '';
            
            $stmt->execute($params);
        }
        
        $success_message = "Group assessment submitted successfully!";
        
        // Refresh assessment data
        $stmt = $pdo->prepare("SELECT * FROM group_assessments WHERE group_id = ? AND panelist_id = ?");
        $stmt->execute([$group_id, $_SESSION['user_id']]);
        $assessment = $stmt->fetch();
        
    } catch (Exception $e) {
        $error_message = "Error submitting assessment: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Group Proposal Assessment - <?php echo htmlspecialchars($group['research_title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .back-button {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: 2px solid rgba(255, 255, 255, 0.3);
            padding: 10px 20px;
            border-radius: 25px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }
        
        .back-button:hover {
            background: rgba(255, 255, 255, 0.3);
            color: white;
            transform: translateY(-2px);
        }
        
        .assessment-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            margin-bottom: 30px;
        }
        
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .card-header h1 {
            margin: 0;
            font-size: 2rem;
            font-weight: 600;
        }
        
        .card-body {
            padding: 40px;
        }
        
        .section-title {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 25px;
            border-radius: 10px;
            margin: 30px 0 20px 0;
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
        }
        
        .form-control {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .form-control[readonly] {
            background-color: #f8f9fa;
            cursor: default;
        }
        
        .criteria-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .criteria-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }
        
        .criteria-table td {
            padding: 15px;
            border-bottom: 1px solid #e9ecef;
        }
        
        .criteria-row:hover {
            background-color: #f8f9fa;
        }
        
        .percentage-input {
            width: 80px;
            text-align: center;
            border: 2px solid #e9ecef;
            border-radius: 5px;
            padding: 8px;
        }
        
        .percentage-input:focus {
            border-color: #667eea;
            outline: none;
        }
        
        .score-display {
            background: linear-gradient(135deg, #ffd89b 0%, #19547b 100%);
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin: 30px 0;
            text-align: center;
        }
        
        .score-display h4 {
            margin-bottom: 20px;
            font-weight: 600;
        }
        
        .score-metric {
            background: rgba(255, 255, 255, 0.2);
            border-radius: 10px;
            padding: 20px;
            margin: 10px;
        }
        
        .metric-label {
            font-size: 0.9rem;
            opacity: 0.9;
            margin-bottom: 5px;
        }
        
        .total-score {
            font-size: 2.5rem;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .metric-subtitle {
            font-size: 0.8rem;
            opacity: 0.8;
        }
        
        .submit-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 40px;
            border-radius: 25px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%;
            margin-top: 20px;
        }
        
        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
        
        .alert {
            border-radius: 10px;
            padding: 15px 20px;
            margin-bottom: 20px;
        }
        
        .grading-scale-ref {
            background: #f8f9fa;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .grading-scale-ref h5 {
            color: #333;
            margin-bottom: 15px;
        }
        
        .scale-table {
            font-size: 0.9rem;
        }
        
        .scale-table td {
            padding: 5px 10px;
            border: 1px solid #dee2e6;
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
                <h1><i class="fas fa-users me-3"></i>RESEARCH PROPOSAL ASSESSMENT FORM</h1>
                <p class="mb-0">Group Assessment</p>
            </div>
            
            <div class="card-body">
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

                <!-- Grading Scale Reference -->
                <div class="grading-scale-ref">
                    <h5><i class="fas fa-chart-bar me-2"></i>Grading Scale Reference</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <table class="scale-table table table-sm">
                                <tr><td><strong>95-100%</strong></td><td>A+ (Excellent)</td></tr>
                                <tr><td><strong>90-94%</strong></td><td>A (Very Good)</td></tr>
                                <tr><td><strong>85-89%</strong></td><td>B+ (Good)</td></tr>
                                <tr><td><strong>80-84%</strong></td><td>B (Satisfactory)</td></tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <table class="scale-table table table-sm">
                                <tr><td><strong>75-79%</strong></td><td>C+ (Fair)</td></tr>
                                <tr><td><strong>70-74%</strong></td><td>C (Passing)</td></tr>
                                <tr><td><strong>65-69%</strong></td><td>D+ (Below Average)</td></tr>
                                <tr><td><strong>60-64%</strong></td><td>D (Poor)</td></tr>
                                <tr><td><strong>Below 60%</strong></td><td>F (Failing)</td></tr>
                            </table>
                        </div>
                    </div>
                </div>

                <form method="POST" class="assessment-form">
                    <!-- Basic Information -->
                    <div class="section-title">
                        <i class="fas fa-info-circle me-2"></i>Basic Information
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Date:</label>
                                <input type="date" name="date" class="form-control" 
                                       value="<?php echo $assessment['date'] ?? date('Y-m-d'); ?>" readonly>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <div class="form-group">
                                <label class="form-label">Research Title:</label>
                                <input type="text" name="research_title" class="form-control" 
                                       value="<?php echo $assessment['research_title'] ?? htmlspecialchars($group['research_title']); ?>" readonly>
                            </div>
                        </div>
                    </div>

                    <!-- Assessment Criteria -->
                    <div class="section-title mt-4">
                        <i class="fas fa-clipboard-list me-2"></i>Assessment Criteria (Rate each criterion as percentage 0-100%)
                    </div>

                    <table class="criteria-table">
                        <thead>
                            <tr>
                                <th style="width: 70%;">Criteria</th>
                                <th style="width: 30%;">Percentage (0-100%)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $criteria = [
                                'Clarity and organization of the research proposal',
                                'Significance and relevance of the research problem',
                                'Adequacy of literature review and theoretical framework',
                                'Appropriateness of research methodology and design',
                                'Feasibility of the proposed research plan',
                                'Quality of research questions and objectives',
                                'Innovation and originality of the research approach',
                                'Ethical considerations and compliance',
                                'Timeline and resource allocation',
                                'Expected outcomes and potential impact',
                                'Presentation skills and communication clarity',
                                'Response to questions and defense of methodology',
                                'Understanding of the research domain',
                                'Technical competence and preparation',
                                'Overall quality of the proposal defense'
                            ];
                            
                            for ($i = 1; $i <= 15; $i++): 
                            ?>
                            <tr class="criteria-row">
                                <td>
                                    <strong><?php echo $i; ?>.</strong> <?php echo $criteria[$i-1]; ?>
                                </td>
                                <td>
                                    <input type="number" name="criterion_<?php echo $i; ?>" 
                                           class="percentage-input" min="0" max="100" 
                                           value="<?php echo $assessment["criterion_$i"] ?? ''; ?>"
                                           onchange="calculateTotal()" required>
                                    <span class="text-muted">%</span>
                                </td>
                            </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>

                    <!-- Score Display -->
                    <div class="score-display">
                        <h4>Assessment Summary</h4>
                        <div class="row text-center">
                            <div class="col-md-4">
                                <div class="score-metric">
                                    <div class="metric-label">Total Percentage</div>
                                    <div class="total-score" id="totalPercentage"><?php echo $assessment['total_percentage'] ?? '0'; ?></div>
                                    <div class="metric-subtitle">sum of all criteria</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="score-metric">
                                    <div class="metric-label">Average Percentage</div>
                                    <div class="total-score" id="averagePercentage"><?php echo $assessment['average_percentage'] ? round($assessment['average_percentage'], 1) : '0.0'; ?>%</div>
                                    <div class="metric-subtitle">overall rating</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="score-metric">
                                    <div class="metric-label">Grade</div>
                                    <div class="total-score" id="gradeEquivalent"><?php echo $assessment['grade_equivalent'] ?? 'Not calculated'; ?></div>
                                    <div class="metric-subtitle">final grade</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Comments Section -->
                    <div class="section-title">
                        <i class="fas fa-comments me-2"></i>Additional Comments
                    </div>
                    
                    <div class="form-group">
                        <textarea name="comments" class="form-control" rows="4" 
                                  placeholder="Enter any additional comments or observations about the group's proposal defense..."><?php echo $assessment['comments'] ?? ''; ?></textarea>
                    </div>

                    <!-- Hidden fields for calculation -->
                    <input type="hidden" name="total_percentage" id="totalPercentageInput" value="<?php echo $assessment['total_percentage'] ?? '0'; ?>">
                    <input type="hidden" name="average_percentage" id="averagePercentageInput" value="<?php echo $assessment['average_percentage'] ?? '0'; ?>">
                    <input type="hidden" name="grade_equivalent" id="gradeEquivalentInput" value="<?php echo $assessment['grade_equivalent'] ?? ''; ?>">

                    <button type="submit" class="submit-btn">
                        <i class="fas fa-save me-2"></i>Submit Group Assessment
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function calculateTotal() {
            let total = 0;
            let count = 0;
            
            // Calculate total and average percentage
            for (let i = 1; i <= 15; i++) {
                const input = document.querySelector(`input[name="criterion_${i}"]`);
                if (input && input.value !== '') {
                    const value = parseInt(input.value);
                    if (value >= 0 && value <= 100) {
                        total += value;
                        count++;
                    }
                }
            }
            
            const average = count > 0 ? total / count : 0;
            
            // Determine grade based on average percentage
            let grade = '';
            if (average >= 95) grade = 'A+';
            else if (average >= 90) grade = 'A';
            else if (average >= 85) grade = 'B+';
            else if (average >= 80) grade = 'B';
            else if (average >= 75) grade = 'C+';
            else if (average >= 70) grade = 'C';
            else if (average >= 65) grade = 'D+';
            else if (average >= 60) grade = 'D';
            else if (count > 0) grade = 'F';
            else grade = 'Not calculated';
            
            // Update display
            document.getElementById('totalPercentage').textContent = total;
            document.getElementById('averagePercentage').textContent = average.toFixed(1) + '%';
            document.getElementById('gradeEquivalent').textContent = grade;
            document.getElementById('totalPercentageInput').value = total;
            document.getElementById('averagePercentageInput').value = average.toFixed(1);
            document.getElementById('gradeEquivalentInput').value = grade;
        }
        
        // Calculate on page load if there are existing values
        document.addEventListener('DOMContentLoaded', function() {
            calculateTotal();
        });
    </script>
</body>
</html>