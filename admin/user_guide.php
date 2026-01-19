<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>User Guide - Grammarly Tech Based</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-blue: #1e40af;
            --secondary-blue: #3b82f6;
            --light-blue: #dbeafe;
            --primary-yellow: #fbbf24;
            --secondary-yellow: #f59e0b;
            --light-yellow: #fef3c7;
            --white: #ffffff;
            --light-gray: #f8fafc;
            --medium-gray: #64748b;
            --dark-gray: #334155;
            --success-color: #10b981;
            --border-color: #e2e8f0;
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --border-radius: 12px;
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--light-gray);
            color: var(--dark-gray);
            line-height: 1.6;
            min-height: 100vh;
            padding: 2rem 0;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            background: var(--white);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-lg);
            padding: 3rem;
            border: 1px solid var(--border-color);
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 2rem;
            color: var(--primary-yellow);
            text-decoration: none;
            font-weight: 600;
            border: 2px solid var(--primary-yellow);
            border-radius: var(--border-radius);
            padding: 0.75rem 1.5rem;
            background: var(--white);
            transition: var(--transition);
            box-shadow: var(--shadow-sm);
        }

        .back-link:hover {
            background: var(--primary-yellow);
            color: var(--dark-gray);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .header {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            margin-bottom: 2rem;
            padding-bottom: 2rem;
            border-bottom: 2px solid var(--light-blue);
        }

        .logo {
            width: 120px;
            height: 60px;
            object-fit: contain;
            border-radius: var(--border-radius);
            border: 2px solid var(--border-color);
            background: var(--white);
            box-shadow: var(--shadow-sm);
            padding: 0.5rem;
        }

        .title {
            color: var(--primary-blue);
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0;
        }

        .subtitle {
            color: var(--medium-gray);
            font-size: 1.1rem;
            margin-top: 0.5rem;
        }

        h2 {
            color: var(--primary-blue);
            font-size: 1.5rem;
            font-weight: 600;
            margin: 2rem 0 1rem 0;
            padding-bottom: 0.5rem;
            border-bottom: 2px solid var(--light-yellow);
        }

        h3 {
            color: var(--secondary-blue);
            font-size: 1.2rem;
            font-weight: 600;
            margin: 1.5rem 0 0.75rem 0;
        }

        p {
            margin-bottom: 1rem;
            color: var(--dark-gray);
        }

        ul, ol {
            margin-bottom: 1.5rem;
            padding-left: 1.5rem;
        }

        li {
            margin-bottom: 0.5rem;
            color: var(--dark-gray);
        }

        .tip-box {
            background: var(--light-blue);
            border-left: 4px solid var(--primary-blue);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin: 1.5rem 0;
            box-shadow: var(--shadow-sm);
        }

        .tip-box strong {
            color: var(--primary-blue);
        }

        .warning-box {
            background: var(--light-yellow);
            border-left: 4px solid var(--primary-yellow);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin: 1.5rem 0;
            box-shadow: var(--shadow-sm);
        }

        .warning-box strong {
            color: var(--secondary-yellow);
        }

        .faq-section {
            margin-top: 2rem;
            background: var(--light-gray);
            border-radius: var(--border-radius);
            padding: 2rem;
            border: 1px solid var(--border-color);
        }

        .faq-item {
            margin-bottom: 1.5rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid var(--border-color);
        }

        .faq-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .faq-q {
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
            font-size: 1.1rem;
        }

        .faq-a {
            color: var(--dark-gray);
            line-height: 1.6;
        }

        .contact-box {
            background: var(--success-color);
            color: var(--white);
            border-radius: var(--border-radius);
            padding: 2rem;
            margin-top: 2rem;
            text-align: center;
            box-shadow: var(--shadow-md);
        }

        .contact-box a {
            color: var(--white);
            font-weight: 600;
            text-decoration: underline;
        }

        .contact-box a:hover {
            color: var(--light-yellow);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 1rem 2rem;
            font-size: 1.1rem;
            border: none;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition);
            margin-top: 1rem;
            box-shadow: var(--shadow-sm);
        }

        .btn-primary {
            background: var(--primary-blue);
            color: var(--white);
            border: 2px solid var(--primary-blue);
        }

        .btn-primary:hover {
            background: var(--secondary-blue);
            border-color: var(--secondary-blue);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-secondary {
            background: var(--white);
            color: var(--primary-yellow);
            border: 2px solid var(--primary-yellow);
        }

        .btn-secondary:hover {
            background: var(--primary-yellow);
            color: var(--dark-gray);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin: 2rem 0;
        }

        .feature-card {
            background: var(--white);
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            text-align: center;
            box-shadow: var(--shadow-sm);
            transition: var(--transition);
        }

        .feature-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .feature-icon {
            font-size: 2.5rem;
            color: var(--primary-blue);
            margin-bottom: 1rem;
        }

        .feature-title {
            font-weight: 600;
            color: var(--primary-blue);
            margin-bottom: 0.5rem;
        }

        .feature-desc {
            color: var(--medium-gray);
            font-size: 0.9rem;
        }

        a {
            color: var(--primary-blue);
            text-decoration: none;
        }

        a:hover {
            color: var(--secondary-blue);
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .container {
                margin: 1rem;
                padding: 2rem 1.5rem;
            }

            .header {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }

            .title {
                font-size: 2rem;
            }

            .feature-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="tech_based.php" class="back-link">
            <i class="fas fa-arrow-left"></i>
            Back to Tech Based
        </a>
        
        <div class="header">
            <img src="../uploads/g-logo.png" alt="Grammarly Logo" class="logo" />
            <div>
                <h1 class="title">User Guide</h1>
                <p class="subtitle">Complete guide to using Grammarly effectively</p>
            </div>
        </div>
        
        <div class="tip-box">
            <strong><i class="fas fa-lightbulb"></i> Welcome!</strong> This comprehensive guide will help you get the most out of the Grammarly writing assistant. Explore the sections below for step-by-step instructions, tips, and answers to common questions.
        </div>
        
        <h2><i class="fas fa-question-circle"></i> What is Grammarly?</h2>
        <p>
            Grammarly is a cloud-based writing assistant that helps you check for spelling, grammar, punctuation, clarity, engagement, and delivery mistakes in your English texts. It also detects plagiarism and suggests context-specific corrections to improve your writing quality.
        </p>
        
        <div class="feature-grid">
            <div class="feature-card">
                <div class="feature-icon">📝</div>
                <div class="feature-title">Grammar & Spelling</div>
                <div class="feature-desc">Advanced grammar and spell checking with contextual suggestions</div>
            </div>
            <div class="feature-card">
                <div class="feature-icon">🔍</div>
                <div class="feature-title">Plagiarism Detection</div>
                <div class="feature-desc">Ensure originality by checking against billions of web pages</div>
            </div>
            <div class="feature-card">
                <div class="feature-icon">✨</div>
                <div class="feature-title">Style Enhancement</div>
                <div class="feature-desc">Improve clarity, engagement, and delivery of your writing</div>
            </div>
        </div>
        
        <h2><i class="fas fa-play-circle"></i> How to Use Grammarly</h2>
        <ol>
            <li><strong>Access Grammarly:</strong> Click the "Proceed to Grammarly" button on the previous page</li>
            <li><strong>Create Account:</strong> Sign up for a free Grammarly account or log in if you already have one</li>
            <li><strong>Start Writing:</strong> Paste or type your text into the Grammarly editor</li>
            <li><strong>Review Suggestions:</strong> Review the suggestions and corrections provided by Grammarly</li>
            <li><strong>Apply Changes:</strong> Click on suggestions to apply them to improve your writing</li>
            <li><strong>Download/Copy:</strong> Save your improved text or copy it to your document</li>
        </ol>
        
        <div class="warning-box">
            <strong><i class="fas fa-exclamation-triangle"></i> Pro Tip:</strong> For academic or professional documents, use Grammarly's plagiarism checker to ensure originality and avoid unintentional plagiarism.
        </div>
        
        <h2><i class="fas fa-star"></i> Tips for Best Results</h2>
        <ul>
            <li><strong>Proofread After:</strong> Always review your text after using Grammarly for the best accuracy</li>
            <li><strong>Customize Settings:</strong> Adjust Grammarly's settings to match your writing style and goals</li>
            <li><strong>Use Browser Extension:</strong> Install the browser extension for real-time suggestions across websites</li>
            <li><strong>Set Writing Goals:</strong> Define your audience, formality, domain, and intent for better suggestions</li>
            <li><strong>Learn from Suggestions:</strong> Read explanations to improve your writing skills over time</li>
            <li><strong>Check Advanced Features:</strong> Explore the <a href="https://support.grammarly.com/" target="_blank">Grammarly Support Center</a> for advanced features</li>
        </ul>
        
        <div class="faq-section">
            <h2><i class="fas fa-question"></i> Frequently Asked Questions</h2>
            
            <div class="faq-item">
                <div class="faq-q"><i class="fas fa-money-bill-wave"></i> Is Grammarly free to use?</div>
                <div class="faq-a">Yes, Grammarly offers a free version with basic writing suggestions including grammar, spelling, and punctuation. Premium features like advanced grammar checks, vocabulary enhancement, and plagiarism detection are available with a subscription.</div>
            </div>
            
            <div class="faq-item">
                <div class="faq-q"><i class="fas fa-mobile-alt"></i> Can I use Grammarly on my phone?</div>
                <div class="faq-a">Yes, Grammarly has mobile apps for both Android and iOS devices. You can also use the mobile keyboard app for real-time suggestions while typing.</div>
            </div>
            
            <div class="faq-item">
                <div class="faq-q"><i class="fas fa-search"></i> How do I check for plagiarism?</div>
                <div class="faq-a">In the Grammarly editor, click on the "Goals" section and enable plagiarism detection. The system will scan your text against billions of web pages and academic papers (Premium feature required).</div>
            </div>
            
            <div class="faq-item">
                <div class="faq-q"><i class="fas fa-shield-alt"></i> Is my data safe with Grammarly?</div>
                <div class="faq-a">Yes, Grammarly uses industry-standard encryption and strict privacy policies to protect your data. They do not sell your personal information. For detailed information, see their <a href="https://www.grammarly.com/privacy-policy" target="_blank">Privacy Policy</a>.</div>
            </div>
            
            <div class="faq-item">
                <div class="faq-q"><i class="fas fa-language"></i> Does Grammarly support languages other than English?</div>
                <div class="faq-a">Currently, Grammarly primarily supports English writing. However, they are working on expanding to other languages in the future.</div>
            </div>
        </div>
        
        <div class="contact-box">
            <h3><i class="fas fa-headset"></i> Need More Help?</h3>
            <p>Visit the <a href="https://support.grammarly.com/" target="_blank">Grammarly Support Center</a> for detailed tutorials and troubleshooting guides.</p>
            <p>For technical issues with this system, contact your administrator at <a href="mailto:support@yourdomain.com">support@yourdomain.com</a></p>
        </div>
        
        <div style="text-align: center; margin-top: 2rem;">
            <a href="https://www.grammarly.com/signup" class="btn btn-primary" target="_blank">
                <i class="fas fa-external-link-alt"></i>
                Try Grammarly Now
            </a>
            <a href="tech_based.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i>
                Back to Tech Based
            </a>
        </div>
    </div>
</body>
</html>