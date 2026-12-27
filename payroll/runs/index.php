
<?php

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_login();

require_permission('payroll.view');

$user = current_user();
$companyId = (int) ($user['company_id'] ?? 0);

if ($companyId <= 0) {
    set_flash('error', 'Company account not found.');
    redirect('company/dashboard.php');
}

// Get payroll runs belonging to this company.
$stmt = $pdo->prepare("
    SELECT
        pr.id,
        pr.run_number,
        pr.status,
        pr.currency_code,
        pr.total_employees,
        pr.total_gross_pay,
        pr.total_net_pay,
        pp.period_name,
        pp.start_date,
        pp.end_date,
        pp.payment_date,
        c.name AS country_name
    FROM payroll_runs pr
    INNER JOIN payroll_periods pp
        ON pp.id = pr.payroll_period_id
    INNER JOIN countries c
        ON c.id = pp.country_id
    WHERE pr.company_id = ?
    ORDER BY pp.start_date DESC, pr.id DESC
");

$stmt->execute([$companyId]);
$payrollRuns = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Payroll Runs';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/topbar.php';

$statusClasses = [
    'draft' => 'bg-gray-100 text-gray-700',
    'processing' => 'bg-blue-100 text-blue-700',
    'pending_approval' => 'bg-yellow-100 text-yellow-700',
    'approved' => 'bg-green-100 text-green-700',
    'paid' => 'bg-emerald-100 text-emerald-700',
    'cancelled' => 'bg-red-100 text-red-700',
];

$totalRuns = count($payrollRuns);
$draftRuns = 0;
$paidRuns = 0;
$totalPayroll = 0;

foreach ($payrollRuns as $run) {
    if ($run['status'] === 'draft') {
        $draftRuns++;
    }

    if ($run['status'] === 'paid') {
        $paidRuns++;
    }

    $totalPayroll += (float) $run['total_gross_pay'];
}

?>

<main class="flex-1 p-6 lg:p-8">

    <div class="max-w-7xl mx-auto">

        <!-- Page Header -->

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">

            <div>
                <p class="text-sm text-gray-500 mb-2">
                    Payroll
                </p>

                <h1 class="text-2xl font-bold text-gray-900">
                    Payroll Runs
                </h1>

                <p class="text-sm text-gray-500 mt-2">
                    View and manage your company's payroll processing.
                </p>
            </div>

            <a href="<?= e(app_url('payroll/index.php')) ?>"
               class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700">

                <i data-lucide="wallet" class="w-4 h-4"></i>
                Payroll Overview

            </a>

        </div>

        <!-- Summary Cards -->

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">

            <div class="bg-white border border-gray-200 rounded-xl p-5">
                <p class="text-sm text-gray-500">Total Payroll Runs</p>

                <p class="text-2xl font-bold text-gray-900 mt-2">
                    <?= number_format($totalRuns) ?>
                </p>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-5">
                <p class="text-sm text-gray-500">Draft Runs</p>

                <p class="text-2xl font-bold text-yellow-600 mt-2">
                    <?= number_format($draftRuns) ?>
                </p>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-5">
                <p class="text-sm text-gray-500">Paid Runs</p>

                <p class="text-2xl font-bold text-green-700 mt-2">
                    <?= number_format($paidRuns) ?>
                </p>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-5">
                <p class="text-sm text-gray-500">Total Gross Payroll</p>

                <p class="text-2xl font-bold text-gray-900 mt-2">
                    <?= e($user['company_currency'] ?? 'KES') ?>
                    <?= number_format($totalPayroll, 2) ?>
                </p>
            </div>

        </div>

        <!-- Payroll Runs Table -->

        <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">

            <div class="p-5 border-b border-gray-200">

                <h2 class="text-lg font-semibold text-gray-900">
                    All Payroll Runs
                </h2>

                <p class="text-sm text-gray-500 mt-1">
                    A record of payroll runs created for your company.
                </p>

            </div>

            <?php if (empty($payrollRuns)): ?>

                <div class="p-12 text-center">

                    <div class="w-14 h-14 mx-auto rounded-full bg-gray-100 flex items-center justify-center">
                        <i data-lucide="wallet" class="w-7 h-7 text-gray-400"></i>
                    </div>

                    <h3 class="text-lg font-semibold text-gray-900 mt-4">
                        No payroll runs yet
                    </h3>

                    <p class="text-sm text-gray-500 mt-2">
                        Payroll runs will appear here once they are created.
                    </p>

                    <a href="<?= e(app_url('payroll/index.php')) ?>"
                       class="inline-flex items-center mt-5 px-5 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700">
                        Go to Payroll
                    </a>

                </div>

            <?php else: ?>

                <div class="overflow-x-auto">

                    <table class="min-w-full divide-y divide-gray-200">

                        <thead class="bg-gray-50">

                            <tr>

                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                    Run
                                </th>

                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                    Pay Period
                                </th>

                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                    Country
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Employees
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Gross Pay
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Net Pay
                                </th>

                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                    Payment Date
                                </th>

                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                    Status
                                </th>

                                <th class="px-5 py-3 text-right text-xs font-semibold text-gray-500 uppercase">
                                    Action
                                </th>

                            </tr>

                        </thead>

                        <tbody class="divide-y divide-gray-200">

                            <?php foreach ($payrollRuns as $run): ?>

                                <?php
                                $statusClass = $statusClasses[$run['status']]
                                    ?? 'bg-gray-100 text-gray-700';
                                ?>

                                <tr class="hover:bg-gray-50">

                                    <td class="px-5 py-4">
                                        <p class="text-sm font-semibold text-gray-900">
                                            <?= e($run['run_number']) ?>
                                        </p>
                                    </td>

                                    <td class="px-5 py-4">
                                        <p class="text-sm font-medium text-gray-900">
                                            <?= e($run['period_name']) ?>
                                        </p>

                                        <p class="text-xs text-gray-500 mt-1">
                                            <?= e(date('d M Y', strtotime($run['start_date']))) ?>
                                            -
                                            <?= e(date('d M Y', strtotime($run['end_date']))) ?>
                                        </p>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-gray-700">
                                        <?= e($run['country_name']) ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-right text-gray-700">
                                        <?= number_format((int) $run['total_employees']) ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-right font-medium text-gray-900">
                                        <?= e($run['currency_code']) ?>
                                        <?= number_format((float) $run['total_gross_pay'], 2) ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-right font-semibold text-green-700">
                                        <?= e($run['currency_code']) ?>
                                        <?= number_format((float) $run['total_net_pay'], 2) ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-gray-700">
                                        <?= e(date('d M Y', strtotime($run['payment_date']))) ?>
                                    </td>

                                    <td class="px-5 py-4">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium <?= e($statusClass) ?>">
                                            <?= e(ucwords(str_replace('_', ' ', $run['status']))) ?>
                                        </span>
                                    </td>

                                    <td class="px-5 py-4 text-right">
                                        <a href="<?= e(app_url('payroll/run.php?id=' . (int) $run['id'])) ?>"
                                           class="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                                            View Run
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </div>

</main>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
