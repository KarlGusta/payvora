
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role([
    'platform_admin',
    'company_admin',
    'hr_manager'
]);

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

// Load departments belonging to this company.

$stmt = $pdo->prepare("
    SELECT id, name
    FROM departments
    WHERE company_id = ?
      AND status = 'active'
    ORDER BY name ASC
");

$stmt->execute([$companyId]);
$departments = $stmt->fetchAll();

// Load positions belonging to this company.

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

    return $parsed !== false
        && $parsed->format('Y-m-d') === $date;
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

    if (
        $dateOfBirth !== '' &&
        valid_employee_date($dateOfBirth)
    ) {

        if ($dateOfBirth > date('Y-m-d')) {
            $errors[] = 'Date of birth cannot be in the future.';
        }

        if (
            $hireDate !== '' &&
            valid_employee_date($hireDate) &&
            $dateOfBirth >= $hireDate
        ) {
            $errors[] = 'Date of birth must be earlier than the hire date.';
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

    // Check employee number uniqueness within this company.

    if (
        $employeeNumber !== '' &&
        strlen($employeeNumber) <= 100
    ) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM employees
            WHERE company_id = ?
              AND employee_number = ?
            LIMIT 1
        ");

        $stmt->execute([
            $companyId,
            $employeeNumber
        ]);

        if ($stmt->fetch()) {
            $errors[] = 'This employee number already exists in your company.';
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

            error_log(
                'Payvora employee creation error: ' . $e->getMessage()
            );

            if ($e->getCode() === '23000') {
                $errors[] = 'This employee number already exists in your company.';
            } else {
                $errors[] = 'Unable to save the employee. Please try again.';
            }
        }
    }
}

// Shared field styling.

$labelClass = 'block text-xs font-medium text-payvora-muted mb-1.5';

$inputClass = 'w-full px-4 py-2.5 text-sm text-payvora-navy bg-white border border-payvora-border rounded-lg placeholder:text-payvora-muted/70 hover:border-payvora-muted focus:outline-none focus:border-payvora-primary focus:ring-1 focus:ring-payvora-primary transition';

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="px-3 pb-4 lg:pr-5">

        <div class="max-w-5xl">

            <!-- Heading -->

            <div class="flex items-center gap-3 mb-4 px-1">

                <a
                    href="<?= app_url('employees/index.php') ?>"
                    class="w-10 h-10 flex items-center justify-center rounded-full text-payvora-navy hover:bg-black/5 transition-colors"
                    aria-label="Back to employees"
                >
                    <i data-lucide="arrow-left" class="w-5 h-5"></i>
                </a>

                <div>
                    <h1 class="text-[22px] text-payvora-navy">Add employee</h1>
                    <p class="text-sm text-payvora-muted">
                        Register a new employee in your organisation.
                    </p>
                </div>

            </div>

            <!-- Validation errors -->

            <?php if (!empty($errors)): ?>

                <div class="mb-3 flex gap-3 p-4 rounded-2xl bg-red-50 text-payvora-danger">

                    <i data-lucide="alert-circle" class="w-5 h-5 shrink-0 mt-0.5"></i>

                    <div>
                        <p class="text-sm font-medium mb-1">
                            Please correct the following:
                        </p>

                        <ul class="list-disc list-inside text-sm space-y-0.5">

                            <?php foreach ($errors as $error): ?>

                                <li><?= e($error) ?></li>

                            <?php endforeach; ?>

                        </ul>
                    </div>

                </div>

            <?php endif; ?>

            <form
                method="POST"
                action="<?= app_url('employees/create.php') ?>"
                class="space-y-3"
            >

                <?= csrf_field() ?>

                <!-- Personal information -->

                <section class="bg-white rounded-2xl overflow-hidden">

                    <div class="flex items-center gap-3 px-5 py-4 border-b border-black/5">

                        <span class="w-9 h-9 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center">
                            <i data-lucide="user" class="w-4 h-4"></i>
                        </span>

                        <div>
                            <h2 class="text-sm font-medium text-payvora-navy">
                                Personal information
                            </h2>

                            <p class="text-xs text-payvora-muted">
                                Enter the employee's basic personal details.
                            </p>
                        </div>

                    </div>

                    <div class="p-5 grid md:grid-cols-2 gap-5">

                        <div>
                            <label class="<?= $labelClass ?>">First name *</label>

                            <input
                                type="text"
                                name="first_name"
                                value="<?= e($firstName) ?>"
                                required
                                maxlength="100"
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div>
                            <label class="<?= $labelClass ?>">Middle name</label>

                            <input
                                type="text"
                                name="middle_name"
                                value="<?= e($middleName) ?>"
                                maxlength="100"
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div>
                            <label class="<?= $labelClass ?>">Last name *</label>

                            <input
                                type="text"
                                name="last_name"
                                value="<?= e($lastName) ?>"
                                required
                                maxlength="100"
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div>
                            <label class="<?= $labelClass ?>">Gender</label>

                            <select name="gender" class="<?= $inputClass ?>">

                                <option value="">Select gender</option>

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
                            <label class="<?= $labelClass ?>">Date of birth</label>

                            <input
                                type="date"
                                name="date_of_birth"
                                value="<?= e($dateOfBirth) ?>"
                                max="<?= date('Y-m-d') ?>"
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div>
                            <label class="<?= $labelClass ?>">Personal email</label>

                            <input
                                type="email"
                                name="personal_email"
                                value="<?= e($personalEmail) ?>"
                                maxlength="190"
                                placeholder="employee@example.com"
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div class="md:col-span-2">

                            <label class="<?= $labelClass ?>">
                                Residential address
                            </label>

                            <textarea
                                name="address"
                                rows="3"
                                maxlength="10000"
                                class="<?= $inputClass ?>"
                            ><?= e($address) ?></textarea>

                        </div>

                    </div>

                </section>

                <!-- Employment information -->

                <section class="bg-white rounded-2xl overflow-hidden">

                    <div class="flex items-center gap-3 px-5 py-4 border-b border-black/5">

                        <span class="w-9 h-9 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center">
                            <i data-lucide="briefcase-business" class="w-4 h-4"></i>
                        </span>

                        <div>
                            <h2 class="text-sm font-medium text-payvora-navy">
                                Employment information
                            </h2>

                            <p class="text-xs text-payvora-muted">
                                Employee identification and job details.
                            </p>
                        </div>

                    </div>

                    <div class="p-5 grid md:grid-cols-2 gap-5">

                        <div>
                            <label class="<?= $labelClass ?>">Employee number *</label>

                            <input
                                type="text"
                                name="employee_number"
                                value="<?= e($employeeNumber) ?>"
                                required
                                maxlength="100"
                                placeholder="e.g. EMP001"
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div>
                            <label class="<?= $labelClass ?>">Work email</label>

                            <input
                                type="email"
                                name="work_email"
                                value="<?= e($workEmail) ?>"
                                maxlength="190"
                                placeholder="employee@company.com"
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div>
                            <label class="<?= $labelClass ?>">Work phone</label>

                            <input
                                type="tel"
                                name="phone"
                                value="<?= e($phone) ?>"
                                maxlength="50"
                                placeholder="Employee phone number"
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div>
                            <label class="<?= $labelClass ?>">Hire date *</label>

                            <input
                                type="date"
                                name="hire_date"
                                value="<?= e($hireDate) ?>"
                                required
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div>
                            <label class="<?= $labelClass ?>">Department</label>

                            <select name="department_id" class="<?= $inputClass ?>">

                                <option value="">Select department</option>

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
                            <label class="<?= $labelClass ?>">Position</label>

                            <select name="position_id" class="<?= $inputClass ?>">

                                <option value="">Select position</option>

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
                            <label class="<?= $labelClass ?>">Employment status</label>

                            <select name="employment_status" class="<?= $inputClass ?>">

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

                </section>

                <!-- Emergency contact -->

                <section class="bg-white rounded-2xl overflow-hidden">

                    <div class="flex items-center gap-3 px-5 py-4 border-b border-black/5">

                        <span class="w-9 h-9 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center">
                            <i data-lucide="phone-call" class="w-4 h-4"></i>
                        </span>

                        <div>
                            <h2 class="text-sm font-medium text-payvora-navy">
                                Emergency contact
                            </h2>

                            <p class="text-xs text-payvora-muted">
                                Contact details of someone to reach in an emergency.
                            </p>
                        </div>

                    </div>

                    <div class="p-5 grid md:grid-cols-2 gap-5">

                        <div>
                            <label class="<?= $labelClass ?>">Contact name</label>

                            <input
                                type="text"
                                name="emergency_contact_name"
                                value="<?= e($emergencyContactName) ?>"
                                maxlength="150"
                                placeholder="Full name"
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div>
                            <label class="<?= $labelClass ?>">Contact phone</label>

                            <input
                                type="tel"
                                name="emergency_contact_phone"
                                value="<?= e($emergencyContactPhone) ?>"
                                maxlength="50"
                                placeholder="Phone number"
                                class="<?= $inputClass ?>"
                            >
                        </div>

                    </div>

                </section>

                <!-- Form actions -->

                <div class="flex flex-col-reverse sm:flex-row justify-end items-center gap-2 px-1 pt-1">

                    <a
                        href="<?= app_url('employees/index.php') ?>"
                        class="w-full sm:w-auto px-6 py-2.5 text-center rounded-full text-sm font-medium text-payvora-primary hover:bg-payvora-light transition-colors"
                    >
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="w-full sm:w-auto px-7 py-2.5 rounded-full bg-payvora-primary hover:bg-payvora-primaryHover text-white text-sm font-medium shadow-soft hover:shadow-elevated transition"
                    >
                        Save employee
                    </button>

                </div>

            </form>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>

</body>
</html>
