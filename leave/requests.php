
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Leave Requests';

$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

$allowedStatuses = ['pending', 'approved', 'rejected', 'cancelled'];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$where = ['lr.company_id = ?'];
$params = [$companyId];

if ($status !== '') {
    $where[] = 'lr.status = ?';
    $params[] = $status;
}

if ($search !== '') {
    $where[] = "(
        e.first_name LIKE ?
        OR e.last_name LIKE ?
        OR e.employee_number LIKE ?
        OR lt.name LIKE ?
        OR lr.reason LIKE ?
    )";

    $term = '%' . $search . '%';

    $params = array_merge($params, [
        $term,
        $term,
        $term,
        $term,
        $term
    ]);
}

$whereSql = implode(' AND ', $where);

// Get request statistics.
$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS rejected
    FROM leave_requests
    WHERE company_id = ?
");

$statsStmt->execute([$companyId]);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

// Count filtered requests.
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM leave_requests lr
    INNER JOIN employees e ON e.id = lr.employee_id
    INNER JOIN leave_types lt ON lt.id = lr.leave_type_id
    WHERE $whereSql
");

$countStmt->execute($params);

$totalRecords = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRecords / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

// Fetch leave requests.
$stmt = $pdo->prepare("
    SELECT
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.total_days,
        lr.reason,
        lr.status,
        lr.created_at,
        e.first_name,
        e.last_name,
        e.employee_number,
        lt.name AS leave_type_name,
        lt.code AS leave_type_code
    FROM leave_requests lr
    INNER JOIN employees e ON e.id = lr.employee_id
    INNER JOIN leave_types lt ON lt.id = lr.leave_type_id
    WHERE $whereSql
    ORDER BY
        CASE WHEN lr.status = 'pending' THEN 0 ELSE 1 END,
        lr.created_at DESC
    LIMIT $perPage OFFSET $offset
");

$stmt->execute($params);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

function leave_request_status_class(string $status): string
{
    return match ($status) {
        'pending' => 'bg-amber-50 text-amber-700',
        'approved' => 'bg-emerald-50 text-emerald-700',
        'rejected' => 'bg-red-50 text-red-700',
        'cancelled' => 'bg-gray-100 text-gray-600',
        default => 'bg-gray-100 text-gray-600',
    };
}

function leave_request_query(array $overrides = []): string
{
    $values = [
        'search' => $_GET['search'] ?? '',
        'status' => $_GET['status'] ?? '',
        'page' => $_GET['page'] ?? 1,
    ];

    $values = array_merge($values, $overrides);

    return '?' . http_build_query(array_filter(
        $values,
        fn($value) => $value !== '' && $value !== null
    ));
}

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-4 sm:p-6 lg:p-8 space-y-6">

        <!-- Page heading -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

            <div>
                <h1 class="text-2xl font-semibold text-payvora-navy">
                    Leave Requests
                </h1>

                <p class="mt-1 text-sm text-payvora-muted">
                    Review and manage employee leave applications.
                </p>
            </div>

            <a href="<?= app_url('leave/apply.php') ?>"
               class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-payvora-primary text-white text-sm font-medium hover:opacity-90">

                <i data-lucide="plus" class="w-4 h-4"></i>
                Apply for Leave

            </a>

        </div>

        <!-- Statistics -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">

            <div class="bg-white rounded-2xl border border-gray-100 p-5">
                <p class="text-sm text-payvora-muted">Total Requests</p>
                <p class="mt-2 text-2xl font-semibold text-payvora-navy">
                    <?= number_format((int) ($stats['total'] ?? 0)) ?>
                </p>
                <p class="mt-1 text-xs text-payvora-muted">All applications</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 p-5">
                <p class="text-sm text-payvora-muted">Pending</p>
                <p class="mt-2 text-2xl font-semibold text-amber-600">
                    <?= number_format((int) ($stats['pending'] ?? 0)) ?>
                </p>
                <p class="mt-1 text-xs text-payvora-muted">Awaiting review</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 p-5">
                <p class="text-sm text-payvora-muted">Approved</p>
                <p class="mt-2 text-2xl font-semibold text-emerald-600">
                    <?= number_format((int) ($stats['approved'] ?? 0)) ?>
                </p>
                <p class="mt-1 text-xs text-payvora-muted">Approved applications</p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 p-5">
                <p class="text-sm text-payvora-muted">Rejected</p>
                <p class="mt-2 text-2xl font-semibold text-red-600">
                    <?= number_format((int) ($stats['rejected'] ?? 0)) ?>
                </p>
                <p class="mt-1 text-xs text-payvora-muted">Rejected applications</p>
            </div>

        </div>

        <!-- Requests table -->
        <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">

            <div class="p-5 border-b border-gray-100">

                <form method="GET" class="flex flex-col lg:flex-row gap-3">

                    <div class="relative flex-1">

                        <i data-lucide="search"
                           class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400"></i>

                        <input
                            type="text"
                            name="search"
                            value="<?= e($search) ?>"
                            placeholder="Search employee, leave type or reason..."
                            class="w-full h-11 pl-10 pr-4 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary/20"
                        >

                    </div>

                    <select
                        name="status"
                        class="h-11 px-4 rounded-xl border border-gray-200 text-sm bg-white"
                    >
                        <option value="">All statuses</option>
                        <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>>Approved</option>
                        <option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                        <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    </select>

                    <button
                        type="submit"
                        class="h-11 px-5 rounded-xl bg-payvora-primary text-white text-sm font-medium"
                    >
                        Search
                    </button>

                    <?php if ($search !== '' || $status !== ''): ?>
                        <a href="<?= app_url('leave/requests.php') ?>"
                           class="h-11 px-4 inline-flex items-center justify-center rounded-xl border border-gray-200 text-sm text-payvora-navy">
                            Clear
                        </a>
                    <?php endif; ?>

                </form>

            </div>

            <div class="overflow-x-auto">

                <table class="w-full text-sm text-left">

                    <thead class="bg-gray-50 text-payvora-muted text-xs uppercase tracking-wide">

                        <tr>
                            <th class="px-5 py-4 font-semibold">Employee</th>
                            <th class="px-5 py-4 font-semibold">Leave Type</th>
                            <th class="px-5 py-4 font-semibold">Leave Period</th>
                            <th class="px-5 py-4 font-semibold">Days</th>
                            <th class="px-5 py-4 font-semibold">Submitted</th>
                            <th class="px-5 py-4 font-semibold">Status</th>
                            <th class="px-5 py-4 font-semibold text-right">Action</th>
                        </tr>

                    </thead>

                    <tbody class="divide-y divide-gray-100">

                        <?php if (empty($requests)): ?>

                            <tr>
                                <td colspan="7" class="px-5 py-16 text-center">

                                    <div class="w-12 h-12 mx-auto rounded-2xl bg-gray-100 flex items-center justify-center">
                                        <i data-lucide="calendar-days" class="w-6 h-6 text-gray-400"></i>
                                    </div>

                                    <p class="mt-4 font-medium text-payvora-navy">
                                        No leave requests found
                                    </p>

                                    <p class="mt-1 text-sm text-payvora-muted">
                                        Applications will appear here when employees apply for leave.
                                    </p>

                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($requests as $request): ?>

                                <tr class="hover:bg-gray-50/70">

                                    <td class="px-5 py-4">

                                        <p class="font-medium text-payvora-navy">
                                            <?= e($request['first_name'] . ' ' . $request['last_name']) ?>
                                        </p>

                                        <p class="text-xs text-payvora-muted mt-1">
                                            <?= e($request['employee_number']) ?>
                                        </p>

                                    </td>

                                    <td class="px-5 py-4">

                                        <p class="font-medium text-payvora-navy">
                                            <?= e($request['leave_type_name']) ?>
                                        </p>

                                        <p class="text-xs text-payvora-muted mt-1">
                                            <?= e($request['leave_type_code']) ?>
                                        </p>

                                    </td>

                                    <td class="px-5 py-4 text-payvora-navy whitespace-nowrap">

                                        <?= date('d M Y', strtotime($request['start_date'])) ?>
                                        <span class="text-payvora-muted">to</span>
                                        <?= date('d M Y', strtotime($request['end_date'])) ?>

                                    </td>

                                    <td class="px-5 py-4 text-payvora-navy whitespace-nowrap">
                                        <?= number_format((float) $request['total_days'], 2) ?>
                                        <?= (float) $request['total_days'] === 1.0 ? 'day' : 'days' ?>
                                    </td>

                                    <td class="px-5 py-4 text-payvora-muted whitespace-nowrap">
                                        <?= date('d M Y', strtotime($request['created_at'])) ?>
                                    </td>

                                    <td class="px-5 py-4">

                                        <span class="inline-flex px-3 py-1 rounded-full text-xs font-medium <?= leave_request_status_class($request['status']) ?>">
                                            <?= e(ucfirst($request['status'])) ?>
                                        </span>

                                    </td>

                                    <td class="px-5 py-4 text-right">

                                        <a href="<?= app_url('leave/view-request.php?id=' . (int) $request['id']) ?>"
                                           class="inline-flex items-center gap-1 text-payvora-primary font-medium hover:underline">

                                            View
                                            <i data-lucide="arrow-up-right" class="w-4 h-4"></i>

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- Pagination -->
            <?php if ($totalRecords > 0): ?>

                <div class="px-5 py-4 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">

                    <p class="text-sm text-payvora-muted">
                        Showing
                        <?= $offset + 1 ?>
                        to
                        <?= min($offset + $perPage, $totalRecords) ?>
                        of
                        <?= number_format($totalRecords) ?>
                        requests
                    </p>

                    <div class="flex items-center gap-2">

                        <?php if ($page > 1): ?>
                            <a href="<?= e(leave_request_query(['page' => $page - 1])) ?>"
                               class="px-3 py-2 rounded-lg border border-gray-200 text-sm text-payvora-navy hover:bg-gray-50">
                                Previous
                            </a>
                        <?php endif; ?>

                        <span class="px-3 py-2 text-sm text-payvora-muted">
                            Page <?= $page ?> of <?= $totalPages ?>
                        </span>

                        <?php if ($page < $totalPages): ?>
                            <a href="<?= e(leave_request_query(['page' => $page + 1])) ?>"
                               class="px-3 py-2 rounded-lg border border-gray-200 text-sm text-payvora-navy hover:bg-gray-50">
                                Next
                            </a>
                        <?php endif; ?>

                    </div>

                </div>

            <?php endif; ?>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
