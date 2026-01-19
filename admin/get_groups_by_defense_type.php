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
    // Fetch research groups excluding only those with schedules for the specific defense type
    $stmt = $conn->prepare("
        SELECT rg.id, rg.group_name, rg.research_title, 
               u.full_name as advisor_name, u.id as advisor_id,
               d.id as department_id, d.name as department_name,
               manuscript_docs.earliest_submission_date,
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
            SELECT group_id, MIN(submission_date) as earliest_submission_date
            FROM documents 
            WHERE document_type = 'manuscript' 
            AND status IN ('pending', 'approved', 'pending_advisor_review', 'advisor_approved', 'pending_coordinator_review', 'coordinator_approved')
            GROUP BY group_id
        ) manuscript_docs ON rg.id = manuscript_docs.group_id
        LEFT JOIN defense_schedules ds ON rg.id = ds.group_id AND ds.defense_type = ?
        WHERE (rg.status != 'deleted' OR rg.status IS NULL)
        AND ds.id IS NULL  -- Exclude groups that already have defense schedules for this specific defense type
        ORDER BY 
            CASE 
                WHEN manuscript_docs.earliest_submission_date IS NOT NULL THEN 1
                ELSE 2
            END,
            manuscript_docs.earliest_submission_date ASC,
            rg.group_name ASC
    ");
    
    $stmt->execute([$defense_type]);
    $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'groups' => $groups]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?>