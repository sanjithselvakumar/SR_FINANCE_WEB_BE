<?php
// api/get/customers.php - Customer Listing and Customer Details

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);

$customerIdParam = $_GET['id'] ?? null;
$search = trim($_GET['search'] ?? '');
$divisionParam = $_GET['division'] ?? null;
$status = $_GET['status'] ?? null;

// Single Customer Lookup
if ($customerIdParam !== null && $customerIdParam !== '') {
    $stmt = $pdo->prepare("
        SELECT c.*, d.name AS division_name, u.name AS assigned_employee_name, u.employee_id AS assigned_employee_code
        FROM customers c
        LEFT JOIN divisions d ON c.division_id = d.id
        LEFT JOIN users u ON c.assigned_employee_id = u.id
        WHERE c.id = :id OR c.customer_id = :cust_code
        LIMIT 1
    ");
    $stmt->execute(['id' => $customerIdParam, 'cust_code' => $customerIdParam]);
    $customer = $stmt->fetch();

    if (!$customer) {
        json_response(false, 'Customer not found', null, 404);
    }

    // Role division security check
    if ($user['role'] === 'employee' && (int)$customer['division_id'] !== (int)$user['division_id']) {
        json_response(false, 'Forbidden - You cannot access customers from another division', null, 403);
    }

    // Fetch customer's collection history
    $collStmt = $pdo->prepare("
        SELECT col.*, u.name AS employee_name, d.name AS division_name
        FROM collections col
        LEFT JOIN users u ON col.employee_id = u.id
        LEFT JOIN divisions d ON col.division_id = d.id
        WHERE col.customer_id = :cust_id
        ORDER BY col.collection_date DESC, col.collection_time DESC
    ");
    $collStmt->execute(['cust_id' => $customer['id']]);
    $collections = $collStmt->fetchAll();

    json_response(true, 'Customer details retrieved', [
        'customer' => [
            'id' => (int)$customer['id'],
            'customerId' => $customer['customer_id'],
            'name' => $customer['name'],
            'phone' => $customer['phone'],
            'address' => $customer['address'],
            'altPhone' => $customer['alt_phone'] ?? null,
            'occupation' => $customer['occupation'] ?? null,
            'aadhaar' => $customer['aadhaar'] ?? null,
            'divisionId' => (int)$customer['division_id'],
            'divisionName' => $customer['division_name'],
            'assignedEmployeeId' => $customer['assigned_employee_id'] ? (int)$customer['assigned_employee_id'] : null,
            'assignedEmployeeName' => $customer['assigned_employee_name'],
            'assignedEmployeeCode' => $customer['assigned_employee_code'],
            'status' => $customer['status'],
            'createdAt' => $customer['created_at']
        ],
        'collections' => array_map(function($item) {
            return [
                'id' => (int)$item['id'],
                'collectionId' => $item['collection_id'],
                'receiptNumber' => $item['receipt_number'],
                'amount' => (float)$item['amount'],
                'paymentMethod' => $item['payment_method'],
                'referenceNumber' => $item['reference_number'],
                'notes' => $item['notes'],
                'collectionDate' => $item['collection_date'],
                'collectionTime' => $item['collection_time'],
                'employeeName' => $item['employee_name']
            ];
        }, $collections)
    ]);
}

// Customers List Query
$sql = "
    SELECT c.*, d.name AS division_name, u.name AS assigned_employee_name, u.employee_id AS assigned_employee_code
    FROM customers c
    LEFT JOIN divisions d ON c.division_id = d.id
    LEFT JOIN users u ON c.assigned_employee_id = u.id
    WHERE 1=1
";
$params = [];

// Division filtering & Security
if ($user['role'] === 'employee') {
    // If employee attempts to pass a different division param
    if ($divisionParam !== null && $divisionParam !== 'all' && (int)$divisionParam !== (int)$user['division_id']) {
        json_response(false, 'Forbidden - Access to other divisions denied', null, 403);
    }
    $sql .= " AND c.division_id = :div_id";
    $params['div_id'] = (int)$user['division_id'];
} else {
    if ($divisionParam !== null && $divisionParam !== '' && $divisionParam !== 'all') {
        $sql .= " AND c.division_id = :div_id";
        $params['div_id'] = (int)$divisionParam;
    }
}

// Search Filter
if ($search !== '') {
    $sql .= " AND (c.name LIKE :search OR c.customer_id LIKE :search OR c.phone LIKE :search OR c.address LIKE :search)";
    $params['search'] = "%{$search}%";
}

// Status Filter (defaults to Active unless 'all' or specific status requested)
if ($status !== null && $status !== '') {
    if (strtolower($status) !== 'all') {
        $sql .= " AND c.status = :status";
        $params['status'] = ucfirst(strtolower($status));
    }
} else {
    $sql .= " AND c.status = 'Active'";
}

$order = isset($_GET['order']) && strtolower($_GET['order']) === 'desc' ? 'DESC' : 'ASC';
$sql .= " ORDER BY CASE WHEN c.customer_id REGEXP '^[0-9]+$' THEN CAST(c.customer_id AS UNSIGNED) ELSE 99999999 END {$order}, c.customer_id {$order}, c.id {$order}";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$formatted = array_map(function($c) {
    return [
        'id' => (int)$c['id'],
        'customerId' => $c['customer_id'],
        'name' => $c['name'],
        'phone' => $c['phone'],
        'address' => $c['address'],
        'altPhone' => $c['alt_phone'] ?? null,
        'occupation' => $c['occupation'] ?? null,
        'aadhaar' => $c['aadhaar'] ?? null,
        'divisionId' => (int)$c['division_id'],
        'divisionName' => $c['division_name'],
        'assignedEmployeeId' => $c['assigned_employee_id'] ? (int)$c['assigned_employee_id'] : null,
        'assignedEmployeeName' => $c['assigned_employee_name'],
        'assignedEmployeeCode' => $c['assigned_employee_code'],
        'status' => $c['status'],
        'createdAt' => $c['created_at']
    ];
}, $customers);

json_response(true, 'Customers retrieved successfully', $formatted);
