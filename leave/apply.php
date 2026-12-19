
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Apply for Leave';

$errors = [];

$employeeId = '';
$leaveTypeId = '';
$startDate = '';
$endDate = '';
$reason = '';

// CSRF protection.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// Fetch employees belonging to this company.
$employeeStmt = $pdo->prepare("
    SELECT
        id,
        employee_number,
        first_name,
        middle_name,
        last_name
    FROM employees
    WHERE company_id = ?
      AND archived_at IS NULL
      AND employment_status = 'active'
    ORDER BY first_name ASC, last_name ASC
");

$employeeStmt->execute([$companyId]);
$employees = $employeeStmt->fetchAll();

// Fetch active leave types.
$leaveTypeStmt = $pdo->prepare("
    SELECT
        id,
        name,
        code,
        days_per_year,
        is_paid
    FROM leave_types
    WHERE company_id = ?
      AND is_active = 1
    ORDER BY name ASC
");

$leaveTypeStmt->execute([$companyId]);
$leaveTypes = $leaveTypeStmt->fetchAll();

/**
 * Calculate working days, excluding Saturdays and Sundays.
 */
function calculate_leave_working_days(string $startDate, string $endDate): int
{
    $start = new DateTimeImmutable($startDate);
    $end = new DateTimeImmutable($endDate);

    $days = 0;

    for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {
        $dayOfWeek = (int) $date->format('N');

        if ($dayOfWeek >= 1 && $dayOfWeek <= 5) {
            $days++;
        }
    }

    return $days;
}

// Process application.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $employeeId = trim($_POST['employee_id'] ?? '');
    $leaveTypeId = trim($_POST['leave_type_id'] ?? '');
    $startDate = trim($_POST['start_date'] ?? '');
    $endDate = trim($_POST['end_date'] ?? '');
    $reason = trim($_POST['reason'] ?? '');

    // Verify CSRF token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $submittedToken)) {
        $errors[] = 'Your session has expired. Please refresh the page and try again.';
    }

    // Validate employee.
    if ($employeeId === '' || !ctype_digit($employeeId)) {
        $errors[] = 'Please select an employee.';
    }

    // Validate leave type.
    if ($leaveTypeId === '' || !ctype_digit($leaveTypeId)) {
        $errors[] = 'Please select a leave type.';
    }

    // Validate dates.
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate);

    $validStartDate = $start && $start->format('Y-m-d') === $startDate;
    $validEndDate = $end && $end->format('Y-m-d') === $endDate;

    if (!$validStartDate) {
        $errors[] = 'Please enter a valid start date.';
    }

    if (!$validEndDate) {
        $errors[] = 'Please enter a valid end date.';
    }

    if ($validStartDate && $validEndDate) {

        if ($end < $start) {
            $errors[] = 'The end date cannot be earlier than the start date.';
        }

        if ($start < new DateTimeImmutable('today')) {
            $errors[] = 'Leave applications cannot start in the past.';
        }
    }

    if (empty($errors)) {

        $employeeId = (int) $employeeId;
        $leaveTypeId = (int) $leaveTypeId;

        // Confirm employee belongs to this company and is active.
        $checkEmployee = $pdo->prepare("
            SELECT id
            FROM employees
            WHERE id = ?
              AND company_id = ?
              AND archived_at IS NULL
              AND employment_status = 'active'
            LIMIT 1
        ");

        $checkEmployee->execute([$employeeId, $companyId]);

        if (!$checkEmployee->fetch()) {
            $errors[] = 'The selected employee is not available.';
        }

        // Confirm leave type belongs to this company and is active.
        $checkLeaveType = $pdo->prepare("
            SELECT id
            FROM leave_types
            WHERE id = ?
              AND company_id = ?
              AND is_active = 1
            LIMIT 1
        ");

        $checkLeaveType->execute([$leaveTypeId, $companyId]);

        if (!$checkLeaveType->fetch()) {
            $errors[] = 'The selected leave type is not available.';
        }
    }

    if (empty($errors)) {

        $totalDays = calculate_leave_working_days($startDate, $endDate);

        if ($totalDays <= 0) {
            $errors[] = 'The selected dates contain no working days. Please choose different dates.';
        }
    }

    // Check overlapping pending or approved applications.
    if (empty($errors)) {

        $overlapStmt = $pdo->prepare("
            SELECT id
            FROM leave_requests
            WHERE company_id = ?
              AND employee_id = ?
              AND status IN ('pending', 'approved')
              AND start_date <= ?
              AND end_date >= ?
            LIMIT 1
        ");

        $overlapStmt->execute([
            $companyId,
            $employeeId,
            $endDate,
            $startDate
        ]);

        if ($overlapStmt->fetch()) {
            $errors[] = 'This employee already has a pending or approved leave application covering some of these dates.';
        }
    }

    // Save application.
    if (empty($errors)) {

        try {

            $insertStmt = $pdo->prepare("
                INSERT INTO leave_requests (
                    company_id,
                    employee_id,
                    leave_type_id,
                    start_date,
                    end_date,
                    total_days,
                    reason,
                    status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
            ");

            $insertStmt->execute([
                $companyId,
                $employeeId,
                $leaveTypeId,
                $startDate,
                $endDate,
                $totalDays,
                $reason !== '' ? $reason : null
            ]);

            unset($_SESSION['csrf_token']);

            set_flash('success', 'Leave application submitted successfully.');

            redirect(app_url('leave/index.php'));

        } catch (PDOException $e) {

            $errors[] = 'Unable to submit the leave application. Please try again.';

        }
    }
}

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-6 lg:p-8">

        <div class="max-w-4xl mx-auto">

            <!-- Heading -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">

                <div>
                    <h1 class="text-2xl font-bold text-gray-900">
                        Apply for Leave
                    </h1>

                    <p class="text-sm text-gray-500 mt-1">
                        Submit a leave application on behalf of an employee.
                    </p>
                </div>

                <a
                    href="<?= e(app_url('leave/index.php')) ?>"
                    class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl border border-gray-200 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50"
                >
                    Back to Leave Management
                </a>

            </div>

            <!-- Errors -->
            <?php if (!empty($errors)): ?>

                <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4">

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

            <?php if (empty($employees) || empty($leaveTypes)): ?>

                <div class="bg-white rounded-2xl border border-gray-100 p-8 text-center">

                    <div class="w-12 h-12 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center mx-auto mb-4">
                        <i data-lucide="info" class="w-6 h-6"></i>
                    </div>

                    <h2 class="text-lg font-bold text-gray-900">
                        Cannot submit an application yet
                    </h2>

                    <p class="text-sm text-gray-500 mt-2">

                        <?php if (empty($employees)): ?>
                            You need at least one active employee before submitting a leave application.
                        <?php endif; ?>

                        <?php if (empty($leaveTypes)): ?>
                            You need at least one active leave type before submitting a leave application.
                        <?php endif; ?>

                    </p>

                </div>

            <?php else: ?>

                <form method="POST" class="bg-white border border-gray-100 rounded-2xl shadow-sm">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >

                    <!-- Employee and leave type -->
                    <div class="p-6 border-b border-gray-100">

                        <h2 class="text-lg font-bold text-gray-900">
                            Application Details
                        </h2>

                        <p class="text-sm text-gray-500 mt-1">
                            Select the employee and type of leave.
                        </p>

                    </div>

                    <div class="p-6 space-y-6">

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                            <!-- Employee -->
                            <div>

                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Employee *
                                </label>

                                <select
                                    name="employee_id"
                                    required
                                    class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                >

                                    <option value="">
                                        Select employee
                                    </option>

                                    <?php foreach ($employees as $employee): ?>

                                        <?php
                                            $fullName = trim(
                                                $employee['first_name'] . ' ' .
                                                ($employee['middle_name'] ?? '') . ' ' .
                                                $employee['last_name']
                                            );
                                        ?>

                                        <option
                                            value="<?= (int) $employee['id'] ?>"
                                            <?= (string) $employeeId === (string) $employee['id'] ? 'selected' : '' ?>
                                        >
                                            <?= e($fullName) ?> (<?= e($employee['employee_number']) ?>)
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <!-- Leave type -->
                            <div>

                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Leave Type *
                                </label>

                                <select
                                    name="leave_type_id"
                                    required
                                    class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                >

                                    <option value="">
                                        Select leave type
                                    </option>

                                    <?php foreach ($leaveTypes as $leaveType): ?>

                                        <option
                                            value="<?= (int) $leaveType['id'] ?>"
                                            <?= (string) $leaveTypeId === (string) $leaveType['id'] ? 'selected' : '' ?>
                                        >
                                            <?= e($leaveType['name']) ?>
                                            (<?= e($leaveType['code']) ?>)
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                        </div>

                        <!-- Dates -->
                        <div class="border-t border-gray-100 pt-6">

                            <h2 class="text-lg font-bold text-gray-900">
                                Leave Period
                            </h2>

                            <p class="text-sm text-gray-500 mt-1 mb-5">
                                Select the first and last day of the requested leave.
                            </p>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                                <div>

                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        Start Date *
                                    </label>

                                    <input
                                        type="date"
                                        name="start_date"
                                        value="<?= e($startDate) ?>"
                                        min="<?= date('Y-m-d') ?>"
                                        required
                                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                    >

                                </div>

                                <div>

                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        End Date *
                                    </label>

                                    <input
                                        type="date"
                                        name="end_date"
                                        value="<?= e($endDate) ?>"
                                        min="<?= date('Y-m-d') ?>"
                                        required
                                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                    >

                                </div>

                            </div>

                            <p class="text-xs text-gray-500 mt-3">
                                Working days are calculated automatically, excluding Saturdays and Sundays. Public holidays are not yet excluded.
                            </p>

                        </div>

                        <!-- Reason -->
                        <div class="border-t border-gray-100 pt-6">

                            <h2 class="text-lg font-bold text-gray-900">
                                Reason for Leave
                            </h2>

                            <p class="text-sm text-gray-500 mt-1 mb-5">
                                Provide a brief explanation for the application.
                            </p>

                            <textarea
                                name="reason"
                                rows="4"
                                placeholder="Enter the reason for requesting leave..."
                                class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            ><?= e($reason) ?></textarea>

                        </div>

                        <!-- Information -->
                        <div class="rounded-xl bg-indigo-50 border border-indigo-100 p-4 flex gap-3">

                            <i data-lucide="info" class="w-5 h-5 text-indigo-600 shrink-0 mt-0.5"></i>

                            <p class="text-sm text-indigo-800">
                                Applications are submitted with Pending status. An authorised reviewer must approve or reject the application.
                            </p>

                        </div>

                    </div>

                    <!-- Actions -->
                    <div class="px-6 py-5 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex flex-col sm:flex-row justify-end gap-3">

                        <a
                            href="<?= e(app_url('leave/index.php')) ?>"
                            class="px-5 py-3 rounded-xl border border-gray-200 bg-white text-sm font-semibold text-gray-700 text-center hover:bg-gray-50"
                        >
                            Cancel
                        </a>

                        <button
                            type="submit"
                            class="px-5 py-3 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
                        >
                            Submit Application
                        </button>

                    </div>

                </form>

            <?php endif; ?>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
