<?php
// api/post/collections.php - Record New Collection Entry

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);

$input = get_json_input();
$action = trim($input['action'] ?? 'create');

// Handle Update Collection Action
if ($action === 'update') {
    $colId = (int)($input['id'] ?? 0);
    $collCode = trim($input['collectionId'] ?? $input['collection_id'] ?? '');
    $newAmount = isset($input['amount']) ? (float)$input['amount'] : null;
    $newMethod = trim($input['paymentMethod'] ?? $input['payment_method'] ?? '');
    $newDate = trim($input['collectionDate'] ?? $input['collection_date'] ?? '');
    $newNotes = trim($input['remarks'] ?? $input['notes'] ?? '');

    if ($colId <= 0 && $collCode === '') {
        json_response(false, 'Collection ID is required for update', null, 422);
    }

    $findStmt = $pdo->prepare("SELECT * FROM collections WHERE id = :id OR collection_id = :code LIMIT 1");
    $findStmt->execute(['id' => $colId, 'code' => $collCode]);
    $existing = $findStmt->fetch();

    if (!$existing) {
        json_response(false, 'Collection record not found', null, 404);
    }

    if ($user['role'] === 'employee') {
        if ((int)$existing['employee_id'] !== (int)$user['id'] && (int)$existing['division_id'] !== (int)$user['division_id']) {
            json_response(false, 'Forbidden - Cannot update this collection', null, 403);
        }
    }

    $updates = [];
    $params = ['target_id' => $existing['id']];

    if ($newAmount !== null && $newAmount > 0) {
        $updates[] = "amount = :amount";
        $params['amount'] = $newAmount;
    }
    if ($newMethod !== '') {
        $updates[] = "payment_method = :pay_method";
        $params['pay_method'] = $newMethod;
    }
    if ($newDate !== '') {
        $updates[] = "collection_date = :coll_date";
        $params['coll_date'] = $newDate;
    }
    if ($newNotes !== '') {
        $updates[] = "notes = :notes";
        $params['notes'] = $newNotes;
    }

    if (!empty($updates)) {
        $sql = "UPDATE collections SET " . implode(", ", $updates) . " WHERE id = :target_id";
        $upStmt = $pdo->prepare($sql);
        $upStmt->execute($params);
    }

    // Sync loan balance if amount was changed
    if ($newAmount !== null && $newAmount > 0) {
        $oldAmount = (float)$existing['amount'];
        $diff = $newAmount - $oldAmount;
        if ($diff != 0) {
            $loanStmt = $pdo->prepare("
                UPDATE loans 
                SET paid_amount = GREATEST(0, paid_amount + :diff1),
                    remaining_balance = GREATEST(0, remaining_balance - :diff2)
                WHERE customer_id = :cust_id AND status = 'Active'
                ORDER BY id DESC LIMIT 1
            ");
            $loanStmt->execute(['diff1' => $diff, 'diff2' => $diff, 'cust_id' => $existing['customer_id']]);
        }
    }

    json_response(true, 'Collection updated successfully');
}

// Handle Delete Collection Action (Admin only)
if ($action === 'delete') {
    require_admin($user);
    $colId = (int)($input['id'] ?? 0);
    $collCode = trim($input['collectionId'] ?? $input['collection_id'] ?? '');

    if ($colId <= 0 && $collCode === '') {
        json_response(false, 'Collection ID is required for deletion', null, 422);
    }

    $findStmt = $pdo->prepare("SELECT * FROM collections WHERE id = :id OR collection_id = :code LIMIT 1");
    $findStmt->execute(['id' => $colId, 'code' => $collCode]);
    $existing = $findStmt->fetch();

    if ($existing) {
        $loanStmt = $pdo->prepare("
            UPDATE loans 
            SET paid_amount = GREATEST(0, paid_amount - :amt1),
                remaining_balance = remaining_balance + :amt2
            WHERE customer_id = :cust_id AND status = 'Active'
            ORDER BY id DESC LIMIT 1
        ");
        $loanStmt->execute(['amt1' => (float)$existing['amount'], 'amt2' => (float)$existing['amount'], 'cust_id' => $existing['customer_id']]);

        $delStmt = $pdo->prepare("DELETE FROM collections WHERE id = :id");
        $delStmt->execute(['id' => $existing['id']]);
    }

    json_response(true, 'Collection deleted successfully');
}

$customerIdParam = trim($input['customerId'] ?? $input['customer_id'] ?? '');
$amount = isset($input['amount']) ? (float)$input['amount'] : 0.0;
$paymentMethod = trim($input['paymentMethod'] ?? $input['payment_method'] ?? 'Cash');
$referenceNumber = trim($input['referenceNumber'] ?? $input['reference_number'] ?? '');
$notes = trim($input['notes'] ?? '');

// 1. Validation
if ($customerIdParam === '') {
    json_response(false, 'Customer ID is required', null, 422);
}

if (!is_numeric($input['amount'] ?? null) || $amount <= 0) {
    json_response(false, 'Collection amount must be a number greater than zero', null, 422);
}

if ($paymentMethod === '') {
    json_response(false, 'Payment method is required', null, 422);
}

// 2. Find Customer
$custStmt = $pdo->prepare("
    SELECT c.*, d.name AS division_name 
    FROM customers c 
    JOIN divisions d ON c.division_id = d.id 
    WHERE c.id = :id OR c.customer_id = :cust_code 
    LIMIT 1
");
$custStmt->execute(['id' => $customerIdParam, 'cust_code' => $customerIdParam]);
$customer = $custStmt->fetch();

if (!$customer) {
    json_response(false, 'Customer not found', null, 404);
}

if ($customer['status'] !== 'Active') {
    json_response(false, 'Cannot record collection for an inactive customer', null, 400);
}

// 3. Division Security Verification
$customerDivisionId = (int)$customer['division_id'];

if ($user['role'] === 'employee') {
    $employeeDivisionId = (int)$user['division_id'];
    if ($customerDivisionId !== $employeeDivisionId) {
        json_response(false, 'Forbidden - You cannot record collections for customers in another division', null, 403);
    }
    $recordingDivisionId = $employeeDivisionId;
} else {
    $recordingDivisionId = $customerDivisionId;
}

// 4. Generate Unique IDs
$collectionId = generate_collection_id($pdo);
$receiptNumber = generate_receipt_number($pdo);

$collectionDate = !empty($input['collectionDate']) ? trim($input['collectionDate']) : date('Y-m-d');
$collectionTime = date('H:i:s');

// 5. Insert Record
$insertStmt = $pdo->prepare("
    INSERT INTO collections (collection_id, receipt_number, customer_id, employee_id, division_id, amount, payment_method, reference_number, notes, collection_date, collection_time)
    VALUES (:coll_id, :rec_num, :cust_id, :emp_id, :div_id, :amount, :pay_method, :ref_num, :notes, :coll_date, :coll_time)
");

$insertStmt->execute([
    'coll_id' => $collectionId,
    'rec_num' => $receiptNumber,
    'cust_id' => $customer['id'],
    'emp_id' => $user['id'],
    'div_id' => $recordingDivisionId,
    'amount' => $amount,
    'pay_method' => $paymentMethod,
    'ref_num' => $referenceNumber,
    'notes' => $notes,
    'coll_date' => $collectionDate,
    'coll_time' => $collectionTime
]);

$newId = (int)$pdo->lastInsertId();

// Sync customer active loan balance
$loanStmt = $pdo->prepare("
    UPDATE loans 
    SET paid_amount = paid_amount + :amt1,
        remaining_balance = GREATEST(0, remaining_balance - :amt2)
    WHERE customer_id = :cust_id AND status = 'Active'
    ORDER BY id DESC LIMIT 1
");
$loanStmt->execute(['amt1' => $amount, 'amt2' => $amount, 'cust_id' => $customer['id']]);

json_response(true, 'Collection recorded successfully', [
    'id' => $newId,
    'collectionId' => $collectionId,
    'receiptNumber' => $receiptNumber,
    'customerId' => (int)$customer['id'],
    'customerCode' => $customer['customer_id'],
    'customerName' => $customer['name'],
    'employeeId' => (int)$user['id'],
    'employeeName' => $user['name'],
    'divisionId' => $recordingDivisionId,
    'amount' => $amount,
    'paymentMethod' => $paymentMethod,
    'referenceNumber' => $referenceNumber,
    'notes' => $notes,
    'collectionDate' => $collectionDate,
    'collectionTime' => $collectionTime
], 201);
