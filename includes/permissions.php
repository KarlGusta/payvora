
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
 * Display a professional access-denied page.
 */
function show_access_denied(): void
{
    http_response_code(403);

    $appName = defined('APP_NAME') ? APP_NAME : 'Payvora';
    $dashboardUrl = function_exists('app_url')
        ? app_url('company/dashboard.php')
        : '/payvora/company/dashboard.php';

    $appName = htmlspecialchars($appName, ENT_QUOTES, 'UTF-8');
    $dashboardUrl = htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8');

    exit(<<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Access Restricted | {$appName}</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: #f4f7fb;
            color: #172033;
            font-family: Inter, -apple-system, BlinkMacSystemFont,
                "Segoe UI", sans-serif;
        }

        .page {
            width: 100%;
            max-width: 520px;
        }

        .brand {
            text-align: center;
            margin-bottom: 28px;
            font-size: 25px;
            font-weight: 800;
            letter-spacing: -1px;
            color: #172554;
        }

        .brand span {
            color: #2563eb;
        }

        .card {
            background: #ffffff;
            border: 1px solid #e5eaf2;
            border-radius: 18px;
            padding: 42px 36px;
            text-align: center;
            box-shadow: 0 12px 40px rgba(15, 23, 42, 0.06);
        }

        .icon {
            width: 76px;
            height: 76px;
            margin: 0 auto 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #fff1f2;
            color: #e11d48;
        }

        .icon svg {
            width: 38px;
            height: 38px;
        }

        .status {
            display: inline-block;
            padding: 6px 12px;
            margin-bottom: 18px;
            border-radius: 20px;
            background: #fff1f2;
            color: #be123c;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        h1 {
            margin-bottom: 12px;
            font-size: 28px;
            font-weight: 750;
            letter-spacing: -0.8px;
        }

        .description {
            color: #64748b;
            font-size: 15px;
            line-height: 1.7;
            margin-bottom: 25px;
        }

        .help {
            padding: 15px;
            margin-bottom: 26px;
            border: 1px solid #e8edf5;
            border-radius: 10px;
            background: #f8fafc;
            color: #64748b;
            font-size: 13px;
            line-height: 1.6;
        }

        .button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 48px;
            padding: 12px 20px;
            border-radius: 9px;
            background: #2563eb;
            color: #ffffff;
            text-decoration: none;
            font-size: 14px;
            font-weight: 650;
            transition: background 0.2s ease;
        }

        .button:hover {
            background: #1d4ed8;
        }

        .footer {
            margin-top: 24px;
            text-align: center;
            color: #94a3b8;
            font-size: 12px;
        }

        @media (max-width: 480px) {
            .card {
                padding: 32px 22px;
            }

            h1 {
                font-size: 24px;
            }
        }
    </style>
</head>

<body>

    <main class="page">

        <div class="brand">
            PAY<span>VORA</span>
        </div>

        <section class="card">

            <div class="icon">
                <svg viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="1.7"
                    stroke-linecap="round" stroke-linejoin="round"
                    aria-hidden="true">
                    <path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.1 7.5 9.5
                        4.3-1.4 7.5-4.9 7.5-9.5V6L12 3Z"/>
                    <path d="M12 8v5"/>
                    <path d="M12 16.5h.01"/>
                </svg>
            </div>

            <div class="status">ERROR 403 · FORBIDDEN</div>

            <h1>Access restricted</h1>

            <p class="description">
                You don't have permission to access this page.
                Your account may not have the required access rights.
            </p>

            <div class="help">
                If you believe you should have access to this page,
                please contact your company administrator to review
                your account permissions.
            </div>

            <a href="{$dashboardUrl}" class="button">
                Return to Dashboard
            </a>

        </section>

        <div class="footer">
            &copy; {$appName}. All rights reserved.
        </div>

    </main>

</body>
</html>
HTML);
}

/**
 * Restrict access to specified roles.
 */
function require_role(array|string $roles): void
{
    require_login();

    if (!has_role($roles)) {
        show_access_denied();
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
        show_access_denied();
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
