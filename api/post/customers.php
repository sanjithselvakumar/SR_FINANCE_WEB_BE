<?php
// api/post/customers.php - Customer Creation, Update & Deactivation (Admin Only)

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);
require_admin($user);

$input = get_json_input();
$action = strtolower($input['action'] ?? '');

$id = $input['id'] ?? null;
$customerId = trim($input['customerId'] ?? $input['customer_id'] ?? '');
$name = trim($input['name'] ?? $input['customerName'] ?? '');
$phone = trim($input['phone'] ?? $input['mobile'] ?? '');
$altPhone = trim($input['altPhone'] ?? $input['alt_phone'] ?? $input['alternateMobile'] ?? '');
$address = trim($input['address'] ?? '');
$occupation = trim($input['occupation'] ?? '');
$aadhaar = trim($input['aadhaar'] ?? $input['aadhaarNumber'] ?? '');
$divisionId = isset($input['divisionId']) ? (int)$input['divisionId'] : (isset($input['division_id']) ? (int)$input['division_id'] : null);
$assignedEmployeeId = isset($input['assignedEmployeeId']) ? (int)$input['assignedEmployeeId'] : (isset($input['assigned_employee_id']) ? (int)$input['assigned_employee_id'] : null);
$status = ucfirst(strtolower($input['status'] ?? 'Active'));

// 1. HARD DELETE ACTION
if ($action === 'delete') {
    if (!$id && !$customerId) {
        json_response(false, 'Customer ID is required for deletion', null, 400);
    }
    
    $findStmt = $pdo->prepare("SELECT id FROM customers WHERE id = :id OR customer_id = :cust_code LIMIT 1");
    $findStmt->execute(['id' => $id, 'cust_code' => $customerId]);
    $target = $findStmt->fetch();
    
    if ($target) {
        $targetId = (int)$target['id'];
        $pdo->prepare("DELETE FROM collections WHERE customer_id = :id")->execute(['id' => $targetId]);
        $pdo->prepare("DELETE FROM loans WHERE customer_id = :id")->execute(['id' => $targetId]);
        $pdo->prepare("DELETE FROM change_requests WHERE customer_id = :id")->execute(['id' => $targetId]);
        $pdo->prepare("DELETE FROM customers WHERE id = :id")->execute(['id' => $targetId]);
    }
    
    json_response(true, 'Customer deleted successfully');
}

// 2. DEACTIVATE ACTION
if ($action === 'deactivate' || ($action === '' && $status === 'Inactive' && $id)) {
    if (!$id && !$customerId) {
        json_response(false, 'Customer ID is required for deactivation', null, 400);
    }
    $stmt = $pdo->prepare("UPDATE customers SET status = 'Inactive', updated_at = NOW() WHERE id = :id OR customer_id = :cust_code");
    $stmt->execute(['id' => $id, 'cust_code' => $customerId]);
    
    json_response(true, 'Customer deactivated successfully');
}

// Auto-generate numeric Customer ID if empty
if ($customerId === '') {
    $maxCustStmt = $pdo->query("SELECT MAX(CAST(customer_id AS UNSIGNED)) as max_num FROM customers WHERE customer_id REGEXP '^[0-9]+$'");
    $maxRow = $maxCustStmt->fetch();
    $nextCustNum = ($maxRow && $maxRow['max_num'] ? (int)$maxRow['max_num'] : 0) + 1;
    $customerId = (string)$nextCustNum;
}

// 2. CREATE OR UPDATE VALIDATIONS
if (!preg_match('/^[0-9]+$/', $customerId)) {
    json_response(false, 'Customer ID must contain only numbers (e.g. 123, 1040)', null, 422);
}

if ($name === '' || $customerId === '' || $phone === '' || $address === '' || !$divisionId) {
    json_response(false, 'Please fill in all required fields: name, customerId, phone, address, divisionId', null, 422);
}

// Check division existence
$divStmt = $pdo->prepare("SELECT id FROM divisions WHERE id = :id AND status = 'Active'");
$divStmt->execute(['id' => $divisionId]);
if (!$divStmt->fetch()) {
    json_response(false, 'Invalid division selected', null, 400);
}

// Auto-assign default employee by division if not provided: Div 1 -> Kavi, Div 2 -> Subramani
if (!$assignedEmployeeId) {
    $autoEmpStmt = $pdo->prepare("SELECT id FROM users WHERE division_id = :div_id AND role = 'employee' AND status = 'Active' ORDER BY id ASC LIMIT 1");
    $autoEmpStmt->execute(['div_id' => $divisionId]);
    $autoEmp = $autoEmpStmt->fetch();
    if ($autoEmp) {
        $assignedEmployeeId = (int)$autoEmp['id'];
    }
}

// Check assigned employee existence & division match
if ($assignedEmployeeId) {
    $empStmt = $pdo->prepare("SELECT id, division_id FROM users WHERE id = :id AND role = 'employee' AND status = 'Active'");
    $empStmt->execute(['id' => $assignedEmployeeId]);
    $emp = $empStmt->fetch();
    if (!$emp) {
        json_response(false, 'Assigned employee not found or inactive', null, 400);
    }
    if ((int)$emp['division_id'] !== $divisionId) {
        json_response(false, 'Assigned employee division does not match customer division', null, 422);
    }
}

// Check existing customer by ID or customer_id
$existing = null;
if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = :id");
    $stmt->execute(['id' => $id]);
    $existing = $stmt->fetch();
} else {
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE customer_id = :cust_code");
    $stmt->execute(['cust_code' => $customerId]);
    $existing = $stmt->fetch();
}

if ($action === 'update' || ($action === '' && $existing && ($id || $existing['customer_id'] === $customerId))) {
    // UPDATE
    $targetId = $existing ? $existing['id'] : $id;

    // Check customer_id uniqueness if modified
    $dupStmt = $pdo->prepare("SELECT id FROM customers WHERE customer_id = :code AND id != :id");
    $dupStmt->execute(['code' => $customerId, 'id' => $targetId]);
    if ($dupStmt->fetch()) {
        json_response(false, 'Customer ID already exists for another customer', null, 409);
    }

    $updateStmt = $pdo->prepare("
        UPDATE customers 
        SET customer_id = :cust_code, name = :name, phone = :phone, alt_phone = :alt_phone,
            address = :address, occupation = :occupation, aadhaar = :aadhaar, 
            division_id = :div_id, assigned_employee_id = :emp_id, status = :status, updated_at = NOW()
        WHERE id = :id
    ");
    $updateStmt->execute([
        'cust_code' => $customerId,
        'name' => $name,
        'phone' => $phone,
        'alt_phone' => $altPhone !== '' ? $altPhone : null,
        'address' => $address,
        'occupation' => $occupation !== '' ? $occupation : null,
        'aadhaar' => $aadhaar !== '' ? $aadhaar : null,
        'div_id' => $divisionId,
        'emp_id' => $assignedEmployeeId,
        'status' => $status,
        'id' => $targetId
    ]);

    json_response(true, 'Customer updated successfully', [
        'id' => (int)$targetId,
        'customerId' => $customerId,
        'name' => $name,
        'status' => $status
    ]);
} else {
    // CREATE
    $dupStmt = $pdo->prepare("SELECT id FROM customers WHERE customer_id = :code");
    $dupStmt->execute(['code' => $customerId]);
    if ($dupStmt->fetch()) {
        json_response(false, 'Customer ID already exists', null, 409);
    }

    // Check if another active customer already has this phone number
    $phoneStmt = $pdo->prepare("SELECT id, customer_id, name FROM customers WHERE phone = :phone AND status = 'Active' LIMIT 1");
    $phoneStmt->execute(['phone' => $phone]);
    $phoneMatch = $phoneStmt->fetch();
    if ($phoneMatch) {
        json_response(false, "A customer with phone '{$phone}' already exists: {$phoneMatch['name']} ({$phoneMatch['customer_id']}). Please select this customer to add a loan instead of creating a duplicate profile.", null, 409);
    }

    $insertStmt = $pdo->prepare("
        INSERT INTO customers (customer_id, name, phone, alt_phone, address, occupation, aadhaar, division_id, assigned_employee_id, status)
        VALUES (:cust_code, :name, :phone, :alt_phone, :address, :occupation, :aadhaar, :div_id, :emp_id, :status)
    ");
    $insertStmt->execute([
        'cust_code' => $customerId,
        'name' => $name,
        'phone' => $phone,
        'alt_phone' => $altPhone !== '' ? $altPhone : null,
        'address' => $address,
        'occupation' => $occupation !== '' ? $occupation : null,
        'aadhaar' => $aadhaar !== '' ? $aadhaar : null,
        'div_id' => $divisionId,
        'emp_id' => $assignedEmployeeId,
        'status' => $status
    ]);

    $newId = (int)$pdo->lastInsertId();

    json_response(true, 'Customer created successfully', [
        'id' => $newId,
        'customerId' => $customerId,
        'name' => $name,
        'status' => $status
    ], 201);
}
