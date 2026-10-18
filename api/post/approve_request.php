<?php
// api/post/approve_request.php - Approve Customer Change Request (Admin Only)

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);
require_admin($user);

$input = get_json_input();
$requestId = $input['requestId'] ?? $input['request_id'] ?? $input['id'] ?? null;

if (!$requestId) {
    json_response(false, 'Request ID is required', null, 400);
}

try {
    $pdo->beginTransaction();

    // 1. Fetch pending change request
    $stmt = $pdo->prepare("SELECT * FROM change_requests WHERE id = :id FOR UPDATE");
    $stmt->execute(['id' => $requestId]);
    $req = $stmt->fetch();

    if (!$req) {
        $pdo->rollBack();
        json_response(false, 'Change request not found', null, 404);
    }

    if ($req['status'] !== 'pending') {
        $pdo->rollBack();
        json_response(false, "Change request has already been {$req['status']}", null, 400);
    }

    // 2. Fetch Customer
    $custStmt = $pdo->prepare("SELECT * FROM customers WHERE id = :cust_id FOR UPDATE");
    $custStmt->execute(['cust_id' => $req['customer_id']]);
    $customer = $custStmt->fetch();

    if (!$customer) {
        $pdo->rollBack();
        json_response(false, 'Associated customer not found', null, 404);
    }

    // 3. Validate and Update requested Customer field
    $columnName = $req['field_name'];
    $allowedColumns = ['phone', 'address', 'name'];
    if (!in_array($columnName, $allowedColumns)) {
        $pdo->rollBack();
        json_response(false, "Invalid field column: {$columnName}", null, 400);
    }

    $updateCustStmt = $pdo->prepare("UPDATE customers SET {$columnName} = :new_val, updated_at = NOW() WHERE id = :cust_id");
    $updateCustStmt->execute([
        'new_val' => $req['new_value'],
        'cust_id' => $req['customer_id']
    ]);

    // 4. Update Change Request Record Status to approved
    $updateReqStmt = $pdo->prepare("
        UPDATE change_requests 
        SET status = 'approved', reviewed_by = :admin_id, reviewed_at = NOW() 
        WHERE id = :req_id
    ");
    $updateReqStmt->execute([
        'admin_id' => $user['id'],
        'req_id' => $requestId
    ]);

    $pdo->commit();

    json_response(true, 'Change request approved successfully and customer details updated', [
        'requestId' => (int)$requestId,
        'status' => 'approved',
        'updatedField' => $columnName,
        'newValue' => $req['new_value']
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(false, 'Failed to approve change request due to a server error', null, 500);
}
