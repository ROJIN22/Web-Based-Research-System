<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once('../db/database.php');

try {
    // Test database connection
    echo "Database connection: OK\n";
    
    // Check if database exists
    $stmt = $conn->query("SELECT DATABASE() as db_name");
    $result = $stmt->fetch();
    echo "Current database: " . $result['db_name'] . "\n";
    
    // Check if users table exists
    $stmt = $conn->query("SHOW TABLES LIKE 'users'");
    $table_exists = $stmt->fetch();
    
    if ($table_exists) {
        echo "Users table: EXISTS\n";
        
        // Show table structure
        echo "\nTable structure:\n";
        $stmt = $conn->query("DESCRIBE users");
        $columns = $stmt->fetchAll();
        
        foreach ($columns as $column) {
            echo "- {$column['Field']}: {$column['Type']} (Null: {$column['Null']}, Key: {$column['Key']})\n";
        }
        
        // Count existing users
        $stmt = $conn->query("SELECT COUNT(*) as count FROM users");
        $count = $stmt->fetch();
        echo "\nExisting users count: " . $count['count'] . "\n";
        
    } else {
        echo "Users table: NOT EXISTS\n";
        echo "\nAvailable tables:\n";
        $stmt = $conn->query("SHOW TABLES");
        $tables = $stmt->fetchAll();
        foreach ($tables as $table) {
            echo "- " . array_values($table)[0] . "\n";
        }
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
}
?>