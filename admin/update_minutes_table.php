<?php
// Database update script for enhanced defense minutes functionality
// Run this once to ensure the minutes table has all necessary columns

include '../db/database.php';

try {
    // Check and add minute_type column if it doesn't exist
    $stmt = $conn->query("SHOW COLUMNS FROM minutes LIKE 'minute_type'");
    if ($stmt->rowCount() == 0) {
        $conn->exec("ALTER TABLE minutes ADD COLUMN minute_type VARCHAR(50) DEFAULT 'regular' AFTER status");
        echo "Added minute_type column to minutes table.<br>";
    }
    
    // Check and add defense_id column if it doesn't exist
    $stmt = $conn->query("SHOW COLUMNS FROM minutes LIKE 'defense_id'");
    if ($stmt->rowCount() == 0) {
        $conn->exec("ALTER TABLE minutes ADD COLUMN defense_id INT NULL AFTER id");
        echo "Added defense_id column to minutes table.<br>";
    }
    
    // Check and add created_at column if it doesn't exist
    $stmt = $conn->query("SHOW COLUMNS FROM minutes LIKE 'created_at'");
    if ($stmt->rowCount() == 0) {
        $conn->exec("ALTER TABLE minutes ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
        $conn->exec("UPDATE minutes SET created_at = CURRENT_TIMESTAMP WHERE created_at IS NULL");
        echo "Added created_at column to minutes table.<br>";
    }
    
    // Check and add admin_minutes column to defense_schedules if it doesn't exist
    $stmt = $conn->query("SHOW COLUMNS FROM defense_schedules LIKE 'admin_minutes'");
    if ($stmt->rowCount() == 0) {
        $conn->exec("ALTER TABLE defense_schedules ADD COLUMN admin_minutes TEXT NULL AFTER feedback");
        echo "Added admin_minutes column to defense_schedules table.<br>";
    }
    
    // Add foreign key constraint for defense_id if it doesn't exist
    $stmt = $conn->query("
        SELECT COUNT(*) as constraint_exists 
        FROM information_schema.KEY_COLUMN_USAGE 
        WHERE TABLE_NAME = 'minutes' 
        AND COLUMN_NAME = 'defense_id' 
        AND CONSTRAINT_NAME LIKE 'fk_%'
    ");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result['constraint_exists'] == 0) {
        try {
            $conn->exec("
                ALTER TABLE minutes 
                ADD CONSTRAINT fk_minutes_defense_id 
                FOREIGN KEY (defense_id) REFERENCES defense_schedules(id) 
                ON DELETE SET NULL ON UPDATE CASCADE
            ");
            echo "Added foreign key constraint for defense_id in minutes table.<br>";
        } catch (PDOException $e) {
            echo "Note: Could not add foreign key constraint (this is normal if there are existing data inconsistencies): " . $e->getMessage() . "<br>";
        }
    }
    
    echo "<br><strong>Database update completed successfully!</strong><br>";
    echo "The defense minutes system is now ready to use.<br>";
    
} catch (PDOException $e) {
    echo "Error updating database: " . $e->getMessage();
}
?>