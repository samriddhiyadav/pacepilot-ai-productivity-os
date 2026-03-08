<?php
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: auth.php?mode=login');
    exit;
}

$conn = getDBConnection();
$user_id = $_SESSION['user_id'];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_habit':
                handleAddHabit($user_id);
                break;
            case 'update_habit':
                handleUpdateHabit($user_id);
                break;
            case 'delete_habit':
                handleDeleteHabit($user_id);
                break;
            case 'complete_habit':
                handleCompleteHabit($user_id);
                break;
            case 'analyze_habits':
                handleHabitAnalysis($user_id);
                break;
            case 'get_time_suggestion':
                handleTimeSuggestion($user_id);
                break;
        }
    }
}

function handleAddHabit($user_id)
{
    global $conn;

    $name = filter_input(INPUT_POST, 'name', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $frequency = filter_input(INPUT_POST, 'frequency', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $preferred_time = filter_input(INPUT_POST, 'preferred_time', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

    if (!$name || !$frequency) {
        $_SESSION['error'] = 'Please fill in all required fields';
        return;
    }

    try {
        $stmt = $conn->prepare("INSERT INTO habits 
            (user_id, name, frequency, preferred_time) 
            VALUES (?, ?, ?, ?)");
        $stmt->execute([$user_id, $name, $frequency, $preferred_time]);

        $_SESSION['success'] = 'Habit added successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to add habit: ' . $e->getMessage();
    }
}

function handleUpdateHabit($user_id)
{
    global $conn;

    $habit_id = filter_input(INPUT_POST, 'habit_id', FILTER_VALIDATE_INT);
    $name = filter_input(INPUT_POST, 'name', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $frequency = filter_input(INPUT_POST, 'frequency', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $preferred_time = filter_input(INPUT_POST, 'preferred_time', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

    if (!$habit_id || !$name || !$frequency) {
        $_SESSION['error'] = 'Please fill in all required fields';
        return;
    }

    // Verify habit belongs to user
    $stmt = $conn->prepare("SELECT id FROM habits WHERE id = ? AND user_id = ?");
    $stmt->execute([$habit_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Habit not found';
        return;
    }

    try {
        $stmt = $conn->prepare("UPDATE habits SET 
            name = ?, frequency = ?, preferred_time = ?
            WHERE id = ?");
        $stmt->execute([$name, $frequency, $preferred_time, $habit_id]);

        $_SESSION['success'] = 'Habit updated successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to update habit: ' . $e->getMessage();
    }
}

function handleDeleteHabit($user_id)
{
    global $conn;

    $habit_id = filter_input(INPUT_POST, 'habit_id', FILTER_VALIDATE_INT);
    if (!$habit_id) {
        $_SESSION['error'] = 'Invalid habit';
        return;
    }

    // Verify habit belongs to user
    $stmt = $conn->prepare("SELECT id FROM habits WHERE id = ? AND user_id = ?");
    $stmt->execute([$habit_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Habit not found';
        return;
    }

    try {
        // First delete completions
        $stmt = $conn->prepare("DELETE FROM habit_completions WHERE habit_id = ?");
        $stmt->execute([$habit_id]);

        // Then delete the habit
        $stmt = $conn->prepare("DELETE FROM habits WHERE id = ?");
        $stmt->execute([$habit_id]);

        $_SESSION['success'] = 'Habit deleted successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to delete habit: ' . $e->getMessage();
    }
}

function handleCompleteHabit($user_id)
{
    global $conn;

    $habit_id = filter_input(INPUT_POST, 'habit_id', FILTER_VALIDATE_INT);
    if (!$habit_id) {
        $_SESSION['error'] = 'Invalid habit';
        return;
    }

    // Verify habit belongs to user
    $stmt = $conn->prepare("SELECT id FROM habits WHERE id = ? AND user_id = ?");
    $stmt->execute([$habit_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Habit not found';
        return;
    }

    try {
        // Record completion
        $stmt = $conn->prepare("INSERT INTO habit_completions (habit_id, completion_date) VALUES (?, NOW())");
        $stmt->execute([$habit_id]);

        // Update streak and last completed date
        $stmt = $conn->prepare("UPDATE habits 
            SET streak = streak + 1, 
                last_completed = CURDATE() 
            WHERE id = ?");
        $stmt->execute([$habit_id]);

        $_SESSION['success'] = 'Habit marked as completed!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to complete habit: ' . $e->getMessage();
    }
}

function handleHabitAnalysis($user_id)
{
    global $conn;

    // First check if user has any habits
    $stmt = $conn->prepare("SELECT COUNT(*) FROM habits WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $habitCount = $stmt->fetchColumn();

    if ($habitCount == 0) {
        $_SESSION['habit_analysis'] = [
            'status' => 'no_habits',
            'error' => 'No habits found for analysis'
        ];
        return;
    }

    $input_data = [
        'action' => 'analyze',
        'user_id' => intval($user_id), // Ensure integer type
        'db_host' => DB_HOST,
        'db_name' => DB_NAME,
        'db_user' => DB_USER,
        'db_pass' => DB_PASS,
        'hf_task_model' => HF_TASK_MODEL
    ];

    $result = callPythonScript('habit_engine.py', $input_data);

    if ($result && isset($result['status'])) {
        $_SESSION['habit_analysis'] = $result;
    } else {
        $_SESSION['habit_analysis'] = [
            'status' => 'error',
            'error' => 'Failed to execute analysis script',
            'debug_info' => $result ?? 'Script returned null or invalid JSON'
        ];
    }
}

function handleTimeSuggestion($user_id)
{
    $habit_name = filter_input(INPUT_POST, 'habit_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

    if (!$habit_name) {
        $_SESSION['error'] = 'Please enter a habit name';
        return;
    }

    $input_data = [
        'action' => 'predict_time',
        'habit_name' => $habit_name,
        'user_id' => intval($user_id), // Ensure integer type
        'db_host' => DB_HOST,
        'db_name' => DB_NAME,
        'db_user' => DB_USER,
        'db_pass' => DB_PASS,
        'hf_task_model' => HF_TASK_MODEL
    ];

    $result = callPythonScript('habit_engine.py', $input_data);

    if ($result && $result['status'] === 'success') {
        $_SESSION['time_suggestion'] = [
            'status' => 'success',
            'habit_name' => $habit_name,  // Store the habit name here
            'recommended_time' => $result['optimal_time'],
            'confidence' => $result['confidence'] ?? 0.7,
            'reasoning' => getTimeSuggestionReasoning($result['optimal_time'], $habit_name)
        ];
    } else {
        $_SESSION['error'] = $result['error'] ?? 'Failed to get time suggestion';
    }
}

// Helper function to generate reasoning text
function getTimeSuggestionReasoning($time, $habit_name)
{
    $reasons = [
        'morning' => "Morning is recommended for {$habit_name} as it helps start your day with focus and sets a positive tone.",
        'afternoon' => "Afternoon is suggested for {$habit_name} when energy levels are typically stable.",
        'evening' => "Evening works best for {$habit_name} as it allows you to unwind and reflect."
    ];
    return $reasons[$time] ?? "Based on your habit patterns and common best practices.";
}

// Get all habits for the user
$stmt = $conn->prepare("SELECT * FROM habits WHERE user_id = ? ORDER BY streak DESC");
$stmt->execute([$user_id]);
$habits = $stmt->fetchAll();

// Get completion data for each habit
foreach ($habits as &$habit) {
    $stmt = $conn->prepare("SELECT COUNT(*) as completions FROM habit_completions WHERE habit_id = ?");
    $stmt->execute([$habit['id']]);
    $habit['completions'] = $stmt->fetchColumn();

    // Calculate completion rate
    $days_since_created = max(1, (strtotime('now') - strtotime($habit['created_at'])) / (60 * 60 * 24));
    $habit['completion_rate'] = round(($habit['completions'] / $days_since_created) * 100);
}
unset($habit);

// Get analysis results if available
$analysis = $_SESSION['habit_analysis'] ?? null;
unset($_SESSION['habit_analysis']);

$time_suggestion = $_SESSION['time_suggestion'] ?? null;
unset($_SESSION['time_suggestion']);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Habit Tracker | PacePilot</title>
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

        .nav a.active {
            background-color: rgba(17, 34, 96, 0.2);
            font-weight: 600;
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

        .settings-tabs a:hover,
        .settings-tabs a.active {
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
            max-height: 70vh;
            overflow-y: auto;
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

        input,
        select,
        textarea {
            width: 100%;
            padding: 0.75rem 1rem 0.75rem 40px;
            border: 1px solid var(--chellstone);
            border-radius: 10px;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            background-color: rgba(245, 240, 233, 0.7);
        }

        textarea {
            min-height: 100px;
            padding: 0.75rem 1rem;
            resize: vertical;
        }

        input:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: var(--quicksand);
            box-shadow: 0 0 0 3px rgba(237, 197, 143, 0.2);
        }

        button,
        .btn {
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

        .btn-secondary {
            background: var(--quicksand);
            color: var(--oxford-blue);
        }

        .btn-secondary:hover {
            background: #e6b97e;
            transform: translateY(-2px);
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

        .habits-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .habit-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
        }

        .habit-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .habit-card h3 {
            color: var(--oxford-blue);
            margin-bottom: 0.5rem;
        }

        .habit-meta {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
            font-size: 0.85rem;
            color: var(--royal-blue);
        }

        .habit-meta span {
            background: rgba(17, 34, 96, 0.1);
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
        }

        .streak-container {
            margin: 1rem 0;
            position: relative;
        }

        .streak-label {
            font-size: 0.9rem;
            color: var(--royal-blue);
            margin-bottom: 0.25rem;
        }

        .streak-bar {
            height: 10px;
            background-color: rgba(17, 34, 96, 0.1);
            border-radius: 5px;
            overflow: hidden;
        }

        .streak-progress {
            height: 100%;
            background: var(--gold-gradient);
            border-radius: 5px;
            transition: width 0.5s ease;
        }

        .streak-count {
            position: absolute;
            right: 0;
            top: 0;
            font-weight: 600;
            color: var(--oxford-blue);
        }

        .habit-actions {
            display: flex;
            gap: 0.5rem;
            margin-top: 1rem;
            flex-wrap: wrap;
        }

        .habit-actions .btn {
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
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

        /* Modal styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }

        .modal-content {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .modal-header h2 {
            color: var(--oxford-blue);
        }

        .close-modal {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--royal-blue);
        }

        /* Analysis results */
        .analysis-results {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
        }

        .analysis-item {
            margin-bottom: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px dashed var(--chellstone);
        }

        .analysis-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .analysis-item h4 {
            color: var(--oxford-blue);
            margin-bottom: 0.5rem;
        }

        .suggestion {
            background: rgba(237, 197, 143, 0.2);
            padding: 0.75rem;
            border-radius: 8px;
            margin-top: 0.5rem;
            font-size: 0.9rem;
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

            .settings-content,
            .settings-sidebar {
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
                <a href="habits.php" class="active"><i class="fas fa-calendar-check"></i> Habits</a>
                <a href="goals.php"><i class="fas fa-bullseye"></i> Goals</a>
                <a href="media.php"><i class="fas fa-book"></i> Media</a>
                <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
                <form method="POST" action="auth.php" style="display: inline;">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-danger" style="padding: 0.5rem 1rem; font-size: 0.9rem;">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </button>
                </form>
            </nav>
        </div>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <div><?php echo htmlspecialchars($_SESSION['error']);
                unset($_SESSION['error']); ?></div>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <div><?php echo htmlspecialchars($_SESSION['success']);
                unset($_SESSION['success']); ?></div>
            </div>
        <?php endif; ?>

        <div class="settings-container">
            <div class="settings-sidebar">
                <h3>Habit Sections</h3>
                <ul class="settings-tabs">
                    <li><a href="#all-habits" class="active"><i class="fas fa-list"></i> All Habits</a></li>
                    <li><a href="#add-habit"><i class="fas fa-plus"></i> Add New Habit</a></li>
                    <li><a href="#habit-analysis"><i class="fas fa-chart-line"></i> AI Analysis</a></li>
                    <li><a href="#time-suggestion"><i class="fas fa-clock"></i> Time Suggestion</a></li>
                </ul>
            </div>

            <div class="settings-content">
                <!-- All Habits Section -->
                <div id="all-habits" class="settings-section active">
                    <h2>Your Habits</h2>
                    <?php if (empty($habits)): ?>
                        <p style="text-align: center; margin: 2rem 0; color: var(--royal-blue);">
                            You haven't created any habits yet. Click "Add New Habit" to get started.
                        </p>
                    <?php else: ?>
                        <div class="habits-grid">
                            <?php foreach ($habits as $habit): ?>
                                <div class="habit-card">
                                    <h3><?php echo htmlspecialchars($habit['name']); ?></h3>
                                    <div class="habit-meta">
                                        <span><?php echo htmlspecialchars(ucfirst($habit['frequency'])); ?></span>
                                        <?php if ($habit['preferred_time']): ?>
                                            <span><?php echo htmlspecialchars($habit['preferred_time']); ?></span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="streak-container">
                                        <div class="streak-label">Streak</div>
                                        <div class="streak-count"><?php echo $habit['streak']; ?> days</div>
                                        <div class="streak-bar">
                                            <div class="streak-progress"
                                                style="width: <?php echo min(100, $habit['streak']); ?>%"></div>
                                        </div>
                                    </div>

                                    <div class="habit-meta">
                                        <span>Completion: <?php echo $habit['completion_rate']; ?>%</span>
                                        <?php if ($habit['last_completed']): ?>
                                            <span>Last: <?php echo date('M j', strtotime($habit['last_completed'])); ?></span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="habit-actions">
                                        <form method="POST" action="habits.php" style="display: inline;">
                                            <input type="hidden" name="action" value="complete_habit">
                                            <input type="hidden" name="habit_id" value="<?php echo $habit['id']; ?>">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-check"></i> Complete
                                            </button>
                                        </form>
                                        <button class="btn btn-secondary edit-habit-btn"
                                            data-habit-id="<?php echo $habit['id']; ?>"
                                            data-habit-name="<?php echo htmlspecialchars($habit['name']); ?>"
                                            data-habit-frequency="<?php echo htmlspecialchars($habit['frequency']); ?>"
                                            data-habit-time="<?php echo htmlspecialchars($habit['preferred_time'] ?? ''); ?>">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <form method="POST" action="habits.php" style="display: inline;"
                                            onsubmit="return confirm('Are you sure you want to delete this habit?');">
                                            <input type="hidden" name="action" value="delete_habit">
                                            <input type="hidden" name="habit_id" value="<?php echo $habit['id']; ?>">
                                            <button type="submit" class="btn btn-danger">
                                                <i class="fas fa-trash-alt"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Add Habit Section -->
                <div id="add-habit" class="settings-section">
                    <h2>Add New Habit</h2>
                    <form method="POST" action="habits.php">
                        <input type="hidden" name="action" value="add_habit">

                        <div class="form-group">
                            <label for="name">Habit Name</label>
                            <div class="input-with-icon">
                                <i class="fas fa-pen input-icon"></i>
                                <input type="text" id="name" name="name" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="frequency">Frequency</label>
                            <div class="input-with-icon">
                                <i class="fas fa-sync-alt input-icon"></i>
                                <select id="frequency" name="frequency" required>
                                    <option value="daily">Daily</option>
                                    <option value="weekly">Weekly</option>
                                    <option value="monthly">Monthly</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="preferred_time">Preferred Time (Optional)</label>
                            <div class="input-with-icon">
                                <i class="fas fa-clock input-icon"></i>
                                <input type="text" id="preferred_time" name="preferred_time"
                                    placeholder="e.g. Morning, Afternoon, Evening">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">Add Habit</button>
                    </form>
                </div>

                <!-- Habit Analysis Section -->
                <div id="habit-analysis" class="settings-section">
                    <h2>AI Habit Analysis</h2>
                    <p style="margin-bottom: 1.5rem;">
                        Get insights about your habits and personalized suggestions for improvement.
                    </p>

                    <form method="POST" action="habits.php">
                        <input type="hidden" name="action" value="analyze_habits">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-chart-line"></i> Analyze My Habits
                        </button>
                    </form>

                    <?php if (isset($analysis)): ?>
                        <?php if ($analysis['status'] === 'success'): ?>
                            <div class="analysis-results" style="margin-top: 2rem;">
                                <h3>Your Habit Analysis</h3>

                                <div class="analysis-item">
                                    <h4>Consistency Score</h4>
                                    <div class="streak-bar">
                                        <div class="streak-progress"
                                            style="width: <?php echo $analysis['consistency_score']; ?>%; background: var(--gold-gradient);">
                                        </div>
                                    </div>
                                    <p><?php echo $analysis['consistency_score']; ?>% consistent with your habits</p>
                                </div>

                                <?php if (isset($analysis['best_time_of_day'])): ?>
                                    <div class="analysis-item">
                                        <h4>Best Time of Day</h4>
                                        <p>You're most productive in the
                                            <strong><?php echo ucfirst($analysis['best_time_of_day']); ?></strong>
                                        </p>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($analysis['suggestions'])): ?>
                                    <div class="analysis-item">
                                        <h4>Suggestions</h4>
                                        <?php foreach ($analysis['suggestions'] as $suggestion): ?>
                                            <div class="suggestion">
                                                <i class="fas fa-lightbulb"></i> <?php echo htmlspecialchars($suggestion); ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($analysis['status'] === 'no_habits'): ?>
                            <div class="alert alert-error" style="margin-top: 1.5rem;">
                                <i class="fas fa-info-circle"></i>
                                <div>You don't have any habits to analyze yet. Please add some habits first.</div>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-error" style="margin-top: 1.5rem;">
                                <i class="fas fa-exclamation-triangle"></i>
                                <div>
                                    <?php
                                    echo "Analysis failed: " . htmlspecialchars($analysis['error'] ?? 'Unknown error');
                                    if (isset($analysis['debug_info'])) {
                                        echo "<br><small>Debug: " . htmlspecialchars($analysis['debug_info']) . "</small>";
                                    }
                                    ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- Time Suggestion Section -->
                <div id="time-suggestion" class="settings-section">
                    <h2>Optimal Time Suggestion</h2>
                    <p style="margin-bottom: 1.5rem;">
                        Get AI-powered suggestions for the best time to schedule a new habit based on your patterns.
                    </p>

                    <form method="POST" action="habits.php">
                        <input type="hidden" name="action" value="get_time_suggestion">

                        <div class="form-group">
                            <label for="habit_name">Habit Name</label>
                            <div class="input-with-icon">
                                <i class="fas fa-pen input-icon"></i>
                                <input type="text" id="habit_name" name="habit_name" required
                                    placeholder="e.g. Meditation, Workout, Reading">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-clock"></i> Get Time Suggestion
                        </button>
                    </form>

                    <?php if ($time_suggestion): ?>
                        <div class="analysis-results" style="margin-top: 2rem;">
                            <h3>Time Suggestion for "<?php echo htmlspecialchars($time_suggestion['habit_name']); ?>"</h3>

                            <div class="analysis-item">
                                <h4>Recommended Time</h4>
                                <p>The optimal time for this habit is
                                    <strong><?php echo htmlspecialchars($time_suggestion['recommended_time']); ?></strong>
                                    (confidence: <?php echo round(($time_suggestion['confidence'] ?? 0) * 100); ?>%)
                                </p>
                            </div>

                            <div class="analysis-item">
                                <h4>Why This Time?</h4>
                                <p><?php echo htmlspecialchars($time_suggestion['reasoning']); ?></p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Habit Modal -->
    <div class="modal" id="editHabitModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Edit Habit</h2>
                <button class="close-modal">&times;</button>
            </div>
            <form method="POST" action="habits.php">
                <input type="hidden" name="action" value="update_habit">
                <input type="hidden" name="habit_id" id="edit_habit_id">

                <div class="form-group">
                    <label for="edit_name">Habit Name</label>
                    <div class="input-with-icon">
                        <i class="fas fa-pen input-icon"></i>
                        <input type="text" id="edit_name" name="name" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit_frequency">Frequency</label>
                    <div class="input-with-icon">
                        <i class="fas fa-sync-alt input-icon"></i>
                        <select id="edit_frequency" name="frequency" required>
                            <option value="daily">Daily</option>
                            <option value="weekly">Weekly</option>
                            <option value="monthly">Monthly</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit_preferred_time">Preferred Time (Optional)</label>
                    <div class="input-with-icon">
                        <i class="fas fa-clock input-icon"></i>
                        <input type="text" id="edit_preferred_time" name="preferred_time">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Update Habit</button>
            </form>
        </div>
    </div>

    <script>
        // Tab switching functionality
        document.querySelectorAll('.settings-tabs a').forEach(tab => {
            tab.addEventListener('click', function (e) {
                e.preventDefault();

                // Hide all sections
                document.querySelectorAll('.settings-section').forEach(section => {
                    section.classList.remove('active');
                });

                // Deactivate all tabs
                document.querySelectorAll('.settings-tabs a').forEach(t => {
                    t.classList.remove('active');
                });

                // Activate current tab
                this.classList.add('active');

                // Show corresponding section
                const target = this.getAttribute('href');
                document.querySelector(target).classList.add('active');
            });
        });

        // Edit habit modal functionality
        const editModal = document.getElementById('editHabitModal');
        const editButtons = document.querySelectorAll('.edit-habit-btn');
        const closeModal = document.querySelector('.close-modal');

        editButtons.forEach(button => {
            button.addEventListener('click', function () {
                document.getElementById('edit_habit_id').value = this.dataset.habitId;
                document.getElementById('edit_name').value = this.dataset.habitName;
                document.getElementById('edit_frequency').value = this.dataset.habitFrequency;
                document.getElementById('edit_preferred_time').value = this.dataset.habitTime || '';

                editModal.style.display = 'flex';
            });
        });

        closeModal.addEventListener('click', function () {
            editModal.style.display = 'none';
        });

        window.addEventListener('click', function (e) {
            if (e.target === editModal) {
                editModal.style.display = 'none';
            }
        });
    </script>
</body>

</html>