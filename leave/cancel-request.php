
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

// Only company administrators and HR managers can cancel leave.
$allowedRoles = ['company_admin', 'hr_manager'];

if (!in_array($user['role'] ?? '', $allowedRoles, true)) {
    set_flash('error', 'You are not authorised to cancel leave applications.');
    redirect(app_url('leave/requests.php'));
}

$companyId = (int) $user['company_id'];
$userId = (int) $user['id'];

$requestId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$requestId || $requestId < 1) {
    set_flash('error', 'Invalid leave request.');
    redirect(app_url('leave/requests.php'));
}

// Fetch the leave request.
$stmt = $pdo->prepare("
    SELECT
        lr.*,
        e.first_name,
        e.last_name,
        e.employee_number,
        lt.name AS leave_type,
        lt.is_paid
    FROM leave_requests lr
    INNER JOIN employees e ON e.id = lr.employee_id
    INNER JOIN leave_types lt ON lt.id = lr.leave_type_id
    WHERE lr.id = ?
      AND lr.company_id = ?
    LIMIT 1
");

$stmt->execute([$requestId, $companyId]);
$request = $stmt->fetch();

if (!$request) {
    set_flash('error', 'Leave request not found.');
    redirect(app_url('leave/requests.php'));
}

if (!in_array($request['status'], ['pending', 'approved'], true)) {
    set_flash('error', 'This leave request cannot be cancelled.');
    redirect(app_url('leave/view-request.php?id=' . $requestId));
}

// Generate CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$reason = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $reason = trim($_POST['cancellation_reason'] ?? '');

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    if ($reason === '') {
        $errors[] = 'Please provide a cancellation reason.';
    }

    if (strlen($reason) > 5000) {
        $errors[] = 'The cancellation reason is too long.';
    }

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            // Lock the leave request to prevent duplicate cancellation.
            $lockStmt = $pdo->prepare("
                SELECT *
                FROM leave_requests
                WHERE id = ?
                  AND company_id = ?
                FOR UPDATE
            ");

            $lockStmt->execute([$requestId, $companyId]);
            $lockedRequest = $lockStmt->fetch();

            if (
                !$lockedRequest ||
                !in_array($lockedRequest['status'], ['pending', 'approved'], true)
            ) {
                throw new RuntimeException(
                    'This leave request has already been processed or cancelled.'
                );
            }

            // Restore the balance only for approved paid leave.
            if (
                $lockedRequest['status'] === 'approved' &&
                (int) $request['is_paid'] === 1
            ) {

                $start = new DateTimeImmutable($lockedRequest['start_date']);
                $end = new DateTimeImmutable($lockedRequest['end_date']);

                $yearGroups = [];

                for (
                    $date = $start;
                    $date <= $end;
                    $date = $date->modify('+1 day')
                ) {

                    // Exclude Saturdays and Sundays.
                    if ((int) $date->format('N') <= 5) {

                        $leaveYear = (int) $date->format('Y');

                        if (!isset($yearGroups[$leaveYear])) {
                            $yearGroups[$leaveYear] = 0;
                        }

                        $yearGroups[$leaveYear]++;
                    }
                }

                $calculatedDays = array_sum($yearGroups);

                if (
                    abs(
                        $calculatedDays -
                        (float) $lockedRequest['total_days']
                    ) > 0.001
                ) {
                    throw new RuntimeException(
                        'The original leave days could not be verified. Please review this request manually.'
                    );
                }

                foreach ($yearGroups as $leaveYear => $days) {

                    // Lock the corresponding leave balance.
                    $balanceStmt = $pdo->prepare("
                        SELECT *
                        FROM leave_balances
                        WHERE company_id = ?
                          AND employee_id = ?
                          AND leave_type_id = ?
                          AND leave_year = ?
                        FOR UPDATE
                    ");

                    $balanceStmt->execute([
                        $companyId,
                        $lockedRequest['employee_id'],
                        $lockedRequest['leave_type_id'],
                        $leaveYear
                    ]);

                    $balance = $balanceStmt->fetch();

                    if (!$balance) {
                        throw new RuntimeException(
                            'The original leave balance was not found. Cancellation was stopped to protect your records.'
                        );
                    }

                    $newUsedDays = (float) $balance['used_days'] - $days;

                    if ($newUsedDays < -0.001) {
                        throw new RuntimeException(
                            'The leave balance does not contain enough recorded used days to reverse this request.'
                        );
                    }

                    $newUsedDays = max(0, $newUsedDays);

                    // Restore the deducted leave days.
                    $updateBalance = $pdo->prepare("
                        UPDATE leave_balances
                        SET used_days = ?
                        WHERE id = ?
                    ");

                    $updateBalance->execute([
                        $newUsedDays,
                        $balance['id']
                    ]);

                    // Record the restoration in the adjustment history.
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
                        ) VALUES (?, ?, ?, ?, 'used_days', ?, ?, ?, ?, ?)
                    ");

                    $adjustmentStmt->execute([
                        $companyId,
                        $balance['id'],
                        $lockedRequest['employee_id'],
                        $lockedRequest['leave_type_id'],
                        -$days,
                        $balance['used_days'],
                        $newUsedDays,
                        'Restoration after leave cancellation: ' . $reason,
                        $userId
                    ]);
                }
            }

            // Mark the leave request as cancelled.
            $cancelStmt = $pdo->prepare("
                UPDATE leave_requests
                SET
                    status = 'cancelled',
                    cancelled_by = ?,
                    cancelled_at = NOW(),
                    cancellation_reason = ?
                WHERE id = ?
                  AND company_id = ?
            ");

            $cancelStmt->execute([
                $userId,
                $reason,
                $requestId,
                $companyId
            ]);

            $pdo->commit();

            set_flash('success', 'Leave request cancelled successfully.');

            redirect(
                app_url('leave/view-request.php?id=' . $requestId)
            );

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Unable to cancel the leave request. Please try again.';
        }
    }
}

$pageTitle = 'Cancel Leave Request';

require_once __DIR__ . '/../includes/header.php';
?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-4 md:p-8 max-w-4xl mx-auto">

        <div class="mb-8">
            <h1 class="text-2xl font-semibold text-payvora-navy">
                Cancel Leave Request
            </h1>

            <p class="text-sm text-payvora-muted mt-1">
                Review the application and provide a reason for cancellation.
            </p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="bg-white border border-gray-100 rounded-2xl p-6 mb-6">

            <h2 class="text-lg font-semibold text-payvora-navy mb-5">
                Application Details
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">

                <div>
                    <p class="text-xs text-payvora-muted mb-1">Employee</p>
                    <p class="text-sm font-medium text-payvora-navy">
                        <?= e($request['first_name'] . ' ' . $request['last_name']) ?>
                    </p>
                    <p class="text-xs text-payvora-muted">
                        <?= e($request['employee_number']) ?>
                    </p>
                </div>

                <div>
                    <p class="text-xs text-payvora-muted mb-1">Leave Type</p>
                    <p class="text-sm font-medium text-payvora-navy">
                        <?= e($request['leave_type']) ?>
                    </p>
                    <p class="text-xs text-payvora-muted">
                        <?= (int) $request['is_paid'] === 1
                            ? 'Paid leave'
                            : 'Unpaid leave' ?>
                    </p>
                </div>

                <div>
                    <p class="text-xs text-payvora-muted mb-1">Start Date</p>
                    <p class="text-sm font-medium text-payvora-navy">
                        <?= e(date('d M Y', strtotime($request['start_date']))) ?>
                    </p>
                </div>

                <div>
                    <p class="text-xs text-payvora-muted mb-1">End Date</p>
                    <p class="text-sm font-medium text-payvora-navy">
                        <?= e(date('d M Y', strtotime($request['end_date']))) ?>
                    </p>
                </div>

                <div>
                    <p class="text-xs text-payvora-muted mb-1">Total Days</p>
                    <p class="text-sm font-medium text-payvora-navy">
                        <?= number_format((float) $request['total_days'], 2) ?>
                    </p>
                </div>

                <div>
                    <p class="text-xs text-payvora-muted mb-1">Current Status</p>
                    <p class="text-sm font-semibold text-payvora-navy">
                        <?= e(ucfirst($request['status'])) ?>
                    </p>
                </div>

            </div>

        </div>

        <form method="POST" class="bg-white border border-gray-100 rounded-2xl p-6">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <label class="block text-sm font-medium text-payvora-navy mb-2">
                Cancellation Reason
                <span class="text-red-500">*</span>
            </label>

            <textarea
                name="cancellation_reason"
                rows="4"
                required
                maxlength="5000"
                placeholder="Explain why this leave application is being cancelled..."
                class="w-full border border-gray-200 rounded-xl px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary/20 focus:border-payvora-primary"
            ><?= e($reason) ?></textarea>

            <p class="text-xs text-payvora-muted mt-2">
                <?php if (
                    $request['status'] === 'approved' &&
                    (int) $request['is_paid'] === 1
                ): ?>
                    Cancelling this approved paid leave will restore the deducted leave days.
                <?php elseif ($request['status'] === 'pending'): ?>
                    This application is pending. No leave balance adjustment will be made.
                <?php else: ?>
                    This approved unpaid leave will be cancelled without a balance adjustment.
                <?php endif; ?>
            </p>

            <div class="flex flex-wrap justify-end gap-3 mt-6">

                <a
                    href="<?= e(app_url('leave/view-request.php?id=' . $requestId)) ?>"
                    class="px-5 py-2.5 rounded-xl border border-gray-200 text-sm font-medium text-payvora-navy hover:bg-gray-50"
                >
                    Go Back
                </a>

                <button
                    type="submit"
                    onclick="return confirm('Are you sure you want to cancel this leave application?');"
                    class="px-5 py-2.5 rounded-xl bg-red-600 text-white text-sm font-medium hover:bg-red-700"
                >
                    Cancel Leave Request
                </button>

            </div>

        </form>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
