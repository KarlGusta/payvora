
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Employee Profile';

$canManageEmployees = has_role(['company_admin', 'hr_manager']);

$employeeId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$employeeId || $employeeId < 1) {
    set_flash('error', 'Invalid employee selected.');
    redirect(app_url('employees/index.php'));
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
    set_flash('error', 'Employee not found.');
    redirect(app_url('employees/index.php'));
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

$backUrl = $isArchived
    ? app_url('employees/archived.php')
    : app_url('employees/index.php');

?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-6 lg:p-8">

        <!-- Page Header -->
        <div class="mb-8">

            <a href="<?= $backUrl ?>"
               class="inline-flex items-center gap-2 text-sm text-gray-500 hover:text-indigo-600 mb-4">

                <i data-lucide="arrow-left" class="w-4 h-4"></i>

                <?= $isArchived ? 'Back to Archived Employees' : 'Back to Employees' ?>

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

                            <a href="<?= app_url('employees/restore.php?id=' . $employeeId) ?>"
                               class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-green-600 text-white rounded-xl text-sm font-semibold hover:bg-green-700 transition">

                                <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                                Restore Employee

                            </a>

                        <?php else: ?>

                            <a href="<?= app_url('employees/edit.php?id=' . $employeeId) ?>"
                               class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-payvora-primary text-white rounded-xl text-sm font-semibold hover:bg-indigo-700 transition">

                                <i data-lucide="pencil" class="w-4 h-4"></i>
                                Edit Employee

                            </a>

                            <a href="<?= app_url('employees/archive.php?id=' . $employeeId) ?>"
                               class="inline-flex items-center justify-center gap-2 px-5 py-2.5 border border-red-300 text-red-600 rounded-xl text-sm font-semibold hover:bg-red-50 transition">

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

                <div class="flex items-start gap-3">

                    <i data-lucide="archive" class="w-5 h-5 text-gray-600 mt-0.5"></i>

                    <div>
                        <p class="font-semibold text-gray-800">
                            This employee record is archived.
                        </p>

                        <p class="text-sm text-gray-600 mt-1">
                            The employee is excluded from the active employee directory. Restore the record to make it available for normal management again.
                        </p>

                        <p class="text-sm text-gray-600 mt-2">
                            Archived on:
                            <strong><?= profile_date($employee['archived_at']) ?></strong>
                        </p>
                    </div>

                </div>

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
                            <h3 class="font-bold text-gray-900">
                                Personal Information
                            </h3>

                            <p class="text-sm text-gray-500">
                                Employee's personal details
                            </p>
                        </div>

                    </div>

                </div>

                <div class="p-6 space-y-5">

                    <div>
                        <p class="text-xs text-gray-400 mb-1">First Name</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['first_name']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Middle Name</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['middle_name']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Last Name</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['last_name']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Gender</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['gender']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Date of Birth</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_date($employee['date_of_birth']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Personal Email</p>
                        <p class="text-sm font-semibold text-gray-800 break-all">
                            <?= profile_value($employee['personal_email']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Residential Address</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['address']) ?>
                        </p>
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
                            <h3 class="font-bold text-gray-900">
                                Employment Information
                            </h3>

                            <p class="text-sm text-gray-500">
                                Employee's work details
                            </p>
                        </div>

                    </div>

                </div>

                <div class="p-6 space-y-5">

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Employee Number</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['employee_number']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Work Email</p>
                        <p class="text-sm font-semibold text-gray-800 break-all">
                            <?= profile_value($employee['work_email']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Work Phone</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['phone']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Department</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['department_name']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Job Position</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_value($employee['position_title']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Hire Date</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= profile_date($employee['hire_date']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-400 mb-1">Employment Status</p>
                        <p class="text-sm font-semibold text-gray-800">
                            <?= e(ucwords(str_replace('_', ' ', $employee['employment_status']))) ?>
                        </p>
                    </div>

                </div>

            </div>

            <!-- Emergency Contact -->
            <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden xl:col-span-2">

                <div class="p-6 border-b border-gray-100">

                    <div class="flex items-center gap-3">

                        <div class="w-10 h-10 rounded-xl bg-orange-50 text-orange-600 flex items-center justify-center">
                            <i data-lucide="phone" class="w-5 h-5"></i>
                        </div>

                        <div>
                            <h3 class="font-bold text-gray-900">
                                Emergency Contact
                            </h3>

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

            <a href="<?= $backUrl ?>"
               class="inline-flex items-center gap-2 text-sm font-semibold text-indigo-600 hover:text-indigo-800">

                <i data-lucide="arrow-left" class="w-4 h-4"></i>

                <?= $isArchived ? 'Return to Archived Employees' : 'Return to Employee Directory' ?>

            </a>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
