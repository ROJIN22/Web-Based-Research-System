<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Predefined checklist templates
$predefined_templates = [
    'RESEARCH 1' => [
        'Phase 1: Title Hearing' => [
            'RENID Form 1 - TITLE HEARING FORM',
            'RENID Form 2 - RESEARCH TITLE JUSTIFICATION FORM',
            'RENID Form 3 - RESEARCH TITLE ASSESSMENT FORM',
            'RENID Form 4 - SUMMARY OF PANEL EVALUATION BY GROUP',
            'RENID Form 5 - LIST OF APPROVED TITLES'
        ],
        'Phase 2: Pre-Proposal (PREPARATION)' => [
            'Notice of Research Advisory',
            'RENID Form 6 - Research Advising Form (Notarized)',
            'RENID Form 7 - Research Monitoring Form',
            'Proposal Manuscript (Preliminary Pages, Chapters 1-3, Bibliography, Appendices)',
            'Certification from the Statistician (For QUANTITATIVE RESEARCH)',
            'Standard Instrument (with approval from the original author for adopted instruments)',
            'Certificate of Validity (For self-made and modified instruments)',
            'RENID Form 8 - Defense and Routing Endorsement Form'
        ],
        'Phase 3: Proposal Defense' => [
            'Notice of Research Advisory',
            'RENID Form 6 - Research Advising Form',
            'RENID Form 7 - Research Monitoring Form',
            'RENID Form 8 - Defense and Routing Endorsement Form',
            'Proposal Manuscript Assessment Form',
            'Proposal Individual Assessment Form',
            'Certification from the Statistician',
            'Standard Instrument (with approval from the original author for adopted instruments)',
            'Certificate of Validity (For self-made and modified instruments)',
            'Proposal Manuscript (Preliminary Pages, Chapters 1-3, Bibliography, Appendices)'
        ],
        'Phase 4: Post-Proposal' => [
            'RENID Form 9 – Consolidated Comments and Recommendations',
            'RENID Form 7 - Research Monitoring Form',
            'RENID Form 10 – Post-Proposal Routing Form',
            ' Step 1 - Submission of the Revised Proposal Manuscript to the Adviser',
            ' Step 2 - Submission of the Revised Proposal Manuscript to the Department Research Coordinator',
            'RENID Form 8 - Defense and Routing Endorsement Form',
            'RENID Form 10 – Post-Proposal Routing Form',
            ' Step 3 - Ethics Compliance (Research Ethics Committee)',
            ' Step 4 - Literature Compliance (Head Library Services)',
            ' Step 5 - Submission of the Revised Proposal Manuscript to the Panelists',
            ' Step 6 - Submission of the Revised Proposal Manuscript to the Dean/Principal',
            ' Step 7 - Submission of the Revised Proposal Manuscript to the VPAA',
            ' Step 8 - Submission of the Revised Proposal Manuscript to the School President',
            'RENID Form 11 – Tech Base Endorsement Form',
            'RENID Form 10 – Post-Proposal Routing Form',
            ' Step 9 - Submission of the Revised Proposal Manuscript for Technology-Based Quality Assurance Test (RENID)',
            'Letters to internal/external key individuals/agencies',
            'Certificate of Reliability',
            'Instrument Deployment Certificate',
            'RENID Form 14 – Certificate of Research Proposal Compliance',
            'RENID Form 10 – Post-Proposal Routing Form',
            ' Step 10 - Submission of:',
            '  Certificates (Original)',
            '  Forms (Original)',
            '  Approved Proposal Manuscript',
            '  Step 11 - Submission of the Approved Proposal Manuscript to the Research Teacher/ Instructor'
        ]
    ],
    'RESEARCH 2' => [
        'Phase 1: Conduct of Research Proper / System Development' => [
            'RENID Form 7- MMACI RESEARCH MONITORING FORM'
        ],
        'Phase 2: Pre-Oral Defense' => [
            'FOR QUALITATIVE RESEARCH: MEMBER CHECKING FORM',
            'FOR QUANTITATIVE RESEARCH: CERTIFICATION FROM THE STATISTICIAN',
            'RENID Form 8 - TECH-BASE ENDORSEMENT FORM',
            'RENID Form 9 - TECH-BASE RESULT CERTIFICATE',
            'RENID Form 10 - DEFENSE AND ROUTING ENDORSEMENT FORM'
        ],
        'Phase 3: Final Oral Defense' => [
            'RENID Form 7 - MMACI RESEARCH MONITORING FORM',
            'RENID Form 8 - TECH-BASE ENDORSEMENT FORM',
            'RENID Form 9 - TECH-BASE RESULT CERTIFICATE',
            'RENID Form 10 - DEFENSE AND ROUTING ENDORSEMENT FORM',
            'FINAL MANUSCRIPT ASSESSMENT FORM',
            'FINAL ORAL DEFENSE INDIVIDUAL ASSESSMENT FORM',
            'FINAL MANUSCRIPT (PRELIMINARY PAGES, CHAPTERS 1-5, BIBLIOGRAPHY, and APPENDICES)',
            'CERTIFICATION FROM THE STASTISTICIAN (if any)',
            'MEMBER CHECKING FORM'
        ],
        'Phase 4: Post-Oral' => [
            'RENID Form 9 – Consolidated Comments and Recommendations',
            'RENID Form 7 - Research Monitoring Form',
            'RENID Form 10 – Post-Oral Routing Form',
            'Step 1 - Submission of the Revised Final Manuscript to the Adviser',
            'Step 2 - Submission of the Revised Final Manuscript to the Department Research Coordinator',
            'RENID Form 8 - Defense and Routing Endorsement Form',
            'Step 3 - Ethics Compliance (Research Ethics Committee)',
            'Step 4 - Literature Compliance (Head Library Services)',
            'Step 5 - Submission of the Revised Final Manuscript to the Panelists',
            'Step 6 - Submission of the Revised Final Manuscript to the Dean/Principal',
            'Step 7 - Submission of the Revised Final Manuscript to the VPAA',
            'Step 8 - Submission of the Revised Final Manuscript to the School President',
            'RENID Form 11 – Tech-Base Endorsement Form',
            'RENID Form 10 – Post-Oral Routing Form',
            'Step 9 - Submission of the Revised Final Manuscript for Technology-Based Quality Assurance Test (RENID)',
            'Letters to internal/external key individuals/agencies',
            'Certificate of Reliability',
            'Instrument Deployment Certificate',
            'RENID Form 14 – Certificate of Research Final Compliance',
            'RENID Form 10 – Post-Oral Routing Form',
            'Step 10 - Submission of:',
            ' Certificates (Original)',
            ' Forms (Original)',
            ' Approved Final Manuscript',
            'Step 11 - Submission of the Approved Final Manuscript to the Research Teacher/ Instructor'
        ]
    ]
];

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Add these handlers at the top of the file (around line 30)

// Handle item editing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_item') {
    $response = ['success' => false];
    
    $item_id = $_POST['item_id'];
    $new_text = trim($_POST['item_text']);
    
    if (!empty($new_text)) {
        $stmt = $conn->prepare("UPDATE checklist_items SET item_text = ? WHERE id = ?");
        if ($stmt->execute([$new_text, $item_id])) {
            $response['success'] = true;
            $response['new_text'] = $new_text;
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Handle item deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_item') {
    $response = ['success' => false];
    
    $item_id = $_POST['item_id'];
    
    $stmt = $conn->prepare("DELETE FROM checklist_items WHERE id = ?");
    if ($stmt->execute([$item_id])) {
        $response['success'] = true;
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Handle adding new items
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_item') {
    $response = ['success' => false];
    
    $header_id = $_POST['header_id'];
    $group_id = $_POST['group_id'];
    $item_text = trim($_POST['item_text']);
    
    if (!empty($item_text)) {
        $stmt = $conn->prepare("INSERT INTO checklist_items (group_id, header_id, item_text) VALUES (?, ?, ?)");
        if ($stmt->execute([$group_id, $header_id, $item_text])) {
            $response['success'] = true;
            $response['item_id'] = $conn->lastInsertId();
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Handle adding new headers
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_header') {
    $response = ['success' => false];
    
    $group_id = $_POST['group_id'];
    $header_title = trim($_POST['header_title']);
    
    if (!empty($header_title)) {
        // Get the next header order
        $stmt = $conn->prepare("SELECT COALESCE(MAX(header_order), 0) + 1 as next_order FROM checklist_multiple_headers WHERE group_id = ?");
        $stmt->execute([$group_id]);
        $next_order = $stmt->fetch(PDO::FETCH_ASSOC)['next_order'];
        
        $stmt = $conn->prepare("INSERT INTO checklist_multiple_headers (group_id, header_title, header_order) VALUES (?, ?, ?)");
        if ($stmt->execute([$group_id, $header_title, $next_order])) {
            $response['success'] = true;
            $response['header_id'] = $conn->lastInsertId();
            $response['header_title'] = $header_title;
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Handle deleting headers
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_header') {
    $response = ['success' => false];
    
    $header_id = $_POST['header_id'];
    
    // Add validation
    if (empty($header_id) || !is_numeric($header_id)) {
        $response['error'] = 'Invalid header ID provided';
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }
    
    try {
        // Check if header exists first
        $check_stmt = $conn->prepare("SELECT id FROM checklist_multiple_headers WHERE id = ?");
        $check_stmt->execute([$header_id]);
        
        if (!$check_stmt->fetch()) {
            $response['error'] = 'Header not found';
            header('Content-Type: application/json');
            echo json_encode($response);
            exit;
        }
        
        $conn->beginTransaction();
        
        // Delete all items in this header first
        $stmt = $conn->prepare("DELETE FROM checklist_items WHERE header_id = ?");
        $items_deleted = $stmt->execute([$header_id]);
        $items_count = $stmt->rowCount();
        
        // Delete the header
        $stmt = $conn->prepare("DELETE FROM checklist_multiple_headers WHERE id = ?");
        $header_deleted = $stmt->execute([$header_id]);
        $header_count = $stmt->rowCount();
        
        if ($header_deleted && $header_count > 0) {
            $conn->commit();
            $response['success'] = true;
            $response['message'] = "Header deleted successfully. Removed {$items_count} items.";
        } else {
            $conn->rollBack();
            $response['error'] = 'Failed to delete header. No rows affected.';
        }
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $response['error'] = 'Database error: ' . $e->getMessage();
        // Log the full error for debugging
        error_log("Delete header error: " . $e->getMessage() . " - Header ID: " . $header_id);
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Handle editing header titles
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_header') {
    $response = ['success' => false];
    
    $header_id = $_POST['header_id'];
    $new_title = trim($_POST['header_title']);
    
    if (!empty($new_title)) {
        $stmt = $conn->prepare("UPDATE checklist_multiple_headers SET header_title = ? WHERE id = ?");
        if ($stmt->execute([$new_title, $header_id])) {
            $response['success'] = true;
            $response['new_title'] = $new_title;
        }
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Handle AJAX checkbox updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle') {
    $response = ['success' => false];
    
    $item_id = $_POST['item_id'];
    $is_completed = $_POST['is_completed'] === 'true' ? 1 : 0;
    $completed_at = $is_completed ? date('Y-m-d H:i:s') : null;
    
    $stmt = $conn->prepare("
        UPDATE checklist_items 
        SET is_completed = ?, completed_at = ?
        WHERE id = ?
    ");
    
    if ($stmt->execute([$is_completed, $completed_at, $item_id])) {
        $response['success'] = true;
        $response['completed_at'] = $completed_at;
    }
    
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Handle form submission for adding/updating checklist items
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checklist_items'])) {
    $group_id = $_POST['group_id'];
    $checklist_items = explode("\n", $_POST['checklist_items']);
    $header_title = trim($_POST['header_title'] ?? ''); // Add header title
    
    try {
        $conn->beginTransaction();
        
        // Update or insert header title for the group
        $stmt = $conn->prepare("
            INSERT INTO checklist_headers (group_id, header_title) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE header_title = VALUES(header_title)
        ");
        $stmt->execute([$group_id, $header_title]);
        
        // Clear existing items
        $stmt = $conn->prepare("DELETE FROM checklist_items WHERE group_id = ?");
        $stmt->execute([$group_id]);
        
        // Insert new items
        $stmt = $conn->prepare("
            INSERT INTO checklist_items (group_id, item_text)
            VALUES (?, ?)
        ");
        
        foreach ($checklist_items as $item) {
            if (trim($item)) {
                $stmt->execute([$group_id, trim($item)]);
            }
        }
        
        $conn->commit();
        $success_message = "Checklist and header updated successfully!";
    } catch (Exception $e) {
        $conn->rollBack();
        $error_message = "Error updating checklist: " . $e->getMessage();
    }
}

// Get all research groups
$stmt = $conn->prepare("
    SELECT id, group_name, research_title 
    FROM research_groups 
    WHERE status != 'deleted' OR status IS NULL
    ORDER BY group_name
");
$stmt->execute();
$groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get existing checklist items for selected group
$selected_group_id = $_GET['group_id'] ?? null;
$checklist_items = [];
$checklist_items_with_status = [];
$header_title = '';
if ($selected_group_id) {
    // Check if group has any existing checklist items
    $stmt = $conn->prepare("
        SELECT COUNT(*) as item_count
        FROM checklist_items
        WHERE group_id = ?
    ");
    $stmt->execute([$selected_group_id]);
    $existing_items_count = $stmt->fetch(PDO::FETCH_ASSOC)['item_count'];
    
    // Auto-apply template if no existing items
    if ($existing_items_count == 0 && !isset($_GET['no_auto'])) {
        // Get group information to determine research type
        $stmt = $conn->prepare("
            SELECT rg.*, c.coordinator_course
            FROM research_groups rg
            LEFT JOIN users c ON rg.coordinator_id = c.id
            WHERE rg.id = ?
        ");
        $stmt->execute([$selected_group_id]);
        $group_info = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Determine research type based on coordinator course or default to RESEARCH 1
        $auto_research_type = 'RESEARCH 1'; // Default
        if ($group_info && $group_info['coordinator_course']) {
            $course = strtoupper($group_info['coordinator_course']);
            if (strpos($course, 'RESEARCH 2') !== false || strpos($course, 'CAPSTONE') !== false) {
                $auto_research_type = 'RESEARCH 2';
            }
        }
        
        // Auto-apply the appropriate template
        if (isset($predefined_templates[$auto_research_type])) {
            try {
                $conn->beginTransaction();
                
                $header_order = 1;
                foreach ($predefined_templates[$auto_research_type] as $phase_name => $items) {
                    // Create header for each phase
                    $stmt = $conn->prepare("
                        INSERT INTO checklist_multiple_headers (group_id, header_title, header_order) 
                        VALUES (?, ?, ?)
                    ");
                    $stmt->execute([$selected_group_id, $phase_name, $header_order]);
                    $header_id = $conn->lastInsertId();
                    
                    // Insert checklist items for this phase
                    $item_stmt = $conn->prepare("
                        INSERT INTO checklist_items (group_id, header_id, item_text)
                        VALUES (?, ?, ?)
                    ");
                    
                    foreach ($items as $item_text) {
                        $item_stmt->execute([$selected_group_id, $header_id, $item_text]);
                    }
                    
                    $header_order++;
                }
                
                $conn->commit();
                $success_message = "Checklist template '{$auto_research_type}' has been automatically applied to this group!";
                
            } catch (Exception $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                $error_message = "Error auto-applying template: " . $e->getMessage();
            }
        }
    }
    
    // Get header title
    $stmt = $conn->prepare("
        SELECT header_title 
        FROM checklist_headers 
        WHERE group_id = ?
    ");
    $stmt->execute([$selected_group_id]);
    $header_result = $stmt->fetch(PDO::FETCH_ASSOC);
    $header_title = $header_result ? $header_result['header_title'] : '';

// Handle template submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_template') {
    $group_id = $_POST['group_id'];
    $research_type = $_POST['research_type']; // RESEARCH 1 or RESEARCH 2
    
    if (isset($predefined_templates[$research_type])) {
        try {
            $conn->beginTransaction();
            
            $header_order = 1;
            foreach ($predefined_templates[$research_type] as $phase_name => $items) {
                // Create header for each phase
                $stmt = $conn->prepare("
                    INSERT INTO checklist_multiple_headers (group_id, header_title, header_order) 
                    VALUES (?, ?, ?)
                ");
                $stmt->execute([$group_id, $phase_name, $header_order]);
                $header_id = $conn->lastInsertId();
                
                // Insert checklist items for this phase
                $item_stmt = $conn->prepare("
                    INSERT INTO checklist_items (group_id, header_id, item_text)
                    VALUES (?, ?, ?)
                ");
                
                foreach ($items as $item_text) {
                    $item_stmt->execute([$group_id, $header_id, $item_text]);
                }
                
                $header_order++;
            }
            
            $conn->commit();
            $success_message = "Checklist template '{$research_type}' has been successfully submitted to the group!";
            
            // Redirect to prevent resubmission
            header("Location: " . $_SERVER['PHP_SELF'] . "?group_id=" . $group_id . "&success=1");
            exit;
            
        } catch (Exception $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            $error_message = "Error submitting template: " . $e->getMessage();
        }
    } else {
        $error_message = "Invalid template selected.";
    }
}

// Handle success message from redirect
if (isset($_GET['success']) && $_GET['success'] == '1') {
    $success_message = "Template added successfully!";
}

// Handle auto-applied template message
if (isset($_GET['auto_applied']) && $_GET['auto_applied'] == '1') {
    $research_type = $_GET['type'] ?? 'Research';
    $success_message = "$research_type checklist template has been automatically applied to this group!";
}
    
    // Get items for textarea (text only)
    $stmt = $conn->prepare("
        SELECT item_text
        FROM checklist_items
        WHERE group_id = ?
        ORDER BY id ASC
    ");
    $stmt->execute([$selected_group_id]);
    $checklist_items = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Get items with status for display
    $stmt = $conn->prepare("
        SELECT id, item_text, is_completed, completed_at
        FROM checklist_items
        WHERE group_id = ?
        ORDER BY id ASC
    ");
    $stmt->execute([$selected_group_id]);
    $checklist_items_with_status = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get multiple headers with items for display
    $stmt = $conn->prepare("
        SELECT 
            h.id as header_id,
            h.header_title,
            h.header_order,
            ci.id as item_id,
            ci.item_text,
            ci.is_completed,
            ci.completed_at
        FROM checklist_multiple_headers h
        LEFT JOIN checklist_items ci ON h.id = ci.header_id
        WHERE h.group_id = ?
        ORDER BY h.header_order ASC, ci.id ASC
    ");
    $stmt->execute([$selected_group_id]);
    $headers_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Group the data by headers
    $headers_with_items = [];
    foreach ($headers_data as $row) {
        $header_id = $row['header_id'];
        if (!isset($headers_with_items[$header_id])) {
            $headers_with_items[$header_id] = [
                'header_title' => $row['header_title'],
                'header_order' => $row['header_order'],
                'items' => []
            ];
        }
        if ($row['item_id']) {
            $headers_with_items[$header_id]['items'][] = [
                'id' => $row['item_id'],
                'text' => $row['item_text'],
                'is_completed' => $row['is_completed'],
                'completed_at' => $row['completed_at']
            ];
        }
    }
}

// Calculate progress from multiple headers
if ($selected_group_id) {
    $stmt = $conn->prepare("
        SELECT ci.id, ci.is_completed
        FROM checklist_multiple_headers h
        LEFT JOIN checklist_items ci ON h.id = ci.header_id
        WHERE h.group_id = ? AND ci.id IS NOT NULL
        ORDER BY h.header_order ASC, ci.id ASC
    ");
    $stmt->execute([$selected_group_id]);
    $all_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $total_items = count($all_items);
    $completed_items = array_filter($all_items, function($item) {
        return $item['is_completed'];
    });
    $completed_count = count($completed_items);
    $progress_percentage = $total_items > 0 ? round(($completed_count / $total_items) * 100) : 0;
} else {
    $total_items = 0;
    $completed_count = 0;
    $progress_percentage = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Checklists - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #2563eb;
            --secondary-blue: #1e40af;
            --accent-yellow: #fbbf24;
            --dark-yellow: #f59e0b;
            --light-yellow: #fef3c7;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --border-gray: #e2e8f0;
            --text-dark: #1e293b;
            --text-light: #64748b;
            --success-green: #10b981;
        }

        body {
            background-color: var(--light-gray);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text-dark);
        }

        .container {
            max-width: 1300px;
            margin-top: 60px !important; /* Add top margin to prevent overlap with fixed back button */
        }

        .card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(37, 99, 235, 0.08);
            background: var(--white);
            overflow: hidden;
        }

        .card-header {
            background: var(--primary-blue);
            color: var(--white);
            border-bottom: none;
            padding: 2rem;
            border-radius: 16px 16px 0 0;
        }

        .card-header h4 {
            font-weight: 700;
            font-size: 1.5rem;
            margin: 0;
            letter-spacing: -0.025em;
        }

        .card-header i {
            color: var(--accent-yellow);
            font-size: 1.25rem;
        }

        .card-body {
            padding: 2rem;
        }

        .form-label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.75rem;
            font-size: 0.95rem;
        }

        .form-select, .form-control {
            border: 2px solid var(--border-gray);
            border-radius: 12px;
            padding: 0.875rem 1rem;
            font-size: 0.95rem;
            transition: all 0.2s ease;
            background-color: var(--white);
        }

        .form-select:focus, .form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
            outline: none;
        }

        .form-select:hover, .form-control:hover {
            border-color: var(--primary-blue);
        }

        .form-control {
            resize: vertical;
            min-height: 150px;
        }

        .form-text {
            color: var(--text-light);
            font-size: 0.875rem;
            margin-top: 0.5rem;
        }

        .btn-primary {
            background: var(--accent-yellow);
            border: 2px solid var(--accent-yellow);
            color: var(--text-dark);
            padding: 0.875rem 2rem;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.95rem;
            transition: all 0.2s ease;
            text-transform: none;
            letter-spacing: 0.025em;
        }

        .btn-primary:hover {
            background: var(--dark-yellow);
            border-color: var(--dark-yellow);
            color: var(--text-dark);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
        }

        .btn-primary:focus {
            background: var(--dark-yellow);
            border-color: var(--dark-yellow);
            color: var(--text-dark);
            box-shadow: 0 0 0 3px rgba(251, 191, 36, 0.3);
        }

        .alert {
            border-radius: 12px;
            border: none;
            padding: 1.25rem;
            margin-bottom: 1.5rem;
            font-weight: 500;
        }

        .alert-success {
            background: #dcfce7;
            color: #166534;
            border-left: 4px solid #22c55e;
        }

        .alert-danger {
            background: #fef2f2;
            color: #dc2626;
            border-left: 4px solid #ef4444;
        }

        .alert i {
            font-size: 1.1rem;
        }

        /* Progress Section Styling */
        .progress-section {
            background: #ffffff;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }

        .progress-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .progress-title {
            font-weight: 600;
            color: #1e40af;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .progress-stats {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .progress-bar-container {
            width: 100%;
            height: 8px;
            background: #e5e7eb;
            border-radius: 4px;
            overflow: hidden;
        }

        .progress-bar {
            height: 100%;
            background: linear-gradient(135deg, #10b981, #059669);
            transition: width 0.3s ease;
        }

        /* Clean Checklist Design */
        .checklist-display {
            background: #ffffff;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 2rem;
        }

        .phase-section {
            margin-bottom: 2rem;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            overflow: hidden;
        }

        .phase-header {
            background: linear-gradient(135deg, #f8fafc, #e2e8f0);
            padding: 1rem 1.5rem;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .phase-title {
            color: #1e40af;
            font-weight: 600;
            font-size: 1.1rem;
            margin: 0;
            display: flex;
            align-items: center;
        }

        .phase-title i {
            color: #fbbf24;
        }

        .header-controls {
            display: flex;
            gap: 0.5rem;
        }

        .checklist-items {
            padding: 1rem;
        }

        .checklist-item {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            padding: 0.75rem;
            margin-bottom: 0.5rem;
            border-radius: 6px;
            transition: all 0.2s ease;
            border: 1px solid transparent;
        }

        .checklist-item:hover {
            background: #f8fafc;
            border-color: #e5e7eb;
        }

        .checklist-item.completed {
            background: #f0fdf4;
            border-color: #bbf7d0;
        }

        .item-checkbox {
            flex-shrink: 0;
            margin-top: 2px;
        }

        .item-bullet {
            flex-shrink: 0;
            margin-top: 2px;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: flex-start; /* Changed from center to flex-start */
            margin-right: 12px;
        }

        .item-bullet.sub-item {
            margin-left: 20px; /* Indent sub-items */
            justify-content: flex-start; /* Ensure left alignment for sub-items */
        }

        .bullet-point {
            font-size: 1.2rem;
            font-weight: bold;
            color: #374151;
            line-height: 1; /* Add line-height for better alignment */
        }

        .bullet-point.white-bullet {
            color: #9ca3af;
            font-size: 1rem;
            font-weight: normal;
            margin-left: 2px; /* Add slight left margin for better positioning */
        }

        .sub-item .item-content {
            margin-left: 0;
        }

        .sub-item .item-text {
            color: #495057;
            font-size: 0.95em;
        }

        .custom-checkbox {
            position: relative;
            display: block;
            width: 20px;
            height: 20px;
            cursor: pointer;
        }

        .custom-checkbox input {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            margin: 0;
        }

        .checkmark {
            position: absolute;
            top: 0;
            left: 0;
            width: 20px;
            height: 20px;
            background: #ffffff;
            border: 2px solid #d1d5db;
            border-radius: 4px;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .custom-checkbox input:checked ~ .checkmark {
            background: #10b981;
            border-color: #10b981;
        }

        .checkmark::after {
            content: '';
            position: absolute;
            display: none;
            width: 4px;
            height: 8px;
            border: solid white;
            border-width: 0 2px 2px 0;
            transform: rotate(45deg);
        }

        .custom-checkbox input:checked ~ .checkmark::after {
            display: block;
        }

        .item-content {
            flex: 1;
        }

        .item-text {
            font-size: 0.95rem;
            color: #374151;
            line-height: 1.4;
            margin-bottom: 0.25rem;
        }

        .completed .item-text {
            text-decoration: line-through;
            color: #9ca3af;
        }

        .item-date {
            font-size: 0.8rem;
            color: #10b981;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .item-controls {
            display: flex;
            gap: 0.25rem;
            opacity: 0;
            transition: opacity 0.2s ease;
        }

        .checklist-item:hover .item-controls {
            opacity: 1;
        }

        .empty-phase {
            padding: 1rem;
            text-align: center;
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #6b7280;
        }

        .row {
            margin-bottom: 1.5rem;
        }

        .mb-4 {
            margin-bottom: 2rem !important;
        }

        .mt-4 {
            margin-top: 2rem !important;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 1rem;
            }
            
            .card-header {
                padding: 1.5rem;
            }
            
            .card-body {
                padding: 1.5rem;
            }
            
            .card-header h4 {
                font-size: 1.25rem;
            }

            .progress-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }
        }

        /* Custom scrollbar for textarea */
        .form-control::-webkit-scrollbar {
            width: 8px;
        }

        .form-control::-webkit-scrollbar-track {
            background: var(--light-gray);
            border-radius: 4px;
        }

        .form-control::-webkit-scrollbar-thumb {
            background: var(--border-gray);
            border-radius: 4px;
        }

        .form-control::-webkit-scrollbar-thumb:hover {
            background: var(--text-light);
        }

        /* Back Button Styles */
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

        .main-content {
            padding: 2rem;
            margin-top: 100px; /* Add top margin to prevent overlap with fixed back button */
        }

        /* Enhanced Research Template Styling */
        .research-phases {
            max-height: 400px;
            overflow-y: auto;
            padding-right: 10px;
        }

        .phase-preview {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .phase-preview:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        /* Research 1 specific styling */
        .col-md-6:first-child .phase-preview {
            border-left: 4px solid #3b82f6;
        }

        .col-md-6:first-child .phase-preview h6 {
            color: #1e40af !important;
        }

        /* Research 2 specific styling */
        .col-md-6:last-child .phase-preview {
            border-left: 4px solid #10b981;
        }

        .col-md-6:last-child .phase-preview h6 {
            color: #047857 !important;
        }

        /* Template cards styling */
        .research-template-row .card {
            height: 100%;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .research-template-row .card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        /* Button styling */
        .btn-primary {
            background: linear-gradient(135deg, #3b82f6, #1e40af);
            border: none;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981, #047857);
            border: none;
            font-weight: 600;
            padding: 12px 24px;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .btn-primary:hover, .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2);
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .research-template-row .col-md-6 {
                margin-bottom: 2rem;
            }
        }

        /* Research Section Styling */
        .research-section {
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .research-section-header {
            padding: 1.5rem 2rem;
            background: linear-gradient(135deg, #f8fafc, #e2e8f0);
            border-bottom: 2px solid #e5e7eb;
        }

        .research-section-title {
            margin: 0;
            font-weight: 700;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
        }

        .research1-title {
            color: #1e40af;
        }

        .research1-title i {
            color: #3b82f6;
        }

        .research2-title {
            color: #047857;
        }

        .research2-title i {
            color: #10b981;
        }

        .custom-title {
            color: #7c2d12;
        }

        .custom-title i {
            color: #ea580c;
        }

        .research-content {
            padding: 2rem;
        }

        /* Phase Section Styling */
        .research1-phase {
            border-left: 4px solid #3b82f6;
            background: linear-gradient(135deg, #dbeafe, #f0f9ff);
        }

        .research1-phase .phase-title {
            color: #1e40af;
        }

        .research2-phase {
            border-left: 4px solid #10b981;
            background: linear-gradient(135deg, #d1fae5, #f0fdf4);
        }

        .research2-phase .phase-title {
            color: #047857;
        }

        .custom-phase {
            border-left: 4px solid #ea580c;
            background: linear-gradient(135deg, #fed7aa, #fff7ed);
        }

        .custom-phase .phase-title {
            color: #7c2d12;
        }

        .phase-section {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 1.5rem;
        }

        .phase-header {
            padding: 1rem 1.5rem;
            background: rgba(255, 255, 255, 0.8);
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .phase-title {
            font-weight: 600;
            font-size: 1.1rem;
            margin: 0;
            display: flex;
            align-items: center;
        }

        .phase-title i {
            color: #fbbf24;
        }
    </style>
</head>
<body>
    <div class="container py-5">
        <!-- Back Button -->
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>
        
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0"><i class="fas fa-tasks me-2"></i>Manage Research Checklists</h4>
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

                <form method="GET" class="mb-4">
                    <div class="row align-items-end">
                        <div class="col-md-8">
                            <label for="group_id" class="form-label">Select Research Group</label>
                            <select name="group_id" id="group_id" class="form-select" onchange="this.form.submit()">
                                <option value="">Choose a group...</option>
                                <?php foreach ($groups as $group): ?>
                                    <option value="<?php echo $group['id']; ?>" 
                                            <?php echo $selected_group_id == $group['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($group['group_name']); ?> - 
                                        <?php echo htmlspecialchars($group['research_title']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </form>

                <?php if ($selected_group_id && !empty($checklist_items_with_status)): ?>
                    <!-- Progress Section -->
                    <div class="progress-section">
                        <div class="progress-header">
                            <div class="progress-title">
                                <i class="fas fa-chart-line"></i>
                                Progress Overview
                            </div>
                            <div class="progress-stats">
                                <span><strong><?php echo $completed_count; ?></strong> of <strong><?php echo $total_items; ?></strong> completed</span>
                                <span class="badge bg-primary">
                                    <?php echo $progress_percentage; ?>%
                                </span>
                            </div>
                        </div>
                        <div class="progress-bar-container">
                            <div class="progress-bar" style="width: <?php echo $progress_percentage; ?>%;"></div>
                        </div>
                    </div>

                    <!-- Checklist Items Display -->
                    <div class="checklist-display">
                        <?php 
                        // Get headers and their items for this group
                        $stmt = $conn->prepare("
                            SELECT h.id, h.header_title, h.header_order,
                                   ci.id as item_id, ci.item_text, ci.is_completed, ci.completed_at
                            FROM checklist_multiple_headers h
                            LEFT JOIN checklist_items ci ON h.id = ci.header_id
                            WHERE h.group_id = ?
                            ORDER BY h.header_order ASC, ci.id ASC
                        ");
                        $stmt->execute([$selected_group_id]);
                        $headers_with_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                        // Group items by header
                        $grouped_headers = [];
                        foreach ($headers_with_items as $row) {
                            $header_id = $row['id'];
                            if (!isset($grouped_headers[$header_id])) {
                                $grouped_headers[$header_id] = [
                                    'title' => $row['header_title'],
                                    'order' => $row['header_order'],
                                    'items' => []
                                ];
                            }
                            if ($row['item_id']) {
                                $grouped_headers[$header_id]['items'][] = [
                                    'id' => $row['item_id'],
                                    'text' => $row['item_text'],
                                    'is_completed' => $row['is_completed'],
                                    'completed_at' => $row['completed_at']
                                ];
                            }
                        }
                        
                        // Define research type phases
        $research1_phases = [
            'Phase 1: Title Hearing',
            'Phase 2: Pre-Proposal (PREPARATION)',
            'Phase 3: Proposal Defense',
            'Phase 4: Post-Proposal'
        ];
            
        $research2_phases = [
            'Phase 1: Conduct of Research Proper / System Development',
            'Phase 2: Pre-Oral Defense',
            'Phase 3: Final Oral Defense',
            'Phase 4: Post-Oral'
        ];
                        
                        // Separate headers by research type
                        $research1_headers = [];
                        $research2_headers = [];
                        $custom_headers = [];
                        
                        foreach ($grouped_headers as $header_id => $header) {
                            if (in_array($header['title'], $research1_phases)) {
                                $research1_headers[$header_id] = $header;
                            } elseif (in_array($header['title'], $research2_phases)) {
                                $research2_headers[$header_id] = $header;
                            } else {
                                $custom_headers[$header_id] = $header;
                            }
                        }
                        ?>
                        
                        <?php if (!empty($research1_headers) || !empty($research2_headers) || !empty($custom_headers)): ?>
                            
                            <!-- Research 1 Section -->
                            <?php if (!empty($research1_headers)): ?>
                                <div class="research-section mb-5">
                                    <div class="research-section-header">
                                        <h4 class="research-section-title research1-title">
                                            <i class="fas fa-flask me-2"></i>RESEARCH 1 Checklist
                                        </h4>
                                    </div>
                                    <div class="research-content">
                                        <?php foreach ($research1_headers as $header_id => $header): ?>
                                            <div class="phase-section mb-4 research1-phase">
                                                <div class="phase-header">
                                    <h5 class="phase-title">
                                        <i class="fas fa-list me-2"></i>
                                        <?php echo htmlspecialchars($header['title']); ?>
                                    </h5>
                                                    <div class="header-controls">
                                                        <button class="btn btn-sm btn-outline-primary edit-header-btn me-1" 
                                                                data-header-id="<?php echo $header_id; ?>" 
                                                                data-header-title="<?php echo htmlspecialchars($header['title']); ?>"
                                                                title="Edit Header">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-danger delete-header-btn me-2" 
                                                                data-header-id="<?php echo $header_id; ?>" 
                                                                data-header-title="<?php echo htmlspecialchars($header['title']); ?>"
                                                                title="Delete Header">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-success add-item-btn" 
                                                                data-header-id="<?php echo $header_id; ?>" 
                                                                data-group-id="<?php echo $selected_group_id; ?>">
                                                            <i class="fas fa-plus me-1"></i>Add Item
                                                        </button>
                                                    </div>
                                                </div>
                                                
                                                <div class="checklist-items">
                                                    <?php if (!empty($header['items'])): ?>
                                                        <?php foreach ($header['items'] as $item): ?>
                                                            <div class="checklist-item <?php echo $item['is_completed'] ? 'completed' : ''; ?>">
                                                                <?php 
                                                                // Check if this is a sub-item
                                                                $item_text = trim($item['text']);
                                                                $is_sub_item = (
                                                                    strpos($item_text, 'Step ') === 0 || 
                                                                    strpos($item_text, 'o ') === 0 ||
                                                                    strpos($item_text, '○ ') === 0 ||
                                                                    strpos($item_text, '◦ ') === 0 ||
                                                                    strpos($item_text, 'Certificates') === 0 ||
                                                                    strpos($item_text, 'Forms') === 0 ||
                                                                    strpos($item_text, 'Approved Proposal') === 0 ||
                                                                    // Add specific step patterns to force bullet points
                                                                    strpos($item_text, '• Step 1 - Submission of the Revised Proposal Manuscript to the Adviser') !== false ||
                                                                    strpos($item_text, '• Step 2 - Submission of the Revised Proposal Manuscript to the Department Research Coordinator') !== false ||
                                                                    strpos($item_text, '• Step 3 - Ethics Compliance (Research Ethics Committee)') !== false ||
                                                                    strpos($item_text, '• Step 4 - Literature Compliance (Head Library Services)') !== false ||
                                                                    strpos($item_text, '• Step 5 - Submission of the Revised Proposal Manuscript to the Panelists') !== false ||
                                                                    strpos($item_text, '• Step 6 - Submission of the Revised Proposal Manuscript to the Dean/Principal') !== false ||
                                                                    strpos($item_text, '• Step 7 - Submission of the Revised Proposal Manuscript to the VPAA') !== false ||
                                                                    strpos($item_text, '• Step 8 - Submission of the Revised Proposal Manuscript to the School President') !== false ||
                                                                    strpos($item_text, '• Step 9 - Submission of the Revised Proposal Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                                    strpos($item_text, '• Step 10 - Submission of:') !== false ||
                                                                    strpos($item_text, '• Step 11 - Submission of the Approved Proposal Manuscript to the Research Teacher/ Instructor') !== false ||
                                                                    preg_match('/^\s+/', $item['text'])
                                                                );
                                                                
                                                                if ($is_sub_item): ?>
                                                                    <!-- White bullet for sub-items -->
                                                                    <div class="item-bullet sub-item">
                                                                        <span class="bullet-point white-bullet">○</span>
                                                                    </div>
                                                                <?php elseif ($header['title'] === 'Phase 2: Pre-Proposal (PREPARATION)'): ?>
                                                                    <!-- Bullet for Phase 2: Pre-Proposal (PREPARATION) main items -->
                                                                    <div class="item-bullet">
                                                                        <span class="bullet-point">•</span>
                                                                    </div>
                                                                <?php else: ?>
                                                                    <!-- Checkbox for other main items -->
                                                                    <div class="item-checkbox">
                                                                        <label class="custom-checkbox">
                                                                            <input type="checkbox" 
                                                                                   data-item-id="<?php echo $item['id']; ?>"
                                                                                   <?php echo $item['is_completed'] ? 'checked' : ''; ?>>
                                                                            <span class="checkmark"></span>
                                                                        </label>
                                                                    </div>
                                                                <?php endif; ?>
                                                                
                                                                <div class="item-content">
                                                                    <div class="item-text">
                                                                        <?php echo htmlspecialchars($item['text']); ?>
                                                                    </div>
                                                                    <?php if ($item['completed_at']): ?>
                                                                        <div class="item-date">
                                                                            <i class="fas fa-check-circle"></i>
                                                                            Completed: <?php echo date('M j, Y \\a\\t g:i A', strtotime($item['completed_at'])); ?>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                </div>
                                                                <div class="item-controls">
                                                                    <button class="btn btn-sm btn-outline-primary edit-item" data-item-id="<?php echo $item['id']; ?>">
                                                                        <i class="fas fa-edit"></i>
                                                                    </button>
                                                                    <button class="btn btn-sm btn-outline-danger delete-item" data-item-id="<?php echo $item['id']; ?>">
                                                                        <i class="fas fa-trash"></i>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <div class="empty-phase">
                                                            <p class="text-muted"><i class="fas fa-info-circle me-2"></i>No checklist items added for this phase yet.</p>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Research 2 Section -->
                            <?php if (!empty($research2_headers)): ?>
                                <div class="research-section mb-5">
                                    <div class="research-section-header">
                                        <h4 class="research-section-title research2-title">
                                            <i class="fas fa-microscope me-2"></i>RESEARCH 2 Checklist
                                        </h4>
                                    </div>
                                    <div class="research-content">
                                        <?php foreach ($research2_headers as $header_id => $header): ?>
                                            <div class="phase-section mb-4 research2-phase">
                                                <div class="phase-header">
                                                    <h5 class="phase-title">
                                                        <i class="fas fa-list me-2"></i>
                                                        <?php echo htmlspecialchars($header['title']); ?>
                                                    </h5>
                                                    <div class="header-controls">
                                                        <button class="btn btn-sm btn-outline-primary edit-header-btn me-1" 
                                                                data-header-id="<?php echo $header_id; ?>" 
                                                                data-header-title="<?php echo htmlspecialchars($header['title']); ?>"
                                                                title="Edit Header">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-danger delete-header-btn me-2" 
                                                                data-header-id="<?php echo $header_id; ?>" 
                                                                data-header-title="<?php echo htmlspecialchars($header['title']); ?>"
                                                                title="Delete Header">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-success add-item-btn" 
                                                                data-header-id="<?php echo $header_id; ?>" 
                                                                data-group-id="<?php echo $selected_group_id; ?>">
                                                            <i class="fas fa-plus me-1"></i>Add Item
                                                        </button>
                                                    </div>
                                                </div>
                                                
                                                <div class="checklist-items">
                                                    <?php if (!empty($header['items'])): ?>
                                                        <?php foreach ($header['items'] as $item): ?>
                                                            <div class="checklist-item <?php echo $item['is_completed'] ? 'completed' : ''; ?>">
                                                                <?php 
                                                                // Check if this is a sub-item
                                                                $item_text = trim($item['text']);
                                                                $is_sub_item = (
                                                                    strpos($item_text, 'Step ') === 0 || 
                                                                    strpos($item_text, 'o ') === 0 ||
                                                                    strpos($item_text, '○ ') === 0 ||
                                                                    strpos($item_text, '◦ ') === 0 ||
                                                                    strpos($item_text, 'Certificates') === 0 ||
                                                                    strpos($item_text, 'Forms') === 0 ||
                                                                    strpos($item_text, 'Approved Proposal') === 0 ||
                                                                    // Add specific step patterns to force bullet points
                                                                    strpos($item_text, 'Step 1 - Submission of the Revised Final Manuscript to the Adviser') !== false ||
                                                                    strpos($item_text, 'Step 2 - Submission of the Revised Final Manuscript to the Department Research Coordinator') !== false ||
                                                                    strpos($item_text, 'Step 3 - Ethics Compliance (Research Ethics Committee)') !== false ||
                                                                    strpos($item_text, 'Step 4 - Literature Compliance (Head Library Services)') !== false ||
                                                                    strpos($item_text, 'Step 5 - Submission of the Revised Final Manuscript to the Panelists') !== false ||
                                                                    strpos($item_text, 'Step 6 - Submission of the Revised Final Manuscript to the Dean/Principal') !== false ||
                                                                    strpos($item_text, 'Step 7 - Submission of the Revised Final Manuscript to the VPAA') !== false ||
                                                                    strpos($item_text, 'Step 8 - Submission of the Revised Final Manuscript to the School President') !== false ||
                                                                    strpos($item_text, 'Step 9 - Submission of the Revised Final Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                                    strpos($item_text, 'Step 10 - Submission of:') !== false ||
                                                                    strpos($item_text, 'Step 11 - Submission of the Approved Final Manuscript to the Research Teacher/ Instructor') !== false ||
                                                                    preg_match('/^\s+/', $item['text'])
                                                                );
                                                                
                                                                if ($is_sub_item): ?>
                                                                    <!-- White bullet for sub-items -->
                                                                    <div class="item-bullet sub-item">
                                                                        <span class="bullet-point white-bullet">○</span>
                                                                    </div>
                                                                <?php else: ?>
                                                                    <!-- Checkbox for main items -->
                                                                    <div class="item-checkbox">
                                                                        <label class="custom-checkbox">
                                                                            <input type="checkbox" 
                                                                                   data-item-id="<?php echo $item['id']; ?>"
                                                                                   <?php echo $item['is_completed'] ? 'checked' : ''; ?>>
                                                                            <span class="checkmark"></span>
                                                                        </label>
                                                                    </div>
                                                                <?php endif; ?>
                                                                
                                                                <div class="item-content">
                                                                    <div class="item-text">
                                                                        <?php echo htmlspecialchars($item['text']); ?>
                                                                    </div>
                                                                    <?php if ($item['completed_at']): ?>
                                                                        <div class="item-date">
                                                                            <i class="fas fa-check-circle"></i>
                                                                            Completed: <?php echo date('M j, Y \\a\\t g:i A', strtotime($item['completed_at'])); ?>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                </div>
                                                                <div class="item-controls">
                                                                    <button class="btn btn-sm btn-outline-primary edit-item" data-item-id="<?php echo $item['id']; ?>">
                                                                        <i class="fas fa-edit"></i>
                                                                    </button>
                                                                    <button class="btn btn-sm btn-outline-danger delete-item" data-item-id="<?php echo $item['id']; ?>">
                                                                        <i class="fas fa-trash"></i>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <div class="empty-phase">
                                                            <p class="text-muted"><i class="fas fa-info-circle me-2"></i>No checklist items added for this phase yet.</p>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Custom Headers Section -->
                            <?php if (!empty($custom_headers)): ?>
                                <div class="research-section mb-5">
                                    <div class="research-section-header">
                                        <h4 class="research-section-title custom-title">
                                            <i class="fas fa-cogs me-2"></i>Custom Headers
                                        </h4>
                                    </div>
                                    <div class="research-content">
                                        <?php foreach ($custom_headers as $header_id => $header): ?>
                                            <div class="phase-section mb-4 custom-phase">
                                                <div class="phase-header">
                                                    <h5 class="phase-title">
                                                        <i class="fas fa-list me-2"></i>
                                                        <?php echo htmlspecialchars($header['title']); ?>
                                                    </h5>
                                                    <div class="header-controls">
                                                        <button class="btn btn-sm btn-outline-primary edit-header-btn me-1" 
                                                                data-header-id="<?php echo $header_id; ?>" 
                                                                data-header-title="<?php echo htmlspecialchars($header['title']); ?>"
                                                                title="Edit Header">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-danger delete-header-btn me-2" 
                                                                data-header-id="<?php echo $header_id; ?>" 
                                                                data-header-title="<?php echo htmlspecialchars($header['title']); ?>"
                                                                title="Delete Header">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-success add-item-btn" 
                                                                data-header-id="<?php echo $header_id; ?>" 
                                                                data-group-id="<?php echo $selected_group_id; ?>">
                                                            <i class="fas fa-plus me-1"></i>Add Item
                                                        </button>
                                                    </div>
                                                </div>
                                                
                                                <div class="checklist-items">
                                                    <?php if (!empty($header['items'])): ?>
                                                        <?php foreach ($header['items'] as $item): ?>
                                                            <div class="checklist-item <?php echo $item['is_completed'] ? 'completed' : ''; ?>">
                                                                <?php 
                                                                // Check if this is a sub-item (starts with "Step", "o", or has specific patterns)
                                                                $item_text = trim($item['text']);
                                                                $is_sub_item = (
                                                                    strpos($item_text, 'Step ') === 0 || 
                                                                    strpos($item_text, 'o ') === 0 ||
                                                                    strpos($item_text, '○ ') === 0 ||
                                                                    strpos($item_text, '◦ ') === 0 ||
                                                                    strpos($item_text, 'Certificates') === 0 ||
                                                                    strpos($item_text, 'Forms') === 0 ||
                                                                    strpos($item_text, 'Approved Proposal') === 0 ||
                                                                    // Add specific step patterns to force bullet points
                                                                    strpos($item_text, '• Step 1 - Submission of the Revised Proposal Manuscript to the Adviser') !== false ||
                                                                    strpos($item_text, '• Step 2 - Submission of the Revised Proposal Manuscript to the Department Research Coordinator') !== false ||
                                                                    strpos($item_text, '• Step 3 - Ethics Compliance (Research Ethics Committee)') !== false ||
                                                                    strpos($item_text, '• Step 4 - Literature Compliance (Head Library Services)') !== false ||
                                                                    strpos($item_text, '• Step 5 - Submission of the Revised Proposal Manuscript to the Panelists') !== false ||
                                                                    strpos($item_text, '• Step 6 - Submission of the Revised Proposal Manuscript to the Dean/Principal') !== false ||
                                                                    strpos($item_text, '• Step 7 - Submission of the Revised Proposal Manuscript to the VPAA') !== false ||
                                                                    strpos($item_text, '• Step 8 - Submission of the Revised Proposal Manuscript to the School President') !== false ||
                                                                    strpos($item_text, '• Step 9 - Submission of the Revised Proposal Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                                    strpos($item_text, '• Step 10 - Submission of:') !== false ||
                                                                    strpos($item_text, 'Step 1 - Submission of the Revised Final Manuscript to the Adviser') !== false ||
                                                                    strpos($item_text, 'Step 2 - Submission of the Revised Final Manuscript to the Department Research Coordinator') !== false ||
                                                                    strpos($item_text, 'Step 3 - Ethics Compliance (Research Ethics Committee)') !== false ||
                                                                    strpos($item_text, 'Step 4 - Literature Compliance (Head Library Services)') !== false ||
                                                                    strpos($item_text, 'Step 5 - Submission of the Revised Final Manuscript to the Panelists') !== false ||
                                                                    strpos($item_text, 'Step 6 - Submission of the Revised Final Manuscript to the Dean/Principal') !== false ||
                                                                    strpos($item_text, 'Step 7 - Submission of the Revised Final Manuscript to the VPAA') !== false ||
                                                                    strpos($item_text, 'Step 8 - Submission of the Revised Final Manuscript to the School President') !== false ||
                                                                    strpos($item_text, 'Step 9 - Submission of the Revised Final Manuscript for Technology-Based Quality Assurance Test (RENID)') !== false ||
                                                                    strpos($item_text, 'Step 10 - Submission of:') !== false ||
                                                                    strpos($item_text, 'Step 11 - Submission of the Approved Final Manuscript to the Research Teacher/ Instructor') !== false ||
                                                                    preg_match('/^\s+/', $item['text']) // Indented items
                                                                );
                                                                
                                                                if ($is_sub_item): ?>
                                                                    <!-- White bullet for sub-items -->
                                                                    <div class="item-bullet sub-item">
                                                                        <span class="bullet-point white-bullet">○</span>
                                                                    </div>
                                                                <?php else: ?>
                                                                    <!-- Checkbox for main items -->
                                                                    <div class="item-checkbox">
                                                                        <label class="custom-checkbox">
                                                                            <input type="checkbox" 
                                                                                   data-item-id="<?php echo $item['id']; ?>"
                                                                                   <?php echo $item['is_completed'] ? 'checked' : ''; ?>>
                                                                            <span class="checkmark"></span>
                                                                        </label>
                                                                    </div>
                                                                <?php endif; ?>
                                                                <div class="item-content">
                                                                    <div class="item-text">
                                                                        <?php echo htmlspecialchars($item['text']); ?>
                                                                    </div>
                                                                    <?php if ($item['completed_at']): ?>
                                                                        <div class="item-date">
                                                                            <i class="fas fa-check-circle"></i>
                                                                            Completed: <?php echo date('M j, Y \\a\\t g:i A', strtotime($item['completed_at'])); ?>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                </div>
                                                                <div class="item-controls">
                                                                    <button class="btn btn-sm btn-outline-primary edit-item" data-item-id="<?php echo $item['id']; ?>">
                                                                        <i class="fas fa-edit"></i>
                                                                    </button>
                                                                    <button class="btn btn-sm btn-outline-danger delete-item" data-item-id="<?php echo $item['id']; ?>">
                                                                        <i class="fas fa-trash"></i>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <div class="empty-phase">
                                                            <p class="text-muted"><i class="fas fa-info-circle me-2"></i>No checklist items added for this phase yet.</p>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                                <h5 class="text-muted">No Checklist Created</h5>
                                <p class="text-muted">Use the template sections below to create a checklist for this group.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($selected_group_id): ?>
                    <div class="row research-template-row mt-5">
                        <!-- Research 1 Column -->
                        <div class="col-md-6">
                            <div class="card h-100">
                                <div class="card-header bg-primary text-white">
                                    <h5 class="mb-0"><i class="fas fa-flask me-2"></i>RESEARCH 1 Templates</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="save_template">
                                        <input type="hidden" name="group_id" value="<?php echo $selected_group_id; ?>">
                                        <input type="hidden" name="research_type" value="RESEARCH 1">
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Research 1 Phases:</label>
                                            <div class="research-phases">
                                                <?php foreach ($predefined_templates['RESEARCH 1'] as $phase_name => $items): ?>
                                                    <div class="phase-preview mb-3 p-3 border rounded">
                                                        <h6 class="text-primary mb-2"><?php echo htmlspecialchars($phase_name); ?></h6>
                                                        <ul class="list-unstyled mb-0">
                                                            <?php foreach ($items as $item): ?>
                                                                <li class="mb-1"><i class="fas fa-check-circle text-success me-2"></i><?php echo htmlspecialchars($item); ?></li>
                                                            <?php endforeach; ?>
                                                        </ul>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        
                                        <p class="text-info">Note: Applying this will add to any existing checklist items.</p>
                                        <button type="submit" class="btn btn-primary w-100">
                                            <i class="fas fa-save me-2"></i>Apply RESEARCH 1 Checklist
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Research 2 Column -->
                        <div class="col-md-6">
                            <div class="card h-100">
                                <div class="card-header bg-success text-white">
                                    <h5 class="mb-0"><i class="fas fa-microscope me-2"></i>RESEARCH 2 Templates</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="save_template">
                                        <input type="hidden" name="group_id" value="<?php echo $selected_group_id; ?>">
                                        <input type="hidden" name="research_type" value="RESEARCH 2">
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Research 2 Phases:</label>
                                            <div class="research-phases">
                                                <?php foreach ($predefined_templates['RESEARCH 2'] as $phase_name => $items): ?>
                                                    <div class="phase-preview mb-3 p-3 border rounded">
                                                        <h6 class="text-success mb-2"><?php echo htmlspecialchars($phase_name); ?></h6>
                                                        <ul class="list-unstyled mb-0">
                                                            <?php foreach ($items as $item): ?>
                                                                <li class="mb-1"><i class="fas fa-check-circle text-success me-2"></i><?php echo htmlspecialchars($item); ?></li>
                                                            <?php endforeach; ?>
                                                        </ul>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        
                                        <p class="text-info">Note: Applying this will add to any existing checklist items.</p>
                                        <button type="submit" class="btn btn-success w-100">
                                            <i class="fas fa-save me-2"></i>Apply RESEARCH 2 Checklist
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                   

                            <script>
                const templates = <?php echo json_encode($predefined_templates); ?>;
                
                document.getElementById('template_select').addEventListener('change', function() {
                    const templateName = this.value;
                    const previewDiv = document.getElementById('template_preview');
                    const previewItems = document.getElementById('preview_items');
                    
                    if (templateName && templates[templateName]) {
                        const items = templates[templateName];
                        let html = '<ul class="list-unstyled mb-0">';
                        
                        items.forEach(item => {
                            html += `<li class="mb-1"><i class="fas fa-check-circle text-success me-2"></i>${item}</li>`;
                        });
                        
                        html += '</ul>';
                        previewItems.innerHTML = html;
                        previewDiv.style.display = 'block';
                    } else {
                        previewDiv.style.display = 'none';
                    }
                });
            </script>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle checkbox changes
        document.addEventListener('DOMContentLoaded', function() {
            const checkboxes = document.querySelectorAll('input[type="checkbox"][data-item-id]');
            
            checkboxes.forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    const itemId = this.getAttribute('data-item-id');
                    const isCompleted = this.checked;
                    
                    // Send AJAX request
                    fetch('', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `action=toggle&item_id=${itemId}&is_completed=${isCompleted}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Update the UI
                            const checklistItem = this.closest('.checklist-item');
                            const itemContent = checklistItem.querySelector('.item-content');
                            
                            if (isCompleted) {
                                checklistItem.classList.add('completed');
                                
                                // Add completion date
                                let dateDiv = itemContent.querySelector('.item-date');
                                if (!dateDiv) {
                                    dateDiv = document.createElement('div');
                                    dateDiv.className = 'item-date';
                                    itemContent.appendChild(dateDiv);
                                }
                                
                                const completedDate = new Date(data.completed_at);
                                dateDiv.innerHTML = `<i class="fas fa-check-circle"></i> Completed: ${completedDate.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })} at ${completedDate.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}`;
                            } else {
                                checklistItem.classList.remove('completed');
                                
                                // Remove completion date
                                const dateDiv = itemContent.querySelector('.item-date');
                                if (dateDiv) {
                                    dateDiv.remove();
                                }
                            }
                            
                            // Update progress
                            updateProgress();
                        } else {
                            // Revert checkbox state on error
                            this.checked = !isCompleted;
                            alert('Error updating checklist item. Please try again.');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        // Revert checkbox state on error
                        this.checked = !isCompleted;
                        alert('Network error. Please try again.');
                    });
                });
            });
        });
        
        function updateProgress() {
            const totalItems = document.querySelectorAll('input[type="checkbox"][data-item-id]').length;
            const completedItems = document.querySelectorAll('input[type="checkbox"][data-item-id]:checked').length;
            const percentage = totalItems > 0 ? Math.round((completedItems / totalItems) * 100) : 0;
            
            // Update progress bar
            const progressBar = document.querySelector('.progress-bar');
            if (progressBar) {
                progressBar.style.width = percentage + '%';
            }
            
            // Update progress text
            const progressStats = document.querySelector('.progress-stats span');
            if (progressStats) {
                progressStats.innerHTML = `<strong>${completedItems}</strong> of <strong>${totalItems}</strong> completed`;
            }
            
            // Update percentage badge
            const percentageBadge = document.querySelector('.progress-stats .badge');
            if (percentageBadge) {
                percentageBadge.textContent = percentage + '%';
            }
        }
    </script>

    <script>
        // Template preview functionality
        document.addEventListener('DOMContentLoaded', function() {
            const templateSelect = document.getElementById('template_select');
            const templatePreview = document.getElementById('template_preview');
            const previewItems = document.getElementById('preview_items');
            
            const templates = <?php echo json_encode($predefined_templates); ?>;
            
            templateSelect.addEventListener('change', function() {
                const selectedTemplate = this.value;
                
                if (selectedTemplate && templates[selectedTemplate]) {
                    const items = templates[selectedTemplate];
                    let previewHtml = '<h6 class="mb-2">' + selectedTemplate + '</h6>';
                    previewHtml += '<ul class="list-unstyled mb-0">';
                    
                    items.forEach(function(item) {
                        previewHtml += '<li class="mb-1"><i class="fas fa-check-circle text-success me-2"></i>' + item + '</li>';
                    });
                    
                    previewHtml += '</ul>';
                    previewItems.innerHTML = previewHtml;
                    templatePreview.style.display = 'block';
                } else {
                    templatePreview.style.display = 'none';
                }
            });
        });
        
        // Handle edit and delete item functionality
        document.addEventListener('click', function(e) {
            if (e.target.closest('.edit-item')) {
                const button = e.target.closest('.edit-item');
                const itemId = button.getAttribute('data-item-id');
                const itemText = button.closest('.checklist-item').querySelector('.item-text');
                const currentText = itemText.textContent.trim();
                
                const newText = prompt('Edit item text:', currentText);
                if (newText && newText !== currentText) {
                    fetch('', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `action=edit_item&item_id=${itemId}&item_text=${encodeURIComponent(newText)}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            itemText.textContent = data.new_text;
                        } else {
                            alert('Error updating item. Please try again.');
                        }
                    });
                }
            }
            
            // Handle delete item
            if (e.target.closest('.delete-item')) {
                const button = e.target.closest('.delete-item');
                const itemId = button.getAttribute('data-item-id');
                
                if (confirm('Are you sure you want to delete this item?')) {
                    fetch('', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `action=delete_item&item_id=${itemId}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            button.closest('.checklist-item').remove();
                            updateProgress();
                        } else {
                            alert('Error deleting item. Please try again.');
                        }
                    });
                }
            }
        });

        // Header Management JavaScript
        const groupId = <?php echo json_encode($selected_group_id); ?>;

        // Add item functionality
        document.addEventListener('click', function(e) {
            if (e.target.closest('.add-item-btn')) {
                const button = e.target.closest('.add-item-btn');
                const headerId = button.getAttribute('data-header-id');
                const groupId = button.getAttribute('data-group-id');
                
                const itemText = prompt('Enter new checklist item:');
                if (itemText && itemText.trim()) {
                    fetch('', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `action=add_item&header_id=${headerId}&group_id=${groupId}&item_text=${encodeURIComponent(itemText.trim())}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            location.reload(); // Refresh to show new item
                        } else {
                            alert('Error adding item. Please try again.');
                        }
                    });
                }
            }
        });

        // Add new header
        document.getElementById('add_header_btn')?.addEventListener('click', function() {
            const headerTitle = document.getElementById('new_header_title').value.trim();
            
            if (!headerTitle) {
                alert('Please enter a header title.');
                return;
            }
            
            if (!groupId) {
                alert('Please select a research group first.');
                return;
            }
            
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=add_header&group_id=${groupId}&header_title=${encodeURIComponent(headerTitle)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Refresh the page to show the new header
                    window.location.reload();
                } else {
                    alert('Error adding header. Please try again.');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error adding header. Please try again.');
            });
        });

        // Delete header
        document.addEventListener('click', function(e) {
            if (e.target.closest('.delete-header-btn')) {
                const btn = e.target.closest('.delete-header-btn');
                const headerId = btn.dataset.headerId;
                const headerTitle = btn.dataset.headerTitle;
                
                if (confirm(`Are you sure you want to delete the header "${headerTitle}"? This will also delete all items in this header.`)) {
                    fetch(window.location.href, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `action=delete_header&header_id=${headerId}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Show success message if provided
                            if (data.message) {
                                alert(data.message);
                            }
                            // Refresh the page to reflect changes
                            window.location.reload();
                        } else {
                            // Show the specific error message
                            const errorMsg = data.error || 'Error deleting header. Please try again.';
                            alert('Error: ' + errorMsg);
                            console.error('Delete header error:', data);
                        }
                    })
                    .catch(error => {
                        console.error('Network error:', error);
                        alert('Network error occurred. Please check your connection and try again.');
                    });
                }
            }
        });

        // Edit header title
        document.addEventListener('click', function(e) {
            if (e.target.closest('.edit-header-btn')) {
                const btn = e.target.closest('.edit-header-btn');
                const headerId = btn.dataset.headerId;
                const currentTitle = btn.dataset.headerTitle;
                
                const newTitle = prompt('Enter new header title:', currentTitle);
                
                if (newTitle && newTitle.trim() && newTitle.trim() !== currentTitle) {
                    fetch(window.location.href, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `action=edit_header&header_id=${headerId}&header_title=${encodeURIComponent(newTitle.trim())}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Refresh the page to reflect changes
                            window.location.reload();
                        } else {
                            alert('Error updating header title. Please try again.');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Error updating header title. Please try again.');
                    });
                }
            }
        });

        // Allow Enter key to add header
        document.getElementById('new_header_title')?.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                document.getElementById('add_header_btn').click();
            }
        });
    </script>
</body>
</html>
