<?php
session_start();
require_once('db/database.php');

echo "<h2>Chat System Test</h2>";
echo "<style>body { font-family: Arial, sans-serif; margin: 20px; } .success { color: green; } .error { color: red; }</style>";

// Get admin and student users
$stmt = $conn->query("SELECT id, full_name, role FROM users WHERE role IN ('admin', 'student') ORDER BY role");
$users = $stmt->fetchAll();

$admin = null;
$student = null;

foreach ($users as $user) {
    if ($user['role'] === 'admin' && !$admin) {
        $admin = $user;
    } elseif ($user['role'] === 'student' && !$student) {
        $student = $user;
    }
}

if (!$admin || !$student) {
    echo "<span class='error'>❌ Need both admin and student users to test</span>";
    exit;
}

echo "<h3>Test Users:</h3>";
echo "Admin: {$admin['full_name']} (ID: {$admin['id']})<br>";
echo "Student: {$student['full_name']} (ID: {$student['id']})<br>";

// Test 1: Admin sends message to student
echo "<h3>Test 1: Admin → Student</h3>";
$test_message = "Hello student! This is a test message from admin. Time: " . date('Y-m-d H:i:s');

try {
    $stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message, created_at) VALUES (?, ?, ?, NOW())");
    $result = $stmt->execute([$admin['id'], $student['id'], $test_message]);
    
    if ($result) {
        echo "<span class='success'>✅ Admin message sent successfully</span><br>";
    } else {
        echo "<span class='error'>❌ Failed to send admin message</span><br>";
    }
} catch (Exception $e) {
    echo "<span class='error'>❌ Error: " . $e->getMessage() . "</span><br>";
}

// Test 2: Student sends message to admin
echo "<h3>Test 2: Student → Admin</h3>";
$test_message2 = "Hello admin! This is a test reply from student. Time: " . date('Y-m-d H:i:s');

try {
    $stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message, created_at) VALUES (?, ?, ?, NOW())");
    $result = $stmt->execute([$student['id'], $admin['id'], $test_message2]);
    
    if ($result) {
        echo "<span class='success'>✅ Student message sent successfully</span><br>";
    } else {
        echo "<span class='error'>❌ Failed to send student message</span><br>";
    }
} catch (Exception $e) {
    echo "<span class='error'>❌ Error: " . $e->getMessage() . "</span><br>";
}

// Test 3: Retrieve conversation
echo "<h3>Test 3: Retrieve Conversation</h3>";
try {
    $stmt = $conn->prepare("
        SELECT m.*, u.full_name as sender_name, u.role as sender_role
        FROM messages m
        JOIN users u ON m.sender_id = u.id
        WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
        ORDER BY m.created_at ASC
    ");
    $stmt->execute([$admin['id'], $student['id'], $student['id'], $admin['id']]);
    $messages = $stmt->fetchAll();
    
    echo "<span class='success'>✅ Retrieved " . count($messages) . " messages</span><br>";
    
    if (count($messages) > 0) {
        echo "<h4>Conversation:</h4>";
        foreach ($messages as $msg) {
            echo "<strong>{$msg['sender_name']} ({$msg['sender_role']}):</strong> {$msg['message']} <em>({$msg['created_at']})</em><br>";
        }
    }
    
} catch (Exception $e) {
    echo "<span class='error'>❌ Error retrieving messages: " . $e->getMessage() . "</span><br>";
}

echo "<h3>Next Steps:</h3>";
echo "1. Login as admin and go to: <a href='admin/chat.php'>admin/chat.php</a><br>";
echo "2. Login as student and go to: <a href='student/chat.php'>student/chat.php</a><br>";
echo "3. Test sending messages both ways<br>";
?>