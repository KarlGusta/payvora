
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

require_permission('payroll.view');

$user = current_user();
$companyId = (int) ($user['company_id'] ?? 0);
$userId = (int) ($user['id'] ?? 0);
$runId = (int) ($_GET['id'] ?? 0);

if ($companyId <= 0 || $runId <= 0) {
    set_flash('error', 'Invalid payroll run.');
    redirect('payroll/index.php');
}

// Get payroll run details.
$stmt = $pdo->prepare("
    SELECT
        pr.*,
        pp.period_name,
        pp.start_date,
        pp.end_date,
        pp.payment_date,
        pp.country_id,
        c.name AS country_name,
        co.company_name
    FROM payroll_runs pr
    INNER JOIN payroll_periods pp
        ON pp.id = pr.payroll_period_id
    INNER JOIN countries c
        ON c.id = pp.country_id
    INNER JOIN companies co
        ON co.id = pr.company_id
    WHERE pr.id = ?
      AND pr.company_id = ?
    LIMIT 1
");

$stmt->execute([$runId, $companyId]);
$run = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$run) {
    set_flash('error', 'Payroll run not found.');
    redirect('payroll/index.php');
}

// Get employee payroll items and their payment totals.
$stmt = $pdo->prepare("
    SELECT
        pi.id,
        pi.employee_id,
        pi.contract_id,
        pi.basic_salary,
        pi.total_allowances,
        pi.total_overtime,
        pi.total_bonus,
        pi.gross_pay,
        pi.taxable_pay,
        pi.total_employee_deductions,
        pi.total_employer_contributions,
        pi.net_pay,
        pi.status,
        pi.payment_date,
        pi.payment_reference,

        e.employee_number,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.employment_status,

        COALESCE(payments.amount_paid, 0) AS amount_paid

    FROM payroll_items pi

    INNER JOIN employees e
        ON e.id = pi.employee_id
       AND e.company_id = pi.company_id

    LEFT JOIN (
        SELECT
            payroll_item_id,
            company_id,
            SUM(amount) AS amount_paid
        FROM payroll_item_payments
        WHERE company_id = ?
        GROUP BY payroll_item_id, company_id
    ) payments
        ON payments.payroll_item_id = pi.id
       AND payments.company_id = pi.company_id

    WHERE pi.payroll_run_id = ?
      AND pi.company_id = ?

    ORDER BY e.first_name ASC, e.last_name ASC
");

$stmt->execute([
    $companyId,
    $runId,
    $companyId
]);

$payrollItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get payment transaction history for this payroll run.
$stmt = $pdo->prepare("
    SELECT
        p.id,
        p.payroll_item_id,
        p.amount,
        p.currency_code,
        p.payment_method,
        p.payment_reference,
        p.payment_date,
        p.notes,
        p.created_at,
        u.name AS recorded_by_name
    FROM payroll_item_payments p
    LEFT JOIN users u
        ON u.id = p.recorded_by
    INNER JOIN payroll_items pi
        ON pi.id = p.payroll_item_id
       AND pi.company_id = p.company_id
    WHERE pi.payroll_run_id = ?
      AND p.company_id = ?
    ORDER BY p.payment_date DESC, p.id DESC
");

$stmt->execute([$runId, $companyId]);
$paymentHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group payment history by employee payroll item.
$paymentsByItem = [];

foreach ($paymentHistory as $payment) {
    $paymentsByItem[(int) $payment['payroll_item_id']][] = $payment;
}

// Calculate payment summary.
$totalPaid = 0;
$totalOutstanding = 0;
$totalFullyPaid = 0;

foreach ($payrollItems as $item) {

    $netPay = round((float) $item['net_pay'], 2);
    $amountPaid = round((float) $item['amount_paid'], 2);

    $outstanding = max(0, round($netPay - $amountPaid, 2));

    $totalPaid += $amountPaid;
    $totalOutstanding += $outstanding;

    if ($outstanding <= 0.001 && $netPay > 0) {
        $totalFullyPaid++;
    }
}

$totalPaid = round($totalPaid, 2);
$totalOutstanding = round($totalOutstanding, 2);

$pageTitle = 'Payroll Run';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';

$statusClasses = [
    'draft' => 'bg-gray-100 text-gray-700',
    'processing' => 'bg-blue-100 text-blue-700',
    'pending_approval' => 'bg-yellow-100 text-yellow-700',
    'approved' => 'bg-green-100 text-green-700',
    'paid' => 'bg-emerald-100 text-emerald-700',
    'cancelled' => 'bg-red-100 text-red-700',
];

$statusClass = $statusClasses[$run['status']] ?? 'bg-gray-100 text-gray-700';

$currency = $run['currency_code'];

$isDraft = $run['status'] === 'draft';

$isLocked = in_array(
    $run['status'],
    ['pending_approval', 'approved', 'paid', 'cancelled'],
    true
);

$canManagePayroll = has_role([
    'platform_admin',
    'company_admin',
    'hr_manager',
    'payroll_manager'
]);

$canRecordPayments = has_role('company_admin')
    && $run['status'] === 'approved';

$paymentMethods = [
    'bank_transfer' => 'Bank Transfer',
    'mpesa' => 'M-Pesa',
    'cash' => 'Cash',
    'cheque' => 'Cheque',
    'other' => 'Other',
];

?>

<main class="flex-1 p-6 lg:p-8">

    <div class="max-w-7xl mx-auto">

        <!-- Page Header -->

        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">

            <div>

                <a href="<?= e(app_url('payroll/index.php')) ?>"
                   class="text-sm text-gray-500 hover:text-gray-800">
                    Payroll
                </a>

                <h1 class="text-2xl font-bold text-gray-900 mt-2">
                    Payroll Run
                </h1>

                <p class="text-sm text-gray-500 mt-1">
                    <?= e($run['run_number']) ?>
                </p>

            </div>

            <div class="flex flex-wrap items-center gap-3">

                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?= e($statusClass) ?>">
                    <?= e(ucwords(str_replace('_', ' ', $run['status']))) ?>
                </span>

                <?php if ($isDraft && $canManagePayroll): ?>

                    <a href="<?= e(app_url('payroll/add-employees.php?id=' . $runId)) ?>"
                       class="inline-flex items-center justify-center px-5 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700">
                        Add Employees
                    </a>

                    <?php if (!empty($payrollItems)): ?>

                        <form method="POST"
                              action="<?= e(app_url('payroll/calculate.php')) ?>"
                              onsubmit="return confirm('Calculate or recalculate payroll for all employees in this run?');">

                            <?= csrf_field() ?>

                            <input type="hidden"
                                   name="run_id"
                                   value="<?= $runId ?>">

                            <button type="submit"
                                    class="inline-flex items-center justify-center px-5 py-2 bg-green-600 text-white rounded-lg text-sm font-medium hover:bg-green-700">
                                Calculate Payroll
                            </button>

                        </form>

                    <?php endif; ?>

                <?php endif; ?>

            </div>

        </div>

        <!-- Payment Feedback -->

        <?php if (($_GET['payment'] ?? '') === 'success'): ?>

            <div class="bg-green-50 border border-green-200 rounded-xl p-4 mb-6">

                <p class="text-sm font-medium text-green-800">
                    Payment recorded successfully.
                </p>

            </div>

        <?php elseif (($_GET['payment'] ?? '') === 'failed'): ?>

            <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">

                <p class="text-sm font-medium text-red-800">
                    Payment could not be recorded. Please check the payment details and try again.
                </p>

                <p class="text-xs text-red-700 mt-1">
                    The error has been recorded in the application error log.
                </p>

            </div>

        <?php endif; ?>

        <!-- Payroll Lock Notice -->

        <?php if ($isLocked): ?>

            <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-5 mb-6">

                <h2 class="text-sm font-semibold text-yellow-800">
                    Payroll Editing Locked
                </h2>

                <p class="text-sm text-yellow-700 mt-1">

                    <?php if ($run['status'] === 'pending_approval'): ?>

                        This payroll has been submitted for approval. Employee records and payroll calculations cannot be modified.

                    <?php elseif ($run['status'] === 'approved'): ?>

                        This payroll has been approved. Employee records and payroll calculations are locked. Authorised Company Admins can now record employee payments.

                    <?php elseif ($run['status'] === 'paid'): ?>

                        This payroll has been fully paid. Its financial records are locked.

                    <?php elseif ($run['status'] === 'cancelled'): ?>

                        This payroll run has been cancelled and cannot be modified.

                    <?php endif; ?>

                </p>

            </div>

        <?php endif; ?>

        <!-- Payroll Information -->

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 mb-8">

            <div class="bg-white rounded-xl border border-gray-200 p-5">

                <p class="text-sm text-gray-500">
                    Company
                </p>

                <h3 class="text-lg font-semibold text-gray-900 mt-2">
                    <?= e($run['company_name']) ?>
                </h3>

            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-5">

                <p class="text-sm text-gray-500">
                    Pay Period
                </p>

                <h3 class="text-lg font-semibold text-gray-900 mt-2">
                    <?= e($run['period_name']) ?>
                </h3>

                <p class="text-sm text-gray-500 mt-1">
                    <?= e($run['country_name']) ?>
                </p>

                <p class="text-xs text-gray-500 mt-2">
                    <?= e(date('d M Y', strtotime($run['start_date']))) ?>
                    to
                    <?= e(date('d M Y', strtotime($run['end_date']))) ?>
                </p>

            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-5">

                <p class="text-sm text-gray-500">
                    Payment Date
                </p>

                <h3 class="text-lg font-semibold text-gray-900 mt-2">
                    <?= !empty($run['payment_date'])
                        ? e(date('d M Y', strtotime($run['payment_date'])))
                        : 'Not set'
                    ?>
                </h3>

            </div>

        </div>

        <!-- Payroll Summary -->

        <div class="mb-8">

            <h2 class="text-lg font-semibold text-gray-900 mb-4">
                Payroll Summary
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">

                <div class="bg-white rounded-xl border border-gray-200 p-5">
                    <p class="text-sm text-gray-500">Employees</p>
                    <p class="text-2xl font-bold text-gray-900 mt-2">
                        <?= number_format((int) $run['total_employees']) ?>
                    </p>
                </div>

                <div class="bg-white rounded-xl border border-gray-200 p-5">
                    <p class="text-sm text-gray-500">Gross Pay</p>
                    <p class="text-2xl font-bold text-gray-900 mt-2">
                        <?= e($currency) ?>
                        <?= number_format((float) $run['total_gross_pay'], 2) ?>
                    </p>
                </div>

                <div class="bg-white rounded-xl border border-gray-200 p-5">
                    <p class="text-sm text-gray-500">Taxable Pay</p>
                    <p class="text-2xl font-bold text-gray-900 mt-2">
                        <?= e($currency) ?>
                        <?= number_format((float) $run['total_taxable_pay'], 2) ?>
                    </p>
                </div>

                <div class="bg-white rounded-xl border border-gray-200 p-5">
                    <p class="text-sm text-gray-500">Employee Deductions</p>
                    <p class="text-2xl font-bold text-gray-900 mt-2">
                        <?= e($currency) ?>
                        <?= number_format((float) $run['total_employee_deductions'], 2) ?>
                    </p>
                </div>

                <div class="bg-white rounded-xl border border-gray-200 p-5">
                    <p class="text-sm text-gray-500">Employer Contributions</p>
                    <p class="text-2xl font-bold text-gray-900 mt-2">
                        <?= e($currency) ?>
                        <?= number_format((float) $run['total_employer_contributions'], 2) ?>
                    </p>
                </div>

                <div class="bg-white rounded-xl border border-gray-200 p-5">
                    <p class="text-sm text-gray-500">Net Pay</p>
                    <p class="text-2xl font-bold text-green-700 mt-2">
                        <?= e($currency) ?>
                        <?= number_format((float) $run['total_net_pay'], 2) ?>
                    </p>
                </div>

            </div>

        </div>

        <!-- Payment Summary -->

        <?php if (in_array($run['status'], ['approved', 'paid'], true)): ?>

            <div class="mb-8">

                <h2 class="text-lg font-semibold text-gray-900 mb-4">
                    Payment Summary
                </h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">

                    <div class="bg-white rounded-xl border border-gray-200 p-5">

                        <p class="text-sm text-gray-500">
                            Total Net Pay
                        </p>

                        <p class="text-2xl font-bold text-gray-900 mt-2">
                            <?= e($currency) ?>
                            <?= number_format((float) $run['total_net_pay'], 2) ?>
                        </p>

                    </div>

                    <div class="bg-white rounded-xl border border-gray-200 p-5">

                        <p class="text-sm text-gray-500">
                            Total Paid
                        </p>

                        <p class="text-2xl font-bold text-green-700 mt-2">
                            <?= e($currency) ?>
                            <?= number_format($totalPaid, 2) ?>
                        </p>

                    </div>

                    <div class="bg-white rounded-xl border border-gray-200 p-5">

                        <p class="text-sm text-gray-500">
                            Outstanding Balance
                        </p>

                        <p class="text-2xl font-bold text-orange-700 mt-2">
                            <?= e($currency) ?>
                            <?= number_format($totalOutstanding, 2) ?>
                        </p>

                    </div>

                    <div class="bg-white rounded-xl border border-gray-200 p-5">

                        <p class="text-sm text-gray-500">
                            Employees Fully Paid
                        </p>

                        <p class="text-2xl font-bold text-gray-900 mt-2">
                            <?= number_format($totalFullyPaid) ?>
                            <span class="text-sm font-normal text-gray-500">
                                / <?= number_format(count($payrollItems)) ?>
                            </span>
                        </p>

                    </div>

                </div>

            </div>

        <?php endif; ?>

        <!-- Employee Payroll Items -->

        <div class="bg-white rounded-xl border border-gray-200 mb-8">

            <div class="p-5 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">

                <div>

                    <h2 class="text-lg font-semibold text-gray-900">
                        Employee Payroll Items
                    </h2>

                    <p class="text-sm text-gray-500 mt-1">
                        Employees included in this payroll run.
                    </p>

                </div>

                <?php if ($isDraft && $canManagePayroll): ?>

                    <a href="<?= e(app_url('payroll/add-employees.php?id=' . $runId)) ?>"
                       class="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                        + Add Employees
                    </a>

                <?php endif; ?>

            </div>

            <?php if (empty($payrollItems)): ?>

                <div class="p-10 text-center">

                    <h3 class="text-lg font-semibold text-gray-900">
                        No employees added yet
                    </h3>

                    <p class="text-sm text-gray-500 mt-2 max-w-lg mx-auto">
                        This payroll run is currently empty. Add employees with valid employment contracts before calculating payroll.
                    </p>

                    <?php if ($isDraft && $canManagePayroll): ?>

                        <a href="<?= e(app_url('payroll/add-employees.php?id=' . $runId)) ?>"
                           class="inline-flex items-center justify-center mt-5 px-5 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700">
                            Add Employees
                        </a>

                    <?php endif; ?>

                </div>

            <?php else: ?>

                <div class="overflow-x-auto">

                    <table class="min-w-full divide-y divide-gray-200">

                        <thead class="bg-gray-50">

                            <tr>

                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                    Employee
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Basic Salary
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Allowances
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Gross Pay
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Deductions
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Net Pay
                                </th>

                                <?php if (in_array($run['status'], ['approved', 'paid'], true)): ?>

                                    <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                        Paid
                                    </th>

                                    <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                        Outstanding
                                    </th>

                                <?php endif; ?>

                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                    Status
                                </th>

                                <?php if ($isDraft && $canManagePayroll): ?>

                                    <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                        Actions
                                    </th>

                                <?php elseif ($canRecordPayments): ?>

                                    <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                        Payment
                                    </th>

                                <?php endif; ?>

                            </tr>

                        </thead>

                        <tbody class="divide-y divide-gray-200">

                            <?php foreach ($payrollItems as $item): ?>

                                <?php

                                $employeeName = trim(
                                    $item['first_name'] . ' ' .
                                    ($item['middle_name'] ?? '') . ' ' .
                                    $item['last_name']
                                );

                                $itemNetPay = round((float) $item['net_pay'], 2);

                                $itemPaid = round((float) $item['amount_paid'], 2);

                                $itemOutstanding = max(
                                    0,
                                    round($itemNetPay - $itemPaid, 2)
                                );

                                $itemFullyPaid = $itemOutstanding <= 0.001
                                    && $itemNetPay > 0;

                                ?>

                                <tr>

                                    <td class="px-5 py-4">

                                        <p class="text-sm font-medium text-gray-900">
                                            <?= e($employeeName) ?>
                                        </p>

                                        <p class="text-xs text-gray-500 mt-1">
                                            <?= e($item['employee_number']) ?>
                                        </p>

                                        <?php if ($item['employment_status'] === 'on_leave'): ?>

                                            <p class="text-xs text-yellow-700 mt-1">
                                                On Leave, check leave records and pay treatment.
                                            </p>

                                        <?php endif; ?>

                                    </td>

                                    <td class="px-5 py-4 text-sm text-right whitespace-nowrap">
                                        <?= e($currency) ?>
                                        <?= number_format((float) $item['basic_salary'], 2) ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-right whitespace-nowrap">
                                        <?= e($currency) ?>
                                        <?= number_format((float) $item['total_allowances'], 2) ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-right whitespace-nowrap">
                                        <?= e($currency) ?>
                                        <?= number_format((float) $item['gross_pay'], 2) ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-right whitespace-nowrap">
                                        <?= e($currency) ?>
                                        <?= number_format((float) $item['total_employee_deductions'], 2) ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm font-semibold text-right whitespace-nowrap">
                                        <?= e($currency) ?>
                                        <?= number_format($itemNetPay, 2) ?>
                                    </td>

                                    <?php if (in_array($run['status'], ['approved', 'paid'], true)): ?>

                                        <td class="px-5 py-4 text-sm text-right whitespace-nowrap text-green-700">
                                            <?= e($currency) ?>
                                            <?= number_format($itemPaid, 2) ?>
                                        </td>

                                        <td class="px-5 py-4 text-sm text-right whitespace-nowrap <?= $itemOutstanding > 0.001 ? 'text-orange-700 font-semibold' : 'text-green-700' ?>">
                                            <?= e($currency) ?>
                                            <?= number_format($itemOutstanding, 2) ?>
                                        </td>

                                    <?php endif; ?>

                                    <td class="px-5 py-4 text-sm">

                                        <span class="inline-flex px-2 py-1 rounded-full text-xs font-medium <?= e($statusClasses[$item['status']] ?? 'bg-gray-100 text-gray-700') ?>">
                                            <?= e(ucwords(str_replace('_', ' ', $item['status']))) ?>
                                        </span>

                                    </td>

                                    <?php if ($isDraft && $canManagePayroll): ?>

                                        <td class="px-5 py-4 text-right">

                                            <form method="POST"
                                                  action="<?= e(app_url('payroll/remove-employee.php')) ?>"
                                                  onsubmit="return confirm('Are you sure you want to remove this employee from the payroll run? This action cannot be undone.');">

                                                <?= csrf_field() ?>

                                                <input type="hidden"
                                                       name="run_id"
                                                       value="<?= $runId ?>">

                                                <input type="hidden"
                                                       name="item_id"
                                                       value="<?= (int) $item['id'] ?>">

                                                <button type="submit"
                                                        class="text-sm font-medium text-red-600 hover:text-red-800">
                                                    Remove
                                                </button>

                                            </form>

                                        </td>

                                    <?php elseif ($canRecordPayments): ?>

                                        <td class="px-5 py-4 text-right">

                                            <?php if ($itemOutstanding > 0.001): ?>

                                                <button type="button"
                                                        onclick="document.getElementById('payment-form-<?= (int) $item['id'] ?>').classList.toggle('hidden')"
                                                        class="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                                                    Record Payment
                                                </button>

                                            <?php else: ?>

                                                <span class="text-sm font-medium text-green-700">
                                                    Fully Paid
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                    <?php endif; ?>

                                </tr>

                                <!-- Payment Form -->

                                <?php if ($canRecordPayments && $itemOutstanding > 0.001): ?>

                                    <tr id="payment-form-<?= (int) $item['id'] ?>"
                                        class="hidden bg-gray-50">

                                        <td colspan="10" class="px-5 py-6">

                                            <div class="max-w-3xl mx-auto">

                                                <h3 class="text-sm font-semibold text-gray-900 mb-4">
                                                    Record Payment, <?= e($employeeName) ?>
                                                </h3>

                                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">

                                                    <div>
                                                        <p class="text-xs text-gray-500">
                                                            Net Pay
                                                        </p>

                                                        <p class="text-sm font-semibold text-gray-900 mt-1">
                                                            <?= e($currency) ?>
                                                            <?= number_format($itemNetPay, 2) ?>
                                                        </p>
                                                    </div>

                                                    <div>
                                                        <p class="text-xs text-gray-500">
                                                            Already Paid
                                                        </p>

                                                        <p class="text-sm font-semibold text-green-700 mt-1">
                                                            <?= e($currency) ?>
                                                            <?= number_format($itemPaid, 2) ?>
                                                        </p>
                                                    </div>

                                                    <div>
                                                        <p class="text-xs text-gray-500">
                                                            Outstanding Balance
                                                        </p>

                                                        <p class="text-sm font-semibold text-orange-700 mt-1">
                                                            <?= e($currency) ?>
                                                            <?= number_format($itemOutstanding, 2) ?>
                                                        </p>
                                                    </div>

                                                </div>

                                                <form method="POST"
                                                      action="<?= e(app_url('payroll/record-payment.php')) ?>">

                                                    <?= csrf_field() ?>

                                                    <input type="hidden"
                                                           name="run_id"
                                                           value="<?= $runId ?>">

                                                    <input type="hidden"
                                                           name="item_id"
                                                           value="<?= (int) $item['id'] ?>">

                                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                                                        <div>

                                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                                Payment Amount (<?= e($currency) ?>)
                                                            </label>

                                                            <input type="number"
                                                                   name="amount"
                                                                   min="0.01"
                                                                   max="<?= e(number_format($itemOutstanding, 2, '.', '')) ?>"
                                                                   step="0.01"
                                                                   required
                                                                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                                                   placeholder="Enter amount">

                                                        </div>

                                                        <div>

                                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                                Payment Method
                                                            </label>

                                                            <select name="payment_method"
                                                                    required
                                                                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">

                                                                <option value="">
                                                                    Select method
                                                                </option>

                                                                <?php foreach ($paymentMethods as $methodCode => $methodName): ?>

                                                                    <option value="<?= e($methodCode) ?>">
                                                                        <?= e($methodName) ?>
                                                                    </option>

                                                                <?php endforeach; ?>

                                                            </select>

                                                        </div>

                                                        <div>

                                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                                Payment Date
                                                            </label>

                                                            <input type="date"
                                                                   name="payment_date"
                                                                   value="<?= e($run['payment_date'] ?: date('Y-m-d')) ?>"
                                                                   required
                                                                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">

                                                        </div>

                                                        <div>

                                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                                Transaction Reference
                                                            </label>

                                                            <input type="text"
                                                                   name="payment_reference"
                                                                   maxlength="150"
                                                                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                                                   placeholder="M-Pesa code or bank reference">

                                                        </div>

                                                        <div class="sm:col-span-2">

                                                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                                                Notes (Optional)
                                                            </label>

                                                            <textarea name="notes"
                                                                      rows="2"
                                                                      class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                                                      placeholder="Additional payment information"></textarea>

                                                        </div>

                                                    </div>

                                                    <div class="flex flex-wrap justify-end gap-3 mt-5">

                                                        <button type="button"
                                                                onclick="document.getElementById('payment-form-<?= (int) $item['id'] ?>').classList.add('hidden')"
                                                                class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100">
                                                            Cancel
                                                        </button>

                                                        <button type="submit"
                                                                onclick="return confirm('Record this employee payment?');"
                                                                class="px-5 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700">
                                                            Save Payment
                                                        </button>

                                                    </div>

                                                </form>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endif; ?>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

        <!-- Payment Transaction History -->

        <?php if (in_array($run['status'], ['approved', 'paid'], true)): ?>

            <div class="bg-white rounded-xl border border-gray-200 mb-8">

                <div class="p-5 border-b border-gray-200">

                    <h2 class="text-lg font-semibold text-gray-900">
                        Payment Transaction History
                    </h2>

                    <p class="text-sm text-gray-500 mt-1">
                        All payment transactions recorded for this payroll run.
                    </p>

                </div>

                <?php if (empty($paymentHistory)): ?>

                    <div class="p-8 text-center">

                        <p class="text-sm font-medium text-gray-900">
                            No payments recorded yet
                        </p>

                        <p class="text-sm text-gray-500 mt-1">
                            Payment transactions will appear here after they are recorded.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="overflow-x-auto">

                        <table class="min-w-full divide-y divide-gray-200">

                            <thead class="bg-gray-50">

                                <tr>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Employee
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Date
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Method
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Reference
                                    </th>

                                    <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                        Amount
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Recorded By
                                    </th>

                                    <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                        Receipt
                                    </th>

                                </tr>

                            </thead>

                            <tbody class="divide-y divide-gray-200">

                                <?php foreach ($paymentHistory as $payment): ?>

                                    <?php

                                    $paymentItem = null;

                                    foreach ($payrollItems as $payrollItem) {
                                        if ((int) $payrollItem['id'] === (int) $payment['payroll_item_id']) {
                                            $paymentItem = $payrollItem;
                                            break;
                                        }
                                    }

                                    $paymentEmployeeName = $paymentItem
                                        ? trim(
                                            $paymentItem['first_name'] . ' ' .
                                            ($paymentItem['middle_name'] ?? '') . ' ' .
                                            $paymentItem['last_name']
                                        )
                                        : 'Unknown employee';

                                    ?>

                                    <tr>

                                        <td class="px-5 py-4 text-sm font-medium text-gray-900">
                                            <?= e($paymentEmployeeName) ?>
                                        </td>

                                        <td class="px-5 py-4 text-sm text-gray-600 whitespace-nowrap">
                                            <?= e(date('d M Y', strtotime($payment['payment_date']))) ?>
                                        </td>

                                        <td class="px-5 py-4 text-sm text-gray-600">
                                            <?= e($paymentMethods[$payment['payment_method']] ?? ucwords(str_replace('_', ' ', $payment['payment_method']))) ?>
                                        </td>

                                        <td class="px-5 py-4 text-sm text-gray-600">
                                            <?= e($payment['payment_reference'] ?: 'Not provided') ?>
                                        </td>

                                        <td class="px-5 py-4 text-sm font-semibold text-right whitespace-nowrap">
                                            <?= e($payment['currency_code']) ?>
                                            <?= number_format((float) $payment['amount'], 2) ?>
                                        </td>

                                        <td class="px-5 py-4 text-sm text-gray-600">
                                            <?= e($payment['recorded_by_name'] ?? 'Unknown') ?>
                                        </td>

                                        <td class="px-5 py-4 text-right whitespace-nowrap">

                                            <a href="<?= e(app_url(
                                                'payroll/payment-receipt.php?id=' . (int) $payment['id']
                                            )) ?>"
                                               target="_blank"
                                               rel="noopener noreferrer"
                                               class="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                                                View Receipt
                                            </a>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </div>

        <?php endif; ?>

        <!-- Back Button -->

        <div class="mt-6">

            <a href="<?= e(app_url('payroll/index.php')) ?>"
               class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">
                Back to Payroll
            </a>

        </div>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
