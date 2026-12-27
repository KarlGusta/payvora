
<?php

/**
 * Check whether the logged-in user has one of the specified roles.
 */
function has_role(array|string $roles): bool
{
    $user = current_user();

    if (!$user) {
        return false;
    }

    $roles = (array) $roles;

    return in_array($user['role'], $roles, true);
}

/**
 * Restrict access to specified roles.
 */
function require_role(array|string $roles): void
{
    require_login();

    if (!has_role($roles)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

/**
 * Check whether a user has a specific permission.
 *
 * Individual user permissions override role permissions.
 * Platform Admin retains unrestricted platform access.
 */
function has_permission(string $permissionKey): bool
{
    global $pdo;

    $user = current_user();

    if (!$user) {
        return false;
    }

    // Platform administrators have protected platform access.
    if ($user['role'] === 'platform_admin') {
        return true;
    }

    $userId = (int) $user['id'];
    $companyId = (int) $user['company_id'];
    $role = $user['role'];

    // Find the permission ID.
    $stmt = $pdo->prepare("
        SELECT id
        FROM permissions
        WHERE permission_key = ?
        LIMIT 1
    ");

    $stmt->execute([$permissionKey]);

    $permission = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$permission) {
        return false;
    }

    $permissionId = (int) $permission['id'];

    // Check for an individual user permission override.
    $stmt = $pdo->prepare("
        SELECT is_allowed
        FROM user_permissions
        WHERE user_id = ?
          AND company_id = ?
          AND permission_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $userId,
        $companyId,
        $permissionId
    ]);

    $userPermission = $stmt->fetch(PDO::FETCH_ASSOC);

    // Individual permission takes priority over role permission.
    if ($userPermission !== false) {
        return (bool) $userPermission['is_allowed'];
    }

    // Fall back to permissions assigned to the user's role.
    $stmt = $pdo->prepare("
        SELECT id
        FROM role_permissions
        WHERE role = ?
          AND permission_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $role,
        $permissionId
    ]);

    return (bool) $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Require a specific permission.
 */
function require_permission(string $permissionKey): void
{
    require_login();

    if (!has_permission($permissionKey)) {
        http_response_code(403);
        exit('You do not have permission to perform this action.');
    }
}

/**
 * Convenience role checks.
 */
function is_platform_admin(): bool
{
    return has_role('platform_admin');
}

function is_company_admin(): bool
{
    return has_role('company_admin');
}

function is_hr_manager(): bool
{
    return has_role('hr_manager');
}

function is_payroll_manager(): bool
{
    return has_role('payroll_manager');
}

function is_employee(): bool
{
    return has_role('employee');
}
