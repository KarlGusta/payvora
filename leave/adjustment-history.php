
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Leave Adjustment History';

$search = trim($_GET['search'] ?? '');
$adjustmentType = trim($_GET['type'] ?? '');
$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

$allowedTypes = [
    'entitlement',
    'carried_forward',
    'used_days'
];

if (!in_array($adjustmentType, $allowedTypes, true)) {
    $adjustmentType = '';
}

$errors = [];

// Validate dates.
if ($startDate !== '') {
    $date = DateTime::createFromFormat('Y-m-d', $startDate);

    if (!$date || $date->format('Y-m-d') !== $startDate) {
        $errors[] = 'Invalid start date.';
        $startDate = '';
    }
}

if ($endDate !== '') {
    $date = DateTime::createFromFormat('Y-m-d', $endDate);

    if (!$date || $date->format('Y-m-d') !== $endDate) {
        $errors[] = 'Invalid end date.';
        $endDate = '';
    }
}

if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    $errors[] = 'The start date cannot be after the end date.';
}

// Build filters.
$where = ['a.company_id = ?'];
$params = [$companyId];

if ($search !== '') {
    $where[] = "(
        e.first_name LIKE ?
        OR e.last_name LIKE ?
        OR e.employee_number LIKE ?
        OR lt.name LIKE ?
        OR u.name LIKE ?
        OR a.reason LIKE ?
    )";

    $term = '%' . $search . '%';

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

if ($adjustmentType !== '') {
    $where[] = 'a.adjustment_type = ?';
    $params[] = $adjustmentType;
}

if ($startDate !== '') {
    $where[] = 'a.created_at >= ?';
    $params[] = $startDate . ' 00:00:00';
}

if ($endDate !== '') {
    $where[] = 'a.created_at <= ?';
    $params[] = $endDate . ' 23:59:59';
}

$whereSql = implode(' AND ', $where);

// Get total records.
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM leave_balance_adjustments a
    INNER JOIN employees e ON e.id = a.employee_id
    INNER JOIN leave_types lt ON lt.id = a.leave_type_id
    INNER JOIN users u ON u.id = a.adjusted_by
    WHERE $whereSql
");

$countStmt->execute($params);
$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalRecords / $perPage));

// Get adjustment records.
$historyStmt = $pdo->prepare("
    SELECT
        a.id,
        a.adjustment_type,
        a.adjustment_days,
        a.previous_value,
        a.new_value,
        a.reason,
        a.created_at,
        e.employee_number,
        e.first_name,
        e.last_name,
        lt.name AS leave_type,
        lt.code AS leave_code,
        u.name AS adjusted_by_name
    FROM leave_balance_adjustments a
    INNER JOIN employees e ON e.id = a.employee_id
    INNER JOIN leave_types lt ON lt.id = a.leave_type_id
    INNER JOIN users u ON u.id = a.adjusted_by
    WHERE $whereSql
    ORDER BY a.created_at DESC, a.id DESC
    LIMIT $perPage OFFSET $offset
");

$historyStmt->execute($params);
$adjustments = $historyStmt->fetchAll();

// Summary figures.
$summaryStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_adjustments,
        COALESCE(SUM(CASE WHEN adjustment_days > 0 THEN 1 ELSE 0 END), 0) AS increases,
        COALESCE(SUM(CASE WHEN adjustment_days < 0 THEN 1 ELSE 0 END), 0) AS decreases
    FROM leave_balance_adjustments
    WHERE company_id = ?
");

$summaryStmt->execute([$companyId]);
$summary = $summaryStmt->fetch();

require_once __DIR__ . '/../includes/header.php';
?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-6 lg:p-8">

        <div class="max-w-7xl mx-auto space-y-6">

            <!-- Heading -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>
                    <h1 class="text-2xl font-bold text-gray-900">
                        Leave Adjustment History
                    </h1>

                    <p class="text-sm text-gray-500 mt-1">
                        Review all changes made to employee leave balances.
                    </p>
                </div>

                <a
                    href="<?= e(app_url('leave/balances.php')) ?>"
                    class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-white border border-gray-200 text-sm font-semibold text-gray-700 hover:bg-gray-50"
                >
                    Back to Leave Balances
                </a>

            </div>

            <!-- Summary -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">

                <div class="bg-white rounded-2xl border border-gray-100 p-5">
                    <p class="text-sm text-gray-500">Total Adjustments</p>
                    <h2 class="text-2xl font-bold text-gray-900 mt-2">
                        <?= number_format((int) $summary['total_adjustments']) ?>
                    </h2>
                </div>

                <div class="bg-white rounded-2xl border border-gray-100 p-5">
                    <p class="text-sm text-gray-500">Balance Increases</p>
                    <h2 class="text-2xl font-bold text-emerald-600 mt-2">
                        <?= number_format((int) $summary['increases']) ?>
                    </h2>
                </div>

                <div class="bg-white rounded-2xl border border-gray-100 p-5">
                    <p class="text-sm text-gray-500">Balance Decreases</p>
                    <h2 class="text-2xl font-bold text-red-600 mt-2">
                        <?= number_format((int) $summary['decreases']) ?>
                    </h2>
                </div>

            </div>

            <!-- Filters -->
            <div class="bg-white rounded-2xl border border-gray-100 p-5">

                <form method="GET" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-4">

                    <div class="xl:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Search
                        </label>

                        <input
                            type="text"
                            name="search"
                            value="<?= e($search) ?>"
                            placeholder="Employee, administrator or reason..."
                            class="w-full rounded-xl border border-gray-200 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Adjustment Type
                        </label>

                        <select
                            name="type"
                            class="w-full rounded-xl border border-gray-200 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <option value="">All types</option>

                            <option value="entitlement" <?= $adjustmentType === 'entitlement' ? 'selected' : '' ?>>
                                Annual Entitlement
                            </option>

                            <option value="carried_forward" <?= $adjustmentType === 'carried_forward' ? 'selected' : '' ?>>
                                Carried Forward
                            </option>

                            <option value="used_days" <?= $adjustmentType === 'used_days' ? 'selected' : '' ?>>
                                Used Days
                            </option>

                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Start Date
                        </label>

                        <input
                            type="date"
                            name="start_date"
                            value="<?= e($startDate) ?>"
                            class="w-full rounded-xl border border-gray-200 px-4 py-2.5 text-sm"
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            End Date
                        </label>

                        <input
                            type="date"
                            name="end_date"
                            value="<?= e($endDate) ?>"
                            class="w-full rounded-xl border border-gray-200 px-4 py-2.5 text-sm"
                        >
                    </div>

                    <div class="md:col-span-2 xl:col-span-5 flex flex-wrap gap-2">

                        <button
                            type="submit"
                            class="px-5 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
                        >
                            Apply Filters
                        </button>

                        <a
                            href="<?= e(app_url('leave/adjustment-history.php')) ?>"
                            class="px-5 py-2.5 rounded-xl border border-gray-200 text-gray-700 text-sm font-semibold hover:bg-gray-50"
                        >
                            Reset
                        </a>

                    </div>

                </form>

            </div>

            <!-- Error messages -->
            <?php if (!empty($errors)): ?>

                <div class="p-4 rounded-xl bg-red-50 border border-red-100 text-red-700">

                    <ul class="list-disc pl-5 text-sm space-y-1">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>

                </div>

            <?php endif; ?>

            <!-- History table -->
            <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">

                <div class="p-5 border-b border-gray-100">
                    <h2 class="font-semibold text-gray-900">
                        Adjustment Records
                    </h2>

                    <p class="text-sm text-gray-500 mt-1">
                        A complete record of leave balance changes.
                    </p>
                </div>

                <div class="overflow-x-auto">

                    <table class="w-full text-sm text-left">

                        <thead class="bg-gray-50 text-gray-500">
                            <tr>
                                <th class="px-5 py-4 font-medium">Employee</th>
                                <th class="px-5 py-4 font-medium">Adjustment</th>
                                <th class="px-5 py-4 font-medium">Change</th>
                                <th class="px-5 py-4 font-medium">Previous</th>
                                <th class="px-5 py-4 font-medium">New Value</th>
                                <th class="px-5 py-4 font-medium">Reason</th>
                                <th class="px-5 py-4 font-medium">Adjusted By</th>
                                <th class="px-5 py-4 font-medium">Date</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100">

                            <?php if (empty($adjustments)): ?>

                                <tr>
                                    <td colspan="8" class="px-5 py-12 text-center">

                                        <p class="font-semibold text-gray-700">
                                            No adjustment records found
                                        </p>

                                        <p class="text-sm text-gray-500 mt-1">
                                            Balance adjustments will appear here.
                                        </p>

                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($adjustments as $record): ?>

                                    <?php
                                    $typeLabels = [
                                        'entitlement' => 'Annual Entitlement',
                                        'carried_forward' => 'Carried Forward',
                                        'used_days' => 'Used Days'
                                    ];

                                    $increase = (float) $record['adjustment_days'] > 0;
                                    ?>

                                    <tr class="hover:bg-gray-50">

                                        <td class="px-5 py-4">
                                            <p class="font-semibold text-gray-900">
                                                <?= e($record['first_name'] . ' ' . $record['last_name']) ?>
                                            </p>

                                            <p class="text-xs text-gray-500 mt-1">
                                                <?= e($record['employee_number']) ?>
                                            </p>
                                        </td>

                                        <td class="px-5 py-4">
                                            <p class="font-medium text-gray-800">
                                                <?= e($typeLabels[$record['adjustment_type']]) ?>
                                            </p>

                                            <p class="text-xs text-gray-500 mt-1">
                                                <?= e($record['leave_type']) ?>
                                            </p>
                                        </td>

                                        <td class="px-5 py-4">
                                            <span class="font-semibold <?= $increase ? 'text-emerald-600' : 'text-red-600' ?>">
                                                <?= $increase ? '+' : '' ?><?= number_format((float) $record['adjustment_days'], 2) ?>
                                            </span>
                                        </td>

                                        <td class="px-5 py-4 text-gray-700">
                                            <?= number_format((float) $record['previous_value'], 2) ?>
                                        </td>

                                        <td class="px-5 py-4 font-semibold text-gray-900">
                                            <?= number_format((float) $record['new_value'], 2) ?>
                                        </td>

                                        <td class="px-5 py-4 text-gray-600 max-w-xs">
                                            <?= nl2br(e($record['reason'])) ?>
                                        </td>

                                        <td class="px-5 py-4 text-gray-700">
                                            <?= e($record['adjusted_by_name']) ?>
                                        </td>

                                        <td class="px-5 py-4 text-gray-500 whitespace-nowrap">
                                            <?= e(date('d M Y, H:i', strtotime($record['created_at']))) ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>

                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-5 border-t border-gray-100">

                        <p class="text-sm text-gray-500">
                            Showing <?= $offset + 1 ?>
                            to <?= min($offset + $perPage, $totalRecords) ?>
                            of <?= $totalRecords ?> records
                        </p>

                        <div class="flex items-center gap-2">

                            <?php if ($page > 1): ?>
                                <a
                                    href="?<?= e(http_build_query([
                                        'search' => $search,
                                        'type' => $adjustmentType,
                                        'start_date' => $startDate,
                                        'end_date' => $endDate,
                                        'page' => $page - 1
                                    ])) ?>"
                                    class="px-3 py-2 rounded-lg border border-gray-200 text-sm text-gray-700 hover:bg-gray-50"
                                >
                                    Previous
                                </a>
                            <?php endif; ?>

                            <span class="text-sm text-gray-600">
                                Page <?= $page ?> of <?= $totalPages ?>
                            </span>

                            <?php if ($page < $totalPages): ?>
                                <a
                                    href="?<?= e(http_build_query([
                                        'search' => $search,
                                        'type' => $adjustmentType,
                                        'start_date' => $startDate,
                                        'end_date' => $endDate,
                                        'page' => $page + 1
                                    ])) ?>"
                                    class="px-3 py-2 rounded-lg border border-gray-200 text-sm text-gray-700 hover:bg-gray-50"
                                >
                                    Next
                                </a>
                            <?php endif; ?>

                        </div>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
