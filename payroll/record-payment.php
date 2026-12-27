
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

// Only Company Admins can record payroll payments.
require_role('company_admin');

// Check granular payroll payment permission.
require_permission('payroll.payments');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

verify_csrf();

$user = current_user();
$userId = (int) $user['id'];
$companyId = (int) $user['company_id'];

$runId = filter_input(INPUT_POST, 'run_id', FILTER_VALIDATE_INT);
$itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);

$amountInput = trim($_POST['amount'] ?? '');
$paymentMethod = trim($_POST['payment_method'] ?? '');
$paymentReference = trim($_POST['payment_reference'] ?? '');
$paymentDate = trim($_POST['payment_date'] ?? '');
$notes = trim($_POST['notes'] ?? '');

if (!$runId || $runId < 1 || !$itemId || $itemId < 1) {
    http_response_code(400);
    exit('Invalid payroll or employee record.');
}

$redirectUrl = 'run.php?id=' . $runId;

try {

    // Validate payment amount.
    if ($amountInput === '' || !is_numeric($amountInput)) {
        throw new Exception('Enter a valid payment amount.');
    }

    $amount = round((float) $amountInput, 2);

    if ($amount <= 0) {
        throw new Exception('Payment amount must be greater than zero.');
    }

    // Validate payment method.
    $allowedMethods = [
        'bank_transfer',
        'mpesa',
        'cash',
        'cheque',
        'other'
    ];

    if (!in_array($paymentMethod, $allowedMethods, true)) {
        throw new Exception('Select a valid payment method.');
    }

    // Validate payment date.
    $dateObject = DateTime::createFromFormat('!Y-m-d', $paymentDate);

    if (
        !$dateObject ||
        $dateObject->format('Y-m-d') !== $paymentDate
    ) {
        throw new Exception('Enter a valid payment date.');
    }

    if (strlen($paymentReference) > 150) {
        throw new Exception('Payment reference is too long.');
    }

    $pdo->beginTransaction();

    // Lock payroll run.
    $stmt = $pdo->prepare("
        SELECT *
        FROM payroll_runs
        WHERE id = ?
          AND company_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$runId, $companyId]);
    $run = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$run) {
        throw new Exception('Payroll run not found.');
    }

    if ($run['status'] !== 'approved') {
        throw new Exception(
            'Payments can only be recorded for approved payroll runs.'
        );
    }

    // Lock employee payroll item.
    $stmt = $pdo->prepare("
        SELECT *
        FROM payroll_items
        WHERE id = ?
          AND payroll_run_id = ?
          AND company_id = ?
        FOR UPDATE
    ");

    $stmt->execute([
        $itemId,
        $runId,
        $companyId
    ]);

    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        throw new Exception('Employee payroll record not found.');
    }

    if (!in_array($item['status'], ['approved', 'paid'], true)) {
        throw new Exception(
            'This employee payroll record is not approved for payment.'
        );
    }

    if ($item['status'] === 'paid') {
        throw new Exception('This employee has already been fully paid.');
    }

    if ($item['currency_code'] !== $run['currency_code']) {
        throw new Exception('Payment currency does not match payroll currency.');
    }

    // Calculate payments already recorded.
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0)
        FROM payroll_item_payments
        WHERE payroll_item_id = ?
          AND company_id = ?
    ");

    $stmt->execute([$itemId, $companyId]);

    $alreadyPaid = round((float) $stmt->fetchColumn(), 2);
    $netPay = round((float) $item['net_pay'], 2);

    $outstanding = round($netPay - $alreadyPaid, 2);

    if ($outstanding <= 0) {
        throw new Exception('No outstanding payment remains for this employee.');
    }

    if ($amount > $outstanding + 0.001) {
        throw new Exception(
            'Payment exceeds the outstanding balance of ' .
            number_format($outstanding, 2) . ' ' .
            $item['currency_code'] . '.'
        );
    }

    // Record the payment transaction.
    $stmt = $pdo->prepare("
        INSERT INTO payroll_item_payments (
            company_id,
            payroll_item_id,
            currency_code,
            amount,
            payment_method,
            payment_reference,
            payment_date,
            recorded_by,
            notes,
            created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");

    $stmt->execute([
        $companyId,
        $itemId,
        $item['currency_code'],
        $amount,
        $paymentMethod,
        $paymentReference !== '' ? $paymentReference : null,
        $paymentDate,
        $userId,
        $notes !== '' ? $notes : null
    ]);

    // Calculate the new total paid amount.
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount), 0)
        FROM payroll_item_payments
        WHERE payroll_item_id = ?
          AND company_id = ?
    ");

    $stmt->execute([$itemId, $companyId]);

    $totalPaid = round((float) $stmt->fetchColumn(), 2);

    $remainingBalance = round($netPay - $totalPaid, 2);

    // Mark employee as paid only after full payment.
    if ($remainingBalance <= 0.001) {

        $stmt = $pdo->prepare("
            UPDATE payroll_items
            SET status = 'paid',
                payment_date = ?,
                payment_reference = ?,
                updated_at = NOW()
            WHERE id = ?
              AND company_id = ?
              AND status = 'approved'
        ");

        $stmt->execute([
            $paymentDate,
            $paymentReference !== '' ? $paymentReference : null,
            $itemId,
            $companyId
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception(
                'Employee payment status could not be updated.'
            );
        }
    }

    // Check whether every employee has been fully paid.
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_employees,
            COALESCE(
                SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END),
                0
            ) AS paid_employees
        FROM payroll_items
        WHERE payroll_run_id = ?
          AND company_id = ?
    ");

    $stmt->execute([$runId, $companyId]);

    $paymentTotals = $stmt->fetch(PDO::FETCH_ASSOC);

    $totalEmployees = (int) $paymentTotals['total_employees'];
    $paidEmployees = (int) $paymentTotals['paid_employees'];

    // Mark the entire payroll run as paid only when
    // every employee has received their full net pay.
    if ($totalEmployees > 0 && $totalEmployees === $paidEmployees) {

        $stmt = $pdo->prepare("
            UPDATE payroll_runs
            SET status = 'paid',
                paid_at = NOW(),
                updated_at = NOW()
            WHERE id = ?
              AND company_id = ?
              AND status = 'approved'
        ");

        $stmt->execute([$runId, $companyId]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception('Payroll run could not be marked as paid.');
        }
    }

    $pdo->commit();

    header(
        'Location: ' . $redirectUrl . '&payment=success'
    );
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Payroll payment error: ' . $e->getMessage());

    header(
        'Location: ' . $redirectUrl . '&payment=failed'
    );
    exit;
}
