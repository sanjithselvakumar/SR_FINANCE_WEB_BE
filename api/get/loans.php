<?php
// api/get/loans.php - Loans Listing Endpoint

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);

$customerParam = $_GET['customer'] ?? null;
$divisionParam = $_GET['division'] ?? null;
$status = $_GET['status'] ?? null;
$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT l.*, 
           c.name AS customer_name, c.customer_id AS customer_code,
           d.name AS division_name
    FROM loans l
    JOIN customers c ON l.customer_id = c.id
    JOIN divisions d ON l.division_id = d.id
    WHERE 1=1
";
$params = [];

if ($user['role'] === 'employee') {
    $sql .= " AND l.division_id = :emp_div_id";
    $params['emp_div_id'] = (int)$user['division_id'];
} else {
    if ($divisionParam !== null && $divisionParam !== '' && $divisionParam !== 'all') {
        $sql .= " AND l.division_id = :div_id";
        $params['div_id'] = (int)$divisionParam;
    }
}

if ($customerParam !== null && $customerParam !== '' && $customerParam !== 'all') {
    $sql .= " AND (l.customer_id = :cust_param OR c.customer_id = :cust_code_param)";
    $params['cust_param'] = $customerParam;
    $params['cust_code_param'] = $customerParam;
}

if ($status !== null && $status !== '' && $status !== 'all') {
    $sql .= " AND l.status = :status";
    $params['status'] = ucfirst(strtolower($status));
}

if ($search !== '') {
    $sql .= " AND (l.loan_number LIKE :search OR c.name LIKE :search OR c.customer_id LIKE :search)";
    $params['search'] = "%{$search}%";
}

$sql .= " ORDER BY l.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$loans = $stmt->fetchAll();

$formatted = array_map(function($l) {
    return [
        'id' => (int)$l['id'],
        'loanNumber' => $l['loan_number'],
        'customerId' => (int)$l['customer_id'],
        'customerCode' => $l['customer_code'],
        'customerName' => $l['customer_name'],
        'divisionId' => (int)$l['division_id'],
        'divisionName' => $l['division_name'],
        'division' => "DIV{$l['division_id']}",
        'loanType' => $l['loan_type'],
        'loanAmount' => (float)$l['total_payable'],
        'principalAmount' => (float)$l['principal_amount'],
        'disbursedAmount' => (float)$l['principal_amount'],
        'interestRate' => (float)$l['interest_rate'],
        'interestAmount' => max(0.0, (float)$l['total_payable'] - (float)$l['principal_amount']),
        'totalPayable' => (float)$l['total_payable'],
        'paidAmount' => (float)$l['paid_amount'],
        'remainingBalance' => (float)$l['remaining_balance'],
        'loanDate' => $l['loan_date'],
        'endDate' => $l['end_date'],
        'collectionType' => $l['collection_type'],
        'installmentAmount' => (float)$l['installment_amount'],
        'status' => $l['status'],
        'createdAt' => $l['created_at']
    ];
}, $loans);

json_response(true, 'Loans retrieved successfully', $formatted);
