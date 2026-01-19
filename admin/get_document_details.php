<?php
session_start();
require_once '../db/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    exit('Unauthorized');
}

$document_id = $_GET['id'] ?? 0;

$query = "SELECT d.*, u.first_name, u.last_name, u.student_id, g.group_name, g.research_title
          FROM documents d
          JOIN users u ON d.user_id = u.id
          LEFT JOIN research_groups g ON u.group_id = g.id
          WHERE d.id = ?";

$stmt = $pdo->prepare($query);
$stmt->execute([$document_id]);
$document = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$document) {
    exit('Document not found');
}
?>

<div class="document-details">
    <div class="row">
        <div class="col-md-6">
            <h6>Document Information</h6>
            <p><strong>Name:</strong> <?php echo htmlspecialchars($document['document_name']); ?></p>
            <p><strong>Type:</strong> <?php echo ucfirst(str_replace('_', ' ', $document['document_type'])); ?></p>
            <p><strong>Upload Date:</strong> <?php echo date('F d, Y H:i', strtotime($document['upload_date'])); ?></p>
        </div>
        <div class="col-md-6">
            <h6>Student Information</h6>
            <p><strong>Name:</strong> <?php echo htmlspecialchars($document['first_name'] . ' ' . $document['last_name']); ?></p>
            <p><strong>Student ID:</strong> <?php echo htmlspecialchars($document['student_id']); ?></p>
            <?php if ($document['group_name']): ?>
                <p><strong>Group:</strong> <?php echo htmlspecialchars($document['group_name']); ?></p>
                <p><strong>Research Title:</strong> <?php echo htmlspecialchars($document['research_title']); ?></p>
            <?php endif; ?>
        </div>
    </div>
    <div class="row mt-3">
        <div class="col-12">
            <h6>Approval Timeline</h6>
            <p><strong>Adviser Approved:</strong> <?php echo date('F d, Y H:i', strtotime($document['adviser_approval_date'])); ?></p>
            <p><strong>Coordinator Approved:</strong> <?php echo date('F d, Y H:i', strtotime($document['coordinator_approval_date'])); ?></p>
            <?php if ($document['admin_reviewed']): ?>
                <p><strong>Admin Reviewed:</strong> Yes</p>
            <?php endif; ?>
        </div>
    </div>
    <div class="row mt-3">
        <div class="col-12">
            <a href="<?php echo htmlspecialchars($document['file_path']); ?>" class="btn btn-primary" target="_blank">
                <i class="fas fa-download"></i> Download Document
            </a>
        </div>
    </div>
</div>