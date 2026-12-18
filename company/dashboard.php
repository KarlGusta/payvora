
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Dashboard';

$name = $user['name'] ?? 'User';
$email = $user['email'] ?? '';
$role = ucwords(str_replace('_', ' ', $user['role'] ?? ''));

$initial = mb_strtoupper(mb_substr($name, 0, 1));

// Employee count.
$employeeStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM employees
    WHERE company_id = ?
      AND archived_at IS NULL
");

$employeeStmt->execute([$companyId]);
$employeeCount = (int) $employeeStmt->fetchColumn();

// Department count.
$departmentStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM departments
    WHERE company_id = ?
");

$departmentStmt->execute([$companyId]);
$departmentCount = (int) $departmentStmt->fetchColumn();

// Leave management is not yet configured.
$leaveCount = 'Not configured';

// Payroll status.
$payrollStatus = 'Not started';

$stats = [
    ['users', 'Employees', $employeeCount, 'Registered employees'],
    ['network', 'Departments', $departmentCount, 'Company departments'],
    ['calendar', 'Pending leave', $leaveCount, 'Leave management not configured'],
    ['banknote', 'Payroll', $payrollStatus, 'Current payroll period'],
];

$tasks = [
    ['building-2', 'Set up your company', 'Complete your company profile.'],
    ['users', 'Add employees', 'Start building your workforce directory.'],
    ['wallet', 'Configure payroll', 'Prepare your payroll settings.'],
];

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="px-3 pb-4 lg:pr-5">

        <div class="mb-4 px-1">

            <h1 class="text-[22px] text-payvora-navy">
                Welcome, <?= e($name) ?>
            </h1>

            <p class="text-sm text-payvora-muted">
                Here's an overview of your workforce.
            </p>

        </div>

        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-3">

            <?php foreach ($stats as [$icon, $label, $value, $note]): ?>

                <div class="bg-white rounded-2xl p-5 hover:shadow-md transition-shadow">

                    <div class="flex items-center justify-between">

                        <p class="text-sm text-payvora-muted">
                            <?= e($label) ?>
                        </p>

                        <span class="w-9 h-9 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center">

                            <i
                                data-lucide="<?= e($icon) ?>"
                                class="w-4 h-4"
                            ></i>

                        </span>

                    </div>

                    <p class="text-2xl text-payvora-navy mt-2">
                        <?= e($value) ?>
                    </p>

                    <p class="text-xs text-payvora-muted mt-1">
                        <?= e($note) ?>
                    </p>

                </div>

            <?php endforeach; ?>

        </div>

        <div class="grid lg:grid-cols-3 gap-3 mt-3 items-start">

            <section class="lg:col-span-2 bg-white rounded-2xl overflow-hidden">

                <h2 class="px-5 py-4 text-sm font-medium text-payvora-navy border-b border-black/5">
                    Getting started
                </h2>

                <ul class="divide-y divide-black/5">

                    <?php foreach ($tasks as [$icon, $title, $description]): ?>

                        <li class="flex items-center gap-4 px-5 py-3.5 hover:bg-[#f6f7fb]">

                            <i
                                data-lucide="<?= e($icon) ?>"
                                class="w-5 h-5 shrink-0 text-payvora-primary"
                            ></i>

                            <div>

                                <p class="text-sm font-medium text-payvora-navy">
                                    <?= e($title) ?>
                                </p>

                                <p class="text-xs text-payvora-muted">
                                    <?= e($description) ?>
                                </p>

                            </div>

                        </li>

                    <?php endforeach; ?>

                </ul>

            </section>

            <section class="bg-white rounded-2xl p-5">

                <h2 class="text-sm font-medium text-payvora-navy mb-4">
                    Account information
                </h2>

                <dl class="space-y-3 text-sm">

                    <?php foreach ([
                        'Name' => $name,
                        'Email' => $email,
                        'Role' => $role
                    ] as $label => $value): ?>

                        <div>

                            <dt class="text-xs text-payvora-muted">
                                <?= e($label) ?>
                            </dt>

                            <dd class="font-medium text-payvora-navy break-all">
                                <?= e($value) ?>
                            </dd>

                        </div>

                    <?php endforeach; ?>

                </dl>

            </section>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
