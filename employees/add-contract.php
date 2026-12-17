
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

$user = current_user();
$userId = (int) ($user['id'] ?? 0);

if ($userId <= 0) {
    set_flash('error', 'Unable to identify your account. Please log in again.');
    redirect(app_url('login.php'));
}

// Retrieve the latest company ID directly from the database.
$stmt = $pdo->prepare("
    SELECT company_id
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$userId]);
$userRecord = $stmt->fetch(PDO::FETCH_ASSOC);

$companyId = (int) ($userRecord['company_id'] ?? 0);

if ($companyId <= 0) {
    set_flash('error', 'Your account is not linked to a company.');
    redirect(app_url('dashboard.php'));
}

$pageTitle = 'Add Employment Contract';

$errors = [];

$employeeId = (int) ($_POST['employee_id'] ?? 0);
$contractType = $_POST['contract_type'] ?? 'permanent';
$basicSalary = trim($_POST['basic_salary'] ?? '');
$currencyCode = strtoupper(trim($_POST['currency_code'] ?? 'KES'));
$payFrequency = $_POST['pay_frequency'] ?? 'monthly';
$startDate = $_POST['start_date'] ?? date('Y-m-d');
$endDate = $_POST['end_date'] ?? '';
$contractStatus = $_POST['status'] ?? 'active';

$contractTypes = [
    'permanent',
    'fixed_term',
    'part_time',
    'contract',
    'internship',
    'casual'
];

$payFrequencies = [
    'hourly',
    'weekly',
    'biweekly',
    'monthly',
    'annually'
];

$contractStatuses = [
    'active',
    'expired',
    'terminated'
];

// Load eligible employees.
$stmt = $pdo->prepare("
    SELECT
        id,
        employee_number,
        first_name,
        middle_name,
        last_name,
        employment_status
    FROM employees
    WHERE company_id = :company_id
      AND archived_at IS NULL
      AND employment_status IN ('active', 'on_leave')
    ORDER BY first_name ASC, last_name ASC
");

$stmt->execute([
    ':company_id' => $companyId
]);

$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Process contract submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    // Validate employee.
    if ($employeeId <= 0) {

        $errors[] = 'Please select an employee.';

    } else {

        $stmt = $pdo->prepare("
            SELECT id
            FROM employees
            WHERE id = ?
              AND company_id = ?
              AND archived_at IS NULL
              AND employment_status IN ('active', 'on_leave')
            LIMIT 1
        ");

        $stmt->execute([
            $employeeId,
            $companyId
        ]);

        if (!$stmt->fetch()) {
            $errors[] = 'The selected employee is not available.';
        }
    }

    // Validate contract type.
    if (!in_array($contractType, $contractTypes, true)) {
        $errors[] = 'Please select a valid contract type.';
    }

    // Validate salary.
    if (
        $basicSalary === '' ||
        !is_numeric($basicSalary) ||
        (float) $basicSalary <= 0
    ) {
        $errors[] = 'Enter a valid basic salary greater than zero.';
    }

    // Validate currency.
    if (!preg_match('/^[A-Z]{3}$/', $currencyCode)) {
        $errors[] = 'Enter a valid three-letter currency code, for example KES.';
    }

    // Validate pay frequency.
    if (!in_array($payFrequency, $payFrequencies, true)) {
        $errors[] = 'Please select a valid pay frequency.';
    }

    // Validate start date.
    $startDateObject = DateTime::createFromFormat('!Y-m-d', $startDate);

    if (
        !$startDateObject ||
        $startDateObject->format('Y-m-d') !== $startDate
    ) {
        $errors[] = 'Enter a valid contract start date.';
    }

    // Validate end date.
    if ($endDate !== '') {

        $endDateObject = DateTime::createFromFormat('!Y-m-d', $endDate);

        if (
            !$endDateObject ||
            $endDateObject->format('Y-m-d') !== $endDate
        ) {
            $errors[] = 'Enter a valid contract end date.';

        } elseif (
            $startDateObject &&
            $endDateObject < $startDateObject
        ) {
            $errors[] = 'The contract end date cannot be earlier than the start date.';
        }
    }

    // Validate contract status.
    if (!in_array($contractStatus, $contractStatuses, true)) {
        $errors[] = 'Please select a valid contract status.';
    }

    // Check for overlapping active contracts.
    if (
        empty($errors) &&
        $contractStatus === 'active'
    ) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM employment_contracts
            WHERE company_id = ?
              AND employee_id = ?
              AND status = 'active'
              AND (
                    end_date IS NULL
                    OR end_date >= ?
              )
              AND (
                    ? IS NULL
                    OR start_date <= ?
              )
            LIMIT 1
        ");

        $newEndDate = $endDate !== '' ? $endDate : null;

        $stmt->execute([
            $companyId,
            $employeeId,
            $startDate,
            $newEndDate,
            $newEndDate
        ]);

        if ($stmt->fetch()) {
            $errors[] = 'This employee already has an active contract covering the selected dates. Review the existing contract first.';
        }
    }

    // Save contract.
    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO employment_contracts (
                    company_id,
                    employee_id,
                    contract_type,
                    basic_salary,
                    currency_code,
                    pay_frequency,
                    start_date,
                    end_date,
                    status
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?
                )
            ");

            $stmt->execute([
                $companyId,
                $employeeId,
                $contractType,
                $basicSalary,
                $currencyCode,
                $payFrequency,
                $startDate,
                $endDate !== '' ? $endDate : null,
                $contractStatus
            ]);

            set_flash(
                'success',
                'Employment contract created successfully.'
            );

            redirect(app_url('employees/contracts.php'));

        } catch (PDOException $e) {

            if (APP_DEBUG) {
                $errors[] = 'Database error: ' . $e->getMessage();
            } else {
                $errors[] = 'Unable to create the employment contract. Please try again.';
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';

?>

<main class="flex-1 p-6 lg:p-8">

    <div class="max-w-4xl mx-auto">

        <!-- Page heading -->
        <div class="mb-8">

            <a
                href="<?= e(app_url('employees/contracts.php')) ?>"
                class="text-sm text-indigo-600 hover:text-indigo-800 font-medium"
            >
                &larr; Back to Employment Contracts
            </a>

            <h1 class="text-2xl font-bold text-gray-900 mt-4">
                Add Employment Contract
            </h1>

            <p class="text-sm text-gray-500 mt-1">
                Create an employment agreement and define the employee's salary and terms.
            </p>

        </div>

        <!-- Errors -->
        <?php if (!empty($errors)): ?>

            <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">

                <p class="font-semibold text-red-800 mb-2">
                    Please correct the following:
                </p>

                <ul class="list-disc pl-5 text-sm text-red-700 space-y-1">

                    <?php foreach ($errors as $error): ?>

                        <li><?= e($error) ?></li>

                    <?php endforeach; ?>

                </ul>

            </div>

        <?php endif; ?>

        <!-- Employee loading diagnostic -->
        <?php if (empty($employees)): ?>

            <div class="bg-white border border-red-200 rounded-xl p-8">

                <h2 class="text-lg font-semibold text-red-700">
                    No eligible employees found
                </h2>

                <p class="text-sm text-gray-600 mt-2">
                    Payvora could not retrieve any eligible employees for your company.
                </p>

                <?php if (APP_DEBUG): ?>

                    <div class="mt-5 p-4 bg-gray-50 rounded-lg text-sm space-y-2">

                        <p>
                            <strong>Diagnostic information</strong>
                        </p>

                        <p>
                            Logged-in User ID:
                            <?= (int) $userId ?>
                        </p>

                        <p>
                            Company ID:
                            <?= (int) $companyId ?>
                        </p>

                        <p>
                            Employees retrieved:
                            <?= count($employees) ?>
                        </p>

                    </div>

                <?php endif; ?>

                <a
                    href="<?= e(app_url('employees/index.php')) ?>"
                    class="inline-flex mt-5 px-5 py-3 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700"
                >
                    View Employees
                </a>

            </div>

        <?php else: ?>

            <form method="POST" action="" class="space-y-6">

                <?= csrf_field() ?>

                <!-- Employee information -->
                <div class="bg-white border border-gray-200 rounded-xl p-6">

                    <h2 class="text-lg font-semibold text-gray-900">
                        Employee Information
                    </h2>

                    <p class="text-sm text-gray-500 mt-1 mb-6">
                        Select the employee receiving this contract.
                    </p>

                    <div>

                        <label
                            for="employee_id"
                            class="block text-sm font-medium text-gray-700 mb-2"
                        >
                            Employee <span class="text-red-500">*</span>
                        </label>

                        <select
                            name="employee_id"
                            id="employee_id"
                            required
                            class="w-full border border-gray-300 rounded-lg px-4 py-3 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                        >

                            <option value="">
                                Select employee
                            </option>

                            <?php foreach ($employees as $employee): ?>

                                <?php
                                    $name = trim(
                                        $employee['first_name'] . ' ' .
                                        ($employee['middle_name'] ?? '') . ' ' .
                                        $employee['last_name']
                                    );
                                ?>

                                <option
                                    value="<?= (int) $employee['id'] ?>"
                                    <?= $employeeId === (int) $employee['id'] ? 'selected' : '' ?>
                                >
                                    <?= e($name) ?>
                                    (<?= e($employee['employee_number']) ?>),
                                    <?= e(ucwords(str_replace('_', ' ', $employee['employment_status']))) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <p class="text-xs text-gray-500 mt-2">
                            Active employees and employees on leave can receive contracts.
                        </p>

                    </div>

                </div>

                <!-- Contract details -->
                <div class="bg-white border border-gray-200 rounded-xl p-6">

                    <h2 class="text-lg font-semibold text-gray-900">
                        Contract Details
                    </h2>

                    <p class="text-sm text-gray-500 mt-1 mb-6">
                        Define the type and duration of employment.
                    </p>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

                        <div>

                            <label
                                for="contract_type"
                                class="block text-sm font-medium text-gray-700 mb-2"
                            >
                                Contract Type <span class="text-red-500">*</span>
                            </label>

                            <select
                                name="contract_type"
                                id="contract_type"
                                required
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            >

                                <option value="permanent" <?= $contractType === 'permanent' ? 'selected' : '' ?>>
                                    Permanent
                                </option>

                                <option value="fixed_term" <?= $contractType === 'fixed_term' ? 'selected' : '' ?>>
                                    Fixed Term
                                </option>

                                <option value="part_time" <?= $contractType === 'part_time' ? 'selected' : '' ?>>
                                    Part Time
                                </option>

                                <option value="contract" <?= $contractType === 'contract' ? 'selected' : '' ?>>
                                    Contract
                                </option>

                                <option value="internship" <?= $contractType === 'internship' ? 'selected' : '' ?>>
                                    Internship
                                </option>

                                <option value="casual" <?= $contractType === 'casual' ? 'selected' : '' ?>>
                                    Casual
                                </option>

                            </select>

                        </div>

                        <div>

                            <label
                                for="status"
                                class="block text-sm font-medium text-gray-700 mb-2"
                            >
                                Contract Status <span class="text-red-500">*</span>
                            </label>

                            <select
                                name="status"
                                id="status"
                                required
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            >

                                <option value="active" <?= $contractStatus === 'active' ? 'selected' : '' ?>>
                                    Active
                                </option>

                                <option value="expired" <?= $contractStatus === 'expired' ? 'selected' : '' ?>>
                                    Expired
                                </option>

                                <option value="terminated" <?= $contractStatus === 'terminated' ? 'selected' : '' ?>>
                                    Terminated
                                </option>

                            </select>

                        </div>

                        <div>

                            <label
                                for="start_date"
                                class="block text-sm font-medium text-gray-700 mb-2"
                            >
                                Start Date <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="date"
                                name="start_date"
                                id="start_date"
                                value="<?= e($startDate) ?>"
                                required
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            >

                        </div>

                        <div>

                            <label
                                for="end_date"
                                class="block text-sm font-medium text-gray-700 mb-2"
                            >
                                End Date
                            </label>

                            <input
                                type="date"
                                name="end_date"
                                id="end_date"
                                value="<?= e($endDate) ?>"
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            >

                            <p class="text-xs text-gray-500 mt-1">
                                Leave blank for contracts without a fixed end date.
                            </p>

                        </div>

                    </div>

                </div>

                <!-- Salary details -->
                <div class="bg-white border border-gray-200 rounded-xl p-6">

                    <h2 class="text-lg font-semibold text-gray-900">
                        Salary and Payment
                    </h2>

                    <p class="text-sm text-gray-500 mt-1 mb-6">
                        Enter the agreed basic salary and payment frequency.
                    </p>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

                        <div>

                            <label
                                for="basic_salary"
                                class="block text-sm font-medium text-gray-700 mb-2"
                            >
                                Basic Salary <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="number"
                                name="basic_salary"
                                id="basic_salary"
                                min="0.01"
                                step="0.01"
                                value="<?= e($basicSalary) ?>"
                                placeholder="e.g. 50000"
                                required
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            >

                        </div>

                        <div>

                            <label
                                for="currency_code"
                                class="block text-sm font-medium text-gray-700 mb-2"
                            >
                                Currency <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="text"
                                name="currency_code"
                                id="currency_code"
                                value="<?= e($currencyCode) ?>"
                                maxlength="3"
                                minlength="3"
                                pattern="[A-Za-z]{3}"
                                placeholder="KES"
                                required
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 text-sm uppercase focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            >

                            <p class="text-xs text-gray-500 mt-1">
                                Use a three-letter currency code, such as KES, USD or GBP.
                            </p>

                        </div>

                        <div>

                            <label
                                for="pay_frequency"
                                class="block text-sm font-medium text-gray-700 mb-2"
                            >
                                Pay Frequency <span class="text-red-500">*</span>
                            </label>

                            <select
                                name="pay_frequency"
                                id="pay_frequency"
                                required
                                class="w-full border border-gray-300 rounded-lg px-4 py-3 text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none"
                            >

                                <option value="monthly" <?= $payFrequency === 'monthly' ? 'selected' : '' ?>>
                                    Monthly
                                </option>

                                <option value="weekly" <?= $payFrequency === 'weekly' ? 'selected' : '' ?>>
                                    Weekly
                                </option>

                                <option value="biweekly" <?= $payFrequency === 'biweekly' ? 'selected' : '' ?>>
                                    Biweekly
                                </option>

                                <option value="hourly" <?= $payFrequency === 'hourly' ? 'selected' : '' ?>>
                                    Hourly
                                </option>

                                <option value="annually" <?= $payFrequency === 'annually' ? 'selected' : '' ?>>
                                    Annually
                                </option>

                            </select>

                        </div>

                    </div>

                </div>

                <!-- Actions -->
                <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-3">

                    <a
                        href="<?= e(app_url('employees/contracts.php')) ?>"
                        class="px-6 py-3 text-center text-sm font-semibold text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50"
                    >
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="px-6 py-3 text-sm font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700"
                    >
                        Create Contract
                    </button>

                </div>

            </form>

        <?php endif; ?>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
