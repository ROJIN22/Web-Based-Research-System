<?php
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Grammarly - Tech Based</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #1e40af;
            --light-blue: #dbeafe;
            --accent-blue: #1e40af;
            --primary-yellow: #1e40af;
            --secondary-yellow: #1e40af;
            --light-yellow: #f8fafc;
            --accent-yellow: #1e40af;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --medium-gray: #64748b;
            --dark-gray: #334155;
            --border-color: #e2e8f0;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --border-radius: 16px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            color: var(--dark-gray);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
            position: relative;
        }

        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle at 20% 80%, rgba(30, 64, 175, 0.1) 0%, transparent 50%),
                        radial-gradient(circle at 80% 20%, rgba(251, 191, 36, 0.1) 0%, transparent 50%);
            pointer-events: none;
            z-index: -1;
        }

        .container {
            max-width: 650px;
            width: 100%;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-xl);
            padding: 3.5rem;
            text-align: center;
            border: 2px solid rgba(255, 255, 255, 0.2);
            position: relative;
            overflow: hidden;
        }

        .container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-blue), var(--primary-yellow), var(--primary-blue));
        }

        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            color: var(--primary-blue);
            text-decoration: none;
            font-size: 1.1rem;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
            padding: 12px 24px;
            background: var(--white);
            border-radius: 8px;
            border: none;
            box-shadow: 0 4px 15px #0a2da3;
            z-index: 1000;
            font-weight: 600;
        }

        .back-button:hover {
            transform: translateX(-5px);
            box-shadow: 0 6px 20px rgba(30, 64, 175, 0.25);
            color: var(--white);
            background: var(--primary-blue);
        }

        .logo {
            margin-bottom: 2.5rem;
            position: relative;
        }

        .logo img {
            max-width: 240px;
            height: auto;
            border-radius: 12px;
            box-shadow: var(--shadow-lg);
            border: 3px solid var(--white);
            transition: var(--transition);
        }

        .logo img:hover {
            transform: scale(1.05);
            box-shadow: var(--shadow-xl);
        }

        .title {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-blue));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-size: 2.75rem;
            font-weight: 800;
            margin-bottom: 1.5rem;
            letter-spacing: -0.02em;
        }

        .description {
            font-size: 1.15rem;
            color: var(--medium-gray);
            margin-bottom: 3rem;
            line-height: 1.8;
            max-width: 520px;
            margin-left: auto;
            margin-right: auto;
            padding: 1.5rem;
            background: rgba(30, 64, 175, 0.03);
            border-radius: 12px;
            border: 1px solid rgba(30, 64, 175, 0.1);
        }

        .description strong {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-blue));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-weight: 700;
        }

        .divider {
            height: 3px;
            background: linear-gradient(90deg, var(--primary-blue), var(--primary-yellow), var(--primary-blue));
            margin: 2.5rem auto;
            border: none;
            border-radius: 2px;
            width: 120px;
            box-shadow: var(--shadow-sm);
        }

        .btn-group {
            display: flex;
            flex-direction: column;
            gap: 1.25rem;
            align-items: center;
            margin-bottom: 2rem;
        }

        .btn {
            padding: 1.25rem 2.5rem;
            font-size: 1.1rem;
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-weight: 600;
            transition: var(--transition);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            min-width: 280px;
            box-shadow: var(--shadow-md);
            position: relative;
            overflow: hidden;
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s;
        }

        .btn:hover::before {
            left: 100%;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-blue), var(--accent-blue));
            color: var(--white);
            border: 2px solid var(--primary-blue);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--accent-blue), var(--secondary-blue));
            border-color: var(--accent-blue);
            transform: translateY(-3px);
            box-shadow: var(--shadow-xl);
            color: var(--white);
        }

        .btn-secondary {
            background: linear-gradient(135deg, var(--white), rgba(251, 191, 36, 0.1));
            color: var(--primary-yellow);
            border: 2px solid var(--primary-yellow);
        }

        .btn-secondary:hover {
            background: linear-gradient(135deg, var(--primary-yellow), var(--accent-yellow));
            color: var(--white);
            transform: translateY(-3px);
            box-shadow: var(--shadow-xl);
        }

        .btn-success {
            background: linear-gradient(135deg, #10b981, #059669);
            color: var(--white);
            border: 2px solid #10b981;
        }

        .btn-success:hover {
            background: linear-gradient(135deg, #059669, #047857);
            border-color: #059669;
            transform: translateY(-3px);
            box-shadow: var(--shadow-xl);
            color: var(--white);
        }

        .upload-section {
            margin-top: 2rem;
            padding: 2rem;
            background: rgba(16, 185, 129, 0.05);
            border-radius: var(--border-radius);
            border: 2px dashed #10b981;
        }

        .upload-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #10b981;
            margin-bottom: 1rem;
        }

        .file-input-wrapper {
            position: relative;
            display: inline-block;
            margin-bottom: 1rem;
        }

        .file-input {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }

        .file-input-label {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 2rem;
            background: linear-gradient(135deg, var(--white), rgba(16, 185, 129, 0.1));
            color: #10b981;
            border: 2px solid #10b981;
            border-radius: var(--border-radius);
            cursor: pointer;
            transition: var(--transition);
            font-weight: 600;
        }

        .file-input-label:hover {
            background: linear-gradient(135deg, #10b981, #059669);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .selected-file {
            margin-top: 1rem;
            padding: 1rem;
            background: rgba(16, 185, 129, 0.1);
            border-radius: 8px;
            color: #10b981;
            font-weight: 500;
        }

        @media (max-width: 768px) {
            .container {
                padding: 2.5rem 1.75rem;
                margin: 1rem;
            }

            .title {
                font-size: 2.25rem;
            }

            .btn-group {
                gap: 1rem;
            }

            .btn {
                min-width: 240px;
                padding: 1rem 2rem;
            }

            .back-button {
                position: relative;
                top: auto;
                left: auto;
                margin-bottom: 1.5rem;
            }
        }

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

        .container {
            animation: fadeInUp 0.8s ease-out;
        }

        .back-button {
            animation: fadeInUp 0.6s ease-out;
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i>
        Back to Dashboard
    </a>

    <div class="container">
        <div class="logo">
            <img src="../uploads/g-logo.png" alt="Grammarly Logo" />
        </div>
        
        <h1 class="title">Grammarly Tech-Based</h1>
        
        <hr class="divider" />
        
        <div class="description">
            <strong>Grammarly</strong> is a cloud-based writing assistant that helps you improve your writing by checking for spelling, grammar, punctuation, clarity, engagement, and delivery mistakes in English texts. It also detects plagiarism and suggests context-specific corrections.
        </div>
        
        <div class="btn-group">
            <a href="https://www.grammarly.com" class="btn btn-primary" target="_blank">
                <i class="fas fa-external-link-alt"></i>
                Proceed to Grammarly
            </a>
            <a href="user_guide.php" class="btn btn-secondary">
                <i class="fas fa-book"></i>
                View User Guide
            </a>
        </div>

        <!-- Upload Section -->
        <div class="upload-section">
            <h3 class="upload-title">
                <i class="fas fa-upload"></i>
                Upload Grammarly Results
            </h3>
            <form action="process_grammarly_upload.php" method="post" enctype="multipart/form-data" id="grammarlyForm">
                <div class="file-input-wrapper">
                    <input type="file" id="grammarlyFile" name="grammarly_file" class="file-input" accept=".pdf,.doc,.docx,.txt" required>
                    <label for="grammarlyFile" class="file-input-label">
                        <i class="fas fa-file-upload"></i>
                        Choose Grammarly Result File
                    </label>
                </div>
                <div id="selectedFile" class="selected-file" style="display: none;"></div>
                
                <div style="margin-top: 1.5rem;">
                    <label for="groupSelect" style="display: block; margin-bottom: 0.5rem; font-weight: 600; color: #10b981;">Select Research Group:</label>
                    <select name="group_id" id="groupSelect" required style="width: 100%; padding: 0.75rem; border: 2px solid #10b981; border-radius: 8px; background: white; color: #10b981; font-weight: 500;">
                        <option value="">Choose a group...</option>
                        <?php
                        require_once('../db/database.php');
                        $stmt = $conn->prepare("SELECT id, group_name, research_title FROM research_groups WHERE status = 'active' ORDER BY group_name");
                        $stmt->execute();
                        $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($groups as $group) {
                            echo "<option value='{$group['id']}'>{$group['group_name']} - {$group['research_title']}</option>";
                        }
                        ?>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-success" style="margin-top: 1.5rem;">
                    <i class="fas fa-cloud-upload-alt"></i>
                    Submit Grammarly Results
                </button>
            </form>
        </div>
    </div>

    <script>
        document.getElementById('grammarlyFile').addEventListener('change', function(e) {
            const file = e.target.files[0];
            const selectedFileDiv = document.getElementById('selectedFile');
            
            if (file) {
                selectedFileDiv.innerHTML = `<i class="fas fa-file-check"></i> Selected: ${file.name}`;
                selectedFileDiv.style.display = 'block';
            } else {
                selectedFileDiv.style.display = 'none';
            }
        });

        document.getElementById('grammarlyForm').addEventListener('submit', function(e) {
            const fileInput = document.getElementById('grammarlyFile');
            const groupSelect = document.getElementById('groupSelect');
            
            if (!fileInput.files[0]) {
                e.preventDefault();
                alert('Please select a file to upload.');
                return;
            }
            
            if (!groupSelect.value) {
                e.preventDefault();
                alert('Please select a research group.');
                return;
            }
        });
    </script>

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
</body>
</html>