
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

$user = current_user();
$companyId = (int) ($user['company_id'] ?? 0);

if ($companyId <= 0) {
    set_flash('error', 'Your account is not linked to a company.');
    redirect(app_url('index.php'));
}

if (!has_role(['company_admin', 'payroll_manager'])) {
    set_flash('error', 'You do not have permission to create payroll runs.');
    redirect(app_url('payroll/index.php'));
}

$errors = [];
$selectedPeriodId = (int) ($_POST['payroll_period_id'] ?? 0);

// Create payroll run.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    if ($selectedPeriodId <= 0) {
        $errors[] = 'Please select a pay period.';
    }

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            // Lock the selected pay period.
            $stmt = $pdo->prepare("
                SELECT
                    pp.*,
                    c.name AS country_name
                FROM payroll_periods pp
                INNER JOIN countries c
                    ON c.id = pp.country_id
                WHERE pp.id = ?
                  AND pp.company_id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([
                $selectedPeriodId,
                $companyId
            ]);

            $period = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$period) {
                throw new Exception(
                    'The selected pay period could not be found for your company.'
                );
            }

            if ($period['status'] !== 'open') {
                throw new Exception(
                    'Only open pay periods can be used to create payroll runs.'
                );
            }

            // Check for an existing payroll run.
            $stmt = $pdo->prepare("
                SELECT id
                FROM payroll_runs
                WHERE payroll_period_id = ?
                  AND company_id = ?
                LIMIT 1
            ");

            $stmt->execute([
                $selectedPeriodId,
                $companyId
            ]);

            if ($stmt->fetch()) {
                throw new Exception(
                    'A payroll run already exists for this pay period.'
                );
            }

            // Generate payroll run number.
            $periodCode = date(
                'Ym',
                strtotime($period['start_date'])
            );

            $runNumber = 'PR-' . $periodCode . '-' . str_pad(
                (string) $selectedPeriodId,
                4,
                '0',
                STR_PAD_LEFT
            );

            // Create draft payroll run.
            $stmt = $pdo->prepare("
                INSERT INTO payroll_runs (
                    company_id,
                    payroll_period_id,
                    run_number,
                    currency_code,
                    total_employees,
                    total_gross_pay,
                    total_taxable_pay,
                    total_employee_deductions,
                    total_employer_contributions,
                    total_net_pay,
                    status,
                    processed_by
                ) VALUES (
                    ?, ?, ?, ?, 0, 0.00, 0.00, 0.00, 0.00, 0.00,
                    'draft', ?
                )
            ");

            $stmt->execute([
                $companyId,
                $selectedPeriodId,
                $runNumber,
                $period['currency_code'],
                $user['id']
            ]);

            $runId = (int) $pdo->lastInsertId();

            $pdo->commit();

            set_flash('success', 'Payroll run created successfully.');

            redirect(
                app_url('payroll/run.php?id=' . $runId)
            );

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e->getCode() === '23000') {
                $errors[] = 'A payroll run already exists for this pay period.';
            } else {
                $errors[] = APP_DEBUG
                    ? $e->getMessage()
                    : 'A database error occurred while creating the payroll run.';
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $e->getMessage();
        }
    }
}

// Get available open periods without existing payroll runs.
$stmt = $pdo->prepare("
    SELECT
        pp.id,
        pp.period_name,
        pp.start_date,
        pp.end_date,
        pp.payment_date,
        pp.currency_code,
        c.name AS country_name
    FROM payroll_periods pp
    INNER JOIN countries c
        ON c.id = pp.country_id
    WHERE pp.company_id = ?
      AND pp.status = 'open'
      AND NOT EXISTS (
          SELECT 1
          FROM payroll_runs pr
          WHERE pr.payroll_period_id = pp.id
            AND pr.company_id = pp.company_id
      )
    ORDER BY pp.start_date DESC
");

$stmt->execute([$companyId]);

$availablePeriods = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get company information.
$stmt = $pdo->prepare("
    SELECT
        company_name,
        currency_code
    FROM companies
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$companyId]);

$company = $stmt->fetch(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="px-3 pb-8 lg:pr-5">

        <div class="max-w-4xl mx-auto">

            <!-- Breadcrumb -->
            <div class="flex items-center gap-2 text-sm text-payvora-muted mb-5">

                <a href="<?= e(app_url('payroll/index.php')) ?>"
                   class="hover:text-payvora-primary">
                    Payroll
                </a>

                <i data-lucide="chevron-right" class="w-4 h-4"></i>

                <span class="text-payvora-navy font-medium">
                    New payroll run
                </span>

            </div>

            <!-- Page heading -->
            <div class="mb-7">

                <div class="flex items-center gap-3 mb-2">

                    <div class="w-11 h-11 rounded-2xl bg-payvora-light flex items-center justify-center">

                        <i data-lucide="calculator"
                           class="w-5 h-5 text-payvora-primary"></i>

                    </div>

                    <div>

                        <h1 class="text-2xl font-bold text-payvora-navy">
                            Create payroll run
                        </h1>

                        <p class="text-sm text-payvora-muted mt-1">
                            Start a new payroll run for an open pay period.
                        </p>

                    </div>

                </div>

            </div>

            <!-- Errors -->
            <?php if (!empty($errors)): ?>

                <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4">

                    <div class="flex items-start gap-3">

                        <i data-lucide="alert-circle"
                           class="w-5 h-5 text-red-600 mt-0.5"></i>

                        <div>

                            <p class="font-semibold text-red-800 text-sm">
                                Unable to create payroll run
                            </p>

                            <ul class="mt-1 text-sm text-red-700 list-disc pl-5">

                                <?php foreach ($errors as $error): ?>

                                    <li><?= e($error) ?></li>

                                <?php endforeach; ?>

                            </ul>

                        </div>

                    </div>

                </div>

            <?php endif; ?>

            <!-- Payroll form -->
            <div class="bg-white border border-gray-100 rounded-2xl shadow-sm overflow-hidden">

                <div class="p-6 border-b border-gray-100">

                    <h2 class="text-lg font-semibold text-payvora-navy">
                        Payroll details
                    </h2>

                    <p class="text-sm text-payvora-muted mt-1">
                        Select the pay period you want to process.
                    </p>

                </div>

                <?php if (empty($availablePeriods)): ?>

                    <div class="p-10 text-center">

                        <div class="w-14 h-14 rounded-2xl bg-gray-100 flex items-center justify-center mx-auto mb-4">

                            <i data-lucide="calendar-x"
                               class="w-7 h-7 text-gray-400"></i>

                        </div>

                        <h3 class="text-base font-semibold text-payvora-navy">
                            No available pay periods
                        </h3>

                        <p class="text-sm text-payvora-muted mt-2 max-w-md mx-auto">
                            There are no open pay periods available for a new payroll run.
                        </p>

                        <a href="<?= e(app_url('payroll/periods.php')) ?>"
                           class="inline-flex items-center gap-2 mt-5 px-5 py-2.5 rounded-xl bg-payvora-primary text-white text-sm font-semibold hover:opacity-90">

                            <i data-lucide="calendar-plus" class="w-4 h-4"></i>

                            Manage pay periods

                        </a>

                    </div>

                <?php else: ?>

                    <form method="POST" class="p-6">

                        <?= csrf_field() ?>

                        <div class="space-y-6">

                            <!-- Company -->
                            <div>

                                <label class="block text-sm font-medium text-payvora-navy mb-2">
                                    Company
                                </label>

                                <div class="flex items-center gap-3 p-4 rounded-xl bg-gray-50 border border-gray-100">

                                    <div class="w-10 h-10 rounded-xl bg-white flex items-center justify-center border border-gray-100">

                                        <i data-lucide="building-2"
                                           class="w-5 h-5 text-payvora-primary"></i>

                                    </div>

                                    <div>

                                        <p class="text-sm font-semibold text-payvora-navy">
                                            <?= e($company['company_name'] ?? 'Your company') ?>
                                        </p>

                                        <p class="text-xs text-payvora-muted mt-0.5">
                                            <?= e($company['currency_code'] ?? '') ?>
                                        </p>

                                    </div>

                                </div>

                            </div>

                            <!-- Pay period -->
                            <div>

                                <label for="payroll_period_id"
                                       class="block text-sm font-medium text-payvora-navy mb-2">

                                    Select pay period

                                    <span class="text-red-500">*</span>

                                </label>

                                <select
                                    name="payroll_period_id"
                                    id="payroll_period_id"
                                    required
                                    class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm text-payvora-navy focus:border-payvora-primary focus:ring-2 focus:ring-payvora-primary/10 outline-none"
                                >

                                    <option value="">
                                        Choose an open pay period
                                    </option>

                                    <?php foreach ($availablePeriods as $period): ?>

                                        <option
                                            value="<?= (int) $period['id'] ?>"
                                            <?= $selectedPeriodId === (int) $period['id'] ? 'selected' : '' ?>
                                        >
                                            <?= e($period['period_name']) ?>
                                            |
                                            <?= e($period['country_name']) ?>
                                            |
                                            <?= e($period['currency_code']) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                                <p class="text-xs text-payvora-muted mt-2">
                                    Only open pay periods without an existing payroll run are displayed.
                                </p>

                            </div>

                            <!-- Information -->
                            <div class="rounded-xl bg-blue-50 border border-blue-100 p-4">

                                <div class="flex items-start gap-3">

                                    <i data-lucide="info"
                                       class="w-5 h-5 text-blue-600 mt-0.5"></i>

                                    <div>

                                        <p class="text-sm font-semibold text-blue-900">
                                            What happens next?
                                        </p>

                                        <p class="text-sm text-blue-800 mt-1 leading-relaxed">
                                            Payvora will create a draft payroll run.
                                            Employee contracts, salary details, allowances,
                                            deductions and statutory calculations will be
                                            handled in the next payroll processing steps.
                                        </p>

                                    </div>

                                </div>

                            </div>

                        </div>

                        <!-- Actions -->
                        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 mt-8 pt-6 border-t border-gray-100">

                            <a href="<?= e(app_url('payroll/index.php')) ?>"
                               class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl border border-gray-200 text-sm font-semibold text-payvora-navy hover:bg-gray-50">
                                Cancel
                            </a>

                            <button
                                type="submit"
                                class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-payvora-primary text-white text-sm font-semibold hover:opacity-90 transition"
                            >

                                <i data-lucide="plus-circle" class="w-4 h-4"></i>

                                Create payroll run

                            </button>

                        </div>

                    </form>

                <?php endif; ?>

            </div>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
