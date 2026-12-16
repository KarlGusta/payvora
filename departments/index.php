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
$statsRow = $stmt->fetch();

// Stat cards: [icon, label, value, note]
$stats = [
    ['network',      'Total departments',    (int) ($statsRow['total'] ?? 0),    'All registered departments'],
    ['check-circle', 'Active departments',   (int) ($statsRow['active'] ?? 0),   'Currently operational'],
    ['pause-circle', 'Inactive departments', (int) ($statsRow['inactive'] ?? 0), 'Currently inactive'],
];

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

// Gmail-style colored avatar, stable per department.
function department_avatar_class(int $id): string
{
    $palette = [
        'bg-blue-600',
        'bg-emerald-600',
        'bg-orange-500',
        'bg-purple-600',
        'bg-rose-500',
        'bg-teal-600',
        'bg-indigo-500',
        'bg-amber-600',
    ];

    return $palette[$id % count($palette)];
}

// Keep search/status when building links.
function departments_query(array $overrides = []): string
{
    global $search, $status;

    return '?' . http_build_query(array_filter(
        array_merge(['search' => $search, 'status' => $status], $overrides),
        fn($v) => $v !== '' && $v !== null
    ));
}

$statusTabs = [
    ''         => 'All',
    'active'   => 'Active',
    'inactive' => 'Inactive',
];

$rangeStart = $totalDepartments > 0 ? $offset + 1 : 0;
$rangeEnd   = min($offset + $perPage, $totalDepartments);

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="px-3 pb-4 lg:pr-5">

        <!-- Page heading + compose-style action -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4 px-1">

            <div>
                <h1 class="text-[22px] text-payvora-navy">Departments</h1>
                <p class="text-sm text-payvora-muted">Organise your workforce into departments.</p>
            </div>

            <a
                href="<?= app_url('departments/create.php') ?>"
                class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-2xl bg-payvora-light text-payvora-primary text-sm font-medium hover:shadow-md transition-shadow"
            >
                <i data-lucide="plus" class="w-4 h-4"></i>
                Add department
            </a>

        </div>

        <!-- Stat cards -->
        <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-3">
            <?php foreach ($stats as [$icon, $label, $value, $note]): ?>
                <div class="bg-white rounded-2xl p-5 hover:shadow-md transition-shadow">
                    <div class="flex items-center justify-between">
                        <p class="text-sm text-payvora-muted"><?= e($label) ?></p>
                        <span class="w-9 h-9 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center">
                            <i data-lucide="<?= e($icon) ?>" class="w-4 h-4"></i>
                        </span>
                    </div>
                    <p class="text-2xl text-payvora-navy mt-2"><?= number_format($value) ?></p>
                    <p class="text-xs text-payvora-muted mt-1"><?= e($note) ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Directory -->
        <section class="bg-white rounded-2xl overflow-hidden mt-3">

            <!-- Search bar (Gmail pill) -->
            <div class="px-4 pt-4 pb-2">
                <form method="GET" class="flex items-center gap-2">

                    <?php if ($status !== ''): ?>
                        <input type="hidden" name="status" value="<?= e($status) ?>">
                    <?php endif; ?>

                    <label class="flex-1 flex items-center gap-3 px-4 py-2.5 rounded-full bg-[#eef2f9] focus-within:bg-white focus-within:shadow-md transition">
                        <i data-lucide="search" class="w-5 h-5 shrink-0 text-payvora-muted"></i>
                        <input
                            type="text"
                            name="search"
                            value="<?= e($search) ?>"
                            placeholder="Search departments"
                            class="w-full bg-transparent border-0 p-0 text-sm text-payvora-navy placeholder:text-payvora-muted focus:outline-none focus:ring-0"
                        >
                    </label>

                    <?php if ($search !== '' || $status !== ''): ?>
                        <a
                            href="<?= app_url('departments/index.php') ?>"
                            class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-full text-sm font-medium text-payvora-primary hover:bg-payvora-light transition-colors"
                        >
                            <i data-lucide="x" class="w-4 h-4"></i>
                            Clear
                        </a>
                    <?php endif; ?>

                </form>
            </div>

            <!-- Status tabs (Gmail inbox tabs) -->
            <nav class="flex items-center gap-1 px-4 border-b border-black/5 overflow-x-auto">
                <?php foreach ($statusTabs as $value => $label): ?>
                    <?php $isActive = $status === $value; ?>
                    <a
                        href="<?= e(departments_query(['status' => $value, 'page' => null])) ?>"
                        class="whitespace-nowrap px-4 py-3 text-sm border-b-[3px] transition-colors <?= $isActive
                            ? 'border-payvora-primary text-payvora-primary font-medium'
                            : 'border-transparent text-payvora-muted hover:bg-[#f6f7fb] hover:text-payvora-navy' ?>"
                    >
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- Toolbar: count + pager -->
            <div class="flex items-center justify-between px-5 py-2 text-xs text-payvora-muted border-b border-black/5">
                <span>
                    <?= number_format($totalDepartments) ?>
                    <?= $totalDepartments === 1 ? 'department' : 'departments' ?>
                </span>

                <div class="flex items-center gap-1">
                    <span class="mr-2">
                        <?= number_format($rangeStart) ?>&ndash;<?= number_format($rangeEnd) ?>
                        of <?= number_format($totalDepartments) ?>
                    </span>

                    <?php if ($page > 1): ?>
                        <a
                            href="<?= e(departments_query(['page' => $page - 1])) ?>"
                            class="w-9 h-9 rounded-full flex items-center justify-center text-payvora-navy hover:bg-black/5"
                            aria-label="Previous page"
                        >
                            <i data-lucide="chevron-left" class="w-5 h-5"></i>
                        </a>
                    <?php else: ?>
                        <span class="w-9 h-9 rounded-full flex items-center justify-center text-black/20">
                            <i data-lucide="chevron-left" class="w-5 h-5"></i>
                        </span>
                    <?php endif; ?>

                    <?php if ($page < $totalPages): ?>
                        <a
                            href="<?= e(departments_query(['page' => $page + 1])) ?>"
                            class="w-9 h-9 rounded-full flex items-center justify-center text-payvora-navy hover:bg-black/5"
                            aria-label="Next page"
                        >
                            <i data-lucide="chevron-right" class="w-5 h-5"></i>
                        </a>
                    <?php else: ?>
                        <span class="w-9 h-9 rounded-full flex items-center justify-center text-black/20">
                            <i data-lucide="chevron-right" class="w-5 h-5"></i>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Column header (desktop only) -->
            <?php if (!empty($departments)): ?>
                <div class="hidden lg:grid grid-cols-[minmax(0,1.6fr)_minmax(0,2fr)_1fr_7rem_6rem] gap-4 px-5 py-2 text-xs text-payvora-muted border-b border-black/5">
                    <span>Department</span>
                    <span>Description</span>
                    <span>Date created</span>
                    <span>Status</span>
                    <span class="text-right">Actions</span>
                </div>
            <?php endif; ?>

            <!-- Rows -->
            <ul class="divide-y divide-black/5">

                <?php if (empty($departments)): ?>

                    <li class="px-5 py-16 text-center">
                        <span class="inline-flex w-12 h-12 rounded-full bg-payvora-light text-payvora-primary items-center justify-center mb-3">
                            <i data-lucide="building-2" class="w-5 h-5"></i>
                        </span>
                        <p class="text-sm font-medium text-payvora-navy">No departments found</p>
                        <p class="text-xs text-payvora-muted mt-1">Create your first department to get started.</p>
                        <a
                            href="<?= app_url('departments/create.php') ?>"
                            class="inline-flex items-center gap-1.5 mt-4 px-4 py-2 rounded-full text-sm font-medium text-payvora-primary hover:bg-payvora-light transition-colors"
                        >
                            <i data-lucide="plus" class="w-4 h-4"></i>
                            Add your first department
                        </a>
                    </li>

                <?php else: ?>

                    <?php foreach ($departments as $department): ?>

                        <?php $editUrl = app_url('departments/edit.php?id=' . (int) $department['id']); ?>

                        <li class="lg:grid lg:grid-cols-[minmax(0,1.6fr)_minmax(0,2fr)_1fr_7rem_6rem] lg:items-center gap-4 px-5 py-3 hover:bg-[#f6f7fb] transition-colors">

                            <!-- Department -->
                            <a href="<?= $editUrl ?>" class="flex items-center gap-3 min-w-0">
                                <span class="w-10 h-10 shrink-0 rounded-full text-white text-sm font-medium flex items-center justify-center <?= department_avatar_class((int) $department['id']) ?>">
                                    <?= e(mb_strtoupper(mb_substr($department['name'], 0, 1))) ?>
                                </span>
                                <span class="text-sm font-medium text-payvora-navy truncate">
                                    <?= e($department['name']) ?>
                                </span>
                            </a>

                            <!-- Description -->
                            <p class="mt-1 lg:mt-0 text-sm text-payvora-muted truncate">
                                <?= e($department['description'] ?: 'No description') ?>
                            </p>

                            <!-- Date created -->
                            <p class="mt-1 lg:mt-0 text-sm text-payvora-muted">
                                <?= date('d M Y', strtotime($department['created_at'])) ?>
                            </p>

                            <!-- Status -->
                            <div class="mt-2 lg:mt-0">
                                <?php if ($department['status'] === 'active'): ?>
                                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-medium bg-green-100 text-green-700">
                                        Active
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-medium bg-gray-100 text-gray-700">
                                        Inactive
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Actions -->
                            <div class="mt-3 lg:mt-0 flex items-center lg:justify-end">
                                <a
                                    href="<?= $editUrl ?>"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-medium text-payvora-primary hover:bg-payvora-light transition-colors"
                                >
                                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                    Edit
                                </a>
                            </div>

                        </li>

                    <?php endforeach; ?>

                <?php endif; ?>

            </ul>

            <!-- Footer pager -->
            <?php if ($totalPages > 1): ?>
                <div class="flex items-center justify-between px-5 py-3 border-t border-black/5 text-xs text-payvora-muted">
                    <span>Page <?= $page ?> of <?= $totalPages ?></span>

                    <div class="flex items-center gap-1">
                        <?php if ($page > 1): ?>
                            <a
                                href="<?= e(departments_query(['page' => $page - 1])) ?>"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-sm text-payvora-navy hover:bg-black/5"
                            >
                                <i data-lucide="chevron-left" class="w-4 h-4"></i> Newer
                            </a>
                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>
                            <a
                                href="<?= e(departments_query(['page' => $page + 1])) ?>"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-sm text-payvora-navy hover:bg-black/5"
                            >
                                Older <i data-lucide="chevron-right" class="w-4 h-4"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

        </section>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>