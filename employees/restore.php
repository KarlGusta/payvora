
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

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    set_flash('error', 'Invalid employee record.');
    redirect(app_url('employees/archived.php'));
}

// Fetch archived employee belonging to this company.
$stmt = $pdo->prepare("
    SELECT id, employee_number, first_name, middle_name, last_name, archived_at
    FROM employees
    WHERE id = ?
      AND company_id = ?
      AND archived_at IS NOT NULL
    LIMIT 1
");

$stmt->execute([$id, $companyId]);

$employee = $stmt->fetch();

if (!$employee) {
    set_flash('error', 'Archived employee not found.');
    redirect(app_url('employees/archived.php'));
}

// Restore employee.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $restoreStmt = $pdo->prepare("
        UPDATE employees
        SET archived_at = NULL,
            updated_at = NOW()
        WHERE id = ?
          AND company_id = ?
          AND archived_at IS NOT NULL
    ");

    $restoreStmt->execute([$id, $companyId]);

    if ($restoreStmt->rowCount() > 0) {
        set_flash('success', 'Employee restored successfully.');
    } else {
        set_flash('error', 'Employee could not be restored. Please try again.');
    }

    redirect(app_url('employees/archived.php'));
}

$fullName = trim(
    $employee['first_name'] . ' ' .
    ($employee['middle_name'] ?? '') . ' ' .
    $employee['last_name']
);

$pageTitle = 'Restore Employee';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';

?>

<main class="flex-1 min-w-0">

    <div class="p-6 lg:p-8">

        <div class="max-w-2xl mx-auto">

            <div class="mb-8">

                <h1 class="text-2xl font-bold text-gray-900">
                    Restore Employee
                </h1>

                <p class="text-sm text-gray-500 mt-1">
                    Return this employee record to the active employee directory.
                </p>

            </div>

            <div class="bg-white rounded-xl border border-gray-200 p-6">

                <div class="mb-6">

                    <div class="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center mb-4">

                        <i data-lucide="rotate-ccw" class="w-6 h-6 text-green-600"></i>

                    </div>

                    <h2 class="text-lg font-bold text-gray-900 mb-2">
                        Confirm Employee Restoration
                    </h2>

                    <p class="text-sm text-gray-600">
                        You are about to restore this employee. Their record will become visible again in the normal employee directory.
                    </p>

                </div>

                <div class="bg-gray-50 rounded-lg p-5 mb-6">

                    <div class="mb-4">

                        <p class="text-xs text-gray-500 uppercase font-semibold">
                            Employee Name
                        </p>

                        <p class="text-base font-semibold text-gray-900 mt-1">
                            <?= e($fullName) ?>
                        </p>

                    </div>

                    <div>

                        <p class="text-xs text-gray-500 uppercase font-semibold">
                            Employee Number
                        </p>

                        <p class="text-sm text-gray-800 mt-1">
                            <?= e($employee['employee_number']) ?>
                        </p>

                    </div>

                </div>

                <div class="flex flex-col sm:flex-row gap-3">

                    <form method="POST" class="flex-1">

                        <?= csrf_field() ?>

                        <button
                            type="submit"
                            class="w-full px-5 py-3 bg-green-600 text-white rounded-lg text-sm font-semibold hover:bg-green-700"
                        >
                            Confirm Restore
                        </button>

                    </form>

                    <a
                        href="<?= app_url('employees/archived.php') ?>"
                        class="flex-1 px-5 py-3 border border-gray-300 text-gray-700 rounded-lg text-sm font-semibold hover:bg-gray-50 text-center"
                    >
                        Cancel
                    </a>

                </div>

            </div>

        </div>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
