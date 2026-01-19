<?php
require_once('db/database.php');

try {
    // Create student_title_submissions table
    $sql1 = "
        CREATE TABLE IF NOT EXISTS student_title_submissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            group_id INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            submission_order INT NOT NULL,
            submitted_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (group_id) REFERENCES research_groups(id) ON DELETE CASCADE,
            FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE CASCADE
        )
    ";
    $conn->exec($sql1);
    echo "student_title_submissions table created successfully.<br>";
    
    // Create student_title_votes table
    $sql2 = "
        CREATE TABLE IF NOT EXISTS student_title_votes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            submission_id INT NOT NULL,
            panelist_id INT NOT NULL,
            vote_type ENUM('upvote', 'downvote') NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_vote (submission_id, panelist_id),
            FOREIGN KEY (submission_id) REFERENCES student_title_submissions(id) ON DELETE CASCADE,
            FOREIGN KEY (panelist_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ";
    $conn->exec($sql2);
    echo "student_title_votes table created successfully.<br>";
    
    // Create student_research_info table
    $sql3 = "
        CREATE TABLE IF NOT EXISTS student_research_info (
            id INT AUTO_INCREMENT PRIMARY KEY,
            group_id INT NOT NULL,
            research_title TEXT,
            author_statements TEXT,
            bibliographic_entries TEXT,
            subject_topics TEXT,
            submitted_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (group_id) REFERENCES research_groups(id) ON DELETE CASCADE,
            FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE CASCADE
        )
    ";
    $conn->exec($sql3);
    echo "student_research_info table created successfully.<br>";
    
    echo "<br>All tables created successfully! You can now delete this file.";
    
} catch(PDOException $e) {
    echo "Error creating tables: " . $e->getMessage();
}
?>