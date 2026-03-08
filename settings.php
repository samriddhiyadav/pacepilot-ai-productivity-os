<?php
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: auth.php?mode=login');
    exit;
}

// Get current user data
$conn = getDBConnection();
$user_id = $_SESSION['user_id'];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_profile':
                handleProfileUpdate($user_id);
                break;
            case 'change_password':
                handlePasswordChange($user_id);
                break;
            case 'delete_account':
                handleAccountDeletion($user_id);
                break;
        }
    }
}

// Get user data for display
$stmt = $conn->prepare("SELECT email, created_at FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Get user statistics
$stats = getUserStatistics($user_id);

function handleProfileUpdate($user_id) {
    $conn = getDBConnection();
    
    // Validate new email
    $new_email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    if (!$new_email || !filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error'] = 'Please enter a valid email address.';
        header('Location: settings.php');
        exit;
    }
    
    // Check if email is already in use by another user
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $stmt->execute([$new_email, $user_id]);
    
    if ($stmt->fetch()) {
        $_SESSION['error'] = 'Email already in use by another account.';
        header('Location: settings.php');
        exit;
    }
    
    // Update email
    try {
        $stmt = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
        $stmt->execute([$new_email, $user_id]);
        
        $_SESSION['success'] = 'Profile updated successfully!';
        header('Location: settings.php');
        exit;
    } catch (PDOException $e) {
        error_log("Profile update error: " . $e->getMessage());
        $_SESSION['error'] = 'Failed to update profile. Please try again.';
        header('Location: settings.php');
        exit;
    }
}

function handlePasswordChange($user_id) {
    $conn = getDBConnection();
    
    // Get current password hash
    $stmt = $conn->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if (!$user) {
        $_SESSION['error'] = 'User not found.';
        header('Location: settings.php');
        exit;
    }
    
    // Validate current password
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (!password_verify($current_password . PEPPER, $user['password_hash'])) {
        $_SESSION['error'] = 'Current password is incorrect.';
        header('Location: settings.php');
        exit;
    }
    
    if (strlen($new_password) < 8) {
        $_SESSION['error'] = 'New password must be at least 8 characters long.';
        header('Location: settings.php');
        exit;
    }
    
    if ($new_password !== $confirm_password) {
        $_SESSION['error'] = 'New passwords do not match.';
        header('Location: settings.php');
        exit;
    }
    
    // Update password
    $new_password_hash = password_hash($new_password . PEPPER, PASSWORD_DEFAULT);
    
    try {
        $stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmt->execute([$new_password_hash, $user_id]);
        
        $_SESSION['success'] = 'Password changed successfully!';
        header('Location: settings.php');
        exit;
    } catch (PDOException $e) {
        error_log("Password change error: " . $e->getMessage());
        $_SESSION['error'] = 'Failed to change password. Please try again.';
        header('Location: settings.php');
        exit;
    }
}

function handleAccountDeletion($user_id) {
    $conn = getDBConnection();
    
    // Verify password
    $stmt = $conn->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    $password = $_POST['delete_password'];
    
    if (!password_verify($password . PEPPER, $user['password_hash'])) {
        $_SESSION['error'] = 'Password is incorrect. Account not deleted.';
        header('Location: settings.php');
        exit;
    }
    
    // Delete user (cascade delete will handle related records)
    try {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        
        // Logout user
        handleLogout();
        exit;
    } catch (PDOException $e) {
        error_log("Account deletion error: " . $e->getMessage());
        $_SESSION['error'] = 'Failed to delete account. Please try again.';
        header('Location: settings.php');
        exit;
    }
}

function getUserStatistics($user_id) {
    $conn = getDBConnection();
    $stats = [];
    
    // Get task statistics
    $stmt = $conn->prepare("SELECT 
        COUNT(*) as total_tasks,
        SUM(completed) as completed_tasks,
        SUM(duration) as total_minutes
        FROM tasks 
        WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $stats['tasks'] = $stmt->fetch();
    
    // Get habit statistics
    $stmt = $conn->prepare("SELECT 
        COUNT(*) as total_habits,
        SUM(streak) as total_streaks,
        MAX(streak) as longest_streak
        FROM habits 
        WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $stats['habits'] = $stmt->fetch();
    
    // Get goal statistics
    $stmt = $conn->prepare("SELECT 
        COUNT(*) as total_goals,
        SUM(completed) as completed_goals
        FROM goals 
        WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $stats['goals'] = $stmt->fetch();
    
    return $stats;
}

function handleLogout() {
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
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Settings | PacePilot</title>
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
            min-height: 100vh;
            background-size: cover;
            background-position: center;
            position: relative;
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

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem;
        }

        .header {
            display: flex;
            justify-content: space-between;
            background-color: var(--text-light);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            border-radius: 50px;
            padding: 1rem 2rem;
            align-items: center;
            margin-bottom: 2rem;
        }

        .logo {
            width: 60px;
            height: 60px;
            background: var(--royal-blue);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--tan);
            font-size: 1.5rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        }

        .nav {
            display: flex;
            gap: 1rem;
        }

        .nav a {
            color: var(--oxford-blue);
            text-decoration: none;
            font-weight: 500;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            transition: all 0.3s ease;
        }

        .nav a:hover {
            background-color: rgba(17, 34, 96, 0.1);
        }

        .settings-container {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 2rem;
        }

        .settings-sidebar {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 20px;
            padding: 1.5rem;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            height: fit-content;
        }

        .settings-sidebar h3 {
            margin-bottom: 1.5rem;
            color: var(--oxford-blue);
            border-bottom: 1px solid var(--chellstone);
            padding-bottom: 0.5rem;
        }

        .settings-tabs {
            list-style: none;
        }

        .settings-tabs li {
            margin-bottom: 0.5rem;
        }

        .settings-tabs a {
            display: block;
            padding: 0.75rem 1rem;
            color: var(--royal-blue);
            text-decoration: none;
            border-radius: 10px;
            transition: all 0.3s ease;
        }

        .settings-tabs a:hover, .settings-tabs a.active {
            background-color: rgba(17, 34, 96, 0.1);
            color: var(--oxford-blue);
        }

        .settings-tabs a.active {
            font-weight: 600;
            background-color: rgba(17, 34, 96, 0.2);
        }

        .settings-tabs i {
            margin-right: 0.5rem;
            width: 20px;
            text-align: center;
        }

        .settings-content {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .settings-section {
            display: none;
        }

        .settings-section.active {
            display: block;
        }

        .settings-section h2 {
            color: var(--oxford-blue);
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid var(--chellstone);
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: var(--oxford-blue);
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

        input, select {
            width: 100%;
            padding: 0.75rem 1rem 0.75rem 40px;
            border: 1px solid var(--chellstone);
            border-radius: 10px;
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

        input:focus, select:focus {
            outline: none;
            border-color: var(--quicksand);
            box-shadow: 0 0 0 3px rgba(237, 197, 143, 0.2);
        }

        button, .btn {
            padding: 0.75rem 1.5rem;
            border-radius: 30px;
            font-weight: 600;
            transition: all 0.3s ease;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.9rem;
            border: none;
            cursor: pointer;
            display: inline-block;
            text-align: center;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--oxford-blue);
            color: var(--swan-wing);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 7px 14px rgba(0, 0, 0, 0.15);
            background: var(--royal-blue);
        }

        .btn-danger {
            background: var(--wineberry);
            color: white;
        }

        .btn-danger:hover {
            background: #8a1735;
            transform: translateY(-2px);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
            text-align: center;
        }

        .stat-card h3 {
            font-size: 1rem;
            color: var(--royal-blue);
            margin-bottom: 0.5rem;
        }

        .stat-card .value {
            font-size: 2rem;
            font-weight: 600;
            color: var(--oxford-blue);
            margin-bottom: 0.25rem;
        }

        .stat-card .label {
            font-size: 0.8rem;
            color: var(--royal-blue);
            opacity: 0.8;
        }

        .error {
            color: var(--wineberry);
            font-size: 0.85rem;
            margin-top: 0.5rem;
            display: block;
            animation: fadeIn 0.3s ease;
        }

        .success {
            color: var(--jungle-green);
            font-size: 0.85rem;
            margin-top: 0.5rem;
            display: block;
            animation: fadeIn 0.3s ease;
        }

        .alert {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
        }

        .alert-error {
            background-color: rgba(157, 28, 61, 0.1);
            color: var(--wineberry);
            border-left: 4px solid var(--wineberry);
        }

        .alert-success {
            background-color: rgba(42, 157, 143, 0.1);
            color: var(--jungle-green);
            border-left: 4px solid var(--jungle-green);
        }

        .alert i {
            margin-right: 0.75rem;
            font-size: 1.2rem;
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

        /* Responsive Adjustments */
        @media (max-width: 768px) {
            .settings-container {
                grid-template-columns: 1fr;
            }

            .stats-grid {
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            }
        }

        @media (max-width: 480px) {
            .header {
                flex-direction: column;
                gap: 1rem;
            }

            .nav {
                flex-wrap: wrap;
                justify-content: center;
            }

            .container {
                padding: 1rem;
            }

            .settings-content, .settings-sidebar {
                padding: 1.5rem;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <div class="logo">
                <i class="fas fa-compass"></i>
            </div>
            <nav class="nav">
                <a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                <a href="tasks.php"><i class="fas fa-tasks"></i> Tasks</a>
                <a href="habits.php"><i class="fas fa-calendar-check"></i> Habits</a>
                <a href="goals.php"><i class="fas fa-bullseye"></i> Goals</a>
                <a href="media.php"><i class="fas fa-book"></i> Media</a>
                <a href="settings.php" class="active"><i class="fas fa-cog"></i> Settings</a>
                <form method="POST" action="auth.php" style="display: inline;">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-danger" style="padding: 0.5rem 1rem; font-size: 0.9rem;">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </button>
                </form>
            </nav>
        </div>

        <div class="settings-container">
            <div class="settings-sidebar">
                <h3>Account Settings</h3>
                <ul class="settings-tabs">
                    <li><a href="#profile" class="active"><i class="fas fa-user"></i> Profile</a></li>
                    <li><a href="#password"><i class="fas fa-lock"></i> Password</a></li>
                    <li><a href="#stats"><i class="fas fa-chart-bar"></i> Statistics</a></li>
                    <li><a href="#danger"><i class="fas fa-exclamation-triangle"></i> Danger Zone</a></li>
                </ul>
            </div>

            <div class="settings-content">
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i>
                        <div><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i>
                        <div><?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
                    </div>
                <?php endif; ?>

                <!-- Profile Section -->
                <div id="profile" class="settings-section active">
                    <h2>Profile Information</h2>
                    <form method="POST" action="settings.php">
                        <input type="hidden" name="action" value="update_profile">
                        
                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <div class="input-with-icon">
                                <i class="fas fa-envelope input-icon"></i>
                                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Account Created</label>
                            <div style="padding: 0.75rem 1rem; color: var(--royal-blue);">
                                <?php echo date('F j, Y', strtotime($user['created_at'])); ?>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">Update Profile</button>
                    </form>
                </div>

                <!-- Password Section -->
                <div id="password" class="settings-section">
                    <h2>Change Password</h2>
                    <form method="POST" action="settings.php">
                        <input type="hidden" name="action" value="change_password">
                        
                        <div class="form-group">
                            <label for="current_password">Current Password</label>
                            <div class="input-with-icon">
                                <i class="fas fa-lock input-icon"></i>
                                <input type="password" id="current_password" name="current_password" required>
                                <i class="fas fa-eye password-toggle" onclick="togglePassword('current_password', this)"></i>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="new_password">New Password</label>
                            <div class="input-with-icon">
                                <i class="fas fa-lock input-icon"></i>
                                <input type="password" id="new_password" name="new_password" required>
                                <i class="fas fa-eye password-toggle" onclick="togglePassword('new_password', this)"></i>
                            </div>
                            <small class="error">Must be at least 8 characters long</small>
                        </div>

                        <div class="form-group">
                            <label for="confirm_password">Confirm New Password</label>
                            <div class="input-with-icon">
                                <i class="fas fa-lock input-icon"></i>
                                <input type="password" id="confirm_password" name="confirm_password" required>
                                <i class="fas fa-eye password-toggle" onclick="togglePassword('confirm_password', this)"></i>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">Change Password</button>
                    </form>
                </div>

                <!-- Statistics Section -->
                <div id="stats" class="settings-section">
                    <h2>Your Productivity Statistics</h2>
                    
                    <div class="stats-grid">
                        <div class="stat-card">
                            <h3>Total Tasks</h3>
                            <div class="value"><?php echo $stats['tasks']['total_tasks'] ?? 0; ?></div>
                            <div class="label">created</div>
                        </div>
                        
                        <div class="stat-card">
                            <h3>Completed Tasks</h3>
                            <div class="value"><?php echo $stats['tasks']['completed_tasks'] ?? 0; ?></div>
                            <div class="label"><?php echo $stats['tasks']['total_tasks'] ? round(($stats['tasks']['completed_tasks'] / $stats['tasks']['total_tasks']) * 100) : 0; ?>% completion</div>
                        </div>
                        
                        <div class="stat-card">
                            <h3>Time Invested</h3>
                            <div class="value"><?php echo $stats['tasks']['total_minutes'] ?? 0; ?></div>
                            <div class="label">minutes</div>
                        </div>
                        
                        <div class="stat-card">
                            <h3>Habits Tracked</h3>
                            <div class="value"><?php echo $stats['habits']['total_habits'] ?? 0; ?></div>
                            <div class="label">active</div>
                        </div>
                        
                        <div class="stat-card">
                            <h3>Longest Streak</h3>
                            <div class="value"><?php echo $stats['habits']['longest_streak'] ?? 0; ?></div>
                            <div class="label">days</div>
                        </div>
                        
                        <div class="stat-card">
                            <h3>Goals Set</h3>
                            <div class="value"><?php echo $stats['goals']['total_goals'] ?? 0; ?></div>
                            <div class="label"><?php echo $stats['goals']['total_goals'] ? round(($stats['goals']['completed_goals'] / $stats['goals']['total_goals']) * 100) : 0; ?>% achieved</div>
                        </div>
                    </div>
                </div>

                <!-- Danger Zone Section -->
                <div id="danger" class="settings-section">
                    <h2>Danger Zone</h2>
                    <p style="margin-bottom: 1.5rem; color: var(--wineberry);">
                        <i class="fas fa-exclamation-triangle"></i> These actions are irreversible. Proceed with caution.
                    </p>
                    
                    <div style="background: rgba(157, 28, 61, 0.05); border-radius: 10px; padding: 1.5rem; border: 1px dashed rgba(157, 28, 61, 0.3);">
                        <h3 style="color: var(--wineberry); margin-bottom: 1rem;">Delete Account</h3>
                        <p style="margin-bottom: 1.5rem;">This will permanently delete your account and all associated data including tasks, habits, and goals.</p>
                        
                        <form method="POST" action="settings.php" onsubmit="return confirm('Are you sure you want to permanently delete your account? This cannot be undone.');">
                            <input type="hidden" name="action" value="delete_account">
                            
                            <div class="form-group">
                                <label for="delete_password">Enter your password to confirm</label>
                                <div class="input-with-icon">
                                    <i class="fas fa-lock input-icon"></i>
                                    <input type="password" id="delete_password" name="delete_password" required>
                                    <i class="fas fa-eye password-toggle" onclick="togglePassword('delete_password', this)"></i>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-danger">
                                <i class="fas fa-trash-alt"></i> Permanently Delete Account
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Tab switching
        document.querySelectorAll('.settings-tabs a').forEach(tab => {
            tab.addEventListener('click', function(e) {
                e.preventDefault();
                
                // Update active tab
                document.querySelectorAll('.settings-tabs a').forEach(t => t.classList.remove('active'));
                this.classList.add('active');
                
                // Show corresponding section
                const target = this.getAttribute('href').substring(1);
                document.querySelectorAll('.settings-section').forEach(section => {
                    section.classList.remove('active');
                });
                document.getElementById(target).classList.add('active');
            });
        });

        // Toggle password visibility
        function togglePassword(inputId, icon) {
            const input = document.getElementById(inputId);
            const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
            input.setAttribute('type', type);
            icon.classList.toggle('fa-eye');
            icon.classList.toggle('fa-eye-slash');
        }

        // Password strength check
        const newPassword = document.getElementById('new_password');
        if (newPassword) {
            newPassword.addEventListener('input', function() {
                const errorElement = this.parentElement.nextElementSibling;
                if (this.value.length > 0 && this.value.length < 8) {
                    errorElement.style.display = 'block';
                } else {
                    errorElement.style.display = 'none';
                }
            });
        }
    </script>
</body>

</html>