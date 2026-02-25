<?php
// Ensure session is started and database connection exists prior to including this file
// Expected optional variables from caller:
// - $page_title (string)
// - $active_page (string) one of: dashboard, enhanced_dashboard, assess_proposal, assess_individual_proposal, review_documents, endorse_to_admin, renid_form_8, renid_form_10

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'coordinator') {
    header("Location: ../index.php");
    exit;
}

// Get coordinator name if not provided
if (!isset($coordinator_name)) {
    try {
        if (isset($conn) && isset($_SESSION['user_id'])) {
            $stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ? AND role = 'coordinator'");
            $stmt->execute([$_SESSION['user_id']]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);
            $coordinator_name = $data['full_name'] ?? 'Coordinator';
        } else {
            $coordinator_name = 'Coordinator';
        }
    } catch (Exception $e) {
        $coordinator_name = 'Coordinator';
    }
}

// Defaults
$page_title = $page_title ?? 'Coordinator';
$active_page = $active_page ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - Coordinator</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary-yellow: #FFD700;
            --primary-blue: #0056B3;
            --light-blue: #E3F2FD;
            --white: #FFFFFF;
            --text-dark: #2C3E50;
            --text-light: #6C757D;
            --border-color: #E9ECEF;
            --sidebar-width: 280px;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', sans-serif;
            background-color: #F8F9FA;
            color: var(--text-dark);
            overflow-x: hidden;
        }

        /* Sidebar */
        .sidebar {
            position: fixed;
            top: 0; left: 0;
            width: var(--sidebar-width);
            height: 100vh;
            background: var(--white);
            border-right: 3px solid var(--primary-yellow);
            z-index: 1000;
            transition: all 0.3s ease;
            overflow-y: auto;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        }
        .sidebar.collapsed { width: 70px; }

        .sidebar-header {
            padding: 1.5rem;
            border-bottom: 2px solid var(--primary-yellow);
            text-align: center;
            background: var(--light-blue);
        }
        .sidebar.collapsed .sidebar-header { padding: 1rem 0.5rem; }

        .sidebar-brand {
            font-size: 1.5rem; font-weight: 700;
            color: var(--primary-blue);
            text-decoration: none;
            display: flex; align-items: center; justify-content: center;
        }
        .sidebar.collapsed .sidebar-brand .brand-text { display: none; }

        .sidebar-nav { padding: 1rem 0; }
        .nav-section { margin-bottom: 2rem; }
        .nav-section-title {
            padding: 0 1.5rem 0.5rem;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--text-light);
            font-weight: 600;
        }
        .sidebar.collapsed .nav-section-title { display: none; }
        .nav-item { margin-bottom: 0.25rem; }

        .nav-link {
            display: flex; align-items: center;
            padding: 0.75rem 1.5rem;
            color: var(--text-dark);
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }
        .sidebar.collapsed .nav-link { padding: 0.75rem; justify-content: center; }
        .nav-link:hover {
            background: var(--light-blue);
            color: var(--primary-blue);
            border-left-color: var(--primary-yellow);
        }
        .nav-link.active {
            background: var(--primary-yellow);
            color: var(--primary-blue);
            border-left-color: var(--primary-blue);
            font-weight: 600;
        }
        .nav-link i { width: 20px; margin-right: 0.75rem; text-align: center; color: var(--primary-blue); }
        .sidebar.collapsed .nav-link i { margin-right: 0; }
        .sidebar.collapsed .nav-link .nav-text { display: none; }

        .sidebar-toggle {
            position: absolute; top: 1.5rem; right: -15px;
            background: var(--primary-yellow);
            border: 2px solid var(--primary-blue);
            border-radius: 50%;
            width: 30px; height: 30px;
            display: flex; align-items: center; justify-content: center;
            color: var(--primary-blue); cursor: pointer; transition: all 0.3s ease;
        }
        .sidebar-toggle:hover { transform: scale(1.1); background: var(--primary-blue); color: var(--white); }

        /* Main content and header */
        .main-content { margin-left: var(--sidebar-width); min-height: 100vh; transition: all 0.3s ease; }
        .top-header {
            background: var(--white);
            border-bottom: 2px solid var(--primary-yellow);
            padding: 1rem 1.5rem;
            display: flex; justify-content: space-between; align-items: center;
            position: sticky; top: 0; z-index: 900;
        }
        .page-title { margin: 0; color: var(--primary-blue); font-weight: 700; font-size: 1.25rem; }
        .user-info { display: flex; align-items: center; gap: 0.75rem; }
        .user-avatar {
            width: 36px; height: 36px; border-radius: 50%;
            background: var(--primary-yellow); color: var(--primary-blue);
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; border: 2px solid var(--primary-blue);
        }
        .content-area { padding: 1.25rem; }

        /* Buttons */
        .btn-primary {
            background: var(--primary-blue);
            border: 2px solid var(--primary-yellow);
            border-radius: 8px; font-weight: 600; color: var(--white);
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            background: var(--primary-yellow); color: var(--primary-blue);
            border-color: var(--primary-blue); transform: translateY(-1px);
        }

        /* Cards/sections */
        .section-card {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: 12px; overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            margin-bottom: 1.25rem;
        }
        .section-header {
            padding: 0.875rem 1rem;
            background: var(--light-blue);
            border-bottom: 1px solid var(--border-color);
            display: flex; align-items: center; justify-content: space-between;
        }
        .section-title { margin: 0; font-size: 1rem; font-weight: 700; color: var(--primary-blue); }
        .section-badge {
            background: var(--primary-yellow); color: var(--primary-blue);
            font-weight: 700; border: 1px solid var(--primary-blue); border-radius: 999px;
            padding: 0.25rem 0.75rem;
        }
        .item-card { padding: 0.75rem; border-bottom: 1px solid var(--border-color); }
        .item-card:last-child { border-bottom: 0; }
        .item-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; }
        .item-title { font-weight: 700; color: var(--text-dark); }
        .item-meta { font-size: 0.875rem; color: var(--text-light); }

        .empty-state { text-align: center; padding: 2rem 1rem; color: var(--text-light); }
        .empty-state i { font-size: 2rem; margin-bottom: 0.5rem; color: var(--primary-blue); opacity: 0.5; }

        /* Responsive */
        @media (max-width: 768px) {
            .sidebar { width: 70px; }
            .main-content { margin-left: 70px; }
            .top-header { padding: 0.75rem; }
            .content-area { padding: 1rem; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <button class="sidebar-toggle" onclick="toggleSidebar()">
            <i class="fas fa-chevron-left" id="toggleIcon"></i>
        </button>

        <div class="sidebar-header">
            <a href="dashboard.php" class="sidebar-brand">
                <i class="fas fa-graduation-cap me-2"></i>
                <span class="brand-text">Research Hub</span>
            </a>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section">
                <div class="nav-section-title">Main</div>
                <div class="nav-item">
                    <a href="dashboard.php" class="nav-link <?php echo $active_page==='dashboard'?'active':''; ?>">
                        <i class="fas fa-tachometer-alt"></i><span class="nav-text">Dashboard</span>
                    </a>
                </div>
                <div class="nav-item">
                    <a href="enhanced_dashboard.php" class="nav-link <?php echo $active_page==='enhanced_dashboard'?'active':''; ?>">
                        <i class="fas fa-chart-line"></i><span class="nav-text">Enhanced Dashboard</span>
                    </a>
                </div>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">Assessment & Review</div>
                <div class="nav-item">
                    <a href="assess_proposal.php" class="nav-link <?php echo $active_page==='assess_proposal'?'active':''; ?>">
                        <i class="fas fa-clipboard-check"></i><span class="nav-text">Assess Proposals</span>
                    </a>
                </div>
                <div class="nav-item">
                    <a href="review_documents.php" class="nav-link <?php echo $active_page==='review_documents'?'active':''; ?>">
                        <i class="fas fa-file-alt"></i><span class="nav-text">Review Documents</span>
                    </a>
                </div>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">Forms</div>
                <div class="nav-item">
                    <a href="renid_form_8.php" class="nav-link <?php echo $active_page==='renid_form_8'?'active':''; ?>">
                        <i class="fas fa-file-signature"></i><span class="nav-text">RENID Form 8</span>
                    </a>
                </div>
                <div class="nav-item">
                    <a href="renid_form_10.php" class="nav-link <?php echo $active_page==='renid_form_10'?'active':''; ?>">
                        <i class="fas fa-clipboard-list"></i><span class="nav-text">RENID Form 10</span>
                    </a>
                </div>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">Administrative</div>
                <div class="nav-item">
                    <a href="endorse_to_admin.php" class="nav-link <?php echo $active_page==='endorse_to_admin'?'active':''; ?>">
                        <i class="fas fa-paper-plane"></i><span class="nav-text">Endorse to Admin</span>
                    </a>
                </div>
                <div class="nav-item">
                    <a href="../logout.php" class="nav-link">
                        <i class="fas fa-sign-out-alt"></i><span class="nav-text">Logout</span>
                    </a>
                </div>
            </div>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Header -->
        <div class="top-header">
            <h1 class="page-title">
                <?php echo htmlspecialchars($page_title); ?>
            </h1>
            <div class="user-info">
                <div class="user-avatar"><?php echo strtoupper(substr($coordinator_name ?? 'C', 0, 1)); ?></div>
                <div>
                    <div class="fw-bold"><?php echo htmlspecialchars($coordinator_name ?? 'Coordinator'); ?></div>
                    <small class="text-muted">Coordinator</small>
                </div>
                <div class="dropdown">
                    <button class="btn btn-outline-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                        <i class="fas fa-cog"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Page Content -->
        <div class="content-area">