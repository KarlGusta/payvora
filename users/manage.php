
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';

require_login();

if (
    !has_permission('users.edit') &&
    !has_permission('users.permissions')
) {
    http_response_code(403);
    exit('You do not have permission to manage users.');
}

$currentUser = current_user();

$companyId = (int) $currentUser['company_id'];
$currentUserId = (int) $currentUser['id'];

$targetUserId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$targetUserId) {
    http_response_code(400);
    exit('Invalid user ID.');
}

// Load the user, restricted to the current company.
$stmt = $pdo->prepare("
    SELECT id, company_id, name, email, role, status, last_login, created_at
    FROM users
    WHERE id = ?
      AND company_id = ?
    LIMIT 1
");

$stmt->execute([$targetUserId, $companyId]);

$managedUser = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$managedUser) {
    http_response_code(404);
    exit('User not found.');
}

// Company administrators cannot manage platform administrators.
if ($managedUser['role'] === 'platform_admin') {
    http_response_code(403);
    exit('You cannot manage a platform administrator.');
}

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

$canEditUser = has_permission('users.edit');
$canManagePermissions = has_permission('users.permissions');

$errors = [];

// Load all permissions.
$permissionsStmt = $pdo->query("
    SELECT id, permission_key, permission_name, permission_group, description
    FROM permissions
    ORDER BY permission_group ASC, permission_name ASC
");

$allPermissions = $permissionsStmt->fetchAll(PDO::FETCH_ASSOC);

// Load role defaults.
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

// Load individual permission overrides.
$overrideStmt = $pdo->prepare("
    SELECT permission_id, is_allowed
    FROM user_permissions
    WHERE user_id = ?
      AND company_id = ?
");

$overrideStmt->execute([$targetUserId, $companyId]);

$overrides = [];

foreach ($overrideStmt->fetchAll(PDO::FETCH_ASSOC) as $override) {
    $overrides[(int) $override['permission_id']] =
        (bool) $override['is_allowed'];
}

// Determine effective permissions.
$selectedPermissions = [];

foreach ($allPermissions as $permission) {

    $permissionId = (int) $permission['id'];

    if ($managedUser['role'] === 'company_admin') {
        $selectedPermissions[] = $permissionId;
        continue;
    }

    if (array_key_exists($permissionId, $overrides)) {

        if ($overrides[$permissionId]) {
            $selectedPermissions[] = $permissionId;
        }

    } elseif (
        in_array(
            $permissionId,
            $roleDefaults[$managedUser['role']] ?? [],
            true
        )
    ) {

        $selectedPermissions[] = $permissionId;
    }
}

// CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = generate_token();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            $csrfToken
        )
    ) {
        $errors[] = 'Invalid form submission. Please refresh and try again.';
    }

    $newName = trim($_POST['name'] ?? $managedUser['name']);
    $newEmail = strtolower(trim($_POST['email'] ?? $managedUser['email']));
    $newRole = trim($_POST['role'] ?? $managedUser['role']);
    $newStatus = trim($_POST['status'] ?? $managedUser['status']);

    // Validate profile details.
    if ($canEditUser) {

        if ($newName === '' || mb_strlen($newName) > 150) {
            $errors[] = 'Enter a valid name of up to 150 characters.';
        }

        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        } elseif (mb_strlen($newEmail) > 190) {
            $errors[] = 'The email address is too long.';
        }

        if (!in_array($newRole, $allowedRoles, true)) {
            $errors[] = 'Select a valid user role.';
        }

        if (!in_array($newStatus, $allowedStatuses, true)) {
            $errors[] = 'Select a valid account status.';
        }

        // Prevent changing the currently logged-in account to another role.
        if (
            $targetUserId === $currentUserId &&
            $newRole !== $managedUser['role']
        ) {
            $errors[] = 'You cannot change your own role here.';
        }

        // Check email uniqueness.
        if (empty($errors)) {

            $emailStmt = $pdo->prepare("
                SELECT id
                FROM users
                WHERE email = ?
                  AND id != ?
                LIMIT 1
            ");

            $emailStmt->execute([$newEmail, $targetUserId]);

            if ($emailStmt->fetch()) {
                $errors[] = 'Another account already uses this email address.';
            }
        }

    } else {

        $newName = $managedUser['name'];
        $newEmail = $managedUser['email'];
        $newRole = $managedUser['role'];
        $newStatus = $managedUser['status'];
    }

    // Read selected permissions.
    $submittedPermissions = $_POST['permissions'] ?? [];

    if (!is_array($submittedPermissions)) {
        $submittedPermissions = [];
        $errors[] = 'Invalid permissions submitted.';
    }

    $validPermissionIds = array_map(
        fn($permission) => (int) $permission['id'],
        $allPermissions
    );

    $newSelectedPermissions = [];

    foreach ($submittedPermissions as $permissionId) {

        if (
            !filter_var($permissionId, FILTER_VALIDATE_INT) ||
            !in_array((int) $permissionId, $validPermissionIds, true)
        ) {
            $errors[] = 'One or more selected permissions are invalid.';
            break;
        }

        $newSelectedPermissions[] = (int) $permissionId;
    }

    $newSelectedPermissions = array_values(
        array_unique($newSelectedPermissions)
    );

    // Company Admin always retains all permissions.
    if ($newRole === 'company_admin') {
        $newSelectedPermissions = $validPermissionIds;
    }

    if ($canManagePermissions && $newRole !== 'company_admin') {

        // Permissions are explicitly saved as allowed or denied.
        // An empty selection means no permissions.
    } elseif (!$canManagePermissions) {

        // Preserve existing permissions if the current user cannot edit them.
        $newSelectedPermissions = $selectedPermissions;
    }

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            // Update account information.
            if ($canEditUser) {

                $updateStmt = $pdo->prepare("
                    UPDATE users
                    SET name = ?,
                        email = ?,
                        role = ?,
                        status = ?
                    WHERE id = ?
                      AND company_id = ?
                ");

                $updateStmt->execute([
                    $newName,
                    $newEmail,
                    $newRole,
                    $newStatus,
                    $targetUserId,
                    $companyId
                ]);
            }

            // Save individual permission decisions.
            if ($canManagePermissions) {

                $deleteStmt = $pdo->prepare("
                    DELETE FROM user_permissions
                    WHERE user_id = ?
                      AND company_id = ?
                ");

                $deleteStmt->execute([
                    $targetUserId,
                    $companyId
                ]);

                $insertStmt = $pdo->prepare("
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
                        $newSelectedPermissions,
                        true
                    ) ? 1 : 0;

                    $insertStmt->execute([
                        $companyId,
                        $targetUserId,
                        $permissionId,
                        $isAllowed,
                        $currentUserId
                    ]);
                }
            }

            $pdo->commit();

            // Refresh the current session if the user edited their own details.
            if ($targetUserId === $currentUserId) {
                unset($_SESSION['user']);
            }

            $_SESSION['csrf_token'] = generate_token();

            set_flash(
                'success',
                'User account and permissions updated successfully.'
            );

            redirect(app_url('users/manage.php?id=' . $targetUserId));

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('User management update failed: ' . $e->getMessage());

            $errors[] = 'Unable to save changes. Please try again.';
        }
    }

    // Keep submitted values visible after validation errors.
    if ($canEditUser) {
        $managedUser['name'] = $newName;
        $managedUser['email'] = $newEmail;
        $managedUser['role'] = $newRole;
        $managedUser['status'] = $newStatus;
    }

    $selectedPermissions = $newSelectedPermissions;
}

// Group permissions.
$permissionGroups = [];

foreach ($allPermissions as $permission) {

    $group = $permission['permission_group'];

    if (!isset($permissionGroups[$group])) {
        $permissionGroups[$group] = [];
    }

    $permissionGroups[$group][] = $permission;
}

$pageTitle = 'Manage User';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <div class="flex items-center gap-3 mb-8">

        <a href="<?= e(app_url('users/index.php')) ?>"
           class="w-10 h-10 flex items-center justify-center rounded-xl border border-gray-200 bg-white hover:bg-gray-50">

            <i data-lucide="arrow-left" class="w-5 h-5"></i>

        </a>

        <div>

            <h1 class="text-2xl font-semibold text-payvora-navy">
                Manage User
            </h1>

            <p class="text-sm text-payvora-muted mt-1">
                Update account details and control access rights.
            </p>

        </div>

    </div>

    <?php if (!empty($errors)): ?>

        <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">

            <p class="font-medium text-red-800 mb-2">
                Please correct the following:
            </p>

            <ul class="list-disc pl-5 text-sm text-red-700 space-y-1">

                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>

    <form method="POST"
          action="<?= e(app_url('users/manage.php?id=' . $targetUserId)) ?>"
          class="bg-white border border-gray-100 rounded-2xl shadow-sm">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION['csrf_token']) ?>"
        >

        <!-- Account information -->
        <div class="p-6 border-b border-gray-100">

            <div class="flex items-center gap-2 mb-6">

                <i data-lucide="user-round" class="w-5 h-5 text-payvora-primary"></i>

                <h2 class="font-semibold text-payvora-navy">
                    Account Information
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
                        value="<?= e($managedUser['name']) ?>"
                        <?= !$canEditUser ? 'readonly' : '' ?>
                        required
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
                        value="<?= e($managedUser['email']) ?>"
                        <?= !$canEditUser ? 'readonly' : '' ?>
                        required
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary"
                    >

                </div>

                <div>

                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        User Role
                    </label>

                    <select
                        name="role"
                        id="userRole"
                        <?= !$canEditUser || $targetUserId === $currentUserId ? 'disabled' : '' ?>
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm bg-white"
                    >

                        <?php foreach ($allowedRoles as $availableRole): ?>

                            <option
                                value="<?= e($availableRole) ?>"
                                <?= $managedUser['role'] === $availableRole ? 'selected' : '' ?>
                            >
                                <?= e(ucwords(str_replace('_', ' ', $availableRole))) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <?php if (!$canEditUser || $targetUserId === $currentUserId): ?>
                        <input type="hidden" name="role" value="<?= e($managedUser['role']) ?>">
                    <?php endif; ?>

                </div>

                <div>

                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Account Status
                    </label>

                    <select
                        name="status"
                        <?= !$canEditUser || $targetUserId === $currentUserId ? 'disabled' : '' ?>
                        class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm bg-white"
                    >

                        <?php foreach ($allowedStatuses as $availableStatus): ?>

                            <option
                                value="<?= e($availableStatus) ?>"
                                <?= $managedUser['status'] === $availableStatus ? 'selected' : '' ?>
                            >
                                <?= e(ucfirst($availableStatus)) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <?php if (!$canEditUser || $targetUserId === $currentUserId): ?>
                        <input type="hidden" name="status" value="<?= e($managedUser['status']) ?>">
                    <?php endif; ?>

                </div>

            </div>

            <?php if ($targetUserId === $currentUserId): ?>

                <p class="text-xs text-amber-700 mt-4">
                    You cannot change your own role or account status from this page.
                </p>

            <?php endif; ?>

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
                        Select the rights this user should have.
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

            <?php if ($managedUser['role'] === 'company_admin'): ?>

                <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 mb-6">

                    <p class="text-sm text-blue-800">
                        Company Admin has full access to all permissions. These rights cannot be removed from a Company Admin account.
                    </p>

                </div>

            <?php else: ?>

                <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 mb-6">

                    <p class="text-sm text-blue-800">
                        These selections override the default permissions assigned to the user's role.
                    </p>

                </div>

            <?php endif; ?>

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

                                $isLocked = (
                                    $managedUser['role'] === 'company_admin'
                                );
                                ?>

                                <label class="flex items-start gap-3 p-3 rounded-lg border border-gray-100 hover:bg-gray-50 cursor-pointer">

                                    <input
                                        type="checkbox"
                                        name="permissions[]"
                                        value="<?= $permissionId ?>"
                                        class="permission-checkbox mt-1 w-4 h-4 rounded border-gray-300 text-payvora-primary focus:ring-payvora-primary"
                                        <?= $isChecked ? 'checked' : '' ?>
                                        <?= $isLocked || !$canManagePermissions ? 'disabled' : '' ?>
                                    >

                                    <?php if ($isLocked || !$canManagePermissions): ?>
                                        <input
                                            type="hidden"
                                            name="permissions[]"
                                            value="<?= $permissionId ?>"
                                            <?= $isChecked ? '' : 'disabled' ?>
                                        >
                                    <?php endif; ?>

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

        <!-- Account details -->
        <div class="p-6 border-b border-gray-100">

            <h2 class="font-semibold text-payvora-navy mb-4">
                Account Details
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                <div>
                    <p class="text-xs text-payvora-muted">Created</p>
                    <p class="text-sm font-medium text-payvora-navy mt-1">
                        <?= e($managedUser['created_at']) ?>
                    </p>
                </div>

                <div>
                    <p class="text-xs text-payvora-muted">Last Login</p>
                    <p class="text-sm font-medium text-payvora-navy mt-1">
                        <?= !empty($managedUser['last_login']) ? e($managedUser['last_login']) : 'Never' ?>
                    </p>
                </div>

            </div>

        </div>

        <!-- Actions -->
        <div class="px-6 py-5 bg-gray-50 rounded-b-2xl flex flex-col-reverse sm:flex-row sm:justify-end gap-3">

            <a
                href="<?= e(app_url('users/index.php')) ?>"
                class="inline-flex justify-center items-center px-5 py-3 rounded-xl border border-gray-200 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50"
            >
                Back
            </a>

            <button
                type="submit"
                class="inline-flex justify-center items-center gap-2 px-5 py-3 rounded-xl bg-payvora-primary text-white text-sm font-medium hover:opacity-90"
            >

                <i data-lucide="save" class="w-4 h-4"></i>
                Save Changes

            </button>

        </div>

    </form>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const checkboxes = document.querySelectorAll('.permission-checkbox');
    const selectedCount = document.getElementById('selectedPermissionCount');

    const roleSelect = document.getElementById('userRole');

    const roleDefaults = <?= json_encode(
        $roleDefaults,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const isCompanyAdmin = <?= json_encode(
        $managedUser['role'] === 'company_admin'
    ) ?>;

    const canManagePermissions = <?= json_encode($canManagePermissions) ?>;

    function updateCount() {

        let count = 0;

        checkboxes.forEach(function (checkbox) {
            if (checkbox.checked) {
                count++;
            }
        });

        selectedCount.textContent = count;
    }

    document.getElementById('selectAllPermissions').addEventListener('click', function () {

        checkboxes.forEach(function (checkbox) {
            if (!checkbox.disabled) {
                checkbox.checked = true;
            }
        });

        updateCount();
    });

    document.getElementById('clearAllPermissions').addEventListener('click', function () {

        checkboxes.forEach(function (checkbox) {
            if (!checkbox.disabled) {
                checkbox.checked = false;
            }
        });

        updateCount();
    });

    checkboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', updateCount);
    });

    if (roleSelect && canManagePermissions && !isCompanyAdmin) {

        roleSelect.addEventListener('change', function () {

            const defaults = roleDefaults[this.value] || [];

            checkboxes.forEach(function (checkbox) {

                const permissionId = parseInt(checkbox.value, 10);

                checkbox.checked = defaults.includes(permissionId);
            });

            updateCount();
        });
    }

    updateCount();

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
