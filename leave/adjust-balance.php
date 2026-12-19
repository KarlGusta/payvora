
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];
$userId = (int) $user['id'];

$pageTitle = 'Adjust Leave Balance';

$errors = [];

$balanceId = (int) ($_GET['id'] ?? $_POST['balance_id'] ?? 0);

// Get the selected balance.
$stmt = $pdo->prepare("
    SELECT
        lb.*,
        e.employee_number,
        e.first_name,
        e.last_name,
        lt.name AS leave_type,
        lt.code AS leave_code
    FROM leave_balances lb
    INNER JOIN employees e ON e.id = lb.employee_id
    INNER JOIN leave_types lt ON lt.id = lb.leave_type_id
    WHERE lb.id = ?
      AND lb.company_id = ?
      AND e.archived_at IS NULL
    LIMIT 1
");

$stmt->execute([$balanceId, $companyId]);
$balance = $stmt->fetch();

if (!$balance) {
    set_flash('error', 'Leave balance not found.');
    redirect(app_url('leave/balances.php'));
}

// Default form values.
$adjustmentType = 'entitlement';
$adjustmentDays = '';
$reason = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $adjustmentType = trim($_POST['adjustment_type'] ?? '');
    $adjustmentDays = trim($_POST['adjustment_days'] ?? '');
    $reason = trim($_POST['reason'] ?? '');

    // CSRF validation.
    if (
        empty($_POST['csrf_token']) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid form submission. Please refresh and try again.';
    }

    $allowedTypes = [
        'entitlement',
        'carried_forward',
        'used_days'
    ];

    if (!in_array($adjustmentType, $allowedTypes, true)) {
        $errors[] = 'Please select a valid adjustment type.';
    }

    if ($adjustmentDays === '' || !is_numeric($adjustmentDays)) {
        $errors[] = 'Enter a valid adjustment amount.';
    } elseif ((float) $adjustmentDays == 0) {
        $errors[] = 'Adjustment amount cannot be zero.';
    }

    if ($reason === '') {
        $errors[] = 'Please provide a reason for this adjustment.';
    }

    if (strlen($reason) > 5000) {
        $errors[] = 'The adjustment reason is too long.';
    }

    if (empty($errors)) {

        $amount = round((float) $adjustmentDays, 2);

        try {

            $pdo->beginTransaction();

            // Lock the balance to prevent simultaneous conflicting changes.
            $lockStmt = $pdo->prepare("
                SELECT *
                FROM leave_balances
                WHERE id = ?
                  AND company_id = ?
                FOR UPDATE
            ");

            $lockStmt->execute([$balanceId, $companyId]);
            $lockedBalance = $lockStmt->fetch();

            if (!$lockedBalance) {
                throw new Exception('Leave balance could not be found.');
            }

            $columnMap = [
                'entitlement' => 'entitled_days',
                'carried_forward' => 'carried_forward_days',
                'used_days' => 'used_days'
            ];

            $column = $columnMap[$adjustmentType];

            $previousValue = (float) $lockedBalance[$column];
            $newValue = round($previousValue + $amount, 2);

            if ($newValue < 0) {
                throw new Exception(
                    'The adjustment cannot make this balance value negative.'
                );
            }

            // Calculate the resulting available balance.
            $entitled = (float) $lockedBalance['entitled_days'];
            $carried = (float) $lockedBalance['carried_forward_days'];
            $used = (float) $lockedBalance['used_days'];

            if ($adjustmentType === 'entitlement') {
                $entitled = $newValue;
            } elseif ($adjustmentType === 'carried_forward') {
                $carried = $newValue;
            } else {
                $used = $newValue;
            }

            $available = $entitled + $carried - $used;

            if ($available < 0) {
                throw new Exception(
                    'This adjustment would create a negative available leave balance.'
                );
            }

            // Update the balance.
            $updateStmt = $pdo->prepare("
                UPDATE leave_balances
                SET $column = ?
                WHERE id = ?
                  AND company_id = ?
            ");

            $updateStmt->execute([
                $newValue,
                $balanceId,
                $companyId
            ]);

            // Record the adjustment history.
            $historyStmt = $pdo->prepare("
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
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $historyStmt->execute([
                $companyId,
                $balanceId,
                (int) $lockedBalance['employee_id'],
                (int) $lockedBalance['leave_type_id'],
                $adjustmentType,
                $amount,
                $previousValue,
                $newValue,
                $reason,
                $userId
            ]);

            $pdo->commit();

            set_flash('success', 'Leave balance adjusted successfully.');

            redirect(app_url('leave/balances.php'));

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $e instanceof PDOException
                ? 'The adjustment could not be saved. Please check the database and try again.'
                : $e->getMessage();
        }
    }
}

// Generate CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$currentEntitled = (float) $balance['entitled_days'];
$currentCarried = (float) $balance['carried_forward_days'];
$currentUsed = (float) $balance['used_days'];

$currentAvailable = $currentEntitled + $currentCarried - $currentUsed;

require_once __DIR__ . '/../includes/header.php';
?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-6 lg:p-8">

        <div class="max-w-4xl mx-auto space-y-6">

            <!-- Heading -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>
                    <h1 class="text-2xl font-bold text-gray-900">
                        Adjust Leave Balance
                    </h1>

                    <p class="text-sm text-gray-500 mt-1">
                        Correct or update an employee's leave entitlement.
                    </p>
                </div>

                <a
                    href="<?= e(app_url('leave/balances.php')) ?>"
                    class="px-4 py-2.5 rounded-xl bg-white border border-gray-200 text-sm font-semibold text-gray-700 hover:bg-gray-50"
                >
                    Back to Balances
                </a>

            </div>

            <!-- Employee information -->
            <div class="bg-white rounded-2xl border border-gray-100 p-6">

                <h2 class="font-semibold text-gray-900 mb-4">
                    Employee Information
                </h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">

                    <div>
                        <p class="text-xs text-gray-500">Employee</p>
                        <p class="font-semibold text-gray-900 mt-1">
                            <?= e($balance['first_name'] . ' ' . $balance['last_name']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-500">Employee Number</p>
                        <p class="font-semibold text-gray-900 mt-1">
                            <?= e($balance['employee_number']) ?>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-500">Leave Type</p>
                        <p class="font-semibold text-gray-900 mt-1">
                            <?= e($balance['leave_type']) ?>
                            (<?= e($balance['leave_code']) ?>)
                        </p>
                    </div>

                    <div>
                        <p class="text-xs text-gray-500">Leave Year</p>
                        <p class="font-semibold text-gray-900 mt-1">
                            <?= e($balance['leave_year']) ?>
                        </p>
                    </div>

                </div>

            </div>

            <!-- Current balance -->
            <div class="bg-white rounded-2xl border border-gray-100 p-6">

                <h2 class="font-semibold text-gray-900 mb-4">
                    Current Leave Balance
                </h2>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">

                    <div class="bg-gray-50 rounded-xl p-4">
                        <p class="text-xs text-gray-500">Entitled</p>
                        <p class="text-xl font-bold text-gray-900 mt-2">
                            <?= number_format($currentEntitled, 2) ?>
                        </p>
                    </div>

                    <div class="bg-gray-50 rounded-xl p-4">
                        <p class="text-xs text-gray-500">Carried Forward</p>
                        <p class="text-xl font-bold text-gray-900 mt-2">
                            <?= number_format($currentCarried, 2) ?>
                        </p>
                    </div>

                    <div class="bg-gray-50 rounded-xl p-4">
                        <p class="text-xs text-gray-500">Used</p>
                        <p class="text-xl font-bold text-amber-600 mt-2">
                            <?= number_format($currentUsed, 2) ?>
                        </p>
                    </div>

                    <div class="bg-gray-50 rounded-xl p-4">
                        <p class="text-xs text-gray-500">Available</p>
                        <p class="text-xl font-bold text-emerald-600 mt-2">
                            <?= number_format($currentAvailable, 2) ?>
                        </p>
                    </div>

                </div>

            </div>

            <!-- Adjustment form -->
            <div class="bg-white rounded-2xl border border-gray-100 p-6">

                <h2 class="font-semibold text-gray-900 mb-2">
                    Make an Adjustment
                </h2>

                <p class="text-sm text-gray-500 mb-6">
                    Enter a positive amount to increase a value or a negative amount to decrease it.
                </p>

                <?php if (!empty($errors)): ?>

                    <div class="mb-5 p-4 rounded-xl bg-red-50 border border-red-100 text-red-700">

                        <ul class="list-disc pl-5 space-y-1 text-sm">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>

                    </div>

                <?php endif; ?>

                <form method="POST" class="space-y-5">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <input
                        type="hidden"
                        name="balance_id"
                        value="<?= (int) $balance['id'] ?>"
                    >

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Adjustment Type
                        </label>

                        <select
                            name="adjustment_type"
                            required
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >
                            <option
                                value="entitlement"
                                <?= $adjustmentType === 'entitlement' ? 'selected' : '' ?>
                            >
                                Annual Entitlement
                            </option>

                            <option
                                value="carried_forward"
                                <?= $adjustmentType === 'carried_forward' ? 'selected' : '' ?>
                            >
                                Carried Forward Days
                            </option>

                            <option
                                value="used_days"
                                <?= $adjustmentType === 'used_days' ? 'selected' : '' ?>
                            >
                                Used Days
                            </option>
                        </select>

                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Adjustment Amount
                        </label>

                        <input
                            type="number"
                            name="adjustment_days"
                            step="0.01"
                            required
                            value="<?= e($adjustmentDays) ?>"
                            placeholder="Example: 2 or -1"
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >

                        <p class="text-xs text-gray-500 mt-2">
                            Positive values increase the balance. Negative values decrease it.
                        </p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">
                            Reason for Adjustment
                        </label>

                        <textarea
                            name="reason"
                            rows="4"
                            required
                            placeholder="Explain why this adjustment is necessary..."
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        ><?= e($reason) ?></textarea>

                    </div>

                    <div class="p-4 rounded-xl bg-amber-50 border border-amber-100">

                        <p class="text-sm text-amber-800">
                            Every adjustment will be recorded with the administrator's name, date, previous value, new value and reason.
                        </p>

                    </div>

                    <div class="flex flex-col sm:flex-row gap-3">

                        <button
                            type="submit"
                            class="px-6 py-3 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
                        >
                            Save Adjustment
                        </button>

                        <a
                            href="<?= e(app_url('leave/balances.php')) ?>"
                            class="px-6 py-3 rounded-xl border border-gray-200 text-gray-700 text-sm font-semibold text-center hover:bg-gray-50"
                        >
                            Cancel
                        </a>

                    </div>

                </form>

            </div>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
