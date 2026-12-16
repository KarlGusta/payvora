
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

$pageTitle = 'Add Employee';

$errors = [];

// Load company country.

$stmt = $pdo->prepare("
    SELECT country_id
    FROM companies
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$companyId]);

$company = $stmt->fetch();

if (!$company || empty($company['country_id'])) {
    exit('Please configure your company country before adding employees.');
}

$countryId = (int) $company['country_id'];

// Load departments.

$stmt = $pdo->prepare("
    SELECT id, name
    FROM departments
    WHERE company_id = ?
    AND status = 'active'
    ORDER BY name ASC
");

$stmt->execute([$companyId]);

$departments = $stmt->fetchAll();

// Load positions.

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

$employeeNumber = '';
$firstName = '';
$middleName = '';
$lastName = '';
$workEmail = '';
$personalEmail = '';
$phone = '';
$gender = '';
$dateOfBirth = '';
$hireDate = '';
$employmentStatus = 'active';
$departmentId = '';
$positionId = '';
$address = '';
$emergencyContactName = '';
$emergencyContactPhone = '';

// Validate date format.

function valid_employee_date(string $date): bool
{
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed && $parsed->format('Y-m-d') === $date;
}

// Process form submission.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $employeeNumber = trim($_POST['employee_number'] ?? '');
    $firstName = trim($_POST['first_name'] ?? '');
    $middleName = trim($_POST['middle_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $workEmail = strtolower(trim($_POST['work_email'] ?? ''));
    $personalEmail = strtolower(trim($_POST['personal_email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $dateOfBirth = trim($_POST['date_of_birth'] ?? '');
    $hireDate = trim($_POST['hire_date'] ?? '');
    $employmentStatus = $_POST['employment_status'] ?? 'active';
    $departmentId = $_POST['department_id'] ?? '';
    $positionId = $_POST['position_id'] ?? '';
    $address = trim($_POST['address'] ?? '');
    $emergencyContactName = trim($_POST['emergency_contact_name'] ?? '');
    $emergencyContactPhone = trim($_POST['emergency_contact_phone'] ?? '');

    // Required fields.

    if ($employeeNumber === '' || strlen($employeeNumber) > 100) {
        $errors[] = 'Enter a valid employee number.';
    }

    if ($firstName === '' || strlen($firstName) > 100) {
        $errors[] = 'Enter a valid first name.';
    }

    if ($middleName !== '' && strlen($middleName) > 100) {
        $errors[] = 'Middle name is too long.';
    }

    if ($lastName === '' || strlen($lastName) > 100) {
        $errors[] = 'Enter a valid last name.';
    }

    if ($hireDate === '' || !valid_employee_date($hireDate)) {
        $errors[] = 'Enter a valid hire date.';
    }

    // Email validation.

    if (
        $workEmail !== '' &&
        (
            !filter_var($workEmail, FILTER_VALIDATE_EMAIL) ||
            strlen($workEmail) > 190
        )
    ) {
        $errors[] = 'Enter a valid work email address.';
    }

    if (
        $personalEmail !== '' &&
        (
            !filter_var($personalEmail, FILTER_VALIDATE_EMAIL) ||
            strlen($personalEmail) > 190
        )
    ) {
        $errors[] = 'Enter a valid personal email address.';
    }

    // Other field validation.

    if (strlen($phone) > 50) {
        $errors[] = 'Phone number is too long.';
    }

    $allowedGenders = [
        'male',
        'female',
        'other',
        'prefer_not_to_say'
    ];

    if (
        $gender !== '' &&
        !in_array($gender, $allowedGenders, true)
    ) {
        $errors[] = 'Select a valid gender.';
    }

    if (
        $dateOfBirth !== '' &&
        !valid_employee_date($dateOfBirth)
    ) {
        $errors[] = 'Enter a valid date of birth.';
    }

    if ($dateOfBirth !== '' && valid_employee_date($dateOfBirth)) {

        if ($dateOfBirth > date('Y-m-d')) {
            $errors[] = 'Date of birth cannot be in the future.';
        }

        if ($hireDate !== '' && valid_employee_date($hireDate)) {

            if ($dateOfBirth >= $hireDate) {
                $errors[] = 'Date of birth must be earlier than the hire date.';
            }
        }
    }

    $allowedStatuses = [
        'active',
        'on_leave',
        'terminated',
        'resigned'
    ];

    if (!in_array($employmentStatus, $allowedStatuses, true)) {
        $errors[] = 'Select a valid employment status.';
    }

    if (strlen($address) > 10000) {
        $errors[] = 'Address is too long.';
    }

    if (strlen($emergencyContactName) > 150) {
        $errors[] = 'Emergency contact name is too long.';
    }

    if (strlen($emergencyContactPhone) > 50) {
        $errors[] = 'Emergency contact phone number is too long.';
    }

    // Validate department belongs to this company.

    $validatedDepartmentId = null;

    if ($departmentId !== '') {

        if (!ctype_digit((string) $departmentId)) {

            $errors[] = 'Select a valid department.';

        } else {

            $stmt = $pdo->prepare("
                SELECT id
                FROM departments
                WHERE id = ?
                AND company_id = ?
                AND status = 'active'
                LIMIT 1
            ");

            $stmt->execute([
                (int) $departmentId,
                $companyId
            ]);

            $department = $stmt->fetch();

            if (!$department) {
                $errors[] = 'The selected department is unavailable.';
            } else {
                $validatedDepartmentId = (int) $department['id'];
            }
        }
    }

    // Validate position belongs to this company.

    $validatedPositionId = null;

    if ($positionId !== '') {

        if (!ctype_digit((string) $positionId)) {

            $errors[] = 'Select a valid position.';

        } else {

            $stmt = $pdo->prepare("
                SELECT id
                FROM positions
                WHERE id = ?
                AND company_id = ?
                AND status = 'active'
                LIMIT 1
            ");

            $stmt->execute([
                (int) $positionId,
                $companyId
            ]);

            $position = $stmt->fetch();

            if (!$position) {
                $errors[] = 'The selected position is unavailable.';
            } else {
                $validatedPositionId = (int) $position['id'];
            }
        }
    }

    // Save employee.

    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO employees (
                    company_id,
                    department_id,
                    position_id,
                    country_id,
                    employee_number,
                    first_name,
                    middle_name,
                    last_name,
                    work_email,
                    personal_email,
                    phone,
                    gender,
                    date_of_birth,
                    hire_date,
                    employment_status,
                    address,
                    emergency_contact_name,
                    emergency_contact_phone,
                    created_at,
                    updated_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()
                )
            ");

            $stmt->execute([
                $companyId,
                $validatedDepartmentId,
                $validatedPositionId,
                $countryId,
                $employeeNumber,
                $firstName,
                $middleName !== '' ? $middleName : null,
                $lastName,
                $workEmail !== '' ? $workEmail : null,
                $personalEmail !== '' ? $personalEmail : null,
                $phone !== '' ? $phone : null,
                $gender !== '' ? $gender : null,
                $dateOfBirth !== '' ? $dateOfBirth : null,
                $hireDate,
                $employmentStatus,
                $address !== '' ? $address : null,
                $emergencyContactName !== '' ? $emergencyContactName : null,
                $emergencyContactPhone !== '' ? $emergencyContactPhone : null
            ]);

            set_flash(
                'success',
                'Employee added successfully.'
            );

            redirect(app_url('employees/index.php'));

        } catch (PDOException $e) {

            error_log('Payvora employee creation error: ' . $e->getMessage());

            if ($e->getCode() === '23000') {
                $errors[] = 'This employee number already exists in your company.';
            } else {
                $errors[] = 'Unable to save the employee. Please try again.';
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-5 lg:p-8">

        <div class="max-w-5xl mx-auto">

            <!-- Heading -->

            <div class="flex items-center gap-4 mb-8">

                <a
                    href="<?= app_url('employees/index.php') ?>"
                    class="w-10 h-10 flex items-center justify-center rounded-lg border border-gray-200 bg-white hover:bg-gray-50"
                >
                    <i data-lucide="arrow-left" class="w-5 h-5"></i>
                </a>

                <div>

                    <h1 class="text-2xl font-bold text-gray-900">
                        Add Employee
                    </h1>

                    <p class="text-gray-500 mt-1">
                        Register a new employee in your organisation.
                    </p>

                </div>

            </div>


            <!-- Validation Errors -->

            <?php if (!empty($errors)): ?>

                <div class="mb-6 p-4 rounded-lg bg-red-50 border border-red-200">

                    <p class="font-semibold text-red-800 mb-2">
                        Please correct the following:
                    </p>

                    <ul class="list-disc list-inside text-sm text-red-700 space-y-1">

                        <?php foreach ($errors as $error): ?>

                            <li><?= e($error) ?></li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>


            <form method="POST" action="<?= app_url('employees/create.php') ?>">

                <?= csrf_field() ?>


                <!-- Personal Information -->

                <div class="bg-white border border-gray-200 rounded-xl overflow-hidden mb-6">

                    <div class="p-6 border-b border-gray-100">

                        <h2 class="text-lg font-bold text-gray-900">
                            Personal Information
                        </h2>

                        <p class="text-sm text-gray-500 mt-1">
                            Enter the employee's basic personal details.
                        </p>

                    </div>


                    <div class="p-6 grid md:grid-cols-2 gap-6">

                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                First Name *
                            </label>

                            <input
                                type="text"
                                name="first_name"
                                value="<?= e($firstName) ?>"
                                required
                                maxlength="100"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Middle Name
                            </label>

                            <input
                                type="text"
                                name="middle_name"
                                value="<?= e($middleName) ?>"
                                maxlength="100"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Last Name *
                            </label>

                            <input
                                type="text"
                                name="last_name"
                                value="<?= e($lastName) ?>"
                                required
                                maxlength="100"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Gender
                            </label>

                            <select
                                name="gender"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500"
                            >

                                <option value="">Select Gender</option>

                                <option value="male" <?= $gender === 'male' ? 'selected' : '' ?>>
                                    Male
                                </option>

                                <option value="female" <?= $gender === 'female' ? 'selected' : '' ?>>
                                    Female
                                </option>

                                <option value="other" <?= $gender === 'other' ? 'selected' : '' ?>>
                                    Other
                                </option>

                                <option value="prefer_not_to_say" <?= $gender === 'prefer_not_to_say' ? 'selected' : '' ?>>
                                    Prefer not to say
                                </option>

                            </select>

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Date of Birth
                            </label>

                            <input
                                type="date"
                                name="date_of_birth"
                                value="<?= e($dateOfBirth) ?>"
                                max="<?= date('Y-m-d') ?>"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Personal Email
                            </label>

                            <input
                                type="email"
                                name="personal_email"
                                value="<?= e($personalEmail) ?>"
                                maxlength="190"
                                placeholder="employee@example.com"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div class="md:col-span-2">

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Residential Address
                            </label>

                            <textarea
                                name="address"
                                rows="3"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            ><?= e($address) ?></textarea>

                        </div>

                    </div>

                </div>


                <!-- Employment Information -->

                <div class="bg-white border border-gray-200 rounded-xl overflow-hidden mb-6">

                    <div class="p-6 border-b border-gray-100">

                        <h2 class="text-lg font-bold text-gray-900">
                            Employment Information
                        </h2>

                        <p class="text-sm text-gray-500 mt-1">
                            Employee identification and job details.
                        </p>

                    </div>


                    <div class="p-6 grid md:grid-cols-2 gap-6">

                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Employee Number *
                            </label>

                            <input
                                type="text"
                                name="employee_number"
                                value="<?= e($employeeNumber) ?>"
                                required
                                maxlength="100"
                                placeholder="e.g. EMP001"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Work Email
                            </label>

                            <input
                                type="email"
                                name="work_email"
                                value="<?= e($workEmail) ?>"
                                maxlength="190"
                                placeholder="employee@company.com"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Work Phone
                            </label>

                            <input
                                type="tel"
                                name="phone"
                                value="<?= e($phone) ?>"
                                maxlength="50"
                                placeholder="Employee phone number"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Hire Date *
                            </label>

                            <input
                                type="date"
                                name="hire_date"
                                value="<?= e($hireDate) ?>"
                                required
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Department
                            </label>

                            <select
                                name="department_id"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500"
                            >

                                <option value="">Select Department</option>

                                <?php foreach ($departments as $department): ?>

                                    <option
                                        value="<?= (int) $department['id'] ?>"
                                        <?= (string) $departmentId === (string) $department['id'] ? 'selected' : '' ?>
                                    >
                                        <?= e($department['name']) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Position
                            </label>

                            <select
                                name="position_id"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500"
                            >

                                <option value="">Select Position</option>

                                <?php foreach ($positions as $position): ?>

                                    <option
                                        value="<?= (int) $position['id'] ?>"
                                        <?= (string) $positionId === (string) $position['id'] ? 'selected' : '' ?>
                                    >
                                        <?= e($position['title']) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Employment Status
                            </label>

                            <select
                                name="employment_status"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500"
                            >

                                <option value="active" <?= $employmentStatus === 'active' ? 'selected' : '' ?>>
                                    Active
                                </option>

                                <option value="on_leave" <?= $employmentStatus === 'on_leave' ? 'selected' : '' ?>>
                                    On Leave
                                </option>

                                <option value="terminated" <?= $employmentStatus === 'terminated' ? 'selected' : '' ?>>
                                    Terminated
                                </option>

                                <option value="resigned" <?= $employmentStatus === 'resigned' ? 'selected' : '' ?>>
                                    Resigned
                                </option>

                            </select>

                        </div>

                    </div>

                </div>


                <!-- Emergency Contact -->

                <div class="bg-white border border-gray-200 rounded-xl overflow-hidden mb-6">

                    <div class="p-6 border-b border-gray-100">

                        <h2 class="text-lg font-bold text-gray-900">
                            Emergency Contact
                        </h2>

                        <p class="text-sm text-gray-500 mt-1">
                            Contact details of someone to reach in an emergency.
                        </p>

                    </div>


                    <div class="p-6 grid md:grid-cols-2 gap-6">

                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Contact Name
                            </label>

                            <input
                                type="text"
                                name="emergency_contact_name"
                                value="<?= e($emergencyContactName) ?>"
                                maxlength="150"
                                placeholder="Full name"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Contact Phone
                            </label>

                            <input
                                type="tel"
                                name="emergency_contact_phone"
                                value="<?= e($emergencyContactPhone) ?>"
                                maxlength="50"
                                placeholder="Phone number"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>

                    </div>

                </div>


                <!-- Form Actions -->

                <div class="flex flex-col-reverse sm:flex-row justify-end gap-3">

                    <a
                        href="<?= app_url('employees/index.php') ?>"
                        class="px-6 py-3 text-center border border-gray-300 rounded-lg text-gray-700 font-semibold hover:bg-gray-50"
                    >
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="px-7 py-3 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-semibold transition"
                    >
                        Save Employee
                    </button>

                </div>

            </form>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>

</body>
</html>
