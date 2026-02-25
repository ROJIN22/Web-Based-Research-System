<?php
if (!isset($_SESSION['user_role'])) {
    header("Location: ../index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo ucfirst($_SESSION['user_role']); ?> Dashboard</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<header>
    <h1><?php echo ucfirst($_SESSION['user_role']); ?> Dashboard</h1>
    <nav>
        <a href="../logout.php">Logout</a>
    </nav>
</header>
<main>