<?php
// api/get/employees.php - Employee Listing (Admin Only)

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);
require_admin($user);

$search = trim($_GET['search'] ?? '');
$divisionParam = $_GET['division'] ?? null;
$status = $_GET['status'] ?? null;

$sql = "
    SELECT u.id, u.employee_id, u.name, u.email, u.phone, u.avatar, u.password, u.role, u.division_id, u.status, u.created_at, d.name AS division_name
    FROM users u
    LEFT JOIN divisions d ON u.division_id = d.id
    WHERE u.role = 'employee'
";
$params = [];

if ($divisionParam !== null && $divisionParam !== '' && $divisionParam !== 'all') {
    $sql .= " AND u.division_id = :div_id";
    $params['div_id'] = (int)$divisionParam;
}

if ($search !== '') {
    $sql .= " AND (u.name LIKE :search OR u.employee_id LIKE :search OR u.email LIKE :search OR u.phone LIKE :search)";
    $params['search'] = "%{$search}%";
}

if ($status !== null && $status !== '' && $status !== 'all') {
    $sql .= " AND u.status = :status";
    $params['status'] = ucfirst(strtolower($status));
}

$sql .= " ORDER BY u.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employees = $stmt->fetchAll();

$formatted = array_map(function($e) {
    return [
        'id' => (int)$e['id'],
        'employeeId' => $e['employee_id'],
        'username' => $e['employee_id'],
        'name' => $e['name'],
        'email' => $e['email'],
        'phone' => $e['phone'] ?? '',
        'mobile' => $e['phone'] ?? '',
        'avatar' => $e['avatar'] ?? null,
        'photo' => $e['avatar'] ?? null,
        'password' => $e['password'] ?? 'password123',
        'role' => strtolower($e['role']),
        'divisionId' => $e['division_id'] ? (int)$e['division_id'] : null,
        'divisionName' => $e['division_name'] ?? ($e['division_id'] ? "Division {$e['division_id']}" : null),
        'status' => $e['status'] ?? 'Active',
        'createdAt' => $e['created_at']
    ];
}, $employees);

json_response(true, 'Employees retrieved successfully', $formatted);
