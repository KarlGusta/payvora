
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

// Only Company Admins can approve payroll.
require_role('company_admin');

// Check granular payroll approval permission.
require_permission('payroll.approve');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

verify_csrf();

$user = current_user();
$userId = (int) $user['id'];
$companyId = (int) $user['company_id'];

$runId = filter_input(INPUT_POST, 'run_id', FILTER_VALIDATE_INT);

if (!$runId || $runId < 1) {
    http_response_code(400);
    exit('Invalid payroll run.');
}

$redirectUrl = 'review.php?id=' . $runId;

try {
    $pdo->beginTransaction();

    // Lock the payroll run.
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

    if ($run['status'] !== 'pending_approval') {
        throw new Exception('Only payroll awaiting approval can be approved.');
    }

    // Retrieve the original submission record.
    $stmt = $pdo->prepare("
        SELECT performed_by
        FROM payroll_approval_logs
        WHERE payroll_run_id = ?
          AND company_id = ?
          AND action = 'submitted'
        ORDER BY id DESC
        LIMIT 1
    ");

    $stmt->execute([$runId, $companyId]);
    $submission = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$submission) {
        throw new Exception('Payroll submission audit record was not found.');
    }

    // Enforce separation of duties.
    if ((int) $submission['performed_by'] === $userId) {
        throw new Exception(
            'You cannot approve a payroll that you submitted. Another Company Admin must approve it.'
        );
    }

    // Lock employee payroll records.
    $stmt = $pdo->prepare("
        SELECT id
        FROM payroll_items
        WHERE payroll_run_id = ?
          AND company_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$runId, $companyId]);
    $lockedItems = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Recalculate payroll totals.
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_employees,
            COALESCE(SUM(gross_pay), 0) AS total_gross_pay,
            COALESCE(SUM(taxable_pay), 0) AS total_taxable_pay,
            COALESCE(SUM(total_employee_deductions), 0) AS total_employee_deductions,
            COALESCE(SUM(total_employer_contributions), 0) AS total_employer_contributions,
            COALESCE(SUM(net_pay), 0) AS total_net_pay,
            COALESCE(SUM(CASE WHEN status <> 'calculated' THEN 1 ELSE 0 END), 0) AS invalid_items,
            COALESCE(SUM(CASE WHEN net_pay < 0 THEN 1 ELSE 0 END), 0) AS negative_net_pay
        FROM payroll_items
        WHERE payroll_run_id = ?
          AND company_id = ?
    ");

    $stmt->execute([$runId, $companyId]);
    $totals = $stmt->fetch(PDO::FETCH_ASSOC);

    if ((int) $totals['total_employees'] < 1) {
        throw new Exception('This payroll run has no employees.');
    }

    if ((int) $totals['invalid_items'] > 0) {
        throw new Exception('Some payroll items are not in calculated status.');
    }

    if ((int) $totals['negative_net_pay'] > 0) {
        throw new Exception('Payroll contains negative net pay.');
    }

    // Verify payroll run totals against employee records.
    $checks = [
        'total_employees' => (int) $totals['total_employees'],
        'total_gross_pay' => (float) $totals['total_gross_pay'],
        'total_taxable_pay' => (float) $totals['total_taxable_pay'],
        'total_employee_deductions' => (float) $totals['total_employee_deductions'],
        'total_employer_contributions' => (float) $totals['total_employer_contributions'],
        'total_net_pay' => (float) $totals['total_net_pay']
    ];

    foreach ($checks as $field => $calculatedValue) {
        $storedValue = (float) $run[$field];

        if ($field === 'total_employees') {
            if ((int) $storedValue !== (int) $calculatedValue) {
                throw new Exception('Employee count does not match payroll totals.');
            }
        } elseif (
            abs(round($storedValue, 2) - round($calculatedValue, 2)) > 0.01
        ) {
            throw new Exception('Payroll totals do not reconcile.');
        }
    }

    // Approve the payroll run.
    $stmt = $pdo->prepare("
        UPDATE payroll_runs
        SET status = 'approved',
            approved_by = ?,
            approved_at = NOW(),
            updated_at = NOW()
        WHERE id = ?
          AND company_id = ?
          AND status = 'pending_approval'
    ");

    $stmt->execute([$userId, $runId, $companyId]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception('Payroll approval could not be completed.');
    }

    // Update individual employee payroll records.
    $stmt = $pdo->prepare("
        UPDATE payroll_items
        SET status = 'approved',
            updated_at = NOW()
        WHERE payroll_run_id = ?
          AND company_id = ?
          AND status = 'calculated'
    ");

    $stmt->execute([$runId, $companyId]);

    if ($stmt->rowCount() !== (int) $totals['total_employees']) {
        throw new Exception('Not all employee payroll records could be approved.');
    }

    // Record the approval in the audit trail.
    $notes = trim($_POST['notes'] ?? '');

    if ($notes === '') {
        $notes = 'Payroll approved by Company Admin.';
    }

    $stmt = $pdo->prepare("
        INSERT INTO payroll_approval_logs (
            company_id,
            payroll_run_id,
            action,
            performed_by,
            notes,
            created_at
        ) VALUES (?, ?, 'approved', ?, ?, NOW())
    ");

    $stmt->execute([
        $companyId,
        $runId,
        $userId,
        $notes
    ]);

    $pdo->commit();

    header('Location: ' . $redirectUrl . '&approval=success');
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Payroll approval error: ' . $e->getMessage());

    header('Location: ' . $redirectUrl . '&approval=failed');
    exit;
}
