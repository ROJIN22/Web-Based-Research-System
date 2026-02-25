<?php
// Database update script to add admin_minutes column
require_once('db/database.php');

try {
    // Check if admin_minutes column exists
    $stmt = $conn->prepare("SHOW COLUMNS FROM defense_schedules LIKE 'admin_minutes'");
    $stmt->execute();
    
    if ($stmt->rowCount() == 0) {
        // Add the admin_minutes column
        $conn->exec("ALTER TABLE defense_schedules ADD COLUMN admin_minutes TEXT AFTER feedback");
        echo "Successfully added admin_minutes column to defense_schedules table.\n";
    } else {
        echo "admin_minutes column already exists in defense_schedules table.\n";
    }
    
    // Also check and add minute_type and defense_id columns to minutes table if needed
    $stmt = $conn->prepare("SHOW COLUMNS FROM minutes LIKE 'minute_type'");
    $stmt->execute();
    if ($stmt->rowCount() == 0) {
        $conn->exec("ALTER TABLE minutes ADD COLUMN minute_type VARCHAR(50) DEFAULT 'regular' AFTER status");
        echo "Successfully added minute_type column to minutes table.\n";
    }
    
    $stmt = $conn->prepare("SHOW COLUMNS FROM minutes LIKE 'defense_id'");
    $stmt->execute();
    if ($stmt->rowCount() == 0) {
        $conn->exec("ALTER TABLE minutes ADD COLUMN defense_id INT AFTER panelist_id");
        echo "Successfully added defense_id column to minutes table.\n";
    }
    
    echo "Database update completed successfully!\n";
    
} catch(PDOException $e) {
    echo "Error updating database: " . $e->getMessage() . "\n";
}
?>