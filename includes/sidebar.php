
<?php

require_once __DIR__ . '/permissions.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$currentDirectory = basename(dirname($_SERVER['PHP_SELF']));

$activeClass = 'bg-payvora-light text-payvora-primary font-semibold';
$inactiveClass = 'text-payvora-navy hover:bg-black/5';

$user = current_user();
$userRole = $user['role'] ?? 'employee';

$isEmployee = $userRole === 'employee';

$canManageEmployees = has_role([
    'platform_admin',
    'company_admin',
    'hr_manager'
]);

$sections = [];

// --------------------------------------------------
// EMPLOYEE WORKSPACE
// --------------------------------------------------

if ($isEmployee) {

    $sections['Workspace'] = [];

    if (has_permission('dashboard.view')) {
        $sections['Workspace'][] = [
            'company/dashboard.php',
            'layout-dashboard',
            'Dashboard',
            $currentPage === 'dashboard.php' && $currentDirectory === 'company'
        ];
    }

    if (has_permission('employees.view')) {
        $sections['Workspace'][] = [
            'employees/profile.php',
            'user-round',
            'My Profile',
            $currentDirectory === 'employees' && $currentPage === 'profile.php'
        ];
    }

    if (has_permission('attendance.view')) {
        $sections['Workspace'][] = [
            'attendance/my-attendance.php',
            'clock',
            'My Attendance',
            $currentDirectory === 'attendance'
        ];
    }

    if (has_permission('leave.apply')) {
        $sections['Workspace'][] = [
            'leave/apply.php',
            'calendar-plus',
            'Apply for Leave',
            $currentDirectory === 'leave' && $currentPage === 'apply.php'
        ];

        $sections['Workspace'][] = [
            'leave/requests.php',
            'clipboard-list',
            'My Leave Requests',
            $currentDirectory === 'leave' && in_array(
                $currentPage,
                ['requests.php', 'view-request.php', 'cancel-request.php']
            )
        ];
    }

    if (has_permission('leave.balances')) {
        $sections['Workspace'][] = [
            'leave/balances.php',
            'calendar-check',
            'My Leave Balances',
            $currentDirectory === 'leave' && in_array(
                $currentPage,
                ['balances.php', 'adjust-balance.php']
            )
        ];
    }

    if (has_permission('payroll.view')) {
        $sections['Workspace'][] = [
            'payroll/my-payslips.php',
            'wallet',
            'My Payslips',
            $currentDirectory === 'payroll' && $currentPage === 'my-payslips.php'
        ];
    }

} else {

    // --------------------------------------------------
    // GENERAL WORKSPACE
    // --------------------------------------------------

    $sections['Workspace'] = [];

    if (has_permission('dashboard.view')) {
        $sections['Workspace'][] = [
            'company/dashboard.php',
            'layout-dashboard',
            'Dashboard',
            $currentPage === 'dashboard.php' && $currentDirectory === 'company'
        ];
    }

    // Employees
    if (
        $canManageEmployees &&
        has_permission('employees.view')
    ) {
        $sections['Workspace'][] = [
            'employees/index.php',
            'users',
            'Employees',
            $currentDirectory === 'employees'
        ];
    }

    // Departments
    if (
        $canManageEmployees &&
        has_permission('departments.manage')
    ) {
        $sections['Workspace'][] = [
            'departments/index.php',
            'building-2',
            'Departments',
            $currentDirectory === 'departments'
        ];
    }

    // Job Positions
    if (
        $canManageEmployees &&
        has_permission('positions.manage')
    ) {
        $sections['Workspace'][] = [
            'positions/index.php',
            'briefcase-business',
            'Job Positions',
            $currentDirectory === 'positions'
        ];
    }

    // Attendance
    if (
        $canManageEmployees &&
        has_permission('attendance.view')
    ) {
        $sections['Workspace'][] = [
            'attendance/index.php',
            'clock',
            'Attendance',
            $currentDirectory === 'attendance'
        ];
    }

    // Leave Management
    if (
        $canManageEmployees &&
        (
            has_permission('leave.view') ||
            has_permission('leave.approve')
        )
    ) {
        $sections['Workspace'][] = [
            'leave/index.php',
            'calendar-days',
            'Leave Management',
            $currentDirectory === 'leave' && in_array(
                $currentPage,
                ['index.php', 'create-type.php', 'edit-type.php']
            )
        ];
    }

    // Apply for Leave
    if (has_permission('leave.apply')) {
        $sections['Workspace'][] = [
            'leave/apply.php',
            'calendar-plus',
            'Apply for Leave',
            $currentDirectory === 'leave' && $currentPage === 'apply.php'
        ];
    }

    // Leave Requests
    if (
        has_permission('leave.view') ||
        has_permission('leave.approve')
    ) {
        $sections['Workspace'][] = [
            'leave/requests.php',
            'clipboard-list',
            'Leave Requests',
            $currentDirectory === 'leave' && in_array(
                $currentPage,
                ['requests.php', 'view-request.php', 'cancel-request.php']
            )
        ];
    }

    // Leave Balances
    if (has_permission('leave.balances')) {
        $sections['Workspace'][] = [
            'leave/balances.php',
            'calendar-check',
            'Leave Balances',
            $currentDirectory === 'leave' && in_array(
                $currentPage,
                ['balances.php', 'adjust-balance.php']
            )
        ];
    }

    // Leave Calendar
    if (has_permission('leave.view')) {
        $sections['Workspace'][] = [
            'leave/calendar.php',
            'calendar-range',
            'Leave Calendar',
            $currentDirectory === 'leave' && $currentPage === 'calendar.php'
        ];
    }

    // Leave Adjustment History
    if (
        $canManageEmployees &&
        has_permission('leave.balances')
    ) {
        $sections['Workspace'][] = [
            'leave/adjustment-history.php',
            'history',
            'Adjustment History',
            $currentDirectory === 'leave' && $currentPage === 'adjustment-history.php'
        ];
    }

    // Leave Carry Forward
    if (
        $canManageEmployees &&
        has_permission('leave.balances')
    ) {
        $sections['Workspace'][] = [
            'leave/carry-forward.php',
            'calendar-arrow-right',
            'Leave Carry Forward',
            $currentDirectory === 'leave' && $currentPage === 'carry-forward.php'
        ];
    }

    // --------------------------------------------------
    // PAYROLL
    // --------------------------------------------------

    $sections['Payroll'] = [];

    if (has_permission('payroll.view')) {
        $sections['Payroll'][] = [
            'payroll/index.php',
            'wallet',
            'Payroll Overview',
            $currentDirectory === 'payroll' && $currentPage === 'index.php'
        ];

        $sections['Payroll'][] = [
            'payroll/runs/index.php',
            'clipboard-list',
            'Payroll Runs',
            $currentPage === 'index.php' && $currentDirectory === 'runs'
        ];

        $sections['Payroll'][] = [
            'payroll/periods/index.php',
            'calendar-days',
            'Pay Periods',
            $currentDirectory === 'periods'
        ];
    }

    if (has_permission('payroll.settings')) {

        $sections['Payroll'][] = [
            'payroll/settings.php',
            'settings',
            'Payroll Settings',
            $currentDirectory === 'payroll' && $currentPage === 'settings.php'
        ];

        $sections['Payroll'][] = [
            'payroll/components/index.php',
            'layers',
            'Salary Components',
            $currentDirectory === 'components'
        ];

        $sections['Payroll'][] = [
            'payroll/statutory-rules/index.php',
            'landmark',
            'Statutory Rules',
            $currentDirectory === 'statutory-rules'
        ];
    }

    // --------------------------------------------------
    // MANAGEMENT
    // --------------------------------------------------

    $sections['Management'] = [];

    // User Management
    if (
        has_role(['platform_admin', 'company_admin']) &&
        has_permission('users.view')
    ) {
        $sections['Management'][] = [
            'users/index.php',
            'users',
            'User Management',
            $currentDirectory === 'users'
        ];
    }

    // Reports
    if (has_permission('reports.view')) {
        $sections['Management'][] = [
            'reports/index.php',
            'chart-no-axes-combined',
            'Reports',
            $currentDirectory === 'reports'
        ];
    }

    // Company Settings
    if (
        has_role(['platform_admin', 'company_admin']) &&
        has_permission('company.settings')
    ) {
        $sections['Management'][] = [
            'settings/index.php',
            'sliders-horizontal',
            'Company Settings',
            $currentDirectory === 'settings'
        ];
    }

}

// --------------------------------------------------
// REMOVE EMPTY SECTIONS
// --------------------------------------------------

$sections = array_filter(
    $sections,
    function ($links) {
        return !empty($links);
    }
);

?>

<aside id="sidebar" class="fixed inset-y-0 left-0 z-50 w-64 h-screen shrink-0 bg-[#f6f7fb] flex flex-col transform -translate-x-full transition-transform duration-300 lg:translate-x-0 lg:sticky lg:top-0">

    <!-- Logo -->

    <div class="h-[72px] shrink-0 flex items-center px-5">

        <a href="<?= e(app_url('company/dashboard.php')) ?>"
           class="flex items-center gap-3">

            <div class="w-9 h-9 rounded-xl bg-payvora-primary text-white flex items-center justify-center font-semibold text-lg">
                P
            </div>

            <span class="text-xl font-semibold tracking-tight text-payvora-navy">
                payvora
            </span>

        </a>

    </div>

    <!-- Primary Action -->

    <?php if (
        !$isEmployee &&
        $canManageEmployees &&
        has_permission('employees.create')
    ): ?>

        <a href="<?= e(app_url('employees/create.php')) ?>"
           class="ml-3 mb-4 self-start shrink-0 inline-flex items-center gap-3 h-14 px-6 rounded-2xl bg-payvora-primary text-white text-sm font-medium shadow-md hover:shadow-lg transition-shadow">

            <i data-lucide="user-plus" class="w-5 h-5"></i>

            Add employee

        </a>

    <?php endif; ?>

    <!-- Navigation -->

    <nav class="flex-1 overflow-y-auto pr-3 pb-3 space-y-5">

        <?php foreach ($sections as $heading => $links): ?>

            <?php if (!empty($links)): ?>

                <div>

                    <p class="pl-6 mb-2 text-xs font-semibold uppercase tracking-wider text-payvora-muted">
                        <?= e($heading) ?>
                    </p>

                    <div class="space-y-1">

                        <?php foreach ($links as [$path, $icon, $label, $active]): ?>

                            <a href="<?= e(app_url($path)) ?>"
                               <?= $active ? 'aria-current="page"' : '' ?>
                               class="flex items-center gap-4 h-10 pl-6 pr-3 rounded-r-full text-sm transition-colors <?= $active ? $activeClass : $inactiveClass ?>">

                                <i data-lucide="<?= e($icon) ?>"
                                   class="w-[18px] h-[18px] shrink-0"></i>

                                <span><?= e($label) ?></span>

                            </a>

                        <?php endforeach; ?>

                    </div>

                </div>

            <?php endif; ?>

        <?php endforeach; ?>

    </nav>

    <!-- Account -->

    <div class="p-3 shrink-0">

        <div class="bg-white rounded-2xl p-2 flex items-center gap-3">

            <div class="w-9 h-9 shrink-0 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center font-medium text-sm">

                <?= e(mb_strtoupper(mb_substr($user['name'] ?? 'U', 0, 1))) ?>

            </div>

            <div class="min-w-0 flex-1">

                <p class="text-sm font-medium text-payvora-navy truncate">
                    <?= e($user['name'] ?? 'User') ?>
                </p>

                <p class="text-xs text-payvora-muted truncate">
                    <?= e(ucwords(str_replace('_', ' ', $userRole))) ?>
                </p>

            </div>

            <a href="<?= e(app_url('logout.php')) ?>"
               aria-label="Sign out"
               title="Sign out"
               class="p-2 rounded-full text-payvora-muted hover:bg-black/5 hover:text-payvora-navy">

                <i data-lucide="log-out" class="w-[18px] h-[18px]"></i>

            </a>

        </div>

    </div>

</aside>

<div id="sidebar-overlay"
     class="fixed inset-0 bg-black/20 z-40 hidden lg:hidden"></div>
