<?php
class PageVisitTracker {
    private $conn;
    
    public function __construct($db_connection) {
        $this->conn = $db_connection;
    }
    
    public function markPageVisited($user_id, $page_name, $user_role = 'coordinator') {
        try {
            $table = ($user_role === 'student') ? 'student_page_visits' : 'coordinator_page_visits';
            
            $stmt = $this->conn->prepare("
                INSERT INTO {$table} (user_id, page_name, last_visited) 
                VALUES (?, ?, NOW())
                ON DUPLICATE KEY UPDATE last_visited = NOW()
            ");
            $stmt->execute([$user_id, $page_name]);
            return true;
        } catch (PDOException $e) {
            error_log("Page visit tracking error: " . $e->getMessage());
            return false;
        }
    }
    
    public function getLastVisit($user_id, $page_name, $user_role = 'coordinator') {
        try {
            $table = ($user_role === 'student') ? 'student_page_visits' : 'coordinator_page_visits';
            
            $stmt = $this->conn->prepare("
                SELECT last_visited FROM {$table} 
                WHERE user_id = ? AND page_name = ?
            ");
            $stmt->execute([$user_id, $page_name]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? $result['last_visited'] : null;
        } catch (PDOException $e) {
            error_log("Get last visit error: " . $e->getMessage());
            return null;
        }
    }
    
    public function getUnviewedCount($user_id, $page_name, $count_query, $count_params = [], $user_role = 'coordinator') {
        try {
            $last_visit = $this->getLastVisit($user_id, $page_name, $user_role);
            
            if (!$last_visit) {
                // Never visited, return full count
                $stmt = $this->conn->prepare($count_query);
                $stmt->execute($count_params);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                return $result ? array_values($result)[0] : 0;
            }
            
            // Add timestamp filter to the query
            $modified_query = str_replace('WHERE', "WHERE created_at > ? AND", $count_query);
            if (strpos($count_query, 'WHERE') === false) {
                $modified_query = $count_query . " AND created_at > ?";
            }
            
            $params = array_merge([$last_visit], $count_params);
            $stmt = $this->conn->prepare($modified_query);
            $stmt->execute($params);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ? array_values($result)[0] : 0;
            
        } catch (PDOException $e) {
            error_log("Get unviewed count error: " . $e->getMessage());
            return 0;
        }
    }
}
?>