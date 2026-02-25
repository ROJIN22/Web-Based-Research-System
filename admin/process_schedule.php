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

// Clear any output buffer and set JSON header
ob_end_clean();
header('Content-Type: application/json');

try {
    // Validate required fields
    $required_fields = ['group_id', 'defense_type', 'defense_date', 'defense_time', 'venue'];
    foreach ($required_fields as $field) {
        if (!isset($_POST[$field]) || empty($_POST[$field])) {
            throw new Exception("Missing required field: $field");
        }
    }

    // Validate Phase completion based on defense type
    $defense_type = $_POST['defense_type'];
    $required_phases = [];
    
    if ($defense_type === 'title_hearing') {
        $required_phases = ['%Phase 1%Title Hearing%'];
    } elseif ($defense_type === 'proposal') {
        $required_phases = ['%Phase 1%Title Hearing%', '%Phase 3%Proposal%'];
    } elseif ($defense_type === 'final') {
        $required_phases = ['%Phase 1%Title Hearing%', '%Phase 3%Proposal%', '%Phase 4%Final Oral Defense%'];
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
            
            // Phase must be fully completed before scheduling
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
        
        throw new Exception("Cannot schedule {$defense_type_text}: Required checklist phases must be fully completed before scheduling. Incomplete phases: {$phase_list}. Please ensure all requirements are verified and marked as complete.");
    }

    // Check if group has submitted required documents
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total_docs,
               SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_docs,
               SUM(CASE WHEN status IN ('pending', 'pending_review') THEN 1 ELSE 0 END) as pending_docs
        FROM documents 
        WHERE group_id = ?
    ");
    $stmt->execute([$_POST['group_id']]);
    $doc_status = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Check document requirements only for non-title hearing defenses
    if ($_POST['defense_type'] !== 'title_hearing') {
        // Check if group has any documents submitted
        if ($doc_status['total_docs'] == 0) {
            throw new Exception("This group cannot be scheduled yet. No documents have been submitted. Please ensure the group submits their required documents before scheduling a defense.");
        }
        
        // Check if there are pending documents that need approval
        if ($doc_status['pending_docs'] > 0) {
            throw new Exception("This group cannot be scheduled yet. There are {$doc_status['pending_docs']} document(s) still pending review. Please review and approve all documents before scheduling a defense.");
        }
        
        // Check if group has at least one approved document
        if ($doc_status['approved_docs'] == 0) {
            throw new Exception("This group cannot be scheduled yet. No documents have been approved. At least one approved document is required before scheduling a defense.");
        }
    }
    // Title hearing defenses can be scheduled without document requirements

    // Check if a defense already exists for this group on the same date
    // $stmt = $conn->prepare("
    //     SELECT COUNT(*) as count 
    //     FROM defense_schedules 
    //     WHERE group_id = ? 
    //     AND defense_date = ? 
    //     AND defense_type = ?
    // ");
    // $stmt->execute([
    //     $_POST['group_id'],
    //     $_POST['defense_date'],
    //     $_POST['defense_type']
    // ]);
    // 
    // if ($stmt->fetch(PDO::FETCH_ASSOC)['count'] > 0) {
    //     throw new Exception("A defense schedule already exists for this group on the selected date");
    // }

    // Check if any panelist is already scheduled for another defense at the same time
    if (isset($_POST['panelists']) && is_array($_POST['panelists']) && !empty($_POST['panelists'])) {
        $stmt = $conn->prepare("
            SELECT DISTINCT u.full_name
            FROM defense_schedules ds
            JOIN panel_assignments pa ON ds.id = pa.defense_id
            JOIN users u ON pa.panelist_id = u.id
            WHERE ds.defense_date = ?
            AND ds.defense_time = ?
            AND pa.panelist_id IN (" . str_repeat('?,', count($_POST['panelists']) - 1) . "?)
        ");
        
        $params = array_merge([$_POST['defense_date'], $_POST['defense_time']], $_POST['panelists']);
        $stmt->execute($params);
        $conflicting_panelists = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (!empty($conflicting_panelists)) {
            throw new Exception("The following panelists are already scheduled for another defense at this time: " . implode(", ", $conflicting_panelists));
        }
    }

    // Start transaction
    $conn->beginTransaction();

    // Insert into defense_schedules table
    $stmt = $conn->prepare("
        INSERT INTO defense_schedules (
            group_id, defense_type, defense_date, defense_time, 
            venue, notes, created_at, status
        ) VALUES (?, ?, ?, ?, ?, ?, NOW(), 'pending')
    ");

    $stmt->execute([
        $_POST['group_id'],
        $_POST['defense_type'],
        $_POST['defense_date'],
        $_POST['defense_time'],
        $_POST['venue'],
        $_POST['notes'] ?? null
    ]);

    $defense_id = $conn->lastInsertId();

    // Insert panel assignments
    if (isset($_POST['panelists']) && is_array($_POST['panelists']) && !empty($_POST['panelists'])) {
        $stmt = $conn->prepare("
            INSERT INTO panel_assignments (defense_id, panelist_id)
            VALUES (?, ?)
        ");

        foreach ($_POST['panelists'] as $panelist_id) {
            $stmt->execute([$defense_id, $panelist_id]);
        }
    }

    // If notifications are enabled, create notifications
    if (isset($_POST['send_notifications']) && $_POST['send_notifications'] == 'on') {
        // Get group members
        $stmt = $conn->prepare("
            SELECT user_id 
            FROM group_members 
            WHERE group_id = ?
        ");
        $stmt->execute([$_POST['group_id']]);
        $group_members = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
        // Create notification for each group member and panelist
        $notification_recipients = array_merge($group_members, $_POST['panelists'] ?? []);
        
        if (!empty($notification_recipients)) {
            $stmt = $conn->prepare("
                INSERT INTO notifications (
                    user_id, type, message, defense_id, created_at, is_read
                ) VALUES (?, 'defense', ?, ?, NOW(), 0)
            ");
    
            // Format time to 12-hour format for notification
            $formatted_time = date('g:i A', strtotime($_POST['defense_time']));
            $message = "A " . ucfirst($_POST['defense_type']) . " defense has been scheduled for " . 
                      $_POST['defense_date'] . " at " . $formatted_time;
    
            foreach ($notification_recipients as $user_id) {
                $stmt->execute([$user_id, $message, $defense_id]);
            }
        }
    }

    // Commit transaction
    $conn->commit();

    // Update review deadlines for pending documents
    $review_deadline = date('Y-m-d H:i:s', strtotime($_POST['defense_date'] . ' -3 days'));
    $stmt = $conn->prepare("
        UPDATE documents 
        SET review_deadline = ? 
        WHERE group_id = ? 
        AND status IN ('pending', 'pending_review')
        AND (review_deadline = '0000-00-00 00:00:00' OR review_deadline IS NULL)
    ");
    $stmt->execute([$review_deadline, $_POST['group_id']]);

    // Update the research group stage based on defense type - ONLY for scheduling, not progression
    // Stage progression happens only when defense results are officially recorded as "Passed"
    $stage_mapping = [
        'title_hearing' => 'title_hearing'  // Only set to title_hearing when scheduled
        // Do not automatically progress to proposal/final stages during scheduling
    ];
    
    $new_stage = $stage_mapping[$_POST['defense_type']] ?? null;
    
    if ($new_stage) {
        $update_stmt = $conn->prepare("UPDATE research_groups SET stage = ? WHERE id = ?");
        $update_stmt->execute([$new_stage, $_POST['group_id']]);
    }
    
    // Special handling: If scheduling a title hearing for groups in TITLE_APPROVED_PENDING_SCHEDULE state,
    // update them to title_hearing stage
    if ($_POST['defense_type'] === 'title_hearing') {
        $check_stmt = $conn->prepare("SELECT stage FROM research_groups WHERE id = ?");
        $check_stmt->execute([$_POST['group_id']]);
        $current_stage = $check_stmt->fetchColumn();
        
        if ($current_stage === 'TITLE_APPROVED_PENDING_SCHEDULE') {
            $update_stmt = $conn->prepare("UPDATE research_groups SET stage = 'title_hearing' WHERE id = ?");
            $update_stmt->execute([$_POST['group_id']]);
        }
    }

    // Return success response
    echo json_encode([
        'success' => true,
        'message' => 'Defense schedule created successfully'
    ]);

} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    // Log the error
    error_log('Error in process_schedule.php: ' . $e->getMessage());

    // Return error response
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>