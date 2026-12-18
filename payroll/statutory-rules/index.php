
<?php

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/permissions.php';

require_login();
require_role(['company_admin', 'payroll_manager']);

$user = current_user();
$companyId = (int) ($user['company_id'] ?? 0);

if ($companyId <= 0) {
    http_response_code(403);
    exit('Your account is not linked to a company.');
}

$pageTitle = 'Statutory Rules';

// Get the company's country.
$stmt = $pdo->prepare("
    SELECT country_id
    FROM companies
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$companyId]);
$company = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$company || empty($company['country_id'])) {
    http_response_code(400);
    exit('Your company does not have a country configured.');
}

$countryId = (int) $company['country_id'];

// Filters.
$typeFilter = $_GET['type'] ?? 'all';
$statusFilter = $_GET['status'] ?? 'active';

$allowedTypes = [
    'income_tax',
    'social_security',
    'health_insurance',
    'housing_levy',
    'other'
];

if ($typeFilter !== 'all' && !in_array($typeFilter, $allowedTypes, true)) {
    $typeFilter = 'all';
}

if (!in_array($statusFilter, ['active', 'inactive', 'all'], true)) {
    $statusFilter = 'active';
}

// Build query.
$where = ['country_id = ?'];
$params = [$countryId];

if ($typeFilter !== 'all') {
    $where[] = 'rule_type = ?';
    $params[] = $typeFilter;
}

if ($statusFilter === 'active') {
    $where[] = 'is_active = 1';
} elseif ($statusFilter === 'inactive') {
    $where[] = 'is_active = 0';
}

$sql = "
    SELECT *
    FROM payroll_statutory_rules
    WHERE " . implode(' AND ', $where) . "
    ORDER BY
        CASE rule_type
            WHEN 'income_tax' THEN 1
            WHEN 'social_security' THEN 2
            WHEN 'health_insurance' THEN 3
            WHEN 'housing_levy' THEN 4
            ELSE 5
        END,
        rule_code ASC,
        effective_from DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rules = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistics for the company's country.
$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_rules,
        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_rules,
        SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive_rules,
        COUNT(DISTINCT rule_type) AS rule_categories
    FROM payroll_statutory_rules
    WHERE country_id = ?
");
$stmt->execute([$countryId]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$typeLabels = [
    'income_tax' => 'Income Tax',
    'social_security' => 'Social Security',
    'health_insurance' => 'Health Insurance',
    'housing_levy' => 'Housing Levy',
    'other' => 'Other'
];

$calculationLabels = [
    'fixed' => 'Fixed Amount',
    'percentage' => 'Percentage',
    'progressive' => 'Progressive',
    'formula' => 'Formula'
];

function statutory_rule_value(array $rule): string
{
    $type = $rule['calculation_type'];

    if ($type === 'fixed') {
        return 'KES ' . number_format(
            (float) $rule['calculation_rate'],
            2
        );
    }

    if ($type === 'percentage') {
        return number_format(
            (float) $rule['calculation_rate'],
            4
        ) . '%';
    }

    if ($type === 'progressive') {
        return number_format(
            (float) $rule['calculation_rate'],
            2
        ) . '%';
    }

    return 'Formula';
}

function statutory_income_band(array $rule): string
{
    if (
        $rule['income_from'] === null &&
        $rule['income_to'] === null
    ) {
        return 'Not applicable';
    }

    $from = $rule['income_from'] !== null
        ? number_format((float) $rule['income_from'], 2)
        : '0.00';

    $to = $rule['income_to'] !== null
        ? number_format((float) $rule['income_to'], 2)
        : 'No upper limit';

    return 'KES ' . $from . ' - ' . (
        $rule['income_to'] !== null
            ? 'KES ' . $to
            : $to
        );
}

require_once __DIR__ . '/../../includes/header.php';

?>

<?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

    <main class="px-3 pb-6 lg:pr-5">

        <div class="mb-5 px-1">
            <h1 class="text-[22px] text-payvora-navy">
                Statutory Rules
            </h1>

            <p class="text-sm text-payvora-muted">
                View country-specific tax and statutory contribution rules.
            </p>
        </div>

        <!-- Statistics -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">

            <div class="bg-white rounded-2xl p-4">
                <p class="text-xs text-payvora-muted">Total Rules</p>
                <h3 class="text-2xl font-semibold text-payvora-navy mt-2">
                    <?= number_format((int) $stats['total_rules']) ?>
                </h3>
            </div>

            <div class="bg-white rounded-2xl p-4">
                <p class="text-xs text-payvora-muted">Active Rules</p>
                <h3 class="text-2xl font-semibold text-green-600 mt-2">
                    <?= number_format((int) $stats['active_rules']) ?>
                </h3>
            </div>

            <div class="bg-white rounded-2xl p-4">
                <p class="text-xs text-payvora-muted">Inactive Rules</p>
                <h3 class="text-2xl font-semibold text-payvora-navy mt-2">
                    <?= number_format((int) $stats['inactive_rules']) ?>
                </h3>
            </div>

            <div class="bg-white rounded-2xl p-4">
                <p class="text-xs text-payvora-muted">Rule Categories</p>
                <h3 class="text-2xl font-semibold text-payvora-navy mt-2">
                    <?= number_format((int) $stats['rule_categories']) ?>
                </h3>
            </div>

        </div>

        <!-- Country information -->
        <section class="bg-white rounded-2xl p-5 mb-5">

            <div class="flex items-start gap-3">

                <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center">
                    <i data-lucide="globe" class="w-5 h-5 text-payvora-primary"></i>
                </div>

                <div>
                    <h2 class="text-sm font-medium text-payvora-navy">
                        Country-specific rules
                    </h2>

                    <p class="text-xs text-payvora-muted mt-1">
                        These statutory rules belong to your company's registered country.
                        They are shared across companies using the same country rules.
                    </p>

                    <p class="text-xs text-payvora-muted mt-2">
                        Country ID: <?= $countryId ?>
                    </p>
                </div>

            </div>

        </section>

        <!-- Filters -->
        <section class="bg-white rounded-2xl p-5 mb-5">

            <form method="GET" class="grid sm:grid-cols-2 gap-4">

                <div>
                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Rule category
                    </label>

                    <select
                        name="type"
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                    >
                        <option value="all">All Categories</option>

                        <?php foreach ($typeLabels as $value => $label): ?>
                            <option
                                value="<?= e($value) ?>"
                                <?= $typeFilter === $value ? 'selected' : '' ?>
                            >
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Rule status
                    </label>

                    <select
                        name="status"
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:ring-2 focus:ring-payvora-primary outline-none"
                    >
                        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>
                            Active Rules
                        </option>

                        <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>
                            Inactive Rules
                        </option>

                        <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>
                            All Rules
                        </option>
                    </select>
                </div>

                <div class="sm:col-span-2 flex flex-wrap justify-end gap-2">

                    <a
                        href="<?= e(app_url('payroll/statutory-rules/index.php')) ?>"
                        class="rounded-xl border border-gray-200 px-4 py-3 text-sm text-payvora-navy hover:bg-gray-50"
                    >
                        Reset Filters
                    </a>

                    <button
                        type="submit"
                        class="rounded-xl bg-payvora-primary px-5 py-3 text-sm font-medium text-white hover:opacity-90"
                    >
                        Apply Filters
                    </button>

                </div>

            </form>

        </section>

        <!-- Rules table -->
        <section class="bg-white rounded-2xl p-5">

            <div class="mb-5">
                <h2 class="text-base font-medium text-payvora-navy">
                    Statutory Rules Register
                </h2>

                <p class="text-xs text-payvora-muted mt-1">
                    <?= number_format(count($rules)) ?> rule(s) found.
                </p>
            </div>

            <div class="overflow-x-auto">

                <table class="w-full text-sm text-left">

                    <thead>
                        <tr class="border-b border-gray-100 text-xs text-payvora-muted">
                            <th class="py-3 pr-4 font-medium">Rule</th>
                            <th class="py-3 pr-4 font-medium">Category</th>
                            <th class="py-3 pr-4 font-medium">Calculation</th>
                            <th class="py-3 pr-4 font-medium">Rate / Amount</th>
                            <th class="py-3 pr-4 font-medium">Income Band</th>
                            <th class="py-3 pr-4 font-medium">Contribution</th>
                            <th class="py-3 pr-4 font-medium">Effective Dates</th>
                            <th class="py-3 font-medium">Status</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-gray-100">

                        <?php if (empty($rules)): ?>

                            <tr>
                                <td colspan="8" class="py-10 text-center text-payvora-muted">
                                    No statutory rules found for these filters.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($rules as $rule): ?>

                                <?php
                                $employeeContribution =
                                    (int) $rule['is_employee_contribution'] === 1;

                                $employerContribution =
                                    (int) $rule['is_employer_contribution'] === 1;

                                $active = (int) $rule['is_active'] === 1;
                                ?>

                                <tr class="align-top">

                                    <td class="py-4 pr-4 min-w-[190px]">

                                        <p class="font-medium text-payvora-navy">
                                            <?= e($rule['rule_name']) ?>
                                        </p>

                                        <p class="text-xs text-payvora-muted mt-1">
                                            <?= e($rule['rule_code']) ?>
                                        </p>

                                        <?php if (!empty($rule['notes'])): ?>
                                            <p class="text-xs text-payvora-muted mt-1 max-w-xs">
                                                <?= e($rule['notes']) ?>
                                            </p>
                                        <?php endif; ?>

                                    </td>

                                    <td class="py-4 pr-4 text-payvora-muted">
                                        <?= e($typeLabels[$rule['rule_type']] ?? $rule['rule_type']) ?>
                                    </td>

                                    <td class="py-4 pr-4 text-payvora-muted">
                                        <?= e($calculationLabels[$rule['calculation_type']] ?? $rule['calculation_type']) ?>
                                    </td>

                                    <td class="py-4 pr-4 font-medium text-payvora-navy whitespace-nowrap">
                                        <?= e(statutory_rule_value($rule)) ?>

                                        <?php if ($rule['minimum_amount'] !== null): ?>
                                            <p class="text-xs text-payvora-muted font-normal mt-1">
                                                Minimum: KES <?= number_format((float) $rule['minimum_amount'], 2) ?>
                                            </p>
                                        <?php endif; ?>

                                        <?php if ($rule['maximum_amount'] !== null): ?>
                                            <p class="text-xs text-payvora-muted font-normal mt-1">
                                                Maximum: KES <?= number_format((float) $rule['maximum_amount'], 2) ?>
                                            </p>
                                        <?php endif; ?>
                                    </td>

                                    <td class="py-4 pr-4 text-payvora-muted whitespace-nowrap">
                                        <?= e(statutory_income_band($rule)) ?>
                                    </td>

                                    <td class="py-4 pr-4 min-w-[130px]">

                                        <?php if ($employeeContribution): ?>
                                            <span class="block text-xs text-payvora-navy">
                                                Employee
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($employerContribution): ?>
                                            <span class="block text-xs text-payvora-navy mt-1">
                                                Employer
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!$employeeContribution && !$employerContribution): ?>
                                            <span class="text-xs text-payvora-muted">
                                                Tax rule
                                            </span>
                                        <?php endif; ?>

                                    </td>

                                    <td class="py-4 pr-4 text-xs text-payvora-muted whitespace-nowrap">

                                        <p>
                                            From:
                                            <?= e(date('d M Y', strtotime($rule['effective_from']))) ?>
                                        </p>

                                        <p class="mt-1">
                                            To:
                                            <?= !empty($rule['effective_to'])
                                                ? e(date('d M Y', strtotime($rule['effective_to'])))
                                                : 'Ongoing' ?>
                                        </p>

                                    </td>

                                    <td class="py-4">

                                        <?php if ($active): ?>
                                            <span class="inline-flex rounded-full bg-green-50 text-green-700 px-2.5 py-1 text-xs">
                                                Active
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex rounded-full bg-gray-100 text-gray-600 px-2.5 py-1 text-xs">
                                                Inactive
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

        <!-- Important information -->
        <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3">

            <div class="flex items-start gap-3">

                <i data-lucide="info" class="w-5 h-5 text-amber-700 shrink-0 mt-0.5"></i>

                <div>
                    <p class="text-sm font-medium text-amber-900">
                        Statutory rules are protected
                    </p>

                    <p class="text-xs text-amber-800 mt-1">
                        These rules are shared nationally. Changes should be managed
                        through platform administration, with new effective dates
                        and historical records preserved. Verify applicable rates
                        with the relevant government authority before processing payroll.
                    </p>
                </div>

            </div>

        </div>

    </main>

    <?php require_once __DIR__ . '/../../includes/footer.php'; ?>

</div>
