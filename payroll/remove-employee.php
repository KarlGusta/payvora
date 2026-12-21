
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

require_role([
    'platform_admin',
    'company_admin',
    'hr_manager',
    'payroll_manager'
]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

verify_csrf();

$user = current_user();

$companyId = (int) ($user['company_id'] ?? 0);
$runId = (int) ($_POST['run_id'] ?? 0);
$itemId = (int) ($_POST['item_id'] ?? 0);

if ($companyId <= 0 || $runId <= 0 || $itemId <= 0) {
    set_flash('error', 'Invalid payroll or employee record.');
    redirect('payroll/index.php');
}

try {

    $pdo->beginTransaction();

    // Lock the payroll run.
    $stmt = $pdo->prepare("
        SELECT id, status
        FROM payroll_runs
        WHERE id = ?
          AND company_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$runId, $companyId]);

    $run = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$run) {
        throw new Exception('Payroll run not found.');
    }

    // Only draft payroll runs can be modified.
    if ($run['status'] !== 'draft') {
        throw new Exception(
            'This payroll run is locked. Employees can only be removed from draft payroll runs.'
        );
    }

    // Lock and verify the employee payroll item.
    $stmt = $pdo->prepare("
        SELECT id
        FROM payroll_items
        WHERE id = ?
          AND payroll_run_id = ?
          AND company_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([
        $itemId,
        $runId,
        $companyId
    ]);

    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item) {
        throw new Exception(
            'Employee payroll record not found in this payroll run.'
        );
    }

    // Delete the employee's payroll components.
    $stmt = $pdo->prepare("
        DELETE FROM payroll_item_components
        WHERE payroll_item_id = ?
          AND company_id = ?
    ");

    $stmt->execute([
        $itemId,
        $companyId
    ]);

    // Delete the employee's payroll item.
    $stmt = $pdo->prepare("
        DELETE FROM payroll_items
        WHERE id = ?
          AND payroll_run_id = ?
          AND company_id = ?
    ");

    $stmt->execute([
        $itemId,
        $runId,
        $companyId
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception(
            'The employee payroll record could not be removed.'
        );
    }

    // Recalculate payroll totals from the remaining employees.
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_employees,
            COALESCE(SUM(gross_pay), 0) AS total_gross_pay,
            COALESCE(SUM(taxable_pay), 0) AS total_taxable_pay,
            COALESCE(SUM(total_employee_deductions), 0)
                AS total_employee_deductions,
            COALESCE(SUM(total_employer_contributions), 0)
                AS total_employer_contributions,
            COALESCE(SUM(net_pay), 0) AS total_net_pay
        FROM payroll_items
        WHERE payroll_run_id = ?
          AND company_id = ?
    ");

    $stmt->execute([
        $runId,
        $companyId
    ]);

    $totals = $stmt->fetch(PDO::FETCH_ASSOC);

    // Update payroll run summary.
    $stmt = $pdo->prepare("
        UPDATE payroll_runs
        SET
            total_employees = ?,
            total_gross_pay = ?,
            total_taxable_pay = ?,
            total_employee_deductions = ?,
            total_employer_contributions = ?,
            total_net_pay = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?
          AND company_id = ?
          AND status = 'draft'
    ");

    $stmt->execute([
        (int) $totals['total_employees'],
        $totals['total_gross_pay'],
        $totals['total_taxable_pay'],
        $totals['total_employee_deductions'],
        $totals['total_employer_contributions'],
        $totals['total_net_pay'],
        $runId,
        $companyId
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception(
            'Payroll totals could not be updated.'
        );
    }

    $pdo->commit();

    set_flash(
        'success',
        'Employee successfully removed from the payroll run.'
    );

    redirect('payroll/run.php?id=' . $runId);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Payroll employee removal error: ' . $e->getMessage());

    set_flash(
        'error',
        APP_DEBUG
            ? $e->getMessage()
            : 'Unable to remove employee from payroll.'
    );

    redirect('payroll/run.php?id=' . $runId);
}
