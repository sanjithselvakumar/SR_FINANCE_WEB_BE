<?php
// api/post/login.php - User Login Authentication

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$input = get_json_input();
$identifier = trim($input['identifier'] ?? $input['username'] ?? $input['email'] ?? '');
$password = $input['password'] ?? '';

if ($identifier === '' || $password === '') {
    json_response(false, 'Please provide employee ID/email and password', null, 400);
}

$stmt = $pdo->prepare("
    SELECT u.*, d.name AS division_name
    FROM users u
    LEFT JOIN divisions d ON u.division_id = d.id
    WHERE (LOWER(u.employee_id) = LOWER(:id1) OR LOWER(u.email) = LOWER(:id2))
    LIMIT 1
");
$stmt->execute(['id1' => $identifier, 'id2' => $identifier]);
$user = $stmt->fetch();

if (!$user) {
    json_response(false, 'Invalid credentials', null, 401);
}

if ($user['status'] === 'Inactive') {
    json_response(false, 'Account is inactive. Please contact system administrator.', null, 403);
}

// Compare plain-text password as explicitly mandated by project specification
if ($password !== $user['password']) {
    json_response(false, 'Invalid credentials', null, 401);
}

// Initialize session
start_backend_session();
$_SESSION['user_id'] = $user['id'];
$sessionId = session_id();

json_response(true, 'Login successful', [
    'user' => format_user_data($user),
    'sessionId' => $sessionId
]);
