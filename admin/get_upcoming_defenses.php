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

try {
    $stmt = $conn->prepare("SELECT DISTINCT s.*, rg.group_name, rg.research_title, d.name as department_name 
                       FROM defense_schedules s 
                       JOIN research_groups rg ON s.group_id = rg.id 
                       LEFT JOIN departments d ON rg.department_id = d.id
                       WHERE s.defense_date >= CURRENT_DATE 
                       AND (s.status IS NULL OR s.status != 'completed')
                       ORDER BY s.defense_date ASC");
    $stmt->execute();
    $upcoming_defenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($upcoming_defenses)) {
        echo '<p class="text-muted text-center">No upcoming defenses scheduled</p>';
    } else {
        foreach($upcoming_defenses as $defense) {
            ?>
            <div class="upcoming-event">
                <h6><?php echo htmlspecialchars($defense['group_name']); ?></h6>
                <p class="mb-1">
                    <i class="fas fa-building"></i>
                    <?php echo htmlspecialchars($defense['department_name'] ?? 'No Department'); ?>
                </p>
                <p class="mb-1"><?php echo htmlspecialchars(ucfirst($defense['defense_type']) . ' Defense'); ?></p>
                <small class="text-muted">
                    <?php 
                        $date = new DateTime($defense['defense_date'] . ' ' . $defense['defense_time']);
                        echo $date->format('F j, Y - g:i A'); 
                    ?>
                </small>
                <div class="mt-2">
                    <button class="btn btn-sm btn-primary" onclick="editDefense(<?php echo $defense['id']; ?>)">
                        <i class="fas fa-edit"></i> Edit
                    </button>
                    <button class="btn btn-sm btn-danger" onclick="deleteDefense(<?php echo $defense['id']; ?>)">
                        <i class="fas fa-trash"></i> Delete
                    </button>
                </div>
            </div>
            <hr>
            <?php
        }
    }
} catch (Exception $e) {
    echo '<p class="text-danger text-center">Error loading upcoming defenses</p>';
}
?>