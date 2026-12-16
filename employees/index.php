
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$canManageEmployees = has_role(['company_admin', 'hr_manager']);

$pageTitle = 'Employees';

// Search and filters.
$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';

$allowedStatuses = [
    'active',
    'on_leave',
    'terminated',
    'resigned'
];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

// Pagination.
$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));

// Statistics, excluding archived employees.
$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN employment_status = 'active' THEN 1 ELSE 0 END) AS active,
        SUM(CASE WHEN employment_status = 'on_leave' THEN 1 ELSE 0 END) AS on_leave,
        SUM(
            CASE
                WHEN employment_status IN ('terminated', 'resigned')
                THEN 1 ELSE 0
            END
        ) AS inactive
    FROM employees
    WHERE company_id = ?
      AND archived_at IS NULL
");

$statsStmt->execute([$companyId]);
$stats = $statsStmt->fetch();

// Build employee directory conditions.
$conditions = [
    'e.company_id = ?',
    'e.archived_at IS NULL'
];

$params = [$companyId];

if ($search !== '') {
    $conditions[] = "(
        e.first_name LIKE ?
        OR e.middle_name LIKE ?
        OR e.last_name LIKE ?
        OR e.employee_number LIKE ?
        OR e.work_email LIKE ?
    )";

    $searchTerm = '%' . $search . '%';

    array_push(
        $params,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm,
        $searchTerm
    );
}

if ($status !== '') {
    $conditions[] = 'e.employment_status = ?';
    $params[] = $status;
}

$whereSql = implode(' AND ', $conditions);

// Total matching employees.
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM employees e
    WHERE $whereSql
");

$countStmt->execute($params);

$totalEmployees = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalEmployees / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

// Fetch employees.
$employeesStmt = $pdo->prepare("
    SELECT
        e.id,
        e.employee_number,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.work_email,
        e.hire_date,
        e.employment_status,
        d.name AS department_name,
        p.title AS position_title
    FROM employees e
    LEFT JOIN departments d
        ON d.id = e.department_id
        AND d.company_id = e.company_id
    LEFT JOIN positions p
        ON p.id = e.position_id
        AND p.company_id = e.company_id
    WHERE $whereSql
    ORDER BY e.created_at DESC
    LIMIT $perPage OFFSET $offset
");

$employeesStmt->execute($params);

$employees = $employeesStmt->fetchAll();

function employee_status_label(string $status): string
{
    return match ($status) {
        'active' => 'Active',
        'on_leave' => 'On Leave',
        'terminated' => 'Terminated',
        'resigned' => 'Resigned',
        default => ucfirst(str_replace('_', ' ', $status))
    };
}

function employee_status_class(string $status): string
{
    return match ($status) {
        'active' => 'bg-green-100 text-green-700',
        'on_leave' => 'bg-yellow-100 text-yellow-700',
        'terminated' => 'bg-red-100 text-red-700',
        'resigned' => 'bg-gray-100 text-gray-700',
        default => 'bg-gray-100 text-gray-700'
    };
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';

?>

<main class="flex-1 min-w-0">

    <div class="p-6 lg:p-8">

        <!-- Page heading -->
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">

            <div>
                <h1 class="text-2xl font-bold text-gray-900">
                    Employee Directory
                </h1>

                <p class="text-sm text-gray-500 mt-1">
                    Manage and view your company's employees.
                </p>
            </div>

            <?php if ($canManageEmployees): ?>

                <div class="flex flex-wrap gap-3">

                    <a
                        href="<?= app_url('employees/archived.php') ?>"
                        class="inline-flex items-center px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-semibold text-gray-700 hover:bg-gray-50"
                    >
                        Archived Employees
                    </a>

                    <a
                        href="<?= app_url('employees/create.php') ?>"
                        class="inline-flex items-center px-4 py-2.5 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700"
                    >
                        + Add Employee
                    </a>

                </div>

            <?php endif; ?>

        </div>

        <!-- Statistics -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5 mb-8">

            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <p class="text-sm text-gray-500">Total Employees</p>

                <p class="text-3xl font-bold text-gray-900 mt-2">
                    <?= number_format((int) ($stats['total'] ?? 0)) ?>
                </p>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <p class="text-sm text-gray-500">Active Employees</p>

                <p class="text-3xl font-bold text-green-600 mt-2">
                    <?= number_format((int) ($stats['active'] ?? 0)) ?>
                </p>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <p class="text-sm text-gray-500">On Leave</p>

                <p class="text-3xl font-bold text-yellow-600 mt-2">
                    <?= number_format((int) ($stats['on_leave'] ?? 0)) ?>
                </p>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-5">
                <p class="text-sm text-gray-500">Inactive Employees</p>

                <p class="text-3xl font-bold text-gray-600 mt-2">
                    <?= number_format((int) ($stats['inactive'] ?? 0)) ?>
                </p>
            </div>

        </div>

        <!-- Employee directory -->
        <div class="bg-white rounded-xl border border-gray-200">

            <div class="p-5 border-b border-gray-200">

                <form
                    method="GET"
                    class="flex flex-col md:flex-row gap-3"
                >

                    <div class="flex-1">

                        <input
                            type="text"
                            name="search"
                            value="<?= e($search) ?>"
                            placeholder="Search by name, employee number or email..."
                            class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                        >

                    </div>

                    <div class="w-full md:w-48">

                        <select
                            name="status"
                            class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:ring-2 focus:ring-indigo-500"
                        >

                            <option value="">All Statuses</option>

                            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>
                                Active
                            </option>

                            <option value="on_leave" <?= $status === 'on_leave' ? 'selected' : '' ?>>
                                On Leave
                            </option>

                            <option value="terminated" <?= $status === 'terminated' ? 'selected' : '' ?>>
                                Terminated
                            </option>

                            <option value="resigned" <?= $status === 'resigned' ? 'selected' : '' ?>>
                                Resigned
                            </option>

                        </select>

                    </div>

                    <button
                        type="submit"
                        class="px-5 py-2.5 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700"
                    >
                        Search
                    </button>

                    <a
                        href="<?= app_url('employees/index.php') ?>"
                        class="px-5 py-2.5 border border-gray-300 text-gray-700 rounded-lg text-sm font-semibold hover:bg-gray-50 text-center"
                    >
                        Reset
                    </a>

                </form>

            </div>

            <div class="overflow-x-auto">

                <table class="w-full text-sm text-left">

                    <thead class="bg-gray-50 text-gray-500 uppercase text-xs">

                        <tr>
                            <th class="px-6 py-4">Employee</th>
                            <th class="px-6 py-4">Employee ID</th>
                            <th class="px-6 py-4">Department</th>
                            <th class="px-6 py-4">Position</th>
                            <th class="px-6 py-4">Hire Date</th>
                            <th class="px-6 py-4">Status</th>
                            <th class="px-6 py-4">Action</th>
                        </tr>

                    </thead>

                    <tbody class="divide-y divide-gray-100">

                        <?php if (empty($employees)): ?>

                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center">

                                    <p class="text-gray-500 font-medium">
                                        No employees found.
                                    </p>

                                    <p class="text-sm text-gray-400 mt-1">
                                        Try changing your search or filters.
                                    </p>

                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($employees as $employee): ?>

                                <?php
                                $fullName = trim(
                                    $employee['first_name'] . ' ' .
                                    ($employee['middle_name'] ?? '') . ' ' .
                                    $employee['last_name']
                                );
                                ?>

                                <tr class="hover:bg-gray-50">

                                    <td class="px-6 py-4">

                                        <div class="font-semibold text-gray-900">
                                            <?= e($fullName) ?>
                                        </div>

                                        <div class="text-xs text-gray-500 mt-1">
                                            <?= e($employee['work_email'] ?: 'No work email') ?>
                                        </div>

                                    </td>

                                    <td class="px-6 py-4 text-gray-600">
                                        <?= e($employee['employee_number']) ?>
                                    </td>

                                    <td class="px-6 py-4 text-gray-600">
                                        <?= e($employee['department_name'] ?? 'Not assigned') ?>
                                    </td>

                                    <td class="px-6 py-4 text-gray-600">
                                        <?= e($employee['position_title'] ?? 'Not assigned') ?>
                                    </td>

                                    <td class="px-6 py-4 text-gray-600">
                                        <?= $employee['hire_date']
                                            ? date('d M Y', strtotime($employee['hire_date']))
                                            : 'Not provided' ?>
                                    </td>

                                    <td class="px-6 py-4">

                                        <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold <?= employee_status_class($employee['employment_status']) ?>">
                                            <?= e(employee_status_label($employee['employment_status'])) ?>
                                        </span>

                                    </td>

                                    <td class="px-6 py-4">

                                        <div class="flex items-center gap-3">

                                            <a
                                                href="<?= app_url('employees/view.php?id=' . (int) $employee['id']) ?>"
                                                class="text-indigo-600 hover:text-indigo-800 font-semibold"
                                            >
                                                View
                                            </a>

                                            <?php if ($canManageEmployees): ?>

                                                <a
                                                    href="<?= app_url('employees/status.php?id=' . (int) $employee['id']) ?>"
                                                    class="text-gray-600 hover:text-gray-900 font-semibold"
                                                >
                                                    Change Status
                                                </a>

                                            <?php endif; ?>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>

                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 px-6 py-4 border-t border-gray-200">

                    <p class="text-sm text-gray-500">
                        Showing
                        <?= $totalEmployees > 0 ? $offset + 1 : 0 ?>
                        to
                        <?= min($offset + $perPage, $totalEmployees) ?>
                        of
                        <?= number_format($totalEmployees) ?>
                        employees
                    </p>

                    <div class="flex items-center gap-2">

                        <?php if ($page > 1): ?>

                            <a
                                href="?<?= http_build_query([
                                    'search' => $search,
                                    'status' => $status,
                                    'page' => $page - 1
                                ]) ?>"
                                class="px-3 py-2 border border-gray-300 rounded-lg text-sm hover:bg-gray-50"
                            >
                                Previous
                            </a>

                        <?php endif; ?>

                        <span class="px-3 py-2 text-sm text-gray-600">
                            Page <?= $page ?> of <?= $totalPages ?>
                        </span>

                        <?php if ($page < $totalPages): ?>

                            <a
                                href="?<?= http_build_query([
                                    'search' => $search,
                                    'status' => $status,
                                    'page' => $page + 1
                                ]) ?>"
                                class="px-3 py-2 border border-gray-300 rounded-lg text-sm hover:bg-gray-50"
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
