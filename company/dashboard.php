
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();

$pageTitle = 'Dashboard';

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-5 lg:p-8">

        <div class="mb-8">
            <h1 class="text-2xl font-bold text-gray-900">
                Welcome, <?= e($user['name'] ?? 'User') ?>
            </h1>

            <p class="text-gray-500 mt-2">
                Here's an overview of your workforce.
            </p>
        </div>

        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-5">

            <div class="dashboard-card">
                <p class="text-sm text-gray-500">Total Employees</p>
                <h2 class="text-3xl font-bold mt-3">0</h2>
                <p class="text-xs text-gray-400 mt-2">Registered employees</p>
            </div>

            <div class="dashboard-card">
                <p class="text-sm text-gray-500">Departments</p>
                <h2 class="text-3xl font-bold mt-3">0</h2>
                <p class="text-xs text-gray-400 mt-2">Company departments</p>
            </div>

            <div class="dashboard-card">
                <p class="text-sm text-gray-500">Pending Leave Requests</p>
                <h2 class="text-3xl font-bold mt-3">0</h2>
                <p class="text-xs text-gray-400 mt-2">Awaiting approval</p>
            </div>

            <div class="dashboard-card">
                <p class="text-sm text-gray-500">Payroll Status</p>
                <h2 class="text-2xl font-bold mt-3">Not Started</h2>
                <p class="text-xs text-gray-400 mt-2">Current payroll period</p>
            </div>

        </div>

        <div class="grid lg:grid-cols-3 gap-6 mt-8">

            <div class="lg:col-span-2 bg-white border border-gray-200 rounded-xl p-6">

                <h3 class="font-bold text-gray-900 mb-5">
                    Getting Started
                </h3>

                <div class="space-y-5">

                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center">
                            <i data-lucide="building-2"></i>
                        </div>

                        <div>
                            <p class="font-semibold text-sm">Set up your company</p>
                            <p class="text-xs text-gray-500">Complete your company profile.</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 rounded-lg bg-green-50 text-green-600 flex items-center justify-center">
                            <i data-lucide="users"></i>
                        </div>

                        <div>
                            <p class="font-semibold text-sm">Add employees</p>
                            <p class="text-xs text-gray-500">Start building your workforce directory.</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center">
                            <i data-lucide="wallet"></i>
                        </div>

                        <div>
                            <p class="font-semibold text-sm">Configure payroll</p>
                            <p class="text-xs text-gray-500">Prepare your payroll settings.</p>
                        </div>
                    </div>

                </div>

            </div>

            <div class="bg-white border border-gray-200 rounded-xl p-6">

                <h3 class="font-bold text-gray-900 mb-4">
                    Account Information
                </h3>

                <div class="space-y-4 text-sm">

                    <div>
                        <p class="text-gray-400 text-xs">Name</p>
                        <p class="font-medium mt-1"><?= e($user['name'] ?? '') ?></p>
                    </div>

                    <div>
                        <p class="text-gray-400 text-xs">Email</p>
                        <p class="font-medium mt-1 break-all"><?= e($user['email'] ?? '') ?></p>
                    </div>

                    <div>
                        <p class="text-gray-400 text-xs">Role</p>
                        <p class="font-medium mt-1">
                            <?= e(ucwords(str_replace('_', ' ', $user['role'] ?? ''))) ?>
                        </p>
                    </div>

                </div>

            </div>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
