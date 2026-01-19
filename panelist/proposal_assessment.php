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

// Add attendance check before allowing access to proposal assessment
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
    header("Location: assigned_groups.php?error=Access+denied.+You+must+be+marked+as+Present+to+access+proposal+assessments.");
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

// Get group members for individual assessment
$stmt = $conn->prepare("
    SELECT u.id, u.full_name 
    FROM users u 
    INNER JOIN group_members gm ON u.id = gm.user_id 
    WHERE gm.group_id = ? AND u.role = 'student'
");
$stmt->execute([$group_id]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proposal Assessment - <?php echo htmlspecialchars($group['group_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --navy-blue: #1e3a8a;
            --bright-yellow: #fbbf24;
            --golden-yellow: #f59e0b;
            --light-yellow: #fef3c7;
            --white: #ffffff;
            --off-white: #f8fafc;
            --text-dark: #1f2937;
            --text-gray: #6b7280;
            --border-light: #e5e7eb;
            --shadow-light: rgba(0, 0, 0, 0.1);
            --shadow-medium: rgba(0, 0, 0, 0.15);
        }

        body {
            background: var(--off-white);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text-dark);
        }
        
        .container {
            max-width: 800px;
            margin: 0 auto;
            padding: 24px;
        }
        
        .back-button {
            background: var(--primary-blue);
            color: var(--white);
            border: 2px solid var(--primary-blue);
            padding: 12px 24px;
            border-radius: 10px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            margin-bottom: 24px;
            transition: all 0.3s ease;
            font-weight: 600;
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
            border-radius: 16px;
            box-shadow: 0 8px 25px var(--shadow-light);
            overflow: hidden;
            margin-bottom: 30px;
            border-top: 5px solid var(--bright-yellow);
        }
        
        .card-header {
            background: var(--primary-blue);
            color: var(--white);
            padding: 32px;
            text-align: center;
            position: relative;
        }
        
        .card-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--bright-yellow);
        }
        
        .card-header h1 {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 16px;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        }
        
        .card-header h1 i {
            color: var(--bright-yellow);
        }
        
        .card-header p {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        .card-header small {
            font-size: 14px;
            opacity: 0.9;
        }
        
        .card-body {
            padding: 40px;
        }
        
        .card-body h3 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 32px;
            font-size: 20px;
        }
        
        .assessment-option {
            border: 2px solid var(--border-light);
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 32px; /* Increased spacing between options */
            cursor: pointer;
            transition: all 0.3s ease;
            background: var(--white);
            box-shadow: 0 2px 4px var(--shadow-light);
            position: relative;
        }
        
        /* Add a separator line between options */
        .assessment-option:not(:last-of-type)::after {
            content: '';
            position: absolute;
            bottom: -16px;
            left: 50%;
            transform: translateX(-50%);
            width: 80%;
            height: 2px;
            background: linear-gradient(90deg, transparent, var(--golden-yellow), transparent);
        }
        
        .assessment-option:hover {
            border-color: var(--primary-blue);
            background: var(--light-blue);
            transform: translateY(-3px); /* More pronounced lift effect */
            box-shadow: 0 6px 15px var(--shadow-medium);
        }
        
        .assessment-option.selected {
            border-color: var(--primary-blue);
            background: var(--light-blue);
            box-shadow: 0 6px 20px var(--shadow-medium);
            border-width: 3px;
            transform: scale(1.02); /* Slight scale effect for selected state */
        }
        
        /* Enhanced visual distinction for each option type */
        .assessment-option:first-of-type {
            border-left: 5px solid var(--bright-yellow);
        }
        
        .assessment-option:last-of-type {
            border-left: 5px solid var(--secondary-blue);
        }
        
        .option-title {
            font-size: 17px; /* Slightly larger for better readability */
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 16px; /* Increased spacing */
            display: flex;
            align-items: center;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--border-light);
        }
        
        .option-title i {
            color: var(--bright-yellow);
            margin-right: 12px;
            font-size: 20px; /* Larger icons */
        }
        
        .option-description {
            color: var(--text-gray);
            margin-bottom: 0;
            font-size: 14px;
            line-height: 1.6;
            padding-top: 8px;
        }
        
        /* Add a visual divider in the card body */
        .card-body h3 {
            color: var(--primary-blue);
            font-weight: 700;
            margin-bottom: 40px; /* Increased spacing */
            font-size: 20px;
            text-align: center;
            padding-bottom: 16px;
            border-bottom: 3px solid var(--bright-yellow);
            position: relative;
        }
        
        .card-body h3::after {
            content: '';
            position: absolute;
            bottom: -3px;
            left: 50%;
            transform: translateX(-50%);
            width: 60px;
            height: 3px;
            background: var(--primary-blue);
        }
        
        .option-title {
            font-size: 16px;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 12px;
            display: flex;
            align-items: center;
        }
        
        .option-title i {
            color: var(--bright-yellow);
            margin-right: 8px;
        }
        
        .option-description {
            color: var(--text-gray);
            margin-bottom: 0;
            font-size: 14px;
            line-height: 1.5;
        }
        
        .member-selection {
            display: none;
            margin-top: 24px;
            padding: 24px;
            background: var(--light-yellow);
            border-radius: 12px;
            border: 2px solid var(--golden-yellow);
        }
        
        .member-selection h5 {
            color: var(--navy-blue);
            font-weight: 700;
            margin-bottom: 20px;
            font-size: 16px;
        }
        
        .member-selection h5 i {
            color: var(--bright-yellow);
        }
        
        .member-item {
            padding: 16px 20px;
            margin-bottom: 12px;
            background: var(--white);
            border-radius: 10px;
            border: 2px solid var(--border-light);
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
            box-shadow: 0 2px 4px var(--shadow-light);
        }
        
        .member-item:hover {
            border-color: var(--primary-blue);
            background: var(--light-blue);
            transform: translateY(-1px);
            box-shadow: 0 3px 6px var(--shadow-medium);
        }
        
        .member-item.selected {
            border-color: var(--primary-blue);
            background: var(--light-blue);
            border-width: 3px;
            box-shadow: 0 4px 8px var(--shadow-medium);
        }
        
        .member-item i {
            color: var(--bright-yellow);
            margin-right: 8px;
        }
        
        .proceed-btn {
            background: var(--primary-blue);
            color: var(--white);
            border: none;
            padding: 16px 40px;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%;
            margin-top: 24px;
            display: none;
            box-shadow: 0 4px 8px var(--shadow-medium);
            position: relative;
            overflow: hidden;
        }
        
        .proceed-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s ease;
        }
        
        .proceed-btn:hover::before {
            left: 100%;
        }
        
        .proceed-btn:hover {
            background: var(--navy-blue);
            transform: translateY(-2px);
            box-shadow: 0 6px 15px var(--shadow-medium);
        }
        
        .proceed-btn i {
            color: var(--bright-yellow);
        }
        
        /* Enhanced responsive design */
        @media (max-width: 768px) {
            .container {
                padding: 16px;
            }
            
            .card-header {
                padding: 24px 20px;
            }
            
            .card-header h1 {
                font-size: 20px;
            }
            
            .card-body {
                padding: 24px 20px;
            }
            
            .assessment-options-container {
                flex-direction: column;
            }
            
            .assessment-option {
                padding: 20px;
                margin-bottom: 20px;
            }
            
            .option-title {
                font-size: 15px;
            }
        }
        
        /* Two-column layout styles */
        .assessment-options-container {
            display: flex;
            gap: 30px;
            margin-bottom: 30px;
        }
        
        .assessment-option {
            flex: 1;
            padding: 30px 25px;
            background: var(--white);
            border-radius: 15px;
            border: 3px solid var(--border-light);
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            box-shadow: 0 4px 8px var(--shadow-light);
            position: relative;
            overflow: hidden;
            min-height: 200px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .assessment-option:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px var(--shadow-medium);
        }
        
        .assessment-option.individual {
            border-color: var(--bright-yellow);
        }
        
        .assessment-option.individual:hover {
            border-color: var(--bright-yellow);
            background: linear-gradient(135deg, #fef3c7 0%, #fef9e7 100%);
        }
        
        .assessment-option.group {
            border-color: var(--primary-blue);
        }
        
        .assessment-option.group:hover {
            border-color: var(--primary-blue);
            background: linear-gradient(135deg, #dbeafe 0%, #f0f9ff 100%);
        }
        
        .assessment-option.selected {
            border-width: 4px;
            transform: translateY(-5px);
            box-shadow: 0 10px 25px var(--shadow-medium);
        }
        
        .assessment-option.individual.selected {
            background: linear-gradient(135deg, #fef3c7 0%, #fef9e7 100%);
            border-color: var(--bright-yellow);
        }
        
        .assessment-option.group.selected {
            background: linear-gradient(135deg, #dbeafe 0%, #f0f9ff 100%);
            border-color: var(--primary-blue);
        }
        
        .option-icon {
            font-size: 48px;
            margin-bottom: 20px;
            color: var(--primary-blue);
        }
        
        .assessment-option.individual .option-icon {
            color: var(--bright-yellow);
        }
        
        .option-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 15px;
            line-height: 1.3;
        }
        
        .option-description {
            color: var(--text-muted);
            font-size: 14px;
            line-height: 1.5;
            margin-bottom: 0;
        }
        
        /* Remove member selection styles */
        .member-selection {
            display: none;
        }
        
        /* Additional visual enhancements */
        .assessment-card {
            transition: transform 0.3s ease;
        }
        
        .assessment-card:hover {
            transform: translateY(-2px);
        }
        
        .assessment-option::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(251, 191, 36, 0.1), transparent);
            transition: left 0.5s ease;
        }
        
        .assessment-option:hover::before {
            left: 100%;
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left me-2"></i>Back to Assigned Groups
        </a>
        
        <div class="assessment-card">
            <div class="card-header">
                <h1><i class="fas fa-clipboard-check me-3"></i>Proposal Assessment</h1>
                <p class="mb-0"><?php echo htmlspecialchars($group['group_name']); ?></p>
                <small><?php echo htmlspecialchars($group['research_title']); ?></small>
            </div>
            
            <div class="card-body">
                <h3 class="mb-4">Select Assessment Type</h3>
                
                <!-- Assessment Options Container -->
                <div class="assessment-options-container">
                    <!-- Individual Assessment Option -->
                    <div class="assessment-option individual" onclick="selectOption('individual')" id="individual-option">
                        <div class="option-icon">
                            <i class="fas fa-user"></i>
                        </div>
                        <div class="option-title">
                            PROPOSAL DEFENSE INDIVIDUAL ASSESSMENT FORM
                        </div>
                        <div class="option-description">
                            Evaluate individual student performance during proposal defense
                        </div>
                    </div>
                    
                    <!-- Group Assessment Option -->
                    <div class="assessment-option group" onclick="selectOption('group')" id="group-option">
                        <div class="option-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="option-title">
                            RESEARCH PROPOSAL ASSESSMENT FORM
                        </div>
                        <div class="option-description">
                            Evaluate the overall group research proposal
                        </div>
                    </div>
                </div>
                
                <!-- Member Selection for Individual Assessment (Hidden by default) -->
                <div class="member-selection" id="member-selection">
                    <h5><i class="fas fa-users me-2"></i>Select Student to Evaluate</h5>
                    <?php foreach ($members as $member): ?>
                        <div class="member-item" onclick="selectMember(<?php echo $member['id']; ?>)" data-member-id="<?php echo $member['id']; ?>">
                            <i class="fas fa-user-graduate me-2"></i>
                            <?php echo htmlspecialchars($member['full_name']); ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <button class="proceed-btn" onclick="proceedToAssessment()" id="proceed-btn">
                    <i class="fas fa-arrow-right me-2"></i>Proceed to Assessment
                </button>
            </div>
        </div>
    </div>

    <script>
        let selectedOption = null;
        let selectedMember = null;
        const groupId = <?php echo json_encode($group_id); ?>;
        
        function selectOption(option) {
            selectedOption = option;
            
            // Reset all options
            document.getElementById('individual-option').classList.remove('selected');
            document.getElementById('group-option').classList.remove('selected');
            document.getElementById('member-selection').style.display = 'none';
            
            // Select current option
            document.getElementById(option + '-option').classList.add('selected');
            
            if (option === 'individual') {
                document.getElementById('member-selection').style.display = 'block';
                selectedMember = null;
            } else {
                selectedMember = null;
                // For group assessment, we can proceed immediately
                updateProceedButton();
            }
            
            updateProceedButton();
        }
        
        function selectMember(memberId) {
            selectedMember = memberId;
            
            // Reset all member items
            document.querySelectorAll('.member-item').forEach(item => {
                item.classList.remove('selected');
            });
            
            // Select current member
            document.querySelector(`[data-member-id="${memberId}"]`).classList.add('selected');
            
            updateProceedButton();
        }
        
        function updateProceedButton() {
            const proceedBtn = document.getElementById('proceed-btn');
            
            if (selectedOption === 'group' || (selectedOption === 'individual' && selectedMember)) {
                proceedBtn.style.display = 'block';
            } else {
                proceedBtn.style.display = 'none';
            }
        }
        
        function proceedToAssessment() {
            if (selectedOption === 'individual' && selectedMember) {
                window.location.href = `individual_assessment.php?group=${groupId}&member=${selectedMember}`;
            } else if (selectedOption === 'group') {
                window.location.href = `group_assessment.php?group=${groupId}`;
            }
        }
    </script>
</body>
</html>