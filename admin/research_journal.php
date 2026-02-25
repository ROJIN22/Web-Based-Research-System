<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Handle journal entry submission
if ($_POST && isset($_POST['add_entry'])) {
    $stmt = $conn->prepare("INSERT INTO research_journal (group_id, entry_title, entry_content, entry_type, created_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    $stmt->execute([$_POST['group_id'], $_POST['entry_title'], $_POST['entry_content'], $_POST['entry_type'], $_SESSION['user_id']]);
}

// Get journal entries
$entries = $conn->query("
    SELECT rj.*, rg.group_name, u.first_name, u.last_name
    FROM research_journal rj
    JOIN research_groups rg ON rj.group_id = rg.id
    JOIN users u ON rj.created_by = u.id
    ORDER BY rj.created_at DESC
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Journal & Documentation</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/animate.css@4.1.1/animate.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --primary-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --accent-yellow: #f59e0b;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
        }

        body {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 50%, var(--light-yellow) 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            animation: fadeIn 1s ease-in;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideInDown {
            from {
                transform: translateY(-100px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        @keyframes slideInUp {
            from {
                transform: translateY(50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        @keyframes bounce {
            0%, 20%, 53%, 80%, 100% {
                transform: translate3d(0,0,0);
            }
            40%, 43% {
                transform: translate3d(0, -10px, 0);
            }
            70% {
                transform: translate3d(0, -5px, 0);
            }
            90% {
                transform: translate3d(0, -2px, 0);
            }
        }

        .main-container {
            background: var(--pure-white);
            border-radius: 25px;
            box-shadow: 0 20px 40px rgba(30, 58, 138, 0.1);
            margin: 20px;
            overflow: hidden;
            animation: slideInDown 0.8s ease-out;
        }

        .header-section {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            color: var(--pure-white);
            padding: 3rem 2rem;
            position: relative;
            overflow: hidden;
        }

        .header-section::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 100%;
            height: 200%;
            background: var(--primary-yellow);
            opacity: 0.1;
            transform: rotate(15deg);
            animation: pulse 4s infinite;
        }

        .header-content {
            position: relative;
            z-index: 2;
        }

        .header-title {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
            animation: bounce 2s infinite;
        }

        .header-subtitle {
            font-size: 1.2rem;
            opacity: 0.9;
            animation: slideInUp 1s ease-out 0.3s both;
        }

        .form-card {
            background: var(--pure-white);
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(30, 58, 138, 0.08);
            margin: 2rem;
            padding: 2rem;
            border: 2px solid var(--light-blue);
            animation: slideInUp 0.8s ease-out 0.2s both;
            transition: all 0.3s ease;
        }

        .form-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(30, 58, 138, 0.15);
        }

        .form-card-header {
            background: linear-gradient(135deg, var(--primary-yellow) 0%, var(--accent-yellow) 100%);
            color: var(--primary-blue);
            padding: 1.5rem;
            margin: -2rem -2rem 2rem -2rem;
            border-radius: 20px 20px 0 0;
            font-weight: bold;
            font-size: 1.3rem;
            animation: slideInDown 0.8s ease-out 0.4s both;
        }

        .form-control, .form-select {
            border: 2px solid var(--light-blue);
            border-radius: 15px;
            padding: 12px 16px;
            transition: all 0.3s ease;
            background: var(--pure-white);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 0.2rem rgba(59, 130, 246, 0.25);
            transform: scale(1.02);
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, var(--primary-blue) 0%, var(--secondary-blue) 100%);
            border: none;
            border-radius: 15px;
            padding: 12px 30px;
            font-weight: bold;
            color: var(--pure-white);
            transition: all 0.3s ease;
            animation: pulse 2s infinite;
        }

        .btn-primary-custom:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(30, 58, 138, 0.3);
            animation: none;
        }

        .journal-entry {
            background: var(--pure-white);
            border-radius: 20px;
            box-shadow: 0 8px 25px rgba(30, 58, 138, 0.08);
            margin: 1.5rem 2rem;
            border-left: 5px solid var(--primary-yellow);
            transition: all 0.3s ease;
            animation: slideInUp 0.6s ease-out;
        }

        .journal-entry:hover {
            transform: translateX(10px);
            box-shadow: 0 12px 35px rgba(30, 58, 138, 0.15);
            border-left-color: var(--secondary-blue);
        }

        .journal-entry:nth-child(even) {
            animation-delay: 0.1s;
        }

        .journal-entry:nth-child(odd) {
            animation-delay: 0.2s;
        }

        .entry-header {
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--pure-white) 100%);
            padding: 1.5rem;
            border-radius: 20px 20px 0 0;
            border-bottom: 2px solid var(--light-yellow);
        }

        .entry-title {
            color: var(--primary-blue);
            font-weight: bold;
            font-size: 1.2rem;
            margin: 0;
        }

        .entry-badge {
            background: linear-gradient(135deg, var(--primary-yellow) 0%, var(--accent-yellow) 100%);
            color: var(--primary-blue);
            border-radius: 20px;
            padding: 8px 16px;
            font-weight: bold;
            animation: bounce 2s infinite;
        }

        .entry-content {
            padding: 2rem;
            color: #374151;
            line-height: 1.6;
        }

        .entry-meta {
            background: var(--light-gray);
            padding: 1rem 2rem;
            border-radius: 0 0 20px 20px;
            color: #6b7280;
            font-size: 0.9rem;
        }

        .floating-icon {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: linear-gradient(135deg, var(--primary-yellow) 0%, var(--accent-yellow) 100%);
            color: var(--primary-blue);
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 10px 25px rgba(251, 191, 36, 0.3);
            animation: bounce 2s infinite;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .floating-icon:hover {
            transform: scale(1.1);
            animation: none;
        }

        .stats-container {
            display: flex;
            gap: 1rem;
            margin: 2rem;
            animation: slideInUp 0.8s ease-out 0.6s both;
        }

        .stat-card {
            flex: 1;
            background: var(--pure-white);
            border-radius: 15px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 8px 25px rgba(30, 58, 138, 0.08);
            border: 2px solid var(--light-blue);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: var(--primary-yellow);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: var(--primary-blue);
            animation: pulse 2s infinite;
        }

        .stat-label {
            color: #6b7280;
            font-size: 0.9rem;
            margin-top: 0.5rem;
        }

        @media (max-width: 768px) {
            .header-title {
                font-size: 2rem;
            }
            
            .main-container {
                margin: 10px;
            }
            
            .form-card, .journal-entry {
                margin: 1rem;
            }
            
            .stats-container {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="main-container">
        <!-- Header Section -->
        <div class="header-section">
            <div class="header-content">
                <h1 class="header-title">
                    <i class="fas fa-book-open me-3"></i>
                    Research Journal & Documentation
                </h1>
                <p class="header-subtitle">
                    <i class="fas fa-lightbulb me-2"></i>
                    Track progress, document findings, and manage research activities
                </p>
            </div>
        </div>

        <!-- Statistics Section -->
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-number"><?php echo count($entries); ?></div>
                <div class="stat-label">Total Entries</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count(array_unique(array_column($entries, 'group_id'))); ?></div>
                <div class="stat-label">Active Groups</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count(array_filter($entries, function($e) { return date('Y-m-d', strtotime($e['created_at'])) === date('Y-m-d'); })); ?></div>
                <div class="stat-label">Today's Entries</div>
            </div>
        </div>

        <!-- Add Journal Entry Form -->
        <div class="form-card">
            <div class="form-card-header">
                <i class="fas fa-plus-circle me-2"></i>
                Add New Journal Entry
            </div>
            <form method="POST">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-primary">
                            <i class="fas fa-users me-2"></i>
                            Research Group
                        </label>
                        <select name="group_id" class="form-select" required>
                            <option value="">Select Research Group</option>
                            <?php 
                            $groups = $conn->query("SELECT id, group_name FROM research_groups ORDER BY group_name")->fetchAll();
                            foreach ($groups as $group): 
                            ?>
                                <option value="<?php echo $group['id']; ?>"><?php echo htmlspecialchars($group['group_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-primary">
                            <i class="fas fa-tag me-2"></i>
                            Entry Type
                        </label>
                        <select name="entry_type" class="form-select" required>
                            <option value="">Select Entry Type</option>
                            <option value="Progress Update">📈 Progress Update</option>
                            <option value="Meeting Notes">📝 Meeting Notes</option>
                            <option value="Research Findings">🔬 Research Findings</option>
                            <option value="Milestone">🎯 Milestone</option>
                            <option value="Issue/Challenge">⚠️ Issue/Challenge</option>
                        </select>
                    </div>
                </div>
                <div class="mt-3">
                    <label class="form-label fw-bold text-primary">
                        <i class="fas fa-heading me-2"></i>
                        Entry Title
                    </label>
                    <input type="text" name="entry_title" class="form-control" placeholder="Enter a descriptive title for your journal entry" required>
                </div>
                <div class="mt-3">
                    <label class="form-label fw-bold text-primary">
                        <i class="fas fa-edit me-2"></i>
                        Content
                    </label>
                    <textarea name="entry_content" class="form-control" rows="6" placeholder="Write your journal entry content here..." required></textarea>
                </div>
                <div class="mt-4">
                    <button type="submit" name="add_entry" class="btn btn-primary-custom">
                        <i class="fas fa-save me-2"></i>
                        Save Journal Entry
                    </button>
                </div>
            </form>
        </div>
        
        <!-- Journal Entries -->
        <div class="entries-section">
            <?php if (empty($entries)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-book-open fa-4x text-muted mb-3"></i>
                    <h4 class="text-muted">No journal entries yet</h4>
                    <p class="text-muted">Start documenting your research journey by adding your first entry above.</p>
                </div>
            <?php else: ?>
                <?php foreach ($entries as $index => $entry): ?>
                    <div class="journal-entry" style="animation-delay: <?php echo $index * 0.1; ?>s">
                        <div class="entry-header d-flex justify-content-between align-items-center">
                            <h6 class="entry-title">
                                <i class="fas fa-file-alt me-2"></i>
                                <?php echo htmlspecialchars($entry['entry_title']); ?>
                            </h6>
                            <span class="entry-badge">
                                <?php echo htmlspecialchars($entry['entry_type']); ?>
                            </span>
                        </div>
                        <div class="entry-content">
                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($entry['entry_content'])); ?></p>
                        </div>
                        <div class="entry-meta">
                            <div class="row">
                                <div class="col-md-4">
                                    <i class="fas fa-users me-1"></i>
                                    <strong>Group:</strong> <?php echo htmlspecialchars($entry['group_name']); ?>
                                </div>
                                <div class="col-md-4">
                                    <i class="fas fa-user me-1"></i>
                                    <strong>By:</strong> <?php echo htmlspecialchars($entry['first_name'] . ' ' . $entry['last_name']); ?>
                                </div>
                                <div class="col-md-4">
                                    <i class="fas fa-clock me-1"></i>
                                    <strong>Date:</strong> <?php echo date('M j, Y g:i A', strtotime($entry['created_at'])); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Floating Action Button -->
    <div class="floating-icon" onclick="document.querySelector('.form-card').scrollIntoView({behavior: 'smooth'})">
        <i class="fas fa-plus"></i>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add smooth scrolling and enhanced interactions
        document.addEventListener('DOMContentLoaded', function() {
            // Animate elements on scroll
            const observerOptions = {
                threshold: 0.1,
                rootMargin: '0px 0px -50px 0px'
            };

            const observer = new IntersectionObserver(function(entries) {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.style.opacity = '1';
                        entry.target.style.transform = 'translateY(0)';
                    }
                });
            }, observerOptions);

            // Observe all journal entries
            document.querySelectorAll('.journal-entry').forEach(entry => {
                entry.style.opacity = '0';
                entry.style.transform = 'translateY(30px)';
                entry.style.transition = 'all 0.6s ease';
                observer.observe(entry);
            });

            // Add hover effects to form elements
            document.querySelectorAll('.form-control, .form-select').forEach(element => {
                element.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'scale(1.02)';
                    this.parentElement.style.transition = 'transform 0.3s ease';
                });
                
                element.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'scale(1)';
                });
            });
        });
    </script>
</body>
</html>