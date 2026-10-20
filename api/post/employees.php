<?php
// api/post/employees.php - Employee Creation, Update & Deactivation (Admin Only)

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);
require_admin($user);

$input = get_json_input();
$action = strtolower($input['action'] ?? '');

$id = $input['id'] ?? null;
$employeeId = trim($input['employeeId'] ?? $input['employee_id'] ?? $input['username'] ?? '');
$name = trim($input['name'] ?? '');
$email = trim($input['email'] ?? '');
$phone = trim($input['phone'] ?? $input['mobile'] ?? '');
$password = $input['password'] ?? '';
$avatar = array_key_exists('avatar', $input) ? $input['avatar'] : (array_key_exists('photo', $input) ? $input['photo'] : null);

// Robust division parsing (accepts 1, 2, 'DIV1', 'DIV2')
$divisionInput = $input['divisionId'] ?? $input['division_id'] ?? $input['division'] ?? null;
if ($divisionInput === 'DIV2' || $divisionInput === 2 || $divisionInput === '2') {
    $divisionId = 2;
} elseif ($divisionInput === 'DIV1' || $divisionInput === 1 || $divisionInput === '1') {
    $divisionId = 1;
} else {
    $divisionId = (int)$divisionInput ?: 1;
}

$status = ucfirst(strtolower($input['status'] ?? 'Active'));

// 1. HARD DELETE ACTION (Permanent Delete from DB)
if ($action === 'delete') {
    if (!$id && !$employeeId) {
        json_response(false, 'Employee ID is required for deletion', null, 400);
    }

    $findStmt = $pdo->prepare("SELECT id, employee_id, name, role FROM users WHERE (id = :id OR employee_id = :emp_code) LIMIT 1");
    $findStmt->execute(['id' => $id, 'emp_code' => $employeeId]);
    $target = $findStmt->fetch();

    if (!$target) {
        json_response(false, 'Employee not found', null, 404);
    }

    if ($target['role'] !== 'employee') {
        json_response(false, 'Cannot delete admin account', null, 403);
    }

    $targetId = (int)$target['id'];

    // 1. Unassign customers from this employee
    $pdo->prepare("UPDATE customers SET assigned_employee_id = NULL WHERE assigned_employee_id = :id")->execute(['id' => $targetId]);

    // 2. Reassign collections to admin (ID 1) to preserve financial history and satisfy foreign key constraints
    $adminStmt = $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1");
    $adminId = (int)($adminStmt->fetchColumn() ?: 1);
    $pdo->prepare("UPDATE collections SET employee_id = :admin_id WHERE employee_id = :id")->execute(['admin_id' => $adminId, 'id' => $targetId]);

    // 3. Clean up change requests
    $pdo->prepare("DELETE FROM change_requests WHERE requested_by = :id1 OR reviewed_by = :id2")->execute(['id1' => $targetId, 'id2' => $targetId]);

    // 4. Permanently delete employee from users table
    $delStmt = $pdo->prepare("DELETE FROM users WHERE id = :id AND role = 'employee'");
    $delStmt->execute(['id' => $targetId]);

    json_response(true, "Employee '{$target['name']}' ({$target['employee_id']}) permanently deleted from database successfully");
}

// 2. DEACTIVATE ACTION
if ($action === 'deactivate' || ($action === '' && $status === 'Inactive' && $id)) {
    if (!$id && !$employeeId) {
        json_response(false, 'Employee ID is required for deactivation', null, 400);
    }
    $stmt = $pdo->prepare("UPDATE users SET status = 'Inactive', updated_at = NOW() WHERE (id = :id OR employee_id = :emp_code) AND role = 'employee'");
    $stmt->execute(['id' => $id, 'emp_code' => $employeeId]);
    
    json_response(true, 'Employee deactivated successfully');
}

// Auto-generate email if omitted (as the form indicates Email Address is optional)
if ($email === '') {
    $cleanCode = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $employeeId));
    $email = ($cleanCode !== '' ? $cleanCode : 'emp_' . time()) . '@srfinance.com';
}

// 2. CREATE OR UPDATE VALIDATIONS
if ($name === '' || $employeeId === '' || !$divisionId) {
    json_response(false, 'Please fill in all required fields: employeeId, name, divisionId', null, 422);
}

// Check division existence
$divStmt = $pdo->prepare("SELECT id FROM divisions WHERE id = :id AND status = 'Active'");
$divStmt->execute(['id' => $divisionId]);
if (!$divStmt->fetch()) {
    json_response(false, 'Invalid division selected', null, 400);
}

// Check existing user by ID or employeeId
$existing = null;
if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
    $stmt->execute(['id' => $id]);
    $existing = $stmt->fetch();
} else {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE employee_id = :emp_code");
    $stmt->execute(['emp_code' => $employeeId]);
    $existing = $stmt->fetch();
}

if ($action === 'update' || ($action === '' && $existing && ($id || $existing['employee_id'] === $employeeId))) {
    // UPDATE
    $targetId = $existing ? $existing['id'] : $id;

    // Check unique employee_id and email
    $dupStmt = $pdo->prepare("SELECT id FROM users WHERE (employee_id = :code OR LOWER(email) = LOWER(:email)) AND id != :id");
    $dupStmt->execute(['code' => $employeeId, 'email' => $email, 'id' => $targetId]);
    if ($dupStmt->fetch()) {
        json_response(false, 'Employee ID or Email already exists for another user', null, 409);
    }

    $avatarSql = ($avatar !== null) ? ", avatar = :avatar" : "";

    if ($password !== '') {
        $updateStmt = $pdo->prepare("
            UPDATE users 
            SET employee_id = :emp_code, name = :name, email = :email, phone = :phone, password = :pass, 
                division_id = :div_id, status = :status {$avatarSql}, updated_at = NOW()
            WHERE id = :id AND role = 'employee'
        ");
        $params = [
            'emp_code' => $employeeId,
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'pass' => $password, // PLAIN TEXT AS SPECIFIED
            'div_id' => $divisionId,
            'status' => $status,
            'id' => $targetId
        ];
        if ($avatar !== null) {
            $params['avatar'] = $avatar;
        }
        $updateStmt->execute($params);
    } else {
        $updateStmt = $pdo->prepare("
            UPDATE users 
            SET employee_id = :emp_code, name = :name, email = :email, phone = :phone, 
                division_id = :div_id, status = :status {$avatarSql}, updated_at = NOW()
            WHERE id = :id AND role = 'employee'
        ");
        $params = [
            'emp_code' => $employeeId,
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'div_id' => $divisionId,
            'status' => $status,
            'id' => $targetId
        ];
        if ($avatar !== null) {
            $params['avatar'] = $avatar;
        }
        $updateStmt->execute($params);
    }

    json_response(true, 'Employee updated successfully', [
        'id' => (int)$targetId,
        'employeeId' => $employeeId,
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'avatar' => $avatar !== null ? $avatar : ($existing['avatar'] ?? null),
        'photo' => $avatar !== null ? $avatar : ($existing['avatar'] ?? null),
        'status' => $status
    ]);
} else {
    // CREATE
    if ($password === '') {
        json_response(false, 'Password is required for creating a new employee', null, 422);
    }

    $dupStmt = $pdo->prepare("SELECT id FROM users WHERE employee_id = :code OR LOWER(email) = LOWER(:email)");
    $dupStmt->execute(['code' => $employeeId, 'email' => $email]);
    if ($dupStmt->fetch()) {
        json_response(false, 'Employee ID or Email already exists', null, 409);
    }

    $insertStmt = $pdo->prepare("
        INSERT INTO users (employee_id, name, email, phone, avatar, password, role, division_id, status)
        VALUES (:emp_code, :name, :email, :phone, :avatar, :pass, 'employee', :div_id, :status)
    ");
    $insertStmt->execute([
        'emp_code' => $employeeId,
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'avatar' => $avatar,
        'pass' => $password, // PLAIN TEXT AS SPECIFIED
        'div_id' => $divisionId,
        'status' => $status
    ]);

    $newId = (int)$pdo->lastInsertId();

    json_response(true, 'Employee created successfully', [
        'id' => $newId,
        'employeeId' => $employeeId,
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'avatar' => $avatar,
        'photo' => $avatar,
        'status' => $status
    ], 201);
}
