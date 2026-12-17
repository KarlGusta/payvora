
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';

require_login();

$user = current_user();
$companyId = (int) ($user['company_id'] ?? 0);

if ($companyId <= 0) {
    set_flash('error', 'Your account is not linked to a company.');
    redirect(app_url('dashboard.php'));
}

$pageTitle = 'Employment Contracts';

// Get contract filter.
$statusFilter = $_GET['status'] ?? 'all';

$allowedStatuses = ['all', 'active', 'expired', 'terminated'];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'all';
}

// Build contracts query.
$sql = "
    SELECT
        ec.id,
        ec.employee_id,
        ec.contract_type,
        ec.basic_salary,
        ec.currency_code,
        ec.pay_frequency,
        ec.start_date,
        ec.end_date,
        ec.status,
        ec.created_at,

        e.employee_number,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.employment_status

    FROM employment_contracts ec

    INNER JOIN employees e
        ON e.id = ec.employee_id
       AND e.company_id = ec.company_id

    WHERE ec.company_id = ?
";

$params = [$companyId];

if ($statusFilter !== 'all') {
    $sql .= " AND ec.status = ?";
    $params[] = $statusFilter;
}

$sql .= "
    ORDER BY ec.created_at DESC, ec.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$contracts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get contract totals.
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_contracts,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_contracts,
        SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) AS expired_contracts,
        SUM(CASE WHEN status = 'terminated' THEN 1 ELSE 0 END) AS terminated_contracts
    FROM employment_contracts
    WHERE company_id = ?
");

$stmt->execute([$companyId]);
$totals = $stmt->fetch(PDO::FETCH_ASSOC);

$totalContracts = (int) ($totals['total_contracts'] ?? 0);
$activeContracts = (int) ($totals['active_contracts'] ?? 0);
$expiredContracts = (int) ($totals['expired_contracts'] ?? 0);
$terminatedContracts = (int) ($totals['terminated_contracts'] ?? 0);

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';

?>

<main class="flex-1 p-6 lg:p-8">

    <div class="max-w-7xl mx-auto">

        <!-- Page heading -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">

            <div>
                <h1 class="text-2xl font-bold text-gray-900">
                    Employment Contracts
                </h1>

                <p class="text-sm text-gray-500 mt-1">
                    Manage employee contracts, salaries and employment terms.
                </p>
            </div>

            <a
                href="<?= e(app_url('employees/add-contract.php')) ?>"
                class="inline-flex items-center justify-center px-5 py-3 bg-indigo-600 text-white text-sm font-semibold rounded-lg hover:bg-indigo-700 transition"
            >
                <span class="mr-2 text-lg">+</span>
                Add Contract
            </a>

        </div>

        <!-- Summary cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">

            <div class="bg-white border border-gray-200 rounded-xl p-5">
                <p class="text-sm text-gray-500">Total Contracts</p>

                <p class="text-2xl font-bold text-gray-900 mt-2">
                    <?= number_format($totalContracts) ?>
                </p>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-5">
                <p class="text-sm text-gray-500">Active Contracts</p>

                <p class="text-2xl font-bold text-green-600 mt-2">
                    <?= number_format($activeContracts) ?>
                </p>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-5">
                <p class="text-sm text-gray-500">Expired Contracts</p>

                <p class="text-2xl font-bold text-orange-600 mt-2">
                    <?= number_format($expiredContracts) ?>
                </p>
            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-5">
                <p class="text-sm text-gray-500">Terminated Contracts</p>

                <p class="text-2xl font-bold text-red-600 mt-2">
                    <?= number_format($terminatedContracts) ?>
                </p>
            </div>

        </div>

        <!-- Contracts table -->
        <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">

            <div class="p-5 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>
                    <h2 class="font-semibold text-gray-900">
                        Company Contracts
                    </h2>

                    <p class="text-sm text-gray-500 mt-1">
                        View and manage employee employment agreements.
                    </p>
                </div>

                <form method="GET" action="" class="flex items-center gap-2">

                    <label for="status" class="text-sm text-gray-600">
                        Status
                    </label>

                    <select
                        name="status"
                        id="status"
                        onchange="this.form.submit()"
                        class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                    >
                        <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>
                            All Contracts
                        </option>

                        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>
                            Active
                        </option>

                        <option value="expired" <?= $statusFilter === 'expired' ? 'selected' : '' ?>>
                            Expired
                        </option>

                        <option value="terminated" <?= $statusFilter === 'terminated' ? 'selected' : '' ?>>
                            Terminated
                        </option>
                    </select>

                </form>

            </div>

            <?php if (empty($contracts)): ?>

                <div class="p-12 text-center">

                    <div class="w-14 h-14 mx-auto mb-4 rounded-full bg-gray-100 flex items-center justify-center">
                        <span class="text-2xl text-gray-400">📄</span>
                    </div>

                    <h3 class="text-lg font-semibold text-gray-900">
                        No contracts found
                    </h3>

                    <p class="text-sm text-gray-500 mt-2">
                        There are no employment contracts matching this selection.
                    </p>

                    <a
                        href="<?= e(app_url('employees/add-contract.php')) ?>"
                        class="inline-block mt-5 px-5 py-2.5 bg-indigo-600 text-white text-sm font-semibold rounded-lg hover:bg-indigo-700"
                    >
                        Create First Contract
                    </a>

                </div>

            <?php else: ?>

                <div class="overflow-x-auto">

                    <table class="w-full text-sm text-left">

                        <thead class="bg-gray-50 text-gray-600">

                            <tr>
                                <th class="px-5 py-4 font-semibold">Employee</th>
                                <th class="px-5 py-4 font-semibold">Contract Type</th>
                                <th class="px-5 py-4 font-semibold">Basic Salary</th>
                                <th class="px-5 py-4 font-semibold">Pay Frequency</th>
                                <th class="px-5 py-4 font-semibold">Start Date</th>
                                <th class="px-5 py-4 font-semibold">End Date</th>
                                <th class="px-5 py-4 font-semibold">Status</th>
                            </tr>

                        </thead>

                        <tbody class="divide-y divide-gray-100">

                            <?php foreach ($contracts as $contract): ?>

                                <?php
                                    $employeeName = trim(
                                        $contract['first_name'] . ' ' .
                                        ($contract['middle_name'] ?? '') . ' ' .
                                        $contract['last_name']
                                    );

                                    $statusClasses = [
                                        'active' => 'bg-green-100 text-green-700',
                                        'expired' => 'bg-orange-100 text-orange-700',
                                        'terminated' => 'bg-red-100 text-red-700',
                                    ];

                                    $statusClass = $statusClasses[$contract['status']]
                                        ?? 'bg-gray-100 text-gray-700';

                                    $contractType = ucwords(
                                        str_replace('_', ' ', $contract['contract_type'])
                                    );

                                    $payFrequency = ucfirst(
                                        $contract['pay_frequency']
                                    );
                                ?>

                                <tr class="hover:bg-gray-50">

                                    <td class="px-5 py-4">

                                        <p class="font-semibold text-gray-900">
                                            <?= e($employeeName) ?>
                                        </p>

                                        <p class="text-xs text-gray-500 mt-1">
                                            <?= e($contract['employee_number']) ?>
                                        </p>

                                    </td>

                                    <td class="px-5 py-4 text-gray-700">
                                        <?= e($contractType) ?>
                                    </td>

                                    <td class="px-5 py-4">

                                        <p class="font-semibold text-gray-900">
                                            <?= e($contract['currency_code']) ?>
                                            <?= number_format((float) $contract['basic_salary'], 2) ?>
                                        </p>

                                    </td>

                                    <td class="px-5 py-4 text-gray-700">
                                        <?= e($payFrequency) ?>
                                    </td>

                                    <td class="px-5 py-4 text-gray-700">
                                        <?= e(date('d M Y', strtotime($contract['start_date']))) ?>
                                    </td>

                                    <td class="px-5 py-4 text-gray-700">

                                        <?php if (!empty($contract['end_date'])): ?>

                                            <?= e(date('d M Y', strtotime($contract['end_date']))) ?>

                                        <?php else: ?>

                                            <span class="text-gray-400">
                                                No end date
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td class="px-5 py-4">

                                        <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold <?= e($statusClass) ?>">
                                            <?= e(ucfirst($contract['status'])) ?>
                                        </span>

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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
