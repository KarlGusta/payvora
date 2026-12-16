
<?php

function has_role(array|string $roles): bool
{
    $user = current_user();

    if (!$user) {
        return false;
    }

    $roles = (array) $roles;

    return in_array($user['role'], $roles, true);
}

function require_role(array|string $roles): void
{
    require_login();

    if (!has_role($roles)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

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
