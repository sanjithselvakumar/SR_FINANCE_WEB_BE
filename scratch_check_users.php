<?php
require_once __DIR__ . '/config/db.php';
$stmt = $pdo->query("SELECT id, employee_id, name, email, role, division_id, status FROM users");
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_PRETTY_PRINT);
