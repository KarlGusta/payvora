
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();

if (!$user) {
    set_flash('error', 'Please log in to continue.');
    redirect(app_url('login.php'));
}

$allowedRoles = ['company_admin', 'hr_manager'];

if (!in_array($user['role'] ?? '', $allowedRoles, true)) {
    set_flash('error', 'You are not authorised to manage leave carry forward.');
    redirect(app_url('leave/balances.php'));
}

$companyId = (int) $user['company_id'];
$userId = (int) $user['id'];

$currentYear = (int) date('Y');

$fromYear = filter_input(INPUT_GET, 'from_year', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fromYear = filter_input(INPUT_POST, 'from_year', FILTER_VALIDATE_INT);
}

if (!$fromYear) {
    $fromYear = $currentYear - 1;
}

$toYear = $fromYear + 1;

$errors = [];
$previewRows = [];
$totalEligibleDays = 0;
$totalEmployees = 0;

// Generate CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Validate the selected year.
if ($fromYear < 2000 || $fromYear >= $currentYear) {
    $errors[] = 'You can only transfer leave from a completed leave year.';
}

// Process carry-forward transfers.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            // Lock eligible source balances.
            $sourceStmt = $pdo->prepare("
                SELECT
                    lb.*,
                    e.first_name,
                    e.last_name,
                    e.employee_number,
                    lt.name AS leave_type,
                    lt.days_per_year,
                    lt.max_carry_forward_days
                FROM leave_balances lb
                INNER JOIN employees e
                    ON e.id = lb.employee_id
                INNER JOIN leave_types lt
                    ON lt.id = lb.leave_type_id
                WHERE lb.company_id = ?
                  AND lb.leave_year = ?
                  AND e.archived_at IS NULL
                  AND lt.carry_forward_allowed = 1
                  AND lt.max_carry_forward_days > 0
                  AND NOT EXISTS (
                      SELECT 1
                      FROM leave_carry_forward_transfers cft
                      WHERE cft.company_id = lb.company_id
                        AND cft.employee_id = lb.employee_id
                        AND cft.leave_type_id = lb.leave_type_id
                        AND cft.from_year = ?
                        AND cft.to_year = ?
                  )
                ORDER BY e.first_name, e.last_name, lt.name
                FOR UPDATE
            ");

            $sourceStmt->execute([
                $companyId,
                $fromYear,
                $fromYear,
                $toYear
            ]);

            $sourceBalances = $sourceStmt->fetchAll();

            $transferredCount = 0;
            $transferredDays = 0;

            foreach ($sourceBalances as $source) {

                $entitledDays = (float) $source['entitled_days'];
                $carriedDays = (float) $source['carried_forward_days'];
                $usedDays = (float) $source['used_days'];

                // Calculate the employee's unused leave.
                $availableDays = max(
                    0,
                    $entitledDays + $carriedDays - $usedDays
                );

                // Respect the leave type's carry-forward limit.
                $maximumDays = (float) $source['max_carry_forward_days'];

                $daysToTransfer = min(
                    $availableDays,
                    $maximumDays
                );

                $daysToTransfer = round($daysToTransfer, 2);

                if ($daysToTransfer <= 0) {
                    continue;
                }

                // Register the transfer first.
                // The unique database constraint prevents duplicate transfers.
                $transferStmt = $pdo->prepare("
                    INSERT INTO leave_carry_forward_transfers (
                        company_id,
                        employee_id,
                        leave_type_id,
                        from_year,
                        to_year,
                        days_transferred,
                        transferred_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $transferStmt->execute([
                    $companyId,
                    $source['employee_id'],
                    $source['leave_type_id'],
                    $fromYear,
                    $toYear,
                    $daysToTransfer,
                    $userId
                ]);

                // Create the destination balance if it does not exist.
                // Preserve existing balances if they already exist.
                $createBalanceStmt = $pdo->prepare("
                    INSERT INTO leave_balances (
                        company_id,
                        employee_id,
                        leave_type_id,
                        leave_year,
                        entitled_days,
                        carried_forward_days,
                        used_days
                    ) VALUES (?, ?, ?, ?, ?, 0.00, 0.00)
                    ON DUPLICATE KEY UPDATE
                        id = LAST_INSERT_ID(id)
                ");

                $createBalanceStmt->execute([
                    $companyId,
                    $source['employee_id'],
                    $source['leave_type_id'],
                    $toYear,
                    $source['days_per_year']
                ]);

                // Lock the destination balance.
                $destinationStmt = $pdo->prepare("
                    SELECT *
                    FROM leave_balances
                    WHERE company_id = ?
                      AND employee_id = ?
                      AND leave_type_id = ?
                      AND leave_year = ?
                    FOR UPDATE
                ");

                $destinationStmt->execute([
                    $companyId,
                    $source['employee_id'],
                    $source['leave_type_id'],
                    $toYear
                ]);

                $destination = $destinationStmt->fetch();

                if (!$destination) {
                    throw new RuntimeException(
                        'Unable to create or locate a destination leave balance.'
                    );
                }

                $previousValue = (float) $destination['carried_forward_days'];

                $newValue = round(
                    $previousValue + $daysToTransfer,
                    2
                );

                // Add the transferred days to the destination balance.
                $updateBalanceStmt = $pdo->prepare("
                    UPDATE leave_balances
                    SET carried_forward_days = ?
                    WHERE id = ?
                ");

                $updateBalanceStmt->execute([
                    $newValue,
                    $destination['id']
                ]);

                // Record the transfer in the adjustment history.
                $adjustmentStmt = $pdo->prepare("
                    INSERT INTO leave_balance_adjustments (
                        company_id,
                        leave_balance_id,
                        employee_id,
                        leave_type_id,
                        adjustment_type,
                        adjustment_days,
                        previous_value,
                        new_value,
                        reason,
                        adjusted_by
                    ) VALUES (?, ?, ?, ?, 'carried_forward', ?, ?, ?, ?, ?)
                ");

                $adjustmentStmt->execute([
                    $companyId,
                    $destination['id'],
                    $source['employee_id'],
                    $source['leave_type_id'],
                    $daysToTransfer,
                    $previousValue,
                    $newValue,
                    'Leave carry forward from ' . $fromYear . ' to ' . $toYear,
                    $userId
                ]);

                $transferredCount++;
                $transferredDays += $daysToTransfer;
            }

            $pdo->commit();

            set_flash(
                'success',
                $transferredCount > 0
                    ? number_format($transferredDays, 2) . ' leave days transferred successfully for ' . $transferredCount . ' employee leave records.'
                    : 'No eligible leave balances were available for carry forward.'
            );

            redirect(
                app_url('leave/carry-forward.php?from_year=' . $fromYear)
            );

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to complete the carry-forward process. Please try again.';
        }
    }
}

// Load eligible balances for the preview.
if (empty($errors)) {

    $previewStmt = $pdo->prepare("
        SELECT
            lb.id AS balance_id,
            lb.employee_id,
            lb.leave_type_id,
            lb.entitled_days,
            lb.carried_forward_days,
            lb.used_days,
            e.first_name,
            e.last_name,
            e.employee_number,
            lt.name AS leave_type,
            lt.days_per_year,
            lt.max_carry_forward_days
        FROM leave_balances lb
        INNER JOIN employees e
            ON e.id = lb.employee_id
        INNER JOIN leave_types lt
            ON lt.id = lb.leave_type_id
        WHERE lb.company_id = ?
          AND lb.leave_year = ?
          AND e.archived_at IS NULL
          AND lt.carry_forward_allowed = 1
          AND lt.max_carry_forward_days > 0
          AND NOT EXISTS (
              SELECT 1
              FROM leave_carry_forward_transfers cft
              WHERE cft.company_id = lb.company_id
                AND cft.employee_id = lb.employee_id
                AND cft.leave_type_id = lb.leave_type_id
                AND cft.from_year = ?
                AND cft.to_year = ?
          )
        ORDER BY e.first_name, e.last_name, lt.name
    ");

    $previewStmt->execute([
        $companyId,
        $fromYear,
        $fromYear,
        $toYear
    ]);

    $sourceRows = $previewStmt->fetchAll();

    foreach ($sourceRows as $source) {

        $availableDays = max(
            0,
            (float) $source['entitled_days']
            + (float) $source['carried_forward_days']
            - (float) $source['used_days']
        );

        $maximumDays = (float) $source['max_carry_forward_days'];

        $daysToTransfer = round(
            min($availableDays, $maximumDays),
            2
        );

        if ($daysToTransfer <= 0) {
            continue;
        }

        $previewRows[] = [
            'employee' => $source['first_name'] . ' ' . $source['last_name'],
            'employee_number' => $source['employee_number'],
            'leave_type' => $source['leave_type'],
            'entitled' => (float) $source['entitled_days'],
            'carried' => (float) $source['carried_forward_days'],
            'used' => (float) $source['used_days'],
            'available' => $availableDays,
            'maximum' => $maximumDays,
            'transfer' => $daysToTransfer
        ];

        $totalEligibleDays += $daysToTransfer;
        $totalEmployees++;
    }
}

$pageTitle = 'Leave Carry Forward';

require_once __DIR__ . '/../includes/header.php';
?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-4 md:p-8 max-w-7xl mx-auto">

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">

            <div>
                <h1 class="text-2xl font-semibold text-payvora-navy">
                    Leave Carry Forward
                </h1>

                <p class="text-sm text-payvora-muted mt-1">
                    Transfer eligible unused leave days into the next leave year.
                </p>
            </div>

            <a
                href="<?= e(app_url('leave/balances.php')) ?>"
                class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl border border-gray-200 text-sm font-medium text-payvora-navy hover:bg-gray-50"
            >
                Back to Leave Balances
            </a>

        </div>

        <?php if ($message = get_flash('success')): ?>
            <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 text-sm text-green-700">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($message = get_flash('error')): ?>
            <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">

            <div class="bg-white border border-gray-100 rounded-2xl p-5">
                <p class="text-sm text-payvora-muted">Eligible Records</p>
                <p class="text-2xl font-semibold text-payvora-navy mt-2">
                    <?= number_format($totalEmployees) ?>
                </p>
            </div>

            <div class="bg-white border border-gray-100 rounded-2xl p-5">
                <p class="text-sm text-payvora-muted">Total Transferable Days</p>
                <p class="text-2xl font-semibold text-payvora-navy mt-2">
                    <?= number_format($totalEligibleDays, 2) ?>
                </p>
            </div>

            <div class="bg-white border border-gray-100 rounded-2xl p-5">
                <p class="text-sm text-payvora-muted">Transfer Period</p>
                <p class="text-2xl font-semibold text-payvora-navy mt-2">
                    <?= e($fromYear . ' → ' . $toYear) ?>
                </p>
            </div>

        </div>

        <div class="bg-white border border-gray-100 rounded-2xl p-6 mb-6">

            <h2 class="text-lg font-semibold text-payvora-navy mb-4">
                Select Transfer Period
            </h2>

            <form method="GET" class="flex flex-col sm:flex-row sm:items-end gap-4">

                <div class="w-full sm:max-w-xs">

                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Completed Leave Year
                    </label>

                    <select
                        name="from_year"
                        required
                        class="w-full border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary/20 focus:border-payvora-primary"
                    >
                        <?php for ($year = $currentYear - 1; $year >= max(2000, $currentYear - 10); $year--): ?>
                            <option
                                value="<?= $year ?>"
                                <?= $fromYear === $year ? 'selected' : '' ?>
                            >
                                <?= $year ?>
                            </option>
                        <?php endfor; ?>
                    </select>

                </div>

                <div class="w-full sm:max-w-xs">

                    <label class="block text-sm font-medium text-payvora-navy mb-2">
                        Destination Year
                    </label>

                    <div class="w-full border border-gray-100 bg-gray-50 rounded-xl px-4 py-3 text-sm text-payvora-navy">
                        <?= e((string) $toYear) ?>
                    </div>

                </div>

                <button
                    type="submit"
                    class="px-5 py-3 rounded-xl bg-payvora-primary text-white text-sm font-medium hover:opacity-90"
                >
                    Preview Balances
                </button>

            </form>

            <p class="text-xs text-payvora-muted mt-4">
                Only completed leave years can be transferred. The destination year is automatically set to the following year.
            </p>

        </div>

        <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden">

            <div class="p-6 border-b border-gray-100">

                <h2 class="text-lg font-semibold text-payvora-navy">
                    Eligible Leave Balances
                </h2>

                <p class="text-sm text-payvora-muted mt-1">
                    Only leave types that allow carry forward are included.
                </p>

            </div>

            <?php if (!empty($previewRows)): ?>

                <div class="overflow-x-auto">

                    <table class="w-full text-sm">

                        <thead class="bg-gray-50 text-payvora-muted">
                            <tr>
                                <th class="text-left px-6 py-4 font-medium">Employee</th>
                                <th class="text-left px-6 py-4 font-medium">Leave Type</th>
                                <th class="text-right px-6 py-4 font-medium">Entitled</th>
                                <th class="text-right px-6 py-4 font-medium">Carried</th>
                                <th class="text-right px-6 py-4 font-medium">Used</th>
                                <th class="text-right px-6 py-4 font-medium">Available</th>
                                <th class="text-right px-6 py-4 font-medium">Maximum</th>
                                <th class="text-right px-6 py-4 font-medium">Transfer</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-gray-100">

                            <?php foreach ($previewRows as $row): ?>

                                <tr class="hover:bg-gray-50">

                                    <td class="px-6 py-4">
                                        <p class="font-medium text-payvora-navy">
                                            <?= e($row['employee']) ?>
                                        </p>
                                        <p class="text-xs text-payvora-muted mt-1">
                                            <?= e($row['employee_number']) ?>
                                        </p>
                                    </td>

                                    <td class="px-6 py-4 text-payvora-navy">
                                        <?= e($row['leave_type']) ?>
                                    </td>

                                    <td class="px-6 py-4 text-right">
                                        <?= number_format($row['entitled'], 2) ?>
                                    </td>

                                    <td class="px-6 py-4 text-right">
                                        <?= number_format($row['carried'], 2) ?>
                                    </td>

                                    <td class="px-6 py-4 text-right">
                                        <?= number_format($row['used'], 2) ?>
                                    </td>

                                    <td class="px-6 py-4 text-right">
                                        <?= number_format($row['available'], 2) ?>
                                    </td>

                                    <td class="px-6 py-4 text-right">
                                        <?= number_format($row['maximum'], 2) ?>
                                    </td>

                                    <td class="px-6 py-4 text-right font-semibold text-payvora-navy">
                                        <?= number_format($row['transfer'], 2) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <div class="p-6 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                    <div>
                        <p class="text-sm font-medium text-payvora-navy">
                            Total: <?= number_format($totalEligibleDays, 2) ?> days
                        </p>
                        <p class="text-xs text-payvora-muted mt-1">
                            <?= number_format($totalEmployees) ?> eligible employee leave records.
                        </p>
                    </div>

                    <form
                        method="POST"
                        action="<?= e(app_url('leave/carry-forward.php?from_year=' . $fromYear)) ?>"
                        onsubmit="return confirm('Are you sure you want to transfer all eligible leave balances from <?= e((string) $fromYear) ?> to <?= e((string) $toYear) ?>? This action will update employee balances.');"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <input
                            type="hidden"
                            name="from_year"
                            value="<?= e((string) $fromYear) ?>"
                        >

                        <button
                            type="submit"
                            class="w-full sm:w-auto px-6 py-3 rounded-xl bg-payvora-primary text-white text-sm font-medium hover:opacity-90"
                        >
                            Execute Carry Forward
                        </button>

                    </form>

                </div>

            <?php else: ?>

                <div class="p-10 text-center">

                    <h3 class="text-base font-semibold text-payvora-navy">
                        No Eligible Leave Balances
                    </h3>

                    <p class="text-sm text-payvora-muted mt-2">
                        There are no unused leave balances available for carry forward for this period, or all eligible balances have already been transferred.
                    </p>

                </div>

            <?php endif; ?>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
