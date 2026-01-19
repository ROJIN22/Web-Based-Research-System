<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    exit(json_encode(['error' => 'Unauthorized']));
}

require_once('../db/database.php');

header('Content-Type: application/json');

$defense_type = $_GET['defense_type'] ?? '';

if (empty($defense_type)) {
    exit(json_encode(['error' => 'Defense type is required']));
}

try {
    // Fetch research groups with proper filtering based on defense type and submission order
    $stmt = $conn->prepare("
        SELECT rg.id, rg.group_name, rg.research_title, 
               u.full_name as advisor_name, u.id as advisor_id,
               d.id as department_id, d.name as department_name,
               title_submissions.earliest_title_date,
               manuscript_docs.earliest_manuscript_date,
               scanned_docs.earliest_scanned_date,
               COALESCE(doc_count.total_docs, 0) as document_count,
               COALESCE(title_count.total_titles, 0) as title_count
        FROM research_groups rg
        LEFT JOIN users u ON rg.advisor_id = u.id
        LEFT JOIN departments d ON rg.department_id = d.id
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
        LEFT JOIN (
            SELECT group_id, MIN(submission_date) as earliest_title_date
            FROM student_title_submissions
            WHERE approval_status IN ('pending', 'coordinator_approved', 'coordinator_rejected')
            GROUP BY group_id
        ) title_submissions ON rg.id = title_submissions.group_id
        LEFT JOIN (
            SELECT group_id, MIN(submission_date) as earliest_manuscript_date
            FROM documents 
            WHERE document_type = 'manuscript' 
            AND status IN ('pending', 'approved', 'pending_advisor_review', 'advisor_approved', 'pending_coordinator_review', 'coordinator_approved')
            GROUP BY group_id
        ) manuscript_docs ON rg.id = manuscript_docs.group_id
        LEFT JOIN (
            SELECT group_id, MIN(submission_date) as earliest_scanned_date
            FROM documents 
            WHERE document_type = 'scanned_document' 
            AND status IN ('pending', 'approved', 'pending_advisor_review', 'advisor_approved', 'pending_coordinator_review', 'coordinator_approved')
            GROUP BY group_id
        ) scanned_docs ON rg.id = scanned_docs.group_id
        LEFT JOIN defense_schedules ds ON rg.id = ds.group_id AND ds.defense_type = ?
        WHERE (rg.status != 'deleted' OR rg.status IS NULL)
        AND ds.id IS NULL  -- Exclude groups that already have defense schedules for this specific defense type
        AND rg.id NOT IN (
            -- Exclude groups that have completed Title Hearing defense when filtering for Title Hearing
            SELECT DISTINCT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'title_hearing' 
            AND status = 'completed'
            AND defense_result = 'Passed'
            AND ? = 'title_hearing'
        )
        AND rg.id NOT IN (
            -- Exclude groups that have passed Proposal defense when filtering for Proposal
            SELECT DISTINCT group_id 
            FROM defense_schedules 
            WHERE defense_type = 'proposal' 
            AND defense_result = 'Passed'
            AND ? = 'proposal'
        )
        AND (
            CASE 
                WHEN ? = 'title_hearing' THEN title_count.total_titles > 0
                WHEN ? = 'proposal' THEN (doc_count.total_docs > 0 OR manuscript_docs.earliest_manuscript_date IS NOT NULL)
                WHEN ? = 'final' THEN (doc_count.total_docs > 0 OR scanned_docs.earliest_scanned_date IS NOT NULL)
                ELSE FALSE
            END
        )
        ORDER BY 
            CASE 
                WHEN ? = 'title_hearing' AND title_submissions.earliest_title_date IS NOT NULL THEN 1
                WHEN ? = 'proposal' AND manuscript_docs.earliest_manuscript_date IS NOT NULL THEN 1
                WHEN ? = 'final' AND scanned_docs.earliest_scanned_date IS NOT NULL THEN 1
                ELSE 2
            END,
            CASE 
                WHEN ? = 'title_hearing' THEN title_submissions.earliest_title_date
                WHEN ? = 'proposal' THEN manuscript_docs.earliest_manuscript_date
                WHEN ? = 'final' THEN scanned_docs.earliest_scanned_date
                ELSE NULL
            END ASC,
            rg.group_name ASC
    ");
    
    $stmt->execute([
        $defense_type, 
        $defense_type, $defense_type,
        $defense_type, $defense_type, $defense_type, 
        $defense_type, $defense_type, $defense_type,
        $defense_type, $defense_type, $defense_type
    ]);
    $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'groups' => $groups]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?>