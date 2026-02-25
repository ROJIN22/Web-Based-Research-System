<?php
class ActivityLogger {
    private $conn;
    
    public function __construct($db_connection) {
        $this->conn = $db_connection;
    }
    
    public function logActivity($user_id, $activity_type, $description) {
        $sql = "INSERT INTO activity_logs (user_id, activity_type, description) 
                VALUES (:user_id, :activity_type, :description)";
        
        try {
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([
                ':user_id' => $user_id,
                ':activity_type' => $activity_type,
                ':description' => $description
            ]);
            return true;
        } catch (PDOException $e) {
            error_log("Activity Log Error: " . $e->getMessage());
            return false;
        }
    }
}
?>