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

    <main class="p-4 lg:p-6">

        <div class="mb-6">
            <h1 class="text-xl font-medium text-payvora-navy">
                Welcome, <?= e($user['name'] ?? 'User') ?>
            </h1>

            <p class="text-sm text-payvora-muted mt-1">
                Here's an overview of your workforce.
            </p>
        </div>

        <!-- Stats -->
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">

            <div class="dashboard-card">
                <p class="text-sm text-payvora-muted">Total Employees</p>
                <h2 class="text-2xl font-medium text-payvora-navy mt-2">0</h2>
                <p class="text-xs text-payvora-muted mt-1.5">Registered employees</p>
            </div>

            <div class="dashboard-card">
                <p class="text-sm text-payvora-muted">Departments</p>
                <h2 class="text-2xl font-medium text-payvora-navy mt-2">0</h2>
                <p class="text-xs text-payvora-muted mt-1.5">Company departments</p>
            </div>

            <div class="dashboard-card">
                <p class="text-sm text-payvora-muted">Pending Leave Requests</p>
                <h2 class="text-2xl font-medium text-payvora-navy mt-2">0</h2>
                <p class="text-xs text-payvora-muted mt-1.5">Awaiting approval</p>
            </div>

            <div class="dashboard-card">
                <p class="text-sm text-payvora-muted">Payroll Status</p>
                <h2 class="text-lg font-medium text-payvora-navy mt-2">Not Started</h2>
                <p class="text-xs text-payvora-muted mt-1.5">Current payroll period</p>
            </div>

        </div>

        <!-- Content panels -->
        <div class="grid lg:grid-cols-3 gap-4 mt-6">

            <div class="lg:col-span-2 surface p-5">

                <h3 class="text-sm font-medium text-payvora-navy mb-4">
                    Getting Started
                </h3>

                <div class="space-y-4">

                    <div class="flex items-start gap-3">
                        <div class="w-9 h-9 rounded-lg bg-payvora-light text-payvora-primary flex items-center justify-center shrink-0">
                            <i data-lucide="building-2" class="w-4 h-4"></i>
                        </div>

                        <div>
                            <p class="text-sm font-medium text-payvora-navy">Set up your company</p>
                            <p class="text-xs text-payvora-muted mt-0.5">Complete your company profile.</p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3">
                        <div class="w-9 h-9 rounded-lg bg-payvora-light text-payvora-primary flex items-center justify-center shrink-0">
                            <i data-lucide="users" class="w-4 h-4"></i>
                        </div>

                        <div>
                            <p class="text-sm font-medium text-payvora-navy">Add employees</p>
                            <p class="text-xs text-payvora-muted mt-0.5">Start building your workforce directory.</p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3">
                        <div class="w-9 h-9 rounded-lg bg-payvora-light text-payvora-primary flex items-center justify-center shrink-0">
                            <i data-lucide="wallet" class="w-4 h-4"></i>
                        </div>

                        <div>
                            <p class="text-sm font-medium text-payvora-navy">Configure payroll</p>
                            <p class="text-xs text-payvora-muted mt-0.5">Prepare your payroll settings.</p>
                        </div>
                    </div>

                </div>

            </div>

            <div class="surface p-5">

                <h3 class="text-sm font-medium text-payvora-navy mb-4">
                    Account Information
                </h3>

                <div class="space-y-3.5 text-sm">

                    <div>
                        <p class="text-xs text-payvora-muted">Name</p>
                        <p class="font-medium text-payvora-navy mt-0.5"><?= e($user['name'] ?? '') ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-payvora-muted">Email</p>
                        <p class="font-medium text-payvora-navy mt-0.5 break-all"><?= e($user['email'] ?? '') ?></p>
                    </div>

                    <div>
                        <p class="text-xs text-payvora-muted">Role</p>
                        <p class="font-medium text-payvora-navy mt-0.5">
                            <?= e(ucwords(str_replace('_', ' ', $user['role'] ?? ''))) ?>
                        </p>
                    </div>

                </div>

            </div>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
