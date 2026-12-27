
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

require_role([
    'platform_admin',
    'company_admin',
    'hr_manager',
    'payroll_manager',
    'employee'
]);

$user = current_user();
$companyId = (int) $user['company_id'];
$userId = (int) $user['id'];

$isEmployee = has_role('employee');

$pageTitle = 'Employee Profile';

$canManageEmployees = has_role([
    'platform_admin',
    'company_admin',
    'hr_manager'
]);

$canManagePayroll = has_role([
    'platform_admin',
    'company_admin',
    'payroll_manager'
]);

$employeeId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$employeeId || $employeeId < 1) {
    http_response_code(400);
    exit('Invalid employee selected.');
}

$stmt = $pdo->prepare("
    SELECT
        e.*,
        d.name AS department_name,
        p.title AS position_title
    FROM employees e
    LEFT JOIN departments d
        ON d.id = e.department_id
        AND d.company_id = e.company_id
    LEFT JOIN positions p
        ON p.id = e.position_id
        AND p.company_id = e.company_id
    WHERE e.id = ?
      AND e.company_id = ?
    LIMIT 1
");

$stmt->execute([$employeeId, $companyId]);
$employee = $stmt->fetch();

if (!$employee) {
    http_response_code(404);
    exit('Employee not found.');
}

// Employees can only access their own linked employee record.
if (
    $isEmployee
    && (int) ($employee['user_id'] ?? 0) !== $userId
) {
    http_response_code(403);
    exit('You do not have permission to access this employee profile.');
}

$isArchived = !empty($employee['archived_at']);

$fullName = trim(
    $employee['first_name'] . ' ' .
    ($employee['middle_name'] ?? '') . ' ' .
    $employee['last_name']
);

function profile_date($date): string
{
    if (empty($date) || $date === '0000-00-00') {
        return 'Not provided';
    }

    return date('d M Y', strtotime($date));
}

function profile_value($value): string
{
    return !empty($value) ? e($value) : 'Not provided';
}

function profile_status_class($status): string
{
    return match ($status) {
        'active' => 'bg-green-100 text-green-700',
        'on_leave' => 'bg-yellow-100 text-yellow-700',
        'terminated', 'resigned' => 'bg-red-100 text-red-700',
        default => 'bg-gray-100 text-gray-700'
    };
}

$backUrl = $isEmployee
    ? app_url('employees/profile.php')
    : ($isArchived
        ? app_url('employees/archived.php')
        : app_url('employees/index.php'));

$errors = [];

// Load company payroll defaults.
$stmt = $pdo->prepare("
    SELECT *
    FROM company_payroll_settings
    WHERE company_id = ?
    LIMIT 1
");
$stmt->execute([$companyId]);
$companyPayrollSettings = $stmt->fetch() ?: [];

// Load employee payroll settings.
$stmt = $pdo->prepare("
    SELECT *
    FROM employee_payroll_settings
    WHERE company_id = ?
      AND employee_id = ?
    LIMIT 1
");
$stmt->execute([$companyId, $employeeId]);
$employeePayrollSettings = $stmt->fetch() ?: [];

// Only non-statutory earnings and employee deductions
// can be assigned individually to an employee.
$stmt = $pdo->prepare("
    SELECT *
    FROM payroll_component_definitions
    WHERE company_id = ?
      AND is_active = 1
      AND is_statutory = 0
      AND component_type IN ('earning', 'employee_deduction')
    ORDER BY component_name ASC
");
$stmt->execute([$companyId]);
$availableComponents = $stmt->fetchAll();

// Process payroll settings and component assignments.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($isArchived || !$canManagePayroll) {
        http_response_code(403);
        exit('You do not have permission to update payroll information.');
    }

    verify_csrf();

    // Save employee tax settings.
    if (isset($_POST['save_payroll_settings'])) {

        $taxResidency = trim($_POST['tax_residency'] ?? '');
        $applyRelief = trim($_POST['apply_personal_relief'] ?? '');
        $reliefAmount = trim($_POST['personal_relief_amount'] ?? '');

        if (!in_array($taxResidency, ['', 'resident', 'non_resident'], true)) {
            $errors[] = 'Select a valid tax residency option.';
        }

        if (!in_array($applyRelief, ['', '1', '0'], true)) {
            $errors[] = 'Select a valid personal relief option.';
        }

        $validatedReliefAmount = null;

        if ($reliefAmount !== '') {
            if (!is_numeric($reliefAmount) || (float) $reliefAmount < 0) {
                $errors[] = 'Personal relief amount must be a valid non-negative number.';
            } elseif ((float) $reliefAmount > 1000000) {
                $errors[] = 'Personal relief amount cannot exceed 1,000,000.';
            } else {
                $validatedReliefAmount = round((float) $reliefAmount, 2);
            }
        }

        if (empty($errors)) {

            $taxResidencyValue = $taxResidency !== ''
                ? $taxResidency
                : null;

            $applyReliefValue = $applyRelief !== ''
                ? (int) $applyRelief
                : null;

            $stmt = $pdo->prepare("
                INSERT INTO employee_payroll_settings (
                    company_id,
                    employee_id,
                    tax_residency,
                    apply_personal_relief,
                    personal_relief_amount
                )
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    tax_residency = VALUES(tax_residency),
                    apply_personal_relief = VALUES(apply_personal_relief),
                    personal_relief_amount = VALUES(personal_relief_amount)
            ");

            $stmt->execute([
                $companyId,
                $employeeId,
                $taxResidencyValue,
                $applyReliefValue,
                $validatedReliefAmount
            ]);

            set_flash('success', 'Employee payroll settings updated successfully.');

            redirect(app_url('employees/view.php?id=' . $employeeId));
        }
    }

    // Assign an eligible salary component to the employee.
    if (isset($_POST['assign_component'])) {

        $componentId = filter_var(
            $_POST['component_definition_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $overrideAmount = trim($_POST['override_amount'] ?? '');
        $overrideRate = trim($_POST['override_rate'] ?? '');
        $effectiveFrom = trim($_POST['effective_from'] ?? '');
        $effectiveTo = trim($_POST['effective_to'] ?? '');

        if (!$componentId || $componentId < 1) {
            $errors[] = 'Select a valid salary component.';
        }

        $selectedComponent = null;

        if ($componentId) {
            $stmt = $pdo->prepare("
                SELECT *
                FROM payroll_component_definitions
                WHERE id = ?
                  AND company_id = ?
                  AND is_active = 1
                  AND is_statutory = 0
                  AND component_type IN ('earning', 'employee_deduction')
                LIMIT 1
            ");

            $stmt->execute([$componentId, $companyId]);
            $selectedComponent = $stmt->fetch();

            if (!$selectedComponent) {
                $errors[] = 'This component cannot be assigned individually to an employee. Only non-statutory earnings and employee deductions are allowed.';
            }
        }

        $validatedAmount = null;
        $validatedRate = null;

        if ($overrideAmount !== '') {
            if (!is_numeric($overrideAmount) || (float) $overrideAmount < 0) {
                $errors[] = 'Override amount must be a valid non-negative number.';
            } elseif ((float) $overrideAmount > 1000000000) {
                $errors[] = 'Override amount is too large.';
            } else {
                $validatedAmount = round((float) $overrideAmount, 2);
            }
        }

        if ($overrideRate !== '') {
            if (
                !is_numeric($overrideRate)
                || (float) $overrideRate < 0
                || (float) $overrideRate > 100
            ) {
                $errors[] = 'Override rate must be between 0 and 100.';
            } else {
                $validatedRate = round((float) $overrideRate, 4);
            }
        }

        $startDate = false;
        $endDate = false;

        if (
            !$effectiveFrom
            || !($startDate = DateTime::createFromFormat('!Y-m-d', $effectiveFrom))
            || $startDate->format('Y-m-d') !== $effectiveFrom
        ) {
            $errors[] = 'Enter a valid effective start date.';
        }

        if ($effectiveTo !== '') {

            $endDate = DateTime::createFromFormat('!Y-m-d', $effectiveTo);

            if (
                !$endDate
                || $endDate->format('Y-m-d') !== $effectiveTo
                || !$startDate
                || $endDate < $startDate
            ) {
                $errors[] = 'The end date must be on or after the start date.';
            }
        }

        if ($selectedComponent) {

            if (
                $selectedComponent['calculation_type'] === 'fixed'
                && $validatedRate !== null
            ) {
                $errors[] = 'A fixed component cannot use a percentage override.';
            }

            if (
                $selectedComponent['calculation_type'] === 'percentage'
                && $validatedAmount !== null
            ) {
                $errors[] = 'A percentage component cannot use a fixed amount override.';
            }

            if (
                !in_array(
                    $selectedComponent['calculation_type'],
                    ['fixed', 'percentage', 'formula'],
                    true
                )
            ) {
                $errors[] = 'The selected component has an unsupported calculation type.';
            }
        }

        if (empty($errors)) {

            $stmt = $pdo->prepare("
                INSERT INTO employee_payroll_components (
                    company_id,
                    employee_id,
                    component_definition_id,
                    override_amount,
                    override_rate,
                    effective_from,
                    effective_to,
                    is_active
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, 1)
            ");

            $stmt->execute([
                $companyId,
                $employeeId,
                $componentId,
                $validatedAmount,
                $validatedRate,
                $effectiveFrom,
                $effectiveTo !== '' ? $effectiveTo : null
            ]);

            set_flash('success', 'Salary component assigned to employee successfully.');

            redirect(app_url('employees/view.php?id=' . $employeeId));
        }
    }

    // Deactivate an employee component assignment.
    if (isset($_POST['deactivate_component'])) {

        $assignmentId = filter_var(
            $_POST['assignment_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        if (!$assignmentId || $assignmentId < 1) {
            $errors[] = 'Invalid component assignment.';
        } else {

            $stmt = $pdo->prepare("
                UPDATE employee_payroll_components
                SET is_active = 0
                WHERE id = ?
                  AND company_id = ?
                  AND employee_id = ?
            ");

            $stmt->execute([
                $assignmentId,
                $companyId,
                $employeeId
            ]);

            if ($stmt->rowCount() > 0) {
                set_flash('success', 'Employee salary component deactivated.');
            } else {
                set_flash('error', 'Component assignment was not found or is already inactive.');
            }

            redirect(app_url('employees/view.php?id=' . $employeeId));
        }
    }
}

// Refresh employee payroll settings.
$stmt = $pdo->prepare("
    SELECT *
    FROM employee_payroll_settings
    WHERE company_id = ?
      AND employee_id = ?
    LIMIT 1
");
$stmt->execute([$companyId, $employeeId]);
$employeePayrollSettings = $stmt->fetch() ?: [];

$taxResidencyValue = $employeePayrollSettings['tax_residency'] ?? '';

$applyReliefValue = isset($employeePayrollSettings['apply_personal_relief'])
    && $employeePayrollSettings['apply_personal_relief'] !== null
        ? (string) $employeePayrollSettings['apply_personal_relief']
        : '';

$reliefAmountValue = $employeePayrollSettings['personal_relief_amount'] ?? '';

$companyTaxResidency = $companyPayrollSettings['default_tax_residency'] ?? 'resident';
$companyApplyRelief = (int) ($companyPayrollSettings['apply_personal_relief'] ?? 1);
$companyReliefAmount = (float) ($companyPayrollSettings['personal_relief_amount'] ?? 2400);

$effectiveTaxResidency = $taxResidencyValue !== ''
    ? $taxResidencyValue
    : $companyTaxResidency;

$effectiveApplyRelief = $applyReliefValue !== ''
    ? (int) $applyReliefValue
    : $companyApplyRelief;

$effectiveReliefAmount = $reliefAmountValue !== ''
    ? (float) $reliefAmountValue
    : $companyReliefAmount;

if ($effectiveTaxResidency === 'non_resident') {
    $effectiveApplyRelief = 0;
    $effectiveReliefAmount = 0;
}

// Load employee salary component assignments.
$stmt = $pdo->prepare("
    SELECT
        epc.*,
        pcd.component_code,
        pcd.component_name,
        pcd.component_type,
        pcd.calculation_type,
        pcd.default_amount,
        pcd.default_rate,
        pcd.is_taxable,
        pcd.is_statutory
    FROM employee_payroll_components epc
    INNER JOIN payroll_component_definitions pcd
        ON pcd.id = epc.component_definition_id
        AND pcd.company_id = epc.company_id
    WHERE epc.company_id = ?
      AND epc.employee_id = ?
    ORDER BY epc.is_active DESC, epc.effective_from DESC, pcd.component_name ASC
");

$stmt->execute([$companyId, $employeeId]);
$employeeComponents = $stmt->fetchAll();

$activeComponentCount = 0;

foreach ($employeeComponents as $component) {
    if ((int) $component['is_active'] === 1) {
        $activeComponentCount++;
    }
}

?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>
<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-6 lg:p-8">

        <div class="mb-8">

            <a href="<?= e($backUrl) ?>"
               class="inline-flex items-center gap-2 text-sm text-gray-500 hover:text-indigo-600 mb-4">

                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <?= $isEmployee ? 'Back to My Profile' : ($isArchived ? 'Back to Archived Employees' : 'Back to Employees') ?>

            </a>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>
                    <h1 class="text-2xl font-bold text-gray-900">
                        Employee Profile
                    </h1>

                    <p class="text-gray-500 mt-1">
                        View employee information and employment details.
                    </p>
                </div>

                <div class="flex items-center gap-3 flex-wrap">

                    <?php if ($isArchived): ?>

                        <span class="inline-flex items-center px-4 py-2 rounded-full text-sm font-semibold bg-gray-200 text-gray-700">
                            Archived
                        </span>

                    <?php else: ?>

                        <span class="inline-flex items-center px-4 py-2 rounded-full text-sm font-semibold <?= profile_status_class($employee['employment_status']) ?>">
                            <?= e(ucwords(str_replace('_', ' ', $employee['employment_status']))) ?>
                        </span>

                    <?php endif; ?>

                    <?php if ($canManageEmployees): ?>

                        <?php if ($isArchived): ?>

                            <a href="<?= e(app_url('employees/restore.php?id=' . $employeeId)) ?>"
                               class="inline-flex items-center gap-2 px-5 py-2.5 bg-green-600 text-white rounded-xl text-sm font-semibold hover:bg-green-700">

                                <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                                Restore Employee

                            </a>

                        <?php else: ?>

                            <a href="<?= e(app_url('employees/edit.php?id=' . $employeeId)) ?>"
                               class="inline-flex items-center gap-2 px-5 py-2.5 bg-payvora-primary text-white rounded-xl text-sm font-semibold hover:bg-indigo-700">

                                <i data-lucide="pencil" class="w-4 h-4"></i>
                                Edit Employee

                            </a>

                            <a href="<?= e(app_url('employees/archive.php?id=' . $employeeId)) ?>"
                               class="inline-flex items-center gap-2 px-5 py-2.5 border border-red-300 text-red-600 rounded-xl text-sm font-semibold hover:bg-red-50">

                                <i data-lucide="archive" class="w-4 h-4"></i>
                                Archive Employee

                            </a>

                        <?php endif; ?>

                    <?php endif; ?>

                </div>

            </div>

        </div>

        <?php if ($isArchived): ?>

            <div class="bg-gray-100 border border-gray-200 rounded-xl p-4 mb-6">
                <p class="font-semibold text-gray-800">This employee record is archived.</p>
                <p class="text-sm text-gray-600 mt-1">
                    The employee is excluded from the active employee directory.
                </p>
                <p class="text-sm text-gray-600 mt-2">
                    Archived on: <strong><?= profile_date($employee['archived_at']) ?></strong>
                </p>
            </div>

        <?php endif; ?>

        <?php if ($success = get_flash('success')): ?>
            <div class="bg-green-50 border border-green-200 text-green-700 rounded-xl p-4 mb-6">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error = get_flash('error')): ?>
            <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-4 mb-6">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl p-4 mb-6">
                <ul class="list-disc pl-5 space-y-1">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Employee Summary -->
        <div class="bg-white border border-gray-100 rounded-2xl p-6 mb-6">

            <div class="flex flex-col sm:flex-row sm:items-center gap-5">

                <div class="w-20 h-20 rounded-2xl bg-indigo-100 text-indigo-700 flex items-center justify-center text-3xl font-bold">
                    <?= e(strtoupper(substr($employee['first_name'], 0, 1))) ?>
                </div>

                <div class="flex-1 min-w-0">

                    <h2 class="text-xl font-bold text-gray-900">
                        <?= e($fullName) ?>
                    </h2>

                    <p class="text-gray-500 mt-1">
                        <?= profile_value($employee['position_title']) ?>
                    </p>

                    <div class="flex flex-wrap gap-x-5 gap-y-2 mt-3 text-sm text-gray-500">

                        <span class="inline-flex items-center gap-2">
                            <i data-lucide="hash" class="w-4 h-4"></i>
                            <?= profile_value($employee['employee_number']) ?>
                        </span>

                        <span class="inline-flex items-center gap-2">
                            <i data-lucide="building-2" class="w-4 h-4"></i>
                            <?= profile_value($employee['department_name']) ?>
                        </span>

                    </div>

                </div>

            </div>

        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">

            <!-- Personal Information -->
            <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden">

                <div class="p-6 border-b border-gray-100">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                            <i data-lucide="user" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h3 class="font-bold text-gray-900">Personal Information</h3>
                            <p class="text-sm text-gray-500">Employee's personal details</p>
                        </div>
                    </div>
                </div>

                <div class="p-6 space-y-5">

                    <div>
                        <p class="text-xs text-gray-400 mb-1">First Name</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_value($employee['first_name']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Middle Name</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_value($employee['middle_name']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Last Name</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_value($employee['last_name']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Gender</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_value($employee['gender']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Date of Birth</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_date($employee['date_of_birth']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Personal Email</p>
                        <p class="text-sm font-semibold text-gray-800 break-all"><?= profile_value($employee['personal_email']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Residential Address</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_value($employee['address']) ?></p>
                    </div>

                </div>

            </div>

            <!-- Employment Information -->
            <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden">

                <div class="p-6 border-b border-gray-100">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <i data-lucide="briefcase-business" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h3 class="font-bold text-gray-900">Employment Information</h3>
                            <p class="text-sm text-gray-500">Employee's work details</p>
                        </div>
                    </div>
                </div>

                <div class="p-6 space-y-5">

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Employee Number</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_value($employee['employee_number']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Work Email</p>
                        <p class="text-sm font-semibold text-gray-800 break-all"><?= profile_value($employee['work_email']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Work Phone</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_value($employee['phone']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Department</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_value($employee['department_name']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Job Position</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_value($employee['position_title']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Hire Date</p>
                        <p class="text-sm font-semibold text-gray-800"><?= profile_date($employee['hire_date']) ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Employment Status</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= e(ucwords(str_replace('_', ' ', $employee['employment_status']))) ?>
                        </p>
                    </div>

                </div>

            </div>

            <!-- Payroll and Tax Settings -->
            <?php if ($canManagePayroll): ?>

                <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden xl:col-span-2">

                    <div class="p-6 border-b border-gray-100">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center">
                                <i data-lucide="calculator" class="w-5 h-5"></i>
                            </div>
                            <div>
                                <h3 class="font-bold text-gray-900">Payroll & Tax Settings</h3>
                                <p class="text-sm text-gray-500">
                                    Configure individual payroll settings or inherit company defaults.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="p-6">

                        <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 mb-6">

                            <p class="text-sm font-semibold text-blue-900">
                                Current effective settings
                            </p>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-3 text-sm">

                                <div>
                                    <p class="text-blue-700 text-xs">Tax residency</p>
                                    <p class="font-semibold text-blue-950">
                                        <?= $effectiveTaxResidency === 'resident' ? 'Tax Resident' : 'Non-Resident' ?>
                                    </p>
                                </div>

                                <div>
                                    <p class="text-blue-700 text-xs">Personal relief</p>
                                    <p class="font-semibold text-blue-950">
                                        <?= $effectiveApplyRelief ? 'Enabled' : 'Disabled' ?>
                                    </p>
                                </div>

                                <div>
                                    <p class="text-blue-700 text-xs">Relief amount</p>
                                    <p class="font-semibold text-blue-950">
                                        <?= e(number_format($effectiveReliefAmount, 2)) ?>
                                    </p>
                                </div>

                            </div>

                            <?php if ($effectiveTaxResidency === 'non_resident'): ?>
                                <p class="text-xs text-blue-800 mt-3">
                                    Personal relief is not applied to non-resident employees.
                                </p>
                            <?php endif; ?>

                        </div>

                        <form method="POST">

                            <?= csrf_field() ?>
                            <input type="hidden" name="save_payroll_settings" value="1">

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Tax residency
                                    </label>

                                    <select name="tax_residency"
                                            class="w-full border border-gray-300 rounded-xl px-4 py-3 text-sm">

                                        <option value="" <?= $taxResidencyValue === '' ? 'selected' : '' ?>>
                                            Use company default
                                        </option>

                                        <option value="resident" <?= $taxResidencyValue === 'resident' ? 'selected' : '' ?>>
                                            Tax Resident
                                        </option>

                                        <option value="non_resident" <?= $taxResidencyValue === 'non_resident' ? 'selected' : '' ?>>
                                            Non-Resident
                                        </option>

                                    </select>

                                    <p class="text-xs text-gray-500 mt-2">
                                        Company default: <?= e(ucwords(str_replace('_', ' ', $companyTaxResidency))) ?>
                                    </p>
                                </div>

                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Apply personal relief
                                    </label>

                                    <select name="apply_personal_relief"
                                            class="w-full border border-gray-300 rounded-xl px-4 py-3 text-sm">

                                        <option value="" <?= $applyReliefValue === '' ? 'selected' : '' ?>>
                                            Use company default
                                        </option>

                                        <option value="1" <?= $applyReliefValue === '1' ? 'selected' : '' ?>>
                                            Yes
                                        </option>

                                        <option value="0" <?= $applyReliefValue === '0' ? 'selected' : '' ?>>
                                            No
                                        </option>

                                    </select>

                                    <p class="text-xs text-gray-500 mt-2">
                                        Company default: <?= $companyApplyRelief ? 'Enabled' : 'Disabled' ?>
                                    </p>
                                </div>

                                <div class="md:col-span-2">
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Personal relief amount
                                    </label>

                                    <input type="number"
                                           name="personal_relief_amount"
                                           min="0"
                                           max="1000000"
                                           step="0.01"
                                           value="<?= e($reliefAmountValue) ?>"
                                           placeholder="Use company default"
                                           class="w-full md:w-1/2 border border-gray-300 rounded-xl px-4 py-3 text-sm">

                                    <p class="text-xs text-gray-500 mt-2">
                                        Leave blank to inherit the company amount of
                                        <?= e(number_format($companyReliefAmount, 2)) ?>.
                                    </p>
                                </div>

                            </div>

                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mt-8 pt-6 border-t border-gray-100">

                                <p class="text-xs text-gray-500">
                                    Empty settings inherit the company's payroll defaults.
                                </p>

                                <button type="submit"
                                        class="inline-flex items-center justify-center gap-2 px-6 py-3 bg-payvora-primary text-white rounded-xl text-sm font-semibold hover:bg-indigo-700">

                                    <i data-lucide="save" class="w-4 h-4"></i>
                                    Save Payroll Settings

                                </button>

                            </div>

                        </form>

                    </div>

                </div>

                <!-- Employee Salary Components -->
                <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden xl:col-span-2">

                    <div class="p-6 border-b border-gray-100">

                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                            <div class="flex items-center gap-3">

                                <div class="w-10 h-10 rounded-xl bg-green-50 text-green-600 flex items-center justify-center">
                                    <i data-lucide="wallet" class="w-5 h-5"></i>
                                </div>

                                <div>
                                    <h3 class="font-bold text-gray-900">Employee Salary Components</h3>
                                    <p class="text-sm text-gray-500">
                                        Assign individual allowances and non-statutory employee deductions.
                                    </p>
                                </div>

                            </div>

                            <span class="px-3 py-1.5 rounded-full bg-green-50 text-green-700 text-sm font-semibold">
                                <?= $activeComponentCount ?> Active
                            </span>

                        </div>

                    </div>

                    <div class="p-6">

                        <?php if (!$isArchived): ?>

                            <div class="bg-gray-50 border border-gray-200 rounded-xl p-5 mb-6">

                                <h4 class="font-semibold text-gray-900 mb-2">
                                    Assign a salary component
                                </h4>

                                <p class="text-xs text-gray-500 mb-4">
                                    Only non-statutory earnings and employee deductions can be assigned here.
                                    Statutory deductions and employer contributions are managed by payroll settings.
                                </p>

                                <?php if (empty($availableComponents)): ?>

                                    <p class="text-sm text-gray-600">
                                        No eligible active salary components are available.
                                        Create a non-statutory earning or employee deduction under Payroll → Salary Components first.
                                    </p>

                                <?php else: ?>

                                    <form method="POST">

                                        <?= csrf_field() ?>
                                        <input type="hidden" name="assign_component" value="1">

                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

                                            <div class="md:col-span-2">

                                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                                    Salary component
                                                </label>

                                                <select name="component_definition_id"
                                                        id="component_definition_id"
                                                        required
                                                        class="w-full border border-gray-300 rounded-xl px-4 py-3 text-sm">

                                                    <option value="">Select a component</option>

                                                    <?php foreach ($availableComponents as $component): ?>

                                                        <option
                                                            value="<?= (int) $component['id'] ?>"
                                                            data-calculation="<?= e($component['calculation_type']) ?>"
                                                            data-amount="<?= e($component['default_amount'] ?? '') ?>"
                                                            data-rate="<?= e($component['default_rate'] ?? '') ?>">

                                                            <?= e($component['component_name']) ?>
                                                            (<?= e(ucwords(str_replace('_', ' ', $component['component_type']))) ?>)

                                                        </option>

                                                    <?php endforeach; ?>

                                                </select>

                                            </div>

                                            <div id="override_amount_wrapper">

                                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                                    Override fixed amount
                                                </label>

                                                <input type="number"
                                                       name="override_amount"
                                                       id="override_amount"
                                                       min="0"
                                                       step="0.01"
                                                       placeholder="Use component default"
                                                       class="w-full border border-gray-300 rounded-xl px-4 py-3 text-sm">

                                                <p class="text-xs text-gray-500 mt-2">
                                                    Leave blank to use the component's default amount.
                                                </p>

                                            </div>

                                            <div id="override_rate_wrapper">

                                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                                    Override percentage rate
                                                </label>

                                                <input type="number"
                                                       name="override_rate"
                                                       id="override_rate"
                                                       min="0"
                                                       max="100"
                                                       step="0.0001"
                                                       placeholder="Use component default"
                                                       class="w-full border border-gray-300 rounded-xl px-4 py-3 text-sm">

                                                <p class="text-xs text-gray-500 mt-2">
                                                    Leave blank to use the component's default rate.
                                                </p>

                                            </div>

                                            <div>

                                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                                    Effective from
                                                </label>

                                                <input type="date"
                                                       name="effective_from"
                                                       required
                                                       value="<?= e(date('Y-m-d')) ?>"
                                                       class="w-full border border-gray-300 rounded-xl px-4 py-3 text-sm">

                                            </div>

                                            <div>

                                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                                    Effective to
                                                </label>

                                                <input type="date"
                                                       name="effective_to"
                                                       class="w-full border border-gray-300 rounded-xl px-4 py-3 text-sm">

                                                <p class="text-xs text-gray-500 mt-2">
                                                    Leave blank if the assignment has no end date.
                                                </p>

                                            </div>

                                        </div>

                                        <div class="mt-5">

                                            <button type="submit"
                                                    class="inline-flex items-center justify-center gap-2 px-6 py-3 bg-payvora-primary text-white rounded-xl text-sm font-semibold hover:bg-indigo-700">

                                                <i data-lucide="plus" class="w-4 h-4"></i>
                                                Assign Component

                                            </button>

                                        </div>

                                    </form>

                                <?php endif; ?>

                            </div>

                        <?php endif; ?>

                        <div class="mb-4">
                            <h4 class="font-semibold text-gray-900">
                                Assigned components
                            </h4>
                            <p class="text-sm text-gray-500 mt-1">
                                Components assigned specifically to this employee.
                            </p>
                        </div>

                        <?php if (empty($employeeComponents)): ?>

                            <div class="text-center py-10 border border-dashed border-gray-300 rounded-xl">

                                <i data-lucide="wallet" class="w-8 h-8 text-gray-400 mx-auto mb-3"></i>

                                <p class="font-semibold text-gray-700">
                                    No employee components assigned
                                </p>

                                <p class="text-sm text-gray-500 mt-1">
                                    Assign an eligible allowance or employee deduction using the form above.
                                </p>

                            </div>

                        <?php else: ?>

                            <div class="overflow-x-auto">

                                <table class="w-full text-sm text-left">

                                    <thead class="bg-gray-50 text-gray-500">
                                        <tr>
                                            <th class="px-4 py-3 font-semibold">Component</th>
                                            <th class="px-4 py-3 font-semibold">Type</th>
                                            <th class="px-4 py-3 font-semibold">Calculation</th>
                                            <th class="px-4 py-3 font-semibold">Employee Override</th>
                                            <th class="px-4 py-3 font-semibold">Effective Dates</th>
                                            <th class="px-4 py-3 font-semibold">Status</th>
                                            <th class="px-4 py-3 font-semibold">Action</th>
                                        </tr>
                                    </thead>

                                    <tbody class="divide-y divide-gray-100">

                                        <?php foreach ($employeeComponents as $component): ?>

                                            <?php
                                            $calculationValue = 'Not specified';

                                            if ($component['calculation_type'] === 'fixed') {
                                                $amount = $component['override_amount'] !== null
                                                    ? $component['override_amount']
                                                    : $component['default_amount'];

                                                $calculationValue = number_format((float) $amount, 2);
                                            } elseif ($component['calculation_type'] === 'percentage') {
                                                $rate = $component['override_rate'] !== null
                                                    ? $component['override_rate']
                                                    : $component['default_rate'];

                                                $calculationValue = number_format((float) $rate, 4) . '%';
                                            } else {
                                                $calculationValue = ucfirst($component['calculation_type']);
                                            }

                                            $hasOverride = $component['override_amount'] !== null
                                                || $component['override_rate'] !== null;

                                            $isRestrictedComponent =
                                                (int) $component['is_statutory'] === 1
                                                || !in_array(
                                                    $component['component_type'],
                                                    ['earning', 'employee_deduction'],
                                                    true
                                                );
                                            ?>

                                            <tr>

                                                <td class="px-4 py-4">

                                                    <p class="font-semibold text-gray-900">
                                                        <?= e($component['component_name']) ?>
                                                    </p>

                                                    <p class="text-xs text-gray-500 mt-1">
                                                        <?= e($component['component_code']) ?>
                                                    </p>

                                                    <?php if ((int) $component['is_taxable'] === 1): ?>
                                                        <span class="inline-block mt-2 text-xs text-blue-700 bg-blue-50 px-2 py-1 rounded">
                                                            Taxable
                                                        </span>
                                                    <?php endif; ?>

                                                    <?php if ($isRestrictedComponent): ?>
                                                        <span class="inline-block mt-2 text-xs text-orange-700 bg-orange-50 px-2 py-1 rounded">
                                                            Restricted legacy assignment
                                                        </span>
                                                    <?php endif; ?>

                                                </td>

                                                <td class="px-4 py-4 text-gray-600">
                                                    <?= e(ucwords(str_replace('_', ' ', $component['component_type']))) ?>
                                                </td>

                                                <td class="px-4 py-4 text-gray-600">
                                                    <?= e(ucfirst($component['calculation_type'])) ?>
                                                </td>

                                                <td class="px-4 py-4">

                                                    <p class="font-semibold text-gray-800">
                                                        <?= e($calculationValue) ?>
                                                    </p>

                                                    <p class="text-xs text-gray-500 mt-1">
                                                        <?= $hasOverride ? 'Employee override' : 'Component default' ?>
                                                    </p>

                                                </td>

                                                <td class="px-4 py-4 text-gray-600 whitespace-nowrap">

                                                    <p><?= profile_date($component['effective_from']) ?></p>

                                                    <p class="text-xs text-gray-500 mt-1">
                                                        To: <?= profile_date($component['effective_to']) ?>
                                                    </p>

                                                </td>

                                                <td class="px-4 py-4">

                                                    <?php if ((int) $component['is_active'] === 1): ?>

                                                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                                                            Active
                                                        </span>

                                                    <?php else: ?>

                                                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">
                                                            Inactive
                                                        </span>

                                                    <?php endif; ?>

                                                </td>

                                                <td class="px-4 py-4">

                                                    <?php if (
                                                        (int) $component['is_active'] === 1
                                                        && !$isArchived
                                                    ): ?>

                                                        <form method="POST"
                                                              onsubmit="return confirm('Deactivate this employee component assignment?');">

                                                            <?= csrf_field() ?>

                                                            <input type="hidden"
                                                                   name="deactivate_component"
                                                                   value="1">

                                                            <input type="hidden"
                                                                   name="assignment_id"
                                                                   value="<?= (int) $component['id'] ?>">

                                                            <button type="submit"
                                                                    class="text-red-600 hover:text-red-800 font-semibold text-xs">

                                                                Deactivate

                                                            </button>

                                                        </form>

                                                    <?php else: ?>

                                                        <span class="text-gray-400 text-xs">No action</span>

                                                    <?php endif; ?>

                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php endif; ?>

                        <div class="mt-5 bg-blue-50 border border-blue-100 rounded-xl p-4">

                            <p class="text-sm text-blue-900 font-semibold">
                                Important
                            </p>

                            <p class="text-xs text-blue-800 mt-1">
                                Employee-specific assignments are limited to non-statutory earnings and employee deductions.
                                Statutory deductions such as PAYE, NSSF, SHIF and AHL are calculated separately.
                                Employer contributions are also handled separately by the payroll engine.
                                Changing an assignment does not automatically recalculate an existing payroll run.
                            </p>

                        </div>

                    </div>

                </div>

            <?php endif; ?>

            <!-- Emergency Contact -->
            <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden xl:col-span-2">

                <div class="p-6 border-b border-gray-100">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-orange-50 text-orange-600 flex items-center justify-center">
                            <i data-lucide="phone" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h3 class="font-bold text-gray-900">Emergency Contact</h3>
                            <p class="text-sm text-gray-500">
                                Contact information in case of an emergency
                            </p>
                        </div>
                    </div>
                </div>

                <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Contact Name</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['emergency_contact_name']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Contact Phone</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['emergency_contact_phone']) ?>
                        </p>
                    </div>

                </div>

            </div>

        </div>

        <div class="mt-6">

            <a href="<?= e($backUrl) ?>"
               class="inline-flex items-center gap-2 text-sm font-semibold text-indigo-600 hover:text-indigo-800">

                <i data-lucide="arrow-left" class="w-4 h-4"></i>

                <?= $isEmployee ? 'Return to My Profile' : ($isArchived ? 'Return to Archived Employees' : 'Return to Employee Directory') ?>

            </a>

        </div>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const componentSelect = document.getElementById('component_definition_id');
    const amountWrapper = document.getElementById('override_amount_wrapper');
    const rateWrapper = document.getElementById('override_rate_wrapper');

    const amountInput = document.getElementById('override_amount');
    const rateInput = document.getElementById('override_rate');

    if (!componentSelect) {
        return;
    }

    function updateComponentFields() {

        const selectedOption = componentSelect.options[componentSelect.selectedIndex];
        const calculationType = selectedOption.dataset.calculation || '';

        amountWrapper.style.display = 'none';
        rateWrapper.style.display = 'none';

        amountInput.disabled = true;
        rateInput.disabled = true;

        amountInput.value = '';
        rateInput.value = '';

        if (calculationType === 'fixed') {
            amountWrapper.style.display = 'block';
            amountInput.disabled = false;
        }

        if (calculationType === 'percentage') {
            rateWrapper.style.display = 'block';
            rateInput.disabled = false;
        }
    }

    componentSelect.addEventListener('change', updateComponentFields);

    updateComponentFields();

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
