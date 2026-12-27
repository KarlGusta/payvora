
<?php

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_login();

// Users must have permission to view payroll periods.
require_permission('payroll.view');

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Pay Periods';

// Only Company Admins and Payroll Managers with payroll.settings
// permission can create pay periods.
$canManagePayroll = has_role([
    'company_admin',
    'payroll_manager'
]) && has_permission('payroll.settings');

$errors = [];
$success = '';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// Get company information.
$stmt = $pdo->prepare("
    SELECT id, country_id, currency_code
    FROM companies
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$companyId]);
$company = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$company) {
    exit('Company information could not be loaded.');
}

$currencyCode = $company['currency_code'];
$countryId = (int) $company['country_id'];

// Handle new pay period.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Enforce creation permissions on the backend.
    if (!$canManagePayroll) {
        show_access_denied();
    }

    verify_csrf();

    $periodName = trim($_POST['period_name'] ?? '');
    $startDate = $_POST['start_date'] ?? '';
    $endDate = $_POST['end_date'] ?? '';
    $paymentDate = $_POST['payment_date'] ?? '';

    if ($periodName === '') {
        $errors[] = 'Enter a pay period name.';
    }

    if (
        !$startDate ||
        !$endDate ||
        !strtotime($startDate) ||
        !strtotime($endDate)
    ) {
        $errors[] = 'Enter valid start and end dates.';
    }

    if (
        $startDate &&
        $endDate &&
        strtotime($endDate) < strtotime($startDate)
    ) {
        $errors[] = 'The end date cannot be before the start date.';
    }

    if ($paymentDate !== '' && !strtotime($paymentDate)) {
        $errors[] = 'Enter a valid payment date.';
    }

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            // Prevent overlapping periods.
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

            $overlap = $overlapStmt->fetch(PDO::FETCH_ASSOC);

            if ($overlap) {
                throw new Exception(
                    'These dates overlap with the existing pay period: '
                    . $overlap['period_name']
                );
            }

            // Create the pay period.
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
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, 'open', ?)
            ");

            $insertStmt->execute([
                $companyId,
                $countryId,
                $currencyCode,
                $periodName,
                $startDate,
                $endDate,
                $paymentDate !== '' ? $paymentDate : null,
                (int) $user['id']
            ]);

            $pdo->commit();

            set_flash('success', 'Pay period created successfully.');

            redirect('/payvora/payroll/periods/index.php');

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Pay period creation error: ' . $e->getMessage());

            $errors[] = APP_DEBUG
                ? $e->getMessage()
                : 'Unable to create the pay period.';
        }
    }
}

// Load pay periods belonging to this company only.
$stmt = $pdo->prepare("
    SELECT
        pp.*,
        c.name AS country_name,
        u.name AS creator_name
    FROM payroll_periods pp
    LEFT JOIN countries c
        ON c.id = pp.country_id
    LEFT JOIN users u
        ON u.id = pp.created_by
    WHERE pp.company_id = ?
    ORDER BY pp.start_date DESC
");

$stmt->execute([$companyId]);
$periods = $stmt->fetchAll(PDO::FETCH_ASSOC);

function period_status_class(string $status): string
{
    return match ($status) {
        'draft' => 'bg-gray-100 text-gray-700',
        'open' => 'bg-green-100 text-green-700',
        'processing' => 'bg-blue-100 text-blue-700',
        'processed' => 'bg-indigo-100 text-indigo-700',
        'closed' => 'bg-gray-200 text-gray-700',
        default => 'bg-gray-100 text-gray-700'
    };
}

function period_status_label(string $status): string
{
    return ucfirst(str_replace('_', ' ', $status));
}

require_once __DIR__ . '/../../includes/header.php';

?>

<?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

    <main class="px-3 pb-6 lg:pr-5">

        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-5 px-1">

            <div>
                <h1 class="text-[22px] text-payvora-navy">
                    Pay Periods
                </h1>

                <p class="text-sm text-payvora-muted">
                    Create and manage your company's payroll periods.
                </p>
            </div>

            <a
                href="<?= app_url('payroll/index.php') ?>"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white text-payvora-navy text-sm hover:bg-gray-50"
            >
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                Back to Payroll
            </a>

        </div>

        <?php if ($message = get_flash('success')): ?>
            <div class="mb-4 p-4 rounded-xl bg-green-50 text-green-700 text-sm">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="mb-4 p-4 rounded-xl bg-red-50 text-red-700 text-sm">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($canManagePayroll): ?>

            <section class="bg-white rounded-2xl p-5 mb-5">

                <div class="mb-5">
                    <h2 class="text-base font-medium text-payvora-navy">
                        Create Pay Period
                    </h2>

                    <p class="text-xs text-payvora-muted mt-1">
                        Set the dates for a new payroll period.
                    </p>
                </div>

                <form method="POST" class="space-y-4">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >

                    <div class="grid md:grid-cols-2 gap-4">

                        <div>
                            <label class="block text-sm text-payvora-navy mb-2">
                                Period Name
                            </label>

                            <input
                                type="text"
                                name="period_name"
                                required
                                maxlength="100"
                                placeholder="January 2027"
                                value="<?= e($_POST['period_name'] ?? '') ?>"
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary/20"
                            >
                        </div>

                        <div>
                            <label class="block text-sm text-payvora-navy mb-2">
                                Currency
                            </label>

                            <input
                                type="text"
                                value="<?= e($currencyCode) ?>"
                                readonly
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-sm"
                            >
                        </div>

                        <div>
                            <label class="block text-sm text-payvora-navy mb-2">
                                Start Date
                            </label>

                            <input
                                type="date"
                                name="start_date"
                                required
                                value="<?= e($_POST['start_date'] ?? '') ?>"
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm"
                            >
                        </div>

                        <div>
                            <label class="block text-sm text-payvora-navy mb-2">
                                End Date
                            </label>

                            <input
                                type="date"
                                name="end_date"
                                required
                                value="<?= e($_POST['end_date'] ?? '') ?>"
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm"
                            >
                        </div>

                        <div>
                            <label class="block text-sm text-payvora-navy mb-2">
                                Payment Date
                            </label>

                            <input
                                type="date"
                                name="payment_date"
                                value="<?= e($_POST['payment_date'] ?? '') ?>"
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 text-sm"
                            >
                        </div>

                        <div>
                            <label class="block text-sm text-payvora-navy mb-2">
                                Country
                            </label>

                            <input
                                type="text"
                                value="<?= e($countryId) ?>"
                                readonly
                                class="w-full px-4 py-3 rounded-xl border border-gray-200 bg-gray-50 text-sm"
                            >
                        </div>

                    </div>

                    <div class="flex justify-end pt-2">

                        <button
                            type="submit"
                            class="inline-flex items-center gap-2 px-5 py-3 rounded-xl bg-payvora-primary text-white text-sm font-medium hover:opacity-90"
                        >
                            <i data-lucide="plus" class="w-4 h-4"></i>
                            Create Pay Period
                        </button>

                    </div>

                </form>

            </section>

        <?php endif; ?>

        <section class="bg-white rounded-2xl overflow-hidden">

            <div class="px-5 py-4 border-b border-black/5">

                <h2 class="text-base font-medium text-payvora-navy">
                    All Pay Periods
                </h2>

                <p class="text-xs text-payvora-muted mt-1">
                    <?= count($periods) ?> pay period(s) recorded.
                </p>

            </div>

            <?php if (empty($periods)): ?>

                <div class="px-5 py-16 text-center">

                    <i data-lucide="calendar-days" class="w-10 h-10 mx-auto text-gray-300"></i>

                    <p class="text-sm font-medium text-payvora-navy mt-3">
                        No pay periods found
                    </p>

                    <p class="text-xs text-payvora-muted mt-1">
                        Create your first pay period to get started.
                    </p>

                </div>

            <?php else: ?>

                <div class="overflow-x-auto">

                    <table class="w-full text-left">

                        <thead class="bg-gray-50 text-xs text-payvora-muted">
                            <tr>
                                <th class="px-5 py-3 font-medium">Period</th>
                                <th class="px-5 py-3 font-medium">Dates</th>
                                <th class="px-5 py-3 font-medium">Payment Date</th>
                                <th class="px-5 py-3 font-medium">Country</th>
                                <th class="px-5 py-3 font-medium">Currency</th>
                                <th class="px-5 py-3 font-medium">Status</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-black/5">

                            <?php foreach ($periods as $period): ?>

                                <tr class="hover:bg-gray-50">

                                    <td class="px-5 py-4">
                                        <p class="text-sm font-medium text-payvora-navy">
                                            <?= e($period['period_name']) ?>
                                        </p>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-payvora-muted whitespace-nowrap">
                                        <?= date('d M Y', strtotime($period['start_date'])) ?>
                                        -
                                        <?= date('d M Y', strtotime($period['end_date'])) ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-payvora-muted whitespace-nowrap">
                                        <?= $period['payment_date']
                                            ? date('d M Y', strtotime($period['payment_date']))
                                            : 'Not set' ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-payvora-muted">
                                        <?= e($period['country_name'] ?? 'Not specified') ?>
                                    </td>

                                    <td class="px-5 py-4 text-sm text-payvora-navy">
                                        <?= e($period['currency_code']) ?>
                                    </td>

                                    <td class="px-5 py-4">
                                        <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-medium <?= period_status_class($period['status']) ?>">
                                            <?= e(period_status_label($period['status'])) ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    </main>

    <?php require_once __DIR__ . '/../../includes/footer.php'; ?>

</div>
