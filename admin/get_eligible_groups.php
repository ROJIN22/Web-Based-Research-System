<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

require_once('../db/database.php');

header('Content-Type: application/json');

try {
    $input = json_decode(file_get_contents('php://input'), true);
    $defense_type = $input['defense_type'] ?? '';
    
    if (empty($defense_type)) {
        echo json_encode(['error' => 'Defense type is required']);
        exit;
    }
    
    $query = "
        SELECT DISTINCT rg.id, rg.group_name, rg.research_title, 
               u.full_name as advisor_name, u.id as advisor_id,
               d.id as department_id, d.name as department_name,
               rg.created_at,
               title_dates.first_title_submission,
               doc_dates.first_document_submission,
               CASE 
                   WHEN (doc_count.total_docs > 0 AND title_count.total_titles >= 5) THEN 1
                   WHEN title_count.total_titles >= 5 THEN 2
                   WHEN doc_count.total_docs > 0 THEN 3
                   ELSE 4
               END as priority_order,
               COALESCE(doc_count.total_docs, 0) as document_count,
               COALESCE(title_count.total_titles, 0) as title_count
        FROM research_groups rg
        LEFT JOIN users u ON rg.advisor_id = u.id
        LEFT JOIN departments d ON rg.department_id = d.id
        LEFT JOIN (
            SELECT group_id, MIN(created_at) as first_title_submission
            FROM student_title_submissions 
            WHERE approval_status IN ('pending', 'coordinator_approved', 'coordinator_rejected')
            GROUP BY group_id
        ) title_dates ON rg.id = title_dates.group_id
        LEFT JOIN (
            SELECT group_id, MIN(created_at) as first_document_submission
            FROM documents 
            WHERE status IN ('pending', 'approved', 'pending_advisor_review', 'advisor_approved', 'pending_coordinator_review', 'coordinator_approved')
            GROUP BY group_id
        ) doc_dates ON rg.id = doc_dates.group_id
        LEFT JOIN (
            SELECT group_id, COUNT(*) as total_docs
            FROM documents 
            WHERE status IN ('pending', 'approved', 'pending_advisor_review', 'advisor_approved', 'pending_coordinator_review', 'coordinator_approved')
            GROUP BY group_id
        ) doc_count ON rg.id = doc_count.group_id
        LEFT JOIN (
            SELECT group_id, COUNT(*) as total_titles
            FROM student_title_submissions
            WHERE approval_status IN ('pending', 'coordinator_approved', 'coordinator_rejected')
            GROUP BY group_id
        ) title_count ON rg.id = title_count.group_id
        WHERE (rg.status != 'deleted' OR rg.status IS NULL)
    ";
    
    // Add specific conditions based on defense type
    if ($defense_type === 'all') {
        // For 'all': Show all groups except those that are deleted, but still exclude completed Title Hearing groups
        $query .= " AND rg.id NOT IN (
            SELECT DISTINCT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'title_hearing' 
            AND status = 'completed'
            AND defense_result = 'Passed'
        )";
    } elseif ($defense_type === 'title_hearing') {
        // For Title Hearing: Show groups that haven't been scheduled for Title Hearing yet and haven't completed it
        $query .= " AND rg.id NOT IN (
            SELECT DISTINCT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'title_hearing' 
            AND status IN ('pending', 'scheduled')
        )
        AND rg.id NOT IN (
            SELECT DISTINCT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'title_hearing' 
            AND status = 'completed'
            AND defense_result = 'Passed'
        )";
    } elseif ($defense_type === 'proposal') {
        // For Proposal: Show groups that have passed Title Hearing but haven't been scheduled for Proposal yet
        // AND exclude groups that have already passed their Proposal defense
        $query .= " AND rg.id IN (
            SELECT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'title_hearing' 
            AND defense_result = 'Passed'
        )
        AND rg.id NOT IN (
            SELECT DISTINCT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'proposal' 
            AND status IN ('pending', 'scheduled')
        )
        AND rg.id NOT IN (
            SELECT DISTINCT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'proposal' 
            AND defense_result = 'Passed'
        )";
    } elseif ($defense_type === 'final') {
        // For Final Oral: Show groups that have passed Proposal but haven't been scheduled for Final yet
        $query .= " AND rg.id IN (
            SELECT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'proposal' 
            AND defense_result = 'Passed'
        )
        AND rg.id NOT IN (
            SELECT DISTINCT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'final' 
            AND status IN ('pending', 'scheduled')
        )";
    }
    
    $query .= " ORDER BY 
        priority_order ASC,
        CASE 
            WHEN title_dates.first_title_submission IS NOT NULL AND doc_dates.first_document_submission IS NOT NULL 
            THEN LEAST(title_dates.first_title_submission, doc_dates.first_document_submission)
            WHEN title_dates.first_title_submission IS NOT NULL 
            THEN title_dates.first_title_submission
            WHEN doc_dates.first_document_submission IS NOT NULL 
            THEN doc_dates.first_document_submission
            ELSE rg.created_at
        END ASC,
        rg.group_name ASC
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'groups' => $groups]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?>