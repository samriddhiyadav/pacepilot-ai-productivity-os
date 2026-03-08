<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PacePilot | AI-Powered Productivity OS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link
        href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500;600;700&family=Montserrat:wght@300;400;500;600&family=Playfair+Display:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <style>
        :root {
            --sapphire: #305070;
            --royal-blue: #112260;
            --oxford-blue: #002147;
            --quicksand: #EDC58F;
            --swan-wing: #F5F0E9;
            --chellstone: #D9CBC2;
            --tan: #D2B48C;
            --text-dark: #1A1A1A;
            --text-light: #F5F5F5;
            --gold-gradient: linear-gradient(135deg, #D4AF37 0%, #F5D68F 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Cormorant Garamond', serif;
            background-color: var(--swan-wing);
            color: var(--text-dark);
            overflow-x: hidden;
            line-height: 1.6;
        }

        h1,
        h2,
        h3,
        h4,
        .logo {
            font-family: 'Playfair Display', serif;
            font-weight: 600;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Header Styles */
        header {
            background: linear-gradient(135deg, var(--oxford-blue), var(--royal-blue));
            color: var(--text-light);
            padding: 1.5rem 0;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 30px rgba(0, 0, 0, 0.2);
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
            z-index: 2;
        }

        .logo {
            font-size: 2.2rem;
            display: flex;
            align-items: center;
            letter-spacing: 1px;
        }

        .logo-icon {
            margin-right: 12px;
            color: var(--quicksand);
            animation: pulse 2s infinite;
        }

        nav ul {
            display: flex;
            list-style: none;
        }

        nav ul li {
            margin-left: 2.5rem;
        }

        nav ul li a {
            color: var(--swan-wing);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            position: relative;
            font-family: 'Montserrat', sans-serif;
            letter-spacing: 0.5px;
        }

        nav ul li a:hover {
            color: var(--quicksand);
        }

        nav ul li a::after {
            content: '';
            position: absolute;
            width: 0;
            height: 2px;
            bottom: -5px;
            left: 0;
            background-color: var(--quicksand);
            transition: width 0.3s ease;
        }

        nav ul li a:hover::after {
            width: 100%;
        }

        .mobile-menu-btn {
            display: none;
            background: none;
            border: none;
            color: var(--text-light);
            font-size: 1.8rem;
            cursor: pointer;
        }

        /* Hero Section */
        .hero {
            height: 90vh;
            min-height: 700px;
            display: flex;
            align-items: center;
            position: relative;
            overflow: hidden;
            background: linear-gradient(rgba(0, 33, 71, 0.85), rgba(17, 34, 96, 0.9)), url('https://images.unsplash.com/photo-1499750310107-5fef28a66643?ixlib=rb-4.0.3&auto=format&fit=crop&w=1470&q=80');
            background-size: cover;
            background-position: center;
            color: var(--swan-wing);
        }

        .hero-content {
            position: relative;
            z-index: 2;
            max-width: 700px;
        }

        .hero h1 {
            font-size: 4.5rem;
            margin-bottom: 2rem;
            line-height: 1.1;
            letter-spacing: 1px;
            animation: fadeInUp 1s ease;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.3);
        }

        .hero p {
            font-size: 1.4rem;
            margin-bottom: 3rem;
            animation: fadeInUp 1s ease 0.2s forwards;
            opacity: 0;
            font-weight: 300;
            letter-spacing: 0.5px;
        }

        .cta-buttons {
            display: flex;
            gap: 1.5rem;
            animation: fadeInUp 1s ease 0.4s forwards;
            opacity: 0;
        }

        .btn {
            padding: 1rem 2.5rem;
            border-radius: 30px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-block;
            font-family: 'Montserrat', sans-serif;
            letter-spacing: 1px;
            text-transform: uppercase;
            font-size: 0.9rem;
        }

        .btn-primary {
            background-color: var(--quicksand);
            color: var(--oxford-blue);
            border: 2px solid var(--quicksand);
        }

        .btn-primary:hover {
            background-color: transparent;
            color: var(--quicksand);
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2);
        }

        .btn-secondary {
            border: 2px solid var(--quicksand);
            color: var(--quicksand);
            background-color: transparent;
        }

        .btn-secondary:hover {
            background-color: var(--quicksand);
            color: var(--oxford-blue);
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2);
        }

        /* Floating Elements */
        .floating-element {
            position: absolute;
            background-color: rgba(237, 197, 143, 0.15);
            border-radius: 50%;
            filter: blur(40px);
            z-index: 1;
        }

        .floating-element-1 {
            width: 400px;
            height: 400px;
            top: -200px;
            right: -200px;
            animation: float 18s infinite ease-in-out;
        }

        .floating-element-2 {
            width: 300px;
            height: 300px;
            bottom: 100px;
            left: -150px;
            animation: float 15s infinite ease-in-out 3s;
        }

        .floating-element-3 {
            width: 200px;
            height: 200px;
            top: 40%;
            right: 20%;
            animation: float 12s infinite ease-in-out 2s;
        }

        /* Luxurious Features Section */
        .features {
            padding: 80px 0;
            background-color: var(--swan-wing);
            position: relative;
            overflow: hidden;
        }

        .section-title {
            text-align: center;
            margin-bottom: 60px;
        }

        .section-title h2 {
            font-size: 2.5rem;
            color: var(--oxford-blue);
            margin-bottom: 15px;
            position: relative;
            display: inline-block;
        }

        .section-title h2:after {
            content: '';
            position: absolute;
            width: 60px;
            height: 3px;
            background: var(--gold-gradient);
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
        }


        .subtitle {
            color: #666;
            font-size: 1.1rem;
            max-width: 600px;
            margin: 0 auto;
            font-weight: 300;
        }

        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
            position: relative;
            z-index: 2;
        }

        .feature-card {
            background: white;
            border-radius: 16px;
            padding: 40px 30px;
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.05);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(210, 180, 140, 0.2);
        }

        .feature-card:before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 0;
            background: var(--gold-gradient);
            transition: all 0.6s ease;
        }

        .feature-card:hover:before {
            height: 100%;
        }

        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.1);
        }

        .feature-icon {
            width: 70px;
            height: 70px;
            background: var(--gold-gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 25px;
            color: var(--oxford-blue);
            font-size: 1.8rem;
            transition: all 0.4s ease;
        }

        .feature-card:hover .feature-icon {
            transform: rotate(15deg) scale(1.1);
        }

        .feature-card h3 {
            font-size: 1.4rem;
            margin-bottom: 15px;
            color: var(--oxford-blue);
            position: relative;
            display: inline-block;
        }

        .feature-card h3:after {
            content: '';
            position: absolute;
            width: 0;
            height: 2px;
            bottom: -5px;
            left: 0;
            background: var(--gold-gradient);
            transition: width 0.4s ease;
        }

        .feature-card:hover h3:after {
            width: 50px;
        }

        .feature-card p {
            font-size: 1rem;
            color: #666;
            line-height: 1.7;
            font-weight: 300;
        }

        /* How It Works Section */
        .how-it-works {
            padding: 6rem 0;
            background-color: var(--swan-wing);
            position: relative;
            overflow: hidden;
        }

        .steps {
            display: flex;
            flex-direction: column;
            gap: 30px;
            max-width: 900px;
            margin: 0 auto;
            position: relative;
            z-index: 2;
        }

        .step {
            display: flex;
            gap: 3rem;
            align-items: center;
            padding: 3rem;
            background-color: white;
            border-radius: 16px;
            position: relative;
            overflow: hidden;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(210, 180, 140, 0.2);
        }

        .step:before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 0;
            background: var(--gold-gradient);
            transition: all 0.6s ease;
        }

        .step:hover:before {
            height: 100%;
        }

        .step:hover {
            transform: translateY(-5px);
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.1);
        }

        .step-number {
            font-size: 4rem;
            font-weight: 700;
            color: var(--royal-blue);
            opacity: 0.15;
            min-width: 80px;
            font-family: 'Playfair Display', serif;
            transition: all 0.4s ease;
        }

        .step:hover .step-number {
            opacity: 0.3;
            transform: scale(1.05);
        }

        .step-content h3 {
            font-size: 1.8rem;
            margin-bottom: 1.5rem;
            color: var(--oxford-blue);
            position: relative;
            display: inline-block;
        }

        .step-content h3:after {
            content: '';
            position: absolute;
            width: 0;
            height: 2px;
            bottom: -5px;
            left: 0;
            background: var(--gold-gradient);
            transition: width 0.4s ease;
        }

        .step:hover .step-content h3:after {
            width: 50px;
        }

        /* Add floating elements like features section */
        .how-it-works .floating-element {
            position: absolute;
            background-color: rgba(17, 34, 96, 0.05);
            border-radius: 50%;
            filter: blur(40px);
            z-index: 1;
        }

        .how-it-works .floating-element-1 {
            width: 300px;
            height: 300px;
            top: 10%;
            right: -150px;
            animation: float 15s infinite ease-in-out;
        }

        .how-it-works .floating-element-2 {
            width: 200px;
            height: 200px;
            bottom: 20%;
            left: -100px;
            animation: float 12s infinite ease-in-out 3s;
        }

        /* Testimonials */
        .testimonials {
            padding: 6rem 0;
            background-color: var(--swan-wing);
            position: relative;
            overflow: hidden;
        }

        .testimonial-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
            position: relative;
            z-index: 2;
        }

        .testimonial-card {
            background: white;
            border-radius: 16px;
            padding: 40px 30px;
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.05);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(210, 180, 140, 0.2);
        }

        .testimonial-card:before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 0;
            background: var(--gold-gradient);
            transition: all 0.6s ease;
        }

        .testimonial-card:hover:before {
            height: 100%;
        }

        .testimonial-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.1);
        }

        .testimonial-card::after {
            content: '"';
            position: absolute;
            top: 30px;
            left: 30px;
            font-family: 'Playfair Display', serif;
            font-size: 6rem;
            color: var(--royal-blue);
            opacity: 0.05;
            line-height: 1;
            z-index: 0;
        }

        .testimonial-text {
            font-style: italic;
            margin-bottom: 2rem;
            position: relative;
            z-index: 1;
            font-size: 1.1rem;
            line-height: 1.7;
            font-weight: 300;
            color: #555;
        }

        .author-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--quicksand);
            transition: all 0.3s ease;
        }

        .testimonial-card:hover .author-avatar {
            transform: scale(1.05);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .author-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--quicksand);
        }

        .author-info h4 {
            color: var(--oxford-blue);
            font-family: 'Montserrat', sans-serif;
            font-weight: 600;
        }

        .author-info p {
            font-size: 0.9rem;
            color: var(--text-dark);
            opacity: 0.7;
            font-weight: 300;
        }

        /* CTA Section */
        .cta-section {
            padding: 6rem 0;
            background: linear-gradient(135deg, var(--oxford-blue), var(--royal-blue));
            color: var(--swan-wing);
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .cta-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: url('https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?ixlib=rb-4.0.3&auto=format&fit=crop&w=1470&q=80') center/cover;
            opacity: 0.1;
            z-index: 1;
        }

        .cta-section .container {
            position: relative;
            z-index: 2;
        }

        .cta-section h2 {
            font-size: 3.5rem;
            margin-bottom: 2rem;
            letter-spacing: 1px;
        }

        .cta-section p {
            max-width: 700px;
            margin: 0 auto 3rem;
            font-size: 1.3rem;
            font-weight: 300;
            letter-spacing: 0.5px;
        }

        /* Footer */
        footer {
            background-color: var(--oxford-blue);
            color: var(--swan-wing);
            padding: 4rem 0 2rem;
            position: relative;
        }

        .footer-content {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 3rem;
            margin-bottom: 3rem;
        }

        .footer-column h3 {
            font-size: 1.5rem;
            margin-bottom: 2rem;
            color: var(--quicksand);
            letter-spacing: 1px;
        }

        .footer-column p {
            font-weight: 300;
            line-height: 1.7;
            margin-bottom: 1.5rem;
        }

        .footer-column ul {
            list-style: none;
        }

        .footer-column ul li {
            margin-bottom: 1rem;
        }

        .footer-column ul li a {
            color: var(--swan-wing);
            text-decoration: none;
            transition: all 0.3s ease;
            font-weight: 300;
            letter-spacing: 0.5px;
        }

        .footer-column ul li a:hover {
            color: var(--quicksand);
            padding-left: 5px;
        }

        .social-links {
            display: flex;
            gap: 1.5rem;
        }

        .social-links a {
            color: var(--swan-wing);
            font-size: 1.5rem;
            transition: all 0.3s ease;
        }

        .social-links a:hover {
            color: var(--quicksand);
            transform: translateY(-5px);
        }

        .copyright {
            text-align: center;
            padding-top: 3rem;
            border-top: 1px solid rgba(245, 240, 233, 0.2);
            font-size: 0.9rem;
            opacity: 0.7;
            font-weight: 300;
        }

        /* Animations */
        @keyframes float {

            0%,
            100% {
                transform: translateY(0) rotate(0deg);
            }

            50% {
                transform: translateY(-20px) rotate(3deg);
            }
        }

        @keyframes pulse {

            0%,
            100% {
                transform: scale(1);
                opacity: 1;
            }

            50% {
                transform: scale(1.05);
                opacity: 0.8;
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

        @keyframes goldShine {
            0% {
                background-position: 0% 50%;
            }

            50% {
                background-position: 100% 50%;
            }

            100% {
                background-position: 0% 50%;
            }
        }

        /* Responsive Adjustments */
        @media (max-width: 1200px) {
            .hero h1 {
                font-size: 3.8rem;
            }
        }

        @media (max-width: 992px) {
            .hero h1 {
                font-size: 3.2rem;
            }

            .feature-card {
                padding: 30px 25px;
            }

            .step {
                padding: 2.5rem;
            }
        }

        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                text-align: center;
            }

            nav ul {
                margin-top: 1.5rem;
                flex-direction: column;
                gap: 1.5rem;
                display: none;
            }

            nav ul.show {
                display: flex;
            }

            nav ul li {
                margin-left: 0;
            }

            .mobile-menu-btn {
                display: block;
                position: absolute;
                top: 1.5rem;
                right: 20px;
            }

            .hero {
                height: auto;
                padding: 6rem 0;
                min-height: auto;
                text-align: center;
            }

            .hero h1 {
                font-size: 2.8rem;
            }

            .hero p {
                font-size: 1.2rem;
            }

            .cta-buttons {
                flex-direction: column;
                align-items: center;
            }

            .steps {
                gap: 2rem;
            }

            .step {
                flex-direction: column;
                gap: 1.5rem;
                padding: 2rem;
            }

            .step-number {
                font-size: 3rem;
            }

            .cta-section h2 {
                font-size: 2.5rem;
            }

            .section-title h2 {
                font-size: 2.2rem;
            }

            .feature-card {
                padding: 25px 20px;
            }

            .feature-icon {
                width: 60px;
                height: 60px;
                font-size: 1.5rem;
            }
        }

        @media (max-width: 576px) {
            .logo {
                font-size: 1.8rem;
            }

            .hero h1 {
                font-size: 2.2rem;
            }

            .section-title h2 {
                font-size: 1.8rem;
            }

            .subtitle {
                font-size: 1rem;
            }

            .btn {
                padding: 0.8rem 1.8rem;
                font-size: 0.8rem;
            }

            .feature-card h3 {
                font-size: 1.2rem;
            }

            .feature-card p {
                font-size: 0.9rem;
            }

            .testimonial-card {
                padding: 2rem;
            }

            .cta-section h2 {
                font-size: 2rem;
            }

            .cta-section p {
                font-size: 1.1rem;
            }
        }
    </style>
</head>

<body>
    <!-- Header -->
    <header>
        <div class="floating-element floating-element-1"></div>
        <div class="floating-element floating-element-2"></div>
        <div class="floating-element floating-element-3"></div>

        <div class="container header-content">
            <div class="logo">
                <i class="fas fa-compass logo-icon"></i>
                <span>PacePilot</span>
            </div>
            <nav>
                <ul id="nav-menu">
                    <li><a href="#features">Features</a></li>
                    <li><a href="#how-it-works">Method</a></li>
                    <li><a href="#testimonials">Testimonials</li>
                    <li><a href="#pricing">Pricing</a></li>
                    <li><a href="#contact">Contact</a></li>
                </ul>
            </nav>
            <button class="mobile-menu-btn" id="mobile-menu-btn">
                <i class="fas fa-bars"></i>
            </button>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="hero">
        <div class="container hero-content">
            <h1>Effortless Productivity,<br>Elevated by Design</h1>
            <p>The sophisticated productivity system that harmonizes your schedule, goals, and habits with AI-powered
                precision and timeless elegance.</p>
            <div class="cta-buttons">
                <a href="auth.php" class="btn btn-primary">Begin Your Journey</a>
                <a href="#demo" class="btn btn-secondary">Explore Features</a>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="features" id="features">
        <div class="container">
            <div class="section-title">
                <h2>Productivity Engineered</h2>
                <p class="subtitle">AI-powered tools for focused achievement</p>
            </div>

            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <h3>Smart Scheduling</h3>
                    <p>AI-optimized daily planning that adapts to your energy levels and priorities, creating perfect
                        time blocks for maximum efficiency.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-mountain"></i>
                    </div>
                    <h3>Goal Mapping</h3>
                    <p>Visualize your progress with elegant milestone tracking that motivates without overwhelming.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-infinity"></i>
                    </div>
                    <h3>Habit Science</h3>
                    <p>Behavioral tracking with intelligent suggestions to reinforce positive patterns.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-book"></i>
                    </div>
                    <h3>Media Control</h3>
                    <p>Curated content consumption with intelligent filtering and spaced repetition.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-brain"></i>
                    </div>
                    <h3>AI Insights</h3>
                    <p>Personalized analytics that reveal your most productive patterns and hidden opportunities.</p>
                </div>

                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-people-group"></i>
                    </div>
                    <h3>Team Sync</h3>
                    <p>Elegant collaboration tools that maintain individual focus while aligning team objectives.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- How It Works Section -->
    <section class="how-it-works" id="how-it-works">
        <div class="container">
        
        <div class="section-title">
            <h2>The PacePilot Method</h2>
            <p class="subtitle">A refined approach to productivity that respects your time and cognitive energy</p>
        </div>
        <div class="steps">
            <div class="step">
                <div class="step-number">1</div>
                <div class="step-content">
                    <h3>Morning Orchestration</h3>
                    <p>"8:15 AM: Morning pages (creativity), 9:30 AM: Deep work session (project milestone), 11:45
                        AM: Review French flashcards (goal progress)." Wake to a symphony of perfectly timed
                        activities that respect your energy curve.</p>
                </div>
            </div>
            <div class="step">
                <div class="step-number">2</div>
                <div class="step-content">
                    <h3>Contextual Intelligence</h3>
                    <p>"You typically skip the gym when meetings run late—would you like to schedule a 15-minute
                        home workout instead?" The system understands your patterns and offers elegant alternatives.
                    </p>
                </div>
            </div>
            <div class="step">
                <div class="step-number">3</div>
                <div class="step-content">
                    <h3>Evening Reflection</h3>
                    <p>"You completed 82% of planned activities today. The writing session took 40% longer than
                        estimated—would you like to adjust future time blocks?" End your day with insightful
                        analytics, not guilt.</p>
                </div>
            </div>
        </div>
        </div>
    </section>

    <!-- Testimonials -->
    <section class="testimonials" id="testimonials">
        <div class="container">
            <div class="section-title">
                <h2>Voices of Distinction</h2>
                <p class="subtitle">Join the community of discerning professionals who've elevated their productivity
                </p>
            </div>
            <div class="testimonial-grid">
                <div class="testimonial-card">
                    <p class="testimonial-text">PacePilot transformed my morning routine from chaotic to curated. The AI
                        understood my creative peaks better than I did, scheduling writing sessions when I'm most
                        inspired and administrative tasks when my energy naturally dips.</p>
                    <div class="testimonial-author">
                        <img src="https://randomuser.me/api/portraits/women/68.jpg" alt="Eleanor R."
                            class="author-avatar">
                        <div class="author-info">
                            <h4>Eleanor R.</h4>
                            <p>Novelist & Essayist</p>
                        </div>
                    </div>
                </div>
                <div class="testimonial-card">
                    <p class="testimonial-text">As a venture capitalist, every minute counts. PacePilot's predictive
                        scheduling has given me back 10-12 hours weekly by optimizing transition times between meetings
                        and protecting my focus periods.</p>
                    <div class="testimonial-author">
                        <img src="https://randomuser.me/api/portraits/men/75.jpg" alt="Nathaniel W."
                            class="author-avatar">
                        <div class="author-info">
                            <h4>Nathaniel W.</h4>
                            <p>Partner at Birch Ventures</p>
                        </div>
                    </div>
                </div>
                <div class="testimonial-card">
                    <p class="testimonial-text">The media tracking system alone justifies the subscription. I've doubled
                        my reading retention by spacing reviews at optimal intervals, and the automatic scheduling
                        ensures I make consistent progress.</p>
                    <div class="testimonial-author">
                        <img src="https://randomuser.me/api/portraits/women/42.jpg" alt="Isabelle L."
                            class="author-avatar">
                        <div class="author-info">
                            <h4>Isabelle L.</h4>
                            <p>Ph.D. Candidate, Philosophy</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA Section -->
    <section class="cta-section" id="signup">
        <div class="container">
            <h2>Ready to Redefine Your Productivity?</h2>
            <p>Experience the intersection of elegant design and intelligent time management with our 21-day trial.</p>
            <a href="#signup" class="btn btn-primary">Commence Your Trial</a>
        </div>
    </section>

    <!-- Footer -->
    <footer id="contact">
        <div class="container">
            <div class="footer-content">
                <div class="footer-column">
                    <h3>PacePilot</h3>
                    <p>An elevated productivity system for those who value both achievement and elegance.</p>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-linkedin-in"></i></a>
                        <a href="#"><i class="fab fa-pinterest-p"></i></a>
                    </div>
                </div>
                <div class="footer-column">
                    <h3>Product</h3>
                    <ul>
                        <li><a href="#features">Features</a></li>
                        <li><a href="#pricing">Pricing</a></li>
                        <li><a href="#updates">Release Notes</a></li>
                        <li><a href="#roadmap">Roadmap</a></li>
                    </ul>
                </div>
                <div class="footer-column">
                    <h3>Resources</h3>
                    <ul>
                        <li><a href="#blog">The Journal</a></li>
                        <li><a href="#guides">Productivity Methods</a></li>
                        <li><a href="#research">Cognitive Science</a></li>
                        <li><a href="#community">Salon Discussions</a></li>
                    </ul>
                </div>
                <div class="footer-column">
                    <h3>Company</h3>
                    <ul>
                        <li><a href="#about">Our Philosophy</a></li>
                        <li><a href="#careers">Join Our Team</a></li>
                        <li><a href="#press">Press Kit</a></li>
                        <li><a href="#contact">Get in Touch</a></li>
                    </ul>
                </div>
            </div>
            <div class="copyright">
                <p>&copy; 2025 PacePilot. All rights reserved. Designed at
                    <a href="https://radhakrishnawebsolution.in" target="_blank" style="color: var(--quicksand);">Radhakrishna Web Solution</a>
                    by Ravikant Upadhyay, Samriddhi Yadav and Varsha.
                </p>
            </div>
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Mobile menu toggle
            const mobileMenuBtn = document.getElementById('mobile-menu-btn');
            const navMenu = document.getElementById('nav-menu');

            mobileMenuBtn.addEventListener('click', () => {
                navMenu.classList.toggle('show');
                mobileMenuBtn.innerHTML = navMenu.classList.contains('show') ?
                    '<i class="fas fa-times"></i>' : '<i class="fas fa-bars"></i>';
            });

            // Smooth scrolling for anchor links
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function (e) {
                    e.preventDefault();

                    const targetId = this.getAttribute('href');
                    const targetElement = document.querySelector(targetId);

                    if (targetElement) {
                        window.scrollTo({
                            top: targetElement.offsetTop - 100,
                            behavior: 'smooth'
                        });

                        // Close mobile menu if open
                        if (navMenu.classList.contains('show')) {
                            navMenu.classList.remove('show');
                            mobileMenuBtn.innerHTML = '<i class="fas fa-bars"></i>';
                        }
                    }
                });
            });

            // Animation on scroll with intersection observer for better performance
            const animateElements = () => {
                const elements = document.querySelectorAll('.feature-card, .step, .testimonial-card');

                const observer = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            entry.target.style.opacity = '1';
                            entry.target.style.transform = 'translateY(0)';
                            observer.unobserve(entry.target);
                        }
                    });
                }, { threshold: 0.1 });

                elements.forEach(element => {
                    element.style.opacity = '0';
                    element.style.transform = 'translateY(30px)';
                    element.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
                    observer.observe(element);
                });
            };

            animateElements();
        });
    </script>
</body>

</html>