<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get group ID from URL
$group_id = isset($_GET['id']) ? $_GET['id'] : null;

if (!$group_id) {
    header("Location: assigned_groups.php");
    exit;
}

// Add attendance check before allowing access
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
    header("Location: assigned_groups.php?error=Access+denied.+You+must+be+marked+as+Present+to+view+group+details.");
    exit;
}

// Function to get student submitted titles for a group
function getStudentSubmittedTitles($conn, $group_id) {
    $stmt = $conn->prepare("
        SELECT sts.*, 
               COUNT(CASE WHEN stv.vote_type = 'upvote' THEN 1 END) as upvotes,
               COUNT(CASE WHEN stv.vote_type = 'downvote' THEN 1 END) as downvotes,
               GROUP_CONCAT(CASE WHEN stv.vote_type = 'upvote' THEN u.full_name END) as upvoters,
               GROUP_CONCAT(CASE WHEN stv.vote_type = 'downvote' THEN u.full_name END) as downvoters,
               u2.full_name as submitted_by_name
        FROM student_title_submissions sts
        LEFT JOIN student_title_votes stv ON sts.id = stv.submission_id
        LEFT JOIN users u ON stv.panelist_id = u.id
        LEFT JOIN users u2 ON sts.submitted_by = u2.id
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

// Function to get student research information
function getStudentResearchInfo($conn, $group_id) {
    $stmt = $conn->prepare("SELECT * FROM student_research_info WHERE group_id = ? ORDER BY title_order ASC LIMIT 5");
    $stmt->execute([$group_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get group details
$stmt = $conn->prepare("
    SELECT rg.*, rg.stage as group_stage, ds.defense_type, ds.defense_date, ds.defense_time, ds.venue,
           d.name as department_name,
           u.full_name as advisor_name
    FROM research_groups rg
    INNER JOIN defense_schedules ds ON rg.id = ds.group_id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    LEFT JOIN departments d ON rg.department_id = d.id
    LEFT JOIN users u ON rg.advisor_id = u.id
    WHERE rg.id = ? AND pa.panelist_id = ?
");
$stmt->execute([$group_id, $_SESSION['user_id']]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group) {
    header("Location: assigned_groups.php?error=Group+not+found");
    exit;
}

// Get group members
$stmt = $conn->prepare("
    SELECT u.id, u.full_name, u.email, u.profile_picture, gm.role as member_role
    FROM users u
    INNER JOIN group_members gm ON u.id = gm.user_id
    WHERE gm.group_id = ?
    ORDER BY gm.role DESC, u.full_name ASC
");
$stmt->execute([$group_id]);
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get documents
$stmt = $conn->prepare("
    SELECT id, title, document_type, submission_date, status, file_path
    FROM documents
    WHERE group_id = ?
    ORDER BY submission_date DESC
");
$stmt->execute([$group_id]);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get research information entries
$research_info = getStudentResearchInfo($conn, $group_id);
$student_titles = getStudentSubmittedTitles($conn, $group_id);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Group Details - <?php echo htmlspecialchars($group['group_name']); ?></title>
    <link rel="icon" href="../assets/images/mmaci_logo.png" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --accent-blue: #60a5fa;
            --light-blue: #dbeafe;
            --accent-yellow: #fbbf24;
            --dark-yellow: #f59e0b;
            --light-yellow:rgb(255, 255, 255);
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-secondary: #64748b;
            --text-light: #ffffff;
            --bg-primary: #f8fafc;
            --bg-secondary: #edf2f7;
            --bg-card: #ffffff;
            --border-color: #e2e8f0;
            --border-light: #f1f5f9;
            --shadow-sm: 0 2px 8px rgba(30, 64, 175, 0.08);
            --shadow-md: 0 8px 25px rgba(30, 64, 175, 0.12);
            --shadow-lg: 0 15px 35px rgba(30, 64, 175, 0.15);
            --shadow-xl: 0 25px 50px rgba(30, 64, 175, 0.2);
            --gradient-primary: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);
            --gradient-secondary: linear-gradient(135deg, #3b82f6 0%, #60a5fa 100%);
            --gradient-yellow: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            --gradient-light: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            --gradient-card: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            --gradient-blue-light: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
        }

        .container-fluid {
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Enhanced Header Section */
        .page-header {
            background: var(--gradient-primary);
            padding: 3rem 2.5rem;
            border-radius: 24px;
            margin-bottom: 3rem;
            box-shadow: var(--shadow-xl);
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 400px;
            height: 400px;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.2) 0%, transparent 70%);
            border-radius: 50%;
        }

        .page-header::after {
            content: '';
            position: absolute;
            bottom: -30%;
            left: -20%;
            width: 300px;
            height: 300px;
            background: radial-gradient(circle, rgba(251, 191, 36, 0.3) 0%, transparent 70%);
            border-radius: 50%;
        }

        .page-header h1 {
            color: var(--text-light);
            font-size: 2.8rem;
            font-weight: 800;
            margin: 0;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            position: relative;
            z-index: 1;
        }

        .page-header .subtitle {
            color: var(--accent-yellow);
            font-size: 1.3rem;
            font-weight: 500;
            margin-top: 0.5rem;
            position: relative;
            z-index: 1;
        }

        .back-btn {
            background: rgba(255, 255, 255, 0.2);
            color: var(--text-light);
            border: 1px solid rgba(255, 255, 255, 0.3);
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
            position: relative;
            z-index: 1;
        }

        .back-btn:hover {
            background: var(--gradient-yellow);
            color: var(--text-dark);
            border-color: var(--accent-yellow);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(251, 191, 36, 0.3);
        }

        /* Enhanced Card Styles */
        .info-card {
            background: var(--gradient-card);
            border-radius: 20px;
            padding: 2.5rem;
            border: 1px solid var(--border-light);
            box-shadow: var(--shadow-md);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            margin-bottom: 2.5rem;
        }

        .info-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--gradient-yellow);
        }

        .info-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-xl);
        }

        .info-card h3 {
            color: var(--primary-blue);
            font-size: 1.6rem;
            font-weight: 700;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .info-card h3 i {
            color: var(--accent-yellow);
            font-size: 1.3rem;
        }

        /* Enhanced Member Cards */
        .member-card {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 15px;
            padding: 1.8rem;
            transition: all 0.3s ease;
            position: relative;
            height: 100%;
        }

        .member-card:hover {
            border-color: var(--accent-yellow);
            box-shadow: 0 8px 25px rgba(251, 191, 36, 0.2);
            transform: translateY(-4px);
        }

        .member-role {
            background: var(--gradient-blue-light);
            color: var(--primary-blue);
            padding: 0.4rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Member Avatar Styles */
        .member-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--gradient-blue-light);
            border: 3px solid var(--accent-yellow);
            box-shadow: 0 4px 15px rgba(251, 191, 36, 0.3);
        }

        .profile-icon {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }

        .default-avatar {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--gradient-primary);
            color: var(--text-light);
            font-size: 1.5rem;
        }

        /* Enhanced Student Titles Section */
        .student-titles-section {
            background: var(--gradient-card);
            border-radius: 20px;
            padding: 2.5rem;
            border: 1px solid var(--border-light);
            box-shadow: var(--shadow-md);
            margin-bottom: 2.5rem;
            position: relative;
            overflow: hidden;
        }

        .student-titles-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--gradient-primary);
        }

        .student-titles-section h3 {
            color: var(--primary-blue);
            font-size: 1.6rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .student-titles-section h3 i {
            color: var(--accent-yellow);
            font-size: 1.3rem;
        }

        .title-item {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 1.5rem;
            transition: all 0.3s ease;
            position: relative;
        }

        .title-item:hover {
            border-color: var(--accent-yellow);
            box-shadow: 0 8px 25px rgba(251, 191, 36, 0.2);
            transform: translateY(-3px);
        }

        .title-number {
            background: var(--gradient-primary);
            color: var(--text-light);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.1rem;
            box-shadow: 0 4px 15px rgba(30, 64, 175, 0.3);
        }

        .title-text {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--text-dark);
            line-height: 1.5;
        }

        .vote-info {
            font-size: 0.9rem;
            color: var(--text-secondary);
            margin-top: 1rem;
        }

        /* Enhanced Research Information Section */
        .research-info-section {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            margin-bottom: 1rem;
        }

        .research-info-section h3 {
            color: var(--primary-blue);
            font-size: 1.4rem;
            font-weight: 700;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .research-info-section h3 i {
            color: var(--accent-yellow);
            font-size: 1.3rem;
        }

        .research-dropdown-container {
            margin-bottom: 1rem;
        }

        .form-select {
            border: 2px solid var(--border-color);
            border-radius: 12px;
            padding: 0.8rem 1rem;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-select:focus {
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 0.2rem rgba(59, 130, 246, 0.25);
        }

        .research-info-section .text-muted {
            margin-bottom: 1rem !important;
        }
        
        .research-info-display {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 8px;
            padding: 1rem;
            margin-top: 1rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }

        .research-field {
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e9ecef;
        }

        .research-field:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }

        .research-field h6 {
            color: #495057;
            font-weight: 600;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1rem;
        }

        .research-field-number {
            background: var(--gradient-yellow);
            color: var(--text-dark);
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1rem;
            box-shadow: 0 4px 15px rgba(251, 191, 36, 0.3);
        }

        .research-content {
            background: var(--light-gray);
            padding: 1rem;
            border-radius: 12px;
            border-left: 4px solid var(--accent-yellow);
            font-size: 0.95rem;
            line-height: 1.5;
        }

        /* Enhanced Action Buttons */
        .btn-primary-custom {
            background: var(--gradient-primary);
            border: none;
            color: var(--text-light);
            padding: 0.8rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.95rem;
        }

        .btn-primary-custom:hover {
            background: var(--gradient-secondary);
            color: var(--text-light);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(30, 64, 175, 0.3);
        }

        .btn-yellow-custom {
            background: var(--gradient-yellow);
            border: none;
            color: var(--text-dark);
            padding: 0.8rem 1.5rem;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.95rem;
        }

        .btn-yellow-custom:hover {
            background: var(--dark-yellow);
            color: var(--text-dark);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(245, 158, 11, 0.3);
        }

        /* Status Badges */
        .status-badge {
            padding: 0.5rem 1rem;
            border-radius: 25px;
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-proposal {
            background: var(--light-yellow);
            color: var(--dark-yellow);
            border: 1px solid var(--accent-yellow);
        }

        .status-defense {
            background: var(--light-blue);
            color: var(--primary-blue);
            border: 1px solid var(--secondary-blue);
        }

        .status-completed {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #10b981;
        }

        /* Alert Styles */
        .alert {
            border-radius: 12px;
            padding: 1.2rem;
            border: none;
            font-weight: 500;
        }

        .alert-info {
            background: var(--light-blue);
            color: var(--primary-blue);
            border-left: 4px solid var(--secondary-blue);
        }

        /* Enhanced styles for TITLE_HEARING stage */
        .title-hearing-enhanced {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--accent-yellow);
        }

        .section-header h3 {
            margin: 0;
            color: var(--primary-blue);
        }

        .voting-status-badge {
            margin-left: auto;
        }

        .titles-grid {
            display: grid;
            gap: 1.5rem;
        }

        .title-item.enhanced {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            border: 2px solid transparent;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .title-item.enhanced:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            border-color: var(--accent-yellow);
        }

        .title-item.enhanced::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow));
        }

        .title-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .title-number {
            background: var(--primary-blue);
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.1rem;
        }

        .title-content h5.title-text {
            color: var(--primary-blue);
            font-weight: 600;
            line-height: 1.4;
            margin-bottom: 1rem;
        }

        .title-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .vote-info {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .vote-stat {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 500;
        }

        .vote-stat.upvotes {
            background: #d1fae5;
            color: #065f46;
        }

        .vote-stat.downvotes {
            background: #fee2e2;
            color: #991b1b;
        }

        .voters-tooltip {
            cursor: help;
        }

        .submitted-by {
            color: #6b7280;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        

        .vote-btn {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            border: 2px solid;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 1.1rem;
        }

        .vote-btn.upvote {
            border-color: #10b981;
            color: #10b981;
        }

        .vote-btn.upvote:hover {
            background: #10b981;
            color: white;
            transform: scale(1.1);
        }

        .vote-btn.downvote {
            border-color: #ef4444;
            color: #ef4444;
        }

        .vote-btn.downvote:hover {
            background: #ef4444;
            color: white;
            transform: scale(1.1);
        }

        .vote-disabled {
            opacity: 0.5;
            font-size: 1.2rem;
        }

        .title-hearing-sidebar {
            background: white;
            border-radius: 12px;
            padding: 1rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            height: fit-content;
            position: sticky;
            top: 1rem;
        }

        .research-info-display.compact {
            max-height: 350px;
            overflow-y: auto;
            padding: 0.75rem;
        }

        .research-info-display.compact .research-field {
            margin-bottom: 0.75rem;
            padding: 0.75rem;
            background: #f8f9fa;
            border-radius: 8px;
        }

        .research-info-display.compact .research-field h6 {
            font-size: 0.85rem;
            margin-bottom: 0.5rem;
        }

        .research-info-display.compact .research-content {
            font-size: 0.8rem;
            line-height: 1.3;
            padding: 0.75rem;
        }

        /* Responsive adjustments for TITLE_HEARING */
        @media (max-width: 992px) {
            .title-hearing-enhanced {
                padding: 1.5rem;
            }
            
            .titles-grid {
                gap: 1rem;
            }
            
            .title-item.enhanced {
                padding: 1rem;
            }
            
            .title-meta {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }
            
            .vote-info {
                flex-wrap: wrap;
            }
        }

        @media (max-width: 768px) {
            .section-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
            
            .title-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
            
            .vote-buttons {
                align-self: flex-end;
            }
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container-fluid {
                padding: 1rem;
            }
            
            .page-header {
                padding: 2rem 1.5rem;
                margin-bottom: 2rem;
            }
            
            .page-header h1 {
                font-size: 2rem;
            }
            
            .info-card {
                padding: 1.5rem;
                margin-bottom: 1.5rem;
            }
            
            .student-titles-section,
            .research-info-section {
                padding: 1.5rem;
                margin-bottom: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center flex-wrap">
                <div>
                    <h1><?php echo htmlspecialchars($group['group_name']); ?></h1>
                    <p class="subtitle"><?php echo htmlspecialchars($group['research_title']); ?></p>
                </div>
                <a href="dashboard.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
        </div>

        <div class="row">
            <!-- Main Content -->
            <?php 
            // Use the actual stage from research_groups table, fallback to defense_type if needed
            $rawStage = $group['group_stage'] ?? $group['stage'] ?? $group['defense_type'];
            
            // Map the stage values to display correctly
            $stageMapping = [
                'methodology' => 'PROPOSAL',
                'proposal' => 'TITLE_HEARING',
                'implementation' => 'FINAL_DEFENSE'
            ];
            
            $actualStage = $stageMapping[strtolower($rawStage)] ?? strtoupper($rawStage);
            
            // Determine if we're in TITLE_HEARING stage to adjust layout
            $isTitleHearing = (strtoupper($actualStage) === 'TITLE_HEARING');
            $isProposal = (strtoupper($actualStage) === 'PROPOSAL');

            // Use full width for all stages since we're removing the sidebar
            $mainColClass = 'col-12';
            ?>
            <div class="<?php echo $mainColClass; ?>">
                <!-- Group Information -->
                <div class="info-card">
                    <h3><i class="fas fa-info-circle"></i>Group Information</h3>
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>Department:</strong> <?php echo htmlspecialchars($group['department_name'] ?? 'Not specified'); ?></p>
                            <p><strong>Advisor:</strong> <?php echo htmlspecialchars($group['advisor_name'] ?? 'Not assigned'); ?></p>
                            <p><strong>Stage:</strong> 
                                <span class="status-badge status-<?php echo strtolower($actualStage); ?>">
                                    <?php echo htmlspecialchars($actualStage); ?>
                                </span>
                            </p>
                        </div>
                        <div class="col-md-6">
                            <?php if ($group['defense_date']): ?>
                                <p><strong>Defense Date:</strong> <?php echo date('F j, Y', strtotime($group['defense_date'])); ?></p>
                                <p><strong>Defense Time:</strong> <?php echo date('g:i A', strtotime($group['defense_time'])); ?></p>
                                <p><strong>Venue:</strong> <?php echo htmlspecialchars($group['venue'] ?? 'TBA'); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Group Members -->
                <div class="info-card">
                    <h3><i class="fas fa-users"></i>Group Members</h3>
                    <div class="row">
                        <?php foreach ($members as $member): ?>
                            <div class="col-md-6 mb-3">
                                <div class="member-card">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="d-flex align-items-center">
                                            <div class="member-avatar me-3">
                                                <?php if (!empty($member['profile_picture']) && file_exists('../uploads/profile_pictures/' . $member['profile_picture'])): ?>
                                                    <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($member['profile_picture']); ?>" 
                                                         alt="<?php echo htmlspecialchars($member['full_name']); ?>" 
                                                         class="profile-icon">
                                                <?php else: ?>
                                                    <div class="default-avatar">
                                                        <i class="fas fa-user"></i>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div>
                                                <h5 class="mb-1"><?php echo htmlspecialchars($member['full_name']); ?></h5>
                                                <p class="text-muted mb-2"><?php echo htmlspecialchars($member['email']); ?></p>
                                            </div>
                                        </div>
                                        <span class="member-role"><?php echo htmlspecialchars($member['member_role']); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Approved Google Drive Documents -->
                <?php 
                $approvedDocuments = getApprovedGoogleDriveDocuments($conn, $group_id);
                if (!empty($approvedDocuments)): 
                ?>
                <div class="premium-documents-container">
                    <div class="premium-header">
                        <div class="header-content">
                            <div class="header-icon">
                                <i class="fab fa-google-drive"></i>
                            </div>
                            <div class="header-text">
                                <h3>Approved Google Drive Documents</h3>
                                <p class="header-subtitle">
                                    <i class="fas fa-shield-check me-2"></i>
                                    Documents that have been approved by the admin for this research group.
                                </p>
                            </div>
                        </div>
                        <div class="documents-count">
                            <span class="count-badge"><?php echo count($approvedDocuments); ?></span>
                            <span class="count-label">Documents</span>
                        </div>
                    </div>
                    
                    <div class="documents-grid">
                        <?php foreach ($approvedDocuments as $index => $doc): ?>
                        <div class="premium-document-card" data-aos="fade-up" data-aos-delay="<?php echo $index * 100; ?>">
                            <div class="document-card-header">
                                <div class="document-icon">
                                    <i class="fab fa-google-drive"></i>
                                </div>
                                <div class="document-status">
                                    <div class="status-indicator approved">
                                        <i class="fas fa-check-circle"></i>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="document-content">
                                <h5 class="document-title">
                                    <?php echo htmlspecialchars($doc['title'] ?? 'Untitled Document'); ?>
                                </h5>
                                
                                <div class="document-meta">
                                    <div class="meta-item">
                                        <span class="meta-label">Type:</span>
                                        <span class="document-type-badge">
                                            <?php echo htmlspecialchars($doc['document_type'] ?? 'Document'); ?>
                                        </span>
                                    </div>
                                    
                                    <div class="meta-item">
                                        <span class="meta-label">Submitted:</span>
                                        <span class="submission-date">
                                            <i class="fas fa-calendar-alt me-1"></i>
                                            <?php echo $doc['submission_date'] ? date('M j, Y g:i A', strtotime($doc['submission_date'])) : 'Unknown date'; ?>
                                        </span>
                                    </div>
                                </div>
                                
                                <div class="approval-status">
                                    <div class="status-text">
                                        <i class="fas fa-user-shield me-2"></i>
                                        Approved by Admin
                                    </div>
                                    <div class="approval-timestamp">
                                        <?php echo isset($doc['approval_date']) && $doc['approval_date'] ? date('M j, Y g:i A', strtotime($doc['approval_date'])) : ' '; ?>
                                    </div>
                                </div>
                            </div>
                            
                            
                            <div class="document-actions">
                                <a href="<?php echo htmlspecialchars($doc['drive_link'] ?? ''); ?>" 
                                   target="_blank" 
                                   class="premium-btn primary">
                                    <i class="fab fa-google-drive me-2"></i>
                                    <span>Open in Drive</span>
                                    <i class="fas fa-external-link-alt ms-2"></i>
                                </a>
                            </div>
                            
                            <div class="card-glow"></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <style>
                /* Premium Documents Container Styles */
                .premium-documents-container {
                    background: linear-gradient(135deg, rgba(255, 255, 255, 0.95) 0%, rgba(248, 250, 252, 0.98) 100%);
                    border-radius: 24px;
                    padding: 2.5rem;
                    margin-bottom: 2.5rem;
                    border: 1px solid rgba(30, 64, 175, 0.1);
                    box-shadow: 
                        0 20px 40px rgba(30, 64, 175, 0.08),
                        0 8px 16px rgba(0, 0, 0, 0.04),
                        inset 0 1px 0 rgba(255, 255, 255, 0.9);
                    position: relative;
                    overflow: hidden;
                }
                
                .premium-documents-container::before {
                    content: '';
                    position: absolute;
                    top: 0;
                    left: 0;
                    right: 0;
                    height: 4px;
                    background: linear-gradient(90deg, var(--primary-blue) 0%, var(--accent-yellow) 50%, var(--primary-blue) 100%);
                    background-size: 200% 100%;
                    animation: shimmer 3s ease-in-out infinite;
                }
                
                @keyframes shimmer {
                    0%, 100% { background-position: 200% 0; }
                    50% { background-position: -200% 0; }
                }
                
                .premium-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: flex-start;
                    margin-bottom: 2rem;
                    padding-bottom: 1.5rem;
                    border-bottom: 2px solid rgba(30, 64, 175, 0.1);
                    position: relative;
                }
                
                .header-content {
                    display: flex;
                    align-items: flex-start;
                    gap: 1.5rem;
                    flex: 1;
                }
                
                .header-icon {
                    width: 64px;
                    height: 64px;
                    background: linear-gradient(135deg, #4285f4 0%, #34a853 100%);
                    border-radius: 20px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    color: white;
                    font-size: 1.8rem;
                    box-shadow: 
                        0 8px 20px rgba(66, 133, 244, 0.3),
                        0 4px 8px rgba(0, 0, 0, 0.1);
                    position: relative;
                    overflow: hidden;
                }
                
                .header-icon::before {
                    content: '';
                    position: absolute;
                    top: -50%;
                    left: -50%;
                    width: 200%;
                    height: 200%;
                    background: linear-gradient(45deg, transparent 30%, rgba(255, 255, 255, 0.2) 50%, transparent 70%);
                    transform: rotate(45deg);
                    animation: shine 2s ease-in-out infinite;
                }
                
                @keyframes shine {
                    0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
                    50% { transform: translateX(100%) translateY(100%) rotate(45deg); }
                    100% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
                }
                
                .header-text h3 {
                    color: var(--primary-blue);
                    font-size: 1.75rem;
                    font-weight: 700;
                    margin: 0 0 0.5rem 0;
                    background: linear-gradient(135deg, var(--primary-blue) 0%, #3b82f6 100%);
                    -webkit-background-clip: text;
                    -webkit-text-fill-color: transparent;
                    background-clip: text;
                }
                
                .header-subtitle {
                    color: #64748b;
                    font-size: 1rem;
                    margin: 0;
                    display: flex;
                    align-items: center;
                    font-weight: 500;
                }
                
                .documents-count {
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    gap: 0.5rem;
                }
                
                .count-badge {
                    width: 48px;
                    height: 48px;
                    background: linear-gradient(135deg, var(--accent-yellow) 0%, #f59e0b 100%);
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    color: #92400e;
                    font-weight: 700;
                    font-size: 1.2rem;
                    box-shadow: 0 4px 12px rgba(251, 191, 36, 0.4);
                }
                
                .count-label {
                    font-size: 0.875rem;
                    color: #64748b;
                    font-weight: 600;
                    text-transform: uppercase;
                    letter-spacing: 0.5px;
                }
                
                .documents-grid {
                    display: grid;
                    grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
                    gap: 1.5rem;
                }
                
                .premium-document-card {
                    background: linear-gradient(135deg, rgba(255, 255, 255, 0.95) 0%, rgba(248, 250, 252, 0.9) 100%);
                    border-radius: 20px;
                    padding: 2rem;
                    border: 1px solid rgba(30, 64, 175, 0.08);
                    box-shadow: 
                        0 12px 24px rgba(30, 64, 175, 0.06),
                        0 4px 8px rgba(0, 0, 0, 0.03);
                    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
                    position: relative;
                    overflow: hidden;
                }
                
                .premium-document-card::before {
                    content: '';
                    position: absolute;
                    top: 0;
                    left: 0;
                    right: 0;
                    height: 3px;
                    background: linear-gradient(90deg, #4285f4 0%, #34a853 50%, #fbbc04 100%);
                    transform: scaleX(0);
                    transform-origin: left;
                    transition: transform 0.4s ease;
                }
                
                .premium-document-card:hover {
                    transform: translateY(-8px);
                    box-shadow: 
                        0 20px 40px rgba(30, 64, 175, 0.12),
                        0 8px 16px rgba(0, 0, 0, 0.06);
                    border-color: rgba(66, 133, 244, 0.2);
                }
                
                .premium-document-card:hover::before {
                    transform: scaleX(1);
                }
                
                .document-card-header {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    margin-bottom: 1.5rem;
                }
                
                .document-icon {
                    width: 48px;
                    height: 48px;
                    background: linear-gradient(135deg, #4285f4 0%, #34a853 100%);
                    border-radius: 12px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    color: white;
                    font-size: 1.2rem;
                    box-shadow: 0 4px 12px rgba(66, 133, 244, 0.3);
                }
                
                .status-indicator {
                    width: 32px;
                    height: 32px;
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 0.875rem;
                }
                
                .status-indicator.approved {
                    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
                    color: white;
                    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
                }
                
                .document-title {
                    color: var(--primary-blue);
                    font-size: 1.25rem;
                    font-weight: 700;
                    margin-bottom: 1rem;
                    line-height: 1.4;
                }
                
                .document-meta {
                    margin-bottom: 1.5rem;
                }
                
                .meta-item {
                    display: flex;
                    align-items: center;
                    gap: 0.75rem;
                    margin-bottom: 0.75rem;
                }
                
                .meta-label {
                    font-weight: 600;
                    color: #64748b;
                    min-width: 80px;
                }
                
                .document-type-badge {
                    background: linear-gradient(135deg, var(--accent-yellow) 0%, #f59e0b 100%);
                    color: #92400e;
                    padding: 0.375rem 0.875rem;
                    border-radius: 20px;
                    font-size: 0.875rem;
                    font-weight: 600;
                    text-transform: uppercase;
                    letter-spacing: 0.5px;
                }
                
                .submission-date {
                    color: #64748b;
                    font-weight: 500;
                    display: flex;
                    align-items: center;
                }
                
                .approval-status {
                    background: linear-gradient(135deg, rgba(16, 185, 129, 0.1) 0%, rgba(5, 150, 105, 0.05) 100%);
                    border: 1px solid rgba(16, 185, 129, 0.2);
                    border-radius: 12px;
                    padding: 1rem;
                    margin-bottom: 1.5rem;
                }
                
                .status-text {
                    color: #059669;
                    font-weight: 600;
                    display: flex;
                    align-items: center;
                    margin-bottom: 0.25rem;
                }
                
                .approval-timestamp {
                    color: #64748b;
                    font-size: 0.875rem;
                }
                
                .document-actions {
                    display: flex;
                    justify-content: center;
                }
                
                .premium-btn {
                    background: linear-gradient(135deg, #4285f4 0%, #1e40af 100%);
                    color: white;
                    border: none;
                    padding: 0.875rem 2rem;
                    border-radius: 12px;
                    font-weight: 600;
                    text-decoration: none;
                    display: inline-flex;
                    align-items: center;
                    gap: 0.5rem;
                    transition: all 0.3s ease;
                    box-shadow: 0 4px 12px rgba(66, 133, 244, 0.3);
                    position: relative;
                    overflow: hidden;
                }
                
                .premium-btn::before {
                    content: '';
                    position: absolute;
                    top: 0;
                    left: -100%;
                    width: 100%;
                    height: 100%;
                    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
                    transition: left 0.5s ease;
                }
                
                .premium-btn:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 8px 20px rgba(66, 133, 244, 0.4);
                    color: white;
                }
                
                .premium-btn:hover::before {
                    left: 100%;
                }
                
                .card-glow {
                    position: absolute;
                    top: -50%;
                    left: -50%;
                    width: 200%;
                    height: 200%;
                    background: radial-gradient(circle, rgba(66, 133, 244, 0.1) 0%, transparent 70%);
                    opacity: 0;
                    transition: opacity 0.3s ease;
                    pointer-events: none;
                }
                
                .premium-document-card:hover .card-glow {
                    opacity: 1;
                }
                
                /* Responsive Design */
                @media (max-width: 768px) {
                    .premium-documents-container {
                        padding: 1.5rem;
                    }
                    
                    .premium-header {
                        flex-direction: column;
                        gap: 1rem;
                        text-align: center;
                    }
                    
                    .documents-grid {
                        grid-template-columns: 1fr;
                    }
                    
                    .premium-document-card {
                        padding: 1.5rem;
                    }
                }
                </style>
                <?php endif; ?>

                <?php if ($isTitleHearing): ?>
                <!-- Enhanced layout for TITLE_HEARING stage -->
                <div class="row">
                    <!-- Student Submitted Titles Section -->
                    <?php if (!empty($student_titles)): ?>
                    <?php 
                    // Define $hasVotedInGroup before using it
                    $hasVotedInGroup = hasVotedOnAnyTitleInGroup($conn, $group_id, $_SESSION['user_id']);
                    ?>
                    <div class="col-lg-8">
                        <div class="student-titles-section title-hearing-enhanced">
                            <div class="section-header">
                                <h3><i class="fas fa-graduation-cap"></i>Student 5 Submitted Titles</h3>
                                <div class="voting-status-badge">
                                    <?php if ($hasVotedInGroup): ?>
                                        <span class="badge bg-success"><i class="fas fa-check-circle"></i> Voted</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning"><i class="fas fa-clock"></i> Pending Vote</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <p class="text-muted mb-4">
                                <i class="fas fa-info-circle me-1"></i>
                                Students have submitted 5 research titles for panelist voting. You can vote on these titles to help select the best one.
                            </p>
                            
                            <div class="titles-grid">
                                <?php foreach ($student_titles as $title): ?>
                                    <?php $user_vote = hasVotedForStudentTitle($conn, $title['id'], $_SESSION['user_id']); ?>
                                    <div class="title-item enhanced">
                                        <div class="title-header">
                                            <span class="title-number"><?php echo $title['submission_order']; ?></span>
                                            <div class="vote-buttons">
                                                <?php if (!$hasVotedInGroup): ?>
                                                    <button class="vote-btn upvote" onclick="voteOnTitle(<?php echo $title['id']; ?>, 'upvote')" title="Upvote this title">
                                                        <i class="fas fa-thumbs-up"></i>
                                                    </button>
                                                    <button class="vote-btn downvote" onclick="voteOnTitle(<?php echo $title['id']; ?>, 'downvote')" title="Downvote this title">
                                                        <i class="fas fa-thumbs-down"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <span class="vote-disabled">
                                                        <i class="fas fa-lock text-muted"></i>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <div class="title-content">
                                            <h5 class="title-text"><?php echo htmlspecialchars($title['title']); ?></h5>
                                            
                                            <div class="title-meta">
                                                <div class="vote-info">
                                                    <?php if ($title['upvotes'] > 0): ?>
                                                        <span class="vote-stat upvotes">
                                                            <i class="fas fa-thumbs-up"></i> 
                                                            <?php echo $title['upvotes']; ?>
                                                            <?php if ($title['upvoters']): ?>
                                                                <small class="voters-tooltip" title="<?php echo htmlspecialchars($title['upvoters']); ?>">
                                                                    (<?php echo count(explode(',', $title['upvoters'])); ?> panelist<?php echo count(explode(',', $title['upvoters'])) > 1 ? 's' : ''; ?>)
                                                                </small>
                                                            <?php endif; ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($title['downvotes'] > 0): ?>
                                                        <span class="vote-stat downvotes">
                                                            <i class="fas fa-thumbs-down"></i> 
                                                            <?php echo $title['downvotes']; ?>
                                                            <?php if ($title['downvoters']): ?>
                                                                <small class="voters-tooltip" title="<?php echo htmlspecialchars($title['downvoters']); ?>">
                                                                    (<?php echo count(explode(',', $title['downvoters'])); ?> panelist<?php echo count(explode(',', $title['downvoters'])) > 1 ? 's' : ''; ?>)
                                                                </small>
                                                            <?php endif; ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                
                                                <div class="submitted-by">
                                                    <i class="fas fa-user"></i> <?php echo htmlspecialchars($title['submitted_by_name'] ?? 'Unknown'); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <?php if ($hasVotedInGroup): ?>
                                <div class="alert alert-success mt-4">
                                    <i class="fas fa-check-circle"></i> 
                                    <strong>Vote Recorded!</strong> You have successfully voted on a title in this group. Only one vote per group is allowed.
                                </div>
                            <?php else: ?>
                                <div class="alert alert-info mt-4">
                                    <i class="fas fa-info-circle"></i> 
                                    <strong>Voting Instructions:</strong> Click the thumbs up or thumbs down buttons to vote on your preferred title. You can only vote once per group.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Research Information Section -->
                    <?php if (!empty($research_info)): ?>
                    <div class="col-lg-4">
                        <div class="research-info-section title-hearing-sidebar">
                            <h3><i class="fas fa-search"></i>Research Information</h3>
                            <p class="text-muted mb-3">
                                <i class="fas fa-info-circle me-1"></i>
                                View detailed research information for each submitted title.
                            </p>
                            
                            <div class="research-dropdown-container">
                                <label for="research_selector" class="form-label">
                                    <i class="fas fa-search me-2"></i>Select Research Entry:
                                </label>
                                <select class="form-select" id="research_selector" onchange="showResearchInfo(this.value)">
                                    <option value="">-- Select Research Entry --</option>
                                    <?php foreach ($research_info as $index => $info): ?>
                                        <option value="<?php echo $index; ?>">
                                            Entry <?php echo $info['title_order']; ?> - <?php echo htmlspecialchars(substr($info['research_title'], 0, 30)); ?><?php echo strlen($info['research_title']) > 30 ? '...' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div id="research_info_display" class="research-info-display compact" style="display: none;">
                                <!-- Research information will be displayed here -->
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <!-- Original layout for non-TITLE_HEARING stages -->
                <!-- Student Submitted Titles Section -->
                <?php if (!empty($student_titles)): ?>
                <div class="student-titles-section">
                    <h3><i class="fas fa-graduation-cap"></i>Student 5 Submitted Titles</h3>
                    <p class="text-muted mb-4">
                        <i class="fas fa-info-circle me-1"></i>
                        Students have submitted 5 research titles for panelist voting. You can vote on these titles to help select the best one.
                    </p>
                    
                    <?php 
                    $hasVotedInGroup = hasVotedOnAnyTitleInGroup($conn, $group_id, $_SESSION['user_id']);
                    ?>
                    
                    <?php foreach ($student_titles as $title): ?>
                        <?php $user_vote = hasVotedForStudentTitle($conn, $title['id'], $_SESSION['user_id']); ?>
                        <div class="title-item">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="title-content flex-grow-1">
                                    <div class="d-flex align-items-center mb-2">
                                        <span class="title-number me-3"><?php echo $title['submission_order']; ?></span>
                                        <span class="title-text"><?php echo htmlspecialchars($title['title']); ?></span>
                                    </div>
                                    
                                    <div class="vote-info">
                                        <?php if ($title['upvotes'] > 0): ?>
                                            <span class="me-3">
                                                <i class="fas fa-thumbs-up text-success"></i> 
                                                <?php echo $title['upvotes']; ?> upvote(s)
                                                <?php if ($title['upvoters']): ?>
                                                    <small class="text-muted">(<?php echo htmlspecialchars($title['upvoters']); ?>)</small>
                                                <?php endif; ?>
                                            </span>
                                        <?php endif; ?>
                                        
                                        <?php if ($title['downvotes'] > 0): ?>
                                            <span class="me-3">
                                                <i class="fas fa-thumbs-down text-danger"></i> 
                                                <?php echo $title['downvotes']; ?> downvote(s)
                                                <?php if ($title['downvoters']): ?>
                                                    <small class="text-muted">(<?php echo htmlspecialchars($title['downvoters']); ?>)</small>
                                                <?php endif; ?>
                                            </span>
                                        <?php endif; ?>
                                        
                                        <small class="text-muted">
                                            <i class="fas fa-user"></i> Submitted by: <?php echo htmlspecialchars($title['submitted_by_name'] ?? 'Unknown'); ?>
                                        </small>
                                    </div>
                                </div>
                                
                                <div class="vote-buttons">
                                    <?php if (!$hasVotedInGroup): ?>
                                        <button class="vote-btn upvote" onclick="voteOnTitle(<?php echo $title['id']; ?>, 'upvote')">
                                            <i class="fas fa-thumbs-up"></i>
                                        </button>
                                        <button class="vote-btn downvote" onclick="voteOnTitle(<?php echo $title['id']; ?>, 'downvote')">
                                            <i class="fas fa-thumbs-down"></i>
                                        </button>
                                    <?php else: ?>
                                        <small class="text-muted">
                                            <i class="fas fa-lock"></i> Voting closed
                                        </small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                    <?php if ($hasVotedInGroup): ?>
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-check-circle"></i> You have already voted on a title in this group. Only one vote per group is allowed.
                        </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Research Information Section -->
                <div class="research-info-section">
                    <h3><i class="fas fa-search"></i>Research Information</h3>
                    <p class="text-muted mb-4">
                        <i class="fas fa-info-circle me-1"></i>
                        View detailed research information for each submitted title including research details, author statements, bibliographic entries, and subject topics.
                    </p>
                    
                    <?php if (!empty($research_info)): ?>
                    <div class="research-dropdown-container">
                        <label for="research_selector" class="form-label">
                            <i class="fas fa-search me-2"></i>Select Research Information:
                        </label>
                        <select class="form-select" id="research_selector" onchange="showResearchInfo(this.value)">
                            <option value="">-- Select Research Entry --</option>
                            <?php foreach ($research_info as $index => $info): ?>
                                <option value="<?php echo $index; ?>">
                                    Research Entry <?php echo $info['title_order']; ?> - <?php echo htmlspecialchars($info['research_title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div id="research_info_display" class="research-info-display" style="display: none;">
                        <!-- Research information will be displayed here -->
                    </div>
                    <?php else: ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i>
                        No research information available yet.
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

    <script>
    const researchData = <?php echo json_encode($research_info); ?>;
    
    function showResearchInfo(index) {
        const display = document.getElementById('research_info_display');
        
        if (index === '' || !researchData[index]) {
            display.style.display = 'none';
            return;
        }
        
        const info = researchData[index];
        
        display.innerHTML = `
            <div class="research-field">
                <h6>
                    <span class="research-field-number">1</span>
                    Research Title
                </h6>
                <div class="research-content">
                    ${info.research_title || 'No title provided'}
                </div>
            </div>
            
            <div class="research-field">
                <h6>
                    <span class="research-field-number">2</span>
                    Briefly cite authors and their statements to support your problem, which are your compelling reasons for the study
                </h6>
                <div class="research-content">
                    ${info.author_statements || 'No author statements provided'}
                </div>
            </div>
            
            <div class="research-field">
                <h6>
                    <span class="research-field-number">3</span>
                    List bibliographic entries of scientific articles that support on your title
                </h6>
                <div class="research-content">
                    ${info.bibliographic_entries || 'No bibliographic entries provided'}
                </div>
            </div>
            
            <div class="research-field">
                <h6>
                    <span class="research-field-number">4</span>
                    Mention subjects/topics in your major field where your proposed title belongs
                </h6>
                <div class="research-content">
                    ${info.subject_topics || 'No subject topics provided'}
                </div>
            </div>
        `;
        
        display.style.display = 'block';
    }
    
    function voteOnTitle(submissionId, voteType) {
        fetch('vote_on_title.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                submission_id: submissionId,
                vote_type: voteType,
                group_id: <?php echo $group_id; ?>
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An error occurred while voting.');
        });
    }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>