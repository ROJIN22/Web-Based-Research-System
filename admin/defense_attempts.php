<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

if (isset($_SESSION['user_id'])) {
    require_once('../includes/session_tracker.php');
    $tracker = new SessionTracker($conn);
    $tracker->updateActivity($_SESSION['user_id']);
}

// Get defense attempts with group information
$stmt = $conn->prepare("
    SELECT 
        rg.group_name,
        rg.research_title,
        COUNT(da.id) as total_attempts,
        MAX(da.defense_result) as latest_result,
        MAX(da.created_at) as latest_attempt_date,
        GROUP_CONCAT(CONCAT(da.attempt_number, ': ', da.defense_result) ORDER BY da.attempt_number SEPARATOR ' | ') as attempt_history
    FROM research_groups rg
    LEFT JOIN defense_attempts da ON rg.id = da.group_id
    GROUP BY rg.id, rg.group_name, rg.research_title
    ORDER BY total_attempts DESC, latest_attempt_date DESC
");
$stmt->execute();
$attempts_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!-- HTML structure for displaying attempts -->
<div class="container-fluid">
    <h2><i class="fas fa-history me-3"></i>Defense Attempts Tracking</h2>
    
    <div class="table-responsive">
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>Group Name</th>
                    <th>Research Title</th>
                    <th>Total Attempts</th>
                    <th>Latest Result</th>
                    <th>Attempt History</th>
                    <th>Latest Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($attempts_data as $data): ?>
                <tr>
                    <td><?php echo htmlspecialchars($data['group_name']); ?></td>
                    <td><?php echo htmlspecialchars($data['research_title']); ?></td>
                    <td>
                        <span class="badge <?php echo $data['total_attempts'] > 1 ? 'bg-warning' : 'bg-success'; ?>">
                            <?php echo $data['total_attempts'] ?: 0; ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($data['latest_result']): ?>
                            <span class="badge <?php echo $data['latest_result'] === 'Passed' ? 'bg-success' : 'bg-danger'; ?>">
                                <?php echo $data['latest_result']; ?>
                            </span>
                        <?php else: ?>
                            <span class="badge bg-secondary">No attempts</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($data['attempt_history'] ?: 'No attempts'); ?></td>
                    <td><?php echo $data['latest_attempt_date'] ? date('M j, Y', strtotime($data['latest_attempt_date'])) : 'N/A'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>