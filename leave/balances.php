
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Leave Balances';

$search = trim($_GET['search'] ?? '');
$leaveTypeId = (int) ($_GET['leave_type'] ?? 0);
$leaveYear = (int) ($_GET['year'] ?? date('Y'));

if ($leaveYear < 2000 || $leaveYear > 2100) {
    $leaveYear = (int) date('Y');
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$errors = [];

// Get active leave types for the filter.
$typeStmt = $pdo->prepare("
    SELECT id, name, code
    FROM leave_types
    WHERE company_id = ?
    ORDER BY name ASC
");
$typeStmt->execute([$companyId]);
$leaveTypes = $typeStmt->fetchAll();

// Build filters.
$where = [
    'lb.company_id = ?',
    'lb.leave_year = ?',
    'e.archived_at IS NULL'
];

$params = [$companyId, $leaveYear];

if ($leaveTypeId > 0) {
    $where[] = 'lb.leave_type_id = ?';
    $params[] = $leaveTypeId;
}

if ($search !== '') {
    $where[] = "(
        e.first_name LIKE ?
        OR e.last_name LIKE ?
        OR e.employee_number LIKE ?
        OR lt.name LIKE ?
    )";

    $term = '%' . $search . '%';

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

$whereSql = implode(' AND ', $where);

// Get total records.
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM leave_balances lb
    INNER JOIN employees e ON e.id = lb.employee_id
    INNER JOIN leave_types lt ON lt.id = lb.leave_type_id
    WHERE $whereSql
");

$countStmt->execute($params);
$totalRecords = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalRecords / $perPage));

// Get leave balances.
$balanceStmt = $pdo->prepare("
    SELECT
        lb.id,
        lb.leave_year,
        lb.entitled_days,
        lb.carried_forward_days,
        lb.used_days,
        e.employee_number,
        e.first_name,
        e.last_name,
        lt.name AS leave_type,
        lt.code AS leave_code
    FROM leave_balances lb
    INNER JOIN employees e ON e.id = lb.employee_id
    INNER JOIN leave_types lt ON lt.id = lb.leave_type_id
    WHERE $whereSql
    ORDER BY e.first_name ASC, lt.name ASC
    LIMIT $perPage OFFSET $offset
");

$balanceStmt->execute($params);
$balances = $balanceStmt->fetchAll();

// Get summary figures for the selected year.
$summaryStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_records,
        COALESCE(SUM(entitled_days), 0) AS total_entitled,
        COALESCE(SUM(carried_forward_days), 0) AS total_carried,
        COALESCE(SUM(used_days), 0) AS total_used
    FROM leave_balances
    WHERE company_id = ?
      AND leave_year = ?
");

$summaryStmt->execute([$companyId, $leaveYear]);
$summary = $summaryStmt->fetch();

$totalAvailable = (float) $summary['total_entitled']
    + (float) $summary['total_carried']
    - (float) $summary['total_used'];

require_once __DIR__ . '/../includes/header.php';
?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-6 lg:p-8">

        <div class="max-w-7xl mx-auto space-y-6">

            <!-- Page heading -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>
                    <h1 class="text-2xl font-bold text-gray-900">
                        Leave Balances
                    </h1>

                    <p class="text-sm text-gray-500 mt-1">
                        Monitor employee leave entitlements, usage and remaining days.
                    </p>
                </div>

                <a
                    href="<?= e(app_url('leave/requests.php')) ?>"
                    class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-white border border-gray-200 text-sm font-semibold text-gray-700 hover:bg-gray-50"
                >
                    View Leave Requests
                </a>

            </div>

            <!-- Summary cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

                <div class="bg-white rounded-2xl border border-gray-100 p-5">
                    <p class="text-sm text-gray-500">Balance Records</p>
                    <h2 class="text-2xl font-bold text-gray-900 mt-2">
                        <?= number_format((int) $summary['total_records']) ?>
                    </h2>
                    <p class="text-xs text-gray-400 mt-1">
                        For <?= e($leaveYear) ?>
                    </p>
                </div>

                <div class="bg-white rounded-2xl border border-gray-100 p-5">
                    <p class="text-sm text-gray-500">Total Entitlement</p>
                    <h2 class="text-2xl font-bold text-gray-900 mt-2">
                        <?= number_format((float) $summary['total_entitled'], 2) ?>
                    </h2>
                    <p class="text-xs text-gray-400 mt-1">
                        Days allocated
                    </p>
                </div>

                <div class="bg-white rounded-2xl border border-gray-100 p-5">
                    <p class="text-sm text-gray-500">Days Used</p>
                    <h2 class="text-2xl font-bold text-amber-600 mt-2">
                        <?= number_format((float) $summary['total_used'], 2) ?>
                    </h2>
                    <p class="text-xs text-gray-400 mt-1">
                        Approved leave
                    </p>
                </div>

                <div class="bg-white rounded-2xl border border-gray-100 p-5">
                    <p class="text-sm text-gray-500">Available Days</p>
                    <h2 class="text-2xl font-bold text-emerald-600 mt-2">
                        <?= number_format($totalAvailable, 2) ?>
                    </h2>
                    <p class="text-xs text-gray-400 mt-1">
                        Remaining entitlement
                    </p>
                </div>

            </div>

            <!-- Filters -->
            <div class="bg-white rounded-2xl border border-gray-100 p-5">

                <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Search
                        </label>

                        <input
                            type="text"
                            name="search"
                            value="<?= e($search) ?>"
                            placeholder="Employee name or number..."
                            class="w-full rounded-xl border border-gray-200 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Leave Type
                        </label>

                        <select
                            name="leave_type"
                            class="w-full rounded-xl border border-gray-200 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <option value="0">All leave types</option>

                            <?php foreach ($leaveTypes as $type): ?>
                                <option
                                    value="<?= (int) $type['id'] ?>"
                                    <?= $leaveTypeId === (int) $type['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($type['name']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Leave Year
                        </label>

                        <select
                            name="year"
                            class="w-full rounded-xl border border-gray-200 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <?php for ($year = (int) date('Y') - 5; $year <= (int) date('Y') + 1; $year++): ?>
                                <option
                                    value="<?= $year ?>"
                                    <?= $leaveYear === $year ? 'selected' : '' ?>
                                >
                                    <?= $year ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="flex items-end gap-2">

                        <button
                            type="submit"
                            class="flex-1 px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
                        >
                            Apply Filters
                        </button>

                        <a
                            href="<?= e(app_url('leave/balances.php')) ?>"
                            class="px-4 py-2.5 rounded-xl border border-gray-200 text-sm font-semibold text-gray-600 hover:bg-gray-50"
                        >
                            Reset
                        </a>

                    </div>

                </form>

            </div>

            <!-- Balances table -->
            <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">

                <div class="p-5 border-b border-gray-100">
                    <h2 class="font-semibold text-gray-900">
                        Employee Leave Balances
                    </h2>

                    <p class="text-sm text-gray-500 mt-1">
                        Showing balances for <?= e($leaveYear) ?>.
                    </p>
                </div>

                <div class="overflow-x-auto">

                    <table class="w-full text-sm text-left">

                        <thead class="bg-gray-50 text-gray-500">
                            <tr>
                                <th class="px-5 py-4 font-medium">Employee</th>
                                <th class="px-5 py-4 font-medium">Leave Type</th>
                                <th class="px-5 py-4 font-medium">Entitled</th>
                                <th class="px-5 py-4 font-medium">Carried Forward</th>
                                <th class="px-5 py-4 font-medium">Used</th>
                                <th class="px-5 py-4 font-medium">Available</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100">

                            <?php if (empty($balances)): ?>

                                <tr>
                                    <td colspan="6" class="px-5 py-12 text-center">

                                        <p class="font-semibold text-gray-700">
                                            No leave balances found
                                        </p>

                                        <p class="text-sm text-gray-500 mt-1">
                                            Balances will appear here once they have been created.
                                        </p>

                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($balances as $balance): ?>

                                    <?php
                                    $available = (float) $balance['entitled_days']
                                        + (float) $balance['carried_forward_days']
                                        - (float) $balance['used_days'];
                                    ?>

                                    <tr class="hover:bg-gray-50">

                                        <td class="px-5 py-4">

                                            <p class="font-semibold text-gray-900">
                                                <?= e($balance['first_name'] . ' ' . $balance['last_name']) ?>
                                            </p>

                                            <p class="text-xs text-gray-500 mt-1">
                                                <?= e($balance['employee_number']) ?>
                                            </p>

                                        </td>

                                        <td class="px-5 py-4">

                                            <p class="font-medium text-gray-800">
                                                <?= e($balance['leave_type']) ?>
                                            </p>

                                            <p class="text-xs text-gray-500 mt-1">
                                                <?= e($balance['leave_code']) ?>
                                            </p>

                                        </td>

                                        <td class="px-5 py-4 text-gray-700">
                                            <?= number_format((float) $balance['entitled_days'], 2) ?>
                                        </td>

                                        <td class="px-5 py-4 text-gray-700">
                                            <?= number_format((float) $balance['carried_forward_days'], 2) ?>
                                        </td>

                                        <td class="px-5 py-4 text-amber-600 font-medium">
                                            <?= number_format((float) $balance['used_days'], 2) ?>
                                        </td>

                                        <td class="px-5 py-4">

                                            <span class="inline-flex px-3 py-1 rounded-full text-xs font-semibold <?= $available > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' ?>">
                                                <?= number_format($available, 2) ?> days
                                            </span>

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
                            Showing <?= $totalRecords > 0 ? $offset + 1 : 0 ?>
                            to <?= min($offset + $perPage, $totalRecords) ?>
                            of <?= $totalRecords ?> records
                        </p>

                        <div class="flex items-center gap-2">

                            <?php if ($page > 1): ?>
                                <a
                                    href="?<?= e(http_build_query([
                                        'search' => $search,
                                        'leave_type' => $leaveTypeId,
                                        'year' => $leaveYear,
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
                                        'leave_type' => $leaveTypeId,
                                        'year' => $leaveYear,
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
