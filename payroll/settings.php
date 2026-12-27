
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

require_role(['company_admin', 'payroll_manager']);
require_permission('payroll.settings');

$user = current_user();
$companyId = (int) ($user['company_id'] ?? 0);

if ($companyId <= 0) {
    http_response_code(403);
    exit('Your account is not linked to a company.');
}

$pageTitle = 'Payroll Settings';

$errors = [];

// Ensure the company has payroll settings.
$stmt = $pdo->prepare("
    INSERT INTO company_payroll_settings (company_id)
    VALUES (?)
    ON DUPLICATE KEY UPDATE company_id = VALUES(company_id)
");
$stmt->execute([$companyId]);

// Handle form submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $taxResidency = $_POST['default_tax_residency'] ?? '';
    $applyRelief = isset($_POST['apply_personal_relief']) ? 1 : 0;
    $reliefAmount = trim($_POST['personal_relief_amount'] ?? '');
    $prorationMethod = $_POST['salary_proration_method'] ?? '';

    if (!in_array($taxResidency, ['resident', 'non_resident'], true)) {
        $errors[] = 'Select a valid default tax residency.';
    }

    if (!in_array($prorationMethod, ['calendar_days', 'working_days'], true)) {
        $errors[] = 'Select a valid salary proration method.';
    }

    if (
        $reliefAmount === '' ||
        !is_numeric($reliefAmount) ||
        (float) $reliefAmount < 0 ||
        (float) $reliefAmount > 1000000
    ) {
        $errors[] = 'Enter a valid personal relief amount.';
    }

    if (empty($errors)) {

        $stmt = $pdo->prepare("
            UPDATE company_payroll_settings
            SET
                default_tax_residency = ?,
                apply_personal_relief = ?,
                personal_relief_amount = ?,
                salary_proration_method = ?
            WHERE company_id = ?
        ");

        $stmt->execute([
            $taxResidency,
            $applyRelief,
            round((float) $reliefAmount, 2),
            $prorationMethod,
            $companyId
        ]);

        set_flash('success', 'Payroll settings updated successfully.');

        redirect(app_url('payroll/settings.php'));
    }
}

// Load current settings.
$stmt = $pdo->prepare("
    SELECT *
    FROM company_payroll_settings
    WHERE company_id = ?
    LIMIT 1
");
$stmt->execute([$companyId]);

$settings = $stmt->fetch(PDO::FETCH_ASSOC);

$taxResidency = $_POST['default_tax_residency']
    ?? $settings['default_tax_residency'];

$applyRelief = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? isset($_POST['apply_personal_relief'])
    : (bool) $settings['apply_personal_relief'];

$reliefAmount = $_POST['personal_relief_amount']
    ?? $settings['personal_relief_amount'];

$prorationMethod = $_POST['salary_proration_method']
    ?? $settings['salary_proration_method'];

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="px-3 pb-6 lg:pr-5">

        <div class="mb-5 px-1">
            <h1 class="text-[22px] text-payvora-navy">Payroll Settings</h1>
            <p class="text-sm text-payvora-muted">
                Manage your company's payroll calculation defaults.
            </p>
        </div>

        <?php if ($message = get_flash('success')): ?>
            <div class="mb-4 rounded-xl bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-700">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="mb-4 rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
                <ul class="list-disc pl-5 space-y-1">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-4">

            <?= csrf_field() ?>

            <!-- Tax settings -->
            <section class="bg-white rounded-2xl p-5">

                <div class="mb-5">
                    <h2 class="text-base font-medium text-payvora-navy">
                        Tax settings
                    </h2>
                    <p class="text-xs text-payvora-muted mt-1">
                        Configure the default tax treatment for your employees.
                    </p>
                </div>

                <div class="grid md:grid-cols-2 gap-5">

                    <div>
                        <label class="block text-sm font-medium text-payvora-navy mb-2">
                            Default tax residency
                        </label>

                        <select
                            name="default_tax_residency"
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                            required
                        >
                            <option value="resident"
                                <?= $taxResidency === 'resident' ? 'selected' : '' ?>>
                                Tax Resident
                            </option>

                            <option value="non_resident"
                                <?= $taxResidency === 'non_resident' ? 'selected' : '' ?>>
                                Non-Resident
                            </option>
                        </select>

                        <p class="text-xs text-payvora-muted mt-2">
                            Used when an employee has no individual tax setting.
                        </p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-payvora-navy mb-2">
                            Personal relief amount
                        </label>

                        <input
                            type="number"
                            name="personal_relief_amount"
                            value="<?= e((string) $reliefAmount) ?>"
                            min="0"
                            max="1000000"
                            step="0.01"
                            required
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                        >

                        <p class="text-xs text-payvora-muted mt-2">
                            Default Kenyan monthly personal relief is KES 2,400.
                        </p>
                    </div>

                </div>

                <div class="mt-5 border-t border-black/5 pt-5">

                    <label class="flex items-start gap-3 cursor-pointer">

                        <input
                            type="checkbox"
                            name="apply_personal_relief"
                            value="1"
                            <?= $applyRelief ? 'checked' : '' ?>
                            class="mt-1 rounded border-gray-300 text-payvora-primary focus:ring-payvora-primary"
                        >

                        <span>
                            <span class="block text-sm font-medium text-payvora-navy">
                                Apply personal relief by default
                            </span>

                            <span class="block text-xs text-payvora-muted mt-1">
                                Apply the configured personal relief to eligible resident employees.
                            </span>
                        </span>

                    </label>

                </div>

            </section>

            <!-- Salary proration -->
            <section class="bg-white rounded-2xl p-5">

                <div class="mb-5">
                    <h2 class="text-base font-medium text-payvora-navy">
                        Salary proration
                    </h2>

                    <p class="text-xs text-payvora-muted mt-1">
                        Choose how monthly salaries are adjusted when employees work part of a payroll period.
                    </p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Proration method
                    </label>

                    <select
                        name="salary_proration_method"
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                        required
                    >
                        <option value="calendar_days"
                            <?= $prorationMethod === 'calendar_days' ? 'selected' : '' ?>>
                            Calendar days
                        </option>

                        <option value="working_days"
                            <?= $prorationMethod === 'working_days' ? 'selected' : '' ?>>
                            Working days
                        </option>
                    </select>

                    <p class="text-xs text-payvora-muted mt-2">
                        Calendar days uses the actual days in the payroll period.
                        Working days uses scheduled working days.
                    </p>
                </div>

            </section>

            <!-- Save -->
            <div class="flex justify-end">

                <button
                    type="submit"
                    class="inline-flex items-center gap-2 rounded-xl bg-payvora-primary px-5 py-3 text-sm font-medium text-white hover:opacity-90 transition"
                >
                    <i data-lucide="save" class="w-4 h-4"></i>
                    Save Payroll Settings
                </button>

            </div>

        </form>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
