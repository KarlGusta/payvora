
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';

require_login();

require_permission('payroll.view');

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Payroll';

$canManagePayroll = has_role([
    'company_admin',
    'payroll_manager'
]);

// Current company.
$companyStmt = $pdo->prepare("
    SELECT id, country_id, currency_code
    FROM companies
    WHERE id = ?
    LIMIT 1
");
$companyStmt->execute([$companyId]);
$company = $companyStmt->fetch();

if (!$company) {
    exit('Company information could not be loaded.');
}

$currencyCode = $company['currency_code'];

// Payroll statistics.
$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_runs,
        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_runs,
        SUM(CASE WHEN status = 'pending_approval' THEN 1 ELSE 0 END) AS pending_runs,
        SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) AS paid_runs,
        COALESCE(SUM(
            CASE WHEN status = 'paid' THEN total_net_pay ELSE 0 END
        ), 0) AS total_paid
    FROM payroll_runs
    WHERE company_id = ?
");
$statsStmt->execute([$companyId]);
$statsRow = $statsStmt->fetch() ?: [];

$stats = [
    ['wallet', 'Total payroll runs', (int) ($statsRow['total_runs'] ?? 0), 'All recorded runs'],
    ['file-edit', 'Draft payrolls', (int) ($statsRow['draft_runs'] ?? 0), 'Not yet submitted'],
    ['clock', 'Awaiting approval', (int) ($statsRow['pending_runs'] ?? 0), 'Pending review'],
    ['badge-check', 'Paid payrolls', (int) ($statsRow['paid_runs'] ?? 0), 'Completed payments'],
];

// Latest payroll runs.
$runsStmt = $pdo->prepare("
    SELECT
        pr.id,
        pr.run_number,
        pr.currency_code,
        pr.total_employees,
        pr.total_gross_pay,
        pr.total_net_pay,
        pr.status,
        pr.created_at,
        pp.period_name,
        pp.start_date,
        pp.end_date,
        c.name AS country_name
    FROM payroll_runs pr
    INNER JOIN payroll_periods pp
        ON pp.id = pr.payroll_period_id
        AND pp.company_id = pr.company_id
    LEFT JOIN countries c
        ON c.id = pp.country_id
    WHERE pr.company_id = ?
    ORDER BY pr.created_at DESC
    LIMIT 8
");
$runsStmt->execute([$companyId]);
$payrollRuns = $runsStmt->fetchAll();

function payroll_status_label(string $status): string
{
    return match ($status) {
        'draft' => 'Draft',
        'processing' => 'Processing',
        'pending_approval' => 'Awaiting approval',
        'approved' => 'Approved',
        'paid' => 'Paid',
        'cancelled' => 'Cancelled',
        default => ucfirst(str_replace('_', ' ', $status))
    };
}

function payroll_status_class(string $status): string
{
    return match ($status) {
        'draft' => 'bg-gray-100 text-gray-700',
        'processing' => 'bg-blue-100 text-blue-700',
        'pending_approval' => 'bg-yellow-100 text-yellow-700',
        'approved' => 'bg-indigo-100 text-indigo-700',
        'paid' => 'bg-green-100 text-green-700',
        'cancelled' => 'bg-red-100 text-red-700',
        default => 'bg-gray-100 text-gray-700'
    };
}

function payroll_format_amount($amount, string $currency): string
{
    return e($currency) . ' ' . number_format((float) $amount, 2);
}

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="px-3 pb-4 lg:pr-5">

        <!-- Page heading -->
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4 px-1">

            <div>
                <h1 class="text-[22px] text-payvora-navy">Payroll overview</h1>
                <p class="text-sm text-payvora-muted">
                    Manage salaries, payroll runs and employee payments.
                </p>
            </div>

            <?php if ($canManagePayroll): ?>
                <div class="flex flex-wrap items-center gap-2">

                    <a
                        href="<?= app_url('payroll/periods.php') ?>"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full text-sm font-medium text-payvora-navy hover:bg-black/5 transition-colors"
                    >
                        <i data-lucide="calendar-days" class="w-4 h-4"></i>
                        Pay periods
                    </a>

                    <a
                        href="<?= app_url('payroll/create-run.php') ?>"
                        class="inline-flex items-center gap-2 px-5 py-3 rounded-2xl bg-payvora-light text-payvora-primary text-sm font-medium hover:shadow-md transition-shadow"
                    >
                        <i data-lucide="plus" class="w-4 h-4"></i>
                        New payroll
                    </a>

                </div>
            <?php endif; ?>

        </div>

        <!-- Statistics -->
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-3">

            <?php foreach ($stats as [$icon, $label, $value, $note]): ?>

                <div class="bg-white rounded-2xl p-5 hover:shadow-md transition-shadow">

                    <div class="flex items-center justify-between">
                        <p class="text-sm text-payvora-muted"><?= e($label) ?></p>

                        <span class="w-9 h-9 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center">
                            <i data-lucide="<?= e($icon) ?>" class="w-4 h-4"></i>
                        </span>
                    </div>

                    <p class="text-2xl text-payvora-navy mt-2">
                        <?= number_format($value) ?>
                    </p>

                    <p class="text-xs text-payvora-muted mt-1">
                        <?= e($note) ?>
                    </p>

                </div>

            <?php endforeach; ?>

        </div>

        <!-- Payroll payments summary -->
        <section class="bg-white rounded-2xl p-5 mt-3">

            <div class="flex items-center justify-between gap-3">

                <div>
                    <p class="text-sm text-payvora-muted">Total net payroll paid</p>

                    <p class="text-2xl text-payvora-navy mt-1">
                        <?= payroll_format_amount(
                            $statsRow['total_paid'] ?? 0,
                            $currencyCode
                        ) ?>
                    </p>

                    <p class="text-xs text-payvora-muted mt-1">
                        Across all completed payroll runs
                    </p>
                </div>

                <span class="w-11 h-11 rounded-full bg-green-50 text-green-600 flex items-center justify-center">
                    <i data-lucide="wallet" class="w-5 h-5"></i>
                </span>

            </div>

        </section>

        <!-- Recent payroll runs -->
        <section class="bg-white rounded-2xl overflow-hidden mt-3">

            <div class="flex items-center justify-between px-5 py-4 border-b border-black/5">

                <div>
                    <h2 class="text-base font-medium text-payvora-navy">
                        Recent payroll runs
                    </h2>
                    <p class="text-xs text-payvora-muted mt-1">
                        Your company's latest payroll activity.
                    </p>
                </div>

                <a
                    href="<?= app_url('payroll/runs.php') ?>"
                    class="text-sm font-medium text-payvora-primary hover:underline"
                >
                    View all
                </a>

            </div>

            <?php if (empty($payrollRuns)): ?>

                <div class="px-5 py-16 text-center">

                    <span class="inline-flex w-12 h-12 rounded-full bg-payvora-light text-payvora-primary items-center justify-center mb-3">
                        <i data-lucide="wallet" class="w-5 h-5"></i>
                    </span>

                    <p class="text-sm font-medium text-payvora-navy">
                        No payroll runs yet
                    </p>

                    <p class="text-xs text-payvora-muted mt-1">
                        Create your first pay period to get started.
                    </p>

                    <?php if ($canManagePayroll): ?>
                        <a
                            href="<?= app_url('payroll/periods.php') ?>"
                            class="inline-flex items-center gap-2 mt-4 px-4 py-2.5 rounded-xl bg-payvora-light text-payvora-primary text-sm font-medium"
                        >
                            <i data-lucide="calendar-plus" class="w-4 h-4"></i>
                            Set up pay period
                        </a>
                    <?php endif; ?>

                </div>

            <?php else: ?>

                <div class="hidden lg:grid grid-cols-[minmax(0,1.5fr)_1fr_1fr_1fr_1fr_8rem] gap-4 px-5 py-2 text-xs text-payvora-muted border-b border-black/5">
                    <span>Payroll run</span>
                    <span>Country</span>
                    <span>Employees</span>
                    <span>Gross pay</span>
                    <span>Status</span>
                    <span class="text-right">Net pay</span>
                </div>

                <ul class="divide-y divide-black/5">

                    <?php foreach ($payrollRuns as $run): ?>

                        <?php
                        $runUrl = app_url(
                            'payroll/run.php?id=' . (int) $run['id']
                        );
                        ?>

                        <li class="lg:grid lg:grid-cols-[minmax(0,1.5fr)_1fr_1fr_1fr_1fr_8rem] lg:items-center gap-4 px-5 py-4 hover:bg-[#f6f7fb] transition-colors">

                            <a href="<?= $runUrl ?>" class="min-w-0 block">

                                <p class="text-sm font-medium text-payvora-navy truncate">
                                    <?= e($run['period_name']) ?>
                                </p>

                                <p class="text-xs text-payvora-muted mt-1">
                                    <?= e($run['run_number']) ?>
                                </p>

                            </a>

                            <p class="text-sm text-payvora-muted mt-2 lg:mt-0">
                                <?= e($run['country_name'] ?? 'Not specified') ?>
                            </p>

                            <p class="text-sm text-payvora-navy mt-1 lg:mt-0">
                                <span class="lg:hidden text-xs text-payvora-muted">Employees: </span>
                                <?= number_format((int) $run['total_employees']) ?>
                            </p>

                            <p class="text-sm text-payvora-navy mt-1 lg:mt-0">
                                <span class="lg:hidden text-xs text-payvora-muted">Gross: </span>
                                <?= payroll_format_amount(
                                    $run['total_gross_pay'],
                                    $run['currency_code']
                                ) ?>
                            </p>

                            <div class="mt-2 lg:mt-0">
                                <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-medium <?= payroll_status_class($run['status']) ?>">
                                    <?= e(payroll_status_label($run['status'])) ?>
                                </span>
                            </div>

                            <p class="text-sm font-medium text-payvora-navy mt-2 lg:mt-0 lg:text-right">
                                <span class="lg:hidden text-xs text-payvora-muted">Net: </span>
                                <?= payroll_format_amount(
                                    $run['total_net_pay'],
                                    $run['currency_code']
                                ) ?>
                            </p>

                        </li>

                    <?php endforeach; ?>

                </ul>

            <?php endif; ?>

        </section>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
