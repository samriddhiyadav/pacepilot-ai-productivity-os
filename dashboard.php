<?php
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: auth.php?mode=login');
    exit;
}

$conn = getDBConnection();
$user_id = $_SESSION['user_id'];

// Get user statistics
$stats = getUserStatistics($user_id);

// Get upcoming tasks
$stmt = $conn->prepare("SELECT * FROM tasks WHERE user_id = ? AND completed = 0 AND due_date <= DATE_ADD(CURDATE(), INTERVAL 3 DAY) ORDER BY due_date ASC LIMIT 5");
$stmt->execute([$user_id]);
$upcoming_tasks = $stmt->fetchAll();

// Get habit data
$stmt = $conn->prepare("SELECT * FROM habits WHERE user_id = ? ORDER BY streak DESC LIMIT 5");
$stmt->execute([$user_id]);
$habits = $stmt->fetchAll();

// Get media items for review
$stmt = $conn->prepare("SELECT * FROM media WHERE user_id = ? AND next_review_date <= DATE_ADD(CURDATE(), INTERVAL 3 DAY) ORDER BY next_review_date ASC LIMIT 5");
$stmt->execute([$user_id]);
$media_reviews = $stmt->fetchAll();

// Get goal progress
$stmt = $conn->prepare("
    SELECT g.*, 
    COALESCE(
        ROUND(
            (SELECT COUNT(*) FROM goal_tasks gt WHERE gt.goal_id = g.id AND gt.completed = 1) / 
            NULLIF((SELECT COUNT(*) FROM goal_tasks gt WHERE gt.goal_id = g.id), 0) * 100
        , 0), 
    0) as progress
    FROM goals g 
    WHERE g.user_id = ? AND g.completed = 0 
    ORDER BY g.target_date ASC 
    LIMIT 5
");
$stmt->execute([$user_id]);
$active_goals = $stmt->fetchAll();

// Get completion data for charts
$stmt = $conn->prepare("SELECT 
    DATE_FORMAT(updated_at, '%Y-%m-%d') as day, 
    COUNT(*) as count 
    FROM tasks 
    WHERE user_id = ? 
    AND completed = 1
    AND updated_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY day
    ORDER BY day");
$stmt->execute([$user_id]);
$task_completion_data = $stmt->fetchAll();

// Get habit frequency data
$stmt = $conn->prepare("SELECT frequency, COUNT(*) as count FROM habits WHERE user_id = ? GROUP BY frequency");
$stmt->execute([$user_id]);
$habit_frequency_data = $stmt->fetchAll();

// Get media type distribution
$stmt = $conn->prepare("SELECT type, COUNT(*) as count FROM media WHERE user_id = ? GROUP BY type");
$stmt->execute([$user_id]);
$media_type_data = $stmt->fetchAll();

// Get goal status
$stmt = $conn->prepare("SELECT 
    SUM(completed) as completed,
    COUNT(*) - SUM(completed) as active
    FROM goals 
    WHERE user_id = ?");
$stmt->execute([$user_id]);
$goal_status = $stmt->fetch();

function getUserStatistics($user_id)
{
    $conn = getDBConnection();
    $stats = [];

    // Task statistics
    $stmt = $conn->prepare("SELECT 
        COUNT(*) as total_tasks,
        SUM(completed) as completed_tasks,
        SUM(duration) as total_minutes
        FROM tasks 
        WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $stats['tasks'] = $stmt->fetch();

    // Habit statistics
    $stmt = $conn->prepare("SELECT 
        COUNT(*) as total_habits,
        SUM(streak) as total_streaks,
        MAX(streak) as longest_streak
        FROM habits 
        WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $stats['habits'] = $stmt->fetch();

    // Goal statistics
    $stmt = $conn->prepare("SELECT 
        COUNT(*) as total_goals,
        SUM(completed) as completed_goals
        FROM goals 
        WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $stats['goals'] = $stmt->fetch();

    // Media statistics
    $stmt = $conn->prepare("SELECT 
        COUNT(*) as total_media,
        SUM(review_stage) as total_reviews,
        AVG(retention_score) as avg_retention
        FROM media 
        WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $stats['media'] = $stmt->fetch();

    return $stats;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | PacePilot</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link
        href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600&family=Playfair+Display:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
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
            max-width: 1400px;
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

        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(12, 1fr);
            gap: 1.5rem;
        }

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
            text-align: center;
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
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

        .card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid var(--chellstone);
        }

        .card-header h2 {
            color: var(--oxford-blue);
            font-size: 1.25rem;
        }

        .card-header a {
            color: var(--royal-blue);
            text-decoration: none;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .card-header a:hover {
            text-decoration: underline;
        }

        .item-list {
            list-style: none;
        }

        .item-list li {
            padding: 0.75rem 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .item-list li:last-child {
            border-bottom: none;
        }

        .item-title {
            font-weight: 500;
            color: var(--oxford-blue);
        }

        .item-meta {
            font-size: 0.85rem;
            color: var(--royal-blue);
            display: flex;
            gap: 0.5rem;
        }

        .item-meta span {
            background: rgba(17, 34, 96, 0.1);
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
        }

        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
        }

        .progress-container {
            margin: 1rem 0;
            position: relative;
        }

        .progress-label {
            font-size: 0.9rem;
            color: var(--royal-blue);
            margin-bottom: 0.25rem;
        }

        .progress-bar {
            height: 10px;
            background-color: rgba(17, 34, 96, 0.1);
            border-radius: 5px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: var(--gold-gradient);
            border-radius: 5px;
            transition: width 0.5s ease;
        }

        .progress-value {
            position: relative;
            right: 0;
            top: 0;
            font-weight: 600;
            color: var(--oxford-blue);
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

        .badge {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-primary {
            background: var(--oxford-blue);
            color: white;
        }

        .badge-secondary {
            background: var(--quicksand);
            color: var(--oxford-blue);
        }

        .badge-success {
            background: var(--jungle-green);
            color: white;
        }

        .badge-warning {
            background: #FFC107;
            color: var(--text-dark);
        }

        .badge-danger {
            background: var(--wineberry);
            color: white;
        }

        .priority-high {
            background-color: rgba(157, 28, 61, 0.1);
            color: var(--wineberry);
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.8rem;
        }

        .priority-medium {
            background-color: rgba(237, 197, 143, 0.2);
            color: var(--oxford-blue);
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.8rem;
        }

        .priority-low {
            background-color: rgba(217, 203, 194, 0.3);
            color: var(--royal-blue);
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
            font-size: 0.8rem;
        }

        /* Responsive adjustments */
        @media (max-width: 1200px) {
            .dashboard-grid {
                grid-template-columns: repeat(6, 1fr);
            }
        }

        @media (max-width: 768px) {
            .dashboard-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .header {
                flex-direction: column;
                gap: 1rem;
            }

            .nav {
                flex-wrap: wrap;
                justify-content: center;
            }
        }

        @media (max-width: 480px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }

            .container {
                padding: 1rem;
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
                <a href="dashboard.php" class="active"><i class="fas fa-home"></i> Dashboard</a>
                <a href="tasks.php"><i class="fas fa-tasks"></i> Tasks</a>
                <a href="habits.php"><i class="fas fa-calendar-check"></i> Habits</a>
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

        <div class="dashboard-grid">
            <!-- Stat Cards -->
            <div class="stat-card" style="grid-column: span 3;">
                <h3>Tasks Completed</h3>
                <div class="value"><?php echo $stats['tasks']['completed_tasks'] ?? 0; ?></div>
                <div class="label">out of <?php echo $stats['tasks']['total_tasks'] ?? 0; ?></div>
                <div class="progress-container">
                    <div class="progress-bar">
                        <div class="progress-fill"
                            style="width: <?php echo $stats['tasks']['total_tasks'] ? round(($stats['tasks']['completed_tasks'] / $stats['tasks']['total_tasks']) * 100) : 0; ?>%">
                        </div>
                    </div>
                </div>
            </div>

            <div class="stat-card" style="grid-column: span 3;">
                <h3>Habits Tracked</h3>
                <div class="value"><?php echo $stats['habits']['total_habits'] ?? 0; ?></div>
                <div class="label">Longest streak: <?php echo $stats['habits']['longest_streak'] ?? 0; ?> days</div>
                <div class="progress-container">
                    <div class="progress-bar">
                        <div class="progress-fill"
                            style="width: <?php echo min(100, $stats['habits']['longest_streak'] ?? 0); ?>%"></div>
                    </div>
                </div>
            </div>

            <div class="stat-card" style="grid-column: span 3;">
                <h3>Goals Achieved</h3>
                <div class="value"><?php echo $stats['goals']['completed_goals'] ?? 0; ?></div>
                <div class="label">out of <?php echo $stats['goals']['total_goals'] ?? 0; ?></div>
                <div class="progress-container">
                    <div class="progress-bar">
                        <div class="progress-fill"
                            style="width: <?php echo $stats['goals']['total_goals'] ? round(($stats['goals']['completed_goals'] / $stats['goals']['total_goals']) * 100) : 0; ?>%">
                        </div>
                    </div>
                </div>
            </div>

            <div class="stat-card" style="grid-column: span 3;">
                <h3>Media Reviews</h3>
                <div class="value"><?php echo $stats['media']['total_reviews'] ?? 0; ?></div>
                <div class="label">Avg retention: <?php echo round($stats['media']['avg_retention'] ?? 0, 1); ?>/5</div>
                <div class="progress-container">
                    <div class="progress-bar">
                        <div class="progress-fill"
                            style="width: <?php echo ($stats['media']['avg_retention'] ?? 0) * 20; ?>%"></div>
                    </div>
                </div>
            </div>

            <!-- Task Completion Chart -->
            <div class="card" style="grid-column: span 6;">
                <div class="card-header">
                    <h2><i class="fas fa-tasks"></i> Task Completion Trend</h2>
                </div>
                <div class="chart-container">
                    <canvas id="taskCompletionChart"></canvas>
                </div>
            </div>

            <!-- Habit Frequency Chart -->
            <div class="card" style="grid-column: span 6;">
                <div class="card-header">
                    <h2><i class="fas fa-calendar-check"></i> Habit Frequency Distribution</h2>
                </div>
                <div class="chart-container">
                    <canvas id="habitFrequencyChart"></canvas>
                </div>
            </div>

            <!-- Upcoming Tasks -->
            <div class="card" style="grid-column: span 4;">
                <div class="card-header">
                    <h2><i class="fas fa-clock"></i> Upcoming Tasks</h2>
                    <a href="tasks.php">View All <i class="fas fa-arrow-right"></i></a>
                </div>
                <?php if (empty($upcoming_tasks)): ?>
                    <p style="text-align: center; padding: 1rem; color: var(--royal-blue);">
                        No upcoming tasks in the next 3 days.
                    </p>
                <?php else: ?>
                    <ul class="item-list">
                        <?php foreach ($upcoming_tasks as $task): ?>
                            <li>
                                <div class="item-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                <div class="item-meta">
                                    <span><?php echo date('M j', strtotime($task['due_date'])); ?></span>
                                    <span class="priority-<?php echo $task['priority']; ?>">
                                        <?php echo $task['priority']; ?>
                                    </span>
                                    <span><?php echo $task['duration']; ?> min</span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <!-- Active Habits -->
            <div class="card" style="grid-column: span 4;">
                <div class="card-header">
                    <h2><i class="fas fa-fire"></i> Active Habits</h2>
                    <a href="habits.php">View All <i class="fas fa-arrow-right"></i></a>
                </div>
                <?php if (empty($habits)): ?>
                    <p style="text-align: center; padding: 1rem; color: var(--royal-blue);">
                        You haven't created any habits yet.
                    </p>
                <?php else: ?>
                    <ul class="item-list">
                        <?php foreach ($habits as $habit): ?>
                            <li>
                                <div class="item-title"><?php echo htmlspecialchars($habit['name']); ?></div>
                                <div class="item-meta">
                                    <span><?php echo $habit['streak']; ?> days</span>
                                    <span><?php echo htmlspecialchars($habit['frequency']); ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <!-- Media Reviews -->
            <div class="card" style="grid-column: span 4;">
                <div class="card-header">
                    <h2><i class="fas fa-book"></i> Upcoming Reviews</h2>
                    <a href="media.php">View All <i class="fas fa-arrow-right"></i></a>
                </div>
                <?php if (empty($media_reviews)): ?>
                    <p style="text-align: center; padding: 1rem; color: var(--royal-blue);">
                        No media reviews in the next 3 days.
                    </p>
                <?php else: ?>
                    <ul class="item-list">
                        <?php foreach ($media_reviews as $media): ?>
                            <li>
                                <div class="item-title"><?php echo htmlspecialchars($media['title']); ?></div>
                                <div class="item-meta">
                                    <span><?php echo date('M j', strtotime($media['next_review_date'])); ?></span>
                                    <span>Stage <?php echo $media['review_stage']; ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <!-- Important Tasks -->
            <div class="card" style="grid-column: span 6;">
                <div class="card-header">
                    <h2><i class="fas fa-exclamation-circle"></i> Important Tasks</h2>
                    <a href="tasks.php">View All <i class="fas fa-arrow-right"></i></a>
                </div>
                <?php
                // Get important tasks (high priority and due soon)
                $stmt = $conn->prepare("SELECT * FROM tasks 
        WHERE user_id = ? 
        AND completed = 0 
        AND priority = 'high' 
        AND (due_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) OR due_date IS NULL)
        ORDER BY due_date ASC 
        LIMIT 5");
                $stmt->execute([$user_id]);
                $important_tasks = $stmt->fetchAll();

                if (empty($important_tasks)): ?>
                    <p style="text-align: center; padding: 1rem; color: var(--royal-blue);">
                        No important tasks right now. Good job!
                    </p>
                <?php else: ?>
                    <ul class="item-list">
                        <?php foreach ($important_tasks as $task): ?>
                            <li>
                                <div class="item-title"><?php echo htmlspecialchars($task['title']); ?></div>
                                <div class="item-meta">
                                    <?php if ($task['due_date']): ?>
                                        <span><?php echo date('M j', strtotime($task['due_date'])); ?></span>
                                    <?php endif; ?>
                                    <span class="priority-high">high priority</span>
                                    <span><?php echo $task['duration']; ?> min</span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <!-- Goal Progress -->
            <div class="card" style="grid-column: span 6;">
                <div class="card-header">
                    <h2><i class="fas fa-bullseye"></i> Active Goals</h2>
                    <a href="goals.php">View All <i class="fas fa-arrow-right"></i></a>
                </div>
                <?php if (empty($active_goals)): ?>
                    <p style="text-align: center; padding: 1rem; color: var(--royal-blue);">
                        You don't have any active goals.
                    </p>
                <?php else: ?>
                    <ul class="item-list">
                        <?php foreach ($active_goals as $goal): ?>
                            <li>
                                <div>
                                    <div class="item-title"><?php echo htmlspecialchars($goal['title']); ?></div>
                                    <div class="progress-container">
                                        <div class="progress-bar">
                                            <div class="progress-fill"
                                                style="width: <?php echo min(100, $goal['progress']); ?>%"></div>
                                        </div>
                                        <div class="progress-value"><?php echo $goal['progress']; ?>%</div>
                                    </div>
                                </div>
                                <div class="item-meta">
                                    <span><?php echo date('M j', strtotime($goal['target_date'])); ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <!-- Media Type Distribution -->
            <div class="card" style="grid-column: span 6;">
                <div class="card-header">
                    <h2><i class="fas fa-chart-pie"></i> Media Type Distribution</h2>
                </div>
                <div class="chart-container">
                    <canvas id="mediaTypeChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Task Completion Chart
        const taskCompletionCtx = document.getElementById('taskCompletionChart').getContext('2d');
        const taskCompletionChart = new Chart(taskCompletionCtx, {
            type: 'line',
            data: {
                labels: <?php
                $dates = array_column($task_completion_data, 'day');
                $formatted_dates = array_map(function ($date) {
                    return date('M j', strtotime($date));
                }, $dates);
                echo json_encode($formatted_dates);
                ?>,
                datasets: [{
                    label: 'Tasks Completed',
                    data: <?php echo json_encode(array_column($task_completion_data, 'count')); ?>,
                    backgroundColor: 'rgba(17, 34, 96, 0.1)',
                    borderColor: 'rgba(17, 34, 96, 1)',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });

        // Habit Frequency Chart
        const habitFrequencyCtx = document.getElementById('habitFrequencyChart').getContext('2d');
        const habitFrequencyChart = new Chart(habitFrequencyCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($habit_frequency_data, 'frequency')); ?>,
                datasets: [{
                    label: 'Habits',
                    data: <?php echo json_encode(array_column($habit_frequency_data, 'count')); ?>,
                    backgroundColor: [
                        'rgba(237, 197, 143, 0.7)',
                        'rgba(17, 34, 96, 0.7)',
                        'rgba(210, 180, 140, 0.7)'
                    ],
                    borderColor: [
                        'rgba(237, 197, 143, 1)',
                        'rgba(17, 34, 96, 1)',
                        'rgba(210, 180, 140, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });

        // Media Type Chart
        const mediaTypeCtx = document.getElementById('mediaTypeChart').getContext('2d');
        const mediaTypeChart = new Chart(mediaTypeCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_column($media_type_data, 'type')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($media_type_data, 'count')); ?>,
                    backgroundColor: [
                        'rgba(17, 34, 96, 0.7)',
                        'rgba(237, 197, 143, 0.7)',
                        'rgba(42, 157, 143, 0.7)',
                        'rgba(157, 28, 61, 0.7)',
                        'rgba(210, 180, 140, 0.7)'
                    ],
                    borderColor: [
                        'rgba(17, 34, 96, 1)',
                        'rgba(237, 197, 143, 1)',
                        'rgba(42, 157, 143, 1)',
                        'rgba(157, 28, 61, 1)',
                        'rgba(210, 180, 140, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right'
                    }
                }
            }
        });
    </script>
</body>

</html>