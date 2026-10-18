<?php
// api/get/change_requests.php - Customer Change Requests Listing

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);

$statusParam = $_GET['status'] ?? null;

$sql = "
    SELECT cr.*, 
           c.name AS customer_name, c.customer_id AS customer_code,
           req.name AS requested_by_name, req.employee_id AS requested_by_code,
           rev.name AS reviewed_by_name
    FROM change_requests cr
    JOIN customers c ON cr.customer_id = c.id
    JOIN users req ON cr.requested_by = req.id
    LEFT JOIN users rev ON cr.reviewed_by = rev.id
    WHERE 1=1
";
$params = [];

// Security check
if ($user['role'] === 'employee') {
    // Employees can ONLY view requests created by themselves
    $sql .= " AND cr.requested_by = :req_user_id";
    $params['req_user_id'] = (int)$user['id'];
}

// Status Filter
if ($statusParam !== null && $statusParam !== '' && $statusParam !== 'all') {
    $sql .= " AND cr.status = :status_param";
    $params['status_param'] = strtolower($statusParam);
}

$sql .= " ORDER BY cr.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll();

$formatted = array_map(function($cr) {
    return [
        'id' => (int)$cr['id'],
        'customerId' => (int)$cr['customer_id'],
        'customerCode' => $cr['customer_code'],
        'customerName' => $cr['customer_name'],
        'requestedBy' => (int)$cr['requested_by'],
        'requestedByName' => $cr['requested_by_name'],
        'requestedByCode' => $cr['requested_by_code'],
        'field' => $cr['field_name'],
        'fieldName' => $cr['field_name'],
        'oldValue' => $cr['old_value'],
        'newValue' => $cr['new_value'],
        'reason' => $cr['reason'],
        'status' => $cr['status'],
        'reviewedBy' => $cr['reviewed_by'] ? (int)$cr['reviewed_by'] : null,
        'reviewedByName' => $cr['reviewed_by_name'],
        'reviewedAt' => $cr['reviewed_at'],
        'createdAt' => $cr['created_at']
    ];
}, $requests);

json_response(true, 'Change requests retrieved successfully', $formatted);
