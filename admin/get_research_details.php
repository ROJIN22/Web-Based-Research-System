<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('HTTP/1.0 403 Forbidden');
    exit('Access denied');
}

// Include database connection
include '../db/database.php';

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

if (!isset($_GET['id'])) {
    header('HTTP/1.0 400 Bad Request');
    exit('Research ID is required');
}

$id = intval($_GET['id']);

// Fetch detailed research information
$query = "
    SELECT 
        rg.id,
        rg.group_name,
        rg.research_title,
        rg.status,
        ROUND(AVG(re.total_score), 2) as avg_score,
        COUNT(DISTINCT re.panelist_id) as evaluators_count
    FROM research_groups rg
    LEFT JOIN research_evaluations re ON rg.id = re.research_id
    WHERE rg.id = :id
    GROUP BY rg.id, rg.group_name, rg.research_title, rg.status
";

$stmt = $conn->prepare($query);
$stmt->bindParam(':id', $id, PDO::PARAM_INT);
$stmt->execute();
$research = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$research) {
    header('HTTP/1.0 404 Not Found');
    exit('Research not found');
}

// Return JSON response
header('Content-Type: application/json');
echo json_encode($research);