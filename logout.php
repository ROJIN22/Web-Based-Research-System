<?php
// Start the session
session_start();

// Add before session destruction
if (isset($_SESSION['user_id'])) {
    require_once('includes/session_tracker.php');
    require_once('db/database.php');
    $tracker = new SessionTracker($conn);
    $tracker->logoutUser($_SESSION['user_id']);
}

// Unset all session variables
$_SESSION = array();

// Destroy the session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time()-3600, '/');
}

// Destroy the session
session_destroy();

// Redirect to login page
header("Location: index.php");
exit();
?>