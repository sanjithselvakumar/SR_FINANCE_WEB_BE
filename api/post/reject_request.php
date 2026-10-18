<?php
// api/post/reject_request.php - Reject Customer Change Request (Admin Only)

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

// 1. Fetch pending change request
$stmt = $pdo->prepare("SELECT * FROM change_requests WHERE id = :id");
$stmt->execute(['id' => $requestId]);
$req = $stmt->fetch();

if (!$req) {
    json_response(false, 'Change request not found', null, 404);
}

if ($req['status'] !== 'pending') {
    json_response(false, "Change request has already been {$req['status']}", null, 400);
}

// 2. Update Change Request Record Status to rejected (Customer data remains unchanged)
$updateReqStmt = $pdo->prepare("
    UPDATE change_requests 
    SET status = 'rejected', reviewed_by = :admin_id, reviewed_at = NOW() 
    WHERE id = :req_id
");
$updateReqStmt->execute([
    'admin_id' => $user['id'],
    'req_id' => $requestId
]);

json_response(true, 'Change request rejected successfully', [
    'requestId' => (int)$requestId,
    'status' => 'rejected'
]);
