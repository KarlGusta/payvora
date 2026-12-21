
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role([
    'platform_admin',
    'company_admin',
    'hr_manager',
    'payroll_manager'
]);

$user = current_user();
$companyId = (int) ($user['company_id'] ?? 0);
$userId = (int) ($user['id'] ?? 0);
$runId = (int) ($_GET['id'] ?? $_POST['run_id'] ?? 0);

if ($companyId <= 0 || $runId <= 0) {
    set_flash('error', 'Invalid payroll run.');
    header('Location: ' . app_url('payroll/index.php'));
    exit;
}

/*
|--------------------------------------------------------------------------
| Load payroll run and period
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        pr.id,
        pr.run_number,
        pr.status AS run_status,
        pr.currency_code,
        pp.period_name,
        pp.start_date,
        pp.end_date,
        pp.country_id,
        pp.payment_date,
        c.name AS country_name
    FROM payroll_runs pr
    INNER JOIN payroll_periods pp
        ON pp.id = pr.payroll_period_id
    INNER JOIN countries c
        ON c.id = pp.country_id
    WHERE pr.id = ?
      AND pr.company_id = ?
    LIMIT 1
");

$stmt->execute([
    $runId,
    $companyId
]);

$run = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$run) {
    set_flash('error', 'Payroll run not found.');
    header('Location: ' . app_url('payroll/index.php'));
    exit;
}

if ($run['run_status'] !== 'draft') {
    set_flash(
        'error',
        'Employees can only be added to draft payroll runs.'
    );

    header('Location: ' . app_url('payroll/run.php?id=' . $runId));
    exit;
}

$errors = [];
$successCount = 0;

/*
|--------------------------------------------------------------------------
| Add selected employees
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $selectedEmployees = $_POST['employees'] ?? [];

    if (!is_array($selectedEmployees) || empty($selectedEmployees)) {

        $errors[] = 'Select at least one eligible employee.';

    } else {

        try {

            $pdo->beginTransaction();

            /*
             * Lock the payroll run.
             */

            $stmt = $pdo->prepare("
                SELECT
                    pr.id,
                    pr.status AS run_status,
                    pr.currency_code,
                    pp.period_name,
                    pp.start_date,
                    pp.end_date,
                    pp.country_id,
                    pp.payment_date
                FROM payroll_runs pr
                INNER JOIN payroll_periods pp
                    ON pp.id = pr.payroll_period_id
                WHERE pr.id = ?
                  AND pr.company_id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([
                $runId,
                $companyId
            ]);

            $lockedRun = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$lockedRun) {
                throw new RuntimeException(
                    'Payroll run not found.'
                );
            }

            if ($lockedRun['run_status'] !== 'draft') {
                throw new RuntimeException(
                    'This payroll run is locked. Employees can only be added to draft payroll runs.'
                );
            }

            $run = array_merge($run, $lockedRun);

            /*
             * Process selected employees.
             */

            foreach ($selectedEmployees as $selectedId) {

                $employeeId = filter_var(
                    $selectedId,
                    FILTER_VALIDATE_INT
                );

                if (!$employeeId || $employeeId <= 0) {
                    continue;
                }

                /*
                 * Find employee with a valid contract.
                 */

                $stmt = $pdo->prepare("
                    SELECT
                        e.id AS employee_id,
                        e.employment_status,
                        ec.id AS contract_id,
                        ec.basic_salary,
                        ec.currency_code
                    FROM employees e
                    INNER JOIN employment_contracts ec
                        ON ec.employee_id = e.id
                       AND ec.company_id = e.company_id
                    WHERE e.id = ?
                      AND e.company_id = ?
                      AND e.country_id = ?
                      AND e.employment_status IN ('active', 'on_leave')
                      AND e.archived_at IS NULL
                      AND ec.status = 'active'
                      AND ec.currency_code = ?
                      AND ec.start_date <= ?
                      AND (
                          ec.end_date IS NULL
                          OR ec.end_date >= ?
                      )
                    ORDER BY ec.start_date DESC, ec.id DESC
                    LIMIT 1
                ");

                $stmt->execute([
                    $employeeId,
                    $companyId,
                    $run['country_id'],
                    $run['currency_code'],
                    $run['end_date'],
                    $run['start_date']
                ]);

                $eligibleEmployee = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$eligibleEmployee) {
                    continue;
                }

                /*
                 * Prevent duplicate employee entries.
                 */

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM payroll_items
                    WHERE payroll_run_id = ?
                      AND employee_id = ?
                      AND company_id = ?
                    LIMIT 1
                ");

                $stmt->execute([
                    $runId,
                    $employeeId,
                    $companyId
                ]);

                if ($stmt->fetch()) {
                    continue;
                }

                /*
                 * Create draft payroll item.
                 */

                $stmt = $pdo->prepare("
                    INSERT INTO payroll_items (
                        company_id,
                        payroll_run_id,
                        employee_id,
                        contract_id,
                        currency_code,
                        basic_salary,
                        total_allowances,
                        total_overtime,
                        total_bonus,
                        gross_pay,
                        taxable_pay,
                        total_employee_deductions,
                        total_employer_contributions,
                        net_pay,
                        status,
                        payment_date
                    ) VALUES (
                        ?, ?, ?, ?, ?,
                        ?, 0, 0, 0, 0, 0, 0, 0, 0,
                        'draft',
                        ?
                    )
                ");

                $stmt->execute([
                    $companyId,
                    $runId,
                    $employeeId,
                    $eligibleEmployee['contract_id'],
                    $run['currency_code'],
                    $eligibleEmployee['basic_salary'],
                    $run['payment_date']
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException(
                        'An employee could not be added to the payroll.'
                    );
                }

                $successCount++;
            }

            /*
             * Update payroll employee count.
             */

            $stmt = $pdo->prepare("
                UPDATE payroll_runs
                SET total_employees = (
                    SELECT COUNT(*)
                    FROM payroll_items
                    WHERE payroll_run_id = ?
                      AND company_id = ?
                ),
                updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
                  AND company_id = ?
                  AND status = 'draft'
            ");

            $stmt->execute([
                $runId,
                $companyId,
                $runId,
                $companyId
            ]);

            /*
             * Commit transaction.
             */

            $pdo->commit();

            if ($successCount > 0) {

                set_flash(
                    'success',
                    $successCount . ' employee(s) added to the payroll run. Contract salaries have been recorded. Payroll calculations are still pending.'
                );

            } else {

                set_flash(
                    'error',
                    'No new employees were added. Check employee eligibility and existing payroll entries.'
                );
            }

            /*
             * Correct application redirect.
             */

            header(
                'Location: ' . app_url('payroll/run.php?id=' . $runId)
            );
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Add payroll employees error: ' . $e->getMessage()
            );

            if (APP_DEBUG) {
                $errors[] = 'Error: ' . $e->getMessage();
            } else {
                $errors[] = 'Unable to add employees. Please try again.';
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Reload payroll run status
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT status
    FROM payroll_runs
    WHERE id = ?
      AND company_id = ?
    LIMIT 1
");

$stmt->execute([
    $runId,
    $companyId
]);

$currentRunStatus = $stmt->fetchColumn();

if ($currentRunStatus !== 'draft') {

    set_flash(
        'error',
        'This payroll run is locked. Employees can only be added to draft payroll runs.'
    );

    header('Location: ' . app_url('payroll/run.php?id=' . $runId));
    exit;
}

/*
|--------------------------------------------------------------------------
| Get employees and valid contracts
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        e.id,
        e.employee_number,
        e.first_name,
        e.middle_name,
        e.last_name,
        e.work_email,
        e.employment_status,
        d.name AS department_name,
        p.title AS position_name,
        ec.id AS contract_id,
        ec.basic_salary,
        ec.currency_code AS contract_currency,
        ec.pay_frequency
    FROM employees e

    LEFT JOIN departments d
        ON d.id = e.department_id
       AND d.company_id = e.company_id

    LEFT JOIN positions p
        ON p.id = e.position_id
       AND p.company_id = e.company_id

    LEFT JOIN employment_contracts ec
        ON ec.id = (
            SELECT ec2.id
            FROM employment_contracts ec2
            WHERE ec2.employee_id = e.id
              AND ec2.company_id = e.company_id
              AND ec2.status = 'active'
              AND ec2.currency_code = ?
              AND ec2.start_date <= ?
              AND (
                  ec2.end_date IS NULL
                  OR ec2.end_date >= ?
              )
            ORDER BY ec2.start_date DESC, ec2.id DESC
            LIMIT 1
        )

    WHERE e.company_id = ?
      AND e.country_id = ?
      AND e.employment_status IN ('active', 'on_leave')
      AND e.archived_at IS NULL

    ORDER BY e.first_name ASC, e.last_name ASC
");

$stmt->execute([
    $run['currency_code'],
    $run['end_date'],
    $run['start_date'],
    $companyId,
    $run['country_id']
]);

$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Get employees already added
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT employee_id
    FROM payroll_items
    WHERE payroll_run_id = ?
      AND company_id = ?
");

$stmt->execute([
    $runId,
    $companyId
]);

$addedEmployeeIds = array_map(
    'intval',
    $stmt->fetchAll(PDO::FETCH_COLUMN)
);

$pageTitle = 'Add Employees to Payroll';

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/topbar.php';

?>

<main class="flex-1 p-6 lg:p-8">

    <div class="max-w-7xl mx-auto">

        <div class="mb-8">

            <a href="<?= e(app_url('payroll/run.php?id=' . $runId)) ?>"
               class="text-sm text-gray-500 hover:text-gray-800">
                Payroll Run
            </a>

            <h1 class="text-2xl font-bold text-gray-900 mt-2">
                Add Employees
            </h1>

            <p class="text-sm text-gray-500 mt-1">
                Select eligible employees for <?= e($run['period_name']) ?>.
            </p>

        </div>

        <div class="bg-white border border-gray-200 rounded-xl p-5 mb-6">

            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">

                <div>
                    <p class="text-sm text-gray-500">Payroll Run</p>
                    <p class="font-semibold text-gray-900 mt-1">
                        <?= e($run['run_number']) ?>
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Pay Period</p>
                    <p class="font-semibold text-gray-900 mt-1">
                        <?= e($run['period_name']) ?>
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Country and Currency</p>
                    <p class="font-semibold text-gray-900 mt-1">
                        <?= e($run['country_name']) ?>,
                        <?= e($run['currency_code']) ?>
                    </p>
                </div>

            </div>

        </div>

        <?php if (!empty($errors)): ?>

            <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-4 mb-6">

                <?php foreach ($errors as $error): ?>
                    <p class="text-sm"><?= e($error) ?></p>
                <?php endforeach; ?>

            </div>

        <?php endif; ?>

        <form method="POST">

            <?= csrf_field() ?>

            <input
                type="hidden"
                name="run_id"
                value="<?= $runId ?>"
            >

            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">

                <div class="p-5 border-b border-gray-200">

                    <h2 class="font-semibold text-gray-900">
                        Company Employees
                    </h2>

                    <p class="text-sm text-gray-500 mt-1">
                        Employees with valid contracts can be selected. Employees on leave require payroll review.
                    </p>

                </div>

                <?php if (empty($employees)): ?>

                    <div class="p-10 text-center">

                        <h3 class="font-semibold text-gray-900">
                            No employees found
                        </h3>

                        <p class="text-sm text-gray-500 mt-2">
                            There are no employees for this payroll country's workforce.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="overflow-x-auto">

                        <table class="min-w-full divide-y divide-gray-200">

                            <thead class="bg-gray-50">

                                <tr>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Select
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Employee
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Department
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Position
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Employment Status
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Basic Salary
                                    </th>

                                    <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 uppercase">
                                        Contract
                                    </th>

                                </tr>

                            </thead>

                            <tbody class="divide-y divide-gray-200">

                                <?php foreach ($employees as $employee): ?>

                                    <?php

                                    $alreadyAdded = in_array(
                                        (int) $employee['id'],
                                        $addedEmployeeIds,
                                        true
                                    );

                                    $hasContract = !empty($employee['contract_id']);

                                    $isOnLeave = (
                                        $employee['employment_status'] === 'on_leave'
                                    );

                                    $canAdd = $hasContract && !$alreadyAdded;

                                    $employeeName = trim(
                                        $employee['first_name'] . ' ' .
                                        ($employee['middle_name'] ?? '') . ' ' .
                                        $employee['last_name']
                                    );

                                    ?>

                                    <tr>

                                        <td class="px-5 py-4">

                                            <?php if ($canAdd): ?>

                                                <input
                                                    type="checkbox"
                                                    name="employees[]"
                                                    value="<?= (int) $employee['id'] ?>"
                                                    class="h-4 w-4 rounded border-gray-300 text-indigo-600"
                                                >

                                            <?php else: ?>

                                                <input
                                                    type="checkbox"
                                                    disabled
                                                    class="h-4 w-4 rounded border-gray-300"
                                                >

                                            <?php endif; ?>

                                        </td>

                                        <td class="px-5 py-4">

                                            <p class="text-sm font-medium text-gray-900">
                                                <?= e($employeeName) ?>
                                            </p>

                                            <p class="text-xs text-gray-500 mt-1">
                                                <?= e($employee['employee_number']) ?>
                                            </p>

                                            <?php if (!empty($employee['work_email'])): ?>

                                                <p class="text-xs text-gray-500 mt-1">
                                                    <?= e($employee['work_email']) ?>
                                                </p>

                                            <?php endif; ?>

                                        </td>

                                        <td class="px-5 py-4 text-sm text-gray-600">
                                            <?= e($employee['department_name'] ?? 'Not assigned') ?>
                                        </td>

                                        <td class="px-5 py-4 text-sm text-gray-600">
                                            <?= e($employee['position_name'] ?? 'Not assigned') ?>
                                        </td>

                                        <td class="px-5 py-4">

                                            <?php if ($isOnLeave): ?>

                                                <span class="text-sm text-yellow-700">
                                                    On Leave
                                                </span>

                                            <?php else: ?>

                                                <span class="text-sm text-green-700">
                                                    Active
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td class="px-5 py-4">

                                            <?php if ($hasContract): ?>

                                                <p class="text-sm font-medium text-gray-900">
                                                    <?= e($employee['contract_currency']) ?>
                                                    <?= number_format((float) $employee['basic_salary'], 2) ?>
                                                </p>

                                                <p class="text-xs text-gray-500 mt-1">
                                                    <?= e(ucfirst($employee['pay_frequency'])) ?>
                                                </p>

                                            <?php else: ?>

                                                <span class="text-sm text-gray-500">
                                                    Not available
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <td class="px-5 py-4">

                                            <?php if ($alreadyAdded): ?>

                                                <span class="text-sm text-green-700">
                                                    Already added
                                                </span>

                                            <?php elseif (!$hasContract): ?>

                                                <span class="text-sm text-red-600">
                                                    No valid contract
                                                </span>

                                            <?php elseif ($isOnLeave): ?>

                                                <span class="text-sm text-yellow-700">
                                                    Review required
                                                </span>

                                            <?php else: ?>

                                                <span class="text-sm text-green-700">
                                                    Valid contract
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <div class="p-5 border-t border-gray-200 flex flex-col sm:flex-row gap-3 justify-between">

                        <a href="<?= e(app_url('payroll/run.php?id=' . $runId)) ?>"
                           class="inline-flex justify-center px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">
                            Cancel
                        </a>

                        <button
                            type="submit"
                            class="inline-flex justify-center px-5 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700">
                            Add Selected Employees
                        </button>

                    </div>

                <?php endif; ?>

            </div>

        </form>

        <div class="mt-6 bg-blue-50 border border-blue-100 rounded-xl p-4">

            <p class="text-sm text-blue-800">
                Contract basic salaries are copied into draft payroll items. Final gross pay, prorated salary, allowances, statutory deductions and net pay will be calculated separately.
            </p>

        </div>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
