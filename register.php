
<?php

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

require_guest();

$pageTitle = 'Create Your Account';
$error = get_flash('error');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $companyName = trim($_POST['company_name'] ?? '');
    $countryId = (int) ($_POST['country_id'] ?? 0);
    $phone = trim($_POST['phone'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $passwordConfirmation = $_POST['password_confirmation'] ?? '';

    $errors = [];

    // Validate company information.

    if ($companyName === '' || strlen($companyName) > 190) {
        $errors[] = 'Please enter a valid company name.';
    }

    if ($countryId <= 0) {
        $errors[] = 'Please select your country.';
    }

    if (strlen($phone) > 30) {
        $errors[] = 'The company phone number is too long.';
    }

    // Validate administrator information.

    if ($name === '' || strlen($name) > 150) {
        $errors[] = 'Please enter your full name.';
    }

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 190
    ) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Password must contain at least 8 characters.';
    }

    if ($password !== $passwordConfirmation) {
        $errors[] = 'Your passwords do not match.';
    }

    // Verify selected country.

    $country = null;

    if ($countryId > 0) {

        $stmt = $pdo->prepare("
            SELECT id, name, currency_code, timezone
            FROM countries
            WHERE id = ?
            AND is_active = 1
            LIMIT 1
        ");

        $stmt->execute([$countryId]);

        $country = $stmt->fetch();

        if (!$country) {
            $errors[] = 'The selected country is unavailable.';
        }
    }

    // Check email availability.

    if (empty($errors)) {

        $stmt = $pdo->prepare("
            SELECT id
            FROM users
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $errors[] = 'This email address is already registered.';
        }
    }

    if (!empty($errors)) {

        set_flash('error', implode(' ', $errors));

        redirect(app_url('register.php'));
    }

    try {

        $pdo->beginTransaction();

        // Generate a unique company slug.

        $slugBase = strtolower($companyName);

        $convertedSlug = iconv(
            'UTF-8',
            'ASCII//TRANSLIT//IGNORE',
            $slugBase
        );

        if ($convertedSlug !== false) {
            $slugBase = $convertedSlug;
        }

        $slugBase = preg_replace('/[^a-z0-9]+/', '-', $slugBase);
        $slugBase = trim($slugBase, '-');

        if ($slugBase === '') {
            $slugBase = 'company';
        }

        $slug = $slugBase;
        $counter = 1;

        $checkSlug = $pdo->prepare("
            SELECT id
            FROM companies
            WHERE slug = ?
            LIMIT 1
        ");

        while (true) {

            $checkSlug->execute([$slug]);

            if (!$checkSlug->fetch()) {
                break;
            }

            $counter++;
            $slug = $slugBase . '-' . $counter;
        }

        // Create company account.

        $stmt = $pdo->prepare("
            INSERT INTO companies (
                country_id,
                company_name,
                slug,
                email,
                phone,
                currency_code,
                timezone,
                status,
                created_at,
                updated_at
            ) VALUES (
                :country_id,
                :company_name,
                :slug,
                :email,
                :phone,
                :currency_code,
                :timezone,
                'pending',
                NOW(),
                NOW()
            )
        ");

        $stmt->execute([
            ':country_id' => $country['id'],
            ':company_name' => $companyName,
            ':slug' => $slug,
            ':email' => $email,
            ':phone' => $phone !== '' ? $phone : null,
            ':currency_code' => $country['currency_code'],
            ':timezone' => $country['timezone']
        ]);

        $companyId = (int) $pdo->lastInsertId();

        // Hash administrator password.

        $passwordHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        // Create company administrator.

        $stmt = $pdo->prepare("
            INSERT INTO users (
                company_id,
                name,
                email,
                password,
                role,
                status,
                created_at,
                updated_at
            ) VALUES (
                :company_id,
                :name,
                :email,
                :password,
                'company_admin',
                'active',
                NOW(),
                NOW()
            )
        ");

        $stmt->execute([
            ':company_id' => $companyId,
            ':name' => $name,
            ':email' => $email,
            ':password' => $passwordHash
        ]);

        $userId = (int) $pdo->lastInsertId();

        // Commit database transaction.

        $pdo->commit();

        // Authenticate the new administrator.

        session_regenerate_id(true);

        $_SESSION['user_id'] = $userId;

        $_SESSION['user'] = [
            'id' => $userId,
            'company_id' => $companyId,
            'name' => $name,
            'email' => $email,
            'role' => 'company_admin'
        ];

        set_flash(
            'success',
            'Your company account has been created successfully.'
        );

        redirect(app_url('company/dashboard.php'));

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'Payvora registration error: ' . $e->getMessage()
        );

        set_flash(
            'error',
            'Registration failed. Please try again or contact support.'
        );

        redirect(app_url('register.php'));
    }
}

// Load available countries.

$countries = $pdo->query("
    SELECT id, name, currency_code
    FROM countries
    WHERE is_active = 1
    ORDER BY name ASC
")->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?> | Payvora</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

</head>

<body class="min-h-screen bg-gray-50 font-sans text-gray-800">

    <div class="min-h-screen grid lg:grid-cols-2">

        <!-- Left Section -->

        <div class="hidden lg:flex flex-col justify-between bg-gray-950 text-white p-14">

            <a href="<?= app_url() ?>" class="flex items-center gap-3">

                <div class="w-11 h-11 bg-indigo-600 rounded-xl flex items-center justify-center text-xl font-bold">
                    P
                </div>

                <span class="text-2xl font-extrabold">payvora</span>

            </a>

            <div class="max-w-lg">

                <p class="text-indigo-400 text-sm font-semibold uppercase tracking-widest">
                    One Platform. Every Employee. Every Country.
                </p>

                <h1 class="text-5xl font-extrabold leading-tight mt-6">
                    Better HR management starts here.
                </h1>

                <p class="text-gray-400 text-lg leading-relaxed mt-6">
                    Bring employee records, payroll, attendance and
                    workforce management together in one platform.
                </p>

                <div class="mt-10 space-y-5 text-sm text-gray-300">

                    <div class="flex items-center gap-3">
                        <span class="text-indigo-400">✓</span>
                        Centralised employee management
                    </div>

                    <div class="flex items-center gap-3">
                        <span class="text-indigo-400">✓</span>
                        Country-specific payroll configuration
                    </div>

                    <div class="flex items-center gap-3">
                        <span class="text-indigo-400">✓</span>
                        Organised workforce operations
                    </div>

                </div>

            </div>

            <p class="text-xs text-gray-500">
                &copy; <?= date('Y') ?> Payvora. All rights reserved.
            </p>

        </div>


        <!-- Registration Form -->

        <div class="flex items-center justify-center px-6 py-12">

            <div class="w-full max-w-xl">

                <div class="lg:hidden mb-10">

                    <a href="<?= app_url() ?>" class="flex items-center gap-3">

                        <div class="w-10 h-10 bg-indigo-600 rounded-xl flex items-center justify-center text-white font-bold text-xl">
                            P
                        </div>

                        <span class="text-2xl font-extrabold text-gray-900">
                            payvora
                        </span>

                    </a>

                </div>


                <div class="mb-8">

                    <p class="text-indigo-600 text-sm font-semibold">
                        GET STARTED
                    </p>

                    <h2 class="text-3xl font-extrabold text-gray-950 mt-3">
                        Create your account
                    </h2>

                    <p class="text-gray-500 mt-3">
                        Register your business and start managing your workforce.
                    </p>

                </div>


                <?php if ($error): ?>

                    <div class="mb-6 p-4 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
                        <?= e($error) ?>
                    </div>

                <?php endif; ?>


                <form action="<?= app_url('register.php') ?>" method="POST" class="space-y-5">

                    <?= csrf_field() ?>


                    <!-- Company Information -->

                    <div>

                        <h3 class="font-bold text-gray-900 mb-4">
                            Company Information
                        </h3>

                        <div class="space-y-4">

                            <div>

                                <label for="company_name" class="block text-sm font-medium text-gray-700 mb-2">
                                    Company Name
                                </label>

                                <input
                                    type="text"
                                    id="company_name"
                                    name="company_name"
                                    required
                                    maxlength="190"
                                    placeholder="e.g. Acme Limited"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                >

                            </div>


                            <div>

                                <label for="country_id" class="block text-sm font-medium text-gray-700 mb-2">
                                    Country
                                </label>

                                <select
                                    id="country_id"
                                    name="country_id"
                                    required
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                >

                                    <option value="">Select your country</option>

                                    <?php foreach ($countries as $country): ?>

                                        <option
                                            value="<?= (int) $country['id'] ?>"
                                            data-currency="<?= e($country['currency_code']) ?>"
                                        >
                                            <?= e($country['name']) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                                <p id="currency-display" class="text-xs text-gray-500 mt-2">
                                    Your company's currency will be configured automatically.
                                </p>

                            </div>


                            <div>

                                <label for="phone" class="block text-sm font-medium text-gray-700 mb-2">
                                    Company Phone Number
                                </label>

                                <input
                                    type="tel"
                                    id="phone"
                                    name="phone"
                                    maxlength="30"
                                    placeholder="Company phone number"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                >

                            </div>

                        </div>

                    </div>


                    <!-- Administrator Information -->

                    <div class="border-t border-gray-200 pt-5">

                        <h3 class="font-bold text-gray-900 mb-4">
                            Administrator Information
                        </h3>

                        <div class="space-y-4">

                            <div>

                                <label for="name" class="block text-sm font-medium text-gray-700 mb-2">
                                    Your Full Name
                                </label>

                                <input
                                    type="text"
                                    id="name"
                                    name="name"
                                    required
                                    maxlength="150"
                                    autocomplete="name"
                                    placeholder="Enter your full name"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                >

                            </div>


                            <div>

                                <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                                    Work Email Address
                                </label>

                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    required
                                    maxlength="190"
                                    autocomplete="email"
                                    placeholder="you@company.com"
                                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                >

                            </div>


                            <div class="grid sm:grid-cols-2 gap-4">

                                <div>

                                    <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                                        Password
                                    </label>

                                    <input
                                        type="password"
                                        id="password"
                                        name="password"
                                        required
                                        minlength="8"
                                        autocomplete="new-password"
                                        placeholder="At least 8 characters"
                                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                    >

                                </div>


                                <div>

                                    <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-2">
                                        Confirm Password
                                    </label>

                                    <input
                                        type="password"
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        required
                                        minlength="8"
                                        autocomplete="new-password"
                                        placeholder="Repeat password"
                                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                    >

                                </div>

                            </div>

                        </div>

                    </div>


                    <button
                        type="submit"
                        class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-4 rounded-lg transition"
                    >
                        Create Company Account
                    </button>


                    <p class="text-center text-sm text-gray-500">
                        Already have an account?

                        <a href="<?= app_url('login.php') ?>" class="text-indigo-600 font-semibold hover:text-indigo-700">
                            Log in
                        </a>
                    </p>

                </form>

            </div>

        </div>

    </div>


    <script>

        const countrySelect = document.getElementById('country_id');
        const currencyDisplay = document.getElementById('currency-display');

        countrySelect.addEventListener('change', function () {

            const selectedOption = this.options[this.selectedIndex];
            const currency = selectedOption.dataset.currency;

            if (currency) {
                currencyDisplay.textContent = 'Company currency: ' + currency;
            } else {
                currencyDisplay.textContent =
                    "Your company's currency will be configured automatically.";
            }

        });

    </script>

</body>
</html>
