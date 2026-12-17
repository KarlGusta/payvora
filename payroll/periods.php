
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$canManagePayroll = has_role([
    'company_admin',
    'payroll_manager'
]);

$pageTitle = 'Pay periods';

$errors = [];
$success = get_flash('success');

// Company details.
$companyStmt = $pdo->prepare("
    SELECT id, country_id, currency_code
    FROM companies
    WHERE id = ?
    LIMIT 1
");
$companyStmt->execute([$companyId]);
$company = $companyStmt->fetch();

if (!$company) {
    exit('Company information could not be loaded.');
}

// Active countries.
$countriesStmt = $pdo->query("
    SELECT id, name, iso_code, currency_code, currency_name
    FROM countries
    WHERE is_active = 1
    ORDER BY name ASC
");
$countries = $countriesStmt->fetchAll();

// Default form values.
$periodName = '';
$countryId = (int) $company['country_id'];
$startDate = '';
$endDate = '';
$paymentDate = '';

// Create pay period.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_period') {

    if (!$canManagePayroll) {
        http_response_code(403);
        exit('You do not have permission to create payroll periods.');
    }

    verify_csrf();

    $periodName = trim($_POST['period_name'] ?? '');
    $countryId = (int) ($_POST['country_id'] ?? 0);
    $startDate = trim($_POST['start_date'] ?? '');
    $endDate = trim($_POST['end_date'] ?? '');
    $paymentDate = trim($_POST['payment_date'] ?? '');

    if ($periodName === '' || mb_strlen($periodName) > 100) {
        $errors[] = 'Enter a valid period name (maximum 100 characters).';
    }

    // Validate selected country.
    $selectedCountryStmt = $pdo->prepare("
        SELECT id, name, currency_code
        FROM countries
        WHERE id = ?
          AND is_active = 1
        LIMIT 1
    ");
    $selectedCountryStmt->execute([$countryId]);
    $selectedCountry = $selectedCountryStmt->fetch();

    if (!$selectedCountry) {
        $errors[] = 'Select a valid active country.';
    }

    // Validate dates.
    $validDate = function ($date) {
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date;
    };

    if (!$validDate($startDate)) {
        $errors[] = 'Enter a valid start date.';
    }

    if (!$validDate($endDate)) {
        $errors[] = 'Enter a valid end date.';
    }

    if ($startDate !== '' && $endDate !== '' && $validDate($startDate) && $validDate($endDate)) {
        if ($endDate < $startDate) {
            $errors[] = 'The end date cannot be before the start date.';
        }
    }

    if ($paymentDate !== '' && !$validDate($paymentDate)) {
        $errors[] = 'Enter a valid payment date.';
    }

    if (
        $paymentDate !== '' &&
        $validDate($paymentDate) &&
        $validDate($endDate) &&
        $paymentDate < $endDate
    ) {
        $errors[] = 'The payment date cannot be before the period end date.';
    }

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            // Lock company record to prevent simultaneous period creation.
            $lockStmt = $pdo->prepare("
                SELECT id
                FROM companies
                WHERE id = ?
                FOR UPDATE
            ");
            $lockStmt->execute([$companyId]);

            // Prevent overlapping periods for the same country.
            $overlapStmt = $pdo->prepare("
                SELECT id, period_name
                FROM payroll_periods
                WHERE company_id = ?
                  AND country_id = ?
                  AND start_date <= ?
                  AND end_date >= ?
                LIMIT 1
                FOR UPDATE
            ");

            $overlapStmt->execute([
                $companyId,
                $countryId,
                $endDate,
                $startDate
            ]);

            $overlap = $overlapStmt->fetch();

            if ($overlap) {

                $pdo->rollBack();

                $errors[] = 'This period overlaps with an existing period: ' .
                    $overlap['period_name'] . '.';

            } else {

                $insertStmt = $pdo->prepare("
                    INSERT INTO payroll_periods (
                        company_id,
                        country_id,
                        currency_code,
                        period_name,
                        start_date,
                        end_date,
                        payment_date,
                        status,
                        created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'open', ?)
                ");

                $insertStmt->execute([
                    $companyId,
                    $countryId,
                    $selectedCountry['currency_code'],
                    $periodName,
                    $startDate,
                    $endDate,
                    $paymentDate !== '' ? $paymentDate : null,
                    (int) $user['id']
                ]);

                $pdo->commit();

                set_flash('success', 'Payroll period created successfully.');

                redirect(app_url('payroll/periods.php'));
            }

        } catch (PDOException $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($exception->getCode() === '23000') {
                $errors[] = 'A payroll period with these dates already exists.';
            } else {
                error_log('Payroll period creation error: ' . $exception->getMessage());
                $errors[] = 'Unable to create the payroll period. Please try again.';
            }
        }
    }
}

// Search and filters.
$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';

$allowedStatuses = [
    'draft',
    'open',
    'processing',
    'processed',
    'closed'
];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

// Pagination.
$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));

// Conditions.
$conditions = ['pp.company_id = ?'];
$params = [$companyId];

if ($search !== '') {
    $conditions[] = '(pp.period_name LIKE ? OR c.name LIKE ? OR pp.currency_code LIKE ?)';

    $term = '%' . $search . '%';

    array_push($params, $term, $term, $term);
}

if ($status !== '') {
    $conditions[] = 'pp.status = ?';
    $params[] = $status;
}

$whereSql = implode(' AND ', $conditions);

// Statistics.
$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_periods,
        SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) AS processing,
        SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_periods
    FROM payroll_periods
    WHERE company_id = ?
");
$statsStmt->execute([$companyId]);
$statsRow = $statsStmt->fetch() ?: [];

$stats = [
    ['calendar-days', 'Total periods', (int) ($statsRow['total'] ?? 0), 'All pay periods'],
    ['calendar-check', 'Open periods', (int) ($statsRow['open_periods'] ?? 0), 'Ready for payroll'],
    ['clock', 'Processing', (int) ($statsRow['processing'] ?? 0), 'Currently being processed'],
    ['lock', 'Closed periods', (int) ($statsRow['closed_periods'] ?? 0), 'Finalised periods']
];

// Total matching periods.
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM payroll_periods pp
    LEFT JOIN countries c ON c.id = pp.country_id
    WHERE $whereSql
");
$countStmt->execute($params);

$totalPeriods = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalPeriods / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

// Fetch periods.
$periodsStmt = $pdo->prepare("
    SELECT
        pp.id,
        pp.period_name,
        pp.start_date,
        pp.end_date,
        pp.payment_date,
        pp.currency_code,
        pp.status,
        pp.created_at,
        c.name AS country_name
    FROM payroll_periods pp
    LEFT JOIN countries c ON c.id = pp.country_id
    WHERE $whereSql
    ORDER BY pp.start_date DESC, pp.id DESC
    LIMIT $perPage OFFSET $offset
");
$periodsStmt->execute($params);
$periods = $periodsStmt->fetchAll();

function period_status_label(string $status): string
{
    return match ($status) {
        'draft' => 'Draft',
        'open' => 'Open',
        'processing' => 'Processing',
        'processed' => 'Processed',
        'closed' => 'Closed',
        default => ucfirst($status)
    };
}

function period_status_class(string $status): string
{
    return match ($status) {
        'draft' => 'bg-gray-100 text-gray-700',
        'open' => 'bg-green-100 text-green-700',
        'processing' => 'bg-blue-100 text-blue-700',
        'processed' => 'bg-indigo-100 text-indigo-700',
        'closed' => 'bg-gray-100 text-gray-700',
        default => 'bg-gray-100 text-gray-700'
    };
}

function periods_query(array $overrides = []): string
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
    'open' => 'Open',
    'draft' => 'Draft',
    'processing' => 'Processing',
    'processed' => 'Processed',
    'closed' => 'Closed'
];

$rangeStart = $totalPeriods > 0 ? $offset + 1 : 0;
$rangeEnd = min($offset + $perPage, $totalPeriods);

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="px-3 pb-4 lg:pr-5">

        <!-- Heading -->
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4 px-1">

            <div>
                <h1 class="text-[22px] text-payvora-navy">Pay periods</h1>
                <p class="text-sm text-payvora-muted">
                    Create and manage country-specific payroll periods.
                </p>
            </div>

            <a
                href="<?= app_url('payroll/index.php') ?>"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full text-sm font-medium text-payvora-navy hover:bg-black/5"
            >
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                Payroll overview
            </a>

        </div>

        <!-- Flash message -->
        <?php if ($success): ?>
            <div class="mb-4 rounded-xl bg-green-50 text-green-700 px-4 py-3 text-sm">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <!-- Errors -->
        <?php if (!empty($errors)): ?>
            <div class="mb-4 rounded-xl bg-red-50 text-red-700 px-4 py-3 text-sm">
                <ul class="list-disc pl-5 space-y-1">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-3">

            <?php foreach ($stats as [$icon, $label, $value, $note]): ?>

                <div class="bg-white rounded-2xl p-5 hover:shadow-md transition-shadow">

                    <div class="flex items-center justify-between">
                        <p class="text-sm text-payvora-muted"><?= e($label) ?></p>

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

        <!-- Create period -->
        <?php if ($canManagePayroll): ?>

            <section class="bg-white rounded-2xl p-5 mt-3">

                <div class="flex items-center gap-3 mb-5">

                    <span class="w-10 h-10 rounded-xl bg-payvora-light text-payvora-primary flex items-center justify-center">
                        <i data-lucide="calendar-plus" class="w-5 h-5"></i>
                    </span>

                    <div>
                        <h2 class="text-base font-medium text-payvora-navy">
                            Create pay period
                        </h2>
                        <p class="text-xs text-payvora-muted">
                            Define the dates and payment schedule.
                        </p>
                    </div>

                </div>

                <form method="POST" class="space-y-4">

                    <?= csrf_field() ?>

                    <input type="hidden" name="action" value="create_period">

                    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">

                        <div>
                            <label class="block text-sm font-medium text-payvora-navy mb-1.5">
                                Period name
                            </label>

                            <input
                                type="text"
                                name="period_name"
                                value="<?= e($periodName) ?>"
                                placeholder="e.g. January 2027"
                                maxlength="100"
                                required
                                class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm focus:border-payvora-primary focus:ring-2 focus:ring-payvora-primary/10"
                            >
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-payvora-navy mb-1.5">
                                Country
                            </label>

                            <select
                                name="country_id"
                                required
                                class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm focus:border-payvora-primary focus:ring-2 focus:ring-payvora-primary/10"
                            >

                                <?php foreach ($countries as $country): ?>

                                    <option
                                        value="<?= (int) $country['id'] ?>"
                                        <?= $countryId === (int) $country['id'] ? 'selected' : '' ?>
                                    >
                                        <?= e($country['name']) ?>
                                        (<?= e($country['currency_code']) ?>)
                                    </option>

                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-payvora-navy mb-1.5">
                                Start date
                            </label>

                            <input
                                type="date"
                                name="start_date"
                                value="<?= e($startDate) ?>"
                                required
                                class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm focus:border-payvora-primary focus:ring-2 focus:ring-payvora-primary/10"
                            >
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-payvora-navy mb-1.5">
                                End date
                            </label>

                            <input
                                type="date"
                                name="end_date"
                                value="<?= e($endDate) ?>"
                                required
                                class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm focus:border-payvora-primary focus:ring-2 focus:ring-payvora-primary/10"
                            >
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-payvora-navy mb-1.5">
                                Payment date
                            </label>

                            <input
                                type="date"
                                name="payment_date"
                                value="<?= e($paymentDate) ?>"
                                class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm focus:border-payvora-primary focus:ring-2 focus:ring-payvora-primary/10"
                            >

                            <p class="text-xs text-payvora-muted mt-1">
                                Optional. Must not be before the period ends.
                            </p>
                        </div>

                    </div>

                    <div class="flex justify-end pt-2">

                        <button
                            type="submit"
                            class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-payvora-primary text-white text-sm font-medium hover:opacity-90 transition-opacity"
                        >
                            <i data-lucide="plus" class="w-4 h-4"></i>
                            Create pay period
                        </button>

                    </div>

                </form>

            </section>

        <?php endif; ?>

        <!-- Period directory -->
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
                            placeholder="Search period, country or currency"
                            class="w-full bg-transparent border-0 p-0 text-sm text-payvora-navy placeholder:text-payvora-muted focus:outline-none focus:ring-0"
                        >

                    </label>

                    <?php if ($search !== '' || $status !== ''): ?>

                        <a
                            href="<?= app_url('payroll/periods.php') ?>"
                            class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-full text-sm font-medium text-payvora-primary hover:bg-payvora-light"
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
                        href="<?= e(periods_query(['status' => $value, 'page' => null])) ?>"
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
                    <?= number_format($totalPeriods) ?>
                    <?= $totalPeriods === 1 ? 'period' : 'periods' ?>
                </span>

                <div class="flex items-center gap-1">

                    <span class="mr-2">
                        <?= number_format($rangeStart) ?>&ndash;<?= number_format($rangeEnd) ?>
                        of <?= number_format($totalPeriods) ?>
                    </span>

                    <?php if ($page > 1): ?>

                        <a
                            href="<?= e(periods_query(['page' => $page - 1])) ?>"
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
                            href="<?= e(periods_query(['page' => $page + 1])) ?>"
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
            <?php if (!empty($periods)): ?>

                <div class="hidden lg:grid grid-cols-[minmax(0,1.5fr)_1fr_1fr_1fr_1fr_7rem] gap-4 px-5 py-2 text-xs text-payvora-muted border-b border-black/5">

                    <span>Period</span>
                    <span>Country</span>
                    <span>Start date</span>
                    <span>End date</span>
                    <span>Status</span>
                    <span>Payment date</span>

                </div>

            <?php endif; ?>

            <!-- Period rows -->
            <ul class="divide-y divide-black/5">

                <?php if (empty($periods)): ?>

                    <li class="px-5 py-16 text-center">

                        <span class="inline-flex w-12 h-12 rounded-full bg-payvora-light text-payvora-primary items-center justify-center mb-3">
                            <i data-lucide="calendar-days" class="w-5 h-5"></i>
                        </span>

                        <p class="text-sm font-medium text-payvora-navy">
                            No pay periods found
                        </p>

                        <p class="text-xs text-payvora-muted mt-1">
                            Create a pay period or adjust your search.
                        </p>

                    </li>

                <?php else: ?>

                    <?php foreach ($periods as $period): ?>

                        <li class="lg:grid lg:grid-cols-[minmax(0,1.5fr)_1fr_1fr_1fr_1fr_7rem] lg:items-center gap-4 px-5 py-4 hover:bg-[#f6f7fb] transition-colors">

                            <div class="min-w-0">

                                <p class="text-sm font-medium text-payvora-navy truncate">
                                    <?= e($period['period_name']) ?>
                                </p>

                                <p class="text-xs text-payvora-muted mt-1">
                                    <?= e($period['currency_code']) ?>
                                </p>

                            </div>

                            <p class="text-sm text-payvora-muted mt-2 lg:mt-0">
                                <?= e($period['country_name'] ?? 'Not specified') ?>
                            </p>

                            <p class="text-sm text-payvora-muted mt-1 lg:mt-0">
                                <span class="lg:hidden text-xs">Starts: </span>
                                <?= date('d M Y', strtotime($period['start_date'])) ?>
                            </p>

                            <p class="text-sm text-payvora-muted mt-1 lg:mt-0">
                                <span class="lg:hidden text-xs">Ends: </span>
                                <?= date('d M Y', strtotime($period['end_date'])) ?>
                            </p>

                            <div class="mt-2 lg:mt-0">

                                <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-medium <?= period_status_class($period['status']) ?>">
                                    <?= e(period_status_label($period['status'])) ?>
                                </span>

                            </div>

                            <p class="text-sm text-payvora-muted mt-2 lg:mt-0">
                                <?= $period['payment_date']
                                    ? date('d M Y', strtotime($period['payment_date']))
                                    : 'Not set' ?>
                            </p>

                        </li>

                    <?php endforeach; ?>

                <?php endif; ?>

            </ul>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>

                <div class="flex items-center justify-between px-5 py-3 border-t border-black/5 text-xs text-payvora-muted">

                    <span>Page <?= $page ?> of <?= $totalPages ?></span>

                    <div class="flex items-center gap-1">

                        <?php if ($page > 1): ?>

                            <a
                                href="<?= e(periods_query(['page' => $page - 1])) ?>"
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-sm text-payvora-navy hover:bg-black/5"
                            >
                                <i data-lucide="chevron-left" class="w-4 h-4"></i>
                                Newer
                            </a>

                        <?php endif; ?>

                        <?php if ($page < $totalPages): ?>

                            <a
                                href="<?= e(periods_query(['page' => $page + 1])) ?>"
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
