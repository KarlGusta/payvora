
<?php

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';
require_once __DIR__ . '/../../includes/csrf.php';

require_login();

require_role(['company_admin', 'payroll_manager']);
require_permission('payroll.settings');

$user = current_user();
$companyId = (int) ($user['company_id'] ?? 0);

if ($companyId <= 0) {
    http_response_code(403);
    exit('Your account is not linked to a company.');
}

$pageTitle = 'Salary Components';
$errors = [];

// Get the company's country.
$stmt = $pdo->prepare("
    SELECT country_id
    FROM companies
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$companyId]);
$company = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$company) {
    http_response_code(404);
    exit('Company not found.');
}

$countryId = !empty($company['country_id'])
    ? (int) $company['country_id']
    : null;

// Handle form submissions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? '';

    // Add a new component.
    if ($action === 'add_component') {

        $componentName = trim($_POST['component_name'] ?? '');
        $componentCode = strtoupper(trim($_POST['component_code'] ?? ''));
        $componentType = $_POST['component_type'] ?? '';
        $calculationType = $_POST['calculation_type'] ?? '';
        $amount = trim($_POST['default_amount'] ?? '');
        $rate = trim($_POST['default_rate'] ?? '');
        $isTaxable = isset($_POST['is_taxable']) ? 1 : 0;
        $description = trim($_POST['description'] ?? '');

        if ($componentName === '' || strlen($componentName) > 150) {
            $errors[] = 'Enter a component name of up to 150 characters.';
        }

        if (!preg_match('/^[A-Z0-9_]{2,100}$/', $componentCode)) {
            $errors[] = 'Use 2 to 100 characters for the code, with letters, numbers or underscores only.';
        }

        if (!in_array($componentType, [
            'earning',
            'employee_deduction',
            'employer_contribution'
        ], true)) {
            $errors[] = 'Select a valid component type.';
        }

        if (!in_array($calculationType, ['fixed', 'percentage'], true)) {
            $errors[] = 'Select a valid calculation method.';
        }

        if ($calculationType === 'fixed') {

            if (
                $amount === '' ||
                !is_numeric($amount) ||
                (float) $amount < 0 ||
                (float) $amount > 9999999999999
            ) {
                $errors[] = 'Enter a valid fixed amount.';
            }

            $defaultAmount = round((float) $amount, 2);
            $defaultRate = null;

        } else {

            if (
                $rate === '' ||
                !is_numeric($rate) ||
                (float) $rate < 0 ||
                (float) $rate > 100
            ) {
                $errors[] = 'Enter a valid percentage between 0 and 100.';
            }

            $defaultAmount = null;
            $defaultRate = round((float) $rate, 4);
        }

        if (strlen($description) > 255) {
            $errors[] = 'Description cannot exceed 255 characters.';
        }

        if ($componentType !== 'earning') {
            $isTaxable = 0;
        }

        // Check for duplicate component codes.
        if (empty($errors)) {

            $stmt = $pdo->prepare("
                SELECT id
                FROM payroll_component_definitions
                WHERE company_id = ?
                  AND component_code = ?
                LIMIT 1
            ");
            $stmt->execute([$companyId, $componentCode]);

            if ($stmt->fetch()) {
                $errors[] = 'A component with this code already exists.';
            }
        }

        if (empty($errors)) {

            $stmt = $pdo->prepare("
                INSERT INTO payroll_component_definitions (
                    company_id,
                    country_id,
                    component_code,
                    component_name,
                    component_type,
                    calculation_type,
                    default_amount,
                    default_rate,
                    is_taxable,
                    is_statutory,
                    is_active,
                    description
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, ?)
            ");

            $stmt->execute([
                $companyId,
                $countryId,
                $componentCode,
                $componentName,
                $componentType,
                $calculationType,
                $defaultAmount,
                $defaultRate,
                $isTaxable,
                $description !== '' ? $description : null
            ]);

            set_flash('success', 'Salary component added successfully.');
            redirect(app_url('payroll/components/index.php'));
        }
    }

    // Activate or deactivate a component.
    if ($action === 'toggle_status') {

        $componentId = (int) ($_POST['component_id'] ?? 0);

        $stmt = $pdo->prepare("
            SELECT id, is_statutory, is_active
            FROM payroll_component_definitions
            WHERE id = ?
              AND company_id = ?
            LIMIT 1
        ");
        $stmt->execute([$componentId, $companyId]);

        $component = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$component) {
            $errors[] = 'Component not found.';
        } elseif ((int) $component['is_statutory'] === 1) {
            $errors[] = 'Statutory components cannot be deactivated here.';
        } else {

            $newStatus = (int) $component['is_active'] === 1 ? 0 : 1;

            $stmt = $pdo->prepare("
                UPDATE payroll_component_definitions
                SET is_active = ?
                WHERE id = ?
                  AND company_id = ?
                  AND is_statutory = 0
            ");

            $stmt->execute([
                $newStatus,
                $componentId,
                $companyId
            ]);

            set_flash(
                'success',
                $newStatus === 1
                    ? 'Component activated successfully.'
                    : 'Component deactivated successfully.'
            );

            redirect(app_url('payroll/components/index.php'));
        }
    }
}

// Load components.
$stmt = $pdo->prepare("
    SELECT *
    FROM payroll_component_definitions
    WHERE company_id = ?
    ORDER BY
        is_statutory DESC,
        component_type ASC,
        component_name ASC
");
$stmt->execute([$companyId]);
$components = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Component statistics.
$totalComponents = count($components);
$activeComponents = 0;
$statutoryComponents = 0;
$customComponents = 0;

foreach ($components as $component) {
    if ((int) $component['is_active'] === 1) {
        $activeComponents++;
    }

    if ((int) $component['is_statutory'] === 1) {
        $statutoryComponents++;
    } else {
        $customComponents++;
    }
}

require_once __DIR__ . '/../../includes/header.php';

?>

<?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

    <main class="px-3 pb-6 lg:pr-5">

        <div class="mb-5 px-1">
            <h1 class="text-[22px] text-payvora-navy">
                Salary Components
            </h1>

            <p class="text-sm text-payvora-muted">
                Manage earnings, deductions and employer contributions.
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

        <!-- Statistics -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">

            <div class="bg-white rounded-2xl p-4">
                <p class="text-xs text-payvora-muted">Total Components</p>
                <h3 class="text-2xl font-semibold text-payvora-navy mt-2">
                    <?= number_format($totalComponents) ?>
                </h3>
            </div>

            <div class="bg-white rounded-2xl p-4">
                <p class="text-xs text-payvora-muted">Active Components</p>
                <h3 class="text-2xl font-semibold text-green-600 mt-2">
                    <?= number_format($activeComponents) ?>
                </h3>
            </div>

            <div class="bg-white rounded-2xl p-4">
                <p class="text-xs text-payvora-muted">Statutory Components</p>
                <h3 class="text-2xl font-semibold text-payvora-navy mt-2">
                    <?= number_format($statutoryComponents) ?>
                </h3>
            </div>

            <div class="bg-white rounded-2xl p-4">
                <p class="text-xs text-payvora-muted">Custom Components</p>
                <h3 class="text-2xl font-semibold text-payvora-navy mt-2">
                    <?= number_format($customComponents) ?>
                </h3>
            </div>

        </div>

        <!-- Add component -->
        <section class="bg-white rounded-2xl p-5 mb-5">

            <div class="mb-5">
                <h2 class="text-base font-medium text-payvora-navy">
                    Add Salary Component
                </h2>

                <p class="text-xs text-payvora-muted mt-1">
                    Create a custom earning, deduction or employer contribution.
                </p>
            </div>

            <form method="POST" class="space-y-5">

                <?= csrf_field() ?>

                <input type="hidden" name="action" value="add_component">

                <div class="grid md:grid-cols-2 gap-5">

                    <div>
                        <label class="block text-sm font-medium text-payvora-navy mb-2">
                            Component name
                        </label>

                        <input
                            type="text"
                            name="component_name"
                            value="<?= e($_POST['component_name'] ?? '') ?>"
                            maxlength="150"
                            required
                            placeholder="e.g. Transport Allowance"
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-payvora-navy mb-2">
                            Component code
                        </label>

                        <input
                            type="text"
                            name="component_code"
                            value="<?= e($_POST['component_code'] ?? '') ?>"
                            maxlength="100"
                            required
                            placeholder="e.g. TRANSPORT_ALLOWANCE"
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm uppercase focus:ring-2 focus:ring-payvora-primary outline-none"
                        >

                        <p class="text-xs text-payvora-muted mt-2">
                            Use uppercase letters, numbers and underscores.
                        </p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-payvora-navy mb-2">
                            Component type
                        </label>

                        <select
                            name="component_type"
                            required
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                        >
                            <option value="">Select component type</option>

                            <option value="earning"
                                <?= ($_POST['component_type'] ?? '') === 'earning' ? 'selected' : '' ?>>
                                Earning
                            </option>

                            <option value="employee_deduction"
                                <?= ($_POST['component_type'] ?? '') === 'employee_deduction' ? 'selected' : '' ?>>
                                Employee Deduction
                            </option>

                            <option value="employer_contribution"
                                <?= ($_POST['component_type'] ?? '') === 'employer_contribution' ? 'selected' : '' ?>>
                                Employer Contribution
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-payvora-navy mb-2">
                            Calculation method
                        </label>

                        <select
                            name="calculation_type"
                            id="calculation_type"
                            required
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                        >
                            <option value="fixed"
                                <?= ($_POST['calculation_type'] ?? 'fixed') === 'fixed' ? 'selected' : '' ?>>
                                Fixed Amount
                            </option>

                            <option value="percentage"
                                <?= ($_POST['calculation_type'] ?? '') === 'percentage' ? 'selected' : '' ?>>
                                Percentage
                            </option>
                        </select>
                    </div>

                    <div id="fixed_amount_field">
                        <label class="block text-sm font-medium text-payvora-navy mb-2">
                            Default amount
                        </label>

                        <input
                            type="number"
                            name="default_amount"
                            value="<?= e($_POST['default_amount'] ?? '') ?>"
                            min="0"
                            step="0.01"
                            placeholder="0.00"
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                        >
                    </div>

                    <div id="percentage_field">
                        <label class="block text-sm font-medium text-payvora-navy mb-2">
                            Default rate (%)
                        </label>

                        <input
                            type="number"
                            name="default_rate"
                            value="<?= e($_POST['default_rate'] ?? '') ?>"
                            min="0"
                            max="100"
                            step="0.0001"
                            placeholder="e.g. 5.0000"
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                        >
                    </div>

                </div>

                <div>
                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Description
                    </label>

                    <textarea
                        name="description"
                        rows="2"
                        maxlength="255"
                        placeholder="Briefly describe this salary component."
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                    ><?= e($_POST['description'] ?? '') ?></textarea>
                </div>

                <div>
                    <label class="flex items-start gap-3 cursor-pointer">

                        <input
                            type="checkbox"
                            name="is_taxable"
                            value="1"
                            <?= isset($_POST['is_taxable']) ? 'checked' : '' ?>
                            class="mt-1 rounded border-gray-300 text-payvora-primary focus:ring-payvora-primary"
                        >

                        <span>
                            <span class="block text-sm font-medium text-payvora-navy">
                                Taxable earning
                            </span>

                            <span class="block text-xs text-payvora-muted mt-1">
                                Mark this earning as taxable. The actual tax treatment must still follow applicable country rules.
                            </span>
                        </span>

                    </label>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        class="inline-flex items-center gap-2 rounded-xl bg-payvora-primary px-5 py-3 text-sm font-medium text-white hover:opacity-90 transition"
                    >
                        <i data-lucide="plus" class="w-4 h-4"></i>
                        Add Component
                    </button>
                </div>

            </form>

        </section>

        <!-- Component list -->
        <section class="bg-white rounded-2xl p-5">

            <div class="mb-5">
                <h2 class="text-base font-medium text-payvora-navy">
                    Configured Components
                </h2>

                <p class="text-xs text-payvora-muted mt-1">
                    View and manage your company's salary components.
                </p>
            </div>

            <div class="overflow-x-auto">

                <table class="w-full text-sm text-left">

                    <thead>
                        <tr class="border-b border-gray-100 text-xs text-payvora-muted">
                            <th class="py-3 pr-4 font-medium">Component</th>
                            <th class="py-3 pr-4 font-medium">Type</th>
                            <th class="py-3 pr-4 font-medium">Calculation</th>
                            <th class="py-3 pr-4 font-medium">Taxable</th>
                            <th class="py-3 pr-4 font-medium">Category</th>
                            <th class="py-3 pr-4 font-medium">Status</th>
                            <th class="py-3 font-medium text-right">Action</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">

                        <?php if (empty($components)): ?>

                            <tr>
                                <td colspan="7" class="py-8 text-center text-payvora-muted">
                                    No salary components have been configured.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($components as $component): ?>

                                <?php
                                $typeLabels = [
                                    'earning' => 'Earning',
                                    'employee_deduction' => 'Employee Deduction',
                                    'employer_contribution' => 'Employer Contribution'
                                ];

                                $calculationLabel = 'Formula';

                                if ($component['calculation_type'] === 'fixed') {
                                    $calculationLabel = 'Fixed: ' .
                                        number_format((float) $component['default_amount'], 2);
                                } elseif ($component['calculation_type'] === 'percentage') {
                                    $calculationLabel = number_format(
                                        (float) $component['default_rate'],
                                        4
                                    ) . '%';
                                }

                                $isStatutory = (int) $component['is_statutory'] === 1;
                                $isActive = (int) $component['is_active'] === 1;
                                ?>

                                <tr class="align-top">

                                    <td class="py-4 pr-4">
                                        <p class="font-medium text-payvora-navy">
                                            <?= e($component['component_name']) ?>
                                        </p>

                                        <p class="text-xs text-payvora-muted mt-1">
                                            <?= e($component['component_code']) ?>
                                        </p>

                                        <?php if (!empty($component['description'])): ?>
                                            <p class="text-xs text-payvora-muted mt-1 max-w-xs">
                                                <?= e($component['description']) ?>
                                            </p>
                                        <?php endif; ?>
                                    </td>

                                    <td class="py-4 pr-4 text-payvora-muted">
                                        <?= e($typeLabels[$component['component_type']] ?? $component['component_type']) ?>
                                    </td>

                                    <td class="py-4 pr-4 text-payvora-navy">
                                        <?= e($calculationLabel) ?>
                                    </td>

                                    <td class="py-4 pr-4">
                                        <?= (int) $component['is_taxable'] === 1 ? 'Yes' : 'No' ?>
                                    </td>

                                    <td class="py-4 pr-4">
                                        <?php if ($isStatutory): ?>
                                            <span class="inline-flex rounded-full bg-blue-50 text-blue-700 px-2.5 py-1 text-xs">
                                                Statutory
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex rounded-full bg-gray-100 text-gray-600 px-2.5 py-1 text-xs">
                                                Custom
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="py-4 pr-4">
                                        <?php if ($isActive): ?>
                                            <span class="inline-flex rounded-full bg-green-50 text-green-700 px-2.5 py-1 text-xs">
                                                Active
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex rounded-full bg-red-50 text-red-700 px-2.5 py-1 text-xs">
                                                Inactive
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="py-4 text-right">

                                        <?php if (!$isStatutory): ?>

                                            <form method="POST" class="inline">

                                                <?= csrf_field() ?>

                                                <input type="hidden" name="action" value="toggle_status">

                                                <input
                                                    type="hidden"
                                                    name="component_id"
                                                    value="<?= (int) $component['id'] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="text-xs font-medium <?= $isActive ? 'text-red-600' : 'text-green-600' ?> hover:underline"
                                                >
                                                    <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <span class="text-xs text-payvora-muted">
                                                Protected
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <div class="mt-4 rounded-xl border border-blue-100 bg-blue-50 px-4 py-3">
            <p class="text-xs text-blue-800">
                <strong>Important:</strong>
                Adding a component configures it for your company.
                It does not automatically include it in payroll calculations.
                We will connect components to the payroll calculation engine separately.
            </p>
        </div>

    </main>

    <?php require_once __DIR__ . '/../../includes/footer.php'; ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const calculationType = document.getElementById('calculation_type');
    const fixedField = document.getElementById('fixed_amount_field');
    const percentageField = document.getElementById('percentage_field');

    function updateCalculationFields() {

        if (calculationType.value === 'percentage') {
            fixedField.classList.add('hidden');
            percentageField.classList.remove('hidden');
        } else {
            fixedField.classList.remove('hidden');
            percentageField.classList.add('hidden');
        }
    }

    calculationType.addEventListener('change', updateCalculationFields);

    updateCalculationFields();

});
</script>
