<?php
// Start session
session_start();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    include 'db/database.php';

    // Handle contact form submission
    if (isset($_POST['contact_submit'])) {
        $name = filter_input(INPUT_POST, 'name', FILTER_SANITIZE_STRING);
        $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
        $message = filter_input(INPUT_POST, 'message', FILTER_SANITIZE_STRING);
        $created_at = date('Y-m-d H:i:s');

        try {
            // Insert into contact_messages table
            $stmt = $conn->prepare("INSERT INTO contact_messages (name, email, message, created_at) VALUES (:name, :email, :message, :created_at)");
            $stmt->execute([
                ':name' => $name,
                ':email' => $email,
                ':message' => $message,
                ':created_at' => $created_at
            ]);

            // Send email notification
            $to = "admin@mmaci.edu.ph";
            $subject = "New Contact Form Submission";
            $email_body = "Name: $name\nEmail: $email\nMessage:\n$message";
            $headers = "From: $email";

            mail($to, $subject, $email_body, $headers);

            $contact_success = "Thank you for your message. We will get back to you soon!";
        } catch (PDOException $e) {
            $contact_error = "Failed to send message: " . $e->getMessage();
        }
    }

    if (isset($_POST['login'])) {
        $username = $_POST['username'];
        $password = $_POST['password'];

        try {
            // Check all user types in one query
            $stmt = $conn->prepare("SELECT * FROM users WHERE username = :username");
            $stmt->execute([':username' => $username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Compare plain text passwords directly
            if ($user && $password === $user['password']) {
                // Password matches, proceed with login
                $_SESSION['user_role'] = $user['role'];
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['username']  = $user['username'];

                // Add after successful login
                require_once('includes/session_tracker.php');
                $tracker = new SessionTracker($conn);
                $tracker->updateActivity($_SESSION['user_id']);

                // Redirect based on detected role
                switch ($user['role']) {
                    case 'admin':
                        header("Location: admin/dashboard.php");
                        break;
                    case 'panelist':
                        header("Location: panelist/dashboard.php");
                        break;
                    case 'student':
                        header("Location: student/dashboard.php");
                        break;
                    case 'advisor':
                        header("Location: advisor/dashboard.php");
                        break;
                    case 'coordinator':
                        header("Location: coordinator/dashboard.php");
                        break;
                    case 'dean':
                        header("Location: dean/dashboard.php");
                        break;
                    default:
                        header("Location: index.php");
                        break;
                }
                exit;
            } else {
                $login_error = "Invalid username or password.";
            }
        } catch (PDOException $e) {
            $login_error = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WEB-BASE RESEARCH SYSTEM | Merchant Marine Academy of Caraga Inc.</title>

    <meta name="description" content="Comprehensive research repository for MMACI students, faculty, and administrators. Submit, review, and manage academic research projects.">
    <meta property="og:image" content="assets/images/mmaci-social-preview.jpg">
    
    <!-- Favicon -->
    <link rel="icon" href="assets/images/mmaci_logo.png" type="image/x-icon">
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- CSS Libraries -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    
    <style>
        :root {
            --primary: #1e40af;
            --primary-dark: #1e3a8a;
            --primary-light: #dbeafe;
            --secondary: #f59e0b;
            --secondary-dark: #d97706;
            --accent: #ef4444;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #3b82f6;
            --light: #f8fafc;
            --dark: #0f172a;
            --gray-50: #f8fafc;
            --gray-100: #f1f5f9;
            --gray-200: #e2e8f0;
            --gray-300: #cbd5e1;
            --gray-400: #94a3b8;
            --gray-500: #64748b;
            --gray-600: #475569;
            --gray-700: #334155;
            --gray-800: #1e293b;
            --gray-900: #0f172a;
            
            --nav-height: 70px;
            --border-radius: 8px;
            --border-radius-lg: 16px;
            --box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --box-shadow-lg: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: var(--nav-height);
        }

        body {
            font-family: 'Inter', sans-serif;
            color: var(--gray-900);
            background-color: var(--gray-50);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Loading Animation */
        .page-loader {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            opacity: 1;
            visibility: visible;
            transition: all 0.5s ease;
        }

        .page-loader.hidden {
            opacity: 0;
            visibility: hidden;
        }

        .loader-content {
            text-align: center;
            color: white;
        }

        .loader-icon {
            font-size: 3rem;
            color: white;
            margin-bottom: 1.5rem;
            animation: pulse 2s ease-in-out infinite;
        }

        .loader-text {
            font-size: 1.1rem;
            font-weight: 300;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 0.5rem;
            color: white;
        }

        .loader-subtext {
            font-size: 0.9rem;
            opacity: 0.8;
            font-weight: 200;
            letter-spacing: 1px;
            color: white;
            margin-bottom: 1.5rem;
        }

        .loader-spinner {
            margin-bottom: 2rem;
        }

        .spinner-dots {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
        }

        .spinner-dot {
            width: 12px;
            height: 12px;
            background: white;
            border-radius: 50%;
            animation: spinnerPulse 1.4s ease-in-out infinite both;
        }

        .spinner-dot:nth-child(1) { animation-delay: -0.32s; }
        .spinner-dot:nth-child(2) { animation-delay: -0.16s; }
        .spinner-dot:nth-child(3) { animation-delay: 0s; }

        .progress-container {
            width: 200px;
            height: 4px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 2px;
            overflow: hidden;
            margin: 1rem auto 0;
        }

        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
            border-radius: 2px;
            animation: progressFlow 2s ease-in-out infinite;
        }

        @keyframes spinnerPulse {
            0%, 80%, 100% {
                transform: scale(0.8);
                opacity: 0.5;
            }
            40% {
                transform: scale(1);
                opacity: 1;
            }
        }

        @keyframes progressFlow {
            0% {
                width: 0%;
                transform: translateX(-100%);
            }
            50% {
                width: 100%;
                transform: translateX(0%);
            }
            100% {
                width: 100%;
                transform: translateX(100%);
            }
        }

        @keyframes pulse {
            0%, 100% {
                transform: scale(1);
                opacity: 1;
            }
            50% {
                transform: scale(1.1);
                opacity: 0.7;
            }
        }

        /* Typography */
        h1, h2, h3, h4, h5, h6 {
            font-weight: 700;
            line-height: 1.2;
            color: var(--gray-900);
        }

        .display-1 { font-size: clamp(2.5rem, 5vw, 4rem); }
        .display-2 { font-size: clamp(2rem, 4vw, 3.5rem); }
        .display-3 { font-size: clamp(1.75rem, 3.5vw, 3rem); }
        .display-4 { font-size: clamp(1.5rem, 3vw, 2.5rem); }

        /* Enhanced Buttons with Animations */
        .btn {
            padding: 12px 24px;
            border-radius: var(--border-radius);
            font-weight: 600;
            font-size: 14px;
            transition: var(--transition);
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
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
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            box-shadow: var(--box-shadow);
        }

        .btn-primary:hover {
            transform: translateY(-3px) scale(1.02);
            box-shadow: var(--box-shadow-lg);
            color: white;
        }

        .btn-outline-primary {
            color: var(--primary);
            border: 2px solid var(--primary);
            background: transparent;
            position: relative;
            z-index: 1;
        }

        .btn-outline-primary::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 0;
            height: 100%;
            background: var(--primary);
            transition: width 0.3s ease;
            z-index: -1;
        }

        .btn-outline-primary:hover::after {
            width: 100%;
        }

        .btn-outline-primary:hover {
            color: white;
            transform: translateY(-2px);
        }

        .btn-lg {
            padding: 16px 32px;
            font-size: 16px;
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 12px;
        }

        /* Enhanced Navbar with Animations */
        .navbar {
            height: var(--nav-height);
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1);
            transition: var(--transition);
            padding: 0;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1030;
        }

        .navbar::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 2px;
            background: linear-gradient(90deg, var(--primary), var(--secondary), var(--primary));
            background-size: 200% 100%;
            animation: gradientShift 3s ease-in-out infinite;
        }

        @keyframes gradientShift {
            0%, 100% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
        }

        .navbar .container {
            height: 100%;
            display: flex;
            align-items: center;
            padding: 0 15px;
        }

        .navbar-brand {
            font-weight: 700;
            font-size: 18px;
            color: var(--gray-900) !important;
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            transition: var(--transition);
            height: auto;
            padding: 0;
            position: relative;
        }

        .navbar-brand:hover {
            color: var(--primary) !important;
            transform: none;
        }

        .navbar-brand img {
            height: 45px;
            width: auto;
            max-width: 45px;
            object-fit: contain;
            transition: var(--transition);
            display: block;
            opacity: 1 !important;
            filter: brightness(1.1) contrast(1.1);
            position: relative;
            z-index: 1;
            /* Remove floating animation */
            animation: none;
        }

        .navbar-brand img:hover {
            transform: scale(1.05);
            filter: brightness(1.2) contrast(1.2);
        }

        /* Remove the problematic float animation */
        @keyframes logoFloat {
            /* Disabled */
        }

        /* Ensure proper vertical centering */
        .navbar-brand span {
            line-height: 1.2;
            vertical-align: middle;
        }

        .navbar-nav {
            gap: 8px;
        }

        /* Add desktop styles for nav-item buttons */
        .nav-item .btn {
            padding: 8px 12px;
            font-size: 14px;
            white-space: nowrap;
            margin: 0 2px;
            min-width: auto;
        }

        /* Enhanced Login Button Width */
        .nav-item .btn.btn-outline-primary {
            padding: 10px 30px;
            min-width: 120px;
            font-weight: 600;
            border-width: 2px;
        }

        .nav-item .btn i {
            margin-right: 6px;
            font-size: 12px;
        }

        .nav-item .btn span {
            font-size: 13px;
        }

        /* Responsive adjustments */
        @media (max-width: 1200px) {
            .nav-item .btn {
                padding: 6px 10px;
                font-size: 12px;
            }
            
            .nav-item .btn.btn-outline-primary {
                padding: 8px 20px;
                min-width: 100px;
            }
            
            .nav-item .btn span {
                font-size: 11px;
            }
        }

        .nav-link {
            font-weight: 500;
            color: var(--gray-700);
            padding: 8px 16px;
            border-radius: var(--border-radius);
            transition: var(--transition);
        }

        .nav-link:hover {
            color: var(--primary);
            background-color: var(--primary-light);
        }

        /* Mobile Navigation (Preserved) */
        .navbar-toggler {
            border: none;
            padding: 8px;
            background: var(--primary);
            border-radius: var(--border-radius);
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
        }

        .navbar-toggler:hover {
            background: var(--primary-dark);
            transform: scale(1.1);
        }

        .navbar-toggler:focus {
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.3);
        }

        .navbar-toggler-icon {
            background-image: none;
            position: relative;
            width: 24px;
            height: 2px;
            background-color: white;
            transition: var(--transition);
        }

        .navbar-toggler-icon::before,
        .navbar-toggler-icon::after {
            content: '';
            position: absolute;
            width: 24px;
            height: 2px;
            background-color: white;
            transition: var(--transition);
            left: 0;
        }

        .navbar-toggler-icon::before { top: -8px; }
        .navbar-toggler-icon::after { bottom: -8px; }

        .navbar-toggler[aria-expanded="true"] .navbar-toggler-icon {
            background-color: transparent;
        }

        .navbar-toggler[aria-expanded="true"] .navbar-toggler-icon::before {
            transform: rotate(45deg);
            top: 0;
        }

        .navbar-toggler[aria-expanded="true"] .navbar-toggler-icon::after {
            transform: rotate(-45deg);
            bottom: 0;
        }

        /* Mobile Menu (Preserved) */
        @media (max-width: 991.98px) {
            .navbar-collapse {
                position: fixed;
                top: var(--nav-height);
                left: 0;
                right: 0;
                background: rgba(255, 255, 255, 0.98);
                backdrop-filter: blur(20px);
                -webkit-backdrop-filter: blur(20px);
                box-shadow: var(--box-shadow-lg);
                border-top: 1px solid var(--gray-200);
                transform: translateY(-100%);
                transition: transform 0.3s ease;
                z-index: 1000;
            }

            .navbar-collapse.show {
                transform: translateY(0);
            }

            .navbar-nav {
                padding: 24px;
                gap: 12px;
            }

            .nav-item {
                opacity: 0;
                transform: translateY(-20px);
                transition: all 0.3s ease;
            }

            .navbar-collapse.show .nav-item {
                opacity: 1;
                transform: translateY(0);
            }

            .navbar-collapse.show .nav-item:nth-child(1) { transition-delay: 0.1s; }
            .navbar-collapse.show .nav-item:nth-child(2) { transition-delay: 0.2s; }
            .navbar-collapse.show .nav-item:nth-child(3) { transition-delay: 0.3s; }

            .nav-item .btn {
                width: 100%;
                justify-content: flex-start;
                padding: 16px 20px;
                font-size: 16px;
                margin-bottom: 8px;
            }

            .nav-item .btn i {
                width: 20px;
                text-align: center;
            }

            body.menu-open {
                overflow: hidden;
            }

            /* Mobile-safe animations - reduce animation intensity on mobile for performance */
            .feature-card:hover {
                transform: translateY(-5px) scale(1.01);
            }
            
            .hero::after {
                animation-duration: 30s; /* Slower particles on mobile */
            }
        }

        /* Enhanced Hero Section with Premium Design */
        .hero {
            min-height: 100vh;
            background: linear-gradient(135deg, 
                #1e3a8a 0%, 
                #1e40af 25%, 
                #2563eb 50%, 
                #3b82f6 75%, 
                #60a5fa 100%);
            display: flex;
            align-items: center;
            position: relative;
            overflow: hidden;
            padding-top: var(--nav-height);
        }

        .hero::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 600px;
            height: 600px;
            background: url('assets/images/mmaci_logo.png') center/contain no-repeat;
            opacity: 1.5;
            z-index: 1;
            animation: logoFloat 8s ease-in-out infinite;
            filter: brightness(1.5) contrast(1.2);
        }

        @keyframes logoFloat {
            0%, 100% { 
                transform: translate(-50%, -50%) rotate(0deg) scale(1);
                opacity: 0.08;
            }
            50% { 
                transform: translate(-50%, -50%) rotate(2deg) scale(1.05);
                opacity: 0.12;
            }
        }

        /* Animated Background Particles */
        .hero::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image: 
                radial-gradient(3px 3px at 20px 30px, rgba(255, 255, 255, 0.4), transparent),
                radial-gradient(2px 2px at 40px 70px, rgba(255,255,255,0.3), transparent),
                radial-gradient(1px 1px at 90px 40px, rgba(255,255,255,0.4), transparent),
                radial-gradient(2px 2px at 130px 80px, rgba(255,255,255,0.2), transparent),
                radial-gradient(3px 3px at 160px 30px, rgba(255,255,255,0.3), transparent),
                radial-gradient(1px 1px at 200px 60px, rgba(255,255,255,0.4), transparent);
            background-repeat: repeat;
            background-size: 250px 120px;
            animation: sparkle 25s linear infinite;
            z-index: 1;
        }

        @keyframes sparkle {
            0% { transform: translateY(0px) translateX(0px); }
            100% { transform: translateY(-120px) translateX(20px); }
        }

        .hero-content {
            position: relative;
            z-index: 2;
            color: white;
            text-align: center;
            max-width: 900px;
            margin: 0 auto;
            padding: 0 20px;
            animation: heroFadeIn 1.8s ease-out;
        }

        @keyframes heroFadeIn {
            0% {
                opacity: 0;
                transform: translateY(60px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 50px;
            padding: 12px 24px;
            margin-bottom: 30px;
            font-size: 14px;
            font-weight: 600;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            animation: badgeSlide 1.5s ease-out 0.2s both;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        @keyframes badgeSlide {
            0% {
                opacity: 0;
                transform: translateY(-20px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .hero-title {
            font-size: clamp(2.8rem, 7vw, 5.5rem); /* Slightly larger for impact */
            font-weight: 900;
            margin-bottom: 30px; /* Reduced margin for tighter grouping */
            line-height: 1.1;
            animation: titleReveal 2s ease-out 0.4s both;
            text-shadow: 0 6px 25px rgba(0, 0, 0, 0.4); /* Enhanced shadow for depth */
        }

        .title-main {
            display: block;
            background: linear-gradient(135deg, #ffffff 0%, #f1f5f9 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-size: 1.1em; /* Slightly larger relative to hero-title */
            letter-spacing: 3px; /* Increased letter spacing for elegance */
            font-weight: 800; /* Bolder for main title */
        }

        .title-sub {
            display: block;
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-size: 0.95em; /* Adjusted for better hierarchy */
            letter-spacing: 2px; /* Increased letter spacing */
            margin-top: 10px; /* Adjusted spacing */
            font-weight: 600; /* Medium-bold */
        }

        .title-accent {
            display: block;
            background: linear-gradient(135deg, #ffffff 0%, #e2e8f0 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-size: 0.75em; /* Adjusted for better hierarchy */
            letter-spacing: 4px; /* Increased letter spacing for accent */
            margin-top: 15px; /* Adjusted spacing */
            font-weight: 500; /* Medium weight */
        }

        @keyframes titleReveal {
            0% {
                opacity: 0;
                transform: translateY(40px) scale(0.9);
            }
            100% {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .hero-subtitle-wrapper {
            margin-bottom: 30px;
            animation: subtitleSlide 1.8s ease-out 0.6s both;
        }

        .hero-motto {
            font-size: clamp(1.3rem, 3vw, 1.8rem);
            font-weight: 600;
            margin-bottom: 15px;
            font-style: italic;
        }

        .motto-quote {
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            position: relative;
        }

        .motto-quote::before,
        .motto-quote::after {
            content: '"';
            color: rgba(255, 255, 255, 0.6);
            font-size: 1.2em;
            font-weight: 400;
        }

        .hero-tagline {
            font-size: clamp(1.1rem, 2.5vw, 1.4rem);
            font-weight: 400;
            opacity: 0.9;
            margin-bottom: 0;
        }

        .tagline-text {
            background: linear-gradient(135deg, #ffffff 0%, #cbd5e1 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        @keyframes subtitleSlide {
            0% {
                opacity: 0;
                transform: translateX(-40px);
            }
            100% {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .hero-description {
            margin-bottom: 40px;
            animation: descriptionFade 1.8s ease-out 0.8s both;
        }

        .hero-description p {
            font-size: clamp(1rem, 2vw, 1.2rem);
            opacity: 0.85;
            font-weight: 300;
            line-height: 1.6;
            max-width: 600px;
            margin: 0 auto;
        }

        @keyframes descriptionFade {
            0% {
                opacity: 0;
                transform: translateY(20px);
            }
            100% {
                opacity: 0.85;
                transform: translateY(0);
            }
        }

        .hero-buttons {
            display: flex;
            gap: 20px;
            justify-content: center;
            flex-wrap: wrap;
            animation: buttonsSlide 1.8s ease-out 1s both;
        }

        @keyframes buttonsSlide {
            0% {
                opacity: 0;
                transform: translateY(40px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .btn-hero {
            min-width: 200px;
            padding: 16px 32px;
            font-size: 16px;
            font-weight: 600;
            border-radius: 50px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.6s;
        }

        .btn-hero:hover::before {
            left: 100%;
        }

        .btn-primary.btn-hero {
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            border: none;
            color: #1e3a8a;
            box-shadow: 0 10px 30px rgba(251, 191, 36, 0.3);
        }

        .btn-primary.btn-hero:hover {
            transform: translateY(-3px) scale(1.05);
            box-shadow: 0 15px 40px rgba(251, 191, 36, 0.4);
            color: #1e3a8a;
        }

        .btn-secondary.btn-hero {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            border: 2px solid rgba(255, 255, 255, 0.3);
            backdrop-filter: blur(10px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .btn-secondary.btn-hero:hover {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            transform: translateY(-3px) scale(1.05);
            box-shadow: 0 15px 40px rgba(255, 255, 255, 0.2);
        }

        /* Enhanced Features Section */
        .features {
            padding: 100px 0;
            background: white;
            position: relative;
        }

        .feature-card {
            background: white;
            border-radius: var(--border-radius-lg);
            padding: 40px 30px;
            text-align: center;
            box-shadow: var(--box-shadow);
            height: 100%;
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
            transform: translateY(0);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .feature-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(30, 64, 175, 0.05), transparent);
            transition: left 0.6s;
        }

        .feature-card:hover::before {
            left: 100%;
        }

        .feature-card:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }

        .feature-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 24px;
            color: white;
            font-size: 32px;
            transition: var(--transition);
            position: relative;
            animation: iconFloat 3s ease-in-out infinite;
        }

        @keyframes iconFloat {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-8px) rotate(5deg); }
        }

        .feature-card:hover .feature-icon {
            transform: scale(1.1) rotate(5deg);
            box-shadow: 0 10px 25px rgba(30, 64, 175, 0.3);
        }

        .feature-icon::after {
            content: '';
            position: absolute;
            top: -2px;
            left: -2px;
            right: -2px;
            bottom: -2px;
            background: linear-gradient(45deg, var(--primary), var(--secondary), var(--primary));
            border-radius: 50%;
            z-index: -1;
            opacity: 0;
            transition: opacity 0.3s;
        }

        .feature-card:hover .feature-icon::after {
            opacity: 1;
            animation: iconGlow 2s ease-in-out infinite;
        }

        @keyframes iconGlow {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        .feature-title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 16px;
            color: var(--gray-900);
            transition: var(--transition);
        }

        .feature-card:hover .feature-title {
            color: var(--primary);
        }

        .feature-description {
            color: var(--gray-600);
            line-height: 1.6;
            transition: var(--transition);
        }

        .feature-card:hover .feature-description {
            color: var(--gray-700);
        }

        /* Enhanced About Section */
        .about {
            padding: 100px 0;
            background: var(--gray-50);
            position: relative;
        }

        .about::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, transparent 49%, rgba(30, 64, 175, 0.02) 50%, transparent 51%);
            background-size: 20px 20px;
        }

        .about-card {
            background: white;
            border-radius: var(--border-radius-lg);
            padding: 30px;
            box-shadow: var(--box-shadow);
            border: 1px solid var(--gray-200);
            height: 100%;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .about-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }

        .about-card:hover::before {
            transform: scaleX(1);
        }

        .about-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--box-shadow-lg);
        }

        .about-card h4 {
            color: var(--primary);
            margin-bottom: 16px;
            font-size: 20px;
            transition: var(--transition);
        }

        .about-card:hover h4 {
            transform: scale(1.05);
        }

        .about-card ul {
            list-style: none;
            padding: 0;
        }

        .about-card li {
            padding: 8px 0;
            border-bottom: 1px solid var(--gray-100);
            color: var(--gray-700);
            transition: var(--transition);
            transform: translateX(0);
        }

        .about-card:hover li {
            transform: translateX(5px);
            color: var(--gray-800);
        }

        .about-card li:last-child {
            border-bottom: none;
        }

        .about-card li i {
            color: var(--primary);
            margin-right: 8px;
            width: 16px;
            transition: var(--transition);
        }

        .about-card:hover li i {
            transform: scale(1.2);
        }

        /* Enhanced Contact Section */
        .contact {
            padding: 100px 0;
            background: white;
        }

        .contact-form {
            background: white;
            border-radius: var(--border-radius-lg);
            padding: 40px;
            box-shadow: var(--box-shadow);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
        }

        .contact-form::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary), var(--primary));
            background-size: 200% 100%;
            animation: gradientShift 3s ease-in-out infinite;
        }

        .form-control {
            border: 2px solid var(--gray-200);
            border-radius: var(--border-radius);
            padding: 12px 16px;
            font-size: 14px;
            position: relative;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .form-control:focus {
            border-color: var(--primary);
            transform: scale(1.02);
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
        }

        .contact-form .form-control:focus {
            transform: scale(1.02);
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
        }

        .form-label {
            font-weight: 600;
            color: var(--gray-700);
            margin-bottom: 8px;
            transition: var(--transition);
        }

        .form-control:focus + .form-label,
        .form-control:focus ~ .form-label {
            color: var(--primary);
        }

        /* Enhanced Footer */
        .footer {
            background: var(--gray-900);
            color: var(--gray-300);
            padding: 60px 0 30px;
            position: relative;
        }

        .footer::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 2px;
            background: linear-gradient(90deg, var(--primary), var(--secondary), var(--primary));
            background-size: 200% 100%;
            animation: gradientShift 3s ease-in-out infinite;
        }

        .footer h5 {
            color: white;
            margin-bottom: 20px;
            position: relative;
        }

        .footer h5::after {
            content: '';
            position: absolute;
            bottom: -5px;
            left: 0;
            width: 30px;
            height: 2px;
            background: var(--primary);
        }

        .footer a {
            color: var(--gray-400);
            text-decoration: none;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .footer a::before {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 0;
            height: 1px;
            background: var(--primary);
            transition: width 0.3s ease;
        }

        .footer a:hover::before {
            width: 100%;
        }

        .footer a:hover {
            color: var(--primary);
            transform: translateX(5px);
        }

        .footer-link {
            position: relative;
            overflow: hidden;
        }

        .footer-link::before {
            content: '';
            position: absolute;
            bottom: 0;
            left: -100%;
            width: 100%;
            height: 2px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
            transition: left 0.3s ease;
        }

        .footer-link:hover::before {
            left: 0;
        }

        .footer-bottom {
            border-top: 1px solid var(--gray-800);
            padding-top: 30px;
            margin-top: 40px;
            text-align: center;
            color: var(--gray-500);
        }

        /* Utilities */
        .section-title {
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 800;
            text-align: center;
            margin-bottom: 16px;
            color: var(--gray-900);
            position: relative;
            animation: titleSlideIn 1s ease-out;
        }

        @keyframes titleSlideIn {
            0% {
                opacity: 0;
                transform: translateY(-20px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .section-subtitle {
            font-size: 18px;
            color: var(--gray-600);
            text-align: center;
            margin-bottom: 60px;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
            animation: subtitleSlideIn 1s ease-out 0.2s both;
        }

        @keyframes subtitleSlideIn {
            0% {
                opacity: 0;
                transform: translateY(20px);
            }
            100% {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .text-gradient {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Enhanced scroll-triggered animations */
        .animate-on-scroll {
            opacity: 0;
            transform: translateY(30px);
            transition: all 0.8s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .animate-on-scroll.visible {
            opacity: 1;
            transform: translateY(0);
        }

        .animate-on-scroll.animated {
            opacity: 1;
            transform: translateY(0);
        }

        /* Staggered animation delays for multiple elements */
        .animate-on-scroll:nth-child(1) { transition-delay: 0.1s; }
        .animate-on-scroll:nth-child(2) { transition-delay: 0.2s; }
        .animate-on-scroll:nth-child(3) { transition-delay: 0.3s; }
        .animate-on-scroll:nth-child(4) { transition-delay: 0.4s; }

        /* Typing animation for hero title */
        .hero-title.typing {
            overflow: hidden;
            border-right: 3px solid rgba(255, 255, 255, 0.7);
            white-space: nowrap;
            animation: typing 3s steps(40, end), blink-caret 0.75s step-end infinite;
        }

        @keyframes typing {
            from { width: 0; }
            to { width: 100%; }
        }

        @keyframes blink-caret {
            from, to { border-color: transparent; }
            50% { border-color: rgba(255, 255, 255, 0.7); }
        }

        /* Enhanced modal animations */
        .modal.fade .modal-dialog {
            transform: scale(0.8) translateY(-50px);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .modal.show .modal-dialog {
            transform: scale(1) translateY(0);
        }

        /* Parallax scrolling effect for sections */
        .parallax-section {
            background-attachment: fixed;
            background-position: center;
            background-repeat: no-repeat;
            background-size: cover;
            position: relative;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .hero {
                min-height: 80vh;
                text-align: center;
            }

            .hero-badge {
                font-size: 12px;
                padding: 10px 20px;
            }
            
            .hero-buttons {
                flex-direction: column;
                align-items: center;
            }
            
            .btn-hero {
                min-width: 250px;
            }
            
            .hero::before {
                width: 400px;
                height: 400px;
                opacity: 0.05;
            }

            .features,
            .about,
            .contact {
                padding: 60px 0;
            }

            .feature-card,
            .contact-form {
                padding: 30px 20px;
            }

            .about-card {
                padding: 24px;
                margin-bottom: 20px;
            }
        }

        /* Mobile responsive adjustments */
        @media (max-width: 576px) {
            .navbar-brand {
                font-size: 14px;
                gap: 8px;
            }
            
            .navbar-brand img {
                height: 35px;
                max-width: 35px;
            }
            
            .navbar-brand span {
                font-size: 12px;
            }

            .hero::after {
                animation-duration: 30s;
            }
            
            .title-main {
                letter-spacing: 1px;
            }
            
            .title-sub {
                letter-spacing: 0.5px;
            }
            
            .title-accent {
                letter-spacing: 2px;
            }

            .feature-icon {
                width: 60px;
                height: 60px;
                font-size: 24px;
            }

            .feature-title {
                font-size: 20px;
            }
        }

        @media (max-width: 768px) {
            .navbar-brand {
                font-size: 16px;
            }
            
            .navbar-brand img {
                height: 40px;
                max-width: 40px;
            }
            .hero-title {
                font-size: clamp(2rem, 8vw, 4rem); /* Smaller on mobile */
                margin-bottom: 20px;
            }
            .title-main {
                letter-spacing: 2px;
            }
            
            .title-sub {
                letter-spacing: 1px;
            }
            
            .title-accent {
                letter-spacing: 3px;
            }
        }

        /* Enhanced Modal Styles */
        .modal-content {
            border-radius: var(--border-radius-lg);
            border: none;
            box-shadow: var(--box-shadow-lg);
            overflow: hidden;
        }

        .modal-header {
            border-bottom: 1px solid var(--gray-200);
            padding: 24px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }

        .modal-body {
            padding: 24px;
        }

        .modal-title {
            font-weight: 700;
            color: white;
        }

        .btn-close {
            background: none;
            border: none;
            font-size: 24px;
            color: white;
            opacity: 0.8;
        }

        .btn-close:hover {
            opacity: 1;
        }

        /* Enhanced Alert Styles */
        .alert {
            border-radius: var(--border-radius);
            border: none;
            padding: 16px 20px;
            margin-bottom: 20px;
            position: relative;
            overflow: hidden;
        }

        .alert::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: currentColor;
        }

        .alert-success {
            background-color: #d1fae5;
            color: #065f46;
            animation: alertSlideIn 0.5s ease;
        }

        .alert-danger {
            background-color: #fee2e2;
            color: #991b1b;
            animation: alertSlideIn 0.5s ease;
        }

        @keyframes alertSlideIn {
            0% {
                opacity: 0;
                transform: translateX(-20px);
            }
            100% {
                opacity: 1;
                transform: translateX(0);
            }
        }

        /* Pulse Animation for Important Elements */
        .pulse {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.05);
            }
            100% {
                transform: scale(1);
            }
        }

        /* Floating Animation */
        .float {
            animation: float 3s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% {
                transform: translateY(0px);
            }
            50% {
                transform: translateY(-10px);
            }
        }
    </style>
</head>

<body>
    <!-- Page Loader -->
    <div class="page-loader" id="pageLoader">
        <div class="loader-content">
            <div class="loader-spinner">
                <div class="spinner-dots">
                    <div class="spinner-dot"></div>
                    <div class="spinner-dot"></div>
                    <div class="spinner-dot"></div>
                </div>
            </div>
            <div class="loader-text">Web-Based Curriculum Research System</div>
            <div class="loader-subtext">Initializing Platform...</div>
            <div class="progress-container">
                <div class="progress-bar"></div>
            </div>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg fixed-top">
        <div class="container">
            <a class="navbar-brand" href="#">
                <img src="assets/images/mmaci_logo.png" alt="MMACI Logo" class="float">
                <span class="d-none d-sm-inline">MERCHANT MARINE ACADEMY OF CARAGA INC.</span>
                <span class="d-inline d-sm-none">MERCHANT MARINE ACADEMY OF CARAGA INC.</span>
            </a>
            
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" 
                    aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <button onclick="openLoginModal()" class="btn btn-outline-primary pulse">
                            <i class="fas fa-sign-in-alt"></i>
                            <span>Login</span>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero">
        <div class="container">
            <div class="hero-content">
                <div class="">
                    
                    <span>
                </div>
                
                <h1 class="hero-title">
                    <span class="title-main">WEB-BASED</span>
                    <span class="title-sub">CURRICULUM</span>
                    <span class="title-accent">RESEARCH SYSTEM</span>
                </h1>
                
                <div class="hero-subtitle-wrapper">
                    <p class="hero-subtitle hero-motto">
                        <span class="motto-quote">"Excellence, Service, Passion"</span>
                    </p>
                    <p class="hero-subtitle hero-tagline">
                        <span class="tagline-text">Soaring High Together
                    </p>
                </div>
                
                <div class="hero-description">
                   
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="features" id="features">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <h2 class="section-title animate-on-scroll">Platform Features</h2>
                    <p class="section-subtitle animate-on-scroll">
                        Discover the powerful tools and features that make research management effortless
                    </p>
                </div>
            </div>
            <div class="row g-4">
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card animate-on-scroll">
                        <div class="feature-icon">
                            <i class="fas fa-upload"></i>
                        </div>
                        <h3 class="feature-title">Easy Submission</h3>
                        <p class="feature-description">
                            Submit your research documents with our intuitive upload system. 
                            Support for multiple file formats and automatic validation.
                        </p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card animate-on-scroll">
                        <div class="feature-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <h3 class="feature-title">Collaborative Review</h3>
                        <p class="feature-description">
                            Streamlined review process with panelist assignments, 
                            comments, and real-time collaboration tools.
                        </p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card animate-on-scroll">
                        <div class="feature-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h3 class="feature-title">Progress Tracking</h3>
                        <p class="feature-description">
                            Monitor your research progress with detailed analytics, 
                            milestones, and comprehensive reporting tools.
                        </p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card animate-on-scroll">
                        <div class="feature-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <h3 class="feature-title">Secure Storage</h3>
                        <p class="feature-description">
                            Your research data is protected with enterprise-grade security, 
                            encrypted storage, and regular backups.
                        </p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card animate-on-scroll">
                        <div class="feature-icon">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <h3 class="feature-title">Smart Scheduling</h3>
                        <p class="feature-description">
                            Automated scheduling for defense presentations, 
                            meetings, and deadlines with calendar integration.
                        </p>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="feature-card animate-on-scroll">
                        <div class="feature-icon">
                            <i class="fas fa-mobile-alt"></i>
                        </div>
                        <h3 class="feature-title">Mobile Ready</h3>
                        <p class="feature-description">
                            Access your research repository anywhere, anytime with our 
                            fully responsive mobile-optimized interface.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section class="about" id="about">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <h2 class="section-title animate-on-scroll">About the Platform</h2>
                    <p class="section-subtitle animate-on-scroll">
                        Learn more about our comprehensive research management system
                    </p>
                </div>
            </div>
            <div class="row g-4">
                <div class="col-lg-4 col-md-6">
                    <div class="about-card animate-on-scroll">
                        <h4><i class="fas fa-graduation-cap me-2"></i>For Students</h4>
                        <ul>
                            <li><i class="fas fa-check"></i>Submit research proposals</li>
                            <li><i class="fas fa-check"></i>Upload thesis documents</li>
                            <li><i class="fas fa-check"></i>Track review progress</li>
                            <li><i class="fas fa-check"></i>Schedule defense presentations</li>
                            <li><i class="fas fa-check"></i>Receive feedback and comments</li>
                            <li><i class="fas fa-check"></i>Access research guidelines</li>
                        </ul>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="about-card animate-on-scroll">
                        <h4><i class="fas fa-chalkboard-teacher me-2"></i>For Panelists</h4>
                        <ul>
                            <li><i class="fas fa-check"></i>Review assigned research</li>
                            <li><i class="fas fa-check"></i>Provide detailed feedback</li>
                            <li><i class="fas fa-check"></i>Schedule evaluations</li>
                            <li><i class="fas fa-check"></i>Manage defense sessions</li>
                            <li><i class="fas fa-check"></i>Generate evaluation reports</li>
                            <li><i class="fas fa-check"></i>Collaborate with other panelists</li>
                        </ul>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="about-card animate-on-scroll">
                        <h4><i class="fas fa-user-tie me-2"></i>For Advisors</h4>
                        <ul>
                            <li><i class="fas fa-check"></i>Guide student research</li>
                            <li><i class="fas fa-check"></i>Monitor research progress</li>
                            <li><i class="fas fa-check"></i>Review thesis documents</li>
                            <li><i class="fas fa-check"></i>Manage assigned groups</li>
                            <li><i class="fas fa-check"></i>Provide academic guidance</li>
                            <li><i class="fas fa-check"></i>Schedule consultations</li>
                        </ul>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="about-card animate-on-scroll">
                        <h4><i class="fas fa-clipboard-list me-2"></i>For Subject Teachers</h4>
                        <ul>
                            <li><i class="fas fa-check"></i>Approve research titles</li>
                            <li><i class="fas fa-check"></i>Manage research groups</li>
                            <li><i class="fas fa-check"></i>Coordinate title hearings</li>
                            <li><i class="fas fa-check"></i>Oversee group assignments</li>
                            <li><i class="fas fa-check"></i>Handle title backlogs</li>
                            <li><i class="fas fa-check"></i>Process research forms</li>
                        </ul>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="about-card animate-on-scroll">
                        <h4><i class="fas fa-university me-2"></i>For Deans</h4>
                        <ul>
                            <li><i class="fas fa-check"></i>Oversee department research</li>
                            <li><i class="fas fa-check"></i>Review research outcomes</li>
                            <li><i class="fas fa-check"></i>Monitor academic standards</li>
                            <li><i class="fas fa-check"></i>Approve major decisions</li>
                            <li><i class="fas fa-check"></i>Access executive reports</li>
                            <li><i class="fas fa-check"></i>Manage faculty resources</li>
                        </ul>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="about-card animate-on-scroll">
                        <h4><i class="fas fa-cog me-2"></i>For Administrators</h4>
                        <ul>
                            <li><i class="fas fa-check"></i>Manage user accounts</li>
                            <li><i class="fas fa-check"></i>Oversee research submissions</li>
                            <li><i class="fas fa-check"></i>Generate system reports</li>
                            <li><i class="fas fa-check"></i>Configure system settings</li>
                            <li><i class="fas fa-check"></i>Monitor platform activity</li>
                            <li><i class="fas fa-check"></i>Manage academic calendar</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Contact Section -->
   

           
          
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <div class="contact-form animate-on-scroll">
                        <?php if (isset($contact_success)): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i><?php echo $contact_success; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (isset($contact_error)): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $contact_error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <form id="contactForm" method="POST">
                            
                               
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="row g-4">
                <div class="col-lg-4">
                    <h5>WEB-BASE CURRICULUM RESEARCH SYSTEM</h5>
                    <p class="mb-3">
                        Empowering academic excellence through innovative research management solutions.
                    </p>
                    <div class="d-flex gap-3">
                        <a href="https://www.facebook.com/MMACIButuanCity" class="text-decoration-none">
                            <i class="fab fa-facebook-f"></i>
                        </a>
                    </div>
                </div>
                <div class="col-lg-2 col-md-6">
                    <h5>Quick Links</h5>
                    <ul class="list-unstyled">
                        <li><a href="#features">Features</a></li>
                        <li><a href="#about">About</a></li>
                        <li><a href="#contact">Contact</a></li>
                        <li><a href="#">Support</a></li>
                    </ul>
                </div>
                <div class="col-lg-2 col-md-6">
                    <h5>For Users</h5>
                    <ul class="list-unstyled">
                        <li><a href="#" onclick="openLoginModal('student')">Student Portal</a></li>
                        <li><a href="#" onclick="openLoginModal('panelist')">Panelist Portal</a></li>
                        <li><a href="#" onclick="openLoginModal('admin')">Admin Portal</a></li>
                        <li><a href="#">User Guide</a></li>
                    </ul>
                </div>
                <div class="col-lg-4">
                    <h5>Contact Information</h5>
                    <ul class="list-unstyled">
                        <li><i class="fas fa-map-marker-alt me-2"></i>North Montilla Boulevard Brgy. Ong-Yiu, Butuan City, 8600.</li>
                        <li><i class="fas fa-phone me-2"></i>09171059644 | (032) 505 7855 </li>
                        <li><i class="fas fa-envelope me-2"></i>schoolpresident@mmacibutuan.edu.ph</li>
                    </ul>
                </div>
            </div>
            <div class="footer-bottom">
                <p>&copy; <?php echo date('Y'); ?> Merchant Marine Academy of Caraga Inc. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <!-- Login Modal -->
    <div class="modal fade" id="loginModal" tabindex="-1" aria-labelledby="loginModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="loginModalTitle">Login to System</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?php if (isset($login_error)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle me-2"></i><?php echo $login_error; ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="text-center mb-3">
                        <p class="text-muted">Enter your credentials to access the system</p>
                    </div>
                    
                    <form id="loginForm" method="POST">
                        <div class="mb-3">
                            <label for="username" class="form-label">Username</label>
                            <input type="text" class="form-control" id="username" name="username" required>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control" id="password" name="password" required>
                        </div>
                        <button type="submit" name="login" class="btn btn-primary w-100">
                            <i class="fas fa-sign-in-alt me-2"></i>
                            Login
                        </button>
                    </form>
                    
                    <div class="text-center mt-3">
                        <small class="text-muted">
                            <i class="fas fa-info-circle me-1"></i>
                            You will be automatically redirected based on your account type
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Page Loader
        window.addEventListener('load', function() {
            const loader = document.getElementById('pageLoader');
            setTimeout(() => {
                loader.classList.add('hidden');
                setTimeout(() => {
                    loader.style.display = 'none';
                }, 500);
            }, 1000);
        });

        // Mobile menu functionality (Preserved)
        document.addEventListener('DOMContentLoaded', function() {
            const navbarToggler = document.querySelector('.navbar-toggler');
            const navbarCollapse = document.querySelector('.navbar-collapse');
            const body = document.body;
            
            if (navbarToggler && navbarCollapse) {
                navbarToggler.addEventListener('click', function() {
                    // Toggle body scroll lock
                    if (navbarCollapse.classList.contains('show')) {
                        body.classList.remove('menu-open');
                    } else {
                        body.classList.add('menu-open');
                    }
                });
                
                // Close menu when clicking outside
                document.addEventListener('click', function(e) {
                    if (!navbarToggler.contains(e.target) && !navbarCollapse.contains(e.target)) {
                        if (navbarCollapse.classList.contains('show')) {
                            navbarToggler.click();
                            body.classList.remove('menu-open');
                        }
                    }
                });
                
                // Close menu when clicking on nav items
                const navItems = navbarCollapse.querySelectorAll('.nav-item .btn');
                navItems.forEach(item => {
                    item.addEventListener('click', function() {
                        if (navbarCollapse.classList.contains('show')) {
                            body.classList.remove('menu-open');
                        }
                    });
                });
            }
        });

        // Login modal functionality
        function openLoginModal() {
            document.getElementById('loginModalTitle').textContent = 'Login to System';
            var loginModal = new bootstrap.Modal(document.getElementById('loginModal'));
            loginModal.show();
        }

        // Smooth scrolling for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const targetId = this.getAttribute('href');
                if (targetId === '#') return;
                
                const targetElement = document.querySelector(targetId);
                if (targetElement) {
                    window.scrollTo({
                        top: targetElement.offsetTop - 70,
                        behavior: 'smooth'
                    });
                }
            });
        });

        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const navbar = document.querySelector('.navbar');
            if (window.scrollY > 50) {
                navbar.style.background = 'rgba(255, 255, 255, 0.98)';
                navbar.style.boxShadow = '0 2px 20px rgba(0, 0, 0, 0.1)';
            } else {
                navbar.style.background = 'rgba(255, 255, 255, 0.95)';
                navbar.style.boxShadow = '0 1px 3px rgba(0, 0, 0, 0.1)';
            }
        });

        // Form submissions with AJAX
        document.getElementById('contactForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            formData.append('contact_submit', '1');

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.text())
            .then(html => {
                // Extract and show the success/error message
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const success = doc.querySelector('.alert-success');
                const error = doc.querySelector('.alert-danger');
                
                // Clear any existing alerts
                document.querySelectorAll('.alert').forEach(alert => alert.remove());
                
                if (success) {
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-success';
                    alert.innerHTML = '<i class="fas fa-check-circle me-2"></i>' + success.textContent;
                    this.insertBefore(alert, this.firstChild);
                    this.reset();
                } else if (error) {
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-danger';
                    alert.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i>' + error.textContent;
                    this.insertBefore(alert, this.firstChild);
                }
            })
            .catch(error => {
                const alert = document.createElement('div');
                alert.className = 'alert alert-danger';
                alert.innerHTML = '<i class="fas fa-exclamation-circle me-2"></i>An error occurred. Please try again.';
                this.insertBefore(alert, this.firstChild);
            });
        });

        // Enhanced scroll animations
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };

        const observer = new IntersectionObserver(function(entries) {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('visible');
                    entry.target.classList.add('animate-fade-in-up');
                }
            });
        }, observerOptions);

        // Observe elements for animation
        document.querySelectorAll('.animate-on-scroll, .feature-card, .about-card').forEach(el => {
            observer.observe(el);
        });
    </script>
</body>
</html>