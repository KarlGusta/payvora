
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Departments';

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';

$allowedStatuses = ['active', 'inactive'];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

$conditions = ['company_id = ?'];
$params = [$companyId];

if ($search !== '') {
    $conditions[] = '(name LIKE ? OR description LIKE ?)';
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if ($status !== '') {
    $conditions[] = 'status = ?';
    $params[] = $status;
}

$where = implode(' AND ', $conditions);

// Department statistics.
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'active') AS active,
        SUM(status = 'inactive') AS inactive
    FROM departments
    WHERE company_id = ?
");

$stmt->execute([$companyId]);
$stats = $stmt->fetch();

// Pagination.
$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM departments
    WHERE $where
");

$countStmt->execute($params);
$totalDepartments = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalDepartments / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Fetch departments.
$stmt = $pdo->prepare("
    SELECT id, name, description, status, created_at
    FROM departments
    WHERE $where
    ORDER BY name ASC
    LIMIT $perPage OFFSET $offset
");

$stmt->execute($params);
$departments = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-6 lg:p-8">

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">

            <div>
                <h1 class="text-2xl font-bold text-gray-900">
                    Departments
                </h1>

                <p class="text-gray-500 mt-1">
                    Organise your workforce into departments.
                </p>
            </div>

            <a href="<?= app_url('departments/create.php') ?>"
               class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-payvora-primary text-white rounded-xl font-semibold hover:bg-indigo-700 transition">

                <i data-lucide="plus" class="w-5 h-5"></i>
                Add Department

            </a>

        </div>

        <!-- Statistics -->

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-5 mb-8">

            <div class="bg-white rounded-2xl border border-gray-100 p-6">
                <p class="text-sm text-gray-500">Total Departments</p>

                <h2 class="text-3xl font-bold text-gray-900 mt-2">
                    <?= (int) $stats['total'] ?>
                </h2>

                <p class="text-xs text-gray-400 mt-2">
                    All registered departments
                </p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 p-6">
                <p class="text-sm text-gray-500">Active Departments</p>

                <h2 class="text-3xl font-bold text-green-600 mt-2">
                    <?= (int) $stats['active'] ?>
                </h2>

                <p class="text-xs text-gray-400 mt-2">
                    Currently operational
                </p>
            </div>

            <div class="bg-white rounded-2xl border border-gray-100 p-6">
                <p class="text-sm text-gray-500">Inactive Departments</p>

                <h2 class="text-3xl font-bold text-gray-500 mt-2">
                    <?= (int) $stats['inactive'] ?>
                </h2>

                <p class="text-xs text-gray-400 mt-2">
                    Currently inactive
                </p>
            </div>

        </div>

        <!-- Department Directory -->

        <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">

            <div class="p-6 border-b border-gray-100">

                <h2 class="text-lg font-bold text-gray-900">
                    Department Directory
                </h2>

                <p class="text-sm text-gray-500 mt-1">
                    View and manage your organisation's departments.
                </p>

            </div>

            <div class="p-6 border-b border-gray-100">

                <form method="GET" class="flex flex-col sm:flex-row gap-3">

                    <input
                        type="text"
                        name="search"
                        value="<?= e($search) ?>"
                        placeholder="Search departments..."
                        class="flex-1 px-4 py-3 border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >

                    <select
                        name="status"
                        class="px-4 py-3 border border-gray-200 rounded-xl bg-white"
                    >
                        <option value="">All Statuses</option>

                        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>
                            Active
                        </option>

                        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>
                            Inactive
                        </option>
                    </select>

                    <button
                        type="submit"
                        class="px-6 py-3 bg-gray-900 text-white rounded-xl font-medium hover:bg-gray-700"
                    >
                        Search
                    </button>

                </form>

            </div>

            <div class="overflow-x-auto">

                <table class="w-full text-sm text-left">

                    <thead class="bg-gray-50 text-gray-500">
                        <tr>
                            <th class="px-6 py-4 font-semibold">Department</th>
                            <th class="px-6 py-4 font-semibold">Description</th>
                            <th class="px-6 py-4 font-semibold">Date Created</th>
                            <th class="px-6 py-4 font-semibold">Status</th>
                            <th class="px-6 py-4 font-semibold text-right">Action</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">

                        <?php if (empty($departments)): ?>

                            <tr>
                                <td colspan="5" class="px-6 py-16 text-center">

                                    <div class="flex flex-col items-center">

                                        <div class="w-14 h-14 bg-indigo-50 rounded-2xl flex items-center justify-center mb-4">
                                            <i data-lucide="building-2" class="w-7 h-7 text-indigo-500"></i>
                                        </div>

                                        <h3 class="font-semibold text-gray-900">
                                            No departments found
                                        </h3>

                                        <p class="text-gray-500 mt-1">
                                            Create your first department to get started.
                                        </p>

                                        <a href="<?= app_url('departments/create.php') ?>"
                                           class="mt-5 text-indigo-600 font-semibold hover:text-indigo-800">
                                            Add your first department
                                        </a>

                                    </div>

                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($departments as $department): ?>

                                <tr class="hover:bg-gray-50">

                                    <td class="px-6 py-4">

                                        <div class="flex items-center gap-3">

                                            <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center text-indigo-600 font-bold">
                                                <?= e(strtoupper(substr($department['name'], 0, 1))) ?>
                                            </div>

                                            <span class="font-semibold text-gray-900">
                                                <?= e($department['name']) ?>
                                            </span>

                                        </div>

                                    </td>

                                    <td class="px-6 py-4 text-gray-500">
                                        <?= e($department['description'] ?: 'No description') ?>
                                    </td>

                                    <td class="px-6 py-4 text-gray-500">
                                        <?= date('d M Y', strtotime($department['created_at'])) ?>
                                    </td>

                                    <td class="px-6 py-4">

                                        <?php if ($department['status'] === 'active'): ?>

                                            <span class="px-3 py-1 rounded-full text-xs font-semibold bg-green-50 text-green-700">
                                                Active
                                            </span>

                                        <?php else: ?>

                                            <span class="px-3 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">
                                                Inactive
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td class="px-6 py-4 text-right">

                                        <a href="<?= app_url('departments/edit.php?id=' . (int) $department['id']) ?>"
                                           class="text-indigo-600 font-semibold hover:text-indigo-800">
                                            Edit
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- Pagination -->

            <?php if ($totalDepartments > 0): ?>

                <div class="px-6 py-4 border-t border-gray-100 flex flex-col sm:flex-row justify-between items-center gap-3">

                    <p class="text-sm text-gray-500">
                        Showing <?= $offset + 1 ?> to
                        <?= min($offset + $perPage, $totalDepartments) ?>
                        of <?= $totalDepartments ?> departments
                    </p>

                    <div class="flex items-center gap-2">

                        <?php if ($page > 1): ?>

                            <a href="?<?= e(http_build_query([
                                'search' => $search,
                                'status' => $status,
                                'page' => $page - 1
                            ])) ?>"
                               class="px-4 py-2 border border-gray-200 rounded-lg text-sm hover:bg-gray-50">
                                Previous
                            </a>

                        <?php endif; ?>

                        <span class="text-sm text-gray-500 px-2">
                            Page <?= $page ?> of <?= $totalPages ?>
                        </span>

                        <?php if ($page < $totalPages): ?>

                            <a href="?<?= e(http_build_query([
                                'search' => $search,
                                'status' => $status,
                                'page' => $page + 1
                            ])) ?>"
                               class="px-4 py-2 border border-gray-200 rounded-lg text-sm hover:bg-gray-50">
                                Next
                            </a>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endif; ?>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
