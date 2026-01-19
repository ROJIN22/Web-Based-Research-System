<?php
// Prevent any output before JSON
ob_start();
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Clear any output buffer and set JSON header
ob_end_clean();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    try {
        // Validate required fields
        $required_fields = ['id', 'group_id', 'defense_type', 'defense_date', 'defense_time', 'venue'];
        foreach ($required_fields as $field) {
            if (empty($_POST[$field])) {
                throw new Exception("Missing required field: $field");
            }
        }

        // Validate Phase completion based on defense type before updating schedule
        $defense_type = $_POST['defense_type'];
        $required_phases = [];
        
        if ($defense_type === 'title_hearing') {
            $required_phases = ['%Phase 1%Title Hearing%'];
        } elseif ($defense_type === 'proposal_defense') {
            $required_phases = ['%Phase 1%Title Hearing%', '%Phase 2%Proposal%'];
        } elseif ($defense_type === 'final_defense') {
            $required_phases = ['%Phase 1%Title Hearing%', '%Phase 2%Proposal%', '%Phase 4%Final Oral Defense%'];
        } else {
            // For backward compatibility, check Phase 1 by default
            $required_phases = ['%Phase 1%Title Hearing%'];
        }
        
        $incomplete_phases = [];
        
        foreach ($required_phases as $phase_pattern) {
            $stmt = $conn->prepare("
                SELECT h.id, h.header_title,
                       COUNT(ci.id) as total_items,
                       COUNT(CASE WHEN ci.is_completed = 1 THEN 1 END) as completed_items
                FROM checklist_multiple_headers h
                LEFT JOIN checklist_items ci ON h.id = ci.header_id
                WHERE h.group_id = ? AND h.header_title LIKE ?
                GROUP BY h.id, h.header_title
            ");
            $stmt->execute([$_POST['group_id'], $phase_pattern]);
            $phase_data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($phase_data) {
                $total_items = (int)$phase_data['total_items'];
                $completed_items = (int)$phase_data['completed_items'];
                
                // Phase must be fully completed before updating schedule
                if ($total_items > 0 && $completed_items !== $total_items) {
                    $incomplete_phases[] = $phase_data['header_title'] . " ({$completed_items}/{$total_items} items completed)";
                }
            }
        }
        
        if (!empty($incomplete_phases)) {
            $phase_list = implode(', ', $incomplete_phases);
            $defense_type_text = '';
            
            if ($defense_type === 'title_hearing') {
                $defense_type_text = 'Title Hearing';
            } elseif ($defense_type === 'proposal_defense') {
                $defense_type_text = 'Proposal Defense';
            } elseif ($defense_type === 'final_defense') {
                $defense_type_text = 'Final Oral Defense';
            }
            
            throw new Exception("Cannot update {$defense_type_text} schedule: Required checklist phases must be fully completed. Incomplete phases: {$phase_list}. Please ensure all requirements are verified and marked as complete.");
        }

        // Validate date format
        $defense_date = $_POST['defense_date'];
        if (!DateTime::createFromFormat('Y-m-d', $defense_date)) {
            throw new Exception("Invalid date format");
        }

        // Validate time format - Enhanced validation
        $defense_time = trim($_POST['defense_time']);
        
        // Try multiple time formats to be more flexible
        $time_formats = ['H:i', 'H:i:s', 'g:i A', 'g:i a', 'h:i A', 'h:i a'];
        $valid_time = false;
        $formatted_time = null;
        
        foreach ($time_formats as $format) {
            $time_obj = DateTime::createFromFormat($format, $defense_time);
            if ($time_obj !== false) {
                $formatted_time = $time_obj->format('H:i'); // Convert to 24-hour format for database
                $valid_time = true;
                break;
            }
        }
        
        // If none of the formats work, try strtotime as fallback
        if (!$valid_time) {
            $timestamp = strtotime($defense_time);
            if ($timestamp !== false) {
                $formatted_time = date('g:i A', $timestamp);
                $valid_time = true;
            }
        }
        
        if (!$valid_time) {
            throw new Exception("Invalid time format. Please use HH:MM format (e.g., 14:30 or 2:30 PM)");
        }

        // Start transaction
        $conn->beginTransaction();

        // Prepare the UPDATE statement (this was missing!)
        $update_stmt = $conn->prepare("
            UPDATE defense_schedules 
            SET group_id = ?, defense_type = ?, defense_date = ?, defense_time = ?, venue = ?, notes = ?
            WHERE id = ?
        ");

        // Use $formatted_time instead of $defense_time in the database update
        $result = $update_stmt->execute([
            $_POST['group_id'],
            $_POST['defense_type'],
            $defense_date,
            $formatted_time, // Use the formatted time
            trim($_POST['venue']),
            $_POST['notes'] ?? null,
            $_POST['id']
        ]);

        if (!$result) {
            throw new Exception("Failed to update defense schedule");
        }

        // Delete existing panel assignments
        $delete_stmt = $conn->prepare("DELETE FROM panel_assignments WHERE defense_id = ?");
        $delete_stmt->execute([$_POST['id']]);

        // Insert new panel assignments
        if (isset($_POST['panelists']) && is_array($_POST['panelists']) && !empty($_POST['panelists'])) {
            $insert_stmt = $conn->prepare("
                INSERT INTO panel_assignments (defense_id, panelist_id) 
                VALUES (?, ?)
            ");
            
            foreach ($_POST['panelists'] as $panelist_id) {
                // Validate panelist exists
                $panelist_check = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'panelist'");
                $panelist_check->execute([$panelist_id]);
                if (!$panelist_check->fetch()) {
                    throw new Exception("Invalid panelist ID: $panelist_id");
                }
                
                $insert_stmt->execute([$_POST['id'], $panelist_id]);
            }
        }

        $conn->commit();
        
        // Log the update
        error_log("Defense schedule updated successfully. ID: " . $_POST['id'] . " by user: " . $_SESSION['user_id']);
        
        echo json_encode([
            'success' => true, 
            'message' => 'Defense schedule updated successfully',
            'defense_id' => $_POST['id']
        ]);
        
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log("Error updating defense schedule: " . $e->getMessage());
        echo json_encode([
            'success' => false, 
            'message' => 'Error updating defense schedule: ' . $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'success' => false, 
        'message' => 'Invalid request method or missing defense ID'
    ]);
}
?>