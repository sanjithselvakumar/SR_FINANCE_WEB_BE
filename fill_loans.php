<?php
require 'config/db.php';

try {
    // 1. Get all customers
    $stmt = $pdo->query("SELECT id, customer_id, division_id FROM customers");
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Allowed amounts: 10000, 20000, 30000, 40000, 50000 ... 200000
    $allowedAmounts = [];
    for ($i = 10000; $i <= 200000; $i += 10000) {
        $allowedAmounts[] = $i;
    }

    $count = 0;

    foreach ($customers as $c) {
        $c_id = $c['id'];
        $c_code = $c['customer_id'];
        $d_id = $c['division_id'];

        // Check if customer already has an active or overdue loan
        $checkStmt = $pdo->prepare("SELECT id FROM loans WHERE customer_id = ? AND status IN ('Active', 'Overdue')");
        $checkStmt->execute([$c_id]);
        if ($checkStmt->rowCount() > 0) {
            continue; // Skip, they already have a loan
        }

        // Generate random amount
        $randomKey = array_rand($allowedAmounts);
        $amount = $allowedAmounts[$randomKey];

        // Basic calculation: 10% interest
        $interest = 10;
        $totalPayable = $amount + ($amount * ($interest / 100));
        
        // Check existing loans for this customer to determine suffix letter
        $loansStmt = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE customer_id = ?");
        $loansStmt->execute([$c_id]);
        $existingCount = (int)$loansStmt->fetchColumn();
        $letterSuffix = chr(65 + ($existingCount % 26));
        $loanNum = "{$c_code}-{$letterSuffix}";
        $date = date('Y-m-d');
        
        $insert = $pdo->prepare("
            INSERT INTO loans 
            (loan_number, customer_id, division_id, principal_amount, interest_rate, total_payable, paid_amount, remaining_balance, loan_type, collection_type, status, loan_date) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $insert->execute([
            $loanNum,
            $c_id,
            $d_id,
            $amount,
            $interest,
            $totalPayable,
            0,
            $totalPayable,
            'Personal Finance Loan',
            'Daily',
            'Active',
            $date
        ]);

        $count++;
    }

    echo "Successfully generated loans for $count customers.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
