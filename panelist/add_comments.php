<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'panelist') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get group details
$group_id = isset($_GET['group_id']) ? $_GET['group_id'] : null;

if (!$group_id) {
    header("Location: assigned_groups.php");
    exit;
}

$stmt = $conn->prepare("
    SELECT rg.*, ds.defense_type, ds.defense_date, ds.defense_time, ds.venue
    FROM research_groups rg
    LEFT JOIN defense_schedules ds ON rg.id = ds.group_id
    WHERE rg.id = ?
");
$stmt->execute([$group_id]);
$group = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$group) {
    header("Location: assigned_groups.php");
    exit;
}
// Get existing comments
$stmt = $conn->prepare("
    SELECT c.*, u.first_name, u.last_name
    FROM comments c
    INNER JOIN users u ON c.panelist_id = u.id
    WHERE c.group_id = ?
    ORDER BY c.comment_date DESC
");
$stmt->execute([$_GET['group_id']]);
$comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle comment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $stmt = $conn->prepare("
            INSERT INTO comments (group_id, panelist_id, comment_text, comment_type, comment_date)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $_GET['group_id'],
            $_SESSION['user_id'],
            $_POST['comment_text'],
            $_POST['comment_type']
        ]);
        $success_message = "Comment added successfully.";
        
        // Refresh comments list
        $stmt = $conn->prepare("
            SELECT c.*, u.first_name, u.last_name
            FROM comments c
            INNER JOIN users u ON c.panelist_id = u.id
            WHERE c.group_id = ?
            ORDER BY c.comment_date DESC
        ");
        $stmt->execute([$_GET['group_id']]);
        $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error_message = "Error adding comment: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Comments - Research System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #1C1C1C;
            --secondary-color: #2C2C2C;
            --accent-color: #D4AF37;
            --accent-hover: #BF9B30;
            --text-light: #FFFFFF;
            --text-dark: #1C1C1C;
            --bg-light: #F8F8F8;
            --bg-dark: #1C1C1C;
            --card-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
            --premium-gradient: linear-gradient(135deg, #1C1C1C 0%, #2C2C2C 100%);
            --gold-gradient: linear-gradient(135deg, #D4AF37 0%, #BF9B30 100%);
            --card-gradient: linear-gradient(135deg, #FFFFFF 0%, #F8F8F8 100%);
            --border-gold: rgba(212, 175, 55, 0.3);
        }

        body {
            background-color: var(--bg-light);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .sidebar {
            background: #181818;
            position: fixed;
            height: 100vh;
            width: 220px;
            padding: 2.5rem 1.2rem 1.2rem 1.2rem;
            box-shadow: 2px 0 24px rgba(212, 175, 55, 0.08);
            border-right: 2px solid #D4AF37;
            overflow-y: auto;
            z-index: 1000;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .sidebar h2 {
            color: #D4AF37;
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 2.5rem;
            letter-spacing: 1px;
            text-align: left;
            width: 100%;
        }

        .sidebar nav ul {
            width: 100%;
            padding: 0;
            margin: 0;
        }

        .nav-link {
            color: #fff !important;
            font-size: 1.08rem;
            font-weight: 500;
            padding: 0.85rem 1.2rem;
            border-radius: 10px;
            margin: 0.3rem 0;
            transition: 
                background 0.18s,
                color 0.18s,
                transform 0.18s;
            display: flex;
            align-items: center;
            gap: 0.9rem;
            width: 100%;
            background: transparent;
            border: none;
        }

        .nav-link i {
            color: #D4AF37;
            font-size: 1.18rem;
            min-width: 22px;
            text-align: center;
        }

        .nav-link.active,
        .nav-link:focus,
        .nav-link:hover {
            background: linear-gradient(90deg, rgba(212,175,55,0.13) 0%, rgba(212,175,55,0.08) 100%);
            color: #D4AF37 !important;
            transform: translateX(6px) scale(1.03);
            font-weight: 600;
        }

        .nav-link.active i,
        .nav-link:focus i,
        .nav-link:hover i {
            color: #fff;
            text-shadow: 0 2px 8px #D4AF37;
        }

        .content {
            margin-left: 250px;
            padding: 2rem;
        }

        .header {
            background: var(--premium-gradient);
            padding: 2.5rem;
            border-radius: 15px;
            margin-bottom: 2rem;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border-gold);
        }

        .header h1 {
            color: var(--accent-color);
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 2px;
        }

        .comment-card {
            background: #ffffff;
            border-radius: 15px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--card-shadow);
            border: 1px solid var(--border-gold);
        }

        .comment-card h2 {
            color: var(--text-dark);
            font-size: 1.8rem;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid var(--accent-color);
        }

        .form-control {
            border: 1px solid var(--border-gold);
            padding: 1rem;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: var(--accent-color);
            box-shadow: 0 0 0 0.2rem rgba(212, 175, 55, 0.25);
        }

        .btn-primary {
            background: var(--premium-gradient);
            border: 1px solid var(--accent-color);
            color: var(--accent-color);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 1rem 2rem;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            background: var(--gold-gradient);
            color: var(--text-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
        }

        .comment-item {
            background: #ffffff;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border: 1px solid var(--border-gold);
            transition: all 0.3s ease;
        }

        .comment-item:hover {
            transform: translateY(-5px);
            box-shadow: var(--card-shadow);
        }

        .commenter-info {
            color: var(--accent-color);
            font-weight: 600;
            margin-bottom: 1rem;
        }

        .comment-type {
            display: inline-block;
            padding: 0.3rem 1rem;
            border-radius: 50px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            margin-left: 1rem;
        }

        .comment-type-suggestion {
            background: rgba(212, 175, 55, 0.1);
            color: var(--accent-color);
            border: 1px solid var(--accent-color);
        }

        .comment-type-feedback {
            background: rgba(40, 167, 69, 0.1);
            color: #28a745;
            border: 1px solid #28a745;
        }

        .comment-type-revision {
            background: rgba(220, 53, 69, 0.1);
            color: #dc3545;
            border: 1px solid #dc3545;
        }

        @media (max-width: 900px) {
            .sidebar {
                width: 100vw;
                height: auto;
                flex-direction: row;
                padding: 1rem 0.5rem;
                border-right: none;
                border-bottom: 2px solid #D4AF37;
            }
            .sidebar nav ul {
                display: flex;
                flex-direction: row;
                width: 100%;
                justify-content: space-around;
            }
            .nav-link {
                padding: 0.7rem 0.7rem;
                font-size: 1rem;
                margin: 0 0.2rem;
                border-radius: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <aside class="sidebar">
            <h2>Research System</h2>
            <nav>
                <ul style="list-style: none; padding: 0; margin: 0;">
                    <li><a href="dashboard.php" class="nav-link"><i class="fas fa-home"></i>Dashboard</a></li>
                    <li><a href="assigned_groups.php" class="nav-link active"><i class="fas fa-users"></i>Assigned Groups</a></li>
                    <li><a href="review_documents.php" class="nav-link"><i class="fas fa-file-alt"></i>Review Documents</a></li>
                    <li><a href="schedule.php" class="nav-link"><i class="fas fa-calendar"></i>Schedule</a></li>
                    <li><a href="minutes.php" class="nav-link"><i class="fas fa-clipboard"></i>Minutes</a></li>
                    <li><a href="profile.php" class="nav-link"><i class="fas fa-user"></i>Profile</a></li>
                    <li><a href="../logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i>Logout</a></li>
                </ul>
            </nav>
        </aside>

        <main class="content">
            <header class="header">
                <h1>Add Comments</h1>
            </header>

            <?php if (isset($success_message)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($success_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($error_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="comment-card">
                <h2>Group Details</h2>
                <!-- In the HTML section, add null checks -->
                <div class="row mb-4">
                    <div class="col-md-8">
                        <p><strong>Group Name:</strong> <?php echo htmlspecialchars($group['group_name'] ?? ''); ?></p>
                        <p><strong>Research Title:</strong> <?php echo htmlspecialchars($group['research_title'] ?? ''); ?></p>
                        <p><strong>Defense Type:</strong> <?php echo htmlspecialchars($group['defense_type'] ?? ''); ?></p>
                        <p><strong>Defense Schedule:</strong> <?php echo htmlspecialchars(($group['defense_date'] ?? '') . ' ' . ($group['defense_time'] ?? '')); ?></p>
                        <p><strong>Venue:</strong> <?php echo htmlspecialchars($group['venue'] ?? ''); ?></p>
                    </div>
                </div>

                <form method="POST" class="mt-4">
                    <div class="mb-4">
                        <label for="comment_type" class="form-label">Comment Type</label>
                        <select class="form-control" id="comment_type" name="comment_type" required>
                            <option value="suggestion">Suggestion</option>
                            <option value="feedback">Feedback</option>
                            <option value="revision">Revision Required</option>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label for="comment_text" class="form-label">Comment</label>
                        <textarea class="form-control" id="comment_text" name="comment_text" rows="5" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-paper-plane me-2"></i>Submit Comment
                    </button>
                </form>
            </div>

            <?php if (!empty($comments)): ?>
            <div class="previous-comments">
                <h2>Previous Comments</h2>
                <?php foreach ($comments as $comment): ?>
                    <div class="comment-item">
                        <div class="commenter-info d-flex justify-content-between align-items-center">
                            <div>
                                <i class="fas fa-user-circle me-2"></i>
                                <?php echo htmlspecialchars($comment['first_name'] . ' ' . $comment['last_name']); ?>
                                <span class="comment-type comment-type-<?php echo htmlspecialchars($comment['comment_type']); ?>">
                                    <?php echo htmlspecialchars(ucfirst($comment['comment_type'])); ?>
                                </span>
                                <span class="text-muted ms-2">
                                    <?php echo htmlspecialchars($comment['comment_date']); ?>
                                </span>
                            </div>
                            <?php if ($comment['panelist_id'] == $_SESSION['user_id']): ?>
                            <div class="comment-actions">
                                <button class="btn btn-link text-warning edit-comment" data-id="<?php echo $comment['id']; ?>" 
                                        data-text="<?php echo htmlspecialchars($comment['comment_text']); ?>"
                                        data-type="<?php echo htmlspecialchars($comment['comment_type']); ?>">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-link text-danger delete-comment" data-id="<?php echo $comment['id']; ?>">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="comment-text">
                            <?php echo nl2br(htmlspecialchars($comment['comment_text'])); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Edit Comment Modal -->
            <div class="modal fade" id="editCommentModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Edit Comment</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <form id="editCommentForm">
                                <input type="hidden" id="edit_comment_id" name="comment_id">
                                <div class="mb-3">
                                    <label for="edit_comment_type" class="form-label">Comment Type</label>
                                    <select class="form-control" id="edit_comment_type" name="comment_type" required>
                                        <option value="suggestion">Suggestion</option>
                                        <option value="feedback">Feedback</option>
                                        <option value="revision">Revision Required</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="edit_comment_text" class="form-label">Comment</label>
                                    <textarea class="form-control" id="edit_comment_text" name="comment_text" rows="5" required></textarea>
                                </div>
                            </form>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary" id="saveEditComment">Save Changes</button>
                        </div>
                    </div>
                </div>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Edit Comment
                const editButtons = document.querySelectorAll('.edit-comment');
                const editModal = new bootstrap.Modal(document.getElementById('editCommentModal'));

                editButtons.forEach(button => {
                    button.addEventListener('click', function() {
                        const commentId = this.dataset.id;
                        const commentText = this.dataset.text;
                        const commentType = this.dataset.type;

                        document.getElementById('edit_comment_id').value = commentId;
                        document.getElementById('edit_comment_text').value = commentText;
                        document.getElementById('edit_comment_type').value = commentType;

                        editModal.show();
                    });
                });

                // Save Edit
                document.getElementById('saveEditComment').addEventListener('click', function() {
                    const formData = new FormData();
                    formData.append('action', 'edit');
                    formData.append('comment_id', document.getElementById('edit_comment_id').value);
                    formData.append('comment_text', document.getElementById('edit_comment_text').value);
                    formData.append('comment_type', document.getElementById('edit_comment_type').value);

                    fetch('update_comment.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            location.reload();
                        } else {
                            alert('Error updating comment: ' + data.message);
                        }
                    });
                });

                // Delete Comment
                const deleteButtons = document.querySelectorAll('.delete-comment');
                deleteButtons.forEach(button => {
                    button.addEventListener('click', function() {
                        if (confirm('Are you sure you want to delete this comment?')) {
                            const commentId = this.dataset.id;
                            const formData = new FormData();
                            formData.append('action', 'delete');
                            formData.append('comment_id', commentId);

                            fetch('update_comment.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => response.json())
                            .then(data => {
                                if (data.success) {
                                    location.reload();
                                } else {
                                    alert('Error deleting comment: ' + data.message);
                                }
                            });
                        }
                    });
                });
            });
            </script>
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>