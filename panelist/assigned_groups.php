<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get filter parameters
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$selected_department = isset($_GET['department']) ? $_GET['department'] : '';
$selected_defense_type = isset($_GET['defense_type']) ? $_GET['defense_type'] : '';

// Fetch departments for dropdown
$dept_stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $dept_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle AJAX requests for checklist management
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'suggest_title':
            $group_id = $_POST['group_id'];
            $suggested_title = trim($_POST['suggested_title']);
            $panelist_id = $_SESSION['user_id'];
            
            if (!empty($suggested_title)) {
                $stmt = $conn->prepare("INSERT INTO panelist_title_suggestions (group_id, panelist_id, suggested_title, created_at) VALUES (?, ?, ?, NOW())");
                $result = $stmt->execute([$group_id, $panelist_id, $suggested_title]);
                
                if ($result) {
                    echo json_encode(['success' => true, 'message' => 'Title suggestion submitted successfully']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Failed to submit suggestion']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Title cannot be empty']);
            }
            exit;
            
        case 'edit_title_suggestion':
            $suggestion_id = $_POST['suggestion_id'];
            $new_title = trim($_POST['new_title']);
            
            if (empty($new_title)) {
                echo json_encode(['success' => false, 'message' => 'Title cannot be empty']);
                exit;
            }
            
            // Verify the suggestion belongs to the current user
            $check_stmt = $conn->prepare("SELECT panelist_id FROM panelist_title_suggestions WHERE id = ?");
            $check_stmt->execute([$suggestion_id]);
            $suggestion = $check_stmt->fetch();
            
            if (!$suggestion || $suggestion['panelist_id'] != $_SESSION['user_id']) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                exit;
            }
            
            $stmt = $conn->prepare("UPDATE panelist_title_suggestions SET suggested_title = ? WHERE id = ?");
            if ($stmt->execute([$new_title, $suggestion_id])) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update title']);
            }
            exit;
            
        case 'delete_title_suggestion':
            $suggestion_id = $_POST['suggestion_id'];
            
            // Verify the suggestion belongs to the current user
            $check_stmt = $conn->prepare("SELECT panelist_id FROM panelist_title_suggestions WHERE id = ?");
            $check_stmt->execute([$suggestion_id]);
            $suggestion = $check_stmt->fetch();
            
            if (!$suggestion || $suggestion['panelist_id'] != $_SESSION['user_id']) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                exit;
            }
            
            // Delete associated votes first
            $conn->prepare("DELETE FROM title_votes WHERE suggestion_id = ?")->execute([$suggestion_id]);
            
            // Delete the suggestion
            $stmt = $conn->prepare("DELETE FROM panelist_title_suggestions WHERE id = ?");
            if ($stmt->execute([$suggestion_id])) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to delete suggestion']);
            }
            exit;
            
        case 'vote_title':
            $suggestion_id = $_POST['suggestion_id'];
            $panelist_id = $_SESSION['user_id'];
            
            // Check if already voted
            $stmt = $conn->prepare("SELECT id FROM title_votes WHERE suggestion_id = ? AND panelist_id = ?");
            $stmt->execute([$suggestion_id, $panelist_id]);
            
            if ($stmt->rowCount() == 0) {
                $stmt = $conn->prepare("INSERT INTO title_votes (suggestion_id, panelist_id, created_at) VALUES (?, ?, NOW())");
                $result = $stmt->execute([$suggestion_id, $panelist_id]);
                
                if ($result) {
                    // Get updated vote count
                    $stmt = $conn->prepare("SELECT COUNT(*) as vote_count FROM title_votes WHERE suggestion_id = ?");
                    $stmt->execute([$suggestion_id]);
                    $vote_count = $stmt->fetch()['vote_count'];
                    
                    echo json_encode(['success' => true, 'vote_count' => $vote_count]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Failed to vote']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'You have already voted for this title']);
            }
            exit;
            
        case 'select_titles':
            $group_id = $_POST['group_id'];
            $panelist_id = $_SESSION['user_id'];
            $selected_titles = isset($_POST['selected_titles']) ? $_POST['selected_titles'] : [];
            $custom_title = isset($_POST['custom_title']) ? trim($_POST['custom_title']) : '';
            
            // Validate input
            if (empty($selected_titles) && empty($custom_title)) {
                echo json_encode(['success' => false, 'message' => 'Please select at least one title or provide a custom title']);
                exit;
            }
            
            try {
                $conn->beginTransaction();
                
                // Delete existing selections for this panelist and group
                $stmt = $conn->prepare("DELETE FROM panelist_title_selections WHERE group_id = ? AND panelist_id = ?");
                $stmt->execute([$group_id, $panelist_id]);
                
                // Insert selected titles
                if (!empty($selected_titles)) {
                    $stmt = $conn->prepare("INSERT INTO panelist_title_selections (group_id, panelist_id, selected_title, is_custom, created_at) VALUES (?, ?, ?, 0, NOW())");
                    foreach ($selected_titles as $title) {
                        $stmt->execute([$group_id, $panelist_id, $title]);
                    }
                }
                
                // Insert custom title if provided
                if (!empty($custom_title)) {
                    $stmt = $conn->prepare("INSERT INTO panelist_title_selections (group_id, panelist_id, selected_title, is_custom, created_at) VALUES (?, ?, ?, 1, NOW())");
                    $stmt->execute([$group_id, $panelist_id, $custom_title]);
                }
                
                $conn->commit();
                echo json_encode(['success' => true, 'message' => 'Title selection submitted successfully']);
                
            } catch (Exception $e) {
                $conn->rollBack();
                echo json_encode(['success' => false, 'message' => 'Failed to submit title selection: ' . $e->getMessage()]);
            }
            exit;
            
        case 'vote_student_title':
            $submission_id = $_POST['submission_id'];
            $vote_type = $_POST['vote_type']; // 'upvote' or 'downvote'
            
            try {
                // Get the group_id for this submission
                $stmt = $conn->prepare("SELECT group_id FROM student_title_submissions WHERE id = ?");
                $stmt->execute([$submission_id]);
                $group_id = $stmt->fetchColumn();
                
                if (!$group_id) {
                    echo json_encode(['success' => false, 'error' => 'Invalid submission ID']);
                    exit;
                }
                
                // Check if already voted on this specific title
                $existing_vote = hasVotedForStudentTitle($conn, $submission_id, $_SESSION['user_id']);
                
                if ($existing_vote) {
                    // Panelist has already voted on this title - prevent any changes
                    echo json_encode([
                        'success' => false, 
                        'error' => 'You have already voted for this title. Each panelist can only vote once.',
                        'already_voted' => true,
                        'vote_type' => $existing_vote
                    ]);
                    exit;
                }
                
                // Check if panelist has voted on any other title in this group
                $hasVotedInGroup = hasVotedOnAnyTitleInGroup($conn, $group_id, $_SESSION['user_id']);
                
                if ($hasVotedInGroup) {
                    echo json_encode([
                        'success' => false, 
                        'error' => 'You have already voted on another title in this group. Only one vote per group is allowed.',
                        'already_voted_in_group' => true
                    ]);
                    exit;
                }
                
                // Insert new vote (first time voting in this group)
                $stmt = $conn->prepare("INSERT INTO student_title_votes (submission_id, panelist_id, vote_type) VALUES (?, ?, ?)");
                $stmt->execute([$submission_id, $_SESSION['user_id'], $vote_type]);
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Vote submitted successfully!',
                    'vote_type' => $vote_type
                ]);
                
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
    }
}

// Enhanced query with department information and filters
$query = "
    SELECT DISTINCT rg.id, rg.group_name, rg.research_title, rg.stage as group_stage,
           ds.defense_type, ds.defense_date, ds.defense_time, ds.status,
           ds.defense_result, ds.panelist_approval,
           d.name as department_name, d.id as department_id,
           advisor.full_name as advisor_name,
           GROUP_CONCAT(DISTINCT u.full_name SEPARATOR ', ') as members,
           COUNT(DISTINCT pa2.panelist_id) as total_panelists,
           SUM(CASE WHEN pa2.panelist_approval = TRUE THEN 1 ELSE 0 END) as approved_count
    FROM research_groups rg
    INNER JOIN defense_schedules ds ON rg.id = ds.group_id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    LEFT JOIN panel_assignments pa2 ON ds.id = pa2.defense_id
    LEFT JOIN group_members gm ON rg.id = gm.group_id
    LEFT JOIN users u ON gm.user_id = u.id
    LEFT JOIN departments d ON rg.department_id = d.id
    LEFT JOIN users advisor ON rg.advisor_id = advisor.id
    WHERE pa.panelist_id = ?
    AND (rg.status != 'deleted' OR rg.status IS NULL)
";

$params = [$_SESSION['user_id']];

// Add search filter
if ($search_query) {
    $query .= " AND (rg.group_name LIKE ? OR rg.research_title LIKE ? OR d.name LIKE ?)";
    $search_param = "%$search_query%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

// Add department filter
if ($selected_department) {
    $query .= " AND rg.department_id = ?";
    $params[] = $selected_department;
}

// Add defense type filter
if ($selected_defense_type) {
    $query .= " AND ds.defense_type = ?";
    $params[] = $selected_defense_type;
}

$query .= "
    GROUP BY rg.id, rg.group_name, rg.research_title, rg.stage, ds.defense_type, ds.defense_date, ds.status, ds.defense_result, ds.panelist_approval, d.name, d.id, advisor.full_name
    ORDER BY 
        CASE WHEN ds.defense_result IS NULL THEN 0 ELSE 1 END,
        ds.defense_date ASC
";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$assigned_groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Function to get approved Google Drive documents for a group
function getApprovedGoogleDriveDocuments($conn, $group_id) {
    $stmt = $conn->prepare("
        SELECT id, title, file_path as drive_link, document_type, submission_date
        FROM documents 
        WHERE group_id = ? 
        AND status = 'approved' 
        AND (file_path LIKE 'https://docs.google.com/%' OR file_path LIKE 'https://drive.google.com/%')
        ORDER BY submission_date DESC
    ");
    $stmt->execute([$group_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get checklist items for a group
function getGroupChecklist($conn, $group_id) {
    $stmt = $conn->prepare("
        SELECT 
            cmh.id as header_id,
            cmh.header_title,
            cmh.header_order,
            ci.id as item_id,
            ci.item_text,
            ci.is_completed,
            ci.completed_at,
            ci.header_id as item_header_id
        FROM checklist_multiple_headers cmh
        LEFT JOIN checklist_items ci ON cmh.id = ci.header_id
        WHERE cmh.group_id = ?
        ORDER BY cmh.header_order, ci.id
    ");
    $stmt->execute([$group_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get title suggestions for a group
function getTitleSuggestions($conn, $group_id) {
    $stmt = $conn->prepare("
        SELECT pts.id, pts.suggested_title, pts.created_at, pts.panelist_id,
               u.full_name as suggested_by,
               COUNT(tv.id) as vote_count,
               GROUP_CONCAT(u2.full_name SEPARATOR ', ') as voted_by
        FROM panelist_title_suggestions pts
        LEFT JOIN users u ON pts.panelist_id = u.id
        LEFT JOIN title_votes tv ON pts.id = tv.suggestion_id
        LEFT JOIN users u2 ON tv.panelist_id = u2.id
        WHERE pts.group_id = ?
        GROUP BY pts.id
        ORDER BY vote_count DESC, pts.created_at DESC
    ");
    $stmt->execute([$group_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to check if panelist has voted for a suggestion
function hasVoted($conn, $suggestion_id, $panelist_id) {
    $stmt = $conn->prepare("SELECT id FROM title_votes WHERE suggestion_id = ? AND panelist_id = ?");
    $stmt->execute([$suggestion_id, $panelist_id]);
    return $stmt->rowCount() > 0;
}

// Function to get student submitted titles for a group
function getStudentSubmittedTitlesOld($conn, $group_id) {
    $stmt = $conn->prepare("
        SELECT sts.id, sts.title, sts.submission_order, sts.created_at,
               u.full_name as submitted_by,
               COUNT(stv.id) as vote_count,
               GROUP_CONCAT(u2.full_name SEPARATOR ', ') as voted_by
        FROM student_title_submissions sts
        LEFT JOIN users u ON sts.submitted_by = u.id
        LEFT JOIN student_title_votes stv ON sts.id = stv.title_submission_id
        LEFT JOIN users u2 ON stv.panelist_id = u2.id
        WHERE sts.group_id = ?
        GROUP BY sts.id
        ORDER BY sts.submission_order
    ");
    $stmt->execute([$group_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get student submitted titles for a group
function getStudentSubmittedTitles($conn, $group_id) {
    $stmt = $conn->prepare("
        SELECT sts.*, 
               COUNT(CASE WHEN stv.vote_type = 'upvote' THEN 1 END) as upvotes,
               COUNT(CASE WHEN stv.vote_type = 'downvote' THEN 1 END) as downvotes,
               GROUP_CONCAT(CASE WHEN stv.vote_type = 'upvote' THEN u.full_name END) as upvoters,
               GROUP_CONCAT(CASE WHEN stv.vote_type = 'downvote' THEN u.full_name END) as downvoters
        FROM student_title_submissions sts
        LEFT JOIN student_title_votes stv ON sts.id = stv.submission_id
        LEFT JOIN users u ON stv.panelist_id = u.id
        WHERE sts.group_id = ?
        GROUP BY sts.id
        ORDER BY sts.submission_order
        LIMIT 5
    ");
    $stmt->execute([$group_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to check if panelist has voted for a student title
function hasVotedForStudentTitle($conn, $submission_id, $panelist_id) {
    $stmt = $conn->prepare("SELECT vote_type FROM student_title_votes WHERE submission_id = ? AND panelist_id = ?");
    $stmt->execute([$submission_id, $panelist_id]);
    return $stmt->fetchColumn();
}

// Function to check if panelist has voted on any title in a group
function hasVotedOnAnyTitleInGroup($conn, $group_id, $panelist_id) {
    $stmt = $conn->prepare("
        SELECT COUNT(*) 
        FROM student_title_votes stv 
        INNER JOIN student_title_submissions sts ON stv.submission_id = sts.id 
        WHERE sts.group_id = ? AND stv.panelist_id = ?
    ");
    $stmt->execute([$group_id, $panelist_id]);
    return $stmt->fetchColumn() > 0;
}

// Function to check panelist attendance status
function getPanelistAttendanceStatus($conn, $panelist_id, $defense_id) {
    $stmt = $conn->prepare("
        SELECT status 
        FROM panelist_attendance 
        WHERE panelist_id = ? AND defense_id = ?
    ");
    $stmt->execute([$panelist_id, $defense_id]);
    $result = $stmt->fetchColumn();
    return $result ? $result : 'Absent'; // Default to 'Absent' if no record found
}

// Function to get detailed group members with profile pictures
function getDetailedGroupMembers($conn, $group_id) {
    $stmt = $conn->prepare("
        SELECT u.id, u.full_name, u.email, u.profile_picture, gm.role as member_role
        FROM users u
        INNER JOIN group_members gm ON u.id = gm.user_id
        WHERE gm.group_id = ?
        ORDER BY 
            CASE WHEN gm.role = 'leader' THEN 0 ELSE 1 END,
            u.full_name
    ");
    $stmt->execute([$group_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get student research information
function getStudentResearchInfo($conn, $group_id) {
    $stmt = $conn->prepare("SELECT * FROM student_research_info WHERE group_id = ? ORDER BY title_order ASC LIMIT 5");
    $stmt->execute([$group_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assigned Groups - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #0056b3;
            --primary-blue-dark: #004494;
            --primary-blue-light: #1a73e8;
            --accent-yellow: #ffd700;
            --accent-yellow-dark: #e6c200;
            --accent-yellow-light: #fff44f;
            --white: #ffffff;
            --light-gray: #f8f9fa;
            --medium-gray: #e9ecef;
            --dark-gray: #6c757d;
            --text-primary: #212529;
            --text-secondary: #6c757d;
            --text-light: #ffffff;
            --success-color: #28a745;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #17a2b8;
            --border-color: #dee2e6;
            --shadow-sm: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            --shadow-md: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            --shadow-lg: 0 1rem 3rem rgba(0, 0, 0, 0.175);
            --gradient-primary: linear-gradient(135deg, var(--primary-blue) 0%, var(--primary-blue-light) 100%);
            --gradient-yellow: linear-gradient(135deg, var(--accent-yellow) 0%, var(--accent-yellow-light) 100%);
            --gradient-blue-yellow: linear-gradient(135deg, var(--primary-blue) 0%, var(--accent-yellow) 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            color: var(--text-primary);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* Enhanced Container */
        .container {
            width: 100%;
            max-width: none;
            padding: 1rem 2rem;
            margin: 0;
        }

        /* Enhanced Back Button */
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

        .back-button i {
            transition: transform 0.3s ease;
        }

        .back-button:hover i {
            transform: translateX(-3px);
        }

        /* Enhanced Page Header */
        .page-header {
            background: var(--gradient-primary);
            color: var(--white);
            padding: 3rem 2.5rem;
            border-radius: 20px;
            margin-top: 70px; /* Add top margin to prevent overlap with fixed back button */
            margin-bottom: 3rem;
            box-shadow: var(--shadow-lg);
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: var(--accent-yellow);
            border-radius: 50%;
            opacity: 0.1;
            transform: translate(50%, -50%);
        }

        .page-header h1 {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            position: relative;
            z-index: 1;
        }

        .page-header h1 i {
            color: var(--accent-yellow);
        }

        .page-header p {
            font-size: 1.1rem;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }

        /* Enhanced Table Styles */
        .table-responsive {
            border-radius: 15px;
            box-shadow: var(--shadow-md);
            overflow: hidden;
            background: var(--white);
        }

        .groups-table {
            margin: 0;
            border: none;
        }

        .groups-table thead {
            background: var(--gradient-primary);
            color: var(--white);
        }

        .groups-table thead th {
            border: none;
            padding: 1.25rem 1rem;
            font-weight: 600;
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .groups-table tbody tr {
            border-bottom: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .groups-table tbody tr:hover {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            transform: translateX(5px);
        }
        
        /* Animation keyframes for enhanced filtering */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        @keyframes fadeInRow {
            from { opacity: 0; transform: scale(0.98); }
            to { opacity: 1; transform: scale(1); }
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.02); }
            100% { transform: scale(1); }
        }
        
        /* Results summary styling */
        .results-summary {
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
            border: 1px solid #bbdefb;
            border-radius: 8px;
            padding: 15px;
            margin: 15px 0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .results-summary h6 {
            color: #1976d2;
            margin-bottom: 8px;
            font-weight: 600;
        }
        
        .results-summary p {
            color: #424242;
            margin: 0;
            font-size: 14px;
        }
        
        /* No results message styling */
        .no-results-filter {
            text-align: center;
            padding: 40px 20px;
            background: linear-gradient(135deg, #fff3e0 0%, #fce4ec 100%);
            border-radius: 12px;
            margin: 20px 0;
            border: 2px dashed #ffb74d;
        }
        
        .no-results-filter i {
            font-size: 48px;
            color: #ff9800;
            margin-bottom: 15px;
            animation: pulse 2s infinite;
        }
        
        .no-results-filter h3 {
            color: #e65100;
            margin-bottom: 10px;
        }
        
        .no-results-filter p {
            color: #bf360c;
            font-size: 16px;
        }
        
        /* Loading state for table */
        .table-responsive {
            transition: opacity 0.3s ease;
        }
        
        /* Enhanced dropdown styling for better visual feedback */
        .research-dropdown-container select:focus {
            border-color: #2196f3;
            box-shadow: 0 0 0 3px rgba(33, 150, 243, 0.1);
            animation: pulse 0.3s ease-in-out;
        }
        
        /* Search input enhanced styling */
        .research-dropdown-container input:focus {
            border-color: #2196f3;
            box-shadow: 0 0 0 3px rgba(33, 150, 243, 0.1);
            animation: pulse 0.3s ease-in-out;
        }

        .groups-table tbody td {
            padding: 1.25rem 1rem;
            vertical-align: middle;
            border: none;
        }

        .group-info .group-name {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 1.1rem;
        }

        .research-title {
            color: var(--text-primary);
            font-style: italic;
            line-height: 1.4;
        }

        .department-badge {
            background: var(--gradient-primary);
            color: var(--white);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
        }

        .stage-badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .datetime-info {
            font-weight: 500;
        }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }

        .action-buttons .btn {
            transition: all 0.3s ease;
            border-radius: 8px;
        }

        .action-buttons .btn:hover:not(.disabled) {
            transform: translateY(-2px);
            box-shadow: var(--shadow-sm);
        }

        .action-buttons .btn.disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        /* Enhanced Status Badges */
        .status-badge {
            padding: 0.625rem 1.25rem;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            position: relative;
            overflow: hidden;
        }

        .status-pending {
            background: linear-gradient(135deg, #fff3cd 0%, var(--accent-yellow-light) 100%);
            color: #856404;
            border: 1px solid var(--accent-yellow);
        }

        .status-completed {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: var(--success-color);
            border: 1px solid var(--success-color);
        }

        .status-ongoing {
            background: linear-gradient(135deg, #cce7ff 0%, #99d6ff 100%);
            color: var(--primary-blue);
            border: 1px solid var(--primary-blue);
        }

        .status-awaiting-admin {
            background: var(--gradient-yellow);
            color: #856404;
            border: 1px solid var(--accent-yellow-dark);
        }

        /* Enhanced Research Details */
        .research-details {
            background: linear-gradient(135deg, var(--light-gray) 0%, var(--medium-gray) 100%);
            border-radius: 16px;
            padding: 2rem;
            margin: 2rem 0;
            border: 1px solid var(--border-color);
            position: relative;
        }

        .research-details h3 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .research-details h3 i {
            color: var(--accent-yellow-dark);
        }

        .defense-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.5rem;
            margin-top: 1.5rem;
        }

        .info-item {
            background: var(--white);
            padding: 1.5rem;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-sm);
            transition: all 0.3s ease;
        }

        .info-item:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            border-color: var(--primary-blue);
        }

        .info-item h5 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 0.75rem;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-item h5 i {
            color: var(--accent-yellow-dark);
        }

        .info-item p {
            color: var(--text-primary);
            font-weight: 500;
            font-size: 1rem;
        }

        /* Enhanced Google Drive Documents Section */
        .documents-section {
            background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
            border-radius: 16px;
            padding: 2rem;
            margin: 2rem 0;
            border: 1px solid var(--primary-blue-light);
            position: relative;
        }

        .documents-section h3 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .documents-section h3 i {
            color: var(--accent-yellow-dark);
        }

        .document-item {
            background: var(--white);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border: 1px solid var(--border-color);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .document-item::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 3px;
            height: 100%;
            background: var(--gradient-blue-yellow);
        }

        .document-item:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-blue);
        }

        .document-title {
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 1rem;
            font-size: 1.1rem;
        }

        .document-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.25rem;
            flex-wrap: wrap;
            gap: 0.75rem;
        }

        .document-type {
            background: var(--gradient-yellow);
            color: #856404;
            padding: 0.375rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .document-date {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
        }

        .btn-google-drive {
            background: var(--gradient-primary);
            color: var(--white);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            font-weight: 600;
            font-size: 0.95rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: var(--shadow-sm);
        }

        .btn-google-drive:hover {
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            background: var(--primary-blue-dark);
        }

        /* Enhanced Member Section */
        .members-section {
            margin-top: 2rem;
        }

        .members-section h3 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .members-section h3 i {
            color: var(--accent-yellow-dark);
        }

        .member-list {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin-top: 1rem;
        }

        .member-tag {
            background: linear-gradient(135deg, var(--white) 0%, var(--light-gray) 100%);
            color: var(--primary-blue);
            padding: 0.75rem 1.25rem;
            border-radius: 25px;
            font-size: 0.9rem;
            font-weight: 500;
            border: 1px solid var(--primary-blue);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .member-tag:hover {
            background: var(--gradient-primary);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .member-tag i {
            color: var(--accent-yellow-dark);
        }

        .member-tag:hover i {
            color: var(--accent-yellow);
        }

        /* Enhanced Member Tag with Avatar */
        .member-tag-with-avatar {
            background: linear-gradient(135deg, var(--white) 0%, var(--light-gray) 100%);
            color: var(--primary-blue);
            padding: 0.75rem 1rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 500;
            border: 1px solid var(--primary-blue);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            min-width: 200px;
        }

        .member-tag-with-avatar:hover {
            background: var(--gradient-primary);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .member-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            overflow: hidden;
            flex-shrink: 0;
            border: 2px solid var(--primary-blue);
            transition: border-color 0.3s ease;
        }

        .member-tag-with-avatar:hover .member-avatar {
            border-color: var(--accent-yellow);
        }

        .member-avatar .profile-pic {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .member-avatar .default-avatar {
            width: 100%;
            height: 100%;
            background: var(--gradient-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 1.2rem;
        }

        .member-info {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            flex: 1;
        }

        .member-name {
            font-weight: 600;
            font-size: 0.95rem;
        }

        .leader-badge {
            background: var(--gradient-yellow);
            color: #856404;
            padding: 0.2rem 0.5rem;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .member-tag-with-avatar:hover .leader-badge {
            background: var(--accent-yellow);
            color: var(--white);
        }

        .leader-badge i {
            color: #b8860b;
        }

        .member-tag-with-avatar:hover .leader-badge i {
            color: var(--white);
        }

        /* Enhanced Search and Filter Styles */
        .filters-container {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--primary-blue-light) 100%);
            padding: 2rem;
            border-radius: 15px;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-lg);
        }
        
        .filters-row {
            display: flex;
            gap: 1rem;
            align-items: end;
            flex-wrap: wrap;
        }
        
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        
        .filter-group label {
            color: white;
            font-weight: 600;
            margin-bottom: 0.5rem;
            display: block;
            font-size: 0.9rem;
        }
        
        .search-input, .department-select {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid rgba(255, 255, 255, 0.2);
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.95);
            font-size: 1rem;
            transition: all 0.3s ease;
        }
        
        .search-input:focus, .department-select:focus {
            outline: none;
            border-color: var(--accent-yellow);
            box-shadow: 0 0 0 3px rgba(255, 193, 7, 0.2);
            background: white;
        }
        
        .search-input {
            padding-left: 2.5rem;
        }
        
        .search-wrapper {
            position: relative;
        }
        
        .search-icon {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-secondary);
            z-index: 2;
        }
        
        .filter-buttons {
            display: flex;
            gap: 0.5rem;
            align-items: end;
        }
        
        .btn-filter {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .btn-primary {
            background: var(--gradient-yellow);
            color: #856404;
            border: 2px solid var(--accent-yellow-dark);
        }
        
        .btn-primary:hover {
            background: var(--accent-yellow-dark);
            color: white;
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        
        .btn-clear {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: 2px solid rgba(255, 255, 255, 0.3);
        }
        
        .btn-clear:hover {
            background: rgba(255, 255, 255, 0.3);
            border-color: rgba(255, 255, 255, 0.5);
            color: white;
            text-decoration: none;
        }
        
        .results-summary {
            background: rgba(255, 255, 255, 0.95);
            padding: 1rem 1.5rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--accent-yellow);
        }
        
        .results-summary h6 {
            margin: 0;
            color: var(--primary-blue);
            font-weight: 600;
        }
        
        .results-summary p {
            margin: 0.25rem 0 0 0;
            color: var(--text-secondary);
            font-size: 0.9rem;
        }
        

        
        /* No Results State */
        .no-results {
            text-align: center;
            padding: 3rem 2rem;
            background: white;
            border-radius: 15px;
            box-shadow: var(--shadow-md);
        }
        
        .no-results i {
            font-size: 4rem;
            color: var(--text-secondary);
            margin-bottom: 1rem;
        }
        
        .no-results h3 {
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }
        
        .no-results p {
            color: var(--text-secondary);
            margin-bottom: 1.5rem;
        }

        /* Enhanced Action Buttons */
        .btn-action {
            background: var(--gradient-primary);
            color: var(--white);
            border: none;
            padding: 1rem 2rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.95rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            box-shadow: var(--shadow-sm);
            position: relative;
            overflow: hidden;
        }

        .btn-action::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-action:hover {
            color: var(--white);
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
            background: var(--primary-blue-dark);
        }

        .btn-action:hover::before {
            left: 100%;
        }

        .btn-action:nth-child(2) {
            background: var(--gradient-yellow);
            color: #856404;
        }

        .btn-action:nth-child(2):hover {
            background: var(--accent-yellow-dark);
            color: var(--white);
        }

        /* Disabled button styles */
        .btn-action.disabled,
        .btn-gold.disabled {
            opacity: 0.6;
            cursor: not-allowed;
            background: #6c757d !important;
            border-color: #6c757d !important;
            color: #fff !important;
        }
        
        .btn-action.disabled:hover,
        .btn-gold.disabled:hover {
            transform: none;
            box-shadow: none;
        }

        /* Empty State Enhancement */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            background: var(--white);
            border-radius: 20px;
            border: 2px dashed var(--primary-blue);
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--primary-blue);
            margin-bottom: 1.5rem;
        }

        .empty-state h3 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 1rem;
        }

        .empty-state p {
            color: var(--text-secondary);
            font-size: 1.1rem;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 1rem;
            }

            .page-header {
                padding: 2rem 1.5rem;
                margin-bottom: 2rem;
            }

            .page-header h1 {
                font-size: 2rem;
            }

            .filters-row {
                flex-direction: column;
            }
            
            .filter-group {
                min-width: 100%;
            }
            
            .filter-buttons {
                width: 100%;
                justify-content: center;
            }
            
            .groups-table {
                font-size: 0.9rem;
            }
            
            .groups-table thead th,
            .groups-table tbody td {
                padding: 1rem 0.75rem;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 0.25rem;
            }

            .defense-info {
                grid-template-columns: 1fr;
                gap: 1rem;
            }

            .document-meta {
                flex-direction: column;
                align-items: flex-start;
            }

            .member-list {
                gap: 0.75rem;
            }

            .d-flex.gap-3 {
                flex-direction: column;
                gap: 1rem !important;
            }

            .btn-action {
                width: 100%;
                justify-content: center;
            }

            .back-button {
                padding: 0.75rem 1.25rem;
                font-size: 0.9rem;
            }
        }

        @media (max-width: 480px) {
            .container {
                padding: 0.5rem;
            }
            
            .page-header h1 {
                font-size: 1.75rem;
            }

            .filters-container {
                padding: 1rem;
            }
            
            .group-card {
                padding: 1rem;
            }
            
            .groups-table {
                font-size: 0.85rem;
            }
            
            .groups-table thead th,
            .groups-table tbody td {
                padding: 0.75rem 0.5rem;
            }
            
            .group-info .group-name {
                font-size: 1rem;
            }

            .research-details,
            .documents-section {
                padding: 1.5rem;
            }
            
            .student-titles-section {
                padding: 1rem;
            }
            
            .research-info-section .card-body {
                padding: 1rem;
            }
            
            .title-text {
                font-size: 1rem;
            }
        }

        /* Loading Animation */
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
        
        @keyframes fadeIn {
            from {
                opacity: 0;
            }
            to {
                opacity: 1;
            }
        }
        
        @keyframes fadeInRow {
            from {
                opacity: 0;
                transform: translateX(-10px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .group-row {
            animation: fadeInUp 0.6s ease-out;
        }

        .group-row:nth-child(even) {
            animation-delay: 0.1s;
        }

        .group-row:nth-child(odd) {
            animation-delay: 0.2s;
        }

        /* Enhanced Checklist Management Section */
        .checklist-management-section {
            background: linear-gradient(135deg, #f0f8ff 0%, #e6f3ff 100%);
            border-radius: 16px;
            padding: 2rem;
            margin: 2rem 0;
            border: 1px solid var(--primary-blue-light);
            position: relative;
        }

        .checklist-management-section h3 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .checklist-management-section h3 i {
            color: var(--accent-yellow-dark);
        }

        /* Checklist Display */
        .checklist-display {
            background: var(--white);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            border: 1px solid var(--border-color);
        }

        .checklist-header-section {
            margin-bottom: 2rem;
        }

        .checklist-header-section:last-child {
            margin-bottom: 0;
        }

        .checklist-header-title {
            color: var(--primary-blue);
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid var(--accent-yellow);
            display: flex;
            align-items: center;
        }

        .checklist-items-container {
            padding-left: 1rem;
        }

        .checklist-item {
            display: flex;
            align-items: center;
            padding: 1rem;
            margin-bottom: 0.75rem;
            background: var(--light-gray);
            border-radius: 8px;
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .checklist-item:hover {
            transform: translateX(5px);
            box-shadow: var(--shadow-md);
            border-color: var(--primary-blue);
        }

        .checklist-item.completed {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            border-color: var(--success-color);
        }

        .checklist-item.pending {
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            border-color: var(--warning-color);
        }

        .item-status {
            margin-right: 1rem;
            font-size: 1.2rem;
        }

        .item-status .fa-check-circle {
            color: var(--success-color);
        }

        .item-status .fa-circle {
            color: var(--warning-color);
        }

        .item-content {
            flex: 1;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .item-text {
            font-weight: 500;
            color: var(--text-primary);
        }

        .item-status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .item-status-badge.completed {
            background: var(--success-color);
            color: var(--white);
        }

        .item-status-badge.pending {
            background: var(--warning-color);
            color: #856404;
        }

        .empty-checklist {
            text-align: center;
            padding: 3rem;
            color: var(--text-secondary);
        }

        .empty-checklist i {
            color: var(--primary-blue);
            opacity: 0.5;
        }

        /* Title Suggestions Section */
        .title-suggestions-section {
            background: var(--white);
            border-radius: 12px;
            padding: 1.5rem;
            border: 1px solid var(--border-color);
        }

        .title-suggestions-section h4 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
        }

        .title-suggestions-section h4 i {
            color: var(--accent-yellow-dark);
        }

        .suggestion-form {
            margin-bottom: 2rem;
        }

        .suggestion-form .input-group {
            box-shadow: var(--shadow-sm);
            border-radius: 8px;
            overflow: hidden;
        }

        .suggestion-form .form-control {
            border: 1px solid var(--border-color);
            padding: 0.75rem 1rem;
        }

        .suggestion-form .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 86, 179, 0.25);
        }

        .suggestions-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .suggestion-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem;
            margin-bottom: 1rem;
            background: linear-gradient(135deg, var(--light-gray) 0%, var(--medium-gray) 100%);
            border-radius: 12px;
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .suggestion-item:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            border-color: var(--primary-blue);
        }

        .suggestion-content {
            flex: 1;
        }

        .suggestion-title {
            font-weight: 600;
            color: var(--primary-blue);
            font-size: 1.1rem;
            margin-bottom: 0.5rem;
        }

        .suggestion-meta {
            display: flex;
            gap: 1rem;
            margin-bottom: 0.5rem;
        }

        .suggestion-meta span {
            font-size: 0.9rem;
            color: var(--text-secondary);
        }

        .voters-list {
            margin-top: 0.5rem;
        }

        .suggestion-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .vote-section {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .vote-count {
            background: var(--gradient-primary);
            color: var(--white);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 600;
            min-width: 40px;
            text-align: center;
        }

        .vote-btn {
            transition: all 0.3s ease;
        }

        .vote-btn:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .vote-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .empty-suggestions {
            text-align: center;
            padding: 2rem;
            color: var(--text-secondary);
        }

        .empty-suggestions i {
            color: var(--accent-yellow-dark);
            opacity: 0.7;
        }

        /* Title Selection Styles */
        .title-selection-form {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 12px;
            border: 1px solid #e9ecef;
            margin-bottom: 1rem;
        }
        
        .suggestion-checkbox {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            border: 1px solid #dee2e6;
            margin-bottom: 0.75rem;
            transition: all 0.3s ease;
        }
        
        .suggestion-checkbox:hover {
            border-color: var(--primary-blue);
            box-shadow: 0 2px 8px rgba(0, 86, 179, 0.1);
        }
        
        .suggestion-checkbox .form-check-input:checked ~ .form-check-label {
            color: var(--primary-blue);
        }
        
        .suggestion-title {
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 0.25rem;
        }
        
        .custom-title-section {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            border: 2px dashed #dee2e6;
            margin-top: 1rem;
        }
        
        .custom-title-section:focus-within {
            border-color: var(--primary-blue);
            background: #f8f9ff;
        }

        .suggestion-checkbox .form-check-input {
            margin-top: 0.5rem;
        }

        .suggestion-checkbox .form-check-label {
            cursor: pointer;
            width: 100%;
        }

        .custom-title-section .form-label {
            color: var(--primary-blue);
            margin-bottom: 1rem;
        }

        .custom-title-section .input-group-text {
            background: var(--accent-yellow);
            border-color: var(--accent-yellow-dark);
            color: #856404;
        }

        .custom-title-section .form-control:focus {
            border-color: var(--accent-yellow-dark);
            box-shadow: 0 0 0 0.2rem rgba(255, 215, 0, 0.25);
        }

        /* Edit/Delete Suggestion Styles */
        .suggestion-checkbox {
            position: relative;
            background: white;
            padding: 1rem;
            border-radius: 8px;
            border: 1px solid #dee2e6;
            margin-bottom: 0.75rem;
            transition: all 0.3s ease;
        }
        
        .suggestion-actions {
            position: absolute;
            top: 0.5rem;
            right: 0.5rem;
            display: flex;
            gap: 0.25rem;
            opacity: 0.7;
            transition: opacity 0.3s ease;
        }
        
        .suggestion-checkbox:hover .suggestion-actions {
            opacity: 1;
        }
        
        .suggestion-actions .btn {
            padding: 0.25rem 0.5rem;
            font-size: 0.75rem;
        }
        
        .edit-suggestion-form {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            border: 1px solid #dee2e6;
            margin-bottom: 0.75rem;
        }
        
        .edit-suggestion-form .input-group {
            margin-bottom: 0;
        }
        
        .edit-suggestion-form .btn {
            white-space: nowrap;
        }
        
        .suggestion-checkbox:hover {
            border-color: var(--primary-blue);
            box-shadow: 0 2px 8px rgba(0, 86, 179, 0.1);
        }

        /* Responsive Design for Checklist */
        @media (max-width: 768px) {
            .checklist-management-section {
                padding: 1.5rem;
            }

            .suggestion-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .suggestion-actions {
                width: 100%;
                justify-content: flex-end;
                position: static;
                margin-top: 0.5rem;
            }

            .suggestion-meta {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .edit-suggestion-form .input-group {
                flex-direction: column;
            }
            
            .edit-suggestion-form .btn {
                margin-top: 0.5rem;
            }
            
            .student-titles-section {
                padding: 1.5rem;
            }
            
            .title-item {
                padding: 1rem;
            }
            
            .title-item .d-flex {
                flex-direction: column;
                align-items: flex-start !important;
                gap: 1rem;
            }
            
            .vote-buttons {
                align-self: flex-end;
            }
        }

        /* Student Titles Section Styles */
        .student-titles-section {
            background: linear-gradient(135deg, #fff8e1 0%, #ffecb3 100%);
            border-radius: 16px;
            padding: 2rem;
            margin: 2rem 0;
            border: 1px solid var(--accent-yellow-dark);
        }
        
        .student-titles-section h6 {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 1.5rem;
            font-size: 1.1rem;
        }
        
        .research-info-section .card {
            border: 1px solid var(--border-color);
            border-radius: 12px;
            box-shadow: var(--shadow-sm);
        }
        
        .research-info-section .card-header {
            background: var(--gradient-primary);
            color: var(--white);
            border-radius: 12px 12px 0 0;
            padding: 1rem 1.5rem;
        }
        
        .research-info-section .card-body {
            padding: 1.5rem;
        }
        
        .research-content {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            border: 1px solid #e9ecef;
        }
        
        .form-select {
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 0.75rem 1rem;
            transition: all 0.3s ease;
        }
        
        .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 86, 179, 0.25);
        }
        
        .title-item {
            background: var(--white);
            border-radius: 12px;
            padding: 1.5rem;
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }
        
        .title-item:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            border-color: var(--primary-blue);
        }
        
        .title-number {
            background: var(--gradient-primary);
            color: var(--white);
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .title-text {
            font-weight: 600;
            color: var(--text-primary);
            font-size: 1.1rem;
        }
        
        .vote-buttons .btn {
            transition: all 0.3s ease;
            border-radius: 8px;
            padding: 0.5rem 0.75rem;
        }
        
        .vote-buttons .btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-sm);
        }
        
        .vote-info {
            margin-top: 0.5rem;
        }
        
        .vote-info .fas {
            margin-right: 0.25rem;
        }

        /* Additional Professional Enhancements */
        .text-muted {
            color: var(--text-secondary) !important;
        }

        .mb-2 {
            margin-bottom: 0.5rem !important;
        }

        .mb-4 {
            margin-bottom: 1.5rem !important;
        }

        .me-2 {
            margin-right: 0.5rem !important;
        }

        .me-3 {
            margin-right: 1rem !important;
        }

        .mt-4 {
            margin-top: 1.5rem !important;
        }

        .py-4 {
            padding-top: 1.5rem !important;
            padding-bottom: 1.5rem !important;
        }

        .gap-3 {
            gap: 1rem !important;
        }

        /* Research Information Form Styles */
        .research-info-form-container {
            background: var(--white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-md);
            border: 1px solid var(--border-color);
            margin-bottom: 2rem;
        }

        .research-info-form-container h6 {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 1.25rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .research-form-section {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--primary-blue);
            position: relative;
            transition: all 0.3s ease;
        }

        .research-form-section:hover {
            background: #f1f3f4;
            border-left-color: var(--accent-yellow);
        }

        .research-form-section h6 {
            color: var(--primary-blue);
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .research-form-section .section-number {
            background: var(--primary-blue);
            color: var(--white);
            width: 28px;
            height: 28px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.875rem;
            flex-shrink: 0;
        }

        .research-form-section .section-content {
            background: var(--white);
            border-radius: 8px;
            padding: 1.25rem;
            border: 1px solid #e9ecef;
            line-height: 1.6;
        }

        .research-form-section .section-content p {
            margin: 0;
            color: var(--text-primary);
        }

        .research-form-section .section-content strong {
            color: var(--primary-blue);
            font-weight: 600;
        }

        .research-dropdown-container {
            background: var(--white);
            border-radius: 8px;
            padding: 1.25rem;
            border: 2px solid var(--primary-blue);
            margin-bottom: 1.5rem;
        }

        .research-dropdown-container .form-label {
            color: var(--primary-blue);
            font-weight: 600;
            margin-bottom: 0.75rem;
        }

        .research-dropdown-container .form-select {
            border: 2px solid #e9ecef;
            border-radius: 8px;
            padding: 0.75rem 1rem;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .research-dropdown-container .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 86, 179, 0.25);
        }

        .research-content {
            animation: fadeIn 0.5s ease-in-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .no-research-message {
            text-align: center;
            padding: 2rem;
            color: var(--text-secondary);
            font-style: italic;
            background: #f8f9fa;
            border-radius: 8px;
            border: 2px dashed #dee2e6;
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            <span>Back to Dashboard</span>
        </a>

        <div class="page-header">
            <h1><i class="fas fa-users-cog me-3"></i>Assigned Research Groups</h1>
            <p>Manage and review your assigned research groups with enhanced filtering</p>
        </div>

        <!-- Enhanced Filters Section -->
        <div class="filters-container">
            <div class="filters-row">
                <div class="filter-group">
                    <label for="search"><i class="fas fa-search me-2"></i>Search Groups</label>
                    <div class="search-wrapper">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" 
                               id="search" 
                               name="search" 
                               class="search-input" 
                               placeholder="Search by group name, research title, or department..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>
                </div>
                
                <div class="filter-group">
                    <label for="department"><i class="fas fa-building me-2"></i>Department</label>
                    <select id="department" name="department" class="department-select">
                        <option value="">All Departments</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo $dept['id']; ?>" 
                                    <?php echo ($selected_department == $dept['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($dept['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label for="defense_type"><i class="fas fa-shield-alt me-2"></i>Defense Type</label>
                    <select id="defense_type" name="defense_type" class="department-select">
                        <option value="">All Defense Types</option>
                        <option value="proposal" <?php echo ($selected_defense_type == 'proposal') ? 'selected' : ''; ?>>Proposal Defense</option>
                        <option value="final" <?php echo ($selected_defense_type == 'final') ? 'selected' : ''; ?>>Final Defense</option>
                        <option value="title_hearing" <?php echo ($selected_defense_type == 'title_hearing') ? 'selected' : ''; ?>>Title Hearing</option>
                    </select>
                </div>
                
                <div class="filter-buttons">
                    <a href="assigned_groups.php" class="btn-filter btn-clear">
                        <i class="fas fa-times"></i>
                        Clear
                    </a>
                </div>
            </div>
        </div>

        <!-- Results Summary -->
        <?php if ($search_query || $selected_department): ?>
            <div class="results-summary">
                <h6><i class="fas fa-info-circle me-2"></i>Filter Results</h6>
                <p>
                    <?php 
                    $total_results = count($assigned_groups);
                    echo "Found {$total_results} group(s)";
                    
                    $filters = [];
                    if ($search_query) {
                        $filters[] = "matching '{$search_query}'";
                    }
                    if ($selected_department) {
                            $dept_name = '';
                            foreach ($departments as $dept) {
                                if ($dept['id'] == $selected_department) {
                                    $dept_name = $dept['name'];
                                    break;
                                }
                            }
                            $filters[] = "in {$dept_name} department";
                        }
                        if ($selected_defense_type) {
                            $defense_type_name = '';
                            switch($selected_defense_type) {
                                case 'proposal': $defense_type_name = 'Proposal Defense'; break;
                                case 'final': $defense_type_name = 'Final Defense'; break;
                                case 'title_hearing': $defense_type_name = 'Title Hearing'; break;
                            }
                            $filters[] = "for {$defense_type_name}";
                        }
                    
                    if (!empty($filters)) {
                        echo " " . implode(" and ", $filters);
                    }
                    ?>
                </p>
            </div>
        <?php endif; ?>

        <?php if (empty($assigned_groups)): ?>
            <div class="no-results">
                <i class="fas fa-search"></i>
                <h3>No Groups Found</h3>
                <p>
                    <?php if ($search_query || $selected_department): ?>
                        No research groups match your current filters. Try adjusting your search criteria.
                    <?php else: ?>
                        You don't have any research groups assigned yet.
                    <?php endif; ?>
                </p>
                <?php if ($search_query || $selected_department): ?>
                    <a href="assigned_groups.php" class="btn-filter btn-primary">
                        <i class="fas fa-list"></i>
                        View All Groups
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover groups-table">
                    <thead>
                        <tr>
                            <th><i class="fas fa-users me-2"></i>Group</th>
                            <th><i class="fas fa-book me-2"></i>Research Title</th>
                            <th><i class="fas fa-building me-2"></i>Department</th>
                            <th><i class="fas fa-flag me-2"></i>Stage</th>
                            <th><i class="fas fa-cogs me-2"></i>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assigned_groups as $group): ?>
                            <tr class="group-row" 
                                 data-group-name="<?php echo strtolower(htmlspecialchars($group['group_name'])); ?>" 
                                 data-research-title="<?php echo strtolower(htmlspecialchars($group['research_title'] ?? '')); ?>" 
                                 data-department="<?php echo strtolower(htmlspecialchars($group['department_name'] ?? '')); ?>"
                                 data-department-id="<?php echo htmlspecialchars($group['department_id'] ?? ''); ?>"
                                 data-defense-type="<?php echo strtolower(htmlspecialchars($group['defense_type'] ?? '')); ?>">
                                <td>
                                    <div class="group-info">
                                        <div class="group-name fw-bold">
                                            <?php echo htmlspecialchars($group['group_name']); ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="research-title">
                                        <?php echo htmlspecialchars($group['research_title'] ?? 'No title provided'); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="department-badge">
                                        <?php echo htmlspecialchars($group['department_name'] ?? 'Not Set'); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php
                                    // Map stage values to display names
                                    $stage_display = [
                                        'title_hearing' => 'TITLE HEARING',
                                        'title_approved_pending_schedule' => 'TITLE HEARING',
                                        'proposal_defense' => 'PROPOSAL',
                                        'proposal' => 'PROPOSAL',
                                        'methodology' => 'PROPOSAL',
                                        'final_defense' => 'FINAL ORAL DEFENSE',
                                        'implementation' => 'FINAL ORAL DEFENSE',
                                        'completed' => 'COMPLETED'
                                    ];
                                    $current_stage = $group['group_stage'] ?? $group['stage'] ?? $group['defense_type'] ?? 'title_hearing';
                                    $display_stage = $stage_display[strtolower($current_stage)] ?? strtoupper($current_stage);
                                    ?>
                                    <span class="badge bg-info text-white stage-badge">
                                        <?php echo htmlspecialchars($display_stage); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <?php 
                                        // Get defense_id for attendance check
                                        $defense_stmt = $conn->prepare("SELECT id FROM defense_schedules WHERE group_id = ?");
                                        $defense_stmt->execute([$group['id']]);
                                        $defense_id = $defense_stmt->fetchColumn();
                                        
                                        // Check panelist attendance status
                                        $attendance_status = getPanelistAttendanceStatus($conn, $_SESSION['user_id'], $defense_id);
                                        $is_absent = ($attendance_status === 'Absent');
                                        ?>
                                        
                                        <!-- View Details Button -->
                                        <a href="group_details.php?id=<?php echo $group['id']; ?>" 
                                           class="btn btn-sm btn-outline-primary me-1 <?php echo $is_absent ? 'disabled' : ''; ?>" 
                                           <?php echo $is_absent ? 'onclick="return false;" title="Access restricted - You are marked as absent"' : ''; ?>>
                                            <?php if ($is_absent): ?>
                                                <i class="fas fa-lock"></i> Restricted
                                            <?php else: ?>
                                                Group Details
                                            <?php endif; ?>
                                        </a>
                                        
                                     
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Real-time search functionality
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('search');
            const departmentSelect = document.getElementById('department');
            const groupRows = document.querySelectorAll('.group-row');
            
            function filterGroups() {
                const searchTerm = searchInput.value.toLowerCase();
                const selectedDept = departmentSelect.value;
                const defenseTypeSelect = document.getElementById('defense_type');
                const selectedDefenseType = defenseTypeSelect ? defenseTypeSelect.value : '';
                let visibleCount = 0;
                
                // Add loading indicator
                const tableContainer = document.querySelector('.table-responsive');
                if (tableContainer) {
                    tableContainer.style.opacity = '0.7';
                    tableContainer.style.transition = 'opacity 0.3s ease';
                }
                
                // Small delay to show loading effect
                setTimeout(() => {
                    groupRows.forEach(row => {
                        const groupName = row.dataset.groupName || '';
                        const researchTitle = row.dataset.researchTitle || '';
                        const department = row.dataset.department || '';
                        
                        // Get defense type from the stage badge
                        const stageBadge = row.querySelector('.stage-badge');
                        const defenseType = stageBadge ? stageBadge.textContent.toLowerCase() : '';
                        
                        const matchesSearch = !searchTerm || 
                            groupName.includes(searchTerm) || 
                            researchTitle.includes(searchTerm) || 
                            department.includes(searchTerm);
                        
                        const matchesDepartment = !selectedDept || 
                            row.getAttribute('data-department-id') === selectedDept;
                        
                        const matchesDefenseType = !selectedDefenseType || 
                            defenseType.includes(selectedDefenseType.toLowerCase()) ||
                            (selectedDefenseType === 'proposal' && defenseType.includes('proposal')) ||
                            (selectedDefenseType === 'final' && defenseType.includes('final')) ||
                            (selectedDefenseType === 'title_hearing' && defenseType.includes('title'));
                        
                        if (matchesSearch && matchesDepartment && matchesDefenseType) {
                            row.style.display = 'table-row';
                            row.style.animation = 'fadeInRow 0.3s ease-in-out';
                            visibleCount++;
                        } else {
                            row.style.display = 'none';
                        }
                    });
                    
                    // Update results summary
                    updateResultsSummary(visibleCount, searchTerm, selectedDept, selectedDefenseType);
                    
                    // Remove loading effect
                    if (tableContainer) {
                        tableContainer.style.opacity = '1';
                    }
                    
                    // Show no results message if needed
                    showNoResultsMessage(visibleCount);
                }, 150);
            }
            
            // Function to update results summary
            function updateResultsSummary(count, searchTerm, selectedDept, selectedDefenseType) {
                let summaryContainer = document.querySelector('.results-summary');
                
                // Create summary container if it doesn't exist
                if (!summaryContainer && (searchTerm || selectedDept || selectedDefenseType)) {
                    summaryContainer = document.createElement('div');
                    summaryContainer.className = 'results-summary';
                    summaryContainer.innerHTML = `
                        <h6><i class="fas fa-info-circle me-2"></i>Filter Results</h6>
                        <p class="filter-count"></p>
                    `;
                    
                    const filtersContainer = document.querySelector('.filters-container');
                    if (filtersContainer) {
                        filtersContainer.insertAdjacentElement('afterend', summaryContainer);
                    }
                }
                
                if (summaryContainer) {
                    const countElement = summaryContainer.querySelector('.filter-count') || summaryContainer.querySelector('p');
                    
                    if (searchTerm || selectedDept || selectedDefenseType) {
                        let message = `Found ${count} group(s)`;
                        let filters = [];
                        
                        if (searchTerm) {
                            filters.push(`matching '${searchTerm}'`);
                        }
                        
                        if (selectedDept) {
                            const deptSelect = document.getElementById('department');
                            const deptName = deptSelect.options[deptSelect.selectedIndex].text;
                            if (deptName !== 'All Departments') {
                                filters.push(`in ${deptName} department`);
                            }
                        }
                        
                        if (selectedDefenseType) {
                            const defenseSelect = document.getElementById('defense_type');
                            const defenseName = defenseSelect.options[defenseSelect.selectedIndex].text;
                            if (defenseName !== 'All Defense Types') {
                                filters.push(`for ${defenseName}`);
                            }
                        }
                        
                        if (filters.length > 0) {
                            message += ' ' + filters.join(' and ');
                        }
                        
                        countElement.textContent = message;
                        summaryContainer.style.display = 'block';
                        summaryContainer.style.animation = 'fadeIn 0.3s ease-in-out';
                    } else {
                        summaryContainer.style.display = 'none';
                    }
                }
            }
            
            // Function to show/hide no results message
            function showNoResultsMessage(visibleCount) {
                let noResultsDiv = document.querySelector('.no-results-filter');
                
                if (visibleCount === 0) {
                    if (!noResultsDiv) {
                        noResultsDiv = document.createElement('div');
                        noResultsDiv.className = 'no-results no-results-filter';
                        noResultsDiv.innerHTML = `
                            <i class="fas fa-search"></i>
                            <h3>No Groups Found</h3>
                            <p>No research groups match your current filters. Try adjusting your search criteria.</p>
                        `;
                        
                        const tableContainer = document.querySelector('.table-responsive');
                        if (tableContainer) {
                            tableContainer.insertAdjacentElement('afterend', noResultsDiv);
                        }
                    }
                    noResultsDiv.style.display = 'block';
                    noResultsDiv.style.animation = 'fadeIn 0.3s ease-in-out';
                } else {
                    if (noResultsDiv) {
                        noResultsDiv.style.display = 'none';
                    }
                }
            }
            
            // Add event listeners for real-time filtering with debouncing
            let filterTimeout;
            
            function debounceFilter() {
                clearTimeout(filterTimeout);
                filterTimeout = setTimeout(filterGroups, 300);
            }
            
            if (searchInput) {
                searchInput.addEventListener('input', debounceFilter);
                searchInput.addEventListener('keyup', function(e) {
                    if (e.key === 'Escape') {
                        this.value = '';
                        filterGroups();
                    }
                });
            }
            
            if (departmentSelect) {
                departmentSelect.addEventListener('change', filterGroups);
            }
            
            const defenseTypeSelect = document.getElementById('defense_type');
            if (defenseTypeSelect) {
                defenseTypeSelect.addEventListener('change', filterGroups);
            }
            
            // Enhanced keyboard navigation
            if (searchInput) {
                searchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        document.querySelector('.filters-form').submit();
                    }
                });
                
                // Auto-focus search on page load if no filters are active
                const defenseTypeSelect = document.getElementById('defense_type');
                if (!searchInput.value && (!departmentSelect || !departmentSelect.value) && (!defenseTypeSelect || !defenseTypeSelect.value)) {
                    searchInput.focus();
                }
            }

            // Add smooth scrolling and enhanced interactions
            // Smooth scroll for anchor links
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function (e) {
                    e.preventDefault();
                    document.querySelector(this.getAttribute('href')).scrollIntoView({
                        behavior: 'smooth'
                    });
                });
            });

            // Add loading states for buttons
            document.querySelectorAll('.btn-action, .btn-google-drive').forEach(button => {
                button.addEventListener('click', function() {
                    const originalText = this.innerHTML;
                    this.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Loading...';
                    this.style.pointerEvents = 'none';
                    
                    // Reset after a short delay (in case the page doesn't navigate)
                    setTimeout(() => {
                        this.innerHTML = originalText;
                        this.style.pointerEvents = 'auto';
                    }, 3000);
                });
            });

            // Add intersection observer for animations
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.opacity = '1';
                        entry.target.style.transform = 'translateY(0)';
                    }
                });
            }, {
                threshold: 0.1
            });

            document.querySelectorAll('.group-row').forEach(row => {
                row.style.opacity = '0';
                row.style.transform = 'translateY(30px)';
                row.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
                observer.observe(row);
            });
        });

        // Title Suggestion Functions
        function submitTitleSuggestion(groupId) {
            const input = document.getElementById(`newTitleSuggestion_${groupId}`);
            const title = input.value.trim();
            
            if (!title) {
                alert('Please enter a title suggestion.');
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'suggest_title');
            formData.append('group_id', groupId);
            formData.append('suggested_title', title);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    input.value = '';
                    showNotification('Title suggestion submitted successfully!', 'success');
                    // Refresh the suggestions list
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showNotification(data.message || 'Failed to submit suggestion', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('An error occurred. Please try again.', 'error');
            });
        }
        
        // Edit Title Suggestion
        function editTitleSuggestion(suggestionId, currentTitle) {
            // Hide the suggestion display and show edit form
            document.getElementById(`suggestion_${suggestionId}`).style.display = 'none';
            document.getElementById(`editForm_${suggestionId}`).style.display = 'block';
        }
        
        // Cancel Edit
        function cancelEdit(suggestionId) {
            // Show the suggestion display and hide edit form
            document.getElementById(`suggestion_${suggestionId}`).style.display = 'block';
            document.getElementById(`editForm_${suggestionId}`).style.display = 'none';
        }
        
        // Save Edited Title
        function saveEditedTitle(suggestionId) {
            const newTitle = document.getElementById(`editTitle_${suggestionId}`).value.trim();
            
            if (!newTitle) {
                alert('Please enter a title.');
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'edit_title_suggestion');
            formData.append('suggestion_id', suggestionId);
            formData.append('new_title', newTitle);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update the display
                    document.getElementById(`title_text_${suggestionId}`).textContent = newTitle;
                    cancelEdit(suggestionId);
                    showNotification('Title updated successfully!', 'success');
                } else {
                    showNotification(data.message || 'Failed to update title', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('An error occurred. Please try again.', 'error');
            });
        }
        
        // Delete Title Suggestion
        function deleteTitleSuggestion(suggestionId) {
            if (!confirm('Are you sure you want to delete this title suggestion?')) {
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'delete_title_suggestion');
            formData.append('suggestion_id', suggestionId);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Remove the suggestion from display
                    document.getElementById(`suggestion_${suggestionId}`).remove();
                    document.getElementById(`editForm_${suggestionId}`).remove();
                    showNotification('Title suggestion deleted successfully!', 'success');
                } else {
                    showNotification(data.message || 'Failed to delete suggestion', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('An error occurred. Please try again.', 'error');
            });
        }
        
        function submitTitleSelection(groupId) {
            const form = document.getElementById(`titleSelectionForm_${groupId}`);
            const selectedTitles = form.querySelectorAll('input[name="selected_titles[]"]:checked');
            const customTitle = form.querySelector('input[name="custom_title"]').value.trim();
            
            // Check if at least one title is selected or custom title is provided
            if (selectedTitles.length === 0 && !customTitle) {
                alert('Please select at least one title or provide a custom title.');
                return;
            }
            
            // Check if both selected titles and custom title are provided
            if (selectedTitles.length > 0 && customTitle) {
                alert('Please either select from existing titles OR provide a custom title, not both.');
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'select_titles');
            formData.append('group_id', groupId);
            
            if (customTitle) {
                formData.append('custom_title', customTitle);
            } else {
                selectedTitles.forEach(checkbox => {
                    formData.append('selected_titles[]', checkbox.value);
                });
            }
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('Title selection submitted successfully!', 'success');
                    // Reset form
                    form.reset();
                } else {
                    showNotification(data.message || 'Failed to submit selection', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('An error occurred. Please try again.', 'error');
            });
        }
        
        function voteForTitle(suggestionId) {
            const formData = new FormData();
            formData.append('action', 'vote_title');
            formData.append('suggestion_id', suggestionId);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update vote count and button state
                    const suggestionItem = document.querySelector(`[data-suggestion-id="${suggestionId}"]`);
                    const voteCount = suggestionItem.querySelector('.vote-count');
                    const voteBtn = suggestionItem.querySelector('.vote-btn');
                    
                    voteCount.textContent = data.vote_count;
                    voteBtn.disabled = true;
                    voteBtn.innerHTML = '<i class="fas fa-thumbs-up me-1"></i>Voted';
                    
                    showNotification('Vote submitted successfully!', 'success');
                } else {
                    showNotification(data.message || 'Failed to vote', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('An error occurred. Please try again.', 'error');
            });
        }
        
        function showNotification(message, type) {
            // Create notification element
            const notification = document.createElement('div');
            notification.className = `alert alert-${type === 'success' ? 'success' : 'danger'} notification-toast`;
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 9999;
                min-width: 300px;
                animation: slideInRight 0.3s ease;
            `;
            notification.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'} me-2"></i>
                ${message}
            `;
            
            document.body.appendChild(notification);
            
            // Remove after 3 seconds
            setTimeout(() => {
                notification.style.animation = 'slideOutRight 0.3s ease';
                setTimeout(() => {
                    document.body.removeChild(notification);
                }, 300);
            }, 3000);
        }
        
        // Add CSS for notifications
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideInRight {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
            @keyframes slideOutRight {
                from { transform: translateX(0); opacity: 1; }
                to { transform: translateX(100%); opacity: 0; }
            }
        `;
        document.head.appendChild(style);
        
        // Add keyboard support for edit forms
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                // Cancel any open edit forms
                const editForms = document.querySelectorAll('.edit-suggestion-form[style*="block"]');
                editForms.forEach(form => {
                    const suggestionId = form.id.replace('editForm_', '');
                    cancelEdit(suggestionId);
                });
            }
        });
        
        function voteStudentTitle(submissionId, voteType) {
            fetch('assigned_groups.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=vote_student_title&submission_id=${submissionId}&vote_type=${voteType}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Error voting: ' + data.error);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while voting.');
            });
        }
        
        // Research Information Display Function
        function showResearchInfo(groupId, selectedIndex) {
            // Hide all research content divs for this group
            const allContents = document.querySelectorAll(`[id^="research_content_${groupId}_"]`);
            allContents.forEach(content => {
                content.style.display = 'none';
            });
            
            // Hide the no research message
            const noResearchMessage = document.getElementById(`no_research_message_${groupId}`);
            if (noResearchMessage) {
                noResearchMessage.style.display = 'none';
            }
            
            if (selectedIndex !== '') {
                // Show the selected research content
                const selectedContent = document.getElementById(`research_content_${groupId}_${selectedIndex}`);
                if (selectedContent) {
                    selectedContent.style.display = 'block';
                }
            } else {
                // Show the no research message if no selection
                if (noResearchMessage) {
                    noResearchMessage.style.display = 'block';
                }
            }
        }
    </script>
</body>
</html>
