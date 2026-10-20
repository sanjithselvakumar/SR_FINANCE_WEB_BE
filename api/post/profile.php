<?php
// api/post/profile.php - Update Current Authenticated User Profile

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);

$input = get_json_input();
$name = isset($input['name']) ? trim($input['name']) : $user['name'];
$email = isset($input['email']) ? trim($input['email']) : $user['email'];
$phone = isset($input['phone']) ? trim($input['phone']) : (isset($input['mobile']) ? trim($input['mobile']) : ($user['phone'] ?? ''));
$avatar = array_key_exists('avatar', $input) ? $input['avatar'] : (array_key_exists('photo', $input) ? $input['photo'] : ($user['avatar'] ?? null));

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

// Ensure uploads/avatars directory exists
$uploadDir = __DIR__ . '/../../uploads/avatars';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}

// If avatar is a base64 data URI, also backup as physical file
if (!empty($avatar) && preg_match('/^data:image\/(\w+);base64,/', $avatar, $typeMatches)) {
    $imgType = strtolower($typeMatches[1]);
    if (in_array($imgType, ['jpeg', 'jpg', 'png', 'webp', 'gif'])) {
        $base64Data = substr($avatar, strpos($avatar, ',') + 1);
        $decodedData = base64_decode($base64Data);
        if ($decodedData !== false) {
            $filePath = $uploadDir . '/user_' . (int)$user['id'] . '.' . ($imgType === 'jpeg' ? 'jpg' : $imgType);
            @file_put_contents($filePath, $decodedData);
        }
    }
}

try {
    // Update user in database permanently
    $updateStmt = $pdo->prepare("
        UPDATE users 
        SET name = :name, email = :email, phone = :phone, avatar = :avatar, updated_at = NOW() 
        WHERE id = :id
    ");
    $updateStmt->execute([
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'avatar' => $avatar,
        'id' => $user['id']
    ]);

    // Fetch updated record with division name
    $fetchStmt = $pdo->prepare("
        SELECT u.id, u.employee_id, u.name, u.email, u.phone, u.avatar, u.role, u.division_id, u.status, d.name AS division_name 
        FROM users u 
        LEFT JOIN divisions d ON u.division_id = d.id 
        WHERE u.id = :id 
        LIMIT 1
    ");
    $fetchStmt->execute(['id' => $user['id']]);
    $updatedUser = $fetchStmt->fetch();

    json_response(true, 'Profile updated successfully', format_user_data($updatedUser));
} catch (PDOException $e) {
    error_log("Profile update error: " . $e->getMessage());
    json_response(false, 'Failed to update profile in database: ' . $e->getMessage(), null, 500);
}
