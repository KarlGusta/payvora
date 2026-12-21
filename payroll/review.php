
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

$user = current_user();
$userId = (int) ($user['id'] ?? 0);
$companyId = (int) ($user['company_id'] ?? 0);
$runId = (int) ($_GET['id'] ?? 0);

if ($companyId <= 0 || $runId <= 0) {
    set_flash('error', 'Invalid payroll run.');
    redirect('payroll/index.php');
}

// Load payroll run.
$stmt = $pdo->prepare("
    SELECT
        pr.*,
        pp.period_name,
        pp.start_date,
        pp.end_date,
        pp.payment_date,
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

// Load employee payroll items.
$stmt = $pdo->prepare("
    SELECT
        pi.*,
        e.employee_number,
        e.first_name,
        e.middle_name,
        e.last_name
    FROM payroll_items pi
    INNER JOIN employees e
        ON e.id = pi.employee_id
       AND e.company_id = pi.company_id
    WHERE pi.payroll_run_id = ?
      AND pi.company_id = ?
    ORDER BY e.first_name, e.last_name
");

$stmt->execute([$runId, $companyId]);
$payrollItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Determine expected employee payroll status.
$expectedItemStatus = in_array(
    $run['status'],
    ['approved', 'paid'],
    true
) ? 'approved' : 'calculated';

// Calculate totals from individual employee records.
$calculatedTotals = [
    'employees' => count($payrollItems),
    'gross' => 0,
    'taxable' => 0,
    'deductions' => 0,
    'contributions' => 0,
    'net' => 0,
];

$allCalculated = !empty($payrollItems);
$noNegativeNetPay = true;

foreach ($payrollItems as $item) {

    if ($item['status'] !== $expectedItemStatus) {
        $allCalculated = false;
    }

    if ((float) $item['net_pay'] < 0) {
        $noNegativeNetPay = false;
    }

    $calculatedTotals['gross'] += (float) $item['gross_pay'];
    $calculatedTotals['taxable'] += (float) $item['taxable_pay'];
    $calculatedTotals['deductions'] += (float) $item['total_employee_deductions'];
    $calculatedTotals['contributions'] += (float) $item['total_employer_contributions'];
    $calculatedTotals['net'] += (float) $item['net_pay'];
}

// Round totals to two decimal places.
foreach ($calculatedTotals as $key => $value) {
    if ($key !== 'employees') {
        $calculatedTotals[$key] = round($value, 2);
    }
}

// Compare employee totals with payroll run totals.
$checks = [
    'employees' => $calculatedTotals['employees'] === (int) $run['total_employees'],
    'gross' => abs($calculatedTotals['gross'] - (float) $run['total_gross_pay']) < 0.01,
    'taxable' => abs($calculatedTotals['taxable'] - (float) $run['total_taxable_pay']) < 0.01,
    'deductions' => abs($calculatedTotals['deductions'] - (float) $run['total_employee_deductions']) < 0.01,
    'contributions' => abs($calculatedTotals['contributions'] - (float) $run['total_employer_contributions']) < 0.01,
    'net' => abs($calculatedTotals['net'] - (float) $run['total_net_pay']) < 0.01,
];

$totalsMatch = !in_array(false, $checks, true);

$reviewPassed = (
    !empty($payrollItems) &&
    $allCalculated &&
    $noNegativeNetPay &&
    $totalsMatch
);

// Submission permissions.
$canSubmitPayroll = has_role([
    'platform_admin',
    'company_admin',
    'hr_manager',
    'payroll_manager'
]);

// Find the original payroll submitter.
$stmt = $pdo->prepare("
    SELECT
        pal.performed_by,
        u.name AS submitter_name,
        pal.created_at AS submitted_at
    FROM payroll_approval_logs pal
    LEFT JOIN users u
        ON u.id = pal.performed_by
    WHERE pal.payroll_run_id = ?
      AND pal.company_id = ?
      AND pal.action = 'submitted'
    ORDER BY pal.id DESC
    LIMIT 1
");

$stmt->execute([$runId, $companyId]);
$submission = $stmt->fetch(PDO::FETCH_ASSOC);

$submitterId = $submission
    ? (int) $submission['performed_by']
    : 0;

$isSubmitter = $submitterId > 0 && $submitterId === $userId;

// Approval permissions.
$canApprovePayroll = (
    has_role('company_admin') &&
    $run['status'] === 'pending_approval' &&
    !$isSubmitter &&
    $reviewPassed
);

// Status styling.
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

$pageTitle = 'Payroll Review';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';

?>

<main class="flex-1 p-6 lg:p-8">

    <div class="max-w-7xl mx-auto">

        <div class="mb-8">

            <a href="<?= e(app_url('payroll/run.php?id=' . $runId)) ?>"
               class="text-sm text-gray-500 hover:text-gray-800">
                Payroll Run
            </a>

            <h1 class="text-2xl font-bold text-gray-900 mt-2">
                Payroll Review
            </h1>

            <p class="text-sm text-gray-500 mt-1">
                Review payroll figures and validation checks before approval.
            </p>

        </div>

        <!-- Run Information -->

        <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">

            <div class="flex flex-col md:flex-row md:justify-between gap-4">

                <div>
                    <p class="text-sm text-gray-500">Payroll Run</p>

                    <h2 class="text-lg font-semibold text-gray-900 mt-1">
                        <?= e($run['run_number']) ?>
                    </h2>

                    <p class="text-sm text-gray-500 mt-2">
                        <?= e($run['company_name']) ?>
                    </p>
                </div>

                <div>
                    <span class="inline-flex px-3 py-1 rounded-full text-sm font-medium <?= e($statusClass) ?>">
                        <?= e(ucwords(str_replace('_', ' ', $run['status']))) ?>
                    </span>

                    <p class="text-sm text-gray-500 mt-3">
                        <?= e($run['period_name']) ?>
                    </p>

                    <p class="text-xs text-gray-500 mt-1">
                        <?= e(date('d M Y', strtotime($run['start_date']))) ?>
                        to
                        <?= e(date('d M Y', strtotime($run['end_date']))) ?>
                    </p>
                </div>

            </div>

        </div>

        <!-- Validation Results -->

        <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">

            <h2 class="text-lg font-semibold text-gray-900">
                Validation Checks
            </h2>

            <p class="text-sm text-gray-500 mt-1 mb-5">
                The system checks employee records and payroll totals.
            </p>

            <div class="space-y-4">

                <div class="flex items-center justify-between gap-4">

                    <div>
                        <p class="text-sm font-medium text-gray-900">
                            Employees included
                        </p>

                        <p class="text-xs text-gray-500">
                            At least one employee must be included.
                        </p>
                    </div>

                    <?php if (!empty($payrollItems)): ?>
                        <span class="text-sm font-semibold text-green-700">Passed</span>
                    <?php else: ?>
                        <span class="text-sm font-semibold text-red-700">Failed</span>
                    <?php endif; ?>

                </div>

                <div class="border-t border-gray-100"></div>

                <div class="flex items-center justify-between gap-4">

                    <div>
                        <p class="text-sm font-medium text-gray-900">
                            Employee payroll calculations
                        </p>

                        <p class="text-xs text-gray-500">
                            All employee records must have the correct status for this payroll stage.
                        </p>
                    </div>

                    <?php if ($allCalculated): ?>
                        <span class="text-sm font-semibold text-green-700">Passed</span>
                    <?php else: ?>
                        <span class="text-sm font-semibold text-red-700">Failed</span>
                    <?php endif; ?>

                </div>

                <div class="border-t border-gray-100"></div>

                <div class="flex items-center justify-between gap-4">

                    <div>
                        <p class="text-sm font-medium text-gray-900">
                            Non-negative net pay
                        </p>

                        <p class="text-xs text-gray-500">
                            No employee should have negative net pay.
                        </p>
                    </div>

                    <?php if ($noNegativeNetPay): ?>
                        <span class="text-sm font-semibold text-green-700">Passed</span>
                    <?php else: ?>
                        <span class="text-sm font-semibold text-red-700">Failed</span>
                    <?php endif; ?>

                </div>

                <div class="border-t border-gray-100"></div>

                <div class="flex items-center justify-between gap-4">

                    <div>
                        <p class="text-sm font-medium text-gray-900">
                            Payroll totals reconciliation
                        </p>

                        <p class="text-xs text-gray-500">
                            Employee totals must match the payroll run summary.
                        </p>
                    </div>

                    <?php if ($totalsMatch): ?>
                        <span class="text-sm font-semibold text-green-700">Passed</span>
                    <?php else: ?>
                        <span class="text-sm font-semibold text-red-700">Failed</span>
                    <?php endif; ?>

                </div>

            </div>

            <div class="mt-6 p-4 rounded-lg <?= $reviewPassed ? 'bg-green-50 border border-green-200' : 'bg-red-50 border border-red-200' ?>">

                <p class="font-semibold <?= $reviewPassed ? 'text-green-800' : 'text-red-800' ?>">
                    <?= $reviewPassed ? 'Payroll validation passed' : 'Payroll validation requires attention' ?>
                </p>

                <p class="text-sm mt-1 <?= $reviewPassed ? 'text-green-700' : 'text-red-700' ?>">
                    <?= $reviewPassed
                        ? 'The payroll records passed the current system checks.'
                        : 'Resolve the failed checks before proceeding to approval.' ?>
                </p>

            </div>

        </div>

        <!-- Payroll Totals Comparison -->

        <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">

            <h2 class="text-lg font-semibold text-gray-900 mb-5">
                Payroll Totals Reconciliation
            </h2>

            <div class="overflow-x-auto">

                <table class="min-w-full divide-y divide-gray-200">

                    <thead class="bg-gray-50">

                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                Description
                            </th>

                            <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                Payroll Run
                            </th>

                            <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                Employee Records
                            </th>

                            <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">
                                Result
                            </th>
                        </tr>

                    </thead>

                    <tbody class="divide-y divide-gray-200">

                        <?php
                        $comparisonRows = [
                            ['Employees', (int) $run['total_employees'], $calculatedTotals['employees'], $checks['employees'], false],
                            ['Gross Pay', $run['total_gross_pay'], $calculatedTotals['gross'], $checks['gross'], true],
                            ['Taxable Pay', $run['total_taxable_pay'], $calculatedTotals['taxable'], $checks['taxable'], true],
                            ['Employee Deductions', $run['total_employee_deductions'], $calculatedTotals['deductions'], $checks['deductions'], true],
                            ['Employer Contributions', $run['total_employer_contributions'], $calculatedTotals['contributions'], $checks['contributions'], true],
                            ['Net Pay', $run['total_net_pay'], $calculatedTotals['net'], $checks['net'], true],
                        ];
                        ?>

                        <?php foreach ($comparisonRows as $row): ?>

                            <tr>

                                <td class="px-4 py-3 text-sm font-medium text-gray-900">
                                    <?= e($row[0]) ?>
                                </td>

                                <td class="px-4 py-3 text-sm text-right whitespace-nowrap">
                                    <?= $row[4] ? e($currency) . ' ' : '' ?>
                                    <?= number_format((float) $row[1], 2) ?>
                                </td>

                                <td class="px-4 py-3 text-sm text-right whitespace-nowrap">
                                    <?= $row[4] ? e($currency) . ' ' : '' ?>
                                    <?= number_format((float) $row[2], 2) ?>
                                </td>

                                <td class="px-4 py-3 text-center">

                                    <?php if ($row[3]): ?>
                                        <span class="text-sm font-semibold text-green-700">Match</span>
                                    <?php else: ?>
                                        <span class="text-sm font-semibold text-red-700">Mismatch</span>
                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- Employee Review -->

        <div class="bg-white rounded-xl border border-gray-200 mb-6">

            <div class="p-5 border-b border-gray-200">

                <h2 class="text-lg font-semibold text-gray-900">
                    Employee Payroll Review
                </h2>

                <p class="text-sm text-gray-500 mt-1">
                    Review individual employee payroll calculations.
                </p>

            </div>

            <?php if (empty($payrollItems)): ?>

                <div class="p-8 text-center text-sm text-gray-500">
                    No employee payroll records found.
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
                                    Gross Pay
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Deductions
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Net Pay
                                </th>

                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                    Status
                                </th>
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
                                ?>

                                <tr>

                                    <td class="px-5 py-4">

                                        <p class="text-sm font-medium text-gray-900">
                                            <?= e($employeeName) ?>
                                        </p>

                                        <p class="text-xs text-gray-500 mt-1">
                                            <?= e($item['employee_number']) ?>
                                        </p>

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
                                        <?= number_format((float) $item['net_pay'], 2) ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm">
                                        <?= e(ucwords(str_replace('_', ' ', $item['status']))) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

        <!-- Actions -->

        <div class="flex flex-wrap items-start gap-3">

            <a href="<?= e(app_url('payroll/run.php?id=' . $runId)) ?>"
               class="inline-flex items-center px-5 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">
                Back to Payroll Run
            </a>

            <?php if ($reviewPassed && $run['status'] === 'draft'): ?>

                <?php if ($canSubmitPayroll): ?>

                    <form method="POST"
                          action="<?= e(app_url('payroll/submit-approval.php')) ?>"
                          onsubmit="return confirm('Are you sure you want to submit this payroll for approval?');">

                        <?= csrf_field() ?>

                        <input type="hidden" name="run_id" value="<?= (int) $runId ?>">

                        <button type="submit"
                                class="inline-flex items-center px-5 py-2.5 bg-blue-600 rounded-lg text-sm font-medium text-white hover:bg-blue-700">
                            Submit for Approval
                        </button>

                    </form>

                <?php endif; ?>

            <?php elseif ($run['status'] === 'pending_approval'): ?>

                <?php if ($canApprovePayroll): ?>

                    <form method="POST"
                          action="<?= e(app_url('payroll/approve.php')) ?>"
                          class="w-full max-w-xl space-y-3"
                          onsubmit="return confirm('Are you sure you want to approve this payroll? This action will lock the payroll calculations.');">

                        <?= csrf_field() ?>

                        <input type="hidden" name="run_id" value="<?= (int) $runId ?>">

                        <div>
                            <label for="approval_notes"
                                   class="block text-sm font-medium text-gray-700 mb-1">
                                Approval Notes (Optional)
                            </label>

                            <textarea
                                id="approval_notes"
                                name="notes"
                                rows="3"
                                maxlength="5000"
                                placeholder="Add any comments about this payroll approval..."
                                class="w-full rounded-lg border border-gray-300 px-4 py-3 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                            ></textarea>
                        </div>

                        <button type="submit"
                                class="inline-flex items-center px-5 py-2.5 bg-green-600 rounded-lg text-sm font-medium text-white hover:bg-green-700">
                            Approve Payroll
                        </button>

                    </form>

                <?php elseif ($isSubmitter): ?>

                    <div class="w-full max-w-xl rounded-lg border border-yellow-200 bg-yellow-50 p-4">

                        <p class="text-sm font-semibold text-yellow-800">
                            Awaiting Approval
                        </p>

                        <p class="text-sm text-yellow-700 mt-1">
                            You submitted this payroll. Another Company Admin must approve it to maintain separation of duties.
                        </p>

                    </div>

                <?php elseif (!has_role('company_admin')): ?>

                    <div class="inline-flex items-center px-5 py-2.5 rounded-lg bg-yellow-100 text-yellow-800 text-sm font-medium">
                        Awaiting Company Admin Approval
                    </div>

                <?php else: ?>

                    <div class="inline-flex items-center px-5 py-2.5 rounded-lg bg-red-100 text-red-800 text-sm font-medium">
                        Payroll validation must pass before approval.
                    </div>

                <?php endif; ?>

            <?php elseif ($run['status'] === 'approved'): ?>

                <span class="inline-flex items-center px-5 py-2.5 rounded-lg bg-green-100 text-green-800 text-sm font-medium">
                    Payroll Approved
                </span>

            <?php elseif ($run['status'] === 'paid'): ?>

                <span class="inline-flex items-center px-5 py-2.5 rounded-lg bg-emerald-100 text-emerald-800 text-sm font-medium">
                    Payroll Paid
                </span>

            <?php endif; ?>

        </div>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
