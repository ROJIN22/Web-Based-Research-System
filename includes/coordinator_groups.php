<?php
/**
 * Coordinator Groups Helper
 * Provides consistent group data retrieval for coordinator dashboard and research-groups pages
 */

class CoordinatorGroups {
    private $conn;
    
    public function __construct($db_connection) {
        $this->conn = $db_connection;
    }
    
    /**
     * Get course mapping for coordinator filtering
     */
    public function getCourseMapping() {
        return [
            'Basic Ed' => ['SHS', 'BSED', 'BEED'],
            'Basic Ed Program' => ['SHS', 'BSED', 'BEED'],
            'SHS' => ['SHS'],
            'BPED' => ['BPED'],
            'Psych' => ['BSPSYCH'],
            'BSPsych' => ['BSPSYCH'], // Added mapping for BSPsych
            'BSMT' => ['BSMT'],
            'BSMarE' => ['BSMarE'],
            'CBTM' => ['BSTM', 'BSHM'],
            'CJE' => ['BSCRIM'],
            'BSIS' => ['BSIS'],
            'BLIS' => ['BLIS']
        ];
    }
    
    /**
     * Get research groups for coordinator with consistent filtering
     * This ensures both dashboard and research-groups pages show identical data
     */
    public function getCoordinatorGroups($coordinator_id, $coordinator_course = null, $include_research_title = false) {
        try {
            $course_mapping = $this->getCourseMapping();
            $course_codes = $course_mapping[$coordinator_course] ?? [];
            
            // Build the SELECT clause based on requirements
            $select_fields = "
                rg.id, rg.group_name, rg.department_id, rg.program_id, rg.advisor_id, 
                rg.coordinator_id, rg.stage, rg.status, rg.created_at, rg.program, rg.research_type,
                d.name as department_name, 
                u.full_name as advisor_name,
                leader_course.course_code, 
                leader_course.course_name,
                leader.full_name as leader_name, 
                leader.student_id as leader_id,
                (SELECT COUNT(*) FROM group_members WHERE group_id = rg.id) as member_count
            ";
            
            // Add research_title if needed (for dashboard)
            if ($include_research_title) {
                $select_fields = str_replace('rg.id, rg.group_name,', 'rg.id, rg.group_name, rg.research_title,', $select_fields);
            }
            
            // Unified query structure that matches research-groups.php logic
            if (!empty($course_codes)) {
                $groups_query = "
                    SELECT DISTINCT $select_fields
                    FROM research_groups rg
                    LEFT JOIN departments d ON rg.department_id = d.id
                    LEFT JOIN users u ON rg.advisor_id = u.id
                    LEFT JOIN group_members gm_leader ON rg.id = gm_leader.group_id AND gm_leader.role = 'leader'
                    LEFT JOIN users leader ON gm_leader.user_id = leader.id
                    LEFT JOIN courses leader_course ON leader.course_id = leader_course.id
                    WHERE rg.status = 'active'
                    AND rg.coordinator_id = ?
                    AND (
                        leader_course.course_code IN (" . str_repeat('?,', count($course_codes) - 1) . "?)
                        OR rg.program_id IN (SELECT id FROM courses WHERE course_code IN (" . str_repeat('?,', count($course_codes) - 1) . "?))
                        OR (leader_course.course_code IS NULL AND rg.program_id IS NULL)
                    )
                    ORDER BY rg.created_at DESC
                ";
                $params = array_merge([$coordinator_id], $course_codes, $course_codes);
            } else {
                // If no course codes are defined, show all groups for this coordinator
                $groups_query = "
                    SELECT DISTINCT $select_fields
                    FROM research_groups rg
                    LEFT JOIN departments d ON rg.department_id = d.id
                    LEFT JOIN users u ON rg.advisor_id = u.id
                    LEFT JOIN group_members gm_leader ON rg.id = gm_leader.group_id AND gm_leader.role = 'leader'
                    LEFT JOIN users leader ON gm_leader.user_id = leader.id
                    LEFT JOIN courses leader_course ON leader.course_id = leader_course.id
                    WHERE rg.status = 'active'
                    AND rg.coordinator_id = ?
                    ORDER BY rg.created_at DESC
                ";
                $params = [$coordinator_id];
            }
            
            $stmt = $this->conn->prepare($groups_query);
            $stmt->execute($params);
            $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            return $groups;
            
        } catch (Exception $e) {
            error_log("Coordinator groups query error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get detailed member information for groups
     */
    public function getGroupMembers($group_id) {
        try {
            $members_query = "
                SELECT u.id, u.full_name, u.student_id, u.profile_picture, gm.role
                FROM group_members gm
                JOIN users u ON gm.user_id = u.id
                WHERE gm.group_id = ?
                ORDER BY 
                    CASE WHEN gm.role = 'leader' THEN 0 ELSE 1 END,
                    u.full_name
            ";
            $stmt = $this->conn->prepare($members_query);
            $stmt->execute([$group_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Group members query error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Get groups with detailed member information
     */
    public function getCoordinatorGroupsWithMembers($coordinator_id, $coordinator_course = null, $include_research_title = false) {
        $groups = $this->getCoordinatorGroups($coordinator_id, $coordinator_course, $include_research_title);
        
        // Add detailed member information for each group
        foreach ($groups as &$group) {
            $group['detailed_members'] = $this->getGroupMembers($group['id']);
        }
        
        return $groups;
    }
}
?>