<?php
// router.php - Central Router for PHP Built-in Web Server

// Enable error logging for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// Handle static files if directly requested
$filePath = __DIR__ . $uri;
if ($uri !== '/' && file_exists($filePath) && !is_dir($filePath)) {
    return false;
}

// Global CORS handling for all requests
require_once __DIR__ . '/config/cors.php';

// Normalize route path:
// Handles: /api/v1/customers, /api/customers, /api/v1/get/customers.php, /api/post/customers.php, /customers
$path = preg_replace('/^.*\/api(\/v1)?\//i', '', $uri);
$path = trim($path, '/');
// Strip get/ or post/ prefix if present
$path = preg_replace('/^(get|post)\//i', '', $path);
// Strip .php extension if present
$path = preg_replace('/\.php$/i', '', $path);
$path = str_replace('-', '_', $path); // convert change-requests -> change_requests

if ($path === '') {
    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'online',
        'service' => 'SR Finance REST API',
        'version' => '1.0.0'
    ]);
    exit;
}

// Mapping endpoints to PHP scripts
$methodDir = ($method === 'POST' || $method === 'PUT' || $method === 'DELETE') ? 'post' : 'get';
$targetFile = __DIR__ . "/api/{$methodDir}/{$path}.php";

// Special mappings
if ($path === 'approve_request') {
    $targetFile = __DIR__ . '/api/post/approve_request.php';
} elseif ($path === 'reject_request') {
    $targetFile = __DIR__ . '/api/post/reject_request.php';
} elseif ($path === 'logout') {
    $targetFile = __DIR__ . '/api/post/logout.php';
} elseif ($path === 'app/download' || $path === 'app_download') {
    $targetFile = __DIR__ . '/api/get/app.php';
}

if (file_exists($targetFile)) {
    require $targetFile;
    exit;
}

// 404 Not Found fallback
http_response_code(404);
header('Content-Type: application/json');
echo json_encode([
    'success' => false,
    'message' => "Endpoint not found: [{$method}] {$uri}"
]);
exit;
