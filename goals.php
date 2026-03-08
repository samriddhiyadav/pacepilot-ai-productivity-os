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
            case 'add_goal':
                handleAddGoal($user_id);
                break;
            case 'update_goal':
                handleUpdateGoal($user_id);
                break;
            case 'delete_goal':
                handleDeleteGoal($user_id);
                break;
            case 'complete_goal':
                handleCompleteGoal($user_id);
                break;
            case 'add_goal_task':
                handleAddGoalTask($user_id);
                break;
            case 'update_goal_task':
                handleUpdateGoalTask($user_id);
                break;
            case 'delete_goal_task':
                handleDeleteGoalTask($user_id);
                break;
            case 'complete_goal_task':
                handleCompleteGoalTask($user_id);
                break;
            case 'analyze_goals':
                handleGoalAnalysis($user_id);
                break;
        }
    }
}

function handleAddGoal($user_id)
{
    global $conn;

    $title = filter_input(INPUT_POST, 'title', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $description = filter_input(INPUT_POST, 'description', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $target_date = filter_input(INPUT_POST, 'target_date', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

    if (!$title) {
        $_SESSION['error'] = 'Goal title cannot be empty';
        return;
    }

    try {
        $stmt = $conn->prepare("INSERT INTO goals 
            (user_id, title, description, target_date) 
            VALUES (?, ?, ?, ?)");
        $stmt->execute([
            $user_id,
            $title,
            $description,
            $target_date ? date('Y-m-d', strtotime($target_date)) : null
        ]);

        $_SESSION['success'] = 'Goal added successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to add goal: ' . $e->getMessage();
    }
}

function handleUpdateGoal($user_id)
{
    global $conn;

    $goal_id = filter_input(INPUT_POST, 'goal_id', FILTER_VALIDATE_INT);
    $title = filter_input(INPUT_POST, 'title', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $description = filter_input(INPUT_POST, 'description', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $target_date = filter_input(INPUT_POST, 'target_date', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $completed = isset($_POST['completed']) ? 1 : 0;

    if (!$goal_id || !$title) {
        $_SESSION['error'] = 'Invalid goal data';
        return;
    }

    // Verify goal belongs to user
    $stmt = $conn->prepare("SELECT id FROM goals WHERE id = ? AND user_id = ?");
    $stmt->execute([$goal_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Goal not found';
        return;
    }

    try {
        $stmt = $conn->prepare("UPDATE goals SET 
            title = ?, 
            description = ?, 
            target_date = ?,
            completed = ?
            WHERE id = ?");
        $stmt->execute([
            $title,
            $description,
            $target_date ? date('Y-m-d', strtotime($target_date)) : null,
            $completed,
            $goal_id
        ]);

        $_SESSION['success'] = 'Goal updated successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to update goal: ' . $e->getMessage();
    }
}

function handleDeleteGoal($user_id)
{
    global $conn;

    $goal_id = filter_input(INPUT_POST, 'goal_id', FILTER_VALIDATE_INT);
    if (!$goal_id) {
        $_SESSION['error'] = 'Invalid goal';
        return;
    }

    // Verify goal belongs to user
    $stmt = $conn->prepare("SELECT id FROM goals WHERE id = ? AND user_id = ?");
    $stmt->execute([$goal_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Goal not found';
        return;
    }

    try {
        // First delete all tasks associated with this goal
        $stmt = $conn->prepare("DELETE FROM goal_tasks WHERE goal_id = ?");
        $stmt->execute([$goal_id]);

        // Then delete the goal
        $stmt = $conn->prepare("DELETE FROM goals WHERE id = ?");
        $stmt->execute([$goal_id]);

        $_SESSION['success'] = 'Goal deleted successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to delete goal: ' . $e->getMessage();
    }
}

function handleCompleteGoal($user_id) {
    global $conn;
    
    $goal_id = filter_input(INPUT_POST, 'goal_id', FILTER_VALIDATE_INT);
    $completed = isset($_POST['completed']) ? (int)$_POST['completed'] : 0;
    
    if (!$goal_id) {
        $_SESSION['error'] = 'Invalid goal';
        return;
    }
    
    // Verify goal belongs to user
    $stmt = $conn->prepare("SELECT id FROM goals WHERE id = ? AND user_id = ?");
    $stmt->execute([$goal_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Goal not found';
        return;
    }
    
    try {
        $stmt = $conn->prepare("UPDATE goals SET 
            completed = ?,
            updated_at = NOW()
            WHERE id = ?");
        $stmt->execute([$completed, $goal_id]);
        
        $_SESSION['success'] = 'Goal status updated!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to update goal status: ' . $e->getMessage();
    }
}

function handleAddGoalTask($user_id)
{
    global $conn;

    $goal_id = filter_input(INPUT_POST, 'goal_id', FILTER_VALIDATE_INT);
    $description = filter_input(INPUT_POST, 'description', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $due_date = filter_input(INPUT_POST, 'due_date', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

    if (!$goal_id || !$description) {
        $_SESSION['error'] = 'Task description cannot be empty';
        return;
    }

    // Verify goal belongs to user
    $stmt = $conn->prepare("SELECT id FROM goals WHERE id = ? AND user_id = ?");
    $stmt->execute([$goal_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Goal not found';
        return;
    }

    try {
        $stmt = $conn->prepare("INSERT INTO goal_tasks 
            (goal_id, description, due_date) 
            VALUES (?, ?, ?)");
        $stmt->execute([
            $goal_id,
            $description,
            $due_date ? date('Y-m-d', strtotime($due_date)) : null
        ]);

        $_SESSION['success'] = 'Task added to goal!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to add task: ' . $e->getMessage();
    }
}

function handleUpdateGoalTask($user_id)
{
    global $conn;

    $task_id = filter_input(INPUT_POST, 'task_id', FILTER_VALIDATE_INT);
    $description = filter_input(INPUT_POST, 'description', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $due_date = filter_input(INPUT_POST, 'due_date', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $completed = isset($_POST['completed']) ? 1 : 0;

    if (!$task_id || !$description) {
        $_SESSION['error'] = 'Invalid task data';
        return;
    }

    // Verify task belongs to user's goal
    $stmt = $conn->prepare("SELECT gt.id FROM goal_tasks gt
        JOIN goals g ON gt.goal_id = g.id
        WHERE gt.id = ? AND g.user_id = ?");
    $stmt->execute([$task_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Task not found';
        return;
    }

    try {
        $stmt = $conn->prepare("UPDATE goal_tasks SET 
            description = ?, 
            due_date = ?,
            completed = ?,
            updated_at = NOW()
            WHERE id = ?");
        $stmt->execute([
            $description,
            $due_date ? date('Y-m-d', strtotime($due_date)) : null,
            $completed,
            $task_id
        ]);

        $_SESSION['success'] = 'Task updated successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to update task: ' . $e->getMessage();
    }
}

function handleDeleteGoalTask($user_id)
{
    global $conn;

    $task_id = filter_input(INPUT_POST, 'task_id', FILTER_VALIDATE_INT);
    if (!$task_id) {
        $_SESSION['error'] = 'Invalid task';
        return;
    }

    // Verify task belongs to user's goal
    $stmt = $conn->prepare("SELECT gt.id FROM goal_tasks gt
        JOIN goals g ON gt.goal_id = g.id
        WHERE gt.id = ? AND g.user_id = ?");
    $stmt->execute([$task_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Task not found';
        return;
    }

    try {
        $stmt = $conn->prepare("DELETE FROM goal_tasks WHERE id = ?");
        $stmt->execute([$task_id]);

        $_SESSION['success'] = 'Task deleted successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to delete task: ' . $e->getMessage();
    }
}

function handleCompleteGoalTask($user_id)
{
    global $conn;

    $task_id = filter_input(INPUT_POST, 'task_id', FILTER_VALIDATE_INT);
    $completed = isset($_POST['completed']) ? 1 : 0;

    if (!$task_id) {
        $_SESSION['error'] = 'Invalid task';
        return;
    }

    // Verify task belongs to user's goal
    $stmt = $conn->prepare("SELECT gt.id FROM goal_tasks gt
        JOIN goals g ON gt.goal_id = g.id
        WHERE gt.id = ? AND g.user_id = ?");
    $stmt->execute([$task_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Task not found';
        return;
    }

    try {
        $stmt = $conn->prepare("UPDATE goal_tasks SET 
            completed = ?,
            updated_at = NOW()
            WHERE id = ?");
        $stmt->execute([$completed, $task_id]);

        $_SESSION['success'] = 'Task status updated!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to update task status: ' . $e->getMessage();
    }
}

function handleGoalAnalysis($user_id)
{
    // First check if user has any goals
    global $conn;
    $stmt = $conn->prepare("SELECT COUNT(*) FROM goals WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $goalCount = $stmt->fetchColumn();

    if ($goalCount == 0) {
        $_SESSION['goal_analysis'] = [
            'status' => 'no_goals',
            'error' => 'No goals found for analysis'
        ];
        return;
    }

    // Get goals and their tasks for analysis
    $stmt = $conn->prepare("SELECT g.id, g.title, g.target_date, g.completed,
                           COUNT(gt.id) as total_tasks,
                           SUM(CASE WHEN gt.completed = 1 THEN 1 ELSE 0 END) as completed_tasks
                           FROM goals g
                           LEFT JOIN goal_tasks gt ON g.id = gt.goal_id
                           WHERE g.user_id = ?
                           GROUP BY g.id");
    $stmt->execute([$user_id]);
    $goals = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate basic statistics
    $totalGoals = count($goals);
    $completedGoals = 0;
    $totalTasks = 0;
    $completedTasks = 0;
    $daysUntilDeadline = [];
    $completionRates = [];

    foreach ($goals as $goal) {
        if ($goal['completed']) {
            $completedGoals++;
        }
        $totalTasks += $goal['total_tasks'];
        $completedTasks += $goal['completed_tasks'];

        if ($goal['target_date']) {
            $targetDate = new DateTime($goal['target_date']);
            $today = new DateTime();
            $daysUntilDeadline[] = $today->diff($targetDate)->days;
        }

        if ($goal['total_tasks'] > 0) {
            $completionRates[] = ($goal['completed_tasks'] / $goal['total_tasks']) * 100;
        }
    }

    // Calculate averages
    $avgCompletionRate = count($completionRates) > 0 ? array_sum($completionRates) / count($completionRates) : 0;
    $avgDaysUntilDeadline = count($daysUntilDeadline) > 0 ? array_sum($daysUntilDeadline) / count($daysUntilDeadline) : null;

    // Generate suggestions
    $suggestions = [];
    if ($avgDaysUntilDeadline !== null && $avgDaysUntilDeadline < 7) {
        $suggestions[] = "You have goals with approaching deadlines. Consider prioritizing these.";
    }

    if ($avgCompletionRate < 30) {
        $suggestions[] = "Your goal progress is low. Try breaking goals into smaller, more manageable tasks.";
    }

    if ($completedGoals / $totalGoals > 0.8) {
        $suggestions[] = "Great job completing most of your goals! Consider setting new challenging ones.";
    }

    $_SESSION['goal_analysis'] = [
        'status' => 'success',
        'total_goals' => $totalGoals,
        'completed_goals' => $completedGoals,
        'completion_rate' => round(($completedGoals / $totalGoals) * 100, 1),
        'total_tasks' => $totalTasks,
        'completed_tasks' => $completedTasks,
        'task_completion_rate' => $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 1) : 0,
        'avg_days_until_deadline' => $avgDaysUntilDeadline,
        'suggestions' => $suggestions
    ];
}

// Get all goals for the user with their tasks
$stmt = $conn->prepare("SELECT g.*, 
                       COUNT(gt.id) as total_tasks,
                       SUM(CASE WHEN gt.completed = 1 THEN 1 ELSE 0 END) as completed_tasks
                       FROM goals g
                       LEFT JOIN goal_tasks gt ON g.id = gt.goal_id
                       WHERE g.user_id = ?
                       GROUP BY g.id
                       ORDER BY g.completed ASC, g.target_date ASC");
$stmt->execute([$user_id]);
$goals = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get tasks for each goal
foreach ($goals as &$goal) {
    $stmt = $conn->prepare("SELECT * FROM goal_tasks WHERE goal_id = ? ORDER BY completed ASC, due_date ASC");
    $stmt->execute([$goal['id']]);
    $goal['tasks'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
unset($goal);

// Get analysis results if available
$analysis = $_SESSION['goal_analysis'] ?? null;
unset($_SESSION['goal_analysis']);

// Get success/error messages
$error = $_SESSION['error'] ?? null;
$success = $_SESSION['success'] ?? null;
unset($_SESSION['error']);
unset($_SESSION['success']);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Goals | PacePilot</title>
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

        .goals-container {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 2rem;
        }

        .goals-sidebar {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 1.5rem;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            height: fit-content;
        }

        .goals-content {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            max-height: 70vh;
            overflow-y: auto;
        }

        .goals-tabs {
            list-style: none;
            margin-bottom: 1.5rem;
        }

        .goals-tabs li {
            margin-bottom: 0.5rem;
        }

        .goals-tabs a {
            display: block;
            padding: 0.75rem 1rem;
            color: var(--royal-blue);
            text-decoration: none;
            border-radius: 10px;
            transition: all 0.3s ease;
        }

        .goals-tabs a:hover,
        .goals-tabs a.active {
            background-color: rgba(17, 34, 96, 0.1);
            color: var(--oxford-blue);
        }

        .goals-tabs a.active {
            font-weight: 600;
            background-color: rgba(17, 34, 96, 0.2);
        }

        .goals-tabs i {
            margin-right: 0.5rem;
            width: 20px;
            text-align: center;
        }

        .goal-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
            border-left: 5px solid var(--royal-blue);
        }

        .goal-card.completed {
            opacity: 0.8;
            border-left-color: var(--jungle-green);
        }

        .goal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }

        .goal-title {
            font-size: 1.25rem;
            color: var(--oxford-blue);
            font-weight: 600;
        }

        .goal-meta {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
            font-size: 0.85rem;
            color: var(--royal-blue);
        }

        .goal-meta span {
            background: rgba(17, 34, 96, 0.1);
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
        }

        .goal-progress {
            margin: 1rem 0;
        }

        .progress-label {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.25rem;
            font-size: 0.9rem;
            color: var(--royal-blue);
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

        .goal-actions {
            display: flex;
            gap: 0.5rem;
            margin-top: 1rem;
            flex-wrap: wrap;
        }

        .task-list {
            margin-top: 1.5rem;
            border-top: 1px dashed var(--chellstone);
            padding-top: 1rem;
        }

        .task-item {
            display: flex;
            align-items: center;
            padding: 0.75rem;
            margin-bottom: 0.5rem;
            background-color: rgba(245, 240, 233, 0.3);
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .task-item:hover {
            background-color: rgba(245, 240, 233, 0.5);
        }

        .task-item.completed {
            opacity: 0.7;
            text-decoration: line-through;
        }

        .task-checkbox {
            margin-right: 0.75rem;
            cursor: pointer;
        }

        .task-text {
            flex-grow: 1;
        }

        .task-due {
            font-size: 0.8rem;
            color: var(--royal-blue);
            margin-left: 1rem;
            white-space: nowrap;
        }

        .task-actions {
            margin-left: 0.5rem;
            display: flex;
            gap: 0.25rem;
        }

        .task-btn {
            background: none;
            border: none;
            color: var(--royal-blue);
            cursor: pointer;
            opacity: 0.7;
            transition: opacity 0.3s;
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
        }

        .modal-content {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            width: 100%;
            max-width: 500px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.2);
            margin: auto;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .modal-header h3 {
            color: var(--oxford-blue);
        }

        .close-modal {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--royal-blue);
        }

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

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 1rem;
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

        @media (max-width: 768px) {
            .goals-container {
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

            .goal-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }

            .goal-actions {
                flex-direction: column;
                align-items: flex-start;
            }

            .task-item {
                flex-wrap: wrap;
            }

            .task-due {
                margin-left: 0;
                margin-top: 0.5rem;
                width: 100%;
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
                <a href="goals.php" class="active"><i class="fas fa-bullseye"></i> Goals</a>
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

        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <div><?php echo htmlspecialchars($error); ?></div>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <div><?php echo htmlspecialchars($success); ?></div>
            </div>
        <?php endif; ?>

        <div class="goals-container">
            <div class="goals-sidebar">
                <h3>Goals Sections</h3>
                <ul class="goals-tabs">
                    <li><a href="#all-goals" class="active"><i class="fas fa-list"></i> All Goals</a></li>
                    <li><a href="#add-goal"><i class="fas fa-plus"></i> Add New Goal</a></li>
                    <li><a href="#goal-analysis"><i class="fas fa-chart-line"></i> Goal Analysis</a></li>
                </ul>
            </div>

            <div class="goals-content">
                <!-- All Goals Section -->
                <div id="all-goals" class="goals-section active">
                    <div
                        style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
                        <h2>Your Goals</h2>
                        <button class="btn btn-primary" onclick="openModal('addGoalModal')">
                            <i class="fas fa-plus"></i> Add Goal
                        </button>
                    </div>

                    <?php if (empty($goals)): ?>
                        <div style="text-align: center; padding: 2rem;">
                            <i class="fas fa-bullseye"
                                style="font-size: 3rem; color: var(--chellstone); margin-bottom: 1rem;"></i>
                            <h3>No Goals Yet</h3>
                            <p>Start by adding your first goal to track your progress</p>
                            <button class="btn btn-primary" onclick="openModal('addGoalModal')">
                                <i class="fas fa-plus"></i> Create Your First Goal
                            </button>
                        </div>
                    <?php else: ?>
                        <?php foreach ($goals as $goal): ?>
                            <div class="goal-card <?php echo $goal['completed'] ? 'completed' : ''; ?>">
                                <div class="goal-header">
                                    <h3 class="goal-title"><?php echo htmlspecialchars($goal['title']); ?></h3>
                                    <div>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="complete_goal">
                                            <input type="hidden" name="goal_id" value="<?php echo $goal['id']; ?>">
                                            <input type="hidden" name="completed"
                                                value="<?php echo $goal['completed'] ? '0' : '1'; ?>">
                                            <button type="submit"
                                                class="btn btn-sm <?php echo $goal['completed'] ? 'btn-secondary' : 'btn-primary'; ?>">
                                                <?php echo $goal['completed'] ? 'Mark Incomplete' : 'Mark Complete'; ?>
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                <?php if ($goal['description']): ?>
                                    <p style="margin-bottom: 1rem;"><?php echo nl2br(htmlspecialchars($goal['description'])); ?></p>
                                <?php endif; ?>

                                <div class="goal-meta">
                                    <?php if ($goal['target_date']): ?>
                                        <span><i class="fas fa-calendar-alt"></i>
                                            <?php echo date('M j, Y', strtotime($goal['target_date'])); ?></span>
                                    <?php endif; ?>
                                    <span><i class="fas fa-tasks"></i>
                                        <?php echo $goal['completed_tasks']; ?>/<?php echo $goal['total_tasks']; ?> tasks</span>
                                </div>

                                <?php if ($goal['total_tasks'] > 0): ?>
                                    <div class="goal-progress">
                                        <div class="progress-label">
                                            <span>Progress</span>
                                            <span><?php echo round(($goal['completed_tasks'] / $goal['total_tasks']) * 100); ?>%</span>
                                        </div>
                                        <div class="progress-bar">
                                            <div class="progress-fill"
                                                style="width: <?php echo ($goal['completed_tasks'] / $goal['total_tasks']) * 100; ?>%">
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <div class="goal-actions">
                                    <button class="btn btn-secondary btn-sm"
                                        onclick="openEditGoalModal(<?php echo $goal['id']; ?>, '<?php echo htmlspecialchars($goal['title'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($goal['description'], ENT_QUOTES); ?>', '<?php echo $goal['target_date']; ?>', <?php echo $goal['completed'] ? '1' : '0'; ?>)">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <button class="btn btn-secondary btn-sm"
                                        onclick="openAddTaskModal(<?php echo $goal['id']; ?>)">
                                        <i class="fas fa-plus"></i> Add Task
                                    </button>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="action" value="delete_goal">
                                        <input type="hidden" name="goal_id" value="<?php echo $goal['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm"
                                            onclick="return confirm('Are you sure you want to delete this goal and all its tasks?');">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                </div>

                                <?php if (!empty($goal['tasks'])): ?>
                                    <div class="task-list">
                                        <h4 style="margin-bottom: 1rem;">Tasks</h4>
                                        <?php foreach ($goal['tasks'] as $task): ?>
                                            <div class="task-item <?php echo $task['completed'] ? 'completed' : ''; ?>">
                                                <form method="POST" style="display: flex; align-items: center; width: 100%;">
                                                    <input type="hidden" name="action" value="complete_goal_task">
                                                    <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                                    <input type="hidden" name="completed"
                                                        value="<?php echo $task['completed'] ? '0' : '1'; ?>">
                                                    <input type="checkbox" class="task-checkbox" <?php echo $task['completed'] ? 'checked' : ''; ?> onchange="this.form.submit()">

                                                    <div class="task-text"><?php echo htmlspecialchars($task['description']); ?>
                                                    </div>

                                                    <?php if ($task['due_date']): ?>
                                                        <div class="task-due">
                                                            <i class="fas fa-calendar-alt"></i>
                                                            <?php echo date('M j', strtotime($task['due_date'])); ?>
                                                        </div>
                                                    <?php endif; ?>

                                                    <div class="task-actions">
                                                        <button class="btn btn-secondary btn-sm"
                                                            onclick="openEditGoalModal(<?php echo $goal['id']; ?>, '<?php echo htmlspecialchars($goal['title'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($goal['description'], ENT_QUOTES); ?>', '<?php echo $goal['target_date']; ?>', <?php echo $goal['completed'] ? '1' : '0'; ?>)">
                                                            <i class="fas fa-edit"></i> Edit
                                                        </button>
                                                        <button type="button" class="task-btn" onclick="if(confirm('Are you sure?')) { 
                                                            document.getElementById('deleteTaskForm<?php echo $task['id']; ?>').submit(); 
                                                        }">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </div>
                                                </form>

                                                <form id="deleteTaskForm<?php echo $task['id']; ?>" method="POST"
                                                    style="display: none;">
                                                    <input type="hidden" name="action" value="delete_goal_task">
                                                    <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                                </form>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Add Goal Section -->
                <div id="add-goal" class="goals-section" style="display: none;">
                    <h2>Add New Goal</h2>
                    <form method="POST">
                        <input type="hidden" name="action" value="add_goal">

                        <div class="form-group">
                            <label for="title">Goal Title</label>
                            <input type="text" class="form-control" id="title" name="title" required>
                        </div>

                        <div class="form-group">
                            <label for="description">Description (Optional)</label>
                            <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                        </div>

                        <div class="form-group">
                            <label for="target_date">Target Date (Optional)</label>
                            <input type="date" class="form-control" id="target_date" name="target_date">
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Add Goal
                        </button>
                    </form>
                </div>

                <!-- Goal Analysis Section -->
                <div id="goal-analysis" class="goals-section" style="display: none;">
                    <div
                        style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
                        <h2>Goal Analysis</h2>
                        <button class="btn btn-primary" onclick="analyzeGoals()">
                            <i class="fas fa-sync-alt"></i> Refresh Analysis
                        </button>
                    </div>

                    <?php if ($analysis && $analysis['status'] === 'no_goals'): ?>
                        <div style="text-align: center; padding: 2rem;">
                            <i class="fas fa-chart-line"
                                style="font-size: 3rem; color: var(--chellstone); margin-bottom: 1rem;"></i>
                            <h3>No Goals to Analyze</h3>
                            <p>Add some goals first to see your progress analysis</p>
                        </div>
                    <?php elseif ($analysis && $analysis['status'] === 'success'): ?>
                        <div class="analysis-results">
                            <div
                                style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
                                <div class="stat-card">
                                    <h3>Total Goals</h3>
                                    <div class="value"><?php echo $analysis['total_goals']; ?></div>
                                    <div class="label">All your objectives</div>
                                </div>

                                <div class="stat-card">
                                    <h3>Completed Goals</h3>
                                    <div class="value"><?php echo $analysis['completed_goals']; ?></div>
                                    <div class="label"><?php echo $analysis['completion_rate']; ?>% success rate</div>
                                </div>

                                <div class="stat-card">
                                    <h3>Total Tasks</h3>
                                    <div class="value"><?php echo $analysis['total_tasks']; ?></div>
                                    <div class="label">Across all goals</div>
                                </div>

                                <div class="stat-card">
                                    <h3>Completed Tasks</h3>
                                    <div class="value"><?php echo $analysis['completed_tasks']; ?></div>
                                    <div class="label"><?php echo $analysis['task_completion_rate']; ?>% done</div>
                                </div>
                            </div>

                            <?php if ($analysis['avg_days_until_deadline'] !== null): ?>
                                <div class="analysis-item">
                                    <h4>Deadline Analysis</h4>
                                    <p>Average days until goal deadlines:
                                        <strong><?php echo round($analysis['avg_days_until_deadline']); ?> days</strong>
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
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Goal Modal -->
    <div id="addGoalModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add New Goal</h3>
                <button class="close-modal" onclick="closeModal('addGoalModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_goal">

                <div class="form-group">
                    <label for="modal_title">Goal Title</label>
                    <input type="text" class="form-control" id="modal_title" name="title" required>
                </div>

                <div class="form-group">
                    <label for="modal_description">Description (Optional)</label>
                    <textarea class="form-control" id="modal_description" name="description" rows="3"></textarea>
                </div>

                <div class="form-group">
                    <label for="modal_target_date">Target Date (Optional)</label>
                    <input type="date" class="form-control" id="modal_target_date" name="target_date">
                </div>

                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addGoalModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Goal</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Goal Modal -->
    <div id="editGoalModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Edit Goal</h3>
                <button class="close-modal" onclick="closeModal('editGoalModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="update_goal">
                <input type="hidden" id="edit_goal_id" name="goal_id">

                <div class="form-group">
                    <label for="edit_title">Goal Title</label>
                    <input type="text" class="form-control" id="edit_title" name="title" required>
                </div>

                <div class="form-group">
                    <label for="edit_description">Description (Optional)</label>
                    <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
                </div>

                <div class="form-group">
                    <label for="edit_target_date">Target Date (Optional)</label>
                    <input type="date" class="form-control" id="edit_target_date" name="target_date">
                </div>

                <div class="form-group">
                    <label>
                        <input type="checkbox" id="edit_completed" name="completed" value="1"> Mark as completed
                    </label>
                </div>

                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                    <button type="button" class="btn btn-secondary"
                        onclick="closeModal('editGoalModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Goal</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add Task Modal -->
    <div id="addTaskModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Add Task to Goal</h3>
                <button class="close-modal" onclick="closeModal('addTaskModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_goal_task">
                <input type="hidden" id="add_task_goal_id" name="goal_id">

                <div class="form-group">
                    <label for="task_description">Task Description</label>
                    <textarea class="form-control" id="task_description" name="description" rows="3"
                        required></textarea>
                </div>

                <div class="form-group">
                    <label for="task_due_date">Due Date (Optional)</label>
                    <input type="date" class="form-control" id="task_due_date" name="due_date">
                </div>

                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addTaskModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Task</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Task Modal -->
    <div id="editTaskModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Edit Task</h3>
                <button class="close-modal" onclick="closeModal('editTaskModal')">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="update_goal_task">
                <input type="hidden" id="edit_task_id" name="task_id">

                <div class="form-group">
                    <label for="edit_task_description">Task Description</label>
                    <textarea class="form-control" id="edit_task_description" name="description" rows="3"
                        required></textarea>
                </div>

                <div class="form-group">
                    <label for="edit_task_due_date">Due Date (Optional)</label>
                    <input type="date" class="form-control" id="edit_task_due_date" name="due_date">
                </div>

                <div class="form-group">
                    <label>
                        <input type="checkbox" id="edit_task_completed" name="completed" value="1"> Mark as
                        completed
                    </label>
                </div>

                <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                    <button type="button" class="btn btn-secondary"
                        onclick="closeModal('editTaskModal')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Task</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Tab navigation
        document.querySelectorAll('.goals-tabs a').forEach(tab => {
            tab.addEventListener('click', function (e) {
                e.preventDefault();

                // Update active tab
                document.querySelectorAll('.goals-tabs a').forEach(t => t.classList.remove('active'));
                this.classList.add('active');

                // Show corresponding section
                const targetId = this.getAttribute('href').substring(1);
                document.querySelectorAll('.goals-section').forEach(section => {
                    section.style.display = 'none';
                });
                document.getElementById(targetId).style.display = 'block';
            });
        });

        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'flex';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Edit Goal Modal
        function openEditGoalModal(id, title, description, targetDate, completed) {
            document.getElementById('edit_goal_id').value = id;
            document.getElementById('edit_title').value = title;
            document.getElementById('edit_description').value = description;
            document.getElementById('edit_target_date').value = targetDate;
            document.getElementById('edit_completed').checked = completed == 1;
            openModal('editGoalModal');
        }

        // Add Task Modal
        function openAddTaskModal(goalId) {
            document.getElementById('add_task_goal_id').value = goalId;
            openModal('addTaskModal');
        }

        // Edit Task Modal
        function openEditTaskModal(id, description, dueDate) {
            document.getElementById('edit_task_id').value = id;
            document.getElementById('edit_task_description').value = description;
            document.getElementById('edit_task_due_date').value = dueDate;
            openModal('editTaskModal');
        }

        // Analyze Goals
        function analyzeGoals() {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '';

            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'action';
            input.value = 'analyze_goals';

            form.appendChild(input);
            document.body.appendChild(form);
            form.submit();
        }

        // Close modal when clicking outside
        window.addEventListener('click', function (event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        });
    </script>
</body>

</html>