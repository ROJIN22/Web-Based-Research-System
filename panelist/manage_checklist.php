<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get assigned groups
$stmt = $conn->prepare("
    SELECT rg.id, rg.group_name, rg.research_title,
           u.full_name as advisor_name
    FROM research_groups rg
    INNER JOIN defense_schedules ds ON rg.id = ds.group_id
    INNER JOIN panel_assignments pa ON ds.id = pa.defense_id
    INNER JOIN users u ON rg.advisor_id = u.id
    WHERE pa.panelist_id = ?
    GROUP BY rg.id
");
$stmt->execute([$_SESSION['user_id']]);
$assigned_groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// View-only access to checklists
$group_id = isset($_GET['group_id']) ? $_GET['group_id'] : null;
$checklist_items = [];

if ($group_id) {
    $stmt = $conn->prepare("
        SELECT ci.*, u.full_name as verified_by
        FROM checklist_items ci
        LEFT JOIN users u ON ci.verified_by = u.id
        WHERE ci.group_id = ?
        ORDER BY ci.id ASC
    ");
    $stmt->execute([$group_id]);
    $checklist_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Research Checklist - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <div class="container mt-4">
        <h2>Manage Research Checklists</h2>
        
        <?php if (isset($success)): ?>
            <div class="alert alert-success">
                <?php echo $success; ?>
            </div>
        <?php endif; ?>

        <?php foreach ($assigned_groups as $group): ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><?php echo htmlspecialchars($group['group_name']); ?></h5>
                    <small class="text-muted"><?php echo htmlspecialchars($group['research_title']); ?></small>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="group_id" value="<?php echo $group['id']; ?>">
                        
                        <div id="checklist-items-<?php echo $group['id']; ?>">
                            <?php 
                            $items = $group['checklist'] ? explode("\n", $group['checklist']) : [
                                "Research Proposal Development",
                                "Research Proposal Defense",
                                "Chapter 1: Introduction",
                                "Chapter 2: Review of Related Literature",
                                "Chapter 3: Research Methodology",
                                "Data Collection",
                                "Data Analysis",
                                "Chapter 4: Results and Discussion",
                                "Chapter 5: Conclusion and Recommendations",
                                "Final Manuscript",
                                "Final Defense"
                            ];
                            foreach ($items as $index => $item): 
                            ?>
                                <div class="input-group mb-2">
                                    <input type="text" class="form-control" 
                                           name="checklist[]" 
                                           value="<?php echo htmlspecialchars($item); ?>">
                                    <button type="button" class="btn btn-danger" onclick="removeItem(this)">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <button type="button" class="btn btn-secondary mb-3" 
                                onclick="addItem('checklist-items-<?php echo $group['id']; ?>')">
                            <i class="fas fa-plus me-2"></i>Add Item
                        </button>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save Checklist
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <script>
    function addItem(containerId) {
        const container = document.getElementById(containerId);
        const div = document.createElement('div');
        div.className = 'input-group mb-2';
        div.innerHTML = `
            <input type="text" class="form-control" name="checklist[]" value="">
            <button type="button" class="btn btn-danger" onclick="removeItem(this)">
                <i class="fas fa-times"></i>
            </button>
        `;
        container.appendChild(div);
    }

    function removeItem(button) {
        button.closest('.input-group').remove();
    }
    </script>
</body>
</html>