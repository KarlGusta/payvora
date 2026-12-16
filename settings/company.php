
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();

$user = current_user();

if (!$user || empty($user['company_id'])) {
    http_response_code(403);
    exit('You do not have an associated company account.');
}

$companyId = (int) $user['company_id'];

$pageTitle = 'Company Profile';

$success = get_flash('success');
$error = get_flash('error');

// Load available countries.

$countries = $pdo->query("
    SELECT id, name, currency_code, timezone
    FROM countries
    WHERE is_active = 1
    ORDER BY name ASC
")->fetchAll();

// Handle profile updates.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $companyName = trim($_POST['company_name'] ?? '');
    $countryId = (int) ($_POST['country_id'] ?? 0);
    $registrationNumber = trim($_POST['registration_number'] ?? '');
    $taxNumber = trim($_POST['tax_number'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $website = trim($_POST['website'] ?? '');
    $address = trim($_POST['address'] ?? '');

    $errors = [];

    if ($companyName === '' || strlen($companyName) > 190) {
        $errors[] = 'Enter a valid company name.';
    }

    if ($countryId <= 0) {
        $errors[] = 'Please select a country.';
    }

    if (strlen($registrationNumber) > 100) {
        $errors[] = 'Registration number is too long.';
    }

    if (strlen($taxNumber) > 100) {
        $errors[] = 'Tax identification number is too long.';
    }

    if (
        $email !== '' &&
        (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 190
        )
    ) {
        $errors[] = 'Enter a valid company email address.';
    }

    if (strlen($phone) > 30) {
        $errors[] = 'Phone number is too long.';
    }

    if ($website !== '') {

        if (
            strlen($website) > 255 ||
            !filter_var($website, FILTER_VALIDATE_URL) ||
            !in_array(
                strtolower(parse_url($website, PHP_URL_SCHEME) ?? ''),
                ['http', 'https'],
                true
            )
        ) {
            $errors[] = 'Enter a valid website URL beginning with http:// or https://.';
        }
    }

    if (strlen($address) > 1000) {
        $errors[] = 'Company address is too long.';
    }

    // Get selected country and its currency configuration.

    $selectedCountry = null;

    if ($countryId > 0) {

        $stmt = $pdo->prepare("
            SELECT id, currency_code, timezone
            FROM countries
            WHERE id = ?
            AND is_active = 1
            LIMIT 1
        ");

        $stmt->execute([$countryId]);

        $selectedCountry = $stmt->fetch();

        if (!$selectedCountry) {
            $errors[] = 'The selected country is unavailable.';
        }
    }

    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                UPDATE companies
                SET
                    country_id = ?,
                    company_name = ?,
                    registration_number = ?,
                    tax_number = ?,
                    email = ?,
                    phone = ?,
                    website = ?,
                    address = ?,
                    currency_code = ?,
                    timezone = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");

            $stmt->execute([
                $countryId,
                $companyName,
                $registrationNumber !== '' ? $registrationNumber : null,
                $taxNumber !== '' ? $taxNumber : null,
                $email !== '' ? $email : null,
                $phone !== '' ? $phone : null,
                $website !== '' ? $website : null,
                $address !== '' ? $address : null,
                $selectedCountry['currency_code'],
                $selectedCountry['timezone'],
                $companyId
            ]);

            set_flash(
                'success',
                'Company profile updated successfully.'
            );

            redirect(app_url('settings/company.php'));

        } catch (Throwable $e) {

            error_log('Payvora company profile error: ' . $e->getMessage());

            set_flash(
                'error',
                'Unable to update the company profile. Please try again.'
            );

            redirect(app_url('settings/company.php'));
        }

    } else {

        set_flash('error', implode(' ', $errors));

        redirect(app_url('settings/company.php'));
    }
}

// Load company information.

$stmt = $pdo->prepare("
    SELECT
        c.*,
        co.name AS country_name
    FROM companies c
    LEFT JOIN countries co ON co.id = c.country_id
    WHERE c.id = ?
    LIMIT 1
");

$stmt->execute([$companyId]);

$company = $stmt->fetch();

if (!$company) {
    http_response_code(404);
    exit('Company profile not found.');
}

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-5 lg:p-8">

        <div class="max-w-5xl mx-auto">

            <!-- Page Heading -->

            <div class="mb-8">

                <h1 class="text-2xl font-bold text-gray-900">
                    Company Profile
                </h1>

                <p class="text-gray-500 mt-2">
                    Manage your company's business information and details.
                </p>

            </div>


            <!-- Notifications -->

            <?php if ($success): ?>

                <div class="mb-6 p-4 rounded-lg bg-green-50 border border-green-200 text-green-700 text-sm">
                    <?= e($success) ?>
                </div>

            <?php endif; ?>


            <?php if ($error): ?>

                <div class="mb-6 p-4 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
                    <?= e($error) ?>
                </div>

            <?php endif; ?>


            <!-- Company Information -->

            <form method="POST" action="<?= app_url('settings/company.php') ?>">

                <?= csrf_field() ?>

                <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">

                    <div class="p-6 border-b border-gray-100">

                        <h2 class="text-lg font-bold text-gray-900">
                            Business Information
                        </h2>

                        <p class="text-sm text-gray-500 mt-1">
                            Basic information about your organisation.
                        </p>

                    </div>


                    <div class="p-6 grid md:grid-cols-2 gap-6">

                        <!-- Company Name -->

                        <div class="md:col-span-2">

                            <label for="company_name" class="block text-sm font-medium text-gray-700 mb-2">
                                Company Name
                            </label>

                            <input
                                type="text"
                                name="company_name"
                                id="company_name"
                                value="<?= e($company['company_name']) ?>"
                                required
                                maxlength="190"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <!-- Registration Number -->

                        <div>

                            <label for="registration_number" class="block text-sm font-medium text-gray-700 mb-2">
                                Registration Number
                            </label>

                            <input
                                type="text"
                                name="registration_number"
                                id="registration_number"
                                value="<?= e($company['registration_number'] ?? '') ?>"
                                maxlength="100"
                                placeholder="Business registration number"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <!-- Tax Number -->

                        <div>

                            <label for="tax_number" class="block text-sm font-medium text-gray-700 mb-2">
                                Tax Identification Number
                            </label>

                            <input
                                type="text"
                                name="tax_number"
                                id="tax_number"
                                value="<?= e($company['tax_number'] ?? '') ?>"
                                maxlength="100"
                                placeholder="Tax identification number"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>

                    </div>

                </div>


                <!-- Contact Information -->

                <div class="bg-white border border-gray-200 rounded-xl overflow-hidden mt-6">

                    <div class="p-6 border-b border-gray-100">

                        <h2 class="text-lg font-bold text-gray-900">
                            Contact Information
                        </h2>

                        <p class="text-sm text-gray-500 mt-1">
                            How people can reach your organisation.
                        </p>

                    </div>


                    <div class="p-6 grid md:grid-cols-2 gap-6">

                        <div>

                            <label for="email" class="block text-sm font-medium text-gray-700 mb-2">
                                Company Email
                            </label>

                            <input
                                type="email"
                                name="email"
                                id="email"
                                value="<?= e($company['email'] ?? '') ?>"
                                maxlength="190"
                                placeholder="info@company.com"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div>

                            <label for="phone" class="block text-sm font-medium text-gray-700 mb-2">
                                Phone Number
                            </label>

                            <input
                                type="tel"
                                name="phone"
                                id="phone"
                                value="<?= e($company['phone'] ?? '') ?>"
                                maxlength="30"
                                placeholder="Company phone number"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div class="md:col-span-2">

                            <label for="website" class="block text-sm font-medium text-gray-700 mb-2">
                                Company Website
                            </label>

                            <input
                                type="url"
                                name="website"
                                id="website"
                                value="<?= e($company['website'] ?? '') ?>"
                                maxlength="255"
                                placeholder="https://www.company.com"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>


                        <div class="md:col-span-2">

                            <label for="address" class="block text-sm font-medium text-gray-700 mb-2">
                                Business Address
                            </label>

                            <textarea
                                name="address"
                                id="address"
                                rows="3"
                                maxlength="1000"
                                placeholder="Enter your company's physical address"
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-indigo-500"
                            ><?= e($company['address'] ?? '') ?></textarea>

                        </div>

                    </div>

                </div>


                <!-- Country and Currency -->

                <div class="bg-white border border-gray-200 rounded-xl overflow-hidden mt-6">

                    <div class="p-6 border-b border-gray-100">

                        <h2 class="text-lg font-bold text-gray-900">
                            Regional Settings
                        </h2>

                        <p class="text-sm text-gray-500 mt-1">
                            Configure your company's country, currency and timezone.
                        </p>

                    </div>


                    <div class="p-6 grid md:grid-cols-2 gap-6">

                        <div>

                            <label for="country_id" class="block text-sm font-medium text-gray-700 mb-2">
                                Country
                            </label>

                            <select
                                name="country_id"
                                id="country_id"
                                required
                                class="w-full px-4 py-3 border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500"
                            >

                                <?php foreach ($countries as $country): ?>

                                    <option
                                        value="<?= (int) $country['id'] ?>"
                                        data-currency="<?= e($country['currency_code']) ?>"
                                        data-timezone="<?= e($country['timezone']) ?>"
                                        <?= (int) $company['country_id'] === (int) $country['id'] ? 'selected' : '' ?>
                                    >
                                        <?= e($country['name']) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div>

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Company Currency
                            </label>

                            <div class="w-full px-4 py-3 bg-gray-50 border border-gray-200 rounded-lg">

                                <span id="currency-display" class="font-semibold text-gray-800">
                                    <?= e($company['currency_code']) ?>
                                </span>

                            </div>

                        </div>


                        <div class="md:col-span-2">

                            <label class="block text-sm font-medium text-gray-700 mb-2">
                                Timezone
                            </label>

                            <div class="px-4 py-3 bg-gray-50 border border-gray-200 rounded-lg">

                                <span id="timezone-display" class="text-sm text-gray-700">
                                    <?= e($company['timezone']) ?>
                                </span>

                            </div>

                            <p class="text-xs text-gray-400 mt-2">
                                Currency and timezone are configured automatically from the selected country.
                            </p>

                        </div>

                    </div>

                </div>


                <!-- Account Status -->

                <div class="bg-white border border-gray-200 rounded-xl p-6 mt-6">

                    <h2 class="text-lg font-bold text-gray-900 mb-4">
                        Company Account Status
                    </h2>

                    <div class="flex items-center justify-between">

                        <div>

                            <p class="text-sm font-medium text-gray-700">
                                Registration Status
                            </p>

                            <p class="text-xs text-gray-500 mt-1">
                                Your current company account status.
                            </p>

                        </div>

                        <span class="px-3 py-1 rounded-full text-xs font-semibold <?= $company['status'] === 'active' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700' ?>">
                            <?= e(ucwords(str_replace('_', ' ', $company['status']))) ?>
                        </span>

                    </div>

                </div>


                <!-- Save Button -->

                <div class="flex justify-end mt-6">

                    <button
                        type="submit"
                        class="bg-indigo-600 hover:bg-indigo-700 text-white px-7 py-3 rounded-lg font-semibold transition"
                    >
                        Save Company Profile
                    </button>

                </div>

            </form>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>


<script>

    const countrySelect = document.getElementById('country_id');
    const currencyDisplay = document.getElementById('currency-display');
    const timezoneDisplay = document.getElementById('timezone-display');

    countrySelect.addEventListener('change', function () {

        const selectedOption = this.options[this.selectedIndex];

        currencyDisplay.textContent =
            selectedOption.dataset.currency || '';

        timezoneDisplay.textContent =
            selectedOption.dataset.timezone || '';

    });

</script>
</body>
</html>
