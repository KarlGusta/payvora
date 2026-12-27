
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';

require_permission('users.create');

$user = current_user();

if (!$user || empty($user['company_id'])) {
    http_response_code(403);
    exit("You do not have access to a company workspace.");
}

$companyId = (int) $user['company_id'];
$userId = (int) $user['id'];

$errors = [];

$name = '';
$email = '';
$role = 'employee';
$status = 'active';

$allowedRoles = [
    'company_admin',
    'hr_manager',
    'payroll_manager',
    'employee'
];

$allowedStatuses = [
    'active',
    'inactive',
    'suspended'
];

// Load all available permissions.
$permissionsStmt = $pdo->query("
    SELECT id, permission_key, permission_name, permission_group, description
    FROM permissions
    ORDER BY permission_group ASC, permission_name ASC
");

$allPermissions = $permissionsStmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($allPermissions)) {
    exit("No permissions have been configured.");
}

// Load default permissions for each available role.
$roleDefaults = [];

foreach ($allowedRoles as $availableRole) {

    $stmt = $pdo->prepare("
        SELECT permission_id
        FROM role_permissions
        WHERE role = ?
    ");

    $stmt->execute([$availableRole]);

    $roleDefaults[$availableRole] = array_map(
        'intval',
        $stmt->fetchAll(PDO::FETCH_COLUMN)
    );
}

// Default permissions for the selected role.
$selectedPermissions = $roleDefaults[$role];

// Generate CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = generate_token();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $role = trim($_POST['role'] ?? 'employee');
    $status = trim($_POST['status'] ?? 'active');

    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    // Verify CSRF token.
    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            $csrfToken
        )
    ) {
        $errors[] = "Invalid form submission. Please refresh the page and try again.";
    }

    // Validate name.
    if ($name === '') {
        $errors[] = "Please enter the user's full name.";
    } elseif (mb_strlen($name) > 150) {
        $errors[] = "The name cannot exceed 150 characters.";
    }

    // Validate email.
    if ($email === '') {
        $errors[] = "Please enter an email address.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    } elseif (mb_strlen($email) > 190) {
        $errors[] = "The email address is too long.";
    }

    // Validate role.
    if (!in_array($role, $allowedRoles, true)) {
        $errors[] = "Please select a valid user role.";
    }

    // Validate status.
    if (!in_array($status, $allowedStatuses, true)) {
        $errors[] = "Please select a valid account status.";
    }

    // Read selected permission IDs.
    $submittedPermissions = $_POST['permissions'] ?? [];

    if (!is_array($submittedPermissions)) {
        $submittedPermissions = [];
        $errors[] = "Invalid permissions submitted.";
    }

    $validPermissionIds = array_map(
        fn($permission) => (int) $permission['id'],
        $allPermissions
    );

    $selectedPermissions = [];

    foreach ($submittedPermissions as $permissionId) {

        if (
            !filter_var($permissionId, FILTER_VALIDATE_INT) ||
            !in_array((int) $permissionId, $validPermissionIds, true)
        ) {
            $errors[] = "One or more selected permissions are invalid.";
            break;
        }

        $selectedPermissions[] = (int) $permissionId;
    }

    $selectedPermissions = array_values(
        array_unique($selectedPermissions)
    );

    // Validate password.
    if (strlen($password) < 8) {
        $errors[] = "The password must contain at least 8 characters.";
    }

    if ($password !== $confirmPassword) {
        $errors[] = "The passwords do not match.";
    }

    // Check whether the email already exists.
    if (empty($errors)) {

        $emailStmt = $pdo->prepare("
            SELECT id
            FROM users
            WHERE email = ?
            LIMIT 1
        ");

        $emailStmt->execute([$email]);

        if ($emailStmt->fetch()) {
            $errors[] = "An account with this email address already exists.";
        }
    }

    // Create the user and save individual permissions.
    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Create user account.
            $stmt = $pdo->prepare("
                INSERT INTO users (
                    company_id,
                    name,
                    email,
                    password,
                    role,
                    status
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $companyId,
                $name,
                $email,
                $hashedPassword,
                $role,
                $status
            ]);

            $newUserId = (int) $pdo->lastInsertId();

            // Save an explicit permission decision for every permission.
            // Checked permissions are allowed, unchecked permissions are denied.
            $permissionInsert = $pdo->prepare("
                INSERT INTO user_permissions (
                    company_id,
                    user_id,
                    permission_id,
                    is_allowed,
                    granted_by
                ) VALUES (?, ?, ?, ?, ?)
            ");

            foreach ($allPermissions as $permission) {

                $permissionId = (int) $permission['id'];

                $isAllowed = in_array(
                    $permissionId,
                    $selectedPermissions,
                    true
                ) ? 1 : 0;

                $permissionInsert->execute([
                    $companyId,
                    $newUserId,
                    $permissionId,
                    $isAllowed,
                    $userId
                ]);
            }

            $pdo->commit();

            $_SESSION['csrf_token'] = generate_token();

            set_flash(
                'success',
                'User account created successfully with assigned permissions.'
            );

            redirect(app_url('users/index.php'));

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('User creation failed: ' . $e->getMessage());

            $errors[] = "Unable to create the user account. Please try again.";
        }
    }
}

// Group permissions for display.
$permissionGroups = [];

foreach ($allPermissions as $permission) {

    $group = $permission['permission_group'];

    if (!isset($permissionGroups[$group])) {
        $permissionGroups[$group] = [];
    }

    $permissionGroups[$group][] = $permission;
}

$pageTitle = 'Add User';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <!-- Page heading -->
    <div class="flex items-center gap-3 mb-8">

        <a href="<?= e(app_url('users/index.php')) ?>"
           class="w-10 h-10 flex items-center justify-center rounded-xl border border-gray-200 bg-white hover:bg-gray-50">

            <i data-lucide="arrow-left" class="w-5 h-5"></i>

        </a>

        <div>
            <h1 class="text-2xl font-semibold text-payvora-navy">
                Add User
            </h1>

            <p class="text-sm text-payvora-muted mt-1">
                Create a new account and configure its access rights.
            </p>
        </div>

    </div>

    <!-- Error messages -->
    <?php if (!empty($errors)): ?>

        <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">

            <div class="flex items-start gap-3">

                <i data-lucide="alert-circle" class="w-5 h-5 text-red-600 mt-0.5"></i>

                <div>
                    <p class="font-medium text-red-800 mb-2">
                        Please correct the following:
                    </p>

                    <ul class="list-disc pl-5 text-sm text-red-700 space-y-1">

                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>

                    </ul>

                </div>

            </div>

        </div>

    <?php endif; ?>

    <form method="POST"
          action="<?= e(app_url('users/create.php')) ?>"
          class="bg-white border border-gray-100 rounded-2xl shadow-sm">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION['csrf_token']) ?>"
        >

        <!-- User information -->
        <div class="p-6 border-b border-gray-100">

            <div class="flex items-center gap-2 mb-6">

                <i data-lucide="user-round" class="w-5 h-5 text-payvora-primary"></i>

                <h2 class="font-semibold text-payvora-navy">
                    User Information
                </h2>

            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

                <div class="md:col-span-2">

                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Full Name
                    </label>

                    <input
                        type="text"
                        name="name"
                        value="<?= e($name) ?>"
                        required
                        maxlength="150"
                        placeholder="Enter full name"
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary"
                    >

                </div>

                <div class="md:col-span-2">

                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Email Address
                    </label>

                    <input
                        type="email"
                        name="email"
                        value="<?= e($email) ?>"
                        required
                        maxlength="190"
                        placeholder="user@company.com"
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary"
                    >

                    <p class="text-xs text-payvora-muted mt-2">
                        This email address will be used to log in.
                    </p>

                </div>

            </div>

        </div>

        <!-- Account access -->
        <div class="p-6 border-b border-gray-100">

            <div class="flex items-center gap-2 mb-6">

                <i data-lucide="shield-check" class="w-5 h-5 text-payvora-primary"></i>

                <h2 class="font-semibold text-payvora-navy">
                    Account Access
                </h2>

            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

                <div>

                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        User Role
                    </label>

                    <select
                        name="role"
                        id="userRole"
                        required
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-payvora-primary"
                    >

                        <?php foreach ($allowedRoles as $availableRole): ?>

                            <option
                                value="<?= e($availableRole) ?>"
                                <?= $role === $availableRole ? 'selected' : '' ?>
                            >
                                <?= e(ucwords(str_replace('_', ' ', $availableRole))) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <p class="text-xs text-payvora-muted mt-2">
                        The selected role provides the initial permissions.
                    </p>

                </div>

                <div>

                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Account Status
                    </label>

                    <select
                        name="status"
                        required
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-payvora-primary"
                    >

                        <?php foreach ($allowedStatuses as $availableStatus): ?>

                            <option
                                value="<?= e($availableStatus) ?>"
                                <?= $status === $availableStatus ? 'selected' : '' ?>
                            >
                                <?= e(ucfirst($availableStatus)) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <p class="text-xs text-payvora-muted mt-2">
                        Inactive and suspended accounts cannot be used normally.
                    </p>

                </div>

            </div>

        </div>

        <!-- Permissions -->
        <div class="p-6 border-b border-gray-100">

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">

                <div>

                    <div class="flex items-center gap-2 mb-2">

                        <i data-lucide="key-round" class="w-5 h-5 text-payvora-primary"></i>

                        <h2 class="font-semibold text-payvora-navy">
                            User Permissions
                        </h2>

                    </div>

                    <p class="text-sm text-payvora-muted">
                        Select what this user can access and manage.
                    </p>

                </div>

                <div class="flex gap-2">

                    <button
                        type="button"
                        id="selectAllPermissions"
                        class="text-sm font-medium text-payvora-primary hover:underline"
                    >
                        Select All
                    </button>

                    <span class="text-gray-300">|</span>

                    <button
                        type="button"
                        id="clearAllPermissions"
                        class="text-sm font-medium text-red-600 hover:underline"
                    >
                        Clear All
                    </button>

                </div>

            </div>

            <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 mb-6">

                <p class="text-sm text-blue-800">
                    Permissions are initially selected based on the user's role.
                    You can change any permission below. Your selections will override the role defaults for this user.
                </p>

            </div>

            <div class="mb-5 flex items-center justify-between">

                <p class="text-sm font-medium text-payvora-navy">
                    Available permissions
                </p>

                <p class="text-sm text-payvora-muted">
                    <span id="selectedPermissionCount">
                        <?= count($selectedPermissions) ?>
                    </span>
                    selected
                </p>

            </div>

            <div class="space-y-6">

                <?php foreach ($permissionGroups as $groupName => $groupPermissions): ?>

                    <div class="border border-gray-200 rounded-xl overflow-hidden">

                        <div class="px-5 py-4 bg-gray-50 border-b border-gray-200">

                            <h3 class="font-semibold text-payvora-navy">
                                <?= e(ucwords(str_replace('_', ' ', $groupName))) ?>
                            </h3>

                        </div>

                        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">

                            <?php foreach ($groupPermissions as $permission): ?>

                                <?php
                                $permissionId = (int) $permission['id'];

                                $isChecked = in_array(
                                    $permissionId,
                                    $selectedPermissions,
                                    true
                                );
                                ?>

                                <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 hover:bg-gray-50 cursor-pointer">

                                    <input
                                        type="checkbox"
                                        name="permissions[]"
                                        value="<?= $permissionId ?>"
                                        class="permission-checkbox mt-1 w-4 h-4 rounded border-gray-300 text-payvora-primary focus:ring-payvora-primary"
                                        <?= $isChecked ? 'checked' : '' ?>
                                    >

                                    <span class="min-w-0">

                                        <span class="block text-sm font-medium text-payvora-navy">
                                            <?= e($permission['permission_name']) ?>
                                        </span>

                                        <?php if (!empty($permission['description'])): ?>

                                            <span class="block text-xs text-payvora-muted mt-1">
                                                <?= e($permission['description']) ?>
                                            </span>

                                        <?php endif; ?>

                                    </span>

                                </label>

                            <?php endforeach; ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

        <!-- Password -->
        <div class="p-6">

            <div class="flex items-center gap-2 mb-6">

                <i data-lucide="lock-keyhole" class="w-5 h-5 text-payvora-primary"></i>

                <h2 class="font-semibold text-payvora-navy">
                    Login Password
                </h2>

            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

                <div>

                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Password
                    </label>

                    <input
                        type="password"
                        name="password"
                        required
                        minlength="8"
                        autocomplete="new-password"
                        placeholder="Minimum 8 characters"
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary"
                    >

                </div>

                <div>

                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Confirm Password
                    </label>

                    <input
                        type="password"
                        name="confirm_password"
                        required
                        minlength="8"
                        autocomplete="new-password"
                        placeholder="Enter password again"
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary"
                    >

                </div>

            </div>

            <p class="text-xs text-payvora-muted mt-4">
                The password will be securely hashed before being saved.
            </p>

        </div>

        <!-- Actions -->
        <div class="px-6 py-5 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex flex-col-reverse sm:flex-row sm:justify-end gap-3">

            <a
                href="<?= e(app_url('users/index.php')) ?>"
                class="inline-flex justify-center items-center px-5 py-3 rounded-xl border border-gray-200 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50"
            >
                Cancel
            </a>

            <button
                type="submit"
                class="inline-flex justify-center items-center gap-2 px-5 py-3 rounded-xl bg-payvora-primary text-white text-sm font-medium hover:opacity-90"
            >

                <i data-lucide="user-plus" class="w-4 h-4"></i>
                Create User

            </button>

        </div>

    </form>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const permissionCheckboxes = document.querySelectorAll('.permission-checkbox');
    const selectedCount = document.getElementById('selectedPermissionCount');

    const roleDefaults = <?= json_encode(
        $roleDefaults,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const roleSelect = document.getElementById('userRole');

    function updatePermissionCount() {

        let count = 0;

        permissionCheckboxes.forEach(function (checkbox) {
            if (checkbox.checked) {
                count++;
            }
        });

        selectedCount.textContent = count;
    }

    // Select all permissions.
    document.getElementById('selectAllPermissions').addEventListener('click', function () {

        permissionCheckboxes.forEach(function (checkbox) {
            checkbox.checked = true;
        });

        updatePermissionCount();
    });

    // Clear all permissions.
    document.getElementById('clearAllPermissions').addEventListener('click', function () {

        permissionCheckboxes.forEach(function (checkbox) {
            checkbox.checked = false;
        });

        updatePermissionCount();
    });

    // Update defaults when the role changes.
    roleSelect.addEventListener('change', function () {

        const defaults = roleDefaults[this.value] || [];

        permissionCheckboxes.forEach(function (checkbox) {

            const permissionId = parseInt(checkbox.value, 10);

            checkbox.checked = defaults.includes(permissionId);
        });

        updatePermissionCount();
    });

    // Update count when individual permissions change.
    permissionCheckboxes.forEach(function (checkbox) {

        checkbox.addEventListener('change', updatePermissionCount);

    });

    updatePermissionCount();

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
