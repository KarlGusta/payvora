
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role(['company_admin', 'hr_manager']);

$user = current_user();
$companyId = (int) $user['company_id'];

$employeeId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$employeeId || $employeeId < 1) {
    set_flash('error', 'Invalid employee selected.');
    redirect(app_url('employees/index.php'));
}

// Get employee belonging to this company.
$stmt = $pdo->prepare("
    SELECT id, employee_number, first_name, middle_name,
           last_name, employment_status, archived_at
    FROM employees
    WHERE id = ?
      AND company_id = ?
    LIMIT 1
");

$stmt->execute([$employeeId, $companyId]);
$employee = $stmt->fetch();

if (!$employee) {
    set_flash('error', 'Employee not found.');
    redirect(app_url('employees/index.php'));
}

// Prevent changing the status of archived employees.
if (!empty($employee['archived_at'])) {
    set_flash('error', 'Archived employees cannot have their status changed. Restore the employee first.');
    redirect(app_url('employees/view.php?id=' . $employeeId));
}

$allowedStatuses = [
    'active' => 'Active',
    'on_leave' => 'On Leave',
    'resigned' => 'Resigned',
    'terminated' => 'Terminated'
];

$errors = [];
$selectedStatus = $employee['employment_status'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $selectedStatus = $_POST['employment_status'] ?? '';

    if (!array_key_exists($selectedStatus, $allowedStatuses)) {
        $errors[] = 'Please select a valid employment status.';
    }

    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                UPDATE employees
                SET employment_status = ?,
                    updated_at = NOW()
                WHERE id = ?
                  AND company_id = ?
                  AND archived_at IS NULL
            ");

            $stmt->execute([
                $selectedStatus,
                $employeeId,
                $companyId
            ]);

            if ($stmt->rowCount() > 0) {
                set_flash('success', 'Employee status updated successfully.');
            } else {
                // The employee may have been archived before this update.
                set_flash('error', 'Employee status was not changed. The employee may have been archived.');
            }

            redirect(app_url('employees/view.php?id=' . $employeeId));

        } catch (PDOException $e) {

            error_log($e->getMessage());
            $errors[] = 'Unable to update employee status. Please try again.';
        }
    }
}

$pageTitle = 'Change Employee Status';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';

?>

<main class="flex-1 p-6 lg:p-8">

    <div class="max-w-3xl mx-auto">

        <div class="mb-6">
            <a href="<?= app_url('employees/view.php?id=' . $employeeId) ?>"
               class="text-sm text-indigo-600 hover:text-indigo-800 font-medium">
                Back to Employee Profile
            </a>
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 lg:p-8">

            <div class="mb-6">
                <h1 class="text-2xl font-bold text-gray-900">
                    Change Employee Status
                </h1>

                <p class="text-sm text-gray-500 mt-2">
                    Update the employment status of this employee.
                </p>
            </div>

            <div class="bg-gray-50 rounded-xl p-5 mb-6">

                <h2 class="font-semibold text-gray-900">
                    <?= e($employee['first_name'] . ' ' .
                        ($employee['middle_name'] ? $employee['middle_name'] . ' ' : '') .
                        $employee['last_name']) ?>
                </h2>

                <p class="text-sm text-gray-500 mt-1">
                    Employee Number: <?= e($employee['employee_number']) ?>
                </p>

                <p class="text-sm text-gray-500 mt-1">
                    Current Status:
                    <span class="font-semibold text-gray-800">
                        <?= e($allowedStatuses[$employee['employment_status']] ?? $employee['employment_status']) ?>
                    </span>
                </p>

            </div>

            <?php if (!empty($errors)): ?>
                <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-4 mb-6">
                    <ul class="list-disc list-inside text-sm space-y-1">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST">

                <?= csrf_field() ?>

                <div class="mb-6">

                    <label for="employment_status"
                           class="block text-sm font-medium text-gray-700 mb-2">
                        New Employment Status
                    </label>

                    <select
                        name="employment_status"
                        id="employment_status"
                        required
                        class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                    >

                        <?php foreach ($allowedStatuses as $value => $label): ?>

                            <option
                                value="<?= e($value) ?>"
                                <?= $selectedStatus === $value ? 'selected' : '' ?>
                            >
                                <?= e($label) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="flex flex-col sm:flex-row gap-3">

                    <button
                        type="submit"
                        class="px-6 py-3 bg-indigo-600 text-white rounded-lg font-semibold hover:bg-indigo-700 transition"
                    >
                        Save Changes
                    </button>

                    <a
                        href="<?= app_url('employees/view.php?id=' . $employeeId) ?>"
                        class="px-6 py-3 bg-gray-100 text-gray-700 rounded-lg font-semibold text-center hover:bg-gray-200 transition"
                    >
                        Cancel
                    </a>

                </div>

            </form>

        </div>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
