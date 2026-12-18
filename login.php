
<?php

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

if (is_logged_in()) {
    header('Location: ' . app_url('company/dashboard.php'));
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {

        $stmt = $pdo->prepare("
            SELECT id, name, email, password, role, status
            FROM users
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            $user &&
            password_verify($password, $user['password']) &&
            $user['status'] === 'active'
        ) {
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['logged_in'] = true;

            header('Location: ' . app_url('company/dashboard.php'));
            exit;

        } else {
            $error = 'Invalid email or password, or your account is inactive.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sign In | Payvora</title>

    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-slate-50 min-h-screen flex items-center justify-center px-4">

    <div class="w-full max-w-md">

        <div class="text-center mb-8">
            <a href="<?= htmlspecialchars(app_url('index.php')) ?>"
               class="text-3xl font-bold text-blue-700">
                Payvora
            </a>

            <p class="text-slate-500 mt-2">
                Sign in to manage your workforce and payroll.
            </p>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-8">

            <h1 class="text-2xl font-bold text-slate-900 mb-2">
                Welcome back
            </h1>

            <p class="text-slate-500 text-sm mb-6">
                Enter your account details to continue.
            </p>

            <?php if ($error): ?>
                <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-3 mb-5 text-sm">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">

                <?= csrf_field() ?>

                <div class="mb-5">
                    <label class="block text-sm font-medium text-slate-700 mb-2">
                        Email address
                    </label>

                    <input
                        type="email"
                        name="email"
                        value="<?= htmlspecialchars($email) ?>"
                        required
                        autocomplete="email"
                        class="w-full border border-slate-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="you@example.com"
                    >
                </div>

                <div class="mb-6">
                    <label class="block text-sm font-medium text-slate-700 mb-2">
                        Password
                    </label>

                    <input
                        type="password"
                        name="password"
                        required
                        autocomplete="current-password"
                        class="w-full border border-slate-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500"
                        placeholder="Enter your password"
                    >
                </div>

                <button
                    type="submit"
                    class="w-full bg-blue-700 hover:bg-blue-800 text-white font-semibold py-3 rounded-lg transition"
                >
                    Sign In
                </button>

            </form>

            <p class="text-center text-sm text-slate-500 mt-6">
                Don't have an account?
                <a href="<?= htmlspecialchars(app_url('register.php')) ?>"
                   class="text-blue-700 font-semibold hover:underline">
                    Create an account
                </a>
            </p>

        </div>

        <p class="text-center text-xs text-slate-400 mt-6">
            &copy; <?= date('Y') ?> Payvora. All rights reserved.
        </p>

    </div>

</body>
</html>
