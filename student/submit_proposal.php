<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    include '../db/connection.php';

    $title = $_POST['title'];
    $description = $_POST['description'];
    $group_id = $_SESSION['user_id']; // Assuming group_id is linked to the user_id

    // Add after session check
    $stmt = $conn->prepare("
        SELECT gm.role FROM group_members gm WHERE gm.user_id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $user_role = $stmt->fetchColumn();

    if ($user_role !== 'leader') {
        $_SESSION['error'] = "Only group leaders can submit proposals.";
        header("Location: dashboard.php");
        exit;
    }

    $stmt = $conn->prepare("INSERT INTO research_proposals (group_id, title, description) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $group_id, $title, $description);
    $stmt->execute();

    $success = "Proposal submitted successfully!";
}
?>

<?php include '../includes/header.php'; ?>
<section>
    <h2>Submit Research Proposal</h2>
    <?php if (isset($success)) echo "<p class='success'>$success</p>"; ?>
    <form method="POST">
        <label for="title">Title:</label>
        <input type="text" name="title" id="title" required>
        <label for="description">Description:</label>
        <textarea name="description" id="description" required></textarea>
        <button type="submit">Submit Proposal</button>
    </form>
</section>
<?php include '../includes/footer.php'; ?>