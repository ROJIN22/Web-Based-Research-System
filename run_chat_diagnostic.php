<?php
require_once('db/database.php');

echo "<h2>Chat System Diagnostic and Fix</h2>";
echo "<style>body { font-family: Arial, sans-serif; margin: 20px; } h3 { color: #1e40af; } .success { color: #10b981; } .error { color: #ef4444; }</style>";

// Step 1: Check database connection
echo "<h3>1. Database Connection</h3>";
try {
    $stmt = $conn->query("SELECT 1");
    echo "<span class='success'>✅ Database connection successful</span><br>";
} catch (Exception $e) {
    echo "<span class='error'>❌ Database connection failed: " . $e->getMessage() . "</span><br>";
    exit;
}

// Step 2: Ensure messages table exists with correct structure
echo "<h3>2. Checking Messages Table</h3>";
try {
    $stmt = $conn->query("DESCRIBE messages");
    $columns = $stmt->fetchAll();
    echo "<span class='success'>✅ Messages table exists with columns:</span><br>";
    foreach ($columns as $column) {
        echo "- " . $column['Field'] . " (" . $column['Type'] . ")<br>";
    }
} catch (Exception $e) {
    echo "<span class='error'>❌ Messages table missing. Creating...</span><br>";
    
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
        echo "<span class='success'>✅ Messages table created successfully!</span><br>";
    } catch (Exception $e) {
        echo "<span class='error'>❌ Failed to create messages table: " . $e->getMessage() . "</span><br>";
    }
}

// Step 3: Check for admin and student users
echo "<h3>3. Checking Users</h3>";
try {
    $stmt = $conn->query("SELECT id, full_name, role FROM users WHERE role IN ('admin', 'student') ORDER BY role, id");
    $users = $stmt->fetchAll();
    
    $admin_count = 0;
    $student_count = 0;
    $admin_users = [];
    $student_users = [];
    
    foreach ($users as $user) {
        if ($user['role'] === 'admin') {
            $admin_count++;
            $admin_users[] = $user;
            echo "<span class='success'>✅ Admin found: ID {$user['id']}, Name: {$user['full_name']}</span><br>";
        } else {
            $student_count++;
            $student_users[] = $user;
            if ($student_count <= 3) { // Show first 3 students
                echo "<span class='success'>✅ Student found: ID {$user['id']}, Name: {$user['full_name']}</span><br>";
            }
        }
    }
    
    if ($student_count > 3) {
        echo "... and " . ($student_count - 3) . " more students<br>";
    }
    
    echo "Total: {$admin_count} admin(s), {$student_count} student(s)<br>";
    
    if ($admin_count === 0) {
        echo "<span class='error'>❌ No admin user found! Please create an admin user first.</span><br>";
    }
    if ($student_count === 0) {
        echo "<span class='error'>❌ No student users found! Please create student users first.</span><br>";
    }
    
} catch (Exception $e) {
    echo "<span class='error'>❌ Error checking users: " . $e->getMessage() . "</span><br>";
}

// Step 4: Check existing messages
echo "<h3>4. Checking Existing Messages</h3>";
try {
    $stmt = $conn->query("SELECT COUNT(*) as total FROM messages");
    $result = $stmt->fetch();
    echo "<span class='success'>✅ Total messages in database: {$result['total']}</span><br>";
    
    if ($result['total'] > 0) {
        $stmt = $conn->query("
            SELECT m.*, 
                   s.full_name as sender_name, s.role as sender_role,
                   r.full_name as receiver_name, r.role as receiver_role
            FROM messages m
            JOIN users s ON m.sender_id = s.id
            JOIN users r ON m.receiver_id = r.id
            ORDER BY m.created_at DESC
            LIMIT 10
        ");
        $messages = $stmt->fetchAll();
        
        echo "Recent messages:<br>";
        foreach ($messages as $msg) {
            echo "- {$msg['sender_name']} ({$msg['sender_role']}) → {$msg['receiver_name']} ({$msg['receiver_role']}): " . 
                 substr($msg['message'], 0, 50) . "... ({$msg['created_at']})<br>";
        }
    }
    
} catch (Exception $e) {
    echo "<span class='error'>❌ Error checking messages: " . $e->getMessage() . "</span><br>";
}

// Step 5: Test message insertion and retrieval
echo "<h3>5. Testing Message Functionality</h3>";
if (!empty($admin_users) && !empty($student_users)) {
    $admin_id = $admin_users[0]['id'];
    $student_id = $student_users[0]['id'];
    
    try {
        // Test admin to student message
        $test_message = "Test message from admin - " . date('Y-m-d H:i:s');
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message, created_at) VALUES (?, ?, ?, NOW())");
        $result = $stmt->execute([$admin_id, $student_id, $test_message]);
        
        if ($result) {
            echo "<span class='success'>✅ Test message from admin to student inserted successfully</span><br>";
            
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
            
            echo "<span class='success'>✅ Retrieved " . count($messages) . " messages between admin and student</span><br>";
            
            // Clean up test message
            $stmt = $conn->prepare("DELETE FROM messages WHERE message = ?");
            $stmt->execute([$test_message]);
            echo "<span class='success'>✅ Test message cleaned up</span><br>";
            
        } else {
            echo "<span class='error'>❌ Failed to insert test message</span><br>";
        }
    } catch (Exception $e) {
        echo "<span class='error'>❌ Error testing messages: " . $e->getMessage() . "</span><br>";
    }
} else {
    echo "<span class='error'>❌ Cannot test - missing admin or student user</span><br>";
}

// Step 6: Check notifications table
echo "<h3>6. Checking Notifications Table</h3>";
try {
    $stmt = $conn->query("DESCRIBE notifications");
    $columns = $stmt->fetchAll();
    echo "<span class='success'>✅ Notifications table exists</span><br>";
} catch (Exception $e) {
    echo "<span class='error'>❌ Notifications table missing. Creating...</span><br>";
    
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
        echo "<span class='success'>✅ Notifications table created successfully!</span><br>";
    } catch (Exception $e) {
        echo "<span class='error'>❌ Failed to create notifications table: " . $e->getMessage() . "</span><br>";
    }
}

echo "<h3>7. Chat System Status</h3>";
echo "<span class='success'>✅ Chat system diagnostic complete!</span><br>";
echo "<strong>Next steps:</strong><br>";
echo "1. Make sure you have both admin and student users in the system<br>";
echo "2. Login as admin and go to the chat section<br>";
echo "3. Send a message to a student<br>";
echo "4. Login as that student and check if you can see the admin's message<br>";
echo "5. Reply as the student to test two-way communication<br>";

?>