<?php
// api/post/change_requests.php - Create Customer Data Change Request

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);

$input = get_json_input();
$customerIdParam = trim($input['customerId'] ?? $input['customer_id'] ?? '');
$fieldName = trim($input['field'] ?? $input['field_name'] ?? $input['fieldToChange'] ?? '');
$newValue = trim($input['newValue'] ?? $input['new_value'] ?? '');
$reason = trim($input['reason'] ?? '');

// 1. Validation
if ($customerIdParam === '' || $fieldName === '' || $newValue === '' || $reason === '') {
    json_response(false, 'Please fill in all required fields: customerId, field, newValue, reason', null, 422);
}

// Map frontend field names to customer database table column names
$allowedFields = [
    'phone' => 'phone',
    'mobile' => 'phone',
    'address' => 'address',
    'name' => 'name',
    'alternate_phone' => 'phone',
    'alternateMobile' => 'phone'
];

if (!array_key_exists($fieldName, $allowedFields) && !in_array($fieldName, ['phone', 'address', 'name'])) {
    json_response(false, "Invalid field requested for change: {$fieldName}", null, 400);
}

$dbColumnName = $allowedFields[$fieldName] ?? $fieldName;

// 2. Fetch Customer
$custStmt = $pdo->prepare("SELECT * FROM customers WHERE id = :id OR customer_id = :code LIMIT 1");
$custStmt->execute(['id' => $customerIdParam, 'code' => $customerIdParam]);
$customer = $custStmt->fetch();

if (!$customer) {
    json_response(false, 'Customer not found', null, 404);
}

// 3. Check Employee Division Authorization
if ($user['role'] === 'employee' && (int)$customer['division_id'] !== (int)$user['division_id']) {
    json_response(false, 'Forbidden - You can only create change requests for customers in your division', null, 403);
}

// 4. Retrieve Current Old Value
$oldValue = $customer[$dbColumnName] ?? '';

// 5. Insert Change Request with status 'pending' (Do NOT update customer table!)
$insertStmt = $pdo->prepare("
    INSERT INTO change_requests (customer_id, requested_by, field_name, old_value, new_value, reason, status)
    VALUES (:cust_id, :req_by, :field_name, :old_val, :new_val, :reason, 'pending')
");

$insertStmt->execute([
    'cust_id' => $customer['id'],
    'req_by' => $user['id'],
    'field_name' => $dbColumnName,
    'old_val' => $oldValue,
    'new_val' => $newValue,
    'reason' => $reason
]);

$newId = (int)$pdo->lastInsertId();

json_response(true, 'Change request submitted successfully and is pending Admin review', [
    'id' => $newId,
    'customerId' => (int)$customer['id'],
    'customerCode' => $customer['customer_id'],
    'requestedBy' => (int)$user['id'],
    'field' => $dbColumnName,
    'oldValue' => $oldValue,
    'newValue' => $newValue,
    'reason' => $reason,
    'status' => 'pending'
], 201);
