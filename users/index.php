
<?php

// Application configuration must load first.
require_once __DIR__ . '/../config/app.php';

// Database connection.
require_once __DIR__ . '/../config/database.php';

// Core application functions and authentication.
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

// Permission controls.
require_once __DIR__ . '/../includes/permissions.php';

// Require permission to view users.
require_permission('users.view');

$user = current_user();

if (!$user || empty($user['company_id'])) {
    http_response_code(403);
    exit('You do not have access to a company workspace.');
}

$companyId = (int) $user['company_id'];

$search = trim($_GET['search'] ?? '');
$roleFilter = trim($_GET['role'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$allowedRoles = [
    'company_admin',
    'hr_manager',
    'payroll_manager',
    'employee'
];

$allowedStatuses = [
    'active',
    'inactive',
    'suspended'
];

// Build filters.
$where = ['company_id = ?'];
$params = [$companyId];

if ($search !== '') {
    $where[] = '(name LIKE ? OR email LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

if (in_array($roleFilter, $allowedRoles, true)) {
    $where[] = 'role = ?';
    $params[] = $roleFilter;
}

if (in_array($statusFilter, $allowedStatuses, true)) {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
}

$whereSql = implode(' AND ', $where);

// Fetch company users.
$stmt = $pdo->prepare("
    SELECT
        id,
        name,
        email,
        role,
        status,
        last_login,
        created_at
    FROM users
    WHERE $whereSql
    ORDER BY created_at DESC
");

$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Account statistics.
$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_users,
        SUM(status = 'active') AS active_users,
        SUM(status = 'inactive') AS inactive_users,
        SUM(status = 'suspended') AS suspended_users
    FROM users
    WHERE company_id = ?
");

$statsStmt->execute([$companyId]);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

$pageTitle = 'User Management';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <!-- Page heading -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">

        <div>
            <h1 class="text-2xl font-semibold text-payvora-navy">
                User Management
            </h1>

            <p class="text-sm text-payvora-muted mt-1">
                Manage user accounts and control access to your company workspace.
            </p>
        </div>

        <?php if (has_permission('users.create')): ?>
            <a href="<?= e(app_url('users/create.php')) ?>"
               class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-payvora-primary text-white text-sm font-medium hover:opacity-90 transition">

                <i data-lucide="user-plus" class="w-4 h-4"></i>
                Add User

            </a>
        <?php endif; ?>

    </div>

    <!-- Statistics -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">

        <div class="bg-white rounded-2xl border border-gray-100 p-5">
            <p class="text-sm text-payvora-muted">Total Users</p>
            <p class="text-2xl font-semibold text-payvora-navy mt-2">
                <?= number_format((int) $stats['total_users']) ?>
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 p-5">
            <p class="text-sm text-payvora-muted">Active Users</p>
            <p class="text-2xl font-semibold text-green-600 mt-2">
                <?= number_format((int) $stats['active_users']) ?>
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 p-5">
            <p class="text-sm text-payvora-muted">Inactive Users</p>
            <p class="text-2xl font-semibold text-amber-600 mt-2">
                <?= number_format((int) $stats['inactive_users']) ?>
            </p>
        </div>

        <div class="bg-white rounded-2xl border border-gray-100 p-5">
            <p class="text-sm text-payvora-muted">Suspended Users</p>
            <p class="text-2xl font-semibold text-red-600 mt-2">
                <?= number_format((int) $stats['suspended_users']) ?>
            </p>
        </div>

    </div>

    <!-- Users table -->
    <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">

        <div class="p-5 border-b border-gray-100">

            <h2 class="text-base font-semibold text-payvora-navy">
                Company Users
            </h2>

            <p class="text-sm text-payvora-muted mt-1">
                View and manage accounts belonging to your company.
            </p>

        </div>

        <!-- Filters -->
        <form method="GET" class="p-5 bg-gray-50 border-b border-gray-100">

            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">

                <input
                    type="text"
                    name="search"
                    value="<?= e($search) ?>"
                    placeholder="Search name or email"
                    class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary"
                >

                <select
                    name="role"
                    class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm bg-white"
                >
                    <option value="">All roles</option>

                    <?php foreach ($allowedRoles as $role): ?>
                        <option value="<?= e($role) ?>" <?= $roleFilter === $role ? 'selected' : '' ?>>
                            <?= e(ucwords(str_replace('_', ' ', $role))) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <select
                    name="status"
                    class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm bg-white"
                >
                    <option value="">All statuses</option>

                    <?php foreach ($allowedStatuses as $status): ?>
                        <option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                            <?= e(ucfirst($status)) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <div class="flex gap-2">

                    <button
                        type="submit"
                        class="flex-1 rounded-xl bg-payvora-primary text-white text-sm font-medium px-4 py-3 hover:opacity-90"
                    >
                        Filter
                    </button>

                    <a
                        href="<?= e(app_url('users/index.php')) ?>"
                        class="rounded-xl border border-gray-200 bg-white text-sm px-4 py-3 flex items-center justify-center"
                    >
                        Reset
                    </a>

                </div>

            </div>

        </form>

        <!-- Table -->
        <div class="overflow-x-auto">

            <table class="w-full text-sm text-left">

                <thead class="bg-gray-50 text-payvora-muted">
                    <tr>
                        <th class="px-6 py-4 font-medium">User</th>
                        <th class="px-6 py-4 font-medium">Role</th>
                        <th class="px-6 py-4 font-medium">Status</th>
                        <th class="px-6 py-4 font-medium">Last Login</th>
                        <th class="px-6 py-4 font-medium">Created</th>
                        <th class="px-6 py-4 font-medium text-right">Action</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100">

                    <?php if (empty($users)): ?>

                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center">

                                <div class="flex flex-col items-center">

                                    <i data-lucide="users" class="w-10 h-10 text-gray-300 mb-3"></i>

                                    <p class="font-medium text-payvora-navy">
                                        No users found
                                    </p>

                                    <p class="text-payvora-muted text-xs mt-1">
                                        Try changing your filters or create a new user.
                                    </p>

                                </div>

                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($users as $account): ?>

                            <tr class="hover:bg-gray-50 transition">

                                <td class="px-6 py-4">

                                    <div class="flex items-center gap-3">

                                        <div class="w-10 h-10 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center font-semibold">
                                            <?= e(mb_strtoupper(mb_substr($account['name'], 0, 1))) ?>
                                        </div>

                                        <div>
                                            <p class="font-medium text-payvora-navy">
                                                <?= e($account['name']) ?>
                                            </p>

                                            <p class="text-xs text-payvora-muted mt-1">
                                                <?= e($account['email']) ?>
                                            </p>
                                        </div>

                                    </div>

                                </td>

                                <td class="px-6 py-4 text-payvora-navy">
                                    <?= e(ucwords(str_replace('_', ' ', $account['role']))) ?>
                                </td>

                                <td class="px-6 py-4">

                                    <?php
                                    $statusClasses = [
                                        'active' => 'bg-green-50 text-green-700',
                                        'inactive' => 'bg-amber-50 text-amber-700',
                                        'suspended' => 'bg-red-50 text-red-700'
                                    ];

                                    $statusClass = $statusClasses[$account['status']] ?? 'bg-gray-100 text-gray-700';
                                    ?>

                                    <span class="inline-flex px-3 py-1 rounded-full text-xs font-medium <?= $statusClass ?>">
                                        <?= e(ucfirst($account['status'])) ?>
                                    </span>

                                </td>

                                <td class="px-6 py-4 text-payvora-muted">
                                    <?= $account['last_login'] ? e(date('d M Y', strtotime($account['last_login']))) : 'Never' ?>
                                </td>

                                <td class="px-6 py-4 text-payvora-muted">
                                    <?= e(date('d M Y', strtotime($account['created_at']))) ?>
                                </td>

                                <td class="px-6 py-4 text-right">

                                    <?php if (has_permission('users.edit') || has_permission('users.permissions')): ?>

                                        <a
                                            href="<?= e(app_url('users/manage.php?id=' . (int) $account['id'])) ?>"
                                            class="inline-flex items-center gap-2 text-payvora-primary font-medium hover:underline"
                                        >
                                            <i data-lucide="settings-2" class="w-4 h-4"></i>
                                            Manage
                                        </a>

                                    <?php else: ?>

                                        <span class="text-gray-400">No access</span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="px-6 py-4 border-t border-gray-100 text-xs text-payvora-muted">
            Showing <?= count($users) ?> user account(s).
        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
