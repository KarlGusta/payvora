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

if (!$employeeId) {
    set_flash('error', 'Invalid employee selected.');
    redirect(app_url('employees/index.php'));
}

// Fetch employee.

$stmt = $pdo->prepare("
    SELECT
        id,
        employee_number,
        first_name,
        middle_name,
        last_name,
        employment_status,
        archived_at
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

if ($employee['archived_at'] !== null) {
    set_flash('error', 'This employee has already been archived.');
    redirect(app_url('employees/index.php'));
}

$fullName = trim(
    $employee['first_name'] . ' ' .
    ($employee['middle_name'] ? $employee['middle_name'] . ' ' : '') .
    $employee['last_name']
);

$errors = [];

// Process archive request.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    try {

        $stmt = $pdo->prepare("
            UPDATE employees
            SET archived_at = NOW(),
                updated_at = NOW()
            WHERE id = ?
              AND company_id = ?
              AND archived_at IS NULL
        ");

        $stmt->execute([
            $employeeId,
            $companyId
        ]);

        if ($stmt->rowCount() === 1) {

            set_flash(
                'success',
                'Employee archived successfully.'
            );

            redirect(app_url('employees/index.php'));

        }

        $errors[] = 'The employee could not be archived. Please try again.';

    } catch (PDOException $e) {

        error_log($e->getMessage());

        $errors[] = 'An error occurred while archiving the employee.';
    }
}

$pageTitle = 'Archive Employee';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';

?>

<main class="flex-1 p-6 lg:p-8">

    <div class="max-w-2xl mx-auto">

        <div class="mb-6">

            <a
                href="<?= app_url('employees/view.php?id=' . $employeeId) ?>"
                class="text-sm text-indigo-600 hover:text-indigo-800 font-medium"
            >
                Back to Employee Profile
            </a>

        </div>

        <div class="bg-white border border-gray-200 rounded-2xl shadow-sm p-6 lg:p-8">

            <div class="w-14 h-14 rounded-full bg-red-50 flex items-center justify-center mb-5">

                <i data-lucide="archive" class="w-7 h-7 text-red-600"></i>

            </div>

            <h1 class="text-2xl font-bold text-gray-900">
                Archive Employee
            </h1>

            <p class="text-gray-500 mt-2">
                You are about to archive this employee's record.
            </p>

            <div class="bg-gray-50 border border-gray-200 rounded-xl p-5 mt-6">

                <h2 class="font-semibold text-gray-900">
                    <?= e($fullName) ?>
                </h2>

                <p class="text-sm text-gray-500 mt-2">
                    Employee Number: <?= e($employee['employee_number']) ?>
                </p>

                <p class="text-sm text-gray-500 mt-1">
                    Employment Status:
                    <?= e(ucwords(str_replace('_', ' ', $employee['employment_status']))) ?>
                </p>

            </div>

            <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mt-6">

                <p class="text-sm text-amber-800 font-medium">
                    Important
                </p>

                <p class="text-sm text-amber-700 mt-1">
                    Archiving removes this employee from the normal directory.
                    The employee's database record will be preserved and can
                    be restored later.
                </p>

            </div>

            <?php if (!empty($errors)): ?>

                <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-4 mt-6">

                    <?php foreach ($errors as $error): ?>

                        <p class="text-sm">
                            <?= e($error) ?>
                        </p>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <form method="POST" class="mt-8">

                <?= csrf_field() ?>

                <div class="flex flex-col sm:flex-row gap-3">

                    <button
                        type="submit"
                        class="px-6 py-3 bg-red-600 hover:bg-red-700 text-white rounded-lg font-semibold transition"
                    >
                        Confirm Archive
                    </button>

                    <a
                        href="<?= app_url('employees/view.php?id=' . $employeeId) ?>"
                        class="px-6 py-3 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-semibold text-center transition"
                    >
                        Cancel
                    </a>

                </div>

            </form>

        </div>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>