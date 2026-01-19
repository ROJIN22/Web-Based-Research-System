<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

require_once('../db/database.php');

// Function to check if panelist has voted for a student title
function hasVotedForStudentTitle($conn, $submission_id, $panelist_id) {
    $stmt = $conn->prepare("SELECT vote_type FROM student_title_votes WHERE submission_id = ? AND panelist_id = ?");
    $stmt->execute([$submission_id, $panelist_id]);
    return $stmt->fetchColumn();
}

// Function to check if panelist has voted on any title in a group
function hasVotedOnAnyTitleInGroup($conn, $group_id, $panelist_id) {
    $stmt = $conn->prepare("
        SELECT COUNT(*) 
        FROM student_title_votes stv 
        INNER JOIN student_title_submissions sts ON stv.submission_id = sts.id 
        WHERE sts.group_id = ? AND stv.panelist_id = ?
    ");
    $stmt->execute([$group_id, $panelist_id]);
    return $stmt->fetchColumn() > 0;
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    $submission_id = $input['submission_id'] ?? null;
    $vote_type = $input['vote_type'] ?? null;
    $group_id = $input['group_id'] ?? null;
    $panelist_id = $_SESSION['user_id'];
    
    if (!$submission_id || !$vote_type || !$group_id) {
        echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
        exit;
    }
    
    if (!in_array($vote_type, ['upvote', 'downvote'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid vote type']);
        exit;
    }
    
    try {
        // Check if panelist has already voted on any title in this group
        if (hasVotedOnAnyTitleInGroup($conn, $group_id, $panelist_id)) {
            echo json_encode([
                'success' => false, 
                'message' => 'You have already voted on a title in this group. Only one vote per group is allowed.'
            ]);
            exit;
        }
        
        // Check if the submission exists and belongs to the specified group
        $stmt = $conn->prepare("SELECT group_id FROM student_title_submissions WHERE id = ?");
        $stmt->execute([$submission_id]);
        $submission_group = $stmt->fetchColumn();
        
        if (!$submission_group || $submission_group != $group_id) {
            echo json_encode(['success' => false, 'message' => 'Invalid submission or group mismatch']);
            exit;
        }
        
        // Insert the vote
        $stmt = $conn->prepare("
            INSERT INTO student_title_votes (submission_id, panelist_id, vote_type, created_at) 
            VALUES (?, ?, ?, NOW())
        ");
        
        if ($stmt->execute([$submission_id, $panelist_id, $vote_type])) {
            echo json_encode(['success' => true, 'message' => 'Vote recorded successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to record vote']);
        }
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>