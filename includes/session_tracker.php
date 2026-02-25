<?php
class SessionTracker {
    private $conn;
    
    public function __construct($db_connection) {
        $this->conn = $db_connection;
    }
    
    public function updateActivity($user_id) {
        $session_id = session_id();
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        
        try {
            // Update existing session or create new one
            $stmt = $this->conn->prepare("
                INSERT INTO sessions (user_id, session_id, last_activity, ip_address, user_agent) 
                VALUES (?, ?, NOW(), ?, ?)
                ON DUPLICATE KEY UPDATE 
                last_activity = NOW(),
                ip_address = VALUES(ip_address),
                user_agent = VALUES(user_agent)
            ");
            
            $stmt->execute([$user_id, $session_id, $ip_address, $user_agent]);
            return true;
        } catch (PDOException $e) {
            error_log("Session tracking error: " . $e->getMessage());
            return false;
        }
    }
    
    public function cleanupOldSessions() {
        try {
            // Remove sessions older than 24 hours
            $stmt = $this->conn->prepare("
                DELETE FROM sessions 
                WHERE last_activity < DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ");
            $stmt->execute();
            return true;
        } catch (PDOException $e) {
            error_log("Session cleanup error: " . $e->getMessage());
            return false;
        }
    }
    
    public function logoutUser($user_id) {
        try {
            $stmt = $this->conn->prepare("DELETE FROM sessions WHERE user_id = ?");
            $stmt->execute([$user_id]);
            return true;
        } catch (PDOException $e) {
            error_log("Logout error: " . $e->getMessage());
            return false;
        }
    }
}
?>