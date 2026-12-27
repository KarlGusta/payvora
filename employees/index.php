
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';

require_login();

// Restrict employee directory access to authorized management roles.
require_role([
    'platform_admin',
    'company_admin',
    'hr_manager'
]);

$user = current_user();
$companyId = (int) $user['company_id'];

$canManageEmployees = has_role([
    'platform_admin',
    'company_admin',
    'hr_manager'
]);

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
$statsRow = $statsStmt->fetch();

// Stat cards: [icon, label, value, note]
$stats = [
    ['users',          'Total employees',    (int) ($statsRow['total'] ?? 0),    'Excluding archived'],
    ['user-check',     'Active',             (int) ($statsRow['active'] ?? 0),   'Currently working'],
    ['calendar-clock', 'On leave',           (int) ($statsRow['on_leave'] ?? 0), 'Away right now'],
    ['user-x',         'Inactive',           (int) ($statsRow['inactive'] ?? 0), 'Terminated or resigned'],
];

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

// Gmail-style colored avatar, stable per employee.
function employee_avatar_class(int $id): string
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
function employees_query(array $overrides = []): string
{
    global $search, $status;

    return '?' . http_build_query(array_filter(
        array_merge(['search' => $search, 'status' => $status], $overrides),
        fn($v) => $v !== '' && $v !== null
    ));
}

$statusTabs = [
    ''           => 'All',
    'active'     => 'Active',
    'on_leave'   => 'On leave',
    'terminated' => 'Terminated',
    'resigned'   => 'Resigned',
];

$rangeStart = $totalEmployees > 0 ? $offset + 1 : 0;
$rangeEnd   = min($offset + $perPage, $totalEmployees);

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="px-3 pb-4 lg:pr-5">

        <!-- Page heading + compose-style actions -->
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4 px-1">

            <div>
                <h1 class="text-[22px] text-payvora-navy">Employee directory</h1>
                <p class="text-sm text-payvora-muted">Manage and view your company's employees.</p>
            </div>

            <?php if ($canManageEmployees): ?>
                <div class="flex flex-wrap items-center gap-2">

                    <a
                        href="<?= app_url('employees/archived.php') ?>"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full text-sm font-medium text-payvora-navy hover:bg-black/5 transition-colors"
                    >
                        <i data-lucide="archive" class="w-4 h-4"></i>
                        Archived
                    </a>

                    <a
                        href="<?= app_url('employees/create.php') ?>"
                        class="inline-flex items-center gap-2 px-5 py-3 rounded-2xl bg-payvora-light text-payvora-primary text-sm font-medium hover:shadow-md transition-shadow"
                    >
                        <i data-lucide="plus" class="w-4 h-4"></i>
                        Add employee
                    </a>

                </div>
            <?php endif; ?>

        </div>

        <!-- Stat cards -->
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-3">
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

            <!-- Search bar -->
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
                            placeholder="Search by name, employee number or email"
                            class="w-full bg-transparent border-0 p-0 text-sm text-payvora-navy placeholder:text-payvora-muted focus:outline-none focus:ring-0"
                        >
                    </label>

                    <?php if ($search !== '' || $status !== ''): ?>
                        <a
                            href="<?= app_url('employees/index.php') ?>"
                            class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-full text-sm font-medium text-payvora-primary hover:bg-payvora-light transition-colors"
                        >
                            <i data-lucide="x" class="w-4 h-4"></i>
                            Clear
                        </a>
                    <?php endif; ?>

                </form>
            </div>

            <!-- Status tabs -->
            <nav class="flex items-center gap-1 px-4 border-b border-black/5 overflow-x-auto">
                <?php foreach ($statusTabs as $value => $label): ?>
                    <?php $isActive = $status === $value; ?>
                    <a
                        href="<?= e(employees_query(['status' => $value, 'page' => null])) ?>"
                        class="whitespace-nowrap px-4 py-3 text-sm border-b-[3px] transition-colors <?= $isActive
                            ? 'border-payvora-primary text-payvora-primary font-medium'
                            : 'border-transparent text-payvora-muted hover:bg-[#f6f7fb] hover:text-payvora-navy' ?>"
                    >
                        <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- Toolbar -->
            <div class="flex items-center justify-between px-5 py-2 text-xs text-payvora-muted border-b border-black/5">
                <span>
                    <?= number_format($totalEmployees) ?>
                    <?= $totalEmployees === 1 ? 'employee' : 'employees' ?>
                </span>

                <div class="flex items-center gap-1">
                    <span class="mr-2">
                        <?= number_format($rangeStart) ?>&ndash;<?= number_format($rangeEnd) ?>
                        of <?= number_format($totalEmployees) ?>
                    </span>

                    <?php if ($page > 1): ?>
                        <a
                            href="<?= e(employees_query(['page' => $page - 1])) ?>"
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
                            href="<?= e(employees_query(['page' => $page + 1])) ?>"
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

            <!-- Column header -->
            <?php if (!empty($employees)): ?>
                <div class="hidden lg:grid grid-cols-[minmax(0,2.2fr)_1fr_minmax(0,1.5fr)_1fr_7rem_9rem] gap-4 px-5 py-2 text-xs text-payvora-muted border-b border-black/5">
                    <span>Employee</span>
                    <span>Employee ID</span>
                    <span>Department / Position</span>
                    <span>Hire date</span>
                    <span>Status</span>
                    <span class="text-right">Actions</span>
                </div>
            <?php endif; ?>

            <!-- Rows -->
            <ul class="divide-y divide-black/5">

                <?php if (empty($employees)): ?>

                    <li class="px-5 py-16 text-center">
                        <span class="inline-flex w-12 h-12 rounded-full bg-payvora-light text-payvora-primary items-center justify-center mb-3">
                            <i data-lucide="users" class="w-5 h-5"></i>
                        </span>
                        <p class="text-sm font-medium text-payvora-navy">No employees found</p>
                        <p class="text-xs text-payvora-muted mt-1">Try changing your search or filters.</p>
                    </li>

                <?php else: ?>

                    <?php foreach ($employees as $employee): ?>

                        <?php
                        $fullName = trim(preg_replace('/\s+/', ' ',
                            $employee['first_name'] . ' ' .
                            ($employee['middle_name'] ?? '') . ' ' .
                            $employee['last_name']
                        ));

                        $initial = mb_strtoupper(
                            mb_substr($employee['first_name'], 0, 1)
                        );

                        $viewUrl = app_url(
                            'employees/view.php?id=' . (int) $employee['id']
                        );
                        ?>

                        <li class="group relative lg:grid lg:grid-cols-[minmax(0,2.2fr)_1fr_minmax(0,1.5fr)_1fr_7rem_9rem] lg:items-center gap-4 px-5 py-3 hover:bg-[#f6f7fb] hover:shadow-[inset_0_-1px_0_0_rgba(0,0,0,0.04)] transition-colors">

                            <!-- Employee -->
                            <a href="<?= e($viewUrl) ?>" class="flex items-center gap-3 min-w-0">
                                <span class="w-10 h-10 shrink-0 rounded-full text-white text-sm font-medium flex items-center justify-center <?= employee_avatar_class((int) $employee['id']) ?>">
                                    <?= e($initial) ?>
                                </span>

                                <span class="min-w-0">
                                    <span class="block text-sm font-medium text-payvora-navy truncate">
                                        <?= e($fullName) ?>
                                    </span>

                                    <span class="block text-xs text-payvora-muted truncate">
                                        <?= e($employee['work_email'] ?: 'No work email') ?>
                                    </span>
                                </span>
                            </a>

                            <!-- Employee ID -->
                            <p class="mt-2 lg:mt-0 text-sm text-payvora-muted">
                                <span class="lg:hidden text-xs">ID: </span>
                                <?= e($employee['employee_number']) ?>
                            </p>

                            <!-- Department / position -->
                            <div class="min-w-0 mt-1 lg:mt-0">
                                <p class="text-sm text-payvora-navy truncate">
                                    <?= e($employee['department_name'] ?? 'Not assigned') ?>
                                </p>

                                <p class="text-xs text-payvora-muted truncate">
                                    <?= e($employee['position_title'] ?? 'Not assigned') ?>
                                </p>
                            </div>

                            <!-- Hire date -->
                            <p class="mt-1 lg:mt-0 text-sm text-payvora-muted">
                                <?= $employee['hire_date']
                                    ? date('d M Y', strtotime($employee['hire_date']))
                                    : 'Not provided' ?>
                            </p>

                            <!-- Status -->
                            <div class="mt-2 lg:mt-0">
                                <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-medium <?= employee_status_class($employee['employment_status']) ?>">
                                    <?= e(employee_status_label($employee['employment_status'])) ?>
                                </span>
                            </div>

                            <!-- Actions -->
                            <div class="mt-3 lg:mt-0 flex items-center lg:justify-end gap-1">

                                <a
                                    href="<?= e($viewUrl) ?>"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-medium text-payvora-primary hover:bg-payvora-light transition-colors"
                                >
                                    <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                                    View
                                </a>

                                <?php if ($canManageEmployees): ?>
                                    <a
                                        href="<?= e(app_url('employees/status.php?id=' . (int) $employee['id'])) ?>"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-medium text-payvora-muted hover:bg-black/5 hover:text-payvora-navy transition-colors"
                                        title="Change status"
                                    >
                                        <i data-lucide="repeat" class="w-3.5 h-3.5"></i>
                                        Status
                                    </a>
                                <?php endif; ?>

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
                                href="<?= e(employees_query(['page' => $page - 1])) ?>"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-sm text-payvora-navy hover:bg-black/5"
                            >
                                <i data-lucide="chevron-left" class="w-4 h-4"></i>
                                Newer
                            </a>
                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>
                            <a
                                href="<?= e(employees_query(['page' => $page + 1])) ?>"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-sm text-payvora-navy hover:bg-black/5"
                            >
                                Older
                                <i data-lucide="chevron-right" class="w-4 h-4"></i>
                            </a>
                        <?php endif; ?>

                    </div>
                </div>
            <?php endif; ?>

        </section>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
