<?php
// api/get/collections.php - Collections History Listing

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);

$dateParam = $_GET['date'] ?? null;
$employeeParam = $_GET['employee'] ?? null;
$customerParam = $_GET['customer'] ?? null;
$divisionParam = $_GET['division'] ?? null;
$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT col.*, 
           c.name AS customer_name, c.customer_id AS customer_code,
           u.name AS employee_name, u.employee_id AS employee_code,
           d.name AS division_name,
           l.loan_number
    FROM collections col
    JOIN customers c ON col.customer_id = c.id
    LEFT JOIN loans l ON col.loan_id = l.id
    JOIN users u ON col.employee_id = u.id
    JOIN divisions d ON col.division_id = d.id
    WHERE 1=1
";
$params = [];

// Role-based security check
if ($user['role'] === 'employee') {
    // Employees can view collections within their division
    $sql .= " AND col.division_id = :emp_div_id";
    $params['emp_div_id'] = (int)$user['division_id'];
    if ($employeeParam !== null && $employeeParam !== '' && $employeeParam !== 'all') {
        $sql .= " AND (col.employee_id = :emp_param OR u.employee_id = :emp_code_param)";
        $params['emp_param'] = $employeeParam;
        $params['emp_code_param'] = $employeeParam;
    }
} else {
    // Admin filtering
    if ($employeeParam !== null && $employeeParam !== '' && $employeeParam !== 'all') {
        $sql .= " AND (col.employee_id = :emp_param OR u.employee_id = :emp_code_param)";
        $params['emp_param'] = $employeeParam;
        $params['emp_code_param'] = $employeeParam;
    }
    if ($divisionParam !== null && $divisionParam !== '' && $divisionParam !== 'all') {
        $sql .= " AND col.division_id = :div_id";
        $params['div_id'] = (int)$divisionParam;
    }
}

// Date Filter
if ($dateParam !== null && $dateParam !== '' && $dateParam !== 'all') {
    $sql .= " AND col.collection_date = :coll_date";
    $params['coll_date'] = $dateParam;
}

// Customer Filter
if ($customerParam !== null && $customerParam !== '' && $customerParam !== 'all') {
    $sql .= " AND (col.customer_id = :cust_param OR c.customer_id = :cust_code_param)";
    $params['cust_param'] = $customerParam;
    $params['cust_code_param'] = $customerParam;
}

// General Search
if ($search !== '') {
    $sql .= " AND (c.name LIKE :search OR c.customer_id LIKE :search OR col.collection_id LIKE :search OR col.receipt_number LIKE :search OR u.name LIKE :search)";
    $params['search'] = "%{$search}%";
}

$sql .= " ORDER BY col.collection_date DESC, col.collection_time DESC, col.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$collections = $stmt->fetchAll();

$formatted = array_map(function($col) {
    return [
        'id' => (int)$col['id'],
        'collectionId' => $col['collection_id'],
        'receiptNumber' => $col['receipt_number'],
        'loanId' => $col['loan_id'] ? (int)$col['loan_id'] : null,
        'loanNumber' => $col['loan_number'] ?? null,
        'customerId' => (int)$col['customer_id'],
        'customerCode' => $col['customer_code'],
        'customerName' => $col['customer_name'],
        'employeeId' => (int)$col['employee_id'],
        'employeeCode' => $col['employee_code'],
        'employeeName' => $col['employee_name'],
        'divisionId' => (int)$col['division_id'],
        'divisionName' => $col['division_name'],
        'amount' => (float)$col['amount'],
        'paymentMethod' => $col['payment_method'],
        'referenceNumber' => $col['reference_number'],
        'notes' => $col['notes'],
        'collectionDate' => $col['collection_date'],
        'collectionTime' => $col['collection_time'],
        'createdAt' => $col['created_at']
    ];
}, $collections);

json_response(true, 'Collections retrieved successfully', $formatted);
