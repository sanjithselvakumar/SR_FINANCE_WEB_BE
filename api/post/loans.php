<?php
// api/post/loans.php - Create/Update Loan Endpoint (Admin Only)

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);
require_admin($user);

$input = get_json_input();

$customerIdParam = trim($input['customerId'] ?? $input['customer_id'] ?? '');
$loanAmount = isset($input['loanAmount']) 
    ? (float)$input['loanAmount'] 
    : (isset($input['totalPayable']) ? (float)$input['totalPayable'] : (float)($input['principalAmount'] ?? $input['amount'] ?? 0));
$loanType = trim($input['loanType'] ?? 'Personal Finance Loan');
$collectionType = trim($input['collectionType'] ?? 'Daily');
$installmentAmount = isset($input['installmentAmount']) ? (float)$input['installmentAmount'] : 0.0;
$loanDate = trim($input['loanDate'] ?? date('Y-m-d'));
$endDate = !empty($input['endDate']) ? trim($input['endDate']) : null;

if ($customerIdParam === '' || $loanAmount <= 0) {
    json_response(false, 'Customer ID and positive loan amount are required', null, 422);
}

// Fetch Customer
$custStmt = $pdo->prepare("SELECT * FROM customers WHERE id = :id OR customer_id = :code LIMIT 1");
$custStmt->execute(['id' => $customerIdParam, 'code' => $customerIdParam]);
$customer = $custStmt->fetch();

if (!$customer) {
    json_response(false, 'Customer not found', null, 404);
}

// Upfront Interest Deduction Logic (Daily Collection Logic):
// e.g. Loan Amount = 10,000, Interest Rate = 15% (1,500)
// Disbursed Amount (Given to customer in hand) = 8,500
// Total Payable by customer = 10,000 (Customer only repays the 10,000 loan amount)
$interestRate = isset($input['interestRate']) ? (float)$input['interestRate'] : 15.0;
$interestDeduction = ($loanAmount * $interestRate) / 100;
$disbursedAmount = isset($input['disbursedAmount']) ? (float)$input['disbursedAmount'] : ($loanAmount - $interestDeduction);

$totalPayable = isset($input['totalPayable']) 
    ? (float)$input['totalPayable'] 
    : (isset($input['totalAmount']) ? (float)$input['totalAmount'] : $loanAmount);

$remainingBalance = $totalPayable;

// Generate Loan Number: Customer ID + Letters (A, B, C, D...)
// e.g. Customer ID 123 -> 123-A; second loan -> 123-B; third loan -> 123-C, etc.
$custCode = trim($customer['customer_id'] ?? '');
if (!preg_match('/^[0-9]+$/', $custCode)) {
    $custCode = (string)$customer['id'];
}

// Suffix generator helper: 0 -> A, 1 -> B, ..., 25 -> Z, 26 -> AA, etc.
$getSuffixLetter = function($idx) {
    $suffix = '';
    while ($idx >= 0) {
        $suffix = chr(65 + ($idx % 26)) . $suffix;
        $idx = intdiv($idx, 26) - 1;
    }
    return $suffix;
};

// Fetch existing loan numbers for this customer
$loansStmt = $pdo->prepare("SELECT loan_number FROM loans WHERE customer_id = :cid ORDER BY id ASC");
$loansStmt->execute(['cid' => $customer['id']]);
$existingLoanNumbers = $loansStmt->fetchAll(PDO::FETCH_COLUMN);

$usedSuffixes = [];
$pattern = '/^' . preg_quote($custCode, '/') . '-([A-Z]+)$/i';
foreach ($existingLoanNumbers as $num) {
    if (preg_match($pattern, trim($num), $m)) {
        $usedSuffixes[strtoupper($m[1])] = true;
    }
}

// Find the first unused letter suffix: A, B, C, D...
$letterIdx = 0;
$loanNumber = '';
while (true) {
    $candSuffix = $getSuffixLetter($letterIdx);
    $candLoanNumber = "{$custCode}-{$candSuffix}";
    if (!isset($usedSuffixes[$candSuffix])) {
        // Verify candidate loan number does not clash in table
        $chk = $pdo->prepare("SELECT id FROM loans WHERE loan_number = :ln LIMIT 1");
        $chk->execute(['ln' => $candLoanNumber]);
        if (!$chk->fetch()) {
            $loanNumber = $candLoanNumber;
            break;
        }
    }
    $letterIdx++;
}

$insertStmt = $pdo->prepare("
    INSERT INTO loans (loan_number, customer_id, division_id, loan_type, principal_amount, interest_rate, total_payable, paid_amount, remaining_balance, loan_date, end_date, collection_type, installment_amount, status)
    VALUES (:loan_num, :cust_id, :div_id, :loan_type, :principal, :rate, :total, 0.00, :remaining, :loan_date, :end_date, :coll_type, :inst_amt, 'Active')
");

$insertStmt->execute([
    'loan_num' => $loanNumber,
    'cust_id' => $customer['id'],
    'div_id' => $customer['division_id'],
    'loan_type' => $loanType,
    'principal' => $disbursedAmount,
    'rate' => $interestRate,
    'total' => $totalPayable,
    'remaining' => $remainingBalance,
    'loan_date' => $loanDate,
    'end_date' => $endDate,
    'coll_type' => $collectionType,
    'inst_amt' => $installmentAmount
]);

$newId = (int)$pdo->lastInsertId();

json_response(true, 'Loan created successfully', [
    'id' => $newId,
    'loanNumber' => $loanNumber,
    'customerId' => (int)$customer['id'],
    'customerCode' => $custCode,
    'customerName' => $customer['name'],
    'divisionId' => (int)$customer['division_id'],
    'division' => "DIV{$customer['division_id']}",
    'loanType' => $loanType,
    'loanAmount' => $loanAmount,
    'principalAmount' => $disbursedAmount,
    'disbursedAmount' => $disbursedAmount,
    'interestRate' => $interestRate,
    'interestAmount' => $interestDeduction,
    'totalPayable' => $totalPayable,
    'paidAmount' => 0.00,
    'remainingBalance' => $remainingBalance,
    'loanDate' => $loanDate,
    'endDate' => $endDate,
    'collectionType' => $collectionType,
    'installmentAmount' => $installmentAmount,
    'status' => 'Active'
], 201);
