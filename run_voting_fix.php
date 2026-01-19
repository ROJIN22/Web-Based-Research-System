<?php
require_once 'db/database.php';

try {   
    echo "<h2>Setting up voting tables...</h2>";
    
    // Create panelist_title_suggestions table
    $sql1 = "CREATE TABLE IF NOT EXISTS panelist_title_suggestions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        group_id INT NOT NULL,
        panelist_id INT NOT NULL,
        suggested_title VARCHAR(500) NOT NULL,
        upvotes INT DEFAULT 0,
        downvotes INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (group_id) REFERENCES research_groups(id) ON DELETE CASCADE,
        FOREIGN KEY (panelist_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    
    $pdo->exec($sql1);
    echo "<p>✓ Created panelist_title_suggestions table</p>";
    
    // Create title_votes table
    $sql2 = "CREATE TABLE IF NOT EXISTS title_votes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        group_id INT NOT NULL,
        voter_id INT NOT NULL,
        vote_type ENUM('student_title', 'panelist_suggestion') NOT NULL,
        target_id INT NOT NULL,
        vote ENUM('upvote', 'downvote') NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_vote (group_id, voter_id, vote_type, target_id),
        FOREIGN KEY (group_id) REFERENCES research_groups(id) ON DELETE CASCADE,
        FOREIGN KEY (voter_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    
    $pdo->exec($sql2);
    echo "<p>✓ Created title_votes table</p>";
    
    // Add missing columns to student_title_submissions
    try {
        $sql3 = "ALTER TABLE student_title_submissions ADD COLUMN upvotes INT DEFAULT 0";
        $pdo->exec($sql3);
        echo "<p>✓ Added upvotes column to student_title_submissions</p>";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
            echo "<p>✓ upvotes column already exists in student_title_submissions</p>";
        } else {
            throw $e;
        }
    }
    
    try {
        $sql4 = "ALTER TABLE student_title_submissions ADD COLUMN downvotes INT DEFAULT 0";
        $pdo->exec($sql4);
        echo "<p>✓ Added downvotes column to student_title_submissions</p>";
    } catch (PDOException $e) {
        if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
            echo "<p>✓ downvotes column already exists in student_title_submissions</p>";
        } else {
            throw $e;
        }
    }
    
    echo "<h3 style='color: green;'>✓ All voting tables created successfully!</h3>";
    echo "<p>You can now go back to the manage final titles page and try the VIEW VOTING button again.</p>";
    echo "<p><a href='admin/manage_final_titles_enhanced.php'>← Back to Manage Final Titles</a></p>";
    echo "<p><em>You can delete this file after confirming everything works.</em></p>";
    
} catch (PDOException $e) {
    echo "<h3 style='color: red;'>Error: " . $e->getMessage() . "</h3>";
    echo "<p>Please check your database connection and try again.</p>";
}
?>