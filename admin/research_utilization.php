<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once('../db/database.php');

// Handle utilization record submission
if ($_POST && isset($_POST['add_utilization'])) {
    $stmt = $conn->prepare("INSERT INTO research_utilization (group_id, utilization_type, organization, implementation_date, impact_description, status, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
    $stmt->execute([$_POST['group_id'], $_POST['utilization_type'], $_POST['organization'], $_POST['implementation_date'], $_POST['impact_description'], $_POST['status']]);
}

// Get utilization records
$utilizations = $conn->query("
    SELECT ru.*, rg.group_name, rg.research_title
    FROM research_utilization ru
    JOIN research_groups rg ON ru.group_id = rg.id
    ORDER BY ru.created_at DESC
")->fetchAll();

// Get statistics
$stats = [
    'total' => count($utilizations),
    'implemented' => count(array_filter($utilizations, fn($u) => $u['status'] === 'Implemented')),
    'in_progress' => count(array_filter($utilizations, fn($u) => $u['status'] === 'In Progress')),
    'planned' => count(array_filter($utilizations, fn($u) => $u['status'] === 'Planned'))
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Research Utilization & Impact Tracking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-blue: #1e40af;
            --light-blue: #3b82f6;
            --accent-yellow: #fbbf24;
            --light-yellow: #fef3c7;
            --pure-white: #ffffff;
            --light-gray: #f8fafc;
            --text-dark: #1f2937;
            --text-light: #6b7280;
            --shadow-light: 0 1px 3px rgba(0, 0, 0, 0.1);
            --shadow-medium: 0 4px 6px rgba(0, 0, 0, 0.1);
            --shadow-heavy: 0 10px 25px rgba(0, 0, 0, 0.15);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--light-gray) 0%, #e0f2fe 100%);
            color: var(--text-dark);
            line-height: 1.6;
            animation: fadeInPage 0.8s ease-out;
        }

        @keyframes fadeInPage {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes slideInFromLeft {
            from { opacity: 0; transform: translateX(-50px); }
            to { opacity: 1; transform: translateX(0); }
        }

        @keyframes slideInFromRight {
            from { opacity: 0; transform: translateX(50px); }
            to { opacity: 1; transform: translateX(0); }
        }

        @keyframes bounceIn {
            0% { opacity: 0; transform: scale(0.3); }
            50% { opacity: 1; transform: scale(1.05); }
            70% { transform: scale(0.9); }
            100% { opacity: 1; transform: scale(1); }
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        @keyframes shimmer {
            0% { background-position: -200px 0; }
            100% { background-position: calc(200px + 100%) 0; }
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem;
        }

        .page-header {
            text-align: center;
            margin-bottom: 3rem;
            animation: slideInFromLeft 1s ease-out;
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
            position: relative;
        }

        .page-title::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 100px;
            height: 4px;
            background: linear-gradient(90deg, var(--accent-yellow), var(--light-blue));
            border-radius: 2px;
            animation: shimmer 2s infinite;
        }

        .page-subtitle {
            color: var(--text-light);
            font-size: 1.1rem;
            margin-top: 1rem;
        }

        /* Statistics Dashboard */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 3rem;
            animation: slideInFromRight 1s ease-out 0.3s both;
        }

        .stat-card {
            background: var(--pure-white);
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-medium);
            border: 2px solid transparent;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--accent-yellow));
        }

        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-heavy);
            border-color: var(--light-blue);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--pure-white);
            margin-bottom: 1rem;
            animation: bounceIn 0.6s ease-out;
        }

        .stat-icon.total { background: linear-gradient(135deg, var(--primary-blue), var(--light-blue)); }
        .stat-icon.implemented { background: linear-gradient(135deg, #10b981, #34d399); }
        .stat-icon.progress { background: linear-gradient(135deg, var(--accent-yellow), #f59e0b); }
        .stat-icon.planned { background: linear-gradient(135deg, #8b5cf6, #a78bfa); }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
            animation: pulse 2s infinite;
        }

        .stat-label {
            color: var(--text-light);
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.9rem;
        }

        /* Cards */
        .main-card {
            background: var(--pure-white);
            border-radius: 20px;
            box-shadow: var(--shadow-medium);
            margin-bottom: 2rem;
            overflow: hidden;
            border: 1px solid rgba(59, 130, 246, 0.1);
            animation: slideInFromLeft 1s ease-out 0.6s both;
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
            color: var(--pure-white);
            padding: 1.5rem 2rem;
            border: none;
        }

        .card-header h5 {
            font-size: 1.3rem;
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card-body {
            padding: 2rem;
        }

        /* Form Styling */
        .form-control, .form-select {
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 0.75rem 1rem;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: var(--pure-white);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--light-blue);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
            outline: none;
        }

        .form-control:hover, .form-select:hover {
            border-color: var(--accent-yellow);
        }

        /* Buttons */
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-blue), var(--light-blue));
            border: none;
            border-radius: 12px;
            padding: 0.75rem 2rem;
            font-weight: 600;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .btn-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s;
        }

        .btn-primary:hover::before {
            left: 100%;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(30, 64, 175, 0.3);
        }

        /* Table Styling */
        .table-responsive {
            border-radius: 12px;
            overflow: hidden;
            box-shadow: var(--shadow-light);
        }

        .table {
            margin: 0;
            background: var(--pure-white);
        }

        .table thead th {
            background: linear-gradient(135deg, var(--light-yellow), var(--accent-yellow));
            color: var(--text-dark);
            font-weight: 600;
            border: none;
            padding: 1rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.9rem;
        }

        .table tbody tr {
            transition: all 0.3s ease;
            animation: slideInFromRight 0.6s ease-out;
        }

        .table tbody tr:hover {
            background: rgba(59, 130, 246, 0.05);
            transform: scale(1.01);
        }

        .table tbody td {
            padding: 1rem;
            border-color: #f1f5f9;
            vertical-align: middle;
        }

        /* Badges */
        .badge {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-weight: 500;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .bg-success {
            background: linear-gradient(135deg, #10b981, #34d399) !important;
        }

        .bg-warning {
            background: linear-gradient(135deg, var(--accent-yellow), #f59e0b) !important;
            color: var(--text-dark) !important;
        }

        .bg-secondary {
            background: linear-gradient(135deg, #6b7280, #9ca3af) !important;
        }

        /* Floating Action Button */
        .fab {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--accent-yellow), #f59e0b);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-dark);
            font-size: 1.5rem;
            box-shadow: var(--shadow-heavy);
            transition: all 0.3s ease;
            animation: bounceIn 1s ease-out 1.5s both;
        }

        .fab:hover {
            transform: scale(1.1) rotate(10deg);
            box-shadow: 0 15px 35px rgba(251, 191, 36, 0.4);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .container {
                padding: 1rem;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .stats-container {
                grid-template-columns: 1fr;
            }
            
            .card-body {
                padding: 1.5rem;
            }
        }

        /* Scroll Animation */
        .scroll-animate {
            opacity: 0;
            transform: translateY(30px);
            transition: all 0.6s ease;
        }

        .scroll-animate.visible {
            opacity: 1;
            transform: translateY(0);
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-lightbulb"></i>
                Research Utilization & Impact Tracking
            </h1>
            <p class="page-subtitle">Monitor and track the real-world implementation and impact of research projects</p>
        </div>

        <!-- Statistics Dashboard -->
        <div class="stats-container">
            <div class="stat-card">
                <div class="stat-icon total">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="stat-number"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total Records</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon implemented">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-number"><?php echo $stats['implemented']; ?></div>
                <div class="stat-label">Implemented</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon progress">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-number"><?php echo $stats['in_progress']; ?></div>
                <div class="stat-label">In Progress</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon planned">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <div class="stat-number"><?php echo $stats['planned']; ?></div>
                <div class="stat-label">Planned</div>
            </div>
        </div>
        
        <!-- Add Utilization Record -->
        <div class="main-card scroll-animate">
            <div class="card-header">
                <h5><i class="fas fa-plus-circle"></i> Add New Utilization Record</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Research Group</label>
                            <select name="group_id" class="form-select" required>
                                <option value="">Select Research Group</option>
                                <?php 
                                $groups = $conn->query("SELECT id, group_name, research_title FROM research_groups ORDER BY group_name")->fetchAll();
                                foreach ($groups as $group): 
                                ?>
                                    <option value="<?php echo $group['id']; ?>"><?php echo htmlspecialchars($group['group_name'] . ' - ' . $group['research_title']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Utilization Type</label>
                            <select name="utilization_type" class="form-select" required>
                                <option value="">Select Utilization Type</option>
                                <option value="Policy Implementation">Policy Implementation</option>
                                <option value="Industry Application">Industry Application</option>
                                <option value="Academic Publication">Academic Publication</option>
                                <option value="Community Program">Community Program</option>
                                <option value="Technology Transfer">Technology Transfer</option>
                                <option value="Training Material">Training Material</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Implementing Organization</label>
                            <input type="text" name="organization" class="form-control" placeholder="Enter organization name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Implementation Date</label>
                            <input type="date" name="implementation_date" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-12 mb-3">
                            <label class="form-label fw-semibold">Impact Description</label>
                            <textarea name="impact_description" class="form-control" rows="4" placeholder="Describe the impact and implementation details..." required></textarea>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-semibold">Implementation Status</label>
                            <select name="status" class="form-select" required>
                                <option value="">Select Status</option>
                                <option value="Planned">Planned</option>
                                <option value="In Progress">In Progress</option>
                                <option value="Implemented">Implemented</option>
                                <option value="Evaluated">Evaluated</option>
                            </select>
                        </div>
                    </div>
                    
                    <button type="submit" name="add_utilization" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add Utilization Record
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Utilization Records -->
        <div class="main-card scroll-animate">
            <div class="card-header">
                <h5><i class="fas fa-database"></i> Utilization Records</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th><i class="fas fa-project-diagram me-2"></i>Research</th>
                                <th><i class="fas fa-tag me-2"></i>Type</th>
                                <th><i class="fas fa-building me-2"></i>Organization</th>
                                <th><i class="fas fa-calendar me-2"></i>Date</th>
                                <th><i class="fas fa-flag me-2"></i>Status</th>
                                <th><i class="fas fa-impact me-2"></i>Impact</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($utilizations)): ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5">
                                        <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                        <p class="text-muted">No utilization records found. Add your first record above!</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($utilizations as $util): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-bold text-primary"><?php echo htmlspecialchars($util['group_name']); ?></div>
                                            <small class="text-muted"><?php echo htmlspecialchars($util['research_title']); ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark"><?php echo htmlspecialchars($util['utilization_type']); ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($util['organization']); ?></td>
                                        <td><?php echo date('M j, Y', strtotime($util['implementation_date'])); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $util['status'] == 'Implemented' ? 'success' : ($util['status'] == 'In Progress' ? 'warning' : 'secondary'); ?>">
                                                <?php echo htmlspecialchars($util['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="text-truncate" style="max-width: 200px;" title="<?php echo htmlspecialchars($util['impact_description']); ?>">
                                                <?php echo htmlspecialchars(substr($util['impact_description'], 0, 100)) . (strlen($util['impact_description']) > 100 ? '...' : ''); ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Floating Action Button -->
    <a href="#" class="fab" onclick="document.querySelector('form').scrollIntoView({behavior: 'smooth'});">
        <i class="fas fa-plus"></i>
    </a>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Scroll Animation
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };

        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('visible');
                }
            });
        }, observerOptions);

        document.querySelectorAll('.scroll-animate').forEach(el => {
            observer.observe(el);
        });

        // Form Animation
        document.querySelectorAll('.form-control, .form-select').forEach(input => {
            input.addEventListener('focus', function() {
                this.style.transform = 'scale(1.02)';
            });
            
            input.addEventListener('blur', function() {
                this.style.transform = 'scale(1)';
            });
        });

        // Success message animation (if form submitted)
        <?php if ($_POST && isset($_POST['add_utilization'])): ?>
            setTimeout(() => {
                const alert = document.createElement('div');
                alert.className = 'alert alert-success alert-dismissible fade show position-fixed';
                alert.style.cssText = 'top: 20px; right: 20px; z-index: 9999; animation: slideInFromRight 0.5s ease-out;';
                alert.innerHTML = `
                    <i class="fas fa-check-circle me-2"></i>
                    Utilization record added successfully!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                `;
                document.body.appendChild(alert);
                
                setTimeout(() => {
                    alert.remove();
                }, 5000);
            }, 500);
        <?php endif; ?>
    </script>
</body>
</html>