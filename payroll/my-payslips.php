
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';

require_login();

$user = current_user();
$userId = (int) $user['id'];
$companyId = (int) $user['company_id'];

require_role('employee');

// Find the employee linked to the logged-in account.
$stmt = $pdo->prepare("
    SELECT id, employee_number, first_name, middle_name, last_name
    FROM employees
    WHERE user_id = ?
      AND company_id = ?
    LIMIT 1
");

$stmt->execute([$userId, $companyId]);
$employee = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$employee) {
    http_response_code(404);
    exit('Your employee profile is not linked to this account. Please contact your HR administrator.');
}

$employeeId = (int) $employee['id'];

$employeeName = trim(
    $employee['first_name'] . ' ' .
    ($employee['middle_name'] ?? '') . ' ' .
    $employee['last_name']
);

// Fetch only approved or paid payslips belonging to this employee.
$stmt = $pdo->prepare("
    SELECT
        pi.id,
        pi.currency_code,
        pi.basic_salary,
        pi.total_allowances,
        pi.total_overtime,
        pi.total_bonus,
        pi.gross_pay,
        pi.taxable_pay,
        pi.total_employee_deductions,
        pi.total_employer_contributions,
        pi.net_pay,
        pi.status AS item_status,
        pr.id AS payroll_run_id,
        pr.run_number,
        pr.status AS run_status,
        pr.approved_at,
        pr.paid_at,
        pp.period_name,
        pp.start_date,
        pp.end_date,
        pp.payment_date
    FROM payroll_items pi
    INNER JOIN payroll_runs pr
        ON pr.id = pi.payroll_run_id
       AND pr.company_id = pi.company_id
    INNER JOIN payroll_periods pp
        ON pp.id = pr.payroll_period_id
       AND pp.company_id = pr.company_id
    WHERE pi.company_id = ?
      AND pi.employee_id = ?
      AND pi.status IN ('approved', 'paid')
      AND pr.status IN ('approved', 'paid')
    ORDER BY pp.start_date DESC, pi.id DESC
");

$stmt->execute([$companyId, $employeeId]);
$payslips = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate summary figures.
$totalPayslips = count($payslips);
$totalNetPay = 0;

foreach ($payslips as $payslip) {
    $totalNetPay += (float) $payslip['net_pay'];
}

// Selected payslip.
$selectedPayslip = null;
$components = [];

$payslipId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($payslipId) {
    $stmt = $pdo->prepare("
        SELECT
            pi.*,
            pr.run_number,
            pr.status AS run_status,
            pp.period_name,
            pp.start_date,
            pp.end_date,
            pp.payment_date
        FROM payroll_items pi
        INNER JOIN payroll_runs pr
            ON pr.id = pi.payroll_run_id
           AND pr.company_id = pi.company_id
        INNER JOIN payroll_periods pp
            ON pp.id = pr.payroll_period_id
           AND pp.company_id = pr.company_id
        WHERE pi.id = ?
          AND pi.company_id = ?
          AND pi.employee_id = ?
          AND pi.status IN ('approved', 'paid')
          AND pr.status IN ('approved', 'paid')
        LIMIT 1
    ");

    $stmt->execute([
        $payslipId,
        $companyId,
        $employeeId
    ]);

    $selectedPayslip = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($selectedPayslip) {
        $stmt = $pdo->prepare("
            SELECT
                component_name,
                component_type,
                calculation_type,
                amount,
                is_taxable,
                is_statutory
            FROM payroll_item_components
            WHERE payroll_item_id = ?
              AND company_id = ?
            ORDER BY
                FIELD(
                    component_type,
                    'earning',
                    'employee_deduction',
                    'employer_contribution'
                ),
                component_name ASC
        ");

        $stmt->execute([
            $payslipId,
            $companyId
        ]);

        $components = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

function payslip_money($amount, $currency): string
{
    return e($currency) . ' ' . number_format((float) $amount, 2);
}

function payslip_date($date): string
{
    if (!$date) {
        return 'Not available';
    }

    return date('d M Y', strtotime($date));
}

require_once __DIR__ . '/../includes/header.php';

?>

<div class="flex min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <div class="flex-1 min-w-0 min-h-screen">

        <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

        <main class="p-6 lg:p-8">

            <div class="max-w-7xl mx-auto">

                <?php if ($selectedPayslip): ?>

                    <!-- Printable Payslip -->

                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">

                        <div>
                            <h1 class="text-2xl font-bold text-gray-900">
                                My Payslip
                            </h1>

                            <p class="text-sm text-gray-500 mt-1">
                                <?= e($selectedPayslip['period_name']) ?>
                            </p>
                        </div>

                        <div class="flex gap-3">

                            <a href="<?= e(app_url('payroll/my-payslips.php')) ?>"
                               class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">
                                Back to Payslips
                            </a>

                            <button onclick="window.print()"
                                    class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700">
                                Print Payslip
                            </button>

                        </div>

                    </div>

                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 lg:p-10 print:shadow-none print:border-0">

                        <div class="flex flex-col sm:flex-row justify-between gap-6 border-b border-gray-200 pb-6">

                            <div>
                                <h2 class="text-2xl font-bold text-gray-900">
                                    PAYVORA
                                </h2>

                                <p class="text-sm text-gray-500 mt-1">
                                    Employee Payslip
                                </p>
                            </div>

                            <div class="sm:text-right">
                                <p class="text-sm text-gray-500">
                                    Payroll Reference
                                </p>

                                <p class="font-semibold text-gray-900">
                                    <?= e($selectedPayslip['run_number']) ?>
                                </p>

                                <p class="text-sm text-gray-500 mt-2">
                                    Pay Period
                                </p>

                                <p class="font-semibold text-gray-900">
                                    <?= e($selectedPayslip['period_name']) ?>
                                </p>
                            </div>

                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-8 py-8 border-b border-gray-200">

                            <div>
                                <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-3">
                                    Employee Details
                                </h3>

                                <p class="font-semibold text-gray-900">
                                    <?= e($employeeName) ?>
                                </p>

                                <p class="text-sm text-gray-600 mt-1">
                                    Employee No: <?= e($employee['employee_number']) ?>
                                </p>
                            </div>

                            <div class="sm:text-right">
                                <h3 class="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-3">
                                    Pay Period Details
                                </h3>

                                <p class="text-sm text-gray-700">
                                    Start: <?= payslip_date($selectedPayslip['start_date']) ?>
                                </p>

                                <p class="text-sm text-gray-700 mt-1">
                                    End: <?= payslip_date($selectedPayslip['end_date']) ?>
                                </p>

                                <p class="text-sm text-gray-700 mt-1">
                                    Payment Date: <?= payslip_date($selectedPayslip['payment_date']) ?>
                                </p>
                            </div>

                        </div>

                        <div class="py-8">

                            <h3 class="text-lg font-semibold text-gray-900 mb-4">
                                Earnings and Deductions
                            </h3>

                            <div class="overflow-x-auto">

                                <table class="w-full text-sm">

                                    <thead>
                                        <tr class="border-b border-gray-200 text-left text-gray-500">
                                            <th class="py-3 pr-4">Description</th>
                                            <th class="py-3 px-4">Category</th>
                                            <th class="py-3 pl-4 text-right">Amount</th>
                                        </tr>
                                    </thead>

                                    <tbody>

                                        <?php foreach ($components as $component): ?>

                                            <tr class="border-b border-gray-100">

                                                <td class="py-3 pr-4 font-medium text-gray-800">
                                                    <?= e($component['component_name']) ?>
                                                </td>

                                                <td class="py-3 px-4 text-gray-600">
                                                    <?= e(ucwords(str_replace('_', ' ', $component['component_type']))) ?>
                                                </td>

                                                <td class="py-3 pl-4 text-right text-gray-800">
                                                    <?= payslip_money(
                                                        $component['amount'],
                                                        $selectedPayslip['currency_code']
                                                    ) ?>
                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        </div>

                        <div class="max-w-md ml-auto space-y-3 border-t border-gray-200 pt-6">

                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Basic Salary</span>
                                <span class="font-medium text-gray-900">
                                    <?= payslip_money(
                                        $selectedPayslip['basic_salary'],
                                        $selectedPayslip['currency_code']
                                    ) ?>
                                </span>
                            </div>

                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Total Allowances</span>
                                <span class="font-medium text-gray-900">
                                    <?= payslip_money(
                                        $selectedPayslip['total_allowances'],
                                        $selectedPayslip['currency_code']
                                    ) ?>
                                </span>
                            </div>

                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Overtime</span>
                                <span class="font-medium text-gray-900">
                                    <?= payslip_money(
                                        $selectedPayslip['total_overtime'],
                                        $selectedPayslip['currency_code']
                                    ) ?>
                                </span>
                            </div>

                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Bonus</span>
                                <span class="font-medium text-gray-900">
                                    <?= payslip_money(
                                        $selectedPayslip['total_bonus'],
                                        $selectedPayslip['currency_code']
                                    ) ?>
                                </span>
                            </div>

                            <div class="flex justify-between text-sm border-t border-gray-200 pt-3">
                                <span class="font-semibold text-gray-700">Gross Pay</span>
                                <span class="font-semibold text-gray-900">
                                    <?= payslip_money(
                                        $selectedPayslip['gross_pay'],
                                        $selectedPayslip['currency_code']
                                    ) ?>
                                </span>
                            </div>

                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Taxable Pay</span>
                                <span class="font-medium text-gray-900">
                                    <?= payslip_money(
                                        $selectedPayslip['taxable_pay'],
                                        $selectedPayslip['currency_code']
                                    ) ?>
                                </span>
                            </div>

                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Employee Deductions</span>
                                <span class="font-medium text-red-600">
                                    -<?= payslip_money(
                                        $selectedPayslip['total_employee_deductions'],
                                        $selectedPayslip['currency_code']
                                    ) ?>
                                </span>
                            </div>

                            <div class="flex justify-between text-sm">
                                <span class="text-gray-600">Employer Contributions</span>
                                <span class="font-medium text-gray-900">
                                    <?= payslip_money(
                                        $selectedPayslip['total_employer_contributions'],
                                        $selectedPayslip['currency_code']
                                    ) ?>
                                </span>
                            </div>

                            <div class="flex justify-between items-center bg-indigo-50 rounded-lg p-4 mt-4">

                                <span class="font-bold text-gray-900">
                                    Net Pay
                                </span>

                                <span class="text-xl font-bold text-indigo-700">
                                    <?= payslip_money(
                                        $selectedPayslip['net_pay'],
                                        $selectedPayslip['currency_code']
                                    ) ?>
                                </span>

                            </div>

                        </div>

                        <div class="mt-10 pt-6 border-t border-gray-200 text-center">

                            <p class="text-sm text-gray-500">
                                This is a computer-generated payslip.
                            </p>

                            <p class="text-xs text-gray-400 mt-2">
                                Generated by Payvora
                            </p>

                        </div>

                    </div>

                <?php else: ?>

                    <!-- Payslip List -->

                    <div class="mb-8">

                        <h1 class="text-2xl font-bold text-gray-900">
                            My Payslips
                        </h1>

                        <p class="text-sm text-gray-500 mt-1">
                            View and print your approved payroll payslips.
                        </p>

                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 mb-8">

                        <div class="bg-white rounded-xl border border-gray-200 p-6">
                            <p class="text-sm text-gray-500">
                                Available Payslips
                            </p>

                            <p class="text-2xl font-bold text-gray-900 mt-2">
                                <?= number_format($totalPayslips) ?>
                            </p>
                        </div>

                        <div class="bg-white rounded-xl border border-gray-200 p-6">
                            <p class="text-sm text-gray-500">
                                Total Net Pay
                            </p>

                            <p class="text-2xl font-bold text-gray-900 mt-2">
                                <?= number_format($totalNetPay, 2) ?>
                            </p>
                        </div>

                    </div>

                    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">

                        <div class="p-6 border-b border-gray-200">
                            <h2 class="font-semibold text-gray-900">
                                Payslip History
                            </h2>
                        </div>

                        <?php if (empty($payslips)): ?>

                            <div class="p-10 text-center">

                                <h3 class="font-semibold text-gray-900">
                                    No payslips available
                                </h3>

                                <p class="text-sm text-gray-500 mt-2">
                                    Your approved payslips will appear here.
                                </p>

                            </div>

                        <?php else: ?>

                            <div class="overflow-x-auto">

                                <table class="w-full text-sm">

                                    <thead class="bg-gray-50">
                                        <tr class="text-left text-gray-500">
                                            <th class="px-6 py-4">Pay Period</th>
                                            <th class="px-6 py-4">Payroll Reference</th>
                                            <th class="px-6 py-4">Net Pay</th>
                                            <th class="px-6 py-4">Status</th>
                                            <th class="px-6 py-4 text-right">Action</th>
                                        </tr>
                                    </thead>

                                    <tbody class="divide-y divide-gray-100">

                                        <?php foreach ($payslips as $payslip): ?>

                                            <tr>

                                                <td class="px-6 py-4 font-medium text-gray-900">
                                                    <?= e($payslip['period_name']) ?>
                                                </td>

                                                <td class="px-6 py-4 text-gray-600">
                                                    <?= e($payslip['run_number']) ?>
                                                </td>

                                                <td class="px-6 py-4 font-semibold text-gray-900">
                                                    <?= payslip_money(
                                                        $payslip['net_pay'],
                                                        $payslip['currency_code']
                                                    ) ?>
                                                </td>

                                                <td class="px-6 py-4">

                                                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-medium <?= $payslip['run_status'] === 'paid' ? 'bg-green-100 text-green-700' : 'bg-blue-100 text-blue-700' ?>">
                                                        <?= e(ucfirst($payslip['run_status'])) ?>
                                                    </span>

                                                </td>

                                                <td class="px-6 py-4 text-right">

                                                    <a href="<?= e(app_url(
                                                        'payroll/my-payslips.php?id=' .
                                                        (int) $payslip['id']
                                                    )) ?>"
                                                       class="text-indigo-600 font-medium hover:text-indigo-800">
                                                        View Payslip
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

            </div>

        </main>

        <?php require_once __DIR__ . '/../includes/footer.php'; ?>

    </div>

</div>

<style>
@media print {
    body {
        background: white !important;
    }

    body * {
        visibility: hidden;
    }

    .bg-white.rounded-xl.shadow-sm,
    .bg-white.rounded-xl.shadow-sm * {
        visibility: visible;
    }

    .bg-white.rounded-xl.shadow-sm {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
        border: none !important;
        box-shadow: none !important;
    }

    button,
    a {
        display: none !important;
    }

    @page {
        size: A4;
        margin: 15mm;
    }
}
</style>
</body>
</html>
