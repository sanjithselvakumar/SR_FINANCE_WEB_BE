<?php
// api/post/profile.php - Update Current Authenticated User Profile

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);

$input = get_json_input();
$name = trim($input['name'] ?? '');
$email = trim($input['email'] ?? '');
$phone = trim($input['phone'] ?? $input['mobile'] ?? '');

if ($name === '') {
    json_response(false, 'Name is required', null, 422);
}

if ($email === '') {
    json_response(false, 'Email is required', null, 422);
}

// Check email uniqueness if email has changed
if (strtolower($email) !== strtolower($user['email'])) {
    $emailStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:email) AND id != :id LIMIT 1");
    $emailStmt->execute(['email' => $email, 'id' => $user['id']]);
    if ($emailStmt->fetch()) {
        json_response(false, 'Email address is already in use by another account', null, 409);
    }
}

// Update user in database
$updateStmt = $pdo->prepare("
    UPDATE users 
    SET name = :name, email = :email, phone = :phone, updated_at = NOW() 
    WHERE id = :id
");
$updateStmt->execute([
    'name' => $name,
    'email' => $email,
    'phone' => $phone,
    'id' => $user['id']
]);

// Fetch updated record with division name
$fetchStmt = $pdo->prepare("
    SELECT u.id, u.employee_id, u.name, u.email, u.phone, u.role, u.division_id, u.status, d.name AS division_name 
    FROM users u 
    LEFT JOIN divisions d ON u.division_id = d.id 
    WHERE u.id = :id 
    LIMIT 1
");
$fetchStmt->execute(['id' => $user['id']]);
$updatedUser = $fetchStmt->fetch();

json_response(true, 'Profile updated successfully', format_user_data($updatedUser));
