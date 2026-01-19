<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once '../includes/db_connection.php';

try {
    $name = $_POST['name'];
    $expertise = $_POST['expertise'];
    $department = $_POST['department'];
    $email = $_POST['email'];
    $contact = $_POST['contact'];
    $availability = isset($_POST['availability']) ? implode(',', $_POST['availability']) : '';

    $sql = "INSERT INTO panelists (name, expertise, department, email, contact, availability, status) 
            VALUES (?, ?, ?, ?, ?, ?, 'Active')";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$name, $expertise, $department, $email, $contact, $availability]);

    $newId = $conn->lastInsertId();
    
    $response = [
        'success' => true,
        'message' => 'Panelist added successfully',
        'panelist' => [
            'id' => $newId,
            'name' => $name,
            'expertise' => $expertise,
            'department' => $department,
            'email' => $email,
            'contact' => $contact,
            'status' => 'Active'
        ]
    ];
    
    header('Content-Type: application/json');
    echo json_encode($response);

} catch (PDOException $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>