<?php
function getCoordinatorForStudentCourse($conn, $student_id) {
    // Get student's course information
    $stmt = $conn->prepare("
        SELECT c.course_code, c.course_name, u.course_id
        FROM users u
        LEFT JOIN courses c ON u.course_id = c.id
        WHERE u.id = ? AND u.role = 'student'
    ");
    $stmt->execute([$student_id]);
    $student_course = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$student_course || !$student_course['course_code']) {
        return null;
    }
    
    // Map course codes to coordinator course assignments
    // Maps course codes to coordinator assignments
    $course_mapping = [
        'BSED' => 'Basic Ed',
        'BEED' => 'Education',
        'BPED' => 'BPED', 
        'BSPSYCH' => 'Psych',
        'BSMT' => 'BSMT',
        'BSMarE' => 'BSMarE',
        'BSTM' => 'CBTM',
        'BSCJE' => 'CJE',
        'BSIS' => 'BSIS',
        'BLIS' => 'BLIS'
    ];
    
    $coordinator_course = $course_mapping[$student_course['course_code']] ?? null;
    
    if (!$coordinator_course) {
        return null;
    }
    
    // Find coordinator assigned to this course
    $stmt = $conn->prepare("
        SELECT id, full_name, email
        FROM users 
        WHERE role = 'coordinator' 
        AND coordinator_course = ? 
        AND status = 'active'
        LIMIT 1
    ");
    $stmt->execute([$coordinator_course]);
    
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getCoordinatorsByCourse($conn, $course_assignment) {
    $stmt = $conn->prepare("
        SELECT id, full_name, email, coordinator_course
        FROM users 
        WHERE role = 'coordinator' 
        AND coordinator_course = ? 
        AND status = 'active'
    ");
    $stmt->execute([$course_assignment]);
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>