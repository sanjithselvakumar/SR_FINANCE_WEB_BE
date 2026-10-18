<?php
// api/get/profile.php - Get Logged-in User Profile

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);

json_response(true, 'Profile retrieved successfully', format_user_data($user));
