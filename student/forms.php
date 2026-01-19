<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'student') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Get available forms
try {
    $stmt = $conn->prepare("
        SELECT * FROM forms 
        WHERE status = 'active'
        ORDER BY category, created_at DESC
    ");
    $stmt->execute();
    $forms = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Group forms by category
    $grouped_forms = [];
    foreach ($forms as $form) {
        $grouped_forms[$form['category']][] = $form;
    }
} catch (PDOException $e) {
    $error_message = "Database error: Please try again later.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forms - Research System</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Poppins:wght@400;600&display=swap');

        /* Root color variables - Blue, White, Yellow theme */
        :root {
            --primary-blue: #1e3a8a;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --yellow-accent: #fbbf24;
            --golden-yellow: #f59e0b;
            --text-dark: #1f2937;
            --text-light: #ffffff;
            --white-bg: #ffffff;
            --light-bg: #f8fafc;
            --border-color: #e5e7eb;
            --blue-gradient: linear-gradient(135deg, #1e3a8a, #3b82f6);
            --yellow-gradient: linear-gradient(135deg, #fbbf24, #f59e0b);
            --shadow-color: rgba(30, 58, 138, 0.15);
        }
        
        body {
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            font-family: 'Poppins', sans-serif;
            color: var(--text-dark);
            animation: fadeIn 1s ease-in-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .main-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem;
            position: relative;
        }

        /* Back Button */
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: var(--white-bg);
            color: var(--primary-blue);
            text-decoration: none;
            border-radius: 50px;
            border: 2px solid var(--primary-blue);
            font-weight: 500;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .back-button:hover {
            background: var(--primary-blue);
            color: var(--white-bg);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -3px rgba(37, 99, 235, 0.3);
        }

        /* Page Header */
        .page-header {
            text-align: center;
            margin-bottom: 3rem;
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            font-family: 'Playfair Display', serif;
            background: var(--blue-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
        }

        .page-subtitle {
            color: var(--text-dark);
            font-size: 1.1rem;
            font-weight: 400;
        }

        /* Card Styling */
        .card {
            background-color: var(--white-bg);
            border: 2px solid var(--light-blue);
            border-radius: 15px;
            box-shadow: 0 8px 30px var(--shadow-color);
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px var(--shadow-color);
        }

        .card-header {
            background: var(--light-bg);
            border-bottom: 2px solid var(--yellow-accent);
        }

        /* Tab Navigation */
        .nav-tabs {
            border-bottom: 3px solid var(--yellow-accent);
        }

        .nav-tabs .nav-link {
            color: var(--text-dark);
            border: none;
            border-bottom: 3px solid transparent;
            padding: 1rem 1.5rem;
            font-weight: 600;
            transition: all 0.3s ease;
            position: relative;
            background: var(--white-bg);
            margin-right: 5px;
            border-radius: 10px 10px 0 0;
        }
        
        .nav-tabs .nav-link:before {
            content: '';
            position: absolute;
            bottom: -3px;
            left: 50%;
            width: 0;
            height: 3px;
            background: var(--yellow-gradient);
            transition: all 0.4s ease;
            transform: translateX(-50%);
        }

        .nav-tabs .nav-link.active,
        .nav-tabs .nav-link:hover {
            color: var(--text-light);
            background: var(--blue-gradient);
            border-bottom-color: var(--yellow-accent);
        }
        
        .nav-tabs .nav-link.active:before,
        .nav-tabs .nav-link:hover:before {
            width: 80%;
        }

        /* Form Items */
        .form-item {
            background: var(--white-bg);
            border: 1px solid var(--border-color);
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .form-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            width: 4px;
            height: 100%;
            background: var(--blue-gradient);
            transform: scaleY(0);
            transition: transform 0.3s ease;
        }

        .form-item:hover {
            transform: translateX(8px);
            box-shadow: 0 10px 25px -3px var(--shadow-color);
            border-color: var(--primary-blue);
        }

        .form-item:hover::before {
            transform: scaleY(1);
        }

        .form-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .form-info {
            flex: 1;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .form-icon {
            width: 50px;
            height: 50px;
            background: var(--yellow-gradient);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            color: var(--text-dark);
            flex-shrink: 0;
        }

        .form-details h6 {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.25rem;
        }

        .form-description {
            color: var(--text-dark);
            font-size: 0.9rem;
            margin-bottom: 0.25rem;
            opacity: 0.7;
        }

        .form-date {
            color: var(--text-dark);
            font-size: 0.8rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
            opacity: 0.6;
        }

        /* Download Button */
        .download-btn {
            background: var(--blue-gradient);
            color: var(--text-light);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 50px;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 4px 6px -1px var(--shadow-color);
        }

        .download-btn:hover {
            background: var(--yellow-gradient);
            color: var(--text-dark);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -3px rgba(251, 191, 36, 0.4);
        }

        .download-btn i {
            transition: transform 0.3s ease;
        }

        .download-btn:hover i {
            transform: translateY(-1px);
        }

        /* Alert Styles */
        .alert {
            border: none;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            font-weight: 500;
        }

        .alert-danger {
            background: linear-gradient(135deg, #fef2f2, #fee2e2);
            color: #dc2626;
            border-left: 4px solid #dc2626;
        }

        .alert-info {
            background: var(--light-blue);
            color: var(--primary-blue);
            border-left: 4px solid var(--yellow-accent);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            background: var(--white-bg);
            border-radius: 20px;
            box-shadow: 0 10px 25px -3px rgba(0, 0, 0, 0.1);
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--yellow-accent);
            margin-bottom: 1rem;
        }

        .empty-state h3 {
            color: var(--text-dark);
            margin-bottom: 0.5rem;
        }

        .empty-state p {
            color: var(--text-dark);
            opacity: 0.7;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .main-container {
                padding: 1rem;
            }

            .page-title {
                font-size: 2rem;
            }

            .nav-tabs .nav-link {
                padding: 0.75rem 1rem;
                font-size: 0.9rem;
            }

            .form-content {
                flex-direction: column;
                align-items: stretch;
                gap: 1rem;
            }

            .form-info {
                flex-direction: column;
                align-items: flex-start;
                text-align: left;
            }

            .download-btn {
                align-self: flex-start;
            }
        }

        /* Animation */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .card {
            animation: fadeInUp 0.6s ease-out;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i>
            Back to Dashboard
        </a>

        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-file-alt"></i>
                Available Forms
            </h1>
            <p class="page-subtitle">Download and access all available research forms</p>
        </div>

        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <?php if (empty($grouped_forms)): ?>
            <div class="empty-state">
                <i class="fas fa-file-alt"></i>
                <h3>No Forms Available</h3>
                <p>There are currently no forms available for download. Please check back later.</p>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" id="formTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?php echo isset($grouped_forms['proposal']) ? 'active' : ''; ?>" 
                                    id="proposal-tab" data-bs-toggle="tab" data-bs-target="#proposalForms" 
                                    type="button" role="tab">
                                <i class="fas fa-file-alt me-2"></i>TITLE HEARING PHASE
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?php echo !isset($grouped_forms['proposal']) && isset($grouped_forms['defense']) ? 'active' : ''; ?>" 
                                    id="defense-tab" data-bs-toggle="tab" data-bs-target="#defenseForms" 
                                    type="button" role="tab">
                                <i class="fas fa-shield-alt me-2"></i>PROPOSAL PHASE
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?php echo !isset($grouped_forms['proposal']) && !isset($grouped_forms['defense']) && isset($grouped_forms['evaluation']) ? 'active' : ''; ?>" 
                                    id="evaluation-tab" data-bs-toggle="tab" data-bs-target="#evaluationForms" 
                                    type="button" role="tab">
                                <i class="fas fa-clipboard-check me-2"></i>FINAL ORAL DEFENSE PHASE
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?php echo !isset($grouped_forms['proposal']) && !isset($grouped_forms['defense']) && !isset($grouped_forms['evaluation']) && isset($grouped_forms['redefense']) ? 'active' : ''; ?>" 
                                    id="redefense-tab" data-bs-toggle="tab" data-bs-target="#redefenseForms" 
                                    type="button" role="tab">
                                <i class="fas fa-redo-alt me-2"></i>RE-DEFENSE PHASE
                            </button>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content p-2">
                        <!-- Title Hearing Phase (Proposal) Forms Tab -->
                        <div class="tab-pane fade <?php echo isset($grouped_forms['proposal']) ? 'show active' : ''; ?>" 
                             id="proposalForms" role="tabpanel">
                            <?php if (isset($grouped_forms['proposal'])): ?>
                                <?php foreach ($grouped_forms['proposal'] as $form): ?>
                                    <div class="form-item">
                                        <div class="form-content">
                                            <div class="form-info">
                                                <div class="form-icon">
                                                    <i class="fas fa-file-word"></i>
                                                </div>
                                                <div class="form-details">
                                                    <h6><?php echo htmlspecialchars($form['form_name']); ?></h6>
                                                    <div class="form-description">
                                                        <?php echo htmlspecialchars($form['description']); ?>
                                                    </div>
                                                    <div class="form-date">
                                                        <i class="fas fa-calendar-alt"></i>
                                                        Added: <?php echo date('F d, Y', strtotime($form['created_at'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <a href="../uploads/forms/<?php echo htmlspecialchars($form['file_path']); ?>" 
                                               class="download-btn" download>
                                                <i class="fas fa-download"></i>
                                                Download
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="empty-state">
                                    <i class="fas fa-file-alt"></i>
                                    <h5>No Title Hearing Phase Forms Available</h5>
                                    <p>There are currently no forms available for this phase.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Proposal Phase (Defense) Forms Tab -->
                        <div class="tab-pane fade <?php echo !isset($grouped_forms['proposal']) && isset($grouped_forms['defense']) ? 'show active' : ''; ?>" 
                             id="defenseForms" role="tabpanel">
                            <?php if (isset($grouped_forms['defense'])): ?>
                                <?php foreach ($grouped_forms['defense'] as $form): ?>
                                    <div class="form-item">
                                        <div class="form-content">
                                            <div class="form-info">
                                                <div class="form-icon">
                                                    <i class="fas fa-file-word"></i>
                                                </div>
                                                <div class="form-details">
                                                    <h6><?php echo htmlspecialchars($form['form_name']); ?></h6>
                                                    <div class="form-description">
                                                        <?php echo htmlspecialchars($form['description']); ?>
                                                    </div>
                                                    <div class="form-date">
                                                        <i class="fas fa-calendar-alt"></i>
                                                        Added: <?php echo date('F d, Y', strtotime($form['created_at'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <a href="../uploads/forms/<?php echo htmlspecialchars($form['file_path']); ?>" 
                                               class="download-btn" download>
                                                <i class="fas fa-download"></i>
                                                Download
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="empty-state">
                                    <i class="fas fa-shield-alt"></i>
                                    <h5>No Proposal Phase Forms Available</h5>
                                    <p>There are currently no forms available for this phase.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Final Oral Defense Phase (Evaluation) Forms Tab -->
                        <div class="tab-pane fade <?php echo !isset($grouped_forms['proposal']) && !isset($grouped_forms['defense']) && isset($grouped_forms['evaluation']) ? 'show active' : ''; ?>" 
                             id="evaluationForms" role="tabpanel">
                            <?php if (isset($grouped_forms['evaluation'])): ?>
                                <?php foreach ($grouped_forms['evaluation'] as $form): ?>
                                    <div class="form-item">
                                        <div class="form-content">
                                            <div class="form-info">
                                                <div class="form-icon">
                                                    <i class="fas fa-file-word"></i>
                                                </div>
                                                <div class="form-details">
                                                    <h6><?php echo htmlspecialchars($form['form_name']); ?></h6>
                                                    <div class="form-description">
                                                        <?php echo htmlspecialchars($form['description']); ?>
                                                    </div>
                                                    <div class="form-date">
                                                        <i class="fas fa-calendar-alt"></i>
                                                        Added: <?php echo date('F d, Y', strtotime($form['created_at'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <a href="../uploads/forms/<?php echo htmlspecialchars($form['file_path']); ?>" 
                                               class="download-btn" download>
                                                <i class="fas fa-download"></i>
                                                Download
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="empty-state">
                                    <i class="fas fa-clipboard-check"></i>
                                    <h5>No Final Oral Defense Phase Forms Available</h5>
                                    <p>There are currently no forms available for this phase.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Re-Defense Phase Forms Tab -->
                        <div class="tab-pane fade <?php echo !isset($grouped_forms['proposal']) && !isset($grouped_forms['defense']) && !isset($grouped_forms['evaluation']) && isset($grouped_forms['redefense']) ? 'show active' : ''; ?>" 
                             id="redefenseForms" role="tabpanel">
                            <?php if (isset($grouped_forms['redefense'])): ?>
                                <?php foreach ($grouped_forms['redefense'] as $form): ?>
                                    <div class="form-item">
                                        <div class="form-content">
                                            <div class="form-info">
                                                <div class="form-icon">
                                                    <i class="fas fa-file-word"></i>
                                                </div>
                                                <div class="form-details">
                                                    <h6><?php echo htmlspecialchars($form['form_name']); ?></h6>
                                                    <div class="form-description">
                                                        <?php echo htmlspecialchars($form['description']); ?>
                                                    </div>
                                                    <div class="form-date">
                                                        <i class="fas fa-calendar-alt"></i>
                                                        Added: <?php echo date('F d, Y', strtotime($form['created_at'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <a href="../uploads/forms/<?php echo htmlspecialchars($form['file_path']); ?>" 
                                               class="download-btn" download>
                                                <i class="fas fa-download"></i>
                                                Download
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="empty-state">
                                    <i class="fas fa-redo-alt"></i>
                                    <h5>No Re-Defense Phase Forms Available</h5>
                                    <p>There are currently no forms available for this phase.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Initialize the first available tab as active
        document.addEventListener('DOMContentLoaded', function() {
            const tabs = document.querySelectorAll('.nav-link');
            const tabPanes = document.querySelectorAll('.tab-pane');
            
            // Find the first tab that has content
            let firstActiveTab = null;
            let firstActivePane = null;
            
            for (let i = 0; i < tabs.length; i++) {
                const targetId = tabs[i].getAttribute('data-bs-target').substring(1);
                const targetPane = document.getElementById(targetId);
                
                if (targetPane && !targetPane.querySelector('.empty-state')) {
                    firstActiveTab = tabs[i];
                    firstActivePane = targetPane;
                    break;
                }
            }
            
            // If we found a tab with content, make it active
            if (firstActiveTab && firstActivePane) {
                // Remove active classes from all tabs and panes
                tabs.forEach(tab => tab.classList.remove('active'));
                tabPanes.forEach(pane => {
                    pane.classList.remove('show', 'active');
                });
                
                // Add active classes to the first tab with content
                firstActiveTab.classList.add('active');
                firstActivePane.classList.add('show', 'active');
            }
        });
    </script>
</body>
</html>