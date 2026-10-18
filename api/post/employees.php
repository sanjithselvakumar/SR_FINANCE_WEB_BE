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
$employeeId = trim($input['employeeId'] ?? $input['employee_id'] ?? '');
$name = trim($input['name'] ?? '');
$email = trim($input['email'] ?? '');
$password = $input['password'] ?? '';
$divisionId = isset($input['divisionId']) ? (int)$input['divisionId'] : (isset($input['division_id']) ? (int)$input['division_id'] : null);
$status = ucfirst(strtolower($input['status'] ?? 'Active'));

// 1. DEACTIVATE ACTION
if ($action === 'deactivate' || ($action === '' && $status === 'Inactive' && $id)) {
    if (!$id && !$employeeId) {
        json_response(false, 'Employee ID is required for deactivation', null, 400);
    }
    $stmt = $pdo->prepare("UPDATE users SET status = 'Inactive', updated_at = NOW() WHERE (id = :id OR employee_id = :emp_code) AND role = 'employee'");
    $stmt->execute(['id' => $id, 'emp_code' => $employeeId]);
    
    json_response(true, 'Employee deactivated successfully');
}

// 2. CREATE OR UPDATE VALIDATIONS
if ($name === '' || $employeeId === '' || $email === '' || !$divisionId) {
    json_response(false, 'Please fill in all required fields: employeeId, name, email, divisionId', null, 422);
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

    if ($password !== '') {
        $updateStmt = $pdo->prepare("
            UPDATE users 
            SET employee_id = :emp_code, name = :name, email = :email, password = :pass, 
                division_id = :div_id, status = :status, updated_at = NOW()
            WHERE id = :id AND role = 'employee'
        ");
        $updateStmt->execute([
            'emp_code' => $employeeId,
            'name' => $name,
            'email' => $email,
            'pass' => $password, // PLAIN TEXT AS SPECIFIED
            'div_id' => $divisionId,
            'status' => $status,
            'id' => $targetId
        ]);
    } else {
        $updateStmt = $pdo->prepare("
            UPDATE users 
            SET employee_id = :emp_code, name = :name, email = :email, 
                division_id = :div_id, status = :status, updated_at = NOW()
            WHERE id = :id AND role = 'employee'
        ");
        $updateStmt->execute([
            'emp_code' => $employeeId,
            'name' => $name,
            'email' => $email,
            'div_id' => $divisionId,
            'status' => $status,
            'id' => $targetId
        ]);
    }

    json_response(true, 'Employee updated successfully', [
        'id' => (int)$targetId,
        'employeeId' => $employeeId,
        'name' => $name,
        'email' => $email,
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
        INSERT INTO users (employee_id, name, email, password, role, division_id, status)
        VALUES (:emp_code, :name, :email, :pass, 'employee', :div_id, :status)
    ");
    $insertStmt->execute([
        'emp_code' => $employeeId,
        'name' => $name,
        'email' => $email,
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
        'status' => $status
    ], 201);
}
