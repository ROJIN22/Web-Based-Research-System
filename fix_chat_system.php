<?php
require_once('db/database.php');

echo "<h2>Chat System Diagnostic and Fix</h2>";

// Step 1: Ensure messages table exists with correct structure
echo "<h3>1. Checking Messages Table</h3>";
try {
    $stmt = $conn->query("DESCRIBE messages");
    $columns = $stmt->fetchAll();
    echo "✅ Messages table exists with columns:<br>";
    foreach ($columns as $column) {
        echo "- " . $column['Field'] . " (" . $column['Type'] . ")<br>";
    }
} catch (Exception $e) {
    echo "❌ Messages table missing. Creating...<br>";
    
    $sql = "
        CREATE TABLE IF NOT EXISTS messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sender_id INT NOT NULL,
            receiver_id INT NOT NULL,
            message TEXT NOT NULL,
            is_read TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_sender_receiver (sender_id, receiver_id),
            INDEX idx_created_at (created_at)
        )
    ";
    
    try {
        $conn->exec($sql);
        echo "✅ Messages table created successfully!<br>";
    } catch (Exception $e) {
        echo "❌ Failed to create messages table: " . $e->getMessage() . "<br>";
    }
}

// Step 2: Check for admin and student users
echo "<h3>2. Checking Users</h3>";
try {
    $stmt = $conn->query("SELECT id, full_name, role FROM users WHERE role IN ('admin', 'student') ORDER BY role, id");
    $users = $stmt->fetchAll();
    
    $admin_count = 0;
    $student_count = 0;
    
    foreach ($users as $user) {
        if ($user['role'] === 'admin') {
            $admin_count++;
            echo "✅ Admin found: ID {$user['id']}, Name: {$user['full_name']}<br>";
        } else {
            $student_count++;
            if ($student_count <= 3) { // Show first 3 students
                echo "✅ Student found: ID {$user['id']}, Name: {$user['full_name']}<br>";
            }
        }
    }
    
    if ($student_count > 3) {
        echo "... and " . ($student_count - 3) . " more students<br>";
    }
    
    echo "Total: {$admin_count} admin(s), {$student_count} student(s)<br>";
    
    if ($admin_count === 0) {
        echo "❌ No admin user found! Please create an admin user first.<br>";
    }
    if ($student_count === 0) {
        echo "❌ No student users found! Please create student users first.<br>";
    }
    
} catch (Exception $e) {
    echo "❌ Error checking users: " . $e->getMessage() . "<br>";
}

// Step 3: Test message insertion and retrieval
echo "<h3>3. Testing Message Functionality</h3>";
try {
    // Get first admin and student
    $stmt = $conn->query("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
    $admin = $stmt->fetch();
    
    $stmt = $conn->query("SELECT id FROM users WHERE role = 'student' LIMIT 1");
    $student = $stmt->fetch();
    
    if ($admin && $student) {
        $admin_id = $admin['id'];
        $student_id = $student['id'];
        
        // Test admin to student message
        $test_message = "Test message from admin - " . date('Y-m-d H:i:s');
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message, created_at) VALUES (?, ?, ?, NOW())");
        $result = $stmt->execute([$admin_id, $student_id, $test_message]);
        
        if ($result) {
            echo "✅ Test message from admin to student inserted successfully<br>";
            
            // Test retrieval
            $stmt = $conn->prepare("
                SELECT m.*, u.full_name as sender_name, u.role as sender_role
                FROM messages m
                JOIN users u ON m.sender_id = u.id
                WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
                ORDER BY m.created_at DESC
                LIMIT 5
            ");
            $stmt->execute([$admin_id, $student_id, $student_id, $admin_id]);
            $messages = $stmt->fetchAll();
            
            echo "✅ Retrieved " . count($messages) . " messages between admin and student<br>";
            
            foreach ($messages as $msg) {
                echo "- {$msg['sender_role']}: " . substr($msg['message'], 0, 50) . "... ({$msg['created_at']})<br>";
            }
            
            // Clean up test message
            $stmt = $conn->prepare("DELETE FROM messages WHERE message = ?");
            $stmt->execute([$test_message]);
            echo "✅ Test message cleaned up<br>";
            
        } else {
            echo "❌ Failed to insert test message<br>";
        }
    } else {
        echo "❌ Cannot test - missing admin or student user<br>";
    }
    
} catch (Exception $e) {
    echo "❌ Error testing messages: " . $e->getMessage() . "<br>";
}

// Step 4: Check notifications table
echo "<h3>4. Checking Notifications Table</h3>";
try {
    $stmt = $conn->query("DESCRIBE notifications");
    $columns = $stmt->fetchAll();
    echo "✅ Notifications table exists<br>";
} catch (Exception $e) {
    echo "❌ Notifications table missing. Creating...<br>";
    
    $sql = "
        CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            message TEXT NOT NULL,
            type VARCHAR(50) DEFAULT 'info',
            is_read TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_user_id (user_id),
            INDEX idx_created_at (created_at)
        )
    ";
    
    try {
        $conn->exec($sql);
        echo "✅ Notifications table created successfully!<br>";
    } catch (Exception $e) {
        echo "❌ Failed to create notifications table: " . $e->getMessage() . "<br>";
    }
}

echo "<h3>5. Chat System Status</h3>";
echo "✅ Chat system diagnostic complete!<br>";
echo "<strong>Next steps:</strong><br>";
echo "1. Make sure you have both admin and student users in the system<br>";
echo "2. Login as admin and go to the chat section<br>";
echo "3. Send a message to a student<br>";
echo "4. Login as that student and check if you can see the admin's message<br>";
echo "5. Reply as the student to test two-way communication<br>";

?>