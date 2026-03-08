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
            case 'add_media':
                handleAddMedia($user_id);
                break;
            case 'update_media':
                handleUpdateMedia($user_id);
                break;
            case 'delete_media':
                handleDeleteMedia($user_id);
                break;
            case 'complete_review':
                handleCompleteReview($user_id);
                break;
            case 'upload_file':
                handleFileUpload($user_id);
                break;
            case 'delete_file':
                handleFileDelete($user_id);
                break;
        }
    }
}

// File upload handling

// Handle adding new media
function handleAddMedia($user_id)
{
    global $conn;

    $title = filter_input(INPUT_POST, 'title', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $type = filter_input(INPUT_POST, 'type', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $priority = filter_input(INPUT_POST, 'priority', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $notes = filter_input(INPUT_POST, 'notes', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

    if (!$title || !$type || !$priority) {
        $_SESSION['error'] = 'Please fill in all required fields';
        return;
    }

    // Calculate initial review date (3 days from now)
    $next_review_date = date('Y-m-d', strtotime('+3 days'));

    try {
        $stmt = $conn->prepare("INSERT INTO media 
            (user_id, title, type, priority, notes, next_review_date, review_stage) 
            VALUES (?, ?, ?, ?, ?, ?, 1)");
        $stmt->execute([$user_id, $title, $type, $priority, $notes, $next_review_date]);

        $_SESSION['success'] = 'Media item added successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to add media item: ' . $e->getMessage();
    }
}

// Handle updating media
function handleUpdateMedia($user_id)
{
    global $conn;

    $media_id = filter_input(INPUT_POST, 'media_id', FILTER_VALIDATE_INT);
    $title = filter_input(INPUT_POST, 'title', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $type = filter_input(INPUT_POST, 'type', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $priority = filter_input(INPUT_POST, 'priority', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $notes = filter_input(INPUT_POST, 'notes', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

    if (!$media_id || !$title || !$type || !$priority) {
        $_SESSION['error'] = 'Please fill in all required fields';
        return;
    }

    // Verify media belongs to user
    $stmt = $conn->prepare("SELECT id FROM media WHERE id = ? AND user_id = ?");
    $stmt->execute([$media_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Media item not found';
        return;
    }

    try {
        $stmt = $conn->prepare("UPDATE media SET 
            title = ?, type = ?, priority = ?, notes = ? 
            WHERE id = ?");
        $stmt->execute([$title, $type, $priority, $notes, $media_id]);

        $_SESSION['success'] = 'Media item updated successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to update media item: ' . $e->getMessage();
    }
}

// Handle deleting media
function handleDeleteMedia($user_id)
{
    global $conn;

    $media_id = filter_input(INPUT_POST, 'media_id', FILTER_VALIDATE_INT);
    if (!$media_id) {
        $_SESSION['error'] = 'Invalid media item';
        return;
    }

    // Verify media belongs to user
    $stmt = $conn->prepare("SELECT id FROM media WHERE id = ? AND user_id = ?");
    $stmt->execute([$media_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Media item not found';
        return;
    }

    try {
        // First delete associated files
        $stmt = $conn->prepare("SELECT file_path FROM media_files WHERE media_id = ?");
        $stmt->execute([$media_id]);
        $files = $stmt->fetchAll();

        foreach ($files as $file) {
            if (file_exists($file['file_path'])) {
                unlink($file['file_path']);
            }
        }

        // Delete file records
        $stmt = $conn->prepare("DELETE FROM media_files WHERE media_id = ?");
        $stmt->execute([$media_id]);

        // Then delete the media item
        $stmt = $conn->prepare("DELETE FROM media WHERE id = ?");
        $stmt->execute([$media_id]);

        $_SESSION['success'] = 'Media item deleted successfully!';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to delete media item: ' . $e->getMessage();
    }
}

// Handle completing a review
function handleCompleteReview($user_id)
{
    global $conn;

    $media_id = filter_input(INPUT_POST, 'media_id', FILTER_VALIDATE_INT);
    $retention_score = filter_input(
        INPUT_POST,
        'retention_score',
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 5]]
    );

    if (!$media_id || !$retention_score) {
        $_SESSION['error'] = 'Invalid review data';
        return;
    }

    // Verify media belongs to user
    $stmt = $conn->prepare("SELECT id, review_stage FROM media WHERE id = ? AND user_id = ?");
    $stmt->execute([$media_id, $user_id]);
    $media = $stmt->fetch();

    if (!$media) {
        $_SESSION['error'] = 'Media item not found';
        return;
    }

    $current_stage = $media['review_stage'];
    $new_stage = min($current_stage + 1, 5); // Max stage is 5

    // Calculate next review date based on current stage (spaced repetition)
    $days_to_add = [
        1 => 3,    // Stage 1: 3 days
        2 => 7,    // Stage 2: 1 week
        3 => 14,   // Stage 3: 2 weeks
        4 => 30,    // Stage 4: 1 month
        5 => 90     // Stage 5: 3 months
    ];

    $next_review_date = date('Y-m-d', strtotime('+' . $days_to_add[$new_stage] . ' days'));

    try {
        $stmt = $conn->prepare("UPDATE media SET 
            last_reviewed = NOW(), 
            next_review_date = ?, 
            review_stage = ?,
            retention_score = ?
            WHERE id = ?");
        $stmt->execute([$next_review_date, $new_stage, $retention_score, $media_id]);

        $_SESSION['success'] = 'Review completed successfully! Next review in ' . $days_to_add[$new_stage] . ' days.';
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Failed to complete review: ' . $e->getMessage();
    }
}
function handleFileUpload($user_id)
{
    global $conn;

    $media_id = filter_input(INPUT_POST, 'media_id', FILTER_VALIDATE_INT);
    if (!$media_id) {
        $_SESSION['error'] = 'Invalid media item';
        return;
    }

    // Verify media belongs to user
    $stmt = $conn->prepare("SELECT id FROM media WHERE id = ? AND user_id = ?");
    $stmt->execute([$media_id, $user_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Media item not found';
        return;
    }

    if (!isset($_FILES['media_file']) || $_FILES['media_file']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['error'] = 'File upload failed';
        return;
    }

    $file = $_FILES['media_file'];
    $max_size = 10 * 1024 * 1024; // 10MB
    $allowed_types = ['application/pdf', 'image/jpeg', 'image/png', 'text/plain'];

    if ($file['size'] > $max_size) {
        $_SESSION['error'] = 'File too large (max 10MB)';
        return;
    }

    if (!in_array($file['type'], $allowed_types)) {
        $_SESSION['error'] = 'Invalid file type (PDF, JPG, PNG, TXT only)';
        return;
    }

    $upload_dir = 'uploads/media/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    $file_ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $file_name = 'media_' . $media_id . '_' . uniqid() . '.' . $file_ext;
    $file_path = $upload_dir . $file_name;

    if (move_uploaded_file($file['tmp_name'], $file_path)) {
        // Save to database
        $stmt = $conn->prepare("INSERT INTO media_files 
            (media_id, file_name, original_name, file_path, file_type, file_size) 
            VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $media_id,
            $file_name,
            $file['name'],
            $file_path,
            $file['type'],
            $file['size']
        ]);

        $_SESSION['success'] = 'File uploaded successfully!';
    } else {
        $_SESSION['error'] = 'Failed to save file';
    }
}

// File deletion handling
function handleFileDelete($user_id)
{
    global $conn;

    $file_id = filter_input(INPUT_POST, 'file_id', FILTER_VALIDATE_INT);
    if (!$file_id) {
        $_SESSION['error'] = 'Invalid file';
        return;
    }

    // Get file info and verify media belongs to user
    $stmt = $conn->prepare("SELECT mf.* FROM media_files mf
        JOIN media m ON mf.media_id = m.id
        WHERE mf.id = ? AND m.user_id = ?");
    $stmt->execute([$file_id, $user_id]);
    $file = $stmt->fetch();

    if (!$file) {
        $_SESSION['error'] = 'File not found';
        return;
    }

    // Delete file from disk
    if (file_exists($file['file_path'])) {
        unlink($file['file_path']);
    }

    // Delete from database
    $stmt = $conn->prepare("DELETE FROM media_files WHERE id = ?");
    $stmt->execute([$file_id]);

    $_SESSION['success'] = 'File deleted successfully!';
}

// Get all media items for the user
$stmt = $conn->prepare("SELECT * FROM media WHERE user_id = ? ORDER BY next_review_date ASC");
$stmt->execute([$user_id]);
$media_items = $stmt->fetchAll();

// Get upcoming reviews (within next 3 days)
$upcoming_reviews = array_filter($media_items, function ($item) {
    return strtotime($item['next_review_date']) <= strtotime('+3 days');
});

// Get files for each media item
foreach ($media_items as &$item) {
    $stmt = $conn->prepare("SELECT * FROM media_files WHERE media_id = ?");
    $stmt->execute([$item['id']]);
    $item['files'] = $stmt->fetchAll();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Media Tracker | PacePilot</title>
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

        .media-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .media-card {
            background: white;
            border-radius: 15px;
            padding: 1.5rem;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
        }

        .media-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .media-card h3 {
            color: var(--oxford-blue);
            margin-bottom: 0.5rem;
        }

        .media-meta {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
            font-size: 0.85rem;
            color: var(--royal-blue);
        }

        .media-meta span {
            background: rgba(17, 34, 96, 0.1);
            padding: 0.25rem 0.5rem;
            border-radius: 20px;
        }

        .media-notes {
            margin: 1rem 0;
            color: #555;
            font-size: 0.9rem;
            line-height: 1.5;
        }

        .media-review {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px dashed var(--chellstone);
            font-size: 0.85rem;
        }

        .review-due {
            color: var(--wineberry);
            font-weight: 600;
        }

        .review-upcoming {
            color: var(--jungle-green);
        }

        .media-actions {
            display: flex;
            gap: 0.5rem;
            margin-top: 1rem;
            flex-wrap: wrap;
        }

        .media-actions .btn {
            padding: 0.5rem 1rem;
            font-size: 0.8rem;
        }

        .file-list {
            margin-top: 1rem;
        }

        .file-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem;
            border-radius: 5px;
            background: rgba(245, 240, 233, 0.5);
            margin-bottom: 0.5rem;
        }

        .file-item a {
            color: var(--royal-blue);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .file-item a:hover {
            text-decoration: underline;
        }

        .file-icon {
            color: var(--oxford-blue);
        }

        .file-actions {
            display: flex;
            gap: 0.5rem;
        }

        .file-upload-form {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px dashed var(--chellstone);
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

        /* Add to existing styles */
        .rating-container {
            display: flex;
            gap: 1rem;
            margin-top: 0.5rem;
            flex-wrap: wrap;
        }

        .rating-option {
            display: flex;
            flex-direction: column;
            align-items: center;
            cursor: pointer;
        }

        .rating-circle {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--quicksand);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            color: var(--oxford-blue);
            transition: all 0.3s ease;
        }

        .rating-option input {
            display: none;
        }

        .rating-option input:checked+.rating-circle {
            background: var(--oxford-blue);
            color: white;
            transform: scale(1.1);
        }

        .rating-label {
            font-size: 0.8rem;
            margin-top: 0.25rem;
            color: var(--royal-blue);
        }

        /* Style the file input container */
        .form-group input[type="file"] {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid var(--chellstone);
            border-radius: 10px;
            background-color: rgba(245, 240, 233, 0.7);
            font-family: 'Montserrat', sans-serif;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            cursor: pointer;
        }

        /* Style the file input on focus */
        .form-group input[type="file"]:focus {
            outline: none;
            border-color: var(--quicksand);
            box-shadow: 0 0 0 3px rgba(237, 197, 143, 0.2);
        }

        /* Custom file input styling */
        .file-input-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
            width: 100%;
        }

        .file-input-wrapper input[type="file"] {
            position: absolute;
            font-size: 100px;
            opacity: 0;
            right: 0;
            top: 0;
            cursor: pointer;
        }

        .file-input-button {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            background: var(--quicksand);
            color: var(--oxford-blue);
            border-radius: 30px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            border: none;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.9rem;
        }

        .file-input-button:hover {
            background: #e6b97e;
            transform: translateY(-2px);
        }

        .file-input-name {
            margin-left: 10px;
            font-size: 0.9rem;
            color: var(--royal-blue);
        }

        /* For showing the selected file name */
        .file-input-container {
            display: flex;
            align-items: center;
            margin-bottom: 0.5rem;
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
                <a href="habits.php"><i class="fas fa-calendar-check"></i> Habits</a>
                <a href="goals.php"><i class="fas fa-bullseye"></i> Goals</a>
                <a href="media.php" class="active"><i class="fas fa-book"></i> Media</a>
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
                <h3>Media Sections</h3>
                <ul class="settings-tabs">
                    <li><a href="#all-media" class="active"><i class="fas fa-book"></i> All Media</a></li>
                    <li><a href="#upcoming-reviews"><i class="fas fa-calendar-check"></i> Upcoming Reviews</a></li>
                    <li><a href="#add-media"><i class="fas fa-plus"></i> Add New Media</a></li>
                    <li><a href="#upload-documents"><i class="fas fa-file-upload"></i> Upload Documents</a></li>
                </ul>
            </div>

            <div class="settings-content">
                <!-- All Media Section -->
                <div id="all-media" class="settings-section active">
                    <h2>All Media Items</h2>
                    <?php if (empty($media_items)): ?>
                        <p style="text-align: center; margin: 2rem 0; color: var(--royal-blue);">
                            You haven't added any media items yet. Click "Add New Media" to get started.
                        </p>
                    <?php else: ?>
                        <div class="media-grid">
                            <?php foreach ($media_items as $item): ?>
                                <div class="media-card">
                                    <h3><?php echo htmlspecialchars($item['title']); ?></h3>
                                    <div class="media-meta">
                                        <span><?php echo htmlspecialchars(ucfirst($item['type'])); ?></span>
                                        <span>Priority: <?php echo htmlspecialchars($item['priority']); ?></span>
                                    </div>
                                    <?php if (!empty($item['notes'])): ?>
                                        <div class="media-notes">
                                            <?php echo nl2br(htmlspecialchars($item['notes'])); ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="media-review">
                                        <div>
                                            <i class="fas fa-calendar-check"></i>
                                            Next review: <?php echo date('M j, Y', strtotime($item['next_review_date'])); ?>
                                        </div>
                                        <div>Stage: <?php echo $item['review_stage']; ?></div>
                                        <?php if ($item['last_reviewed']): ?>
                                            <div>
                                                <i class="fas fa-history"></i>
                                                Last reviewed: <?php echo date('M j, Y', strtotime($item['last_reviewed'])); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- File attachments -->
                                    <?php if (!empty($item['files'])): ?>
                                        <div class="file-list">
                                            <h4>Attachments:</h4>
                                            <?php foreach ($item['files'] as $file): ?>
                                                <div class="file-item">
                                                    <a href="<?php echo htmlspecialchars($file['file_path']); ?>"
                                                        download="<?php echo htmlspecialchars($file['original_name']); ?>">
                                                        <i class="fas 
                                                            <?php
                                                            $file_type = strtolower($file['file_type']);
                                                            if (strpos($file_type, 'pdf') !== false)
                                                                echo 'fa-file-pdf';
                                                            elseif (strpos($file_type, 'image') !== false)
                                                                echo 'fa-file-image';
                                                            elseif (strpos($file_type, 'text') !== false)
                                                                echo 'fa-file-alt';
                                                            else
                                                                echo 'fa-file';
                                                            ?> 
                                                            file-icon"></i>
                                                        <?php echo htmlspecialchars($file['original_name']); ?>
                                                    </a>
                                                    <div class="file-actions">
                                                        <form method="POST" action="media.php" style="display: inline;">
                                                            <input type="hidden" name="action" value="delete_file">
                                                            <input type="hidden" name="file_id" value="<?php echo $file['id']; ?>">
                                                            <button type="submit" class="btn btn-secondary"
                                                                style="padding: 0.25rem 0.5rem; font-size: 0.7rem;">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>

                                    <!-- File upload form -->
                                    <div class="file-upload-form">
                                        <form method="POST" action="media.php" enctype="multipart/form-data">
                                            <input type="hidden" name="action" value="upload_file">
                                            <input type="hidden" name="media_id" value="<?php echo $item['id']; ?>">

                                            <div class="form-group">
                                                <label for="media-file-<?php echo $item['id']; ?>">Select File</label>
                                                <div class="file-input-container">
                                                    <div class="file-input-wrapper">
                                                        <button class="file-input-button" type="button">
                                                            <i class="fas fa-file-upload"></i> Choose File
                                                        </button>
                                                        <input type="file" id="media-file-<?php echo $item['id']; ?>"
                                                            name="media_file" required>
                                                    </div>
                                                    <span class="file-input-name" id="file-name-<?php echo $item['id']; ?>">No
                                                        file chosen</span>
                                                </div>
                                            </div>
                                        </form>
                                    </div>

                                    <div class="media-actions">
                                        <button class="btn btn-primary review-media-btn"
                                            data-media-id="<?php echo $item['id']; ?>"
                                            data-media-title="<?php echo htmlspecialchars($item['title']); ?>">
                                            <i class="fas fa-check-circle"></i> Review
                                        </button>
                                        <button class="btn btn-secondary edit-media-btn"
                                            data-media-id="<?php echo $item['id']; ?>"
                                            data-media-title="<?php echo htmlspecialchars($item['title']); ?>"
                                            data-media-type="<?php echo htmlspecialchars($item['type']); ?>"
                                            data-media-priority="<?php echo htmlspecialchars($item['priority']); ?>"
                                            data-media-notes="<?php echo htmlspecialchars($item['notes']); ?>">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <form method="POST" action="media.php" style="display: inline;"
                                            onsubmit="return confirm('Are you sure you want to delete this media item?');">
                                            <input type="hidden" name="action" value="delete_media">
                                            <input type="hidden" name="media_id" value="<?php echo $item['id']; ?>">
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

                <!-- Upcoming Reviews Section -->
                <div id="upcoming-reviews" class="settings-section">
                    <h2>Upcoming Reviews</h2>
                    <?php if (empty($upcoming_reviews)): ?>
                        <p style="text-align: center; margin: 2rem 0; color: var(--royal-blue);">
                            No upcoming reviews in the next 3 days.
                        </p>
                    <?php else: ?>
                        <div class="media-grid">
                            <?php foreach ($upcoming_reviews as $item): ?>
                                <div class="media-card">
                                    <h3><?php echo htmlspecialchars($item['title']); ?></h3>
                                    <div class="media-meta">
                                        <span><?php echo htmlspecialchars(ucfirst($item['type'])); ?></span>
                                        <span>Priority: <?php echo htmlspecialchars($item['priority']); ?></span>
                                    </div>
                                    <?php if (!empty($item['notes'])): ?>
                                        <div class="media-notes">
                                            <?php echo nl2br(htmlspecialchars($item['notes'])); ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="media-review">
                                        <div
                                            class="<?php echo date('Y-m-d') >= $item['next_review_date'] ? 'review-due' : 'review-upcoming'; ?>">
                                            <i class="fas fa-calendar-check"></i>
                                            Review
                                            <?php echo date('Y-m-d') >= $item['next_review_date'] ? 'due' : 'scheduled'; ?>:
                                            <?php echo date('M j, Y', strtotime($item['next_review_date'])); ?>
                                        </div>
                                        <div>Stage: <?php echo $item['review_stage']; ?></div>
                                    </div>
                                    <div class="media-actions">
                                        <button class="btn btn-primary review-media-btn"
                                            data-media-id="<?php echo $item['id']; ?>"
                                            data-media-title="<?php echo htmlspecialchars($item['title']); ?>">
                                            <i class="fas fa-check-circle"></i> Complete Review
                                        </button>
                                        <button class="btn btn-secondary edit-media-btn"
                                            data-media-id="<?php echo $item['id']; ?>"
                                            data-media-title="<?php echo htmlspecialchars($item['title']); ?>"
                                            data-media-type="<?php echo htmlspecialchars($item['type']); ?>"
                                            data-media-priority="<?php echo htmlspecialchars($item['priority']); ?>"
                                            data-media-notes="<?php echo htmlspecialchars($item['notes']); ?>">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Add Media Section -->
                <div id="add-media" class="settings-section">
                    <h2>Add New Media</h2>
                    <form method="POST" action="media.php">
                        <input type="hidden" name="action" value="add_media">

                        <div class="form-group">
                            <label for="title">Title</label>
                            <div class="input-with-icon">
                                <i class="fas fa-heading input-icon"></i>
                                <input type="text" id="title" name="title" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="type">Type</label>
                            <div class="input-with-icon">
                                <i class="fas fa-tag input-icon"></i>
                                <select id="type" name="type" required>
                                    <option value="">Select type</option>
                                    <option value="book">Book</option>
                                    <option value="article">Article</option>
                                    <option value="video">Video</option>
                                    <option value="podcast">Podcast</option>
                                    <option value="course">Course</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="priority">Priority</label>
                            <div class="input-with-icon">
                                <i class="fas fa-exclamation input-icon"></i>
                                <select id="priority" name="priority" required>
                                    <option value="low">Low</option>
                                    <option value="medium" selected>Medium</option>
                                    <option value="high">High</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="notes">Notes</label>
                            <textarea id="notes" name="notes"></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary">Add Media</button>
                    </form>
                </div>

                <!-- Upload Documents Section -->
                <div id="upload-documents" class="settings-section">
                    <h2>Upload Documents</h2>
                    <div class="form-group">
                        <p>Upload documents to associate with your media items. Supported formats: PDF, JPG, PNG, TXT
                            (max 10MB).</p>
                    </div>

                    <form method="POST" action="media.php" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="upload_file">

                        <div class="form-group">
                            <label for="document-media-id">Select Media Item</label>
                            <div class="input-with-icon">
                                <i class="fas fa-book input-icon"></i>
                                <select id="document-media-id" name="media_id" required>
                                    <option value="">Select media item</option>
                                    <?php foreach ($media_items as $item): ?>
                                        <option value="<?php echo $item['id']; ?>">
                                            <?php echo htmlspecialchars($item['title']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="media-file">Select File</label>
                            <div class="file-input-container">
                                <div class="file-input-wrapper">
                                    <button class="file-input-button">
                                        <i class="fas fa-file-upload"></i> Choose File
                                    </button>
                                    <input type="file" id="media-file" name="media_file" required>
                                </div>
                                <span class="file-input-name" id="file-name">No file chosen</span>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-upload"></i> Upload Document
                        </button>
                    </form>

                    <?php if (!empty($media_items)): ?>
                        <div class="form-group" style="margin-top: 2rem;">
                            <h3>Recent Uploads</h3>
                            <div class="file-list">
                                <?php
                                // Get all files for the user
                                $stmt = $conn->prepare("SELECT mf.*, m.title as media_title 
                    FROM media_files mf
                    JOIN media m ON mf.media_id = m.id
                    WHERE m.user_id = ?
                    ORDER BY mf.id DESC
                    LIMIT 5");
                                $stmt->execute([$user_id]);
                                $recent_files = $stmt->fetchAll();

                                if (empty($recent_files)): ?>
                                    <p>No recent uploads</p>
                                <?php else: ?>
                                    <?php foreach ($recent_files as $file): ?>
                                        <div class="file-item">
                                            <a href="<?php echo htmlspecialchars($file['file_path']); ?>"
                                                download="<?php echo htmlspecialchars($file['original_name']); ?>">
                                                <i class="fas 
                                    <?php
                                    $file_type = strtolower($file['file_type']);
                                    if (strpos($file_type, 'pdf') !== false)
                                        echo 'fa-file-pdf';
                                    elseif (strpos($file_type, 'image') !== false)
                                        echo 'fa-file-image';
                                    elseif (strpos($file_type, 'text') !== false)
                                        echo 'fa-file-alt';
                                    else
                                        echo 'fa-file';
                                    ?> 
                                    file-icon"></i>
                                                <?php echo htmlspecialchars($file['original_name']); ?>
                                                <small>(<?php echo htmlspecialchars($file['media_title']); ?>)</small>
                                            </a>
                                            <div class="file-actions">
                                                <form method="POST" action="media.php" style="display: inline;">
                                                    <input type="hidden" name="action" value="delete_file">
                                                    <input type="hidden" name="file_id" value="<?php echo $file['id']; ?>">
                                                    <button type="submit" class="btn btn-secondary"
                                                        style="padding: 0.25rem 0.5rem; font-size: 0.7rem;"
                                                        onclick="return confirm('Are you sure you want to delete this file?');">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Media Modal -->
    <div class="modal" id="edit-media-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Edit Media</h2>
                <button class="close-modal">&times;</button>
            </div>
            <form method="POST" action="media.php">
                <input type="hidden" name="action" value="update_media">
                <input type="hidden" id="edit-media-id" name="media_id">

                <div class="form-group">
                    <label for="edit-title">Title</label>
                    <div class="input-with-icon">
                        <i class="fas fa-heading input-icon"></i>
                        <input type="text" id="edit-title" name="title" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit-type">Type</label>
                    <div class="input-with-icon">
                        <i class="fas fa-tag input-icon"></i>
                        <select id="edit-type" name="type" required>
                            <option value="book">Book</option>
                            <option value="article">Article</option>
                            <option value="video">Video</option>
                            <option value="podcast">Podcast</option>
                            <option value="course">Course</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit-priority">Priority</label>
                    <div class="input-with-icon">
                        <i class="fas fa-exclamation input-icon"></i>
                        <select id="edit-priority" name="priority" required>
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit-notes">Notes</label>
                    <textarea id="edit-notes" name="notes"></textarea>
                </div>

                <button type="submit" class="btn btn-primary">Update Media</button>
            </form>
        </div>
    </div>

    <!-- Review Media Modal -->
    <div class="modal" id="review-media-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Complete Review</h2>
                <button class="close-modal">&times;</button>
            </div>
            <form method="POST" action="media.php">
                <input type="hidden" name="action" value="complete_review">
                <input type="hidden" id="review-media-id" name="media_id">

                <div class="form-group">
                    <label>Media Title</label>
                    <div style="padding: 0.75rem 0; font-weight: 500;" id="review-media-title"></div>
                </div>

                <div class="form-group">
                    <label for="retention_score">Retention Score</label>
                    <p style="margin-bottom: 0.5rem; font-size: 0.9rem; color: #555;">
                        How well do you remember this content?
                    </p>
                    <div class="rating-container">
                        <label class="rating-option">
                            <input type="radio" name="retention_score" value="1" required>
                            <div class="rating-circle">1</div>
                            <span class="rating-label">Poor</span>
                        </label>
                        <label class="rating-option">
                            <input type="radio" name="retention_score" value="2">
                            <div class="rating-circle">2</div>
                            <span class="rating-label">Fair</span>
                        </label>
                        <label class="rating-option">
                            <input type="radio" name="retention_score" value="3">
                            <div class="rating-circle">3</div>
                            <span class="rating-label">Good</span>
                        </label>
                        <label class="rating-option">
                            <input type="radio" name="retention_score" value="4">
                            <div class="rating-circle">4</div>
                            <span class="rating-label">Very Good</span>
                        </label>
                        <label class="rating-option">
                            <input type="radio" name="retention_score" value="5">
                            <div class="rating-circle">5</div>
                            <span class="rating-label">Excellent</span>
                        </label>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Complete Review</button>
            </form>
        </div>
    </div>

    <script>
        // Tab switching
        document.querySelectorAll('.settings-tabs a').forEach(tab => {
            tab.addEventListener('click', function (e) {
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

        document.querySelectorAll('input[type="file"]').forEach(input => {
            input.addEventListener('change', function (e) {
                const fileName = e.target.files[0] ? e.target.files[0].name : 'No file chosen';
                const id = this.id.replace('media-file-', '');
                document.getElementById('file-name-' + id).textContent = fileName;
            });
        });

        // Modal functionality
        const editMediaModal = document.getElementById('edit-media-modal');
        const reviewMediaModal = document.getElementById('review-media-modal');
        const closeModalBtns = document.querySelectorAll('.close-modal');

        // Show edit media modal
        document.querySelectorAll('.edit-media-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.getElementById('edit-media-id').value = btn.dataset.mediaId;
                document.getElementById('edit-title').value = btn.dataset.mediaTitle;
                document.getElementById('edit-type').value = btn.dataset.mediaType;
                document.getElementById('edit-priority').value = btn.dataset.mediaPriority;
                document.getElementById('edit-notes').value = btn.dataset.mediaNotes;
                editMediaModal.style.display = 'flex';
            });
        });

        // Show selected file name
        document.getElementById('media-file').addEventListener('change', function (e) {
            const fileName = e.target.files[0] ? e.target.files[0].name : 'No file chosen';
            document.getElementById('file-name').textContent = fileName;
        });

        // Show review media modal
        document.querySelectorAll('.review-media-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.getElementById('review-media-id').value = btn.dataset.mediaId;
                document.getElementById('review-media-title').textContent = btn.dataset.mediaTitle;
                reviewMediaModal.style.display = 'flex';
            });
        });

        // Close modals
        closeModalBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                editMediaModal.style.display = 'none';
                reviewMediaModal.style.display = 'none';
            });
        });

        // Close modal when clicking outside
        window.addEventListener('click', (e) => {
            if (e.target === editMediaModal) {
                editMediaModal.style.display = 'none';
            }
            if (e.target === reviewMediaModal) {
                reviewMediaModal.style.display = 'none';
            }
        });
    </script>
</body>

</html>