
<?php

$currentPage = basename($_SERVER['PHP_SELF']);
$currentDirectory = basename(dirname($_SERVER['PHP_SELF']));

$activeClass = 'bg-indigo-50 text-indigo-700 font-semibold';
$inactiveClass = 'text-gray-600 hover:bg-gray-100 hover:text-gray-900';

?>

<aside id="sidebar" class="fixed inset-y-0 left-0 z-50 w-64 bg-white border-r border-gray-200 flex flex-col transform -translate-x-full transition-transform duration-300 lg:translate-x-0 lg:static lg:inset-auto">

    <!-- Logo -->
    <div class="h-20 flex items-center px-6 border-b border-gray-100">
        <a href="<?= app_url('company/dashboard.php') ?>" class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center font-bold text-xl shadow-sm">
                P
            </div>

            <span class="text-xl font-bold tracking-tight text-gray-900">
                payvora
            </span>
        </a>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto px-4 py-6 space-y-7">

        <!-- Workspace -->
        <div>
            <p class="px-3 mb-3 text-xs font-semibold uppercase tracking-wider text-gray-400">
                Workspace
            </p>

            <div class="space-y-1">

                <a href="<?= app_url('company/dashboard.php') ?>"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition <?= $currentPage === 'dashboard.php' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="layout-dashboard" class="w-5 h-5"></i>
                    Dashboard
                </a>

                <a href="<?= app_url('employees/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition <?= $currentDirectory === 'employees' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="users" class="w-5 h-5"></i>
                    Employees
                </a>

                <a href="<?= app_url('payroll/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition <?= $currentDirectory === 'payroll' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="wallet" class="w-5 h-5"></i>
                    Payroll
                </a>

                <a href="<?= app_url('departments/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition <?= $currentDirectory === 'departments' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="building-2" class="w-5 h-5"></i>
                    Departments
                </a>

                <a href="<?= app_url('positions/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition <?= $currentDirectory === 'positions' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="briefcase-business" class="w-5 h-5"></i>
                    Job Positions
                </a>

                <a href="<?= app_url('attendance/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition <?= $currentDirectory === 'attendance' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="clock" class="w-5 h-5"></i>
                    Attendance
                </a>

                <a href="<?= app_url('leave/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition <?= $currentDirectory === 'leave' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="calendar-days" class="w-5 h-5"></i>
                    Leave Management
                </a>

            </div>
        </div>

        <!-- Management -->
        <div>
            <p class="px-3 mb-3 text-xs font-semibold uppercase tracking-wider text-gray-400">
                Management
            </p>

            <div class="space-y-1">

                <a href="<?= app_url('reports/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition <?= $currentDirectory === 'reports' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="chart-no-axes-combined" class="w-5 h-5"></i>
                    Reports
                </a>

                <a href="<?= app_url('settings/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm transition <?= $currentDirectory === 'settings' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="settings" class="w-5 h-5"></i>
                    Settings
                </a>

            </div>
        </div>

    </nav>

    <!-- Account Section -->
    <div class="p-4 border-t border-gray-100">

        <div class="flex items-center gap-3 px-2 py-3">

            <div class="w-10 h-10 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center font-semibold">
                <?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?>
            </div>

            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-gray-800 truncate">
                    <?= e($user['name'] ?? 'User') ?>
                </p>

                <p class="text-xs text-gray-500 truncate">
                    <?= e(ucwords(str_replace('_', ' ', $user['role'] ?? 'Employee'))) ?>
                </p>
            </div>

        </div>

        <a href="<?= app_url('logout.php') ?>"
           class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm text-gray-600 hover:bg-gray-100 hover:text-gray-900 transition">
            <i data-lucide="log-out" class="w-5 h-5"></i>
            Sign out
        </a>

    </div>

</aside>

<div id="sidebar-overlay" class="fixed inset-0 bg-gray-900/30 z-40 hidden lg:hidden"></div>
