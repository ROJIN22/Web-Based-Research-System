<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');
require_once('../includes/notification_handler.php');

// Mark page as visited for navigation tracking
require_once('../includes/page_visit_tracker.php');
$pageTracker = new PageVisitTracker($conn);
$pageTracker->markPageVisited($_SESSION['user_id'], 'research_titles', 'admin');

// Get filter parameters
$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
$selected_department = isset($_GET['department']) ? (int)$_GET['department'] : '';
$selected_status = isset($_GET['status']) ? trim($_GET['status']) : '';

// Get departments for filter dropdown
$stmt_departments = $conn->prepare("SELECT id, name FROM departments ORDER BY name");
$stmt_departments->execute();
$departments = $stmt_departments->fetchAll(PDO::FETCH_ASSOC);

// Build the WHERE clause for filtering
$where_conditions = [];
$params = [];
$having_conditions = [];

if (!empty($search_query)) {
    $where_conditions[] = "(rg.group_name LIKE ? OR rg.research_title LIKE ? OR u_leader.full_name LIKE ? OR u_leader.student_id LIKE ? OR c.course_name LIKE ? OR c.course_code LIKE ?)";
    $search_param = "%{$search_query}%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param, $search_param]);
}

if (!empty($selected_department)) {
    $where_conditions[] = "c.department_id = ?";
    $params[] = $selected_department;
}

// Add status filtering using HAVING clause since we're using aggregate functions
if (!empty($selected_status)) {
    switch ($selected_status) {
        case 'pending':
            $having_conditions[] = "COUNT(CASE WHEN sts.approval_status = 'pending' THEN 1 END) > 0";
            break;
        case 'approved':
            $having_conditions[] = "COUNT(CASE WHEN sts.approval_status = 'approved' THEN 1 END) > 0";
            break;
        case 'coordinator_approved':
            $having_conditions[] = "COUNT(CASE WHEN sts.approval_status = 'coordinator_approved' THEN 1 END) > 0";
            break;
        case 'coordinator_rejected':
            $having_conditions[] = "COUNT(CASE WHEN sts.approval_status = 'coordinator_rejected' THEN 1 END) > 0";
            break;
        case 'rejected':
            $having_conditions[] = "COUNT(CASE WHEN sts.approval_status = 'rejected' THEN 1 END) > 0";
            break;
        case 'final_set':
            $having_conditions[] = "COUNT(CASE WHEN sts.is_final_title = 1 THEN 1 END) > 0";
            break;
        case 'no_final':
            $having_conditions[] = "COUNT(CASE WHEN sts.is_final_title = 1 THEN 1 END) = 0";
            break;
    }
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";
$having_clause = !empty($having_conditions) ? "HAVING " . implode(" AND ", $having_conditions) : "";

// Handle AJAX requests for approval/rejection and final title setting
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'approve_title') {
        $submission_id = $_POST['submission_id'] ?? 0;
        $admin_id = $_SESSION['user_id'];
        
        if ($submission_id) {
            try {
                $stmt = $conn->prepare("UPDATE student_title_submissions SET approval_status = 'approved', approved_by = ?, approved_at = NOW() WHERE id = ?");
                $stmt->execute([$admin_id, $submission_id]);
                
                // Get submission details for notification
                $stmt = $conn->prepare("
                    SELECT sts.title, sts.group_id, rg.group_name, u.full_name as submitted_by
                    FROM student_title_submissions sts
                    JOIN research_groups rg ON sts.group_id = rg.id
                    JOIN users u ON sts.submitted_by = u.id
                    WHERE sts.id = ?
                ");
                $stmt->execute([$submission_id]);
                $submission = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($submission) {
                    // Notify group members
                    $stmt_members = $conn->prepare("
                        SELECT u.id, u.full_name 
                        FROM users u 
                        JOIN group_members gm ON u.id = gm.user_id 
                        WHERE gm.group_id = ? AND u.role = 'student'
                    ");
                    $stmt_members->execute([$submission['group_id']]);
                    $members = $stmt_members->fetchAll(PDO::FETCH_ASSOC);
                    
                    foreach ($members as $member) {
                        $message = "Your research title '{$submission['title']}' has been approved by admin.";
                        sendNotification($member['id'], $message, 'student', 'Title Approved');
                    }
                }
                
                echo json_encode(['success' => true, 'message' => 'Title approved successfully']);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Error approving title: ' . $e->getMessage()]);
            }
        }
        exit;
    }
    
    if ($action === 'reject_title') {
        $submission_id = $_POST['submission_id'] ?? 0;
        $rejection_reason = trim($_POST['rejection_reason'] ?? '');
        $admin_id = $_SESSION['user_id'];
        
        if ($submission_id) {
            try {
                $stmt = $conn->prepare("UPDATE student_title_submissions SET approval_status = 'rejected', rejection_reason = ?, approved_by = ?, approved_at = NOW() WHERE id = ?");
                $stmt->execute([$rejection_reason, $admin_id, $submission_id]);
                
                // Get submission details for notification
                $stmt = $conn->prepare("
                    SELECT sts.title, sts.group_id, rg.group_name
                    FROM student_title_submissions sts
                    JOIN research_groups rg ON sts.group_id = rg.id
                    WHERE sts.id = ?
                ");
                $stmt->execute([$submission_id]);
                $submission = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($submission) {
                    // Notify group members
                    $stmt_members = $conn->prepare("
                        SELECT u.id, u.full_name 
                        FROM users u 
                        JOIN group_members gm ON u.id = gm.user_id 
                        WHERE gm.group_id = ? AND u.role = 'student'
                    ");
                    $stmt_members->execute([$submission['group_id']]);
                    $members = $stmt_members->fetchAll(PDO::FETCH_ASSOC);
                    
                    foreach ($members as $member) {
                        $message = "Your research title '{$submission['title']}' has been rejected by admin.";
                        if (!empty($rejection_reason)) {
                            $message .= " Reason: {$rejection_reason}";
                        }
                        sendNotification($member['id'], $message, 'student', 'Title Rejected');
                    }
                }
                
                echo json_encode(['success' => true, 'message' => 'Title rejected successfully']);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Error rejecting title: ' . $e->getMessage()]);
            }
        }
        exit;
    }
    
    if ($action === 'approve_all_group') {
        $group_id = $_POST['group_id'] ?? 0;
        $admin_id = $_SESSION['user_id'];
        
        if ($group_id) {
            try {
                $stmt = $conn->prepare("UPDATE student_title_submissions SET approval_status = 'approved', approved_by = ?, approved_at = NOW() WHERE group_id = ? AND approval_status = 'pending'");
                $stmt->execute([$admin_id, $group_id]);
                
                $affected_rows = $stmt->rowCount();
                
                if ($affected_rows > 0) {
                    // Get group details
                    $stmt = $conn->prepare("SELECT group_name FROM research_groups WHERE id = ?");
                    $stmt->execute([$group_id]);
                    $group = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    // Notify group members
                    $stmt_members = $conn->prepare("
                        SELECT u.id, u.full_name 
                        FROM users u 
                        JOIN group_members gm ON u.id = gm.user_id 
                        WHERE gm.group_id = ? AND u.role = 'student'
                    ");
                    $stmt_members->execute([$group_id]);
                    $members = $stmt_members->fetchAll(PDO::FETCH_ASSOC);
                    
                    foreach ($members as $member) {
                        $message = "All your group's research titles have been approved by admin and are now available for panelist voting.";
                        sendNotification($member['id'], $message, 'student', 'All Titles Approved');
                    }
                }
                
                echo json_encode(['success' => true, 'message' => "Approved {$affected_rows} titles for the group"]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'Error approving group titles: ' . $e->getMessage()]);
            }
        }
        exit;
    }
    
    if ($action === 'set_final_title') {
        $group_id = $_POST['group_id'] ?? 0;
        $submission_id = $_POST['submission_id'] ?? 0;
        $admin_id = $_SESSION['user_id'];
        
        if ($group_id && $submission_id) {
            try {
                $conn->beginTransaction();
                
                // Reset any existing final title for this group
                $stmt = $conn->prepare("UPDATE student_title_submissions SET is_final_title = 0 WHERE group_id = ?");
                $stmt->execute([$group_id]);
                
                // Set the new final title
                $stmt = $conn->prepare("UPDATE student_title_submissions SET is_final_title = 1 WHERE id = ? AND group_id = ?");
                $stmt->execute([$submission_id, $group_id]);
                
                // Get the title text
                $stmt = $conn->prepare("SELECT title FROM student_title_submissions WHERE id = ?");
                $stmt->execute([$submission_id]);
                $title_data = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Update research_groups table with final title
                $stmt = $conn->prepare("UPDATE research_groups SET research_title = ?, title_set_by = ?, title_set_at = NOW() WHERE id = ?");
                $stmt->execute([$title_data['title'], $admin_id, $group_id]);
                
                $conn->commit();
                
                // Notify group members and panelists
                $stmt_members = $conn->prepare("
                    SELECT u.id, u.full_name 
                    FROM users u 
                    JOIN group_members gm ON u.id = gm.user_id 
                    WHERE gm.group_id = ? AND u.role = 'student'
                ");
                $stmt_members->execute([$group_id]);
                $members = $stmt_members->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($members as $member) {
                    $message = "Your group's final research title has been set to: '{$title_data['title']}'";
                    sendNotification($member['id'], $message, 'student', 'Final Title Set');
                }
                
                // Notify panelists
                $stmt_panelists = $conn->prepare("SELECT id, full_name FROM users WHERE role = 'panelist'");
                $stmt_panelists->execute();
                $panelists = $stmt_panelists->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($panelists as $panelist) {
                    $message = "A final research title has been set: '{$title_data['title']}'";
                    sendNotification($panelist['id'], $message, 'panelist', 'Final Title Set');
                }
                
                echo json_encode(['success' => true, 'message' => 'Final title set successfully']);
            } catch (Exception $e) {
                $conn->rollback();
                echo json_encode(['success' => false, 'message' => 'Error setting final title: ' . $e->getMessage()]);
            }
        }
        exit;
    }
    
    // Add new handler for custom title
    if ($action === 'set_custom_final_title') {
        $group_id = $_POST['group_id'] ?? 0;
        $custom_title = trim($_POST['custom_title'] ?? '');
        $admin_id = $_SESSION['user_id'];
        
        if ($group_id && !empty($custom_title)) {
            try {
                $conn->beginTransaction();
                
                // Reset any existing final title for this group
                $stmt = $conn->prepare("UPDATE student_title_submissions SET is_final_title = 0 WHERE group_id = ?");
                $stmt->execute([$group_id]);
                
                // Insert the custom title as a new submission
                $stmt = $conn->prepare("
                    INSERT INTO student_title_submissions 
                    (group_id, title, submission_order, submitted_by, approval_status, is_final_title, approved_by, approved_at, created_at) 
                    VALUES (?, ?, 999, ?, 'approved', 1, ?, NOW(), NOW())
                ");
                $stmt->execute([$group_id, $custom_title, $admin_id, $admin_id]);
                
                // Update research_groups table with final title
                $stmt = $conn->prepare("UPDATE research_groups SET research_title = ?, title_set_by = ?, title_set_at = NOW() WHERE id = ?");
                $stmt->execute([$custom_title, $admin_id, $group_id]);
                
                $conn->commit();
                
                // Notify group members
                $stmt_members = $conn->prepare("
                    SELECT u.id, u.full_name 
                    FROM users u 
                    JOIN group_members gm ON u.id = gm.user_id 
                    WHERE gm.group_id = ? AND u.role = 'student'
                ");
                $stmt_members->execute([$group_id]);
                $members = $stmt_members->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($members as $member) {
                    $message = "Your group's final research title has been set to: '{$custom_title}' (Custom title set by admin). ";
                    
                    // Check if this is a completely new title (not from their submissions)
                    $stmt_check = $conn->prepare("
                        SELECT COUNT(*) as count 
                        FROM student_title_submissions 
                        WHERE group_id = ? AND title = ? AND submitted_by != ?
                    ");
                    $stmt_check->execute([$group_id, $custom_title, $admin_id]);
                    $existing_submission = $stmt_check->fetch(PDO::FETCH_ASSOC);
                    
                    if ($existing_submission['count'] == 0) {
                        $message .= "IMPORTANT: Since this is a new title, you are required to submit supporting details ( Authors and their statements, List bibliographic entries, Mention subjects/topics, etc.).";
                    }
                    
                    sendNotification($member['id'], $message, 'student', 'Final Title Set - Action Required');
                }
                
                // Notify panelists
                $stmt_panelists = $conn->prepare("SELECT id, full_name FROM users WHERE role = 'panelist'");
                $stmt_panelists->execute();
                $panelists = $stmt_panelists->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($panelists as $panelist) {
                    $message = "A custom final research title has been set: '{$custom_title}'";
                    sendNotification($panelist['id'], $message, 'panelist', 'Final Title Set');
                }
                
                echo json_encode(['success' => true, 'message' => 'Custom final title set successfully']);
            } catch (Exception $e) {
                $conn->rollBack();
                echo json_encode(['success' => false, 'message' => 'Error setting custom final title: ' . $e->getMessage()]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Group ID and custom title are required']);
        }
        exit;
    }
}

// Get ALL groups with title submissions (not just pending) with filtering
$stmt = $conn->prepare("
    SELECT 
        rg.id as group_id,
        rg.group_name,
        rg.research_title as current_title,
        u_leader.full_name as leader_name,
        u_leader.student_id as leader_student_id,
        c.course_code,
        c.course_name,
        d.name as department_name,
        COUNT(sts.id) as total_submissions,
        COUNT(CASE WHEN sts.approval_status = 'pending' THEN 1 END) as pending_count,
        COUNT(CASE WHEN sts.approval_status = 'coordinator_rejected' THEN 1 END) as coordinator_rejected_count,
        COUNT(CASE WHEN sts.approval_status = 'coordinator_approved' THEN 1 END) as coordinator_approved_count,
        COUNT(CASE WHEN sts.approval_status = 'approved' THEN 1 END) as approved_count,
        COUNT(CASE WHEN sts.approval_status = 'rejected' THEN 1 END) as rejected_count,
        COUNT(CASE WHEN sts.is_final_title = 1 THEN 1 END) as final_title_count,
        MIN(sts.created_at) as first_submission,
        MAX(sts.created_at) as last_submission
    FROM research_groups rg
    JOIN group_members gm ON rg.id = gm.group_id AND gm.role = 'leader'
    JOIN users u_leader ON gm.user_id = u_leader.id
    JOIN courses c ON u_leader.course_id = c.id
    JOIN departments d ON c.department_id = d.id
    JOIN student_title_submissions sts ON rg.id = sts.group_id
    {$where_clause}
    AND sts.group_id IN (
        SELECT DISTINCT group_id 
        FROM student_title_submissions 
        WHERE approval_status IN ('coordinator_approved', 'approved')
    )
    GROUP BY rg.id, rg.group_name, rg.research_title, u_leader.full_name, u_leader.student_id, c.course_code, c.course_name, d.name
    {$having_clause}
    ORDER BY first_submission DESC
");
$stmt->execute($params);
$groups_with_submissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Function to get title submissions for a specific group
function getGroupTitleSubmissions($conn, $group_id) {
    $stmt = $conn->prepare("
        SELECT 
            sts.id,
            sts.title,
            sts.submission_order,
            sts.approval_status,
            sts.rejection_reason,
            sts.created_at,
            sts.approved_at,
            u_submitted.full_name as submitted_by,
            u_submitted.student_id as submitted_by_id,
            u_approved.full_name as approved_by
        FROM student_title_submissions sts
        JOIN users u_submitted ON sts.submitted_by = u_submitted.id
        LEFT JOIN users u_approved ON sts.approved_by = u_approved.id
        WHERE sts.group_id = ?
        ORDER BY sts.submission_order ASC
    ");
    $stmt->execute([$group_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to get title submissions with voting results for a specific group
function getGroupTitleSubmissionsWithVotes($conn, $group_id) {
    $stmt = $conn->prepare("
        SELECT 
            sts.id,
            sts.title,
            sts.submission_order,
            sts.approval_status,
            sts.rejection_reason,
            sts.created_at,
            sts.approved_at,
            sts.is_final_title,
            u_submitted.full_name as submitted_by,
            u_submitted.student_id as submitted_by_id,
            u_approved.full_name as approved_by,
            COUNT(CASE WHEN stv.vote_type = 'upvote' THEN 1 END) as upvotes,
            COUNT(CASE WHEN stv.vote_type = 'downvote' THEN 1 END) as downvotes,
            COUNT(stv.id) as total_votes,
            GROUP_CONCAT(CASE WHEN stv.vote_type = 'upvote' THEN u_voter.full_name END) as upvoters,
            GROUP_CONCAT(CASE WHEN stv.vote_type = 'downvote' THEN u_voter.full_name END) as downvoters
        FROM student_title_submissions sts
        JOIN users u_submitted ON sts.submitted_by = u_submitted.id
        LEFT JOIN users u_approved ON sts.approved_by = u_approved.id
        LEFT JOIN student_title_votes stv ON sts.id = stv.submission_id
        LEFT JOIN users u_voter ON stv.panelist_id = u_voter.id
        WHERE sts.group_id = ?
        GROUP BY sts.id
        ORDER BY upvotes DESC, sts.submission_order ASC
    ");
    $stmt->execute([$group_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Function to check if group has a final title set
function hasGroupFinalTitle($conn, $group_id) {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM student_title_submissions WHERE group_id = ? AND is_final_title = 1");
    $stmt->execute([$group_id]);
    return $stmt->fetchColumn() > 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Title Submissions - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --light-yellow: rgb(255, 255, 255);
            --success-green: #10b981;
            --danger-red: #ef4444;
            --pure-white: #ffffff;
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--light-yellow) 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .back-button {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            border: none;
            color: var(--pure-white);
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(30, 64, 175, 0.3);
        }

        .back-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.4);
            color: var(--pure-white);
        }

        .page-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: var(--pure-white);
            padding: 2rem 0;
            margin-bottom: 2rem;
            border-radius: 15px;
            box-shadow: 0 8px 25px rgba(30, 64, 175, 0.2);
        }

        .group-card {
            background: var(--pure-white);
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 1.5rem;
            overflow: hidden;
            transition: transform 0.3s ease;
            border: 2px solid transparent;
        }

        .group-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            border-color: var(--accent-yellow);
        }

        .group-header {
            background: linear-gradient(135deg, var(--light-blue), var(--pure-white));
            padding: 1.5rem;
            border-bottom: 2px solid var(--accent-yellow);
        }

        .title-item {
            background: var(--pure-white);
            border: 2px solid var(--light-blue);
            border-radius: 10px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            transition: all 0.3s ease;
        }

        .title-item:hover {
            background: var(--light-yellow);
            transform: translateX(5px);
            border-color: var(--accent-yellow);
        }

        .title-item.pending {
            border-left: 4px solid var(--accent-yellow);
            background: var(--light-yellow);
        }

        .title-item.approved {
            border-left: 4px solid var(--success-green);
            background: #f0fdf4;
        }

        .title-item.rejected {
            border-left: 4px solid var(--danger-red);
            background: #fef2f2;
        }

        .title-item.most-voted {
            border: 3px solid #ffd700;
            background: linear-gradient(135deg, #fff9e6, #ffffff);
            position: relative;
        }

        .title-item.most-voted::before {
            content: '👑';
            position: absolute;
            top: -5px;
            right: -5px;
            font-size: 1.5rem;
            background: #ffd700;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-size: 0.875rem;
            font-weight: 600;
            border: 2px solid;
            white-space: nowrap;
            display: inline-block;
            min-width: fit-content;
        }

        .status-pending {
            background: var(--light-yellow);
            color: #92400e;
            border-color: var(--accent-yellow);
        }

        .status-approved {
            background: #d1fae5;
            color: #065f46;
            border-color: var(--success-green);
        }

        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
            border-color: var(--danger-red);
        }

        .status-coordinator-approved {
            background: #dbeafe;
            color: #1e40af;
            border-color: #3b82f6;
        }

        .status-coordinator-rejected {
            background: #fef2f2;
            color: #dc2626;
            border-color: #f87171;
        }

        .status-final {
            background: linear-gradient(135deg, #ffd700, #ffed4e);
            color: #92400e;
            border-color: #fbbf24;
        }

        .status-badge.status-final {
            background: linear-gradient(135deg, #fbbf24, #f59e0b);
            color: white;
            border: 1px solid #d97706;
        }

        .status-badge.status-final i {
            color: #fef3c7;
        }

        .final-title-badge {
            background: linear-gradient(135deg, var(--accent-yellow), #f59e0b);
            color: #92400e;
            padding: 0.25rem 0.5rem;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
        }
        
        /* Research Justification Styles */
        .research-justification-section {
            background: var(--light-blue);
            border-radius: 10px;
            padding: 1.5rem;
            border: 2px solid var(--accent-yellow);
        }
        
        .accordion-button {
            background: linear-gradient(135deg, #4285f4 0%, #1976d2 100%) !important;
            color: white !important;
            border: none !important;
            border-radius: 8px !important;
            font-weight: 600 !important;
            padding: 1rem 1.5rem !important;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1) !important;
        }
        
        .accordion-button:not(.collapsed) {
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%) !important;
            color: white !important;
            box-shadow: 0 4px 8px rgba(0,0,0,0.15) !important;
        }
        
        .accordion-button:focus {
            box-shadow: 0 0 0 0.25rem rgba(66, 133, 244, 0.25) !important;
        }
        
        .accordion-button::after {
            display: none !important;
        }
        
        .accordion-item {
            border: none !important;
            margin-bottom: 0.5rem;
        }
        
        .accordion-body {
            background: #f8fafc;
            border-radius: 0 0 8px 8px;
            border: 1px solid #e2e8f0;
            border-top: none;
        }
        
        .field-number {
            background: var(--primary-blue);
            color: var(--pure-white);
            padding: 0.3rem 0.6rem;
            border-radius: 50%;
            font-size: 0.8rem;
            font-weight: 600;
            margin-right: 0.5rem;
            display: inline-block;
            min-width: 1.5rem;
            text-align: center;
        }
        
        .info-content {
            background: var(--pure-white);
            padding: 0.75rem;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
            margin-top: 0.5rem;
            line-height: 1.6;
        }

        .voting-results {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.75rem;
            margin-top: 0.5rem;
        }

        .vote-count {
            background: #ffffff;
            border: 1px solid #d1d5db;
            border-radius: 20px;
            padding: 0.25rem 0.75rem;
            font-size: 0.875rem;
            font-weight: 600;
        }

        .upvote-count {
            color: var(--success-green);
            border-color: var(--success-green);
        }

        .downvote-count {
            color: var(--danger-red);
            border-color: var(--danger-red);
        }

        .btn-approve {
            background: linear-gradient(135deg, var(--success-green), #059669);
            border: 2px solid var(--success-green);
            color: var(--pure-white);
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-approve:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(16, 185, 129, 0.3);
            color: var(--pure-white);
            background: var(--success-green);
        }

        .btn-reject {
            background: linear-gradient(135deg, var(--danger-red), #dc2626);
            border: 2px solid var(--danger-red);
            color: var(--pure-white);
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-reject:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(239, 68, 68, 0.3);
            color: var(--pure-white);
            background: var(--danger-red);
        }

        .btn-set-final {
            background: linear-gradient(135deg, #ffd700, #ffed4e);
            border: 2px solid #fbbf24;
            color: #92400e;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-set-final:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(251, 191, 36, 0.3);
            color: #92400e;
            background: #ffd700;
        }

        .stats-card {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            border: 2px solid var(--light-blue);
            transition: all 0.3s ease;
        }

        .stats-card:hover {
            border-color: var(--accent-yellow);
            transform: translateY(-3px);
        }

        .stats-number {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }

        .collapse-toggle {
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .collapse-toggle:hover {
            background: var(--light-yellow);
        }

        .btn-approve-all {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            border: 2px solid var(--primary-blue);
            color: var(--pure-white);
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-approve-all:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(30, 64, 175, 0.3);
            color: var(--pure-white);
        }

        .alert {
            border-radius: 10px;
            border: 2px solid;
        }

        .alert-success {
            background: #f0fdf4;
            border-color: var(--success-green);
            color: #065f46;
        }

        .alert-danger {
            background: #fef2f2;
            border-color: var(--danger-red);
            color: #991b1b;
        }

        .alert-info {
            background: #f0f9ff;
            border-color: var(--secondary-blue);
            color: #1e40af;
        }

        .filters-section {
            background: var(--pure-white);
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            border: 2px solid var(--light-blue);
        }

        .filter-row {
            display: flex;
            gap: 1rem;
            align-items: end;
        }

        .form-group {
            flex: 1;
        }

        .form-group:last-child {
            flex: 0 0 auto;
        }

        .btn-clear {
            background: var(--danger-red);
            color: var(--pure-white);
            border: 2px solid var(--danger-red);
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 45px;
            height: 38px;
        }

        .btn-clear:hover {
            background: #dc2626;
            color: var(--pure-white);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(239, 68, 68, 0.3);
        }

        .form-label {
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }

        .form-control, .form-select {
            border: 2px solid var(--light-blue);
            border-radius: 8px;
            padding: 0.5rem 0.75rem;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--accent-yellow);
            box-shadow: 0 0 0 0.2rem rgba(251, 191, 36, 0.25);
        }

        @media (max-width: 768px) {
            .filter-row {
                flex-direction: column;
                align-items: stretch;
            }
            
            .form-group:last-child {
                flex: 1;
            }
            
            .btn-clear {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="container mt-4">
        <!-- Back to Dashboard Button -->
        <div class="mb-4">
            <a href="dashboard.php" class="back-button">
                <i class="fas fa-arrow-left"></i>
                BACK TO DASHBOARD
            </a>
        </div>

        <!-- Page Header -->
        <div class="page-header">
            <div class="container">
                <h1 class="mb-2">
                    <i class="fas fa-clipboard-list me-3"></i>
                    Research Title Submissions
                </h1>
                <p class="mb-0 opacity-75">View and manage all research title submissions from student groups</p>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="filters-section mb-4">
            <form method="GET" action="" id="filterForm">
                <div class="filter-row">
                    <div class="form-group">
                        <label for="search" class="form-label">
                            <i class="fas fa-search me-2"></i>Search
                        </label>
                        <input type="text" id="search" name="search" class="form-control" 
                               placeholder="Search by group name, research title, leader, student ID, or course..." 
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
                        <label for="status" class="form-label">
                            <i class="fas fa-flag me-2"></i>Status
                        </label>
                        <select id="status" name="status" class="form-select" onchange="submitFilterForm();">
                            <option value="">All Status</option>
                            <option value="pending" <?php echo ($selected_status == 'pending') ? 'selected' : ''; ?>>
                                Pending Titles
                            </option>
                            <option value="coordinator_approved" <?php echo ($selected_status == 'coordinator_approved') ? 'selected' : ''; ?>>
                                Subject Teacher Approved Titles
                            </option>
                            <option value="approved" <?php echo ($selected_status == 'approved') ? 'selected' : ''; ?>>
                                Approved Titles
                            </option>
                            <option value="rejected" <?php echo ($selected_status == 'rejected') ? 'selected' : ''; ?>>
                                Rejected Titles
                            </option>
                            <option value="final_set" <?php echo ($selected_status == 'final_set') ? 'selected' : ''; ?>>
                                Final Title Set
                            </option>
                            <option value="no_final" <?php echo ($selected_status == 'no_final') ? 'selected' : ''; ?>>
                                No Final Title
                            </option>
                        </select>
                    </div>
                    <div class="form-group">
                        <a href="manage_final_titles_enhanced.php" class="btn btn-clear">
                            <i class="fas fa-times"></i>
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <!-- Primary Overview Card -->
            <div class="col-lg-4 col-md-6 mb-3">
                <div class="stats-card">
                    <div class="stats-number text-primary"><?php echo count($groups_with_submissions); ?></div>
                    <div class="text-muted">Groups with Submissions</div>
                </div>
            </div>
            
          
            
            <div class="col-lg-4 col-md-6 mb-3">
                <div class="stats-card">
                    <div class="stats-number text-info">
                        <?php echo array_sum(array_column($groups_with_submissions, 'final_title_count')); ?>
                    </div>
                    <div class="text-muted">Final Titles Set</div>
                </div>
            </div>
            
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="stats-card">
                    <div class="stats-number text-warning">
                        <?php echo count(array_filter($groups_with_submissions, function($g) { return $g['final_title_count'] == 0; })); ?>
                    </div>
                    <div class="text-muted">No Final Title</div>
                </div>
            </div>
        </div>

        <!-- Groups with Submissions -->
        <div class="row">
            <div class="col-12">
                <h3 class="mb-4">
                    <i class="fas fa-list-check me-2 text-primary"></i>
                    All Research Groups with Title Submissions
                    <span class="badge" style="background: var(--accent-yellow); color: #92400e;"><?php echo count($groups_with_submissions); ?></span>
                </h3>

                <?php if (empty($groups_with_submissions)): ?>
                    <div class="group-card">
                        <div class="text-center p-5">
                            <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                            <h5 class="text-muted">No Title Submissions</h5>
                            <p class="text-muted">There are no research title submissions in the system.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($groups_with_submissions as $group): ?>
                        <div class="group-card">
                            <div class="group-header collapse-toggle" data-bs-toggle="collapse" data-bs-target="#group-<?php echo $group['group_id']; ?>">
                                <div class="row align-items-center">
                                    <div class="col-md-8">
                                        <h5 class="mb-1">
                                            <i class="fas fa-users me-2 text-primary"></i>
                                            <?php echo htmlspecialchars($group['group_name']); ?>
                                        </h5>
                                        <p class="text-muted mb-0">
                                            <strong>Leader:</strong> <?php echo htmlspecialchars($group['leader_name']); ?> (<?php echo htmlspecialchars($group['leader_student_id']); ?>) |
                                            <strong>Course:</strong> <?php echo htmlspecialchars($group['course_code']); ?> |
                                            <strong>Department:</strong> <?php echo htmlspecialchars($group['department_name']); ?>
                                        </p>
                                        <?php if ($group['current_title']): ?>
                            <?php $hasFinalTitleForGroup = hasGroupFinalTitle($conn, $group['group_id']); ?>
                            <p class="text-muted mb-0">
                                <strong>Current Title:</strong> <?php echo htmlspecialchars($group['current_title']); ?>
                                <?php if ($hasFinalTitleForGroup): ?>
                                    <button class="btn btn-sm btn-outline-warning ms-2" onclick="showCustomTitleModal(<?php echo $group['group_id']; ?>, '<?php echo htmlspecialchars($group['current_title'], ENT_QUOTES); ?>')" title="Edit Custom Final Title">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-4 text-end">
                                        <div class="d-flex justify-content-end gap-2 mb-2 flex-wrap">
                                            <?php if ($group['final_title_count'] > 0): ?>
                                                <span class="status-badge status-final">
                                                    <i class="fas fa-star me-1"></i>Final Title Set
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($group['pending_count'] > 0): ?>
                                                <span class="status-badge status-pending">
                                                    <i class="fas fa-clock me-1"></i><?php echo $group['pending_count']; ?> Pending
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($group['coordinator_rejected_count'] > 0): ?>
                                                <span class="status-badge status-coordinator-rejected">
                                                    <i class="fas fa-times-circle me-1"></i><?php echo $group['coordinator_rejected_count']; ?> Rejected by Subject Teacher
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($group['coordinator_approved_count'] > 0): ?>
                                                <span class="status-badge status-coordinator-approved">
                                                    <i class="fas fa-check-circle me-1"></i><?php echo $group['coordinator_approved_count']; ?> Approved by Subject Teacher
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($group['approved_count'] > 0): ?>
                                                <span class="status-badge status-approved">
                                                    <i class="fas fa-check me-1"></i><?php echo $group['approved_count']; ?> Approved by Admin
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($group['rejected_count'] > 0): ?>
                                                <span class="status-badge status-rejected">
                                                    <i class="fas fa-times me-1"></i><?php echo $group['rejected_count']; ?> Rejected
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-muted">
                                            <i class="fas fa-calendar me-1"></i>
                                            Submitted: <?php echo date('M j, Y', strtotime($group['first_submission'])); ?>
                                        </small>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="collapse" id="group-<?php echo $group['group_id']; ?>">
                                <div class="p-4">
                                    <?php if ($group['pending_count'] > 0): ?>
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <h6 class="mb-0">
                                                <i class="fas fa-list me-2"></i>
                                                Title Submissions (<?php echo $group['total_submissions']; ?> total)
                                            </h6>
                                            <button class="btn btn-approve-all" onclick="approveAllGroup(<?php echo $group['group_id']; ?>)">
                                                <i class="fas fa-check-double me-1"></i>
                                                Approve All Pending
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <h6 class="mb-3">
                                            <i class="fas fa-list me-2"></i>
                                            Title Submissions (<?php echo $group['total_submissions']; ?> total)
                                        </h6>
                                    <?php endif; ?>
                                    
                                    <?php 
                                    $submissions = getGroupTitleSubmissionsWithVotes($conn, $group['group_id']);
                                    $hasFinalTitle = hasGroupFinalTitle($conn, $group['group_id']);
                                    $mostVotedSubmission = !empty($submissions) ? $submissions[0] : null;
                                    
                                    foreach ($submissions as $submission): 
                                        $isMostVoted = ($mostVotedSubmission && $submission['upvotes'] > 0 && $submission['upvotes'] == $mostVotedSubmission['upvotes']);
                                    ?>
                                        <div class="title-item <?php echo $submission['approval_status']; ?> <?php echo $isMostVoted ? 'most-voted' : ''; ?>">
                                            <div class="row align-items-center">
                                                <div class="col-md-1">
                                                    <span class="badge bg-secondary">#<?php echo $submission['submission_order']; ?></span>
                                                    <?php if ($submission['is_final_title']): ?>
                                                        <div class="mt-1">
                                                            <span class="final-title-badge">
                                                                <i class="fas fa-crown me-1"></i>FINAL
                                                            </span>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="col-md-5">
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($submission['title']); ?></h6>
                                                    <small class="text-muted">
                                                        Submitted by: <?php echo htmlspecialchars($submission['submitted_by']); ?> (<?php echo htmlspecialchars($submission['submitted_by_id']); ?>)
                                                        on <?php echo date('M j, Y g:i A', strtotime($submission['created_at'])); ?>
                                                    </small>
                                                    
                                                    <!-- Voting Results -->
                                                    <?php if ($submission['total_votes'] > 0): ?>
                                                        <div class="voting-results">
                                                            <div class="d-flex align-items-center gap-2 mb-2">
                                                                <span class="vote-count upvote-count">
                                                                    <i class="fas fa-thumbs-up"></i> <?php echo $submission['upvotes']; ?>
                                                                </span>
                                                                <span class="vote-count downvote-count">
                                                                    <i class="fas fa-thumbs-down"></i> <?php echo $submission['downvotes']; ?>
                                                                </span>
                                                                <small class="text-muted">Total: <?php echo $submission['total_votes']; ?> votes</small>
                                                            </div>
                                                            <?php if ($submission['upvoters']): ?>
                                                                <small class="text-success d-block">
                                                                    <i class="fas fa-thumbs-up me-1"></i>
                                                                    Upvoted by: <?php echo htmlspecialchars($submission['upvoters']); ?>
                                                                </small>
                                                            <?php endif; ?>
                                                            <?php if ($submission['downvoters']): ?>
                                                                <small class="text-danger d-block">
                                                                    <i class="fas fa-thumbs-down me-1"></i>
                                                                    Downvoted by: <?php echo htmlspecialchars($submission['downvoters']); ?>
                                                                </small>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php else: ?>
                                                        <small class="text-muted"><i class="fas fa-info-circle me-1"></i>No votes yet</small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="col-md-3 d-flex align-items-center justify-content-center">
                                                    <span class="status-badge status-<?php echo $submission['approval_status']; ?> text-nowrap">
                                                        <?php 
                                                        if ($submission['approval_status'] === 'coordinator_rejected') {
                                                            echo 'Rejected by Subject Teacher';
                                                        } elseif ($submission['approval_status'] === 'coordinator_approved') {
                                                            echo 'Approved by Subject Teacher';
                                                        } elseif ($submission['approval_status'] === 'approved') {
                                                            echo 'Approved by Admin';
                                                        } else {
                                                            echo ucfirst(str_replace('_', ' ', $submission['approval_status']));
                                                        }
                                                        ?>
                                                    </span>
                                                </div>
                                                <div class="col-md-3 text-end">
                                                    <?php if ($submission['approval_status'] === 'pending'): ?>
                                                        <button class="btn btn-approve btn-sm me-1" onclick="approveTitle(<?php echo $submission['id']; ?>)">
                                                            <i class="fas fa-check"></i> Approve
                                                        </button>
                                                        <button class="btn btn-reject btn-sm" onclick="rejectTitle(<?php echo $submission['id']; ?>)">
                                                            <i class="fas fa-times"></i> Reject
                                                        </button>
                                                    <?php elseif ($submission['approval_status'] === 'approved'): ?>
                                                        <?php if (!$hasFinalTitle && $submission['total_votes'] > 0): ?>
                                                            <button class="btn btn-set-final btn-sm mb-2" onclick="setFinalTitle(<?php echo $group['group_id']; ?>, <?php echo $submission['id']; ?>)">
                                                                <i class="fas fa-crown me-1"></i>Set as Final Title
                                                            </button>
                                                            <br>
                                                        <?php endif; ?>
                                                        <small class="text-muted">
                                                            Approved by: <?php echo htmlspecialchars($submission['approved_by']); ?><br>
                                                            on <?php echo date('M j, Y g:i A', strtotime($submission['approved_at'])); ?>
                                                        </small>
                                                    <?php elseif ($submission['approval_status'] === 'rejected'): ?>
                                                        <small class="text-muted">
                                                            Rejected by: <?php echo htmlspecialchars($submission['approved_by']); ?><br>
                                                            on <?php echo date('M j, Y g:i A', strtotime($submission['approved_at'])); ?>
                                                            <?php if ($submission['rejection_reason']): ?>
                                                                <br><strong>Reason:</strong> <?php echo htmlspecialchars($submission['rejection_reason']); ?>
                                                            <?php endif; ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                    
                                    <?php if (!$hasFinalTitle && !empty($submissions) && $mostVotedSubmission && $mostVotedSubmission['upvotes'] > 0): ?>
                                        <div class="alert alert-info mt-3">
                                            <h6><i class="fas fa-lightbulb me-2"></i>Recommendation</h6>
                                            <p class="mb-2">Based on voting results, "<strong><?php echo htmlspecialchars($mostVotedSubmission['title']); ?></strong>" has the most votes (<?php echo $mostVotedSubmission['upvotes']; ?> upvotes).</p>
                                            <button class="btn btn-set-final btn-sm" onclick="setFinalTitle(<?php echo $group['group_id']; ?>, <?php echo $mostVotedSubmission['id']; ?>)">
                                                <i class="fas fa-crown me-1"></i>Set as Final Title
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <!-- Add Custom Title Button -->
                                    <?php if (!$hasFinalTitle): ?>
                                        <div class="mt-3">
                                            <button class="btn btn-warning" onclick="showCustomTitleModal(<?php echo $group['group_id']; ?>)">
                                                <i class="fas fa-edit me-1"></i>Set Custom Final Title
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <!-- Research Title Justification Form Section -->
                    <?php 
                    // Get research information for this group
                    $stmt_research = $conn->prepare("SELECT * FROM student_research_info WHERE group_id = ? ORDER BY title_order ASC LIMIT 5");
                    $stmt_research->execute([$group['group_id']]);
                    $research_info = $stmt_research->fetchAll(PDO::FETCH_ASSOC);
                    ?>
                    
                    <?php if (!empty($research_info)): ?>
                        <div class="research-justification-section mt-4">
                            <div class="d-flex align-items-center mb-3">
                                <i class="fas fa-clipboard-list me-2 text-primary"></i>
                                <h6 class="mb-0 fw-bold">RESEARCH TITLE JUSTIFICATION FORM</h6>
                            </div>
                            
                            <div class="alert alert-info mb-3">
                                <i class="fas fa-info-circle me-1"></i>
                                Please provide research information for each of the <?php echo count($research_info); ?> titles above.
                            </div>
                            
                            <div class="accordion" id="researchAccordion-<?php echo $group['group_id']; ?>">
                                <?php foreach ($research_info as $index => $info): ?>
                                    <div class="accordion-item mb-2">
                                        <h2 class="accordion-header" id="heading-<?php echo $group['group_id']; ?>-<?php echo $info['title_order']; ?>">
                                            <button class="accordion-button collapsed" type="button" 
                                                    data-bs-toggle="collapse" 
                                                    data-bs-target="#collapse-<?php echo $group['group_id']; ?>-<?php echo $info['title_order']; ?>" 
                                                    aria-expanded="false" 
                                                    aria-controls="collapse-<?php echo $group['group_id']; ?>-<?php echo $info['title_order']; ?>"
                                                    style="background: linear-gradient(135deg, #4285f4 0%, #1976d2 100%); color: white; border: none; border-radius: 8px; font-weight: 600;">
                                                <i class="fas fa-lock me-2"></i>
                                                Research Information for Title <?php echo $info['title_order']; ?>
                                                <i class="fas fa-chevron-down ms-auto"></i>
                                            </button>
                                        </h2>
                                        <div id="collapse-<?php echo $group['group_id']; ?>-<?php echo $info['title_order']; ?>" 
                                             class="accordion-collapse collapse" 
                                             aria-labelledby="heading-<?php echo $group['group_id']; ?>-<?php echo $info['title_order']; ?>" 
                                             data-bs-parent="#researchAccordion-<?php echo $group['group_id']; ?>">
                                            <div class="accordion-body" style="background: #f8fafc; border-radius: 0 0 8px 8px;">
                                                <div class="research-info-content">
                                                    <?php if ($info['research_title']): ?>
                                                        <div class="info-field mb-3">
                                                            <label class="form-label fw-bold text-primary">
                                                                <span class="field-number">1</span> Research Title
                                                            </label>
                                                            <div class="info-content">
                                                                <?php echo nl2br(htmlspecialchars($info['research_title'])); ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($info['author_statements']): ?>
                                                        <div class="info-field mb-3">
                                                            <label class="form-label fw-bold text-primary">
                                                                <span class="field-number">2</span> Specify the authors and their statements to support your problem which are your compelling reasons for the study
                                                            </label>
                                                            <div class="info-content">
                                                                <?php echo nl2br(htmlspecialchars($info['author_statements'])); ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($info['bibliographic_entries']): ?>
                                                        <div class="info-field mb-3">
                                                            <label class="form-label fw-bold text-primary">
                                                                <span class="field-number">3</span> List bibliographic entries of scientific articles that support your title
                                                            </label>
                                                            <div class="info-content">
                                                                <?php echo nl2br(htmlspecialchars($info['bibliographic_entries'])); ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($info['subject_topics']): ?>
                                                        <div class="info-field mb-3">
                                                            <label class="form-label fw-bold text-primary">
                                                                <span class="field-number">4</span> Mention subjects/topics in your major field which your proposed title belongs
                                                            </label>
                                                            <div class="info-content">
                                                                <?php echo nl2br(htmlspecialchars($info['subject_topics'])); ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="research-justification-section mt-4">
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <strong>No Research Justification Found</strong><br>
                                This group has not submitted research title justification information yet.
                            </div>
                        </div>
                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Rejection Modal -->
    <div class="modal fade" id="rejectionModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header" style="background: var(--light-blue); border-bottom: 2px solid var(--accent-yellow);">
                    <h5 class="modal-title">
                        <i class="fas fa-times-circle me-2 text-danger"></i>
                        Reject Title Submission
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="rejectionReason" class="form-label">Rejection Reason (Optional)</label>
                        <textarea class="form-control" id="rejectionReason" rows="3" placeholder="Provide a reason for rejection..."></textarea>
                    </div>
                </div>
                <div class="modal-footer" style="background: var(--light-yellow);">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-reject" id="confirmReject">
                        <i class="fas fa-times me-1"></i>
                        Reject Title
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Custom Title Modal -->
    <div class="modal fade" id="customTitleModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header" style="background: var(--light-blue); border-bottom: 2px solid var(--accent-yellow);">
                    <h5 class="modal-title" id="customTitleModalTitle">
                        <i class="fas fa-edit me-2 text-warning"></i>
                        Set Custom Final Title
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="customTitleInput" class="form-label">Custom Final Title</label>
                        <textarea class="form-control" id="customTitleInput" rows="3" placeholder="Enter the custom final title for this research group..." required></textarea>
                        <div class="form-text" id="customTitleHelpText">This will override any existing titles and set a new final title for the group.</div>
                    </div>
                </div>
                <div class="modal-footer" style="background: var(--light-yellow);">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning" id="confirmCustomTitle">
                        <i class="fas fa-crown me-1"></i>
                        <span id="customTitleButtonText">Set as Final Title</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Success/Error Messages -->
    <div id="messageContainer" class="position-fixed top-0 end-0 p-3" style="z-index: 1050;"></div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentSubmissionId = null;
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

        function approveTitle(submissionId) {
            if (confirm('Are you sure you want to approve this title?')) {
                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=approve_title&submission_id=${submissionId}`
                })
                .then(response => response.json())
                .then(data => {
                    showMessage(data.message, data.success ? 'success' : 'danger');
                    if (data.success) {
                        setTimeout(() => location.reload(), 1500);
                    }
                })
                .catch(error => {
                    showMessage('An error occurred while processing the request.', 'danger');
                });
            }
        }

        function rejectTitle(submissionId) {
            currentSubmissionId = submissionId;
            document.getElementById('rejectionReason').value = '';
            new bootstrap.Modal(document.getElementById('rejectionModal')).show();
        }

        document.getElementById('confirmReject').addEventListener('click', function() {
            const reason = document.getElementById('rejectionReason').value.trim();
            
            fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=reject_title&submission_id=${currentSubmissionId}&rejection_reason=${encodeURIComponent(reason)}`
            })
            .then(response => response.json())
            .then(data => {
                showMessage(data.message, data.success ? 'success' : 'danger');
                if (data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('rejectionModal')).hide();
                    setTimeout(() => location.reload(), 1500);
                }
            })
            .catch(error => {
                showMessage('An error occurred while processing the request.', 'danger');
            });
        });

        function approveAllGroup(groupId) {
            if (confirm('Are you sure you want to approve all pending titles for this group?')) {
                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=approve_all_group&group_id=${groupId}`
                })
                .then(response => response.json())
                .then(data => {
                    showMessage(data.message, data.success ? 'success' : 'danger');
                    if (data.success) {
                        setTimeout(() => location.reload(), 1500);
                    }
                })
                .catch(error => {
                    showMessage('An error occurred while processing the request.', 'danger');
                });
            }
        }

        function showMessage(message, type) {
            const messageContainer = document.getElementById('messageContainer');
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
            alertDiv.innerHTML = `
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            messageContainer.appendChild(alertDiv);
            
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 5000);
        }

        function setFinalTitle(groupId, submissionId) {
            if (confirm('Are you sure you want to set this as the final title for the group? This action cannot be undone.')) {
                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=set_final_title&group_id=${groupId}&submission_id=${submissionId}`
                })
                .then(response => response.json())
                .then(data => {
                    showMessage(data.message, data.success ? 'success' : 'danger');
                    if (data.success) {
                        setTimeout(() => location.reload(), 1500);
                    }
                })
                .catch(error => {
                    showMessage('An error occurred while setting the final title.', 'danger');
                });
            }
        }
        
        let currentGroupId = null;
        let isEditingMode = false;

        function showCustomTitleModal(groupId, existingTitle = '') {
            currentGroupId = groupId;
            isEditingMode = existingTitle !== '';
            
            // Set the input value
            document.getElementById('customTitleInput').value = existingTitle;
            
            // Update modal title and button text based on mode
            const modalTitle = document.getElementById('customTitleModalTitle');
            const buttonText = document.getElementById('customTitleButtonText');
            const helpText = document.getElementById('customTitleHelpText');
            
            if (isEditingMode) {
                modalTitle.innerHTML = '<i class="fas fa-edit me-2 text-warning"></i>Edit Custom Final Title';
                buttonText.textContent = 'Update Final Title';
                helpText.textContent = 'Update the existing custom final title for this research group.';
            } else {
                modalTitle.innerHTML = '<i class="fas fa-edit me-2 text-warning"></i>Set Custom Final Title';
                buttonText.textContent = 'Set as Final Title';
                helpText.textContent = 'This will override any existing titles and set a new final title for the group.';
            }
            
            new bootstrap.Modal(document.getElementById('customTitleModal')).show();
        }

        document.getElementById('confirmCustomTitle').addEventListener('click', function() {
            const customTitle = document.getElementById('customTitleInput').value.trim();
            
            if (!customTitle) {
                showMessage('Please enter a custom title.', 'warning');
                return;
            }
            
            const actionText = isEditingMode ? 'update' : 'set';
            const confirmText = `Are you sure you want to ${actionText} this custom title as the final title?${isEditingMode ? '' : ' This will override any existing final title.'}`;
            
            if (confirm(confirmText)) {
                fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=set_custom_final_title&group_id=${currentGroupId}&custom_title=${encodeURIComponent(customTitle)}`
                })
                .then(response => response.json())
                .then(data => {
                    showMessage(data.message, data.success ? 'success' : 'danger');
                    if (data.success) {
                        bootstrap.Modal.getInstance(document.getElementById('customTitleModal')).hide();
                        setTimeout(() => location.reload(), 1500);
                    }
                })
                .catch(error => {
                    showMessage('An error occurred while setting the custom title.', 'danger');
                });
            }
        });
    </script>
</body>
</html>