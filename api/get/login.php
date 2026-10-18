<?php
// api/get/login.php - Check active session status

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = get_authenticated_user($pdo);

if ($user) {
    json_response(true, 'Authenticated', [
        'user' => format_user_data($user)
    ]);
} else {
    json_response(false, 'Not authenticated', null, 401);
}
