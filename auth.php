<?php
require_once 'config.php';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'register':
                handleRegistration();
                break;
            case 'login':
                handleLogin();
                break;
            case 'logout':
                handleLogout();
                break;
        }
    }
}

function handleRegistration()
{
    $conn = getDBConnection();

    // Validate input
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = 'Please enter a valid email address.';
        header('Location: auth.php?mode=register');
        exit;
    }

    if (strlen($password) < 8) {
        $_SESSION['error'] = 'Password must be at least 8 characters long.';
        header('Location: auth.php?mode=register');
        exit;
    }

    if ($password !== $confirm_password) {
        $_SESSION['error'] = 'Passwords do not match.';
        header('Location: auth.php?mode=register');
        exit;
    }

    // Check if email already exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);

    if ($stmt->fetch()) {
        $_SESSION['error'] = 'Email already registered.';
        header('Location: auth.php?mode=register');
        exit;
    }

    // Hash password with pepper
    $password_hash = password_hash($password . PEPPER, PASSWORD_DEFAULT);

    // Insert new user
    try {
        $stmt = $conn->prepare("INSERT INTO users (email, password_hash) VALUES (?, ?)");
        $stmt->execute([$email, $password_hash]);

        $_SESSION['success'] = 'Registration successful! Please log in.';
        header('Location: auth.php?mode=login');
        exit;
    } catch (PDOException $e) {
        error_log("Registration error: " . $e->getMessage());
        $_SESSION['error'] = 'Registration failed. Please try again.';
        header('Location: auth.php?mode=register');
        exit;
    }
}

function handleLogin()
{
    $conn = getDBConnection();

    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = 'Please enter a valid email address.';
        header('Location: auth.php?mode=login');
        exit;
    }

    // Check login attempts
    checkLoginAttempts($email);

    // Get user data
    $stmt = $conn->prepare("SELECT id, password_hash FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password . PEPPER, $user['password_hash'])) {
        recordFailedAttempt($email);
        $_SESSION['error'] = 'Invalid email or password.';
        header('Location: auth.php?mode=login');
        exit;
    }

    // Login successful - create session
    createUserSession($user['id']);

    // Reset failed attempts
    resetFailedAttempts($email);

    // Redirect to dashboard
    header('Location: dashboard.php');
    exit;
}

function handleLogout()
{
    // Destroy session
    $_SESSION = array();

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();
    header('Location: index.php');
    exit;
}

function checkLoginAttempts($email)
{
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT attempts, last_attempt FROM login_attempts WHERE email = ?");
    $stmt->execute([$email]);
    $attempt = $stmt->fetch();

    if ($attempt && $attempt['attempts'] >= MAX_LOGIN_ATTEMPTS) {
        $last_attempt = strtotime($attempt['last_attempt']);
        $lockout_time = $last_attempt + LOGIN_LOCKOUT_TIME;

        if (time() < $lockout_time) {
            $remaining = ceil(($lockout_time - time()) / 60);
            $_SESSION['error'] = "Too many failed attempts. Please try again in {$remaining} minutes.";
            header('Location: auth.php?mode=login');
            exit;
        } else {
            // Lockout period has passed, reset attempts
            resetFailedAttempts($email);
        }
    }
}

function recordFailedAttempt($email)
{
    $conn = getDBConnection();

    // Check if record exists
    $stmt = $conn->prepare("SELECT id FROM login_attempts WHERE email = ?");
    $stmt->execute([$email]);

    if ($stmt->fetch()) {
        // Update existing record
        $stmt = $conn->prepare("UPDATE login_attempts SET attempts = attempts + 1, last_attempt = NOW() WHERE email = ?");
    } else {
        // Create new record
        $stmt = $conn->prepare("INSERT INTO login_attempts (email, attempts, last_attempt) VALUES (?, 1, NOW())");
    }

    $stmt->execute([$email]);
}

function resetFailedAttempts($email)
{
    $conn = getDBConnection();
    $stmt = $conn->prepare("DELETE FROM login_attempts WHERE email = ?");
    $stmt->execute([$email]);
}

function createUserSession($user_id)
{
    // Generate session ID
    $session_id = bin2hex(random_bytes(32));
    $expires_at = date('Y-m-d H:i:s', time() + (86400 * 30)); // 30 days

    // Store in database
    $conn = getDBConnection();
    $stmt = $conn->prepare("INSERT INTO sessions (user_id, session_id, expires_at) VALUES (?, ?, ?)");
    $stmt->execute([$user_id, $session_id, $expires_at]);

    // Set session cookie
    $_SESSION['user_id'] = $user_id;
    $_SESSION['session_id'] = $session_id;
}

// Determine which form to show
$mode = isset($_GET['mode']) ? $_GET['mode'] : 'login';
if (!in_array($mode, ['login', 'register'])) {
    $mode = 'login';
}

// Display the appropriate form
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $mode === 'login' ? 'Login' : 'Register'; ?> | PacePilot</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link
        href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600&family=Playfair+Display:wght@400;500;600;700&display=swap"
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
            --wineberry: #9D1C3D;
            --jungle-green: #2A9D8F;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Montserrat', sans-serif;
            background: linear-gradient(135deg, var(--royal-blue), white, var(--quicksand));
            color: var(--text-dark);
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background-size: cover;
            background-position: center;
            position: relative;
            overflow: auto;
        }

        /* Grainy background effect */
        body::before {
            content: "";
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-image: url('data:image/svg+xml;utf8,<svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg"><filter id="noise"><feTurbulence type="fractalNoise" baseFrequency="5" numOctaves="5" stitchTiles="stitch"/><feColorMatrix type="matrix" values="1 0 0 0 0 0 1 0 0 0 0 0 1 0 0 0 0 0 0.05 0"/></filter><rect width="100" height="100" filter="url(%23noise)"/></svg>');
            opacity: 0.15;
            pointer-events: none;
            z-index: -1;
        }

        h1,
        h2,
        h3,
        h4,
        .logo {
            font-family: 'Playfair Display', serif;
            font-weight: 600;
        }

        .auth-container {
            position: relative;
            width: 100%;
            max-width: 500px;
            max-height: fit-content;
            background: rgba(255, 255, 255, 0.9);
            border-radius: 50px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
            overflow: hidden;
            padding: 40px 2rem 1.5rem;
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            animation: fadeInUp 0.6s ease-out;
        }

        .logo {
            width: 80px;
            height: 80px;
            background: var(--royal-blue);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: -10px auto 10px;
            z-index: 10;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            transition: transform 0.3s ease;
            color: var(--tan);
            font-size: 2rem;
        }

        .logo:hover {
            transform: scale(1.05) translateY(-5px);
        }

        .auth-header {
            padding: 1rem 0 0;
            text-align: center;
        }

        .auth-header h1 {
            font-size: 1.8rem;
            margin-bottom: 0.25rem;
            color: var(--oxford-blue);
        }

        .auth-header p {
            color: var(--royal-blue);
            font-weight: 400;
            opacity: 0.8;
            font-size: 0.85rem;
            margin-bottom: 1.5rem;
        }

        .form-group {
            margin-bottom: 1rem;
            position: relative;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.4rem;
            font-weight: 500;
            color: var(--oxford-blue);
            font-size: 0.85rem;
        }

        .input-with-icon {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-icon {
            position: absolute;
            left: 12px;
            color: var(--royal-blue);
            font-size: 1rem;
            opacity: 0.8;
        }

        input {
            width: 100%;
            padding: 0.7rem 1rem 0.7rem 40px;
            border: 1px solid var(--chellstone);
            border-radius: 15px;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            background-color: rgba(245, 240, 233, 0.7);
        }

        .password-toggle {
            position: absolute;
            right: 12px;
            cursor: pointer;
            color: var(--royal-blue);
            font-size: 1rem;
            opacity: 0.7;
            transition: opacity 0.2s ease;
        }

        .password-toggle:hover {
            opacity: 1;
        }

        input:focus {
            outline: none;
            border-color: var(--quicksand);
            box-shadow: 0 0 0 3px rgba(237, 197, 143, 0.2);
        }

        button {
            padding: 0.8rem;
            border-radius: 40px;
            font-weight: 600;
            transition: all 0.3s ease;
            font-family: 'Montserrat', sans-serif;
            letter-spacing: 0.5px;
            font-size: 0.9rem;
            border: none;
            cursor: pointer;
            width: 100%;
            margin-top: 1rem;
            background: var(--oxford-blue);
            color: var(--swan-wing);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        button:hover {
            transform: translateY(-2px);
            box-shadow: 0 7px 14px rgba(0, 0, 0, 0.15);
            background: var(--royal-blue);
        }

        .switch-mode {
            margin-top: 1rem;
            text-align: center;
            font-size: 0.8rem;
            color: var(--royal-blue);
        }

        .switch-mode a {
            color: var(--royal-blue);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .switch-mode a:hover {
            color: var(--oxford-blue);
            text-decoration: underline;
        }

        .error {
            color: var(--wineberry);
            font-size: 0.75rem;
            margin-top: 0.2rem;
            display: block;
            animation: fadeIn 0.3s ease;
        }

        .success {
            color: var(--jungle-green);
            font-size: 0.75rem;
            margin-top: 0.2rem;
            display: block;
            animation: fadeIn 0.3s ease;
        }

        /* Custom Alert */
        .custom-alert {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            padding: 0.8rem 1.5rem;
            border-radius: 15px;
            font-size: 0.9rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
            z-index: 1000;
            opacity: 0;
            transition: opacity 0.3s ease, transform 0.3s ease;
            max-width: 90%;
        }

        .custom-alert.show {
            opacity: 1;
            transform: translateX(-50%) translateY(0);
        }

        .custom-alert.error {
            background-color: rgba(157, 28, 61, 0.9);
            color: white;
        }

        .custom-alert.success {
            background-color: rgba(42, 157, 143, 0.9);
            color: white;
        }

        .custom-alert.info {
            background-color: rgba(17, 34, 96, 0.9);
            color: white;
        }

        .custom-alert i {
            margin-right: 0.5rem;
        }

        /* Animations */
        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes popIn {
            0% {
                transform: scale(0.8);
                opacity: 0;
            }

            50% {
                transform: scale(1.05);
            }

            100% {
                transform: scale(1);
                opacity: 1;
            }
        }

        /* Responsive Adjustments */
        @media (max-width: 480px) {
            .auth-container {
                max-width: 90%;
                padding: 30px 1.5rem 1.5rem;
            }

            .logo {
                width: 70px;
                height: 70px;
                margin: -70px auto 15px;
                font-size: 1.8rem;
            }

            .auth-header h1 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>

<body>
    <div class="auth-container">
        <div class="logo">
            <i class="fas fa-compass"></i>
        </div>

        <div class="auth-header">
            <?php if (isset($_SESSION['error'])): ?>
                <div class="error"><?php echo htmlspecialchars($_SESSION['error']);
                unset($_SESSION['error']); ?></div>
            <?php endif; ?>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="success"><?php echo htmlspecialchars($_SESSION['success']);
                unset($_SESSION['success']); ?></div>
            <?php endif; ?>

            <h1><?php echo $mode === 'login' ? 'Welcome Back' : 'Create Account'; ?></h1>
            <p><?php echo $mode === 'login' ? 'Sign in to continue your journey' : 'Start your journey with us'; ?></p>
        </div>

        <form method="POST" action="auth.php">
            <input type="hidden" name="action" value="<?php echo $mode; ?>">

            <div class="form-group">
                <label for="email">Email</label>
                <div class="input-with-icon">
                    <i class="fas fa-envelope input-icon"></i>
                    <input type="email" id="email" name="email" required placeholder="Enter your email">
                </div>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-with-icon">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" id="password" name="password" required placeholder="Enter your password">
                    <i class="fas fa-eye password-toggle" id="togglePassword"></i>
                </div>
            </div>

            <?php if ($mode === 'register'): ?>
                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <div class="input-with-icon">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" id="confirm_password" name="confirm_password" required placeholder="Confirm your password">
                        <i class="fas fa-eye password-toggle" id="toggleConfirmPassword"></i>
                    </div>
                </div>
            <?php endif; ?>

            <button type="submit">
                <?php echo $mode === 'login' ? 'Sign In' : 'Register'; ?>
                <i class="fas fa-arrow-right" style="margin-left: 5px;"></i>
            </button>
        </form>

        <div class="switch-mode">
            <?php if ($mode === 'login'): ?>
                Don't have an account? <a href="auth.php?mode=register">Register</a>
            <?php else: ?>
                Already have an account? <a href="auth.php?mode=login">Sign In</a>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Toggle password visibility
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#password');
        
        if (togglePassword) {
            togglePassword.addEventListener('click', function() {
                const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
                password.setAttribute('type', type);
                this.classList.toggle('fa-eye');
                this.classList.toggle('fa-eye-slash');
            });
        }

        // Toggle confirm password visibility (for register form)
        const toggleConfirmPassword = document.querySelector('#toggleConfirmPassword');
        const confirmPassword = document.querySelector('#confirm_password');
        
        if (toggleConfirmPassword) {
            toggleConfirmPassword.addEventListener('click', function() {
                const type = confirmPassword.getAttribute('type') === 'password' ? 'text' : 'password';
                confirmPassword.setAttribute('type', type);
                this.classList.toggle('fa-eye');
                this.classList.toggle('fa-eye-slash');
            });
        }

        // Show alerts if they exist
        document.addEventListener('DOMContentLoaded', function() {
            const errorAlert = document.querySelector('.error');
            const successAlert = document.querySelector('.success');
            
            if (errorAlert) {
                errorAlert.style.display = 'block';
                setTimeout(() => {
                    errorAlert.style.opacity = '1';
                }, 100);
            }
            
            if (successAlert) {
                successAlert.style.display = 'block';
                setTimeout(() => {
                    successAlert.style.opacity = '1';
                }, 100);
            }
        });
    </script>
</body>

</html>