<?php
// filepath: c:\wamp64\www\repository\admin\process_group.php
session_start();
require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Predefined checklist templates (same as in manage_checklist.php)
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

// Function to automatically apply checklist template
function applyChecklistTemplate($conn, $group_id, $coordinator_id, $predefined_templates) {
    try {
        // Determine research type based on coordinator course
        $auto_research_type = 'RESEARCH 1'; // Default
        
        if ($coordinator_id) {
            $stmt = $conn->prepare("SELECT coordinator_course FROM users WHERE id = ?");
            $stmt->execute([$coordinator_id]);
            $coordinator_info = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($coordinator_info && $coordinator_info['coordinator_course']) {
                $course = strtoupper($coordinator_info['coordinator_course']);
                if (strpos($course, 'RESEARCH 2') !== false || strpos($course, 'CAPSTONE') !== false) {
                    $auto_research_type = 'RESEARCH 2';
                }
            }
        }
        
        // Apply the appropriate template
        if (isset($predefined_templates[$auto_research_type])) {
            $conn->beginTransaction();
            
            $header_order = 1;
            foreach ($predefined_templates[$auto_research_type] as $phase_name => $items) {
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
            return ['success' => true, 'template' => $auto_research_type];
        }
        
        return ['success' => false, 'error' => 'Template not found'];
        
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $groupName = $_POST['groupName'] ?? '';
    $advisor_id = $_POST['advisor_id'] ?? null;
    $coordinator_id = $_POST['coordinator_id'] ?? null;
    $department_id = $_POST['department_id'] ?? null;
    $stage = $_POST['stage'] ?? '';
    $status = 'active';

    // Modified validation to remove research title requirement
    $isValid = $groupName && $department_id && $stage;
    
    // Only require advisor_id for stages other than 'proposal' (TITLE HEARING PHASE)
    if ($stage !== 'proposal' && !$advisor_id) {
        $isValid = false;
    }
    
    if ($isValid) {
        try {
            $conn->beginTransaction();
            
            // Insert the research group
            $stmt = $conn->prepare("INSERT INTO research_groups (group_name, advisor_id, coordinator_id, department_id, stage, status) VALUES (?, ?, ?, ?, ?, ?)");
            $success = $stmt->execute([$groupName, $advisor_id, $coordinator_id, $department_id, $stage, $status]);
            
            if ($success) {
                $group_id = $conn->lastInsertId();
                
                // Automatically apply checklist template
                $template_result = applyChecklistTemplate($conn, $group_id, $coordinator_id, $predefined_templates);
                
                if ($template_result['success']) {
                    $conn->commit();
                    echo json_encode([
                        'success' => true, 
                        'message' => 'Group added successfully with ' . $template_result['template'] . ' checklist template automatically applied!',
                        'template_applied' => $template_result['template']
                    ]);
                } else {
                    // Group created but template failed - still commit the group creation
                    $conn->commit();
                    echo json_encode([
                        'success' => true, 
                        'message' => 'Group added successfully, but checklist template could not be applied: ' . $template_result['error'],
                        'template_applied' => false
                    ]);
                }
            } else {
                $conn->rollBack();
                echo json_encode(['success' => false, 'error' => 'Failed to add group to database']);
            }
            
        } catch (Exception $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
        }
    } else {
        if ($stage === 'proposal') {
            echo json_encode(['success' => false, 'error' => 'Group name, department, and stage are required.']);
        } else {
            echo json_encode(['success' => false, 'error' => 'Group name, advisor, department, and stage are required.']);
        }
    }
}
?>