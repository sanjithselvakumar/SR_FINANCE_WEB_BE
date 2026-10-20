<?php
// modules/post.php - Shared backend helper functions
date_default_timezone_set('Asia/Kolkata');

function json_response($success, $message, $data = null, $code = 200) {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json');
    }
    $response = [
        'success' => (bool)$success,
        'message' => $message
    ];
    if ($data !== null) {
        $response['data'] = $data;
    }
    echo json_encode($response);
    exit;
}

function get_json_input() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (is_array($data)) {
        return array_merge($_POST, $data);
    }
    return $_POST;
}

function start_backend_session() {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        $sessionId = null;
        if (!empty($_SERVER['HTTP_X_SESSION_ID'])) {
            $sessionId = trim($_SERVER['HTTP_X_SESSION_ID']);
        } elseif (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
            if (preg_match('/Bearer\s+(\S+)/i', $_SERVER['HTTP_AUTHORIZATION'], $matches)) {
                $sessionId = $matches[1];
            }
        }
        if ($sessionId && preg_match('/^[a-zA-Z0-9,-]{8,128}$/', $sessionId)) {
            session_id($sessionId);
        }
        session_start();
    }
}

function get_authenticated_user($pdo) {
    start_backend_session();
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT u.id, u.employee_id, u.name, u.email, u.phone, u.avatar, u.role, u.division_id, u.status, d.name AS division_name 
        FROM users u 
        LEFT JOIN divisions d ON u.division_id = d.id 
        WHERE u.id = :id AND u.status = 'Active' 
        LIMIT 1
    ");
    $stmt->execute(['id' => $_SESSION['user_id']]);
    $user = $stmt->fetch();

    return $user ?: null;
}

function require_auth($pdo) {
    $user = get_authenticated_user($pdo);
    if (!$user) {
        json_response(false, 'Unauthorized', null, 401);
    }
    return $user;
}

function require_admin($user) {
    if (!$user || strtolower(trim($user['role'] ?? '')) !== 'admin') {
        json_response(false, 'Forbidden - Admin privileges required', null, 403);
    }
}

function format_user_data($user) {
    if (!$user) return null;
    return [
        'id' => (int)$user['id'],
        'employeeId' => $user['employee_id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'phone' => $user['phone'] ?? '',
        'mobile' => $user['phone'] ?? '',
        'avatar' => $user['avatar'] ?? null,
        'photo' => $user['avatar'] ?? null,
        'role' => strtolower($user['role']),
        'divisionId' => $user['division_id'] ? (int)$user['division_id'] : null,
        'divisionName' => $user['division_name'] ?? ($user['division_id'] ? "Division {$user['division_id']}" : 'All Divisions'),
        'status' => $user['status']
    ];
}

function generate_collection_id($pdo) {
    $stmt = $pdo->query("SELECT MAX(id) as max_id FROM collections");
    $row = $stmt->fetch();
    $next = ($row['max_id'] ? (int)$row['max_id'] : 0) + 1;
    return sprintf("COL%03d", $next);
}

function generate_receipt_number($pdo) {
    $stmt = $pdo->query("SELECT MAX(id) as max_id FROM collections");
    $row = $stmt->fetch();
    $next = ($row['max_id'] ? (int)$row['max_id'] : 0) + 1;
    return sprintf("SRF-REC-%04d", $next);
}
