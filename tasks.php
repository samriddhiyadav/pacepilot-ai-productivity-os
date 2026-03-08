<?php
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: auth.php?mode=login');
    exit;
}

$user_id = $_SESSION['user_id'];
$conn = getDBConnection();

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_task':
                handleAddTask($user_id);
                break;
            case 'update_task':
                handleUpdateTask($user_id);
                break;
            case 'delete_task':
                handleDeleteTask($user_id);
                break;
            case 'complete_task':
                handleCompleteTask($user_id);
                break;
            case 'parse_natural_task':
                handleParseNaturalTask();
                exit;
            case 'add_ai_task':
                handleAddAITask($user_id);
                break;
        }
    }
}

function handleAddTask($user_id)
{
    global $conn;

    // Validate input
    $title = trim($_POST['title']);
    $description = trim($_POST['description'] ?? '');
    $priority = $_POST['priority'] ?? 'medium';
    $due_date = $_POST['due_date'] ?? null;
    $duration = intval($_POST['duration'] ?? 30);

    if (empty($title)) {
        $_SESSION['error'] = 'Task title cannot be empty';
        return;
    }

    try {
        $stmt = $conn->prepare("INSERT INTO tasks 
            (user_id, title, description, priority, due_date, duration, completed) 
            VALUES (?, ?, ?, ?, ?, ?, 0)");
        $stmt->execute([
            $user_id,
            $title,
            $description,
            $priority,
            $due_date ? date('Y-m-d', strtotime($due_date)) : null,
            $duration
        ]);

        $_SESSION['success'] = 'Task added successfully!';
        header('Location: tasks.php');
        exit;
    } catch (PDOException $e) {
        error_log("Task add error: " . $e->getMessage());
        $_SESSION['error'] = 'Failed to add task. Please try again.';
    }
}

function handleAddAITask($user_id)
{
    global $conn;

    $title = trim($_POST['ai_title']);
    $priority = $_POST['ai_priority'] ?? 'medium';
    $duration = intval($_POST['ai_duration'] ?? 30);
    $time_suggestion = $_POST['ai_time_suggestion'] ?? null;
    $description = "AI-suggested time: " . $time_suggestion;

    if (empty($title)) {
        $_SESSION['error'] = 'Task title cannot be empty';
        header('Location: tasks.php');
        exit;
    }

    try {
        $stmt = $conn->prepare("INSERT INTO tasks 
            (user_id, title, description, priority, duration, completed) 
            VALUES (?, ?, ?, ?, ?, 0)");
        $stmt->execute([
            $user_id,
            $title,
            $description,
            $priority,
            $duration
        ]);

        $_SESSION['success'] = 'AI-generated task added successfully!';
        header('Location: tasks.php');
        exit;
    } catch (PDOException $e) {
        error_log("AI Task add error: " . $e->getMessage());
        $_SESSION['error'] = 'Failed to add AI task. Please try again.';
        header('Location: tasks.php');
        exit;
    }
}

function handleUpdateTask($user_id)
{
    global $conn;

    $task_id = intval($_POST['task_id']);
    $title = trim($_POST['title']);
    $description = trim($_POST['description'] ?? '');
    $priority = $_POST['priority'] ?? 'medium';
    $due_date = $_POST['due_date'] ?? null;
    $duration = intval($_POST['duration'] ?? 30);

    if (empty($title)) {
        $_SESSION['error'] = 'Task title cannot be empty';
        return;
    }

    try {
        $stmt = $conn->prepare("UPDATE tasks SET 
            title = ?, 
            description = ?, 
            priority = ?, 
            due_date = ?, 
            duration = ?
            WHERE id = ? AND user_id = ?");
        $stmt->execute([
            $title,
            $description,
            $priority,
            $due_date ? date('Y-m-d', strtotime($due_date)) : null,
            $duration,
            $task_id,
            $user_id
        ]);

        $_SESSION['success'] = 'Task updated successfully!';
        header('Location: tasks.php');
        exit;
    } catch (PDOException $e) {
        error_log("Task update error: " . $e->getMessage());
        $_SESSION['error'] = 'Failed to update task. Please try again.';
    }
}

function handleDeleteTask($user_id)
{
    global $conn;

    $task_id = intval($_POST['task_id']);

    try {
        $stmt = $conn->prepare("DELETE FROM tasks WHERE id = ? AND user_id = ?");
        $stmt->execute([$task_id, $user_id]);

        $_SESSION['success'] = 'Task deleted successfully!';
        header('Location: tasks.php');
        exit;
    } catch (PDOException $e) {
        error_log("Task delete error: " . $e->getMessage());
        $_SESSION['error'] = 'Failed to delete task. Please try again.';
    }
}

function handleCompleteTask($user_id)
{
    global $conn;

    $task_id = intval($_POST['task_id']);
    $completed = $_POST['completed'] === '1' ? 1 : 0;

    try {
        $stmt = $conn->prepare("UPDATE tasks SET 
            completed = ?,
            updated_at = ?
            WHERE id = ? AND user_id = ?");
        $stmt->execute([
            $completed,
            $completed ? date('Y-m-d H:i:s') : null,
            $task_id,
            $user_id
        ]);

        $_SESSION['success'] = 'Task status updated!';
        header('Location: tasks.php');
        exit;
    } catch (PDOException $e) {
        error_log("Task complete error: " . $e->getMessage());
        $_SESSION['error'] = 'Failed to update task status. Please try again.';
    }
}

function handleParseNaturalTask()
{
    $task_text = trim($_POST['task_text']);

    if (empty($task_text)) {
        echo json_encode(['status' => 'error', 'error' => 'Task text cannot be empty']);
        return;
    }

    // Call the AI task parser
    $result = callPythonScript('task_parser.py', [
        'action' => 'parse_task',
        'task_text' => $task_text,
        'hf_task_model' => HF_TASK_MODEL,
        'hf_sentiment_model' => HF_SENTIMENT_MODEL
    ]);

    header('Content-Type: application/json');
    echo json_encode($result);
}

function getUserTasks($user_id) {
    global $conn;
    
    try {
        $stmt = $conn->prepare("SELECT id, title, description, priority, due_date, duration, completed, updated_at
                              FROM tasks 
                              WHERE user_id = ?
                              ORDER BY 
                                  CASE priority 
                                      WHEN 'high' THEN 1 
                                      WHEN 'medium' THEN 2 
                                      WHEN 'low' THEN 3 
                                  END,
                                  due_date ASC");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Get tasks error for user $user_id: " . $e->getMessage());
        return [];
    }
}

// Get user's tasks
$tasks = getUserTasks($user_id);
function getSuggestedSchedule($user_id)
{
    // Call the AI scheduler
    $result = callPythonScript('scheduler.py', [
        'action' => 'generate_schedule',
        'user_id' => $user_id,
        'db_host' => DB_HOST,
        'db_name' => DB_NAME,
        'db_user' => DB_USER,
        'db_pass' => DB_PASS,
        'db_charset' => DB_CHARSET,
        'hf_task_model' => HF_TASK_MODEL
    ]);

    return $result['status'] === 'success' ? $result['schedule'] : [];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tasks | PacePilot</title>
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

        .task-grid {
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 2rem;
            align-items: start;
        }

        .task-list {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            min-height: 70vh;
            overflow-y: auto;
        }

        .task-sidebar {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 1.5rem;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            height: fit-content;
            position: sticky;
            top: 1rem;
            max-height: 70vh;
            overflow-y: auto;
        }

        .task-card {
            background: white;
            border-radius: 12px;
            padding: 1.25rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            position: relative;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            border-left: 4px solid var(--royal-blue);
        }

        .task-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .task-card.completed {
            opacity: 0.8;
            background-color: rgba(42, 157, 144, 0.32);
            border-left-color: var(--jungle-green);
        }

        .task-card.high-priority {
            border-left-color: var(--wineberry);
        }

        .task-card.medium-priority {
            border-left-color: var(--quicksand);
        }

        .task-card.low-priority {
            border-left-color: var(--chellstone);
        }

        .task-title {
            font-weight: 600;
            margin-bottom: 0.5rem;
            font-size: 1.1rem;
            color: var(--oxford-blue);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .task-priority {
            margin-right: 5rem;
            font-size: 0.7rem;
            padding: 0.25rem 0.75rem;
            border-radius: 10px;
        }

        .task-description {
            color: var(--royal-blue);
            margin-bottom: 0.75rem;
            font-size: 0.9rem;
            line-height: 1.5;
        }

        .task-meta {
            display: flex;
            gap: 1rem;
            font-size: 0.8rem;
            color: var(--royal-blue);
            margin-top: 0.75rem;
            flex-wrap: wrap;
        }

        .task-meta span {
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }

        .task-actions {
            position: absolute;
            top: 1rem;
            right: 1rem;
            display: flex;
            gap: 0.5rem;
            background: rgba(255, 255, 255, 0.9);
            padding: 0.25rem;
            border-radius: 20px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .priority-high {
            background-color: rgba(157, 28, 61, 0.1);
            color: var(--wineberry);
        }

        .priority-medium {
            background-color: rgba(237, 197, 143, 0.2);
            color: var(--oxford-blue);
        }

        .priority-low {
            background-color: rgba(217, 203, 194, 0.3);
            color: var(--royal-blue);
        }

        .task-btn {
            background: none;
            border: none;
            cursor: pointer;
            color: var(--royal-blue);
            opacity: 0.7;
            transition: opacity 0.3s;
            font-size: 0.9rem;
        }

        .task-btn:hover {
            opacity: 1;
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

        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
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

        .form-control {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid var(--chellstone);
            border-radius: 10px;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            background-color: rgba(245, 240, 233, 0.7);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--quicksand);
            box-shadow: 0 0 0 3px rgba(237, 197, 143, 0.2);
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
            overflow-y: auto;
            padding: 2rem;
        }

        .modal-content {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            width: 100%;
            max-width: 500px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.2);
            margin: auto;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-close {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--royal-blue);
        }

        .modal-title {
            margin-bottom: 1.5rem;
            color: var(--oxford-blue);
        }

        .tab-container {
            margin-bottom: 0;
        }

        .tab-buttons {
            display: flex;
            margin-bottom: 0;
            border-bottom: 1px solid var(--chellstone);
        }

        .tab-button {
            padding: 0.75rem 1.5rem;
            background: transparent;
            border: none;
            cursor: pointer;
            font-weight: 500;
            color: var(--royal-blue);
            position: relative;
            margin-right: 0.5rem;
            border-radius: 8px 8px 0 0;
            transition: all 0.3s ease;
        }

        .tab-button:hover {
            background: rgba(17, 34, 96, 0.1);
        }

        .tab-button.active {
            background: white;
            color: var(--oxford-blue);
            font-weight: 600;
        }

        .tab-button.active::after {
            content: '';
            position: absolute;
            bottom: -1px;
            left: 0;
            right: 0;
            height: 2px;
            background: var(--oxford-blue);
        }

        .tab-content {
            padding: 1.5rem;
            background: white;
            border-radius: 0 0 8px 8px;
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .ai-suggestions {
            margin-top: 1.5rem;
            padding: 1.25rem;
            background-color: rgba(255, 255, 255, 0.9);
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(17, 34, 96, 0.1);
        }

        .ai-suggestions h4 {
            margin-bottom: 1rem;
            color: var(--oxford-blue);
            font-size: 1.1rem;
        }

        .ai-suggestion {
            margin-bottom: 0.75rem;
            padding: 0.75rem;
            background-color: rgba(245, 240, 233, 0.3);
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
            font-size: 0.9rem;
        }

        .time-slot {
            margin-bottom: 1rem;
            padding: 1rem;
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
            border-left: 3px solid var(--quicksand);
        }

        .time-slot h4 {
            color: var(--royal-blue);
            margin-bottom: 0.75rem;
            font-size: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .scheduled-task {
            padding: 0.75rem;
            margin-bottom: 0.5rem;
            background-color: rgba(245, 240, 233, 0.3);
            border-radius: 6px;
            font-size: 0.85rem;
            display: flex;
            justify-content: space-between;
        }

        @media (max-width: 768px) {
            .task-grid {
                grid-template-columns: 1fr;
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
                <a href="tasks.php" class="active"><i class="fas fa-tasks"></i> Tasks</a>
                <a href="habits.php"><i class="fas fa-calendar-check"></i> Habits</a>
                <a href="goals.php"><i class="fas fa-bullseye"></i> Goals</a>
                <a href="media.php"><i class="fas fa-book"></i> Media</a>
                <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
                <form method="POST" action="auth.php" style="display: inline;">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-sm" style="background: var(--wineberry); color: white;">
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

        <div class="task-grid">
            <div class="task-list">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
                    <h2>Your Tasks</h2>
                    <button class="btn btn-primary" onclick="openModal('addTaskModal')">
                        <i class="fas fa-plus"></i> Add Task
                    </button>
                </div>

                <?php if (empty($tasks)): ?>
                    <div style="text-align: center; padding: 2rem; color: var(--royal-blue);">
                        <i class="fas fa-tasks" style="font-size: 3rem; opacity: 0.5; margin-bottom: 1rem;"></i>
                        <p>No tasks yet. Add your first task to get started!</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($tasks as $task): ?>
                        <div
                            class="task-card <?php echo $task['completed'] ? 'completed' : ''; ?> <?php echo $task['priority'] . '-priority'; ?>">
                            <div class="task-actions">
                                <button class="task-btn" onclick="openEditModal(<?php echo $task['id']; ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <form method="POST" action="tasks.php" style="display: inline;">
                                    <input type="hidden" name="action" value="delete_task">
                                    <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                    <button type="submit" class="task-btn"
                                        onclick="return confirm('Are you sure you want to delete this task?');">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                                <form method="POST" action="tasks.php" style="display: inline;">
                                    <input type="hidden" name="action" value="complete_task">
                                    <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                    <input type="hidden" name="completed" value="<?php echo $task['completed'] ? '0' : '1'; ?>">
                                    <button type="submit" class="task-btn">
                                        <i class="fas fa-<?php echo $task['completed'] ? 'undo' : 'check'; ?>"></i>
                                    </button>
                                </form>
                            </div>
                            <div class="task-title">
                                <?php echo htmlspecialchars($task['title']); ?>
                                <span class="task-priority priority-<?php echo $task['priority']; ?>">
                                    <?php echo $task['priority']; ?>
                                </span>
                            </div>
                            <?php if (!empty($task['description'])): ?>
                                <div class="task-description">
                                    <?php echo nl2br(htmlspecialchars($task['description'])); ?>
                                </div>
                            <?php endif; ?>
                            <div class="task-meta">
                                <?php if ($task['due_date']): ?>
                                    <span><i class="far fa-calendar-alt"></i>
                                        <?php echo date('M j, Y', strtotime($task['due_date'])); ?></span>
                                <?php endif; ?>
                                <span><i class="far fa-clock"></i> <?php echo $task['duration']; ?> min</span>
                                <?php if ($task['updated_at']): ?>
                                    <span><i class="fas fa-check-circle"></i>
                                        <?php echo date('M j, Y', strtotime($task['updated_at'])); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="task-sidebar">
                <div class="tab-container">
                    <div class="tab-buttons">
                        <button class="tab-button active" onclick="openTab(event, 'ai-tab')">AI Assistant</button>
                        <button class="tab-button" onclick="openTab(event, 'schedule-tab')">Suggested Schedule</button>
                    </div>

                    <div id="ai-tab" class="tab-content active">
                        <h3>Add Task with AI</h3>
                        <div class="form-group">
                            <label for="natural-task">Describe your task in natural language:</label>
                            <textarea id="natural-task" class="form-control"
                                placeholder="e.g. 'Write a 30-minute report about the project by Friday'"></textarea>
                        </div>
                        <button class="btn btn-primary" onclick="parseNaturalTask()">
                            <i class="fas fa-magic"></i> Parse Task
                        </button>

                        <div id="ai-results" class="ai-suggestions" style="display: none;">
                            <h4>AI Suggestions</h4>
                            <div id="ai-suggestions-content"></div>
                            <form id="ai-task-form" method="POST" action="tasks.php">
                                <input type="hidden" name="action" value="add_ai_task">
                                <input type="hidden" id="ai_title" name="ai_title">
                                <input type="hidden" id="ai_priority" name="ai_priority">
                                <input type="hidden" id="ai_duration" name="ai_duration">
                                <input type="hidden" id="ai_time_suggestion" name="ai_time_suggestion">
                                <button type="submit" class="btn btn-primary" style="margin-top: 1rem;">
                                    <i class="fas fa-check"></i> Use These Settings
                                </button>
                            </form>
                        </div>
                    </div>

                    <div id="schedule-tab" class="tab-content">
                        <h3>Suggested Schedule</h3>
                        <p>Based on your energy levels and priorities</p>

                        <div id="schedule-content">
                            <?php
                            $schedule = getSuggestedSchedule($user_id);
                            if (!empty($schedule)):
                                foreach ($schedule as $time => $tasks): ?>
                                    <div class="time-slot">
                                        <h4><?php echo ucfirst(str_replace('_', ' ', $time)); ?></h4>
                                        <?php foreach ($tasks as $task): ?>
                                            <div class="scheduled-task">
                                                <?php echo htmlspecialchars($task['name'] ?? $task['title']); ?>
                                                (<?php echo $task['duration']; ?> min)
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endforeach;
                            else: ?>
                                <p>No schedule suggestions available. Add more tasks to get personalized recommendations.
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Task Modal -->
    <div id="addTaskModal" class="modal">
        <div class="modal-content">
            <button class="modal-close" onclick="closeModal('addTaskModal')">&times;</button>
            <h3 class="modal-title">Add New Task</h3>
            <form method="POST" action="tasks.php">
                <input type="hidden" name="action" value="add_task">

                <div class="form-group">
                    <label for="title">Title*</label>
                    <input type="text" id="title" name="title" class="form-control" required>
                </div>

                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" class="form-control"></textarea>
                </div>

                <div class="form-group">
                    <label for="priority">Priority</label>
                    <select id="priority" name="priority" class="form-control">
                        <option value="high">High</option>
                        <option value="medium" selected>Medium</option>
                        <option value="low">Low</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="due_date">Due Date</label>
                    <input type="date" id="due_date" name="due_date" class="form-control">
                </div>

                <div class="form-group">
                    <label for="duration">Duration (minutes)</label>
                    <input type="number" id="duration" name="duration" class="form-control" value="30" min="1">
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Task
                </button>
            </form>
        </div>
    </div>

    <!-- Edit Task Modal -->
    <div id="editTaskModal" class="modal">
        <div class="modal-content">
            <button class="modal-close" onclick="closeModal('editTaskModal')">&times;</button>
            <h3 class="modal-title">Edit Task</h3>
            <form method="POST" action="tasks.php">
                <input type="hidden" name="action" value="update_task">
                <input type="hidden" id="edit_task_id" name="task_id">

                <div class="form-group">
                    <label for="edit_title">Title*</label>
                    <input type="text" id="edit_title" name="title" class="form-control" required>
                </div>

                <div class="form-group">
                    <label for="edit_description">Description</label>
                    <textarea id="edit_description" name="description" class="form-control"></textarea>
                </div>

                <div class="form-group">
                    <label for="edit_priority">Priority</label>
                    <select id="edit_priority" name="priority" class="form-control">
                        <option value="high">High</option>
                        <option value="medium" selected>Medium</option>
                        <option value="low">Low</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="edit_due_date">Due Date</label>
                    <input type="date" id="edit_due_date" name="due_date" class="form-control">
                </div>

                <div class="form-group">
                    <label for="edit_duration">Duration (minutes)</label>
                    <input type="number" id="edit_duration" name="duration" class="form-control" value="30" min="1">
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Update Task
                </button>
            </form>
        </div>
    </div>

    <script>

        const allTasks = <?php echo json_encode($tasks); ?>;
        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'flex';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Tab functions
        function openTab(evt, tabName) {
            const tabContents = document.getElementsByClassName('tab-content');
            for (let i = 0; i < tabContents.length; i++) {
                tabContents[i].classList.remove('active');
            }

            const tabButtons = document.getElementsByClassName('tab-button');
            for (let i = 0; i < tabButtons.length; i++) {
                tabButtons[i].classList.remove('active');
            }

            document.getElementById(tabName).classList.add('active');
            evt.currentTarget.classList.add('active');
        }

        // Open edit modal with task data
        function openEditModal(taskId) {
            // Find the task in our JavaScript variable
            const task = allTasks.find(t => t.id == taskId);

            if (task) {
                document.getElementById('edit_task_id').value = task.id;
                document.getElementById('edit_title').value = task.title;
                document.getElementById('edit_description').value = task.description || '';
                document.getElementById('edit_priority').value = task.priority;
                document.getElementById('edit_due_date').value = task.due_date ? task.due_date.split(' ')[0] : '';
                document.getElementById('edit_duration').value = task.duration || 30;
                openModal('editTaskModal');
            } else {
                console.error('Task not found');
                alert('Error loading task details');
            }
        }


        // Delete confirmation enhancement
        document.querySelectorAll('.task-action-form[action="tasks.php"]').forEach(form => {
            form.addEventListener('submit', function (e) {
                if (this.querySelector('[name="action"][value="delete_task"]')) {
                    if (!confirm('Are you sure you want to delete this task? This cannot be undone.')) {
                        e.preventDefault();
                    }
                }
            });
        });

        // Natural language task parsing
        function parseNaturalTask() {
            const taskText = document.getElementById('natural-task').value.trim();
            if (!taskText) {
                alert('Please describe your task first');
                return;
            }

            // Show loading state
            const parseBtn = document.querySelector('#ai-tab button');
            parseBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
            parseBtn.disabled = true;

            // AJAX call to parse the task
            fetch('tasks.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=parse_natural_task&task_text=${encodeURIComponent(taskText)}`
            })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'error') {
                        alert('Error: ' + data.error);
                        return;
                    }

                    // Display the AI suggestions
                    const resultsDiv = document.getElementById('ai-results');
                    const contentDiv = document.getElementById('ai-suggestions-content');

                    contentDiv.innerHTML = `
                    <div class="ai-suggestion">
                        <strong>Task:</strong> ${data.task.title}
                    </div>
                    <div class="ai-suggestion">
                        <strong>Priority:</strong> ${data.task.priority}
                    </div>
                    <div class="ai-suggestion">
                        <strong>Duration:</strong> ${data.task.duration} minutes
                    </div>
                    <div class="ai-suggestion">
                        <strong>Suggested Time:</strong> ${data.task.time_suggestion}
                    </div>
                    <div class="ai-suggestion">
                        <strong>Sentiment:</strong> ${data.task.sentiment} (${Math.round(data.task.sentiment_score * 100)}%)
                    </div>
                `;

                    // Set the hidden form values
                    document.getElementById('ai_title').value = data.task.title;
                    document.getElementById('ai_priority').value = data.task.priority;
                    document.getElementById('ai_duration').value = data.task.duration;
                    document.getElementById('ai_time_suggestion').value = data.task.time_suggestion;

                    resultsDiv.style.display = 'block';
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred while processing your request');
                })
                .finally(() => {
                    parseBtn.innerHTML = '<i class="fas fa-magic"></i> Parse Task';
                    parseBtn.disabled = false;
                });
        }

        // Close modals when clicking outside
        window.onclick = function (event) {
            if (event.target.className === 'modal') {
                event.target.style.display = 'none';
            }
        }
    </script>
</body>

</html>