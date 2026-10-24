<?php
// config/db.php - Central MySQL PDO Connection
date_default_timezone_set('Asia/Kolkata');

// 1. Load custom/live configuration if db_config.php exists
if (file_exists(__DIR__ . '/db_config.php')) {
    require_once __DIR__ . '/db_config.php';
}

// 2. Resolve database credentials
if (defined('DB_HOST')) {
    // Custom/Hosting credentials explicitly defined via db_config.php
    $db_host = DB_HOST;
    $db_port = defined('DB_PORT') ? DB_PORT : '3306';
    $db_name = DB_NAME;
    $db_user = DB_USER;
    $db_pass = DB_PASSWORD;
} else {
    // Check if running on live hosting domain (e.g. InfinityFree)
    $serverHost = strtolower($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? '');
    
    // Check if host is local development (including local tunnels)
    $isLocal = empty($serverHost) 
        || strpos($serverHost, 'localhost') !== false 
        || strpos($serverHost, '127.0.0.1') !== false
        || strpos($serverHost, '::1') !== false
        || strpos($serverHost, 'trycloudflare.com') !== false
        || strpos($serverHost, 'loca.lt') !== false
        || strpos($serverHost, 'ngrok') !== false
        || preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)/', $serverHost);

    if (!$isLocal || strpos($serverHost, 'infinityfree') !== false || strpos($serverHost, 'epizy') !== false || strpos($serverHost, 'rf.gd') !== false || strpos($serverHost, 'great-site') !== false) {
        // InfinityFree Live Hosting credentials
        $db_host = 'sql310.infinityfree.com';
        $db_port = '3306';
        $db_name = 'if0_42730389_sr_finance';
        $db_user = 'if0_42730389';
        $db_pass = 'SRfinance1029';
    } else {
        // Standard Localhost (XAMPP default)
        $db_host = 'localhost';
        $db_port = '3306';
        $db_name = 'sr_finance';
        $db_user = 'root';
        $db_pass = '';
    }
}

// 3. Connect via PDO with automatic local fallback (localhost <-> 127.0.0.1)
try {
    $dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset=utf8mb4";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    try {
        $pdo->exec("SET time_zone = '+05:30'");
    } catch (Throwable $tzEx) {
        // Gracefully ignore if hosting environment restricts time_zone
    }
} catch (PDOException $e) {
    // Fallback retry for local development socket differences
    if ($db_host === 'localhost' || $db_host === '127.0.0.1') {
        try {
            $fallbackHost = ($db_host === 'localhost') ? '127.0.0.1' : 'localhost';
            $dsn = "mysql:host={$fallbackHost};port={$db_port};dbname={$db_name};charset=utf8mb4";
            $pdo = new PDO($dsn, $db_user, $db_pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            try {
                $pdo->exec("SET time_zone = '+05:30'");
            } catch (Throwable $tzEx) {
                // Gracefully ignore if hosting environment restricts time_zone
            }
        } catch (PDOException $ex) {
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Database connection failed: ' . $ex->getMessage()
            ]);
            exit;
        }
    } else {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'Database connection failed: ' . $e->getMessage()
        ]);
        exit;
    }
}



