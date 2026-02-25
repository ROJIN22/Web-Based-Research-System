<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

require_once('../db/database.php');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid group ID']);
    exit;
}

$group_id = $_GET['id'];

try {
    // Get current coordinator's course information
    $stmt = $conn->prepare("SELECT coordinator_course FROM users WHERE id = ? AND role = 'coordinator'");
    $stmt->execute([$_SESSION['user_id']]);
    $coordinator_data = $stmt->fetch(PDO::FETCH_ASSOC);
    $coordinator_course = $coordinator_data['coordinator_course'] ?? null;
    
    // Course code mapping for filtering
    $course_mapping = [
        'SHS' => ['SHS'],
        'Basic Ed' => ['BEED', 'BSED'],
        'BPED' => ['BPED'],
        'Psych' => ['BSPSYCH'],
        'BSMT' => ['BSMT'],
        'BSMarE' => ['BSMarE'],
        'CBTM' => ['BSTM', 'BSHM'],
        'CJE' => ['BSCRIM'],
        'BSIS' => ['BSIS'],
        'BLIS' => ['BLIS']
    ];
    
    $course_codes = $course_mapping[$coordinator_course] ?? [];
    
    // Fetch group members with course validation and profile picture
    if (!empty($course_codes)) {
        $placeholders = str_repeat('?,', count($course_codes) - 1) . '?';
        $stmt = $conn->prepare("
            SELECT gm.*, u.full_name, u.email, u.student_id, u.profile_picture, c.course_code, c.course_name
            FROM group_members gm
            JOIN users u ON gm.user_id = u.id
            LEFT JOIN courses c ON u.course_id = c.id
            WHERE gm.group_id = ? AND c.course_code IN ($placeholders)
            ORDER BY gm.role DESC, u.full_name
        ");
        $params = array_merge([$group_id], $course_codes);
        $stmt->execute($params);
    } else {
        // Fallback if no course codes (shouldn't happen but for safety)
        $stmt = $conn->prepare("
            SELECT gm.*, u.full_name, u.email, u.student_id, u.profile_picture, c.course_code, c.course_name
            FROM group_members gm
            JOIN users u ON gm.user_id = u.id
            LEFT JOIN courses c ON u.course_id = c.id
            WHERE gm.group_id = ?
            ORDER BY gm.role DESC, u.full_name
        ");
        $stmt->execute([$group_id]);
    }
    
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Also get basic group info
    $stmt = $conn->prepare("
        SELECT rg.id, rg.group_name, rg.research_title, rg.department_id
        FROM research_groups rg
        WHERE rg.id = ?
    ");
    $stmt->execute([$group_id]);
    $group_info = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$group_info) {
        echo json_encode(['success' => false, 'message' => 'Group not found']);
        exit;
    }
    
    echo json_encode([
        'success' => true, 
        'members' => $members,
        'group' => $group_info
    ]);
    
} catch (Exception $e) {
    error_log("Error fetching group members: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>