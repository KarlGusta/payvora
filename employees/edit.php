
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

$pageTitle = 'Edit Employee';

$employeeId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$employeeId || $employeeId < 1) {
    set_flash('error', 'Invalid employee selected.');
    redirect(app_url('employees/index.php'));
}

// Get employee belonging to this company.
$stmt = $pdo->prepare("
    SELECT *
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

// Prevent editing archived employees.
if (!empty($employee['archived_at'])) {
    set_flash('error', 'Archived employees cannot be edited. Restore the employee first.');
    redirect(app_url('employees/view.php?id=' . $employeeId));
}

// Get departments.
$stmt = $pdo->prepare("
    SELECT id, name
    FROM departments
    WHERE company_id = ?
    AND status = 'active'
    ORDER BY name ASC
");

$stmt->execute([$companyId]);
$departments = $stmt->fetchAll();

// Get positions.
$stmt = $pdo->prepare("
    SELECT id, title
    FROM positions
    WHERE company_id = ?
    AND status = 'active'
    ORDER BY title ASC
");

$stmt->execute([$companyId]);
$positions = $stmt->fetchAll();

// Form values.
$employeeNumber = $employee['employee_number'];
$firstName = $employee['first_name'];
$middleName = $employee['middle_name'] ?? '';
$lastName = $employee['last_name'];
$gender = $employee['gender'] ?? '';
$dateOfBirth = $employee['date_of_birth'] ?? '';
$personalEmail = $employee['personal_email'] ?? '';
$workEmail = $employee['work_email'] ?? '';
$phone = $employee['phone'] ?? '';
$hireDate = $employee['hire_date'];
$departmentId = $employee['department_id'] ?? '';
$positionId = $employee['position_id'] ?? '';
$employmentStatus = $employee['employment_status'];
$address = $employee['address'] ?? '';
$emergencyContactName = $employee['emergency_contact_name'] ?? '';
$emergencyContactPhone = $employee['emergency_contact_phone'] ?? '';

$errors = [];

$validStatuses = [
    'active',
    'on_leave',
    'terminated',
    'resigned'
];

$validGenders = [
    'Male',
    'Female',
    'Other'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $employeeNumber = trim($_POST['employee_number'] ?? '');
    $firstName = trim($_POST['first_name'] ?? '');
    $middleName = trim($_POST['middle_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $dateOfBirth = trim($_POST['date_of_birth'] ?? '');
    $personalEmail = trim($_POST['personal_email'] ?? '');
    $workEmail = trim($_POST['work_email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $hireDate = trim($_POST['hire_date'] ?? '');
    $departmentId = $_POST['department_id'] ?? '';
    $positionId = $_POST['position_id'] ?? '';
    $employmentStatus = $_POST['employment_status'] ?? 'active';
    $address = trim($_POST['address'] ?? '');
    $emergencyContactName = trim($_POST['emergency_contact_name'] ?? '');
    $emergencyContactPhone = trim($_POST['emergency_contact_phone'] ?? '');

    if ($employeeNumber === '') {
        $errors[] = 'Employee number is required.';
    } elseif (mb_strlen($employeeNumber) > 50) {
        $errors[] = 'Employee number cannot exceed 50 characters.';
    }

    if ($firstName === '') {
        $errors[] = 'First name is required.';
    }

    if ($lastName === '') {
        $errors[] = 'Last name is required.';
    }

    if ($hireDate === '') {
        $errors[] = 'Hire date is required.';
    }

    if ($gender !== '' && !in_array($gender, $validGenders, true)) {
        $errors[] = 'Please select a valid gender.';
    }

    if (!in_array($employmentStatus, $validStatuses, true)) {
        $errors[] = 'Please select a valid employment status.';
    }

    if ($dateOfBirth !== '') {
        $date = DateTime::createFromFormat('Y-m-d', $dateOfBirth);

        if (!$date || $date->format('Y-m-d') !== $dateOfBirth) {
            $errors[] = 'Please enter a valid date of birth.';
        }
    }

    if ($hireDate !== '') {
        $date = DateTime::createFromFormat('Y-m-d', $hireDate);

        if (!$date || $date->format('Y-m-d') !== $hireDate) {
            $errors[] = 'Please enter a valid hire date.';
        }
    }

    if ($personalEmail !== '' && !filter_var($personalEmail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid personal email address.';
    }

    if ($workEmail !== '' && !filter_var($workEmail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid work email address.';
    }

    if ($departmentId !== '') {

        $departmentId = filter_var($departmentId, FILTER_VALIDATE_INT);

        if (!$departmentId || $departmentId < 1) {
            $errors[] = 'Please select a valid department.';
        } else {

            $checkStmt = $pdo->prepare("
                SELECT id
                FROM departments
                WHERE id = ?
                AND company_id = ?
                AND status = 'active'
                LIMIT 1
            ");

            $checkStmt->execute([$departmentId, $companyId]);

            if (!$checkStmt->fetch()) {
                $errors[] = 'The selected department is invalid.';
            }
        }
    }

    if ($positionId !== '') {

        $positionId = filter_var($positionId, FILTER_VALIDATE_INT);

        if (!$positionId || $positionId < 1) {
            $errors[] = 'Please select a valid job position.';
        } else {

            $checkStmt = $pdo->prepare("
                SELECT id
                FROM positions
                WHERE id = ?
                AND company_id = ?
                AND status = 'active'
                LIMIT 1
            ");

            $checkStmt->execute([$positionId, $companyId]);

            if (!$checkStmt->fetch()) {
                $errors[] = 'The selected job position is invalid.';
            }
        }
    }

    if (empty($errors)) {

        $checkStmt = $pdo->prepare("
            SELECT id
            FROM employees
            WHERE company_id = ?
            AND employee_number = ?
            AND id != ?
            LIMIT 1
        ");

        $checkStmt->execute([
            $companyId,
            $employeeNumber,
            $employeeId
        ]);

        if ($checkStmt->fetch()) {
            $errors[] = 'Another employee already uses this employee number.';
        }
    }

    if (empty($errors)) {

        try {

            $updateStmt = $pdo->prepare("
                UPDATE employees
                SET
                    employee_number = ?,
                    first_name = ?,
                    middle_name = ?,
                    last_name = ?,
                    gender = ?,
                    date_of_birth = ?,
                    personal_email = ?,
                    work_email = ?,
                    phone = ?,
                    hire_date = ?,
                    department_id = ?,
                    position_id = ?,
                    employment_status = ?,
                    address = ?,
                    emergency_contact_name = ?,
                    emergency_contact_phone = ?,
                    updated_at = NOW()
                WHERE id = ?
                AND company_id = ?
                AND archived_at IS NULL
            ");

            $updateStmt->execute([
                $employeeNumber,
                $firstName,
                $middleName !== '' ? $middleName : null,
                $lastName,
                $gender !== '' ? $gender : null,
                $dateOfBirth !== '' ? $dateOfBirth : null,
                $personalEmail !== '' ? $personalEmail : null,
                $workEmail !== '' ? $workEmail : null,
                $phone !== '' ? $phone : null,
                $hireDate,
                $departmentId !== '' ? $departmentId : null,
                $positionId !== '' ? $positionId : null,
                $employmentStatus,
                $address !== '' ? $address : null,
                $emergencyContactName !== '' ? $emergencyContactName : null,
                $emergencyContactPhone !== '' ? $emergencyContactPhone : null,
                $employeeId,
                $companyId
            ]);

            set_flash('success', 'Employee information updated successfully.');

            redirect(app_url('employees/view.php?id=' . $employeeId));

        } catch (PDOException $e) {

            error_log($e->getMessage());

            if ($e->getCode() === '23000') {
                $errors[] = 'The employee number or another unique value is already in use.';
            } else {
                $errors[] = 'Unable to update employee information. Please try again.';
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-6 lg:p-8">

        <div class="mb-8">

            <a href="<?= app_url('employees/view.php?id=' . $employeeId) ?>"
               class="inline-flex items-center gap-2 text-sm text-gray-500 hover:text-indigo-600 mb-4">

                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                Back to Employee Profile

            </a>

            <h1 class="text-2xl font-bold text-gray-900">
                Edit Employee
            </h1>

            <p class="text-gray-500 mt-1">
                Update employee personal and employment information.
            </p>

        </div>

        <?php if (!empty($errors)): ?>

            <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">

                <div class="flex gap-3">

                    <i data-lucide="alert-circle" class="w-5 h-5 text-red-600 shrink-0"></i>

                    <div>

                        <p class="font-semibold text-red-800">
                            Please correct the following:
                        </p>

                        <ul class="list-disc pl-5 mt-2 text-sm text-red-700 space-y-1">

                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>

                        </ul>

                    </div>

                </div>

            </div>

        <?php endif; ?>

        <form method="POST" action="">

            <?= csrf_field() ?>

            <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden mb-6">

                <div class="p-6 border-b border-gray-100">
                    <h2 class="text-lg font-bold text-gray-900">Personal Information</h2>
                    <p class="text-sm text-gray-500 mt-1">Basic employee information.</p>
                </div>

                <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">First Name *</label>
                        <input type="text" name="first_name" required value="<?= e($firstName) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Middle Name</label>
                        <input type="text" name="middle_name" value="<?= e($middleName) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Last Name *</label>
                        <input type="text" name="last_name" required value="<?= e($lastName) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Gender</label>
                        <select name="gender" class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                            <option value="">Select gender</option>
                            <?php foreach ($validGenders as $option): ?>
                                <option value="<?= e($option) ?>" <?= $gender === $option ? 'selected' : '' ?>>
                                    <?= e($option) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Date of Birth</label>
                        <input type="date" name="date_of_birth" value="<?= e($dateOfBirth) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Personal Email</label>
                        <input type="email" name="personal_email" value="<?= e($personalEmail) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Residential Address</label>
                        <textarea name="address" rows="3"
                                  class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none"><?= e($address) ?></textarea>
                    </div>

                </div>
            </div>

            <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden mb-6">

                <div class="p-6 border-b border-gray-100">
                    <h2 class="text-lg font-bold text-gray-900">Employment Information</h2>
                    <p class="text-sm text-gray-500 mt-1">Work details, department and job position.</p>
                </div>

                <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Employee Number *</label>
                        <input type="text" name="employee_number" required value="<?= e($employeeNumber) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Work Email</label>
                        <input type="email" name="work_email" value="<?= e($workEmail) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Work Phone</label>
                        <input type="text" name="phone" value="<?= e($phone) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Hire Date *</label>
                        <input type="date" name="hire_date" required value="<?= e($hireDate) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Department</label>
                        <select name="department_id" class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                            <option value="">Not assigned</option>
                            <?php foreach ($departments as $department): ?>
                                <option value="<?= (int) $department['id'] ?>"
                                    <?= (string) $departmentId === (string) $department['id'] ? 'selected' : '' ?>>
                                    <?= e($department['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Job Position</label>
                        <select name="position_id" class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                            <option value="">Not assigned</option>
                            <?php foreach ($positions as $position): ?>
                                <option value="<?= (int) $position['id'] ?>"
                                    <?= (string) $positionId === (string) $position['id'] ? 'selected' : '' ?>>
                                    <?= e($position['title']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Employment Status</label>
                        <select name="employment_status" class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                            <option value="active" <?= $employmentStatus === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="on_leave" <?= $employmentStatus === 'on_leave' ? 'selected' : '' ?>>On Leave</option>
                            <option value="terminated" <?= $employmentStatus === 'terminated' ? 'selected' : '' ?>>Terminated</option>
                            <option value="resigned" <?= $employmentStatus === 'resigned' ? 'selected' : '' ?>>Resigned</option>
                        </select>
                    </div>

                </div>
            </div>

            <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden mb-6">

                <div class="p-6 border-b border-gray-100">
                    <h2 class="text-lg font-bold text-gray-900">Emergency Contact</h2>
                    <p class="text-sm text-gray-500 mt-1">Contact information in case of an emergency.</p>
                </div>

                <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Contact Name</label>
                        <input type="text" name="emergency_contact_name" value="<?= e($emergencyContactName) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Contact Phone</label>
                        <input type="text" name="emergency_contact_phone" value="<?= e($emergencyContactPhone) ?>"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                    </div>

                </div>
            </div>

            <div class="flex flex-col sm:flex-row justify-end gap-3">

                <a href="<?= app_url('employees/view.php?id=' . $employeeId) ?>"
                   class="px-6 py-3 text-center border border-gray-200 bg-white text-gray-700 rounded-xl font-semibold hover:bg-gray-50">
                    Cancel
                </a>

                <button type="submit"
                        class="px-6 py-3 bg-payvora-primary text-white rounded-xl font-semibold hover:bg-indigo-700">
                    Update Employee
                </button>

            </div>

        </form>

    </main>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
