<?php
// api/get/dashboard.php - Admin & Employee Dashboard Statistics

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);

// Determine division filter based on user role and query param
$requestedDiv = $_GET['division'] ?? 'all';

if ($user['role'] === 'employee') {
    // Employees can only access their own division statistics
    $divisionId = (int)$user['division_id'];
} else {
    // Admin can access all or specific division
    if ($requestedDiv === 'all' || empty($requestedDiv)) {
        $divisionId = null;
    } else {
        $divisionId = (int)$requestedDiv;
    }
}

// 1. Today's Collection Sum & Total Collection Sum
$collSql = "SELECT COALESCE(SUM(amount), 0) AS total FROM collections WHERE (collection_date = CURDATE() OR (collection_date IN ('0000-00-00', '') AND DATE(created_at) = CURDATE()))";
$params = [];
if ($divisionId !== null) {
    $collSql .= " AND division_id = :div_id";
    $params['div_id'] = $divisionId;
}
$stmt = $pdo->prepare($collSql);
$stmt->execute($params);
$todayCollection = (float)$stmt->fetchColumn();

$allCollSql = "SELECT COALESCE(SUM(amount), 0) AS total FROM collections WHERE 1=1";
$allParams = [];
if ($divisionId !== null) {
    $allCollSql .= " AND division_id = :div_id";
    $allParams['div_id'] = $divisionId;
}
$allStmt = $pdo->prepare($allCollSql);
$allStmt->execute($allParams);
$totalCollection = (float)$allStmt->fetchColumn();

// 2. Active Employee Count
$empSql = "SELECT COUNT(*) FROM users WHERE role = 'employee' AND status = 'Active'";
$params = [];
if ($divisionId !== null) {
    $empSql .= " AND division_id = :div_id";
    $params['div_id'] = $divisionId;
}
$stmt = $pdo->prepare($empSql);
$stmt->execute($params);
$employeeCount = (int)$stmt->fetchColumn();

// 3. Active Customer Count
$custSql = "SELECT COUNT(*) FROM customers WHERE status = 'Active'";
$params = [];
if ($divisionId !== null) {
    $custSql .= " AND division_id = :div_id";
    $params['div_id'] = $divisionId;
}
$stmt = $pdo->prepare($custSql);
$stmt->execute($params);
$customerCount = (int)$stmt->fetchColumn();

// 4. Pending Change Requests Count
$reqSql = "SELECT COUNT(*) FROM change_requests cr JOIN customers c ON cr.customer_id = c.id WHERE cr.status = 'pending'";
$params = [];
if ($divisionId !== null) {
    $reqSql .= " AND c.division_id = :div_id";
    $params['div_id'] = $divisionId;
}
$stmt = $pdo->prepare($reqSql);
$stmt->execute($params);
$pendingRequests = (int)$stmt->fetchColumn();

json_response(true, 'Dashboard stats retrieved', [
    'todayCollection' => $todayCollection,
    'totalCollection' => $totalCollection,
    'employees' => $employeeCount,
    'customers' => $customerCount,
    'pendingRequests' => $pendingRequests
]);
