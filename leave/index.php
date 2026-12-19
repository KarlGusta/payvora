
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Leave Management';

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';

if (!in_array($status, ['active', 'inactive'], true)) {
    $status = '';
}

$conditions = ['company_id = ?'];
$params = [$companyId];

if ($search !== '') {
    $conditions[] = '(name LIKE ? OR code LIKE ? OR description LIKE ?)';
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if ($status !== '') {
    $conditions[] = 'is_active = ?';
    $params[] = $status === 'active' ? 1 : 0;
}

$where = implode(' AND ', $conditions);

// Leave type statistics.
$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(is_active = 1) AS active,
        SUM(is_active = 0) AS inactive
    FROM leave_types
    WHERE company_id = ?
");

$statsStmt->execute([$companyId]);
$statsRow = $statsStmt->fetch();

$stats = [
    ['calendar-days', 'Total leave types', (int) ($statsRow['total'] ?? 0), 'All registered leave types'],
    ['check-circle', 'Active leave types', (int) ($statsRow['active'] ?? 0), 'Available for applications'],
    ['pause-circle', 'Inactive leave types', (int) ($statsRow['inactive'] ?? 0), 'Currently unavailable'],
];

// Pagination.
$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM leave_types
    WHERE $where
");

$countStmt->execute($params);
$totalLeaveTypes = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalLeaveTypes / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Fetch leave types.
$stmt = $pdo->prepare("
    SELECT
        id,
        name,
        code,
        description,
        days_per_year,
        is_paid,
        carry_forward_allowed,
        max_carry_forward_days,
        is_active,
        created_at
    FROM leave_types
    WHERE $where
    ORDER BY name ASC
    LIMIT $perPage OFFSET $offset
");

$stmt->execute($params);
$leaveTypes = $stmt->fetchAll();

// Stable avatar colours.
function leave_type_avatar_class(int $id): string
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

// Preserve filters in pagination and tabs.
function leave_query(array $overrides = []): string
{
    global $search, $status;

    return '?' . http_build_query(array_filter(
        array_merge([
            'search' => $search,
            'status' => $status
        ], $overrides),
        fn($value) => $value !== '' && $value !== null
    ));
}

$statusTabs = [
    '' => 'All',
    'active' => 'Active',
    'inactive' => 'Inactive',
];

$rangeStart = $totalLeaveTypes > 0 ? $offset + 1 : 0;
$rangeEnd = min($offset + $perPage, $totalLeaveTypes);

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="px-3 pb-4 lg:pr-5">

        <!-- Heading -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4 px-1">

            <div>
                <h1 class="text-[22px] text-payvora-navy">
                    Leave Management
                </h1>

                <p class="text-sm text-payvora-muted">
                    Manage leave types and employee leave entitlements.
                </p>
            </div>

            <a
                href="<?= e(app_url('leave/create-type.php')) ?>"
                class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-2xl bg-payvora-light text-payvora-primary text-sm font-medium hover:shadow-md transition-shadow"
            >
                <i data-lucide="plus" class="w-4 h-4"></i>
                Add leave type
            </a>

        </div>

        <!-- Statistics -->
        <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-3">

            <?php foreach ($stats as [$icon, $label, $value, $note]): ?>

                <div class="bg-white rounded-2xl p-5 hover:shadow-md transition-shadow">

                    <div class="flex items-center justify-between">

                        <p class="text-sm text-payvora-muted">
                            <?= e($label) ?>
                        </p>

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

        <!-- Leave type directory -->
        <section class="bg-white rounded-2xl overflow-hidden mt-3">

            <!-- Search -->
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
                            placeholder="Search leave types"
                            class="w-full bg-transparent border-0 p-0 text-sm text-payvora-navy placeholder:text-payvora-muted focus:outline-none focus:ring-0"
                        >

                    </label>

                    <?php if ($search !== '' || $status !== ''): ?>

                        <a
                            href="<?= e(app_url('leave/index.php')) ?>"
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
                        href="<?= e(leave_query(['status' => $value, 'page' => null])) ?>"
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
                    <?= number_format($totalLeaveTypes) ?>
                    <?= $totalLeaveTypes === 1 ? 'leave type' : 'leave types' ?>
                </span>

                <div class="flex items-center gap-1">

                    <span class="mr-2">
                        <?= number_format($rangeStart) ?>&ndash;<?= number_format($rangeEnd) ?>
                        of <?= number_format($totalLeaveTypes) ?>
                    </span>

                    <?php if ($page > 1): ?>

                        <a
                            href="<?= e(leave_query(['page' => $page - 1])) ?>"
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
                            href="<?= e(leave_query(['page' => $page + 1])) ?>"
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

            <!-- Column headings -->
            <?php if (!empty($leaveTypes)): ?>

                <div class="hidden lg:grid grid-cols-[minmax(0,1.5fr)_1fr_1fr_1fr_7rem_6rem] gap-4 px-5 py-2 text-xs text-payvora-muted border-b border-black/5">
                    <span>Leave type</span>
                    <span>Annual entitlement</span>
                    <span>Payment</span>
                    <span>Carry forward</span>
                    <span>Status</span>
                    <span class="text-right">Actions</span>
                </div>

            <?php endif; ?>

            <!-- Leave type rows -->
            <ul class="divide-y divide-black/5">

                <?php if (empty($leaveTypes)): ?>

                    <li class="px-5 py-16 text-center">

                        <span class="inline-flex w-12 h-12 rounded-full bg-payvora-light text-payvora-primary items-center justify-center mb-3">
                            <i data-lucide="calendar-days" class="w-5 h-5"></i>
                        </span>

                        <p class="text-sm font-medium text-payvora-navy">
                            No leave types found
                        </p>

                        <p class="text-xs text-payvora-muted mt-1">
                            Add your first leave type to get started.
                        </p>

                        <a
                            href="<?= e(app_url('leave/create-type.php')) ?>"
                            class="inline-flex items-center gap-1.5 mt-4 px-4 py-2 rounded-full text-sm font-medium text-payvora-primary hover:bg-payvora-light transition-colors"
                        >
                            <i data-lucide="plus" class="w-4 h-4"></i>
                            Add your first leave type
                        </a>

                    </li>

                <?php else: ?>

                    <?php foreach ($leaveTypes as $leaveType): ?>

                        <?php
                            $editUrl = app_url(
                                'leave/edit-type.php?id=' . (int) $leaveType['id']
                            );
                        ?>

                        <li class="lg:grid lg:grid-cols-[minmax(0,1.5fr)_1fr_1fr_1fr_7rem_6rem] lg:items-center gap-4 px-5 py-3 hover:bg-[#f6f7fb] transition-colors">

                            <!-- Leave type -->
                            <a href="<?= e($editUrl) ?>" class="flex items-center gap-3 min-w-0">

                                <span class="w-10 h-10 shrink-0 rounded-full text-white text-sm font-medium flex items-center justify-center <?= e(leave_type_avatar_class((int) $leaveType['id'])) ?>">
                                    <?= e(mb_strtoupper(mb_substr($leaveType['name'], 0, 1))) ?>
                                </span>

                                <span class="min-w-0">

                                    <span class="block text-sm font-medium text-payvora-navy truncate">
                                        <?= e($leaveType['name']) ?>
                                    </span>

                                    <span class="block text-xs text-payvora-muted">
                                        <?= e($leaveType['code']) ?>
                                    </span>

                                </span>

                            </a>

                            <!-- Entitlement -->
                            <p class="mt-2 lg:mt-0 text-sm text-payvora-navy">
                                <?= number_format((float) $leaveType['days_per_year'], 2) ?> days
                            </p>

                            <!-- Payment -->
                            <div class="mt-2 lg:mt-0">

                                <?php if ((int) $leaveType['is_paid'] === 1): ?>

                                    <span class="text-sm text-green-700">
                                        Paid
                                    </span>

                                <?php else: ?>

                                    <span class="text-sm text-payvora-muted">
                                        Unpaid
                                    </span>

                                <?php endif; ?>

                            </div>

                            <!-- Carry forward -->
                            <p class="mt-2 lg:mt-0 text-sm text-payvora-muted">

                                <?php if ((int) $leaveType['carry_forward_allowed'] === 1): ?>

                                    Up to <?= number_format((float) ($leaveType['max_carry_forward_days'] ?? 0), 2) ?> days

                                <?php else: ?>

                                    Not allowed

                                <?php endif; ?>

                            </p>

                            <!-- Status -->
                            <div class="mt-2 lg:mt-0">

                                <?php if ((int) $leaveType['is_active'] === 1): ?>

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
                                    href="<?= e($editUrl) ?>"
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

            <!-- Footer pagination -->
            <?php if ($totalPages > 1): ?>

                <div class="flex items-center justify-between px-5 py-3 border-t border-black/5 text-xs text-payvora-muted">

                    <span>
                        Page <?= $page ?> of <?= $totalPages ?>
                    </span>

                    <div class="flex items-center gap-1">

                        <?php if ($page > 1): ?>

                            <a
                                href="<?= e(leave_query(['page' => $page - 1])) ?>"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-sm text-payvora-navy hover:bg-black/5"
                            >
                                <i data-lucide="chevron-left" class="w-4 h-4"></i>
                                Newer
                            </a>

                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>

                            <a
                                href="<?= e(leave_query(['page' => $page + 1])) ?>"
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
