<?php
// api/post/change_password.php - User Password Update

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$input = get_json_input();
$currentPassword = $input['currentPassword'] ?? $input['current_password'] ?? '';
$newPassword = $input['newPassword'] ?? $input['new_password'] ?? '';
$confirmPassword = $input['confirmPassword'] ?? $input['confirm_password'] ?? '';

if ($currentPassword === '' || $newPassword === '') {
    json_response(false, 'Current password and new password are required.', null, 400);
}

if (strlen($newPassword) < 6) {
    json_response(false, 'New password must be at least 6 characters long.', null, 422);
}

if ($confirmPassword !== '' && $newPassword !== $confirmPassword) {
    json_response(false, 'New password and confirmation password do not match.', null, 422);
}

// Find user via session or identifier fallback
$user = get_authenticated_user($pdo);
if (!$user) {
    $identifier = trim($input['identifier'] ?? $input['email'] ?? $input['employeeId'] ?? '');
    $userId = $input['userId'] ?? $input['id'] ?? null;
    
    if ($userId) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();
    } elseif ($identifier !== '') {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE (LOWER(employee_id) = LOWER(:id1) OR LOWER(email) = LOWER(:id2)) LIMIT 1");
        $stmt->execute(['id1' => $identifier, 'id2' => $identifier]);
        $user = $stmt->fetch();
    }
}

if (!$user) {
    json_response(false, 'Unauthorized. Please login again to change your password.', null, 401);
}

// Fetch user's current password from database
$stmt = $pdo->prepare("SELECT id, password, name, email, employee_id FROM users WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $user['id']]);
$userRecord = $stmt->fetch();

if (!$userRecord) {
    json_response(false, 'User record not found in database.', null, 404);
}

// Verify current password against database
$isValid = false;
if ($currentPassword === $userRecord['password']) {
    $isValid = true;
} elseif (password_verify($currentPassword, $userRecord['password'])) {
    $isValid = true;
}

if (!$isValid) {
    json_response(false, 'Current password is incorrect.', null, 400);
}

if ($currentPassword === $newPassword) {
    json_response(false, 'New password cannot be the same as current password.', null, 400);
}

// Update password in database
$upd = $pdo->prepare("UPDATE users SET password = :new_pass, updated_at = NOW() WHERE id = :id");
$upd->execute([
    'new_pass' => $newPassword,
    'id' => $user['id']
]);

json_response(true, 'Password changed successfully!');
