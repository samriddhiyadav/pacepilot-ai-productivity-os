<?php
/**
 * PacePilot Configuration File
 */

$envFile = __DIR__ . '/.env';
if (file_exists($envFile)) {
    $env = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if (is_array($env)) {
        foreach ($env as $key => $value) {
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
}

$appEnv = $_ENV['APP_ENV'] ?? 'production';
if ($appEnv === 'development') {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(0);
}

ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? '1' : '0');
ini_set('session.use_strict_mode', '1');

date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'UTC');

define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
define('DB_NAME', $_ENV['DB_NAME'] ?? 'pacepilot');
define('DB_USER', $_ENV['DB_USER'] ?? 'root');
define('DB_PASS', $_ENV['DB_PASS'] ?? '');
define('DB_CHARSET', 'utf8mb4');

define('HF_API_KEY', $_ENV['HF_API_KEY'] ?? '');
define('HF_TASK_MODEL', $_ENV['HF_TASK_MODEL'] ?? 'distilbert-base-uncased');
define('HF_SENTIMENT_MODEL', $_ENV['HF_SENTIMENT_MODEL'] ?? 'finiteautomata/bertweet-base-sentiment-analysis');

define('APP_ROOT', __DIR__);
define('AI_SCRIPTS_PATH', APP_ROOT . DIRECTORY_SEPARATOR . 'ai_integration' . DIRECTORY_SEPARATOR);
define('PYTHON_BIN', $_ENV['PYTHON_BIN'] ?? 'python');

define('PEPPER', $_ENV['APP_PEPPER'] ?? 'replace_me');
define('CSRF_TOKEN_NAME', 'csrf_token');
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 15 * 60);

function getDBConnection() {
    static $conn = null;

    if ($conn === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_PERSISTENT         => false,
            ];

            $conn = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());
            die('Database connection error. Please try again later.');
        }
    }

    return $conn;
}

function callPythonScript($scriptName, $inputData) {
    $scriptPath = AI_SCRIPTS_PATH . $scriptName;

    if (!file_exists($scriptPath)) {
        error_log("AI script not found: {$scriptPath}");
        return ['status' => 'error', 'error' => 'Script not found'];
    }

    $tempFile = tempnam(sys_get_temp_dir(), 'pyinput');
    if ($tempFile === false) {
        error_log('Failed to create temp file');
        return ['status' => 'error', 'error' => 'Failed to create temp file'];
    }

    $jsonInput = json_encode($inputData, JSON_UNESCAPED_SLASHES);
    if (file_put_contents($tempFile, $jsonInput) === false) {
        error_log('Failed to write to temp file');
        unlink($tempFile);
        return ['status' => 'error', 'error' => 'Failed to write input data'];
    }

    $pythonPath = PYTHON_BIN;
    $command = escapeshellcmd("{$pythonPath} \"{$scriptPath}\" \"{$tempFile}\" 2>&1");

    try {
        $output = shell_exec($command);
        unlink($tempFile);

        if (empty($output)) {
            error_log('Empty output from script');
            return ['status' => 'error', 'error' => 'Empty script output'];
        }

        $jsonStart = strpos($output, '{');
        $jsonEnd = strrpos($output, '}');

        if ($jsonStart === false || $jsonEnd === false) {
            error_log('No JSON found in output: ' . $output);
            return [
                'status' => 'error',
                'error' => 'No valid JSON response',
                'raw_output' => $output,
            ];
        }

        $jsonString = substr($output, $jsonStart, $jsonEnd - $jsonStart + 1);
        $result = json_decode($jsonString, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log('JSON decode error: ' . json_last_error_msg());
            return [
                'status' => 'error',
                'error' => 'Invalid JSON response',
                'raw_output' => $output,
            ];
        }

        return $result;
    } catch (Exception $e) {
        if (file_exists($tempFile)) {
            unlink($tempFile);
        }
        error_log('Script execution error: ' . $e->getMessage());
        return ['status' => 'error', 'error' => 'AI script execution failed'];
    }
}

function generateCSRFToken() {
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

function validateCSRFToken($token) {
    return isset($_SESSION[CSRF_TOKEN_NAME]) && hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
}

function secureSessionStart() {
    if (session_status() === PHP_SESSION_NONE) {
        session_name('PacePilot_Session');

        $sessionPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pacepilot_sessions';
        if (!file_exists($sessionPath)) {
            mkdir($sessionPath, 0700, true);
        }
        ini_set('session.save_path', $sessionPath);

        session_start();

        if (!isset($_SESSION['created'])) {
            $_SESSION['created'] = time();
        } elseif (time() - $_SESSION['created'] > 1800) {
            session_regenerate_id(true);
            $_SESSION['created'] = time();
        }
    }
}

secureSessionStart();
?>
