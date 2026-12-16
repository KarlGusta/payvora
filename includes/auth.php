
<?php

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']) &&
           !empty($_SESSION['user_id']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('error', 'Please log in to continue.');
        redirect(app_url('login.php'));
    }
}

function require_guest(): void
{
    if (is_logged_in()) {
        redirect(app_url('company/dashboard.php'));
    }
}

function current_user(): ?array
{
    global $pdo;

    if (!is_logged_in()) {
        return null;
    }

    if (isset($_SESSION['user'])) {
        return $_SESSION['user'];
    }

    $stmt = $pdo->prepare("
        SELECT id, name, email, role, company_id
        FROM users
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$_SESSION['user_id']]);

    $user = $stmt->fetch();

    if (!$user) {
        unset($_SESSION['user_id'], $_SESSION['user']);
        return null;
    }

    $_SESSION['user'] = $user;

    return $user;
}

function logout_user(): void
{
    unset(
        $_SESSION['user_id'],
        $_SESSION['user']
    );

    session_regenerate_id(true);
}
