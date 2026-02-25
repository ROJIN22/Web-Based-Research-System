<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Add attendance check for document review access
$group_id = $_GET['group'] ?? null;
if ($group_id) {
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
        header("Location: assigned_groups.php?error=Access+denied.+You+must+be+marked+as+Present+to+review+documents.");
        exit;
    }
}

// Get all departments for filter dropdown
$deptStmt = $conn->prepare("SELECT id, name FROM departments ORDER BY name ASC");
$deptStmt->execute();
$departments = $deptStmt->fetchAll(PDO::FETCH_ASSOC);

// Get distinct document types for filter dropdown
$typeStmt = $conn->prepare("SELECT DISTINCT document_type FROM documents WHERE status = 'approved' ORDER BY document_type");
$typeStmt->execute();
$document_types = $typeStmt->fetchAll(PDO::FETCH_COLUMN);

// Handle search and department filters
$search = $_GET['search'] ?? '';
$department_id = $_GET['department'] ?? '';
$document_type = $_GET['document_type'] ?? '';

// Get approved Google Drive documents only for review with filters
$query = "
    SELECT d.id, d.title, d.file_path, d.submission_date, d.review_deadline,
           d.status, d.document_type, rg.group_name, rg.research_title, dept.name as department_name
    FROM documents d
    INNER JOIN research_groups rg ON d.group_id = rg.id
    INNER JOIN defense_schedules ds ON rg.id = ds.group_id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    LEFT JOIN departments dept ON rg.department_id = dept.id
    WHERE pa.panelist_id = ?
    AND d.status = 'approved'
    AND (d.file_path LIKE 'https://docs.google.com/%' OR d.file_path LIKE 'https://drive.google.com/%')
";

$params = [$_SESSION['user_id']];

// Add search filter if provided
if (!empty($search)) {
    $query .= " AND (d.title LIKE ? OR rg.group_name LIKE ? OR rg.research_title LIKE ?)"; 
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

// Add department filter if provided
if (!empty($department_id)) {
    $query .= " AND rg.department_id = ?";
    $params[] = $department_id;
}

// Add document type filter if provided
if (!empty($document_type)) {
    $query .= " AND d.document_type = ?";
    $params[] = $document_type;
}

$query .= " ORDER BY d.review_deadline ASC";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Google Drive Documents - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #0056b3;
            --secondary-blue: #007bff;
            --light-blue: #e3f2fd;
            --accent-yellow: #ffd700;
            --bright-yellow: #ffeb3b;
            --pure-white: #ffffff;
            --off-white: #f8f9fa;
            --text-dark: #212529;
            --text-light: #6c757d;
            --shadow-blue: rgba(0, 86, 179, 0.15);
            --shadow-yellow: rgba(255, 215, 0, 0.25);
            --gradient-blue: linear-gradient(135deg, #0056b3 0%, #007bff 100%);
            --gradient-yellow: linear-gradient(135deg, #ffd700 0%, #ffeb3b 100%);
            --gradient-card: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            --border-radius: 15px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--off-white) 100%);
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            color: var(--text-dark);
            line-height: 1.6;
        }

        .container {
            max-width: 100%;
            width: 100%;
            margin: 0;
            padding: 1rem 2rem;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        .page-header {
            background: var(--gradient-blue);
            color: var(--pure-white);
            padding: 2rem 3rem;
            border-radius: var(--border-radius);
            margin-bottom: 2rem;
            box-shadow: 0 10px 40px var(--shadow-blue);
            border: 3px solid var(--accent-yellow);
            position: relative;
            overflow: hidden;
            animation: slideInDown 0.8s ease-out;
            order: 1;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 100%;
            background: var(--gradient-yellow);
            opacity: 0.1;
            border-radius: 50%;
            transform: rotate(45deg);
            animation: float 6s ease-in-out infinite;
        }

        .page-header h1 {
            font-weight: 800;
            font-size: 2.5rem;
            margin-bottom: 1rem;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .page-header p {
            font-size: 1.2rem;
            opacity: 0.95;
            font-weight: 500;
        }

        .document-card {
            background: var(--gradient-card);
            border-radius: var(--border-radius);
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 8px 32px var(--shadow-blue);
            border: 3px solid var(--light-blue);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .documents-table {
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
            width: 100%;
            table-layout: fixed;
            position: relative;
        }

        .table-header {
            background: var(--gradient-blue);
            color: var(--pure-white);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .table-header th {
            padding: 2rem 1.5rem;
            font-weight: 800;
            font-size: 1rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            border: none;
            position: relative;
            cursor: pointer;
            transition: var(--transition);
            white-space: nowrap;
        }

        .table-header th.sortable:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .sort-icon {
            position: absolute;
            right: 0.5rem;
            top: 50%;
            transform: translateY(-50%);
            opacity: 0.6;
            font-size: 0.8rem;
        }

        .document-row {
            transition: var(--transition);
            border-bottom: 1px solid var(--light-blue);
        }

        .document-row:hover {
            background: var(--light-blue);
            transform: scale(1.01);
        }

        .document-row td {
            padding: 2rem 1.5rem;
            vertical-align: middle;
            border: none;
        }

        .document-title-cell {
            width: 25%;
        }

        .group-cell {
            width: 20%;
        }

        .date-cell {
            width: 15%;
        }

        .action-cell {
            width: 12%;
        }

        .title-content {
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
        }

        .document-type-badge {
            background: var(--gradient-yellow);
            color: var(--primary-blue);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 700;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            border: 2px solid var(--accent-yellow);
        }

        .group-info-compact {
            padding: 0.5rem 0;
        }

        .department-badge {
            background: var(--light-blue);
            color: var(--primary-blue);
            padding: 0.5rem 1rem;
            border-radius: 15px;
            font-weight: 600;
            font-size: 0.85rem;
            border: 2px solid var(--secondary-blue);
            white-space: normal;
            word-wrap: break-word;
            word-break: break-word;
            max-width: 200px;
            line-height: 1.3;
            display: inline-block;
        }



        .date-info {
            font-weight: 600;
            font-size: 0.9rem;
        }

        .action-buttons-compact {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }

        .status-badge-small {
            padding: 0.3rem 0.6rem;
            border-radius: 50%;
            font-size: 0.8rem;
            background: var(--gradient-blue);
            color: var(--pure-white);
            border: 2px solid var(--secondary-blue);
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.85rem;
            font-weight: 600;
            border-radius: 10px;
            transition: var(--transition);
        }

        .btn-sm:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px var(--shadow-blue);
        }

        @media (max-width: 1200px) {
            .container {
                padding: 1rem;
            }
            
            .page-header {
                padding: 2rem;
            }
            
            .filter-toolbar {
                padding: 1.5rem;
            }
            
            .table-header th,
            .document-row td {
                padding: 1.5rem 1rem;
            }
        }

        @media (max-width: 768px) {
            .container {
                padding: 0.5rem;
            }
            
            .page-header {
                padding: 1.5rem;
            }
            
            .filter-toolbar {
                padding: 1rem;
            }
            
            .table-container {
                overflow-x: auto;
            }
            
            .documents-table {
                min-width: 1000px;
            }
            
            .table-header th,
            .document-row td {
                padding: 1rem 0.75rem;
                font-size: 0.9rem;
            }
            
            .back-button {
                padding: 12px 20px;
                font-size: 1rem;
            }
            
            .fullscreen-toggle {
                padding: 12px;
                font-size: 1rem;
            }
        }
        .page-header {
            background: var(--gradient-blue);
            color: var(--pure-white);
            padding: 3rem 2.5rem;
            border-radius: var(--border-radius);
            margin-bottom: 2rem;
            box-shadow: 0 10px 40px var(--shadow-blue);
            border: 3px solid var(--accent-yellow);
            position: relative;
            overflow: hidden;
            animation: slideInDown 0.8s ease-out;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 100%;
            background: var(--gradient-yellow);
            opacity: 0.1;
            border-radius: 50%;
            transform: rotate(45deg);
            animation: float 6s ease-in-out infinite;
        }

        .page-header h1 {
            font-weight: 800;
            font-size: 2.5rem;
            margin-bottom: 1rem;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .page-header p {
            font-size: 1.2rem;
            opacity: 0.95;
            font-weight: 500;
        }

        .document-card {
            background: var(--gradient-card);
            border-radius: var(--border-radius);
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 8px 32px var(--shadow-blue);
            border: 3px solid var(--light-blue);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .documents-table {
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table-header {
            background: var(--gradient-blue);
            color: var(--pure-white);
        }

        .table-header th {
            padding: 1.5rem 1rem;
            font-weight: 800;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            border: none;
            position: relative;
            cursor: pointer;
            transition: var(--transition);
        }

        .table-header th.sortable:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .sort-icon {
            position: absolute;
            right: 0.5rem;
            top: 50%;
            transform: translateY(-50%);
            opacity: 0.6;
            font-size: 0.8rem;
        }

        .document-row {
            transition: var(--transition);
            border-bottom: 1px solid var(--light-blue);
        }

        .document-row:hover {
            background: var(--light-blue);
            transform: scale(1.01);
        }

        .document-row td {
            padding: 1.5rem 1rem;
            vertical-align: middle;
            border: none;
        }

        .document-title-cell {
            min-width: 300px;
        }

        .title-content {
            display: flex;
            align-items: flex-start;
            gap: 0.5rem;
        }

        .document-type-badge {
            background: var(--gradient-yellow);
            color: var(--primary-blue);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 700;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            border: 2px solid var(--accent-yellow);
        }

        .group-info-compact {
            padding: 0.5rem 0;
        }

        .department-badge {
            background: var(--light-blue);
            color: var(--primary-blue);
            padding: 0.5rem 1rem;
            border-radius: 15px;
            font-weight: 600;
            font-size: 0.85rem;
            border: 2px solid var(--secondary-blue);
        }

        .date-cell {
            min-width: 140px;
        }

        .date-info {
            font-weight: 600;
            font-size: 0.9rem;
        }

        .action-buttons-compact {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }

        .status-badge-small {
            padding: 0.3rem 0.6rem;
            border-radius: 50%;
            font-size: 0.8rem;
            background: var(--gradient-blue);
            color: var(--pure-white);
            border: 2px solid var(--secondary-blue);
        }

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.85rem;
            font-weight: 600;
            border-radius: 10px;
            transition: var(--transition);
        }

        .btn-sm:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px var(--shadow-blue);
        }

        @media (max-width: 768px) {
            .table-container {
                overflow-x: auto;
            }
            
            .documents-table {
                min-width: 800px;
            }
            
            .table-header th,
            .document-row td {
                padding: 1rem 0.5rem;
            }
        }
        .page-header {
            background: var(--gradient-blue);
            color: var(--pure-white);
            padding: 3rem 2.5rem;
            border-radius: var(--border-radius);
            margin-bottom: 2rem;
            box-shadow: 0 10px 40px var(--shadow-blue);
            border: 3px solid var(--accent-yellow);
            position: relative;
            overflow: hidden;
            animation: slideInDown 0.8s ease-out;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 100%;
            background: var(--gradient-yellow);
            opacity: 0.1;
            border-radius: 50%;
            transform: rotate(45deg);
            animation: float 6s ease-in-out infinite;
        }

        .page-header h1 {
            font-weight: 800;
            font-size: 2.5rem;
            margin-bottom: 1rem;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .page-header p {
            font-size: 1.2rem;
            opacity: 0.95;
            font-weight: 500;
        }

        .document-card {
            background: var(--gradient-card);
            border-radius: var(--border-radius);
            padding: 2.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 8px 32px var(--shadow-blue);
            border: 3px solid var(--light-blue);
            transition: var(--transition);
            position: relative;
            overflow: hidden;
            animation: fadeInUp 0.8s ease-out;
        }

        .document-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--gradient-yellow);
        }

        .document-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 50px var(--shadow-blue);
            border-color: var(--accent-yellow);
        }

        .document-title {
            color: var(--primary-blue);
            font-size: 1.5rem;
            font-weight: 800;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            position: relative;
        }

        .document-title::after {
            content: '';
            position: absolute;
            bottom: -8px;
            left: 0;
            width: 80px;
            height: 4px;
            background: var(--gradient-yellow);
            border-radius: 2px;
        }

        .group-info {
            background: var(--light-blue);
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            border-left: 6px solid var(--accent-yellow);
            transition: var(--transition);
            box-shadow: 0 4px 15px var(--shadow-blue);
        }

        .group-info:hover {
            transform: translateX(5px);
            border-left-color: var(--primary-blue);
        }

        .group-info h6 {
            color: var(--primary-blue);
            font-weight: 800;
            font-size: 1.1rem;
            margin-bottom: 0.8rem;
            display: flex;
            align-items: center;
            gap: 0.8rem;
        }

        .group-info p {
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .status-badge {
            padding: 1rem 2.5rem;
            border-radius: 50px;
            font-weight: 800;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 2px;
            box-shadow: 0 6px 20px var(--shadow-blue);
            transition: var(--transition);
            border: 3px solid transparent;
            display: inline-block;
        }

        .status-approved {
            background: var(--gradient-blue);
            color: var(--pure-white);
            border-color: var(--secondary-blue);
        }

        .status-badge:hover {
            transform: translateY(-2px) scale(1.05);
        }

        .deadline-info {
            display: flex;
            gap: 1.5rem;
            margin: 1.5rem 0;
            flex-wrap: wrap;
        }

        .date-item {
            flex: 1;
            min-width: 250px;
            padding: 1.5rem;
            background: var(--pure-white);
            border-radius: 12px;
            border: 3px solid var(--light-blue);
            transition: var(--transition);
            box-shadow: 0 4px 15px var(--shadow-blue);
        }

        .date-item:hover {
            border-color: var(--accent-yellow);
            transform: translateY(-3px);
        }

        .date-item h6 {
            color: var(--primary-blue);
            margin-bottom: 0.8rem;
            font-size: 1rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            display: flex;
            align-items: center;
            gap: 0.8rem;
        }

        .date-item p {
            font-weight: 700;
            font-size: 1.1rem;
            margin-bottom: 0;
        }

        .btn-action {
            background: var(--gradient-yellow);
            color: var(--primary-blue);
            border: 3px solid var(--accent-yellow);
            padding: 1.2rem 2.5rem;
            border-radius: 15px;
            font-weight: 800;
            font-size: 1rem;
            transition: var(--transition);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 1rem;
            box-shadow: 0 6px 20px var(--shadow-yellow);
            text-transform: uppercase;
            letter-spacing: 1.5px;
            cursor: pointer;
        }

        .btn-action:hover {
            transform: translateY(-3px) scale(1.05);
            background: var(--gradient-blue);
            color: var(--pure-white);
            border-color: var(--secondary-blue);
            box-shadow: 0 10px 35px var(--shadow-blue);
        }

        .btn-google-drive {
            background: var(--gradient-blue);
            color: var(--pure-white);
            border: 3px solid var(--primary-blue);
            padding: 1.2rem 2.5rem;
            border-radius: 15px;
            font-weight: 800;
            font-size: 1rem;
            transition: var(--transition);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 1rem;
            box-shadow: 0 6px 20px var(--shadow-blue);
            text-transform: uppercase;
            letter-spacing: 1.5px;
        }

        .btn-google-drive:hover {
            transform: translateY(-3px) scale(1.05);
            background: var(--gradient-yellow);
            color: var(--primary-blue);
            border-color: var(--accent-yellow);
            box-shadow: 0 10px 35px var(--shadow-yellow);
        }

        .filter-toolbar {
            background: var(--gradient-card);
            border-radius: var(--border-radius);
            padding: 2rem 3rem;
            margin-bottom: 2rem;
            box-shadow: 0 8px 32px var(--shadow-blue);
            border: 2px solid var(--light-blue);
            position: sticky;
            top: 20px;
            z-index: 100;
            order: 2;
        }
        
        .filter-toolbar .d-flex {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1.5rem;
        }
        
        .filter-toolbar .d-flex > div:first-child {
            display: flex;
            gap: 1.5rem;
            flex-wrap: wrap;
            align-items: center;
            flex: 1;
        }
        
        .search-box {
            flex: 0 0 auto;
            min-width: 300px;
            max-width: 400px;
            margin-left: auto;
        }
        
        .table-container {
            background: var(--gradient-card);
            border-radius: var(--border-radius);
            padding: 0;
            box-shadow: 0 8px 32px var(--shadow-blue);
            border: 3px solid var(--light-blue);
            overflow: hidden;
            width: 100%;
            flex: 1;
            order: 4;
        }
        
        .filter-group {
            min-width: 200px;
        }
        
        .form-select, .form-control {
            padding: 1rem 1.25rem;
            border-radius: 10px;
            border: 2px solid var(--light-blue);
            background-color: var(--pure-white);
            font-weight: 500;
            color: var(--text-dark);
            transition: var(--transition);
            font-size: 1rem;
        }
        
        .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
        }
        

        
        .input-group {
            display: flex;
            position: relative;
        }
        

        
        .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
        }
        
        .btn-search {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-light);
            cursor: pointer;
            transition: var(--transition);
        }
        
        .btn-search:hover {
            color: var(--primary-blue);
        }
        
        .active-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            align-items: center;
        }
        
        .filter-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            background: var(--light-blue);
            color: var(--primary-blue);
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }
        
        .badge-remove {
            color: var(--primary-blue);
            opacity: 0.7;
            transition: var(--transition);
        }
        
        .badge-remove:hover {
            opacity: 1;
            transform: scale(1.1);
        }
        
        .reset-filters {
            color: var(--text-light);
            font-size: 0.85rem;
            text-decoration: none;
            transition: var(--transition);
            margin-left: 0.5rem;
        }
        
        .reset-filters:hover {
            color: var(--primary-blue);
            text-decoration: underline;
        }
        
        .results-count {
            background: var(--light-blue);
            padding: 1rem 2rem;
            border-radius: 10px;
            margin-bottom: 1rem;
            border: 2px solid var(--secondary-blue);
            position: sticky;
            top: 140px;
            z-index: 99;
            order: 3;
        }

        .results-count p {
            margin: 0;
            font-weight: 600;
            color: var(--primary-blue);
            font-size: 1.1rem;
        }
        
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            background: var(--gradient-card);
            border-radius: var(--border-radius);
            border: 3px dashed var(--secondary-blue);
            transition: var(--transition);
            animation: fadeInUp 0.8s ease-out;
        }

        .empty-state:hover {
            border-color: var(--accent-yellow);
            background: var(--pure-white);
        }

        .empty-state i {
            color: var(--accent-yellow);
            margin-bottom: 1.5rem;
            animation: pulse 2s infinite;
        }

        .empty-state h3 {
            color: var(--primary-blue);
            font-weight: 800;
            margin-bottom: 1rem;
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: var(--primary-blue);
            text-decoration: none;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            transition: all 0.3s ease;
            padding: 15px 30px;
            background: var(--pure-white);
            border-radius: 12px;
            border: none;
            box-shadow: 0 6px 20px rgba(10, 45, 163, 0.3);
            z-index: 1000;
            font-weight: 600;
        }

        .fullscreen-toggle {
            position: fixed;
            top: 20px;
            right: 20px;
            background: var(--pure-white);
            color: var(--primary-blue);
            border: 2px solid var(--primary-blue);
            border-radius: 12px;
            padding: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 6px 20px rgba(10, 45, 163, 0.3);
            z-index: 1000;
        }

        .fullscreen-toggle:hover {
            background: var(--primary-blue);
            color: var(--pure-white);
            transform: scale(1.05);
        }

        .maximized {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            z-index: 999;
            background: var(--pure-white);
            overflow-y: auto;
            padding: 80px 2rem 2rem 2rem;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--pure-white);
            background: var(--primary-blue);
        }

        .back-button i {
            transition: transform 0.3s ease;
        }

        .back-button:hover i {
            transform: translateX(-2px);
        }

        .document-type-badge {
            background: var(--light-blue);
            color: var(--primary-blue);
            padding: 0.8rem 1.5rem;
            border-radius: 25px;
            font-size: 0.9rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            border: 2px solid var(--secondary-blue);
            transition: var(--transition);
            display: inline-block;
            margin-bottom: 1rem;
        }

        .document-type-badge:hover {
            background: var(--gradient-yellow);
            color: var(--primary-blue);
            border-color: var(--accent-yellow);
            transform: scale(1.05);
        }

        .action-buttons {
            display: flex;
            gap: 1.5rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }

        /* Animations */
        @keyframes slideInDown {
            from {
                opacity: 0;
                transform: translateY(-50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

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

        @keyframes float {
            0%, 100% {
                transform: rotate(45deg) translateY(0px);
            }
            50% {
                transform: rotate(45deg) translateY(-20px);
            }
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.1);
            }
        }

        /* Responsive Design */
        @media (max-width: 600px) {
            .container {
                padding: 1rem;
            }

            .page-header {
                padding: 2rem 1.5rem;
            }

            .page-header h1 {
                font-size: 2rem;
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }

            .document-card {
                padding: 1.5rem;
            }

            .deadline-info {
                flex-direction: column;
                gap: 1rem;
            }

            .date-item {
                min-width: auto;
            }

            .action-buttons {
                flex-direction: column;
            }

            .btn-action,
            .btn-google-drive {
                width: 100%;
                justify-content: center;
            }

            .filter-toolbar {
                padding: 1.5rem;
            }

            .filter-toolbar .d-flex {
                flex-direction: column;
                gap: 1rem;
            }

            .btn-back {
                min-width: 50px;
                height: 50px;
                font-size: 1.1rem;
            }
        }

        @media (max-width: 480px) {
            .page-header {
                padding: 1.5rem 1rem;
            }

            .page-header h1 {
                font-size: 1.8rem;
            }

            .document-card {
                padding: 1rem;
            }

            .date-item {
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
<div class="container" id="mainContainer">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            <span>Back to Dashboard</span>
        </a>
        
        <button class="fullscreen-toggle" onclick="toggleFullscreen()" title="Toggle Fullscreen">
            <i class="fas fa-expand" id="fullscreenIcon"></i>
        </button>


    <div class="container py-5">
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap">
                <div class="d-flex align-items-center gap-3">
                    </a>
                    <h1 class="mb-0">
                        <i class="fab fa-google-drive"></i>
                        Review Google Drive Documents
                    </h1>
                </div>
            </div>
            <p class="mb-0">Review approved Google Drive documents uploaded by students</p>
        </div>

        <div class="filter-toolbar d-flex justify-content-between align-items-center flex-wrap gap-3">
            <form action="" method="GET" class="w-100 d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="d-flex gap-3 flex-wrap">
                    <div class="filter-group">
                        <select name="department" class="form-select">
                            <option value="">All Departments</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>" <?php echo ($department_id == $dept['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($dept['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <?php if (!empty($search) || !empty($department_id)): ?>
                    <div class="active-filters">
                        <?php if (!empty($search)): ?>
                            <span class="filter-badge">
                                Search: <?php echo htmlspecialchars($search); ?>
                                <a href="?<?php echo !empty($department_id) ? 'department=' . $department_id : ''; ?>" class="badge-remove"><i class="fas fa-times"></i></a>
                            </span>
                        <?php endif; ?>
                        
                        <?php if (!empty($department_id)): ?>
                            <span class="filter-badge">
                                Department: <?php 
                                    $dept_name = '';
                                    foreach ($departments as $dept) {
                                        if ($dept['id'] == $department_id) {
                                            $dept_name = $dept['name'];
                                            break;
                                        }
                                    }
                                    echo htmlspecialchars($dept_name); 
                                ?>
                                <a href="?<?php echo !empty($search) ? 'search=' . urlencode($search) : ''; ?>" class="badge-remove"><i class="fas fa-times"></i></a>
                            </span>
                        <?php endif; ?>
                        
                        <a href="review_documents.php" class="reset-filters">Reset All</a>
                    </div>
                    <?php endif; ?>
                </div>
                
                <div class="search-box">
                    <div class="input-group">
                        <input type="search" name="search" class="form-control" placeholder="Search documents..." value="<?php echo htmlspecialchars($search); ?>">
                        <button type="submit" class="btn-search"><i class="fas fa-search"></i></button>
                    </div>
                </div>
            </form>
        </div>
        
        <?php if ($documents): ?>
            <div class="results-count mb-3">
                <p><?php echo count($documents); ?> document(s) found</p>
            </div>
            
            <div class="table-container">
                <table class="documents-table table table-hover">
                    <thead class="table-header">
                        <tr>
                            <th class="sortable" data-sort="title">
                                <i class="fab fa-google-drive me-2"></i>
                                Document Title
                                <i class="fas fa-sort sort-icon"></i>
                            </th>
                            <th class="sortable" data-sort="type">
                                <i class="fas fa-file-alt me-2"></i>
                                Type
                                <i class="fas fa-sort sort-icon"></i>
                            </th>
                            <th class="sortable" data-sort="group">
                                <i class="fas fa-users me-2"></i>
                                Research Group
                                <i class="fas fa-sort sort-icon"></i>
                            </th>
                            <th class="sortable" data-sort="department">
                                <i class="fas fa-building me-2"></i>
                                Department
                                <i class="fas fa-sort sort-icon"></i>
                            </th>
                            <th class="sortable" data-sort="submission">
                                <i class="fas fa-calendar-plus me-2"></i>
                                Submission Date
                                <i class="fas fa-sort sort-icon"></i>
                            </th>
                            <<th class="text-center">
                                <i class="fas fa-cogs me-2"></i>
                                Actions
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($documents as $doc): ?>
                        <tr class="document-row" data-title="<?php echo htmlspecialchars($doc['title'] ?? ''); ?>" 
                            data-type="<?php echo htmlspecialchars($doc['document_type'] ?? ''); ?>"
                            data-group="<?php echo htmlspecialchars($doc['group_name'] ?? ''); ?>"
                            data-department="<?php echo htmlspecialchars($doc['department_name'] ?? ''); ?>"
                            data-submission="<?php echo $doc['submission_date'] ? strtotime($doc['submission_date']) : 0; ?>">
                            
                            <td class="document-title-cell">
                                <div class="title-content">
                                    <i class="fab fa-google-drive text-primary me-2"></i>
                                    <div>
                                        <div class="fw-bold text-primary"><?php echo htmlspecialchars($doc['title'] ?? ''); ?></div>
                                        <small class="text-muted"><?php echo htmlspecialchars($doc['research_title'] ?? ''); ?></small>
                                    </div>
                                </div>
                            </td>
                            
                            <td>
                                <span class="document-type-badge">
                                    <?php echo htmlspecialchars($doc['document_type'] ?? 'Document'); ?>
                                </span>
                            </td>
                            
                            <td class="group-cell">
                                <div class="group-info-compact">
                                    <div class="fw-semibold"><?php echo htmlspecialchars($doc['group_name'] ?? ''); ?></div>
                                </div>
                            </td>
                            
                            <td>
                                <span class="department-badge">
                                    <i class="fas fa-building me-1"></i>
                                    <?php echo htmlspecialchars($doc['department_name'] ?? 'Not specified'); ?>
                                </span>
                            </td>
                            
                            <td class="date-cell">
                                <div class="date-info">
                                    <i class="fas fa-calendar-plus text-success me-2"></i>
                                    <?php echo $doc['submission_date'] ? date('M j, Y', strtotime($doc['submission_date'])) : 'Unknown'; ?>
                                    <br>
                                    <small class="text-muted"><?php echo $doc['submission_date'] ? date('g:i A', strtotime($doc['submission_date'])) : ''; ?></small>
                                </div>
                            </td>
                            
                            
                            
                            <td class="text-center action-cell">
                                <div class="action-buttons-compact">
                                    <a href="<?php echo htmlspecialchars($doc['file_path'] ?? ''); ?>" 
                                       class="btn btn-primary btn-sm" 
                                       target="_blank" 
                                       title="Open in Google Drive">
                                        <i class="fab fa-google-drive"></i>
                                        Open
                                    </a>
                                    <span class="status-badge-small status-approved ms-2">
                                        <i class="fas fa-check-circle"></i>
                                    </span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fab fa-google-drive fa-4x"></i>
                <h3 class="h4">No Approved Google Drive Documents Found</h3>
                <p class="text-muted">No approved Google Drive documents are currently assigned for your review.</p>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add loading states and smooth interactions
        document.addEventListener('DOMContentLoaded', function() {
            // Add smooth scrolling for anchor links
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function (e) {
                    e.preventDefault();
                    const target = document.querySelector(this.getAttribute('href'));
                    if (target) {
                        target.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start'
                        });
                    }
                });
            });

            // Add intersection observer for animations
            const observerOptions = {
                threshold: 0.1,
                rootMargin: '0px 0px -50px 0px'
            };

            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.opacity = '1';
                        entry.target.style.transform = 'translateY(0)';
                    }
                });
            }, observerOptions);

            // Observe all cards
            document.querySelectorAll('.document-card').forEach(card => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
                observer.observe(card);
            });

            // Add loading state to buttons
            document.querySelectorAll('.btn-action, .btn-google-drive').forEach(btn => {
                btn.addEventListener('click', function() {
                    if (!this.classList.contains('loading')) {
                        this.classList.add('loading');
                        const originalText = this.innerHTML;
                        this.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Loading...';
                        
                        // Reset after 2 seconds (adjust as needed)
                        setTimeout(() => {
                            this.classList.remove('loading');
                            this.innerHTML = originalText;
                        }, 2000);
                    }
                });
            });

            // Table sorting functionality
            document.querySelectorAll('.sortable').forEach(header => {
                header.addEventListener('click', function() {
                    const sortBy = this.dataset.sort;
                    const table = document.querySelector('.documents-table tbody');
                    const rows = Array.from(table.querySelectorAll('.document-row'));
                    const isAscending = !this.classList.contains('sort-asc');
                    
                    // Reset all sort indicators
                    document.querySelectorAll('.sortable').forEach(h => {
                        h.classList.remove('sort-asc', 'sort-desc');
                        h.querySelector('.sort-icon').className = 'fas fa-sort sort-icon';
                    });
                    
                    // Set current sort indicator
                    this.classList.add(isAscending ? 'sort-asc' : 'sort-desc');
                    this.querySelector('.sort-icon').className = `fas fa-sort-${isAscending ? 'up' : 'down'} sort-icon`;
                    
                    // Sort rows
                    rows.sort((a, b) => {
                        let aVal, bVal;
                        
                        if (sortBy === 'submission' || sortBy === 'deadline') {
                            aVal = parseInt(a.dataset[sortBy]) || 0;
                            bVal = parseInt(b.dataset[sortBy]) || 0;
                        } else {
                            aVal = a.dataset[sortBy].toLowerCase();
                            bVal = b.dataset[sortBy].toLowerCase();
                        }
                        
                        if (aVal < bVal) return isAscending ? -1 : 1;
                        if (aVal > bVal) return isAscending ? 1 : -1;
                        return 0;
                    });
                    
                    // Reorder table rows
                    rows.forEach(row => table.appendChild(row));
                });
            });

            // Add fullscreen toggle functionality
            window.toggleFullscreen = function() {
                const container = document.getElementById('mainContainer');
                const icon = document.getElementById('fullscreenIcon');
                
                if (container.classList.contains('maximized')) {
                    container.classList.remove('maximized');
                    icon.className = 'fas fa-expand';
                    document.body.style.overflow = 'auto';
                } else {
                    container.classList.add('maximized');
                    icon.className = 'fas fa-compress';
                    document.body.style.overflow = 'hidden';
                }
            };
            
            // Keyboard shortcut for fullscreen (F11 alternative)
            document.addEventListener('keydown', function(e) {
                if (e.key === 'F11') {
                    e.preventDefault();
                    toggleFullscreen();
                }
            });

            // Search functionality
            const searchInput = document.querySelector('.search-box input');
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const searchTerm = this.value.toLowerCase();
                    const documentCards = document.querySelectorAll('.document-card');
                    
                    documentCards.forEach(card => {
                        const title = card.querySelector('.document-title').textContent.toLowerCase();
                        const groupName = card.querySelector('.group-info p').textContent.toLowerCase();
                        
                        if (title.includes(searchTerm) || groupName.includes(searchTerm)) {
                            card.style.display = 'block';
                        } else {
                            card.style.display = 'none';
                        }
                    });
                });
            }
        });
    </script>
</body>
</html>