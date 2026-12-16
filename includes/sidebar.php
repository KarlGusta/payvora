<?php

$currentPage = basename($_SERVER['PHP_SELF']);
$currentDirectory = basename(dirname($_SERVER['PHP_SELF']));

// Gmail-inspired active / inactive states
$activeClass = 'bg-payvora-light text-payvora-primary font-medium';
$inactiveClass = 'text-payvora-muted hover:bg-payvora-subtle hover:text-payvora-navy';

?>

<aside id="sidebar" class="fixed inset-y-0 left-0 z-50 w-64 bg-white border-r border-payvora-border flex flex-col transform -translate-x-full transition-transform duration-300 lg:translate-x-0 lg:static lg:inset-auto">

    <!-- Logo -->
    <div class="h-16 flex items-center px-5 border-b border-payvora-border">
        <a href="<?= app_url('company/dashboard.php') ?>" class="flex items-center gap-3 group">
            <div class="w-9 h-9 rounded-lg bg-payvora-primary text-white flex items-center justify-center font-semibold text-lg shadow-soft">
                P
            </div>

            <span class="text-lg font-semibold tracking-tight text-payvora-navy group-hover:text-payvora-primary transition-colors">
                payvora
            </span>
        </a>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto px-3 py-5 space-y-6">

        <!-- Workspace -->
        <div>
            <p class="px-3 mb-2 text-2xs font-medium uppercase tracking-wider text-payvora-muted">
                Workspace
            </p>

            <div class="space-y-0.5">

                <a href="<?= app_url('company/dashboard.php') ?>"
                   class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition-colors duration-150 <?= $currentPage === 'dashboard.php' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="layout-dashboard" class="w-[18px] h-[18px] shrink-0"></i>
                    Dashboard
                </a>

                <a href="<?= app_url('employees/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition-colors duration-150 <?= $currentDirectory === 'employees' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="users" class="w-[18px] h-[18px] shrink-0"></i>
                    Employees
                </a>

                <a href="<?= app_url('payroll/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition-colors duration-150 <?= $currentDirectory === 'payroll' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="wallet" class="w-[18px] h-[18px] shrink-0"></i>
                    Payroll
                </a>

                <a href="<?= app_url('departments/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition-colors duration-150 <?= $currentDirectory === 'departments' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="building-2" class="w-[18px] h-[18px] shrink-0"></i>
                    Departments
                </a>

                <a href="<?= app_url('positions/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition-colors duration-150 <?= $currentDirectory === 'positions' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="briefcase-business" class="w-[18px] h-[18px] shrink-0"></i>
                    Job Positions
                </a>

                <a href="<?= app_url('attendance/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition-colors duration-150 <?= $currentDirectory === 'attendance' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="clock" class="w-[18px] h-[18px] shrink-0"></i>
                    Attendance
                </a>

                <a href="<?= app_url('leave/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition-colors duration-150 <?= $currentDirectory === 'leave' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="calendar-days" class="w-[18px] h-[18px] shrink-0"></i>
                    Leave Management
                </a>

            </div>
        </div>

        <!-- Management -->
        <div>
            <p class="px-3 mb-2 text-2xs font-medium uppercase tracking-wider text-payvora-muted">
                Management
            </p>

            <div class="space-y-0.5">

                <a href="<?= app_url('reports/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition-colors duration-150 <?= $currentDirectory === 'reports' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="chart-no-axes-combined" class="w-[18px] h-[18px] shrink-0"></i>
                    Reports
                </a>

                <a href="<?= app_url('settings/index.php') ?>"
                   class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition-colors duration-150 <?= $currentDirectory === 'settings' ? $activeClass : $inactiveClass ?>">
                    <i data-lucide="settings" class="w-[18px] h-[18px] shrink-0"></i>
                    Settings
                </a>

            </div>
        </div>

    </nav>

    <!-- Account Section -->
    <div class="p-3 border-t border-payvora-border">

        <div class="flex items-center gap-3 px-2 py-2.5 rounded-lg">

            <div class="w-9 h-9 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center font-medium text-sm">
                <?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?>
            </div>

            <div class="min-w-0 flex-1">
                <p class="text-sm font-medium text-payvora-navy truncate">
                    <?= e($user['name'] ?? 'User') ?>
                </p>

                <p class="text-xs text-payvora-muted truncate">
                    <?= e(ucwords(str_replace('_', ' ', $user['role'] ?? 'Employee'))) ?>
                </p>
            </div>

        </div>

        <a href="<?= app_url('logout.php') ?>"
           class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm text-payvora-muted hover:bg-payvora-subtle hover:text-payvora-navy transition-colors duration-150 mt-1">
            <i data-lucide="log-out" class="w-[18px] h-[18px] shrink-0"></i>
            Sign out
        </a>

    </div>

</aside>

<div id="sidebar-overlay" class="fixed inset-0 bg-black/20 z-40 hidden lg:hidden"></div>
