
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];
$userId = (int) $user['id'];

$pageTitle = 'Leave Request Details';

$requestId = (int) ($_GET['id'] ?? 0);

if ($requestId <= 0) {
    set_flash('error', 'Invalid leave request.');
    redirect(app_url('leave/requests.php'));
}

$allowedRoles = ['company_admin', 'hr_manager'];

if (!in_array($user['role'] ?? '', $allowedRoles, true)) {
    set_flash('error', 'You are not authorised to review leave applications.');
    redirect(app_url('leave/requests.php'));
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];
$errors = [];

// Calculate working days grouped by calendar year.
function leave_days_by_year(string $startDate, string $endDate): array
{
    $daysByYear = [];

    $start = new DateTimeImmutable($startDate);
    $end = new DateTimeImmutable($endDate);

    for ($date = $start; $date <= $end; $date = $date->modify('+1 day')) {

        if ((int) $date->format('N') >= 6) {
            continue;
        }

        $year = (int) $date->format('Y');

        if (!isset($daysByYear[$year])) {
            $daysByYear[$year] = 0;
        }

        $daysByYear[$year]++;
    }

    return $daysByYear;
}

// Handle approval or rejection.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postedToken = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';
    $reviewComments = trim($_POST['review_comments'] ?? '');

    if (!is_string($postedToken) || !hash_equals($csrfToken, $postedToken)) {
        $errors[] = 'Your session has expired. Please refresh the page and try again.';
    }

    if (!in_array($action, ['approve', 'reject'], true)) {
        $errors[] = 'Invalid review action.';
    }

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            $requestStmt = $pdo->prepare("
                SELECT
                    lr.*,
                    lt.name AS leave_type_name,
                    lt.days_per_year,
                    lt.is_paid,
                    e.first_name,
                    e.last_name,
                    e.employee_number
                FROM leave_requests lr
                INNER JOIN leave_types lt ON lt.id = lr.leave_type_id
                INNER JOIN employees e ON e.id = lr.employee_id
                WHERE lr.id = ?
                  AND lr.company_id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $requestStmt->execute([$requestId, $companyId]);
            $request = $requestStmt->fetch(PDO::FETCH_ASSOC);

            if (!$request) {
                throw new RuntimeException('Leave request not found.');
            }

            if ($request['status'] !== 'pending') {
                throw new RuntimeException('This application has already been reviewed.');
            }

            if ($action === 'approve') {

                if ((int) $request['is_paid'] === 1) {

                    $daysByYear = leave_days_by_year(
                        $request['start_date'],
                        $request['end_date']
                    );

                    $totalCalculatedDays = array_sum($daysByYear);

                    if (
                        $totalCalculatedDays <= 0 ||
                        abs($totalCalculatedDays - (float) $request['total_days']) > 0.01
                    ) {
                        throw new RuntimeException(
                            'The application dates do not match the recorded working days.'
                        );
                    }

                    foreach ($daysByYear as $year => $requestedDays) {

                        $createBalanceStmt = $pdo->prepare("
                            INSERT IGNORE INTO leave_balances (
                                company_id,
                                employee_id,
                                leave_type_id,
                                leave_year,
                                entitled_days,
                                carried_forward_days,
                                used_days
                            )
                            VALUES (?, ?, ?, ?, ?, 0, 0)
                        ");

                        $createBalanceStmt->execute([
                            $companyId,
                            $request['employee_id'],
                            $request['leave_type_id'],
                            $year,
                            $request['days_per_year']
                        ]);

                        $balanceStmt = $pdo->prepare("
                            SELECT
                                id,
                                entitled_days,
                                carried_forward_days,
                                used_days
                            FROM leave_balances
                            WHERE company_id = ?
                              AND employee_id = ?
                              AND leave_type_id = ?
                              AND leave_year = ?
                            LIMIT 1
                            FOR UPDATE
                        ");

                        $balanceStmt->execute([
                            $companyId,
                            $request['employee_id'],
                            $request['leave_type_id'],
                            $year
                        ]);

                        $balance = $balanceStmt->fetch(PDO::FETCH_ASSOC);

                        if (!$balance) {
                            throw new RuntimeException(
                                'Unable to retrieve the employee leave balance.'
                            );
                        }

                        $availableDays =
                            (float) $balance['entitled_days']
                            + (float) $balance['carried_forward_days']
                            - (float) $balance['used_days'];

                        if ($availableDays < $requestedDays) {
                            throw new RuntimeException(
                                'Insufficient leave balance for ' . $year .
                                '. Available: ' . number_format(max(0, $availableDays), 2) .
                                ' days. Required: ' . number_format($requestedDays, 2) . ' days.'
                            );
                        }

                        $updateBalanceStmt = $pdo->prepare("
                            UPDATE leave_balances
                            SET used_days = used_days + ?
                            WHERE id = ?
                        ");

                        $updateBalanceStmt->execute([
                            $requestedDays,
                            $balance['id']
                        ]);
                    }
                }

                $newStatus = 'approved';
                $successMessage = 'Leave application approved successfully.';

            } else {

                $newStatus = 'rejected';
                $successMessage = 'Leave application rejected successfully.';
            }

            $updateRequestStmt = $pdo->prepare("
                UPDATE leave_requests
                SET
                    status = ?,
                    reviewed_by = ?,
                    reviewed_at = NOW(),
                    review_comments = ?
                WHERE id = ?
                  AND company_id = ?
            ");

            $updateRequestStmt->execute([
                $newStatus,
                $userId,
                $reviewComments !== '' ? $reviewComments : null,
                $requestId,
                $companyId
            ]);

            $pdo->commit();

            set_flash('success', $successMessage);
            redirect(app_url('leave/view-request.php?id=' . $requestId));

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'Something went wrong while processing the application. Please try again.';
        }
    }
}

// Fetch application details.
$stmt = $pdo->prepare("
    SELECT
        lr.*,
        e.first_name,
        e.last_name,
        e.employee_number,
        e.work_email,
        e.phone,
        d.name AS department_name,
        p.title AS position_name,
        lt.name AS leave_type_name,
        lt.code AS leave_type_code,
        lt.description AS leave_type_description,
        lt.days_per_year,
        lt.is_paid,
        lt.carry_forward_allowed,
        lt.max_carry_forward_days,
        reviewer.name AS reviewer_name,
        canceller.name AS canceller_name
    FROM leave_requests lr
    INNER JOIN employees e ON e.id = lr.employee_id
    INNER JOIN leave_types lt ON lt.id = lr.leave_type_id
    LEFT JOIN departments d ON d.id = e.department_id
    LEFT JOIN positions p ON p.id = e.position_id
    LEFT JOIN users reviewer ON reviewer.id = lr.reviewed_by
    LEFT JOIN users canceller ON canceller.id = lr.cancelled_by
    WHERE lr.id = ?
      AND lr.company_id = ?
    LIMIT 1
");

$stmt->execute([$requestId, $companyId]);
$request = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$request) {
    set_flash('error', 'Leave request not found.');
    redirect(app_url('leave/requests.php'));
}

function leave_detail_status_class(string $status): string
{
    return match ($status) {
        'pending' => 'bg-amber-50 text-amber-700',
        'approved' => 'bg-emerald-50 text-emerald-700',
        'rejected' => 'bg-red-50 text-red-700',
        'cancelled' => 'bg-gray-100 text-gray-600',
        default => 'bg-gray-100 text-gray-600',
    };
}

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-4 sm:p-6 lg:p-8 space-y-6">

        <!-- Page heading -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

            <div>
                <a href="<?= app_url('leave/requests.php') ?>"
                   class="inline-flex items-center gap-2 text-sm text-payvora-muted hover:text-payvora-primary mb-3">

                    <i data-lucide="arrow-left" class="w-4 h-4"></i>
                    Back to Leave Requests

                </a>

                <h1 class="text-2xl font-semibold text-payvora-navy">
                    Leave Request Details
                </h1>

                <p class="mt-1 text-sm text-payvora-muted">
                    Review the employee's leave application.
                </p>
            </div>

            <span class="inline-flex items-center px-4 py-2 rounded-full text-sm font-medium <?= leave_detail_status_class($request['status']) ?>">
                <?= e(ucfirst($request['status'])) ?>
            </span>

        </div>

        <!-- Flash messages -->
        <?php if ($successMessage = get_flash('success')): ?>
            <div class="p-4 rounded-xl bg-emerald-50 text-emerald-700">
                <?= e($successMessage) ?>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage = get_flash('error')): ?>
            <div class="p-4 rounded-xl bg-red-50 text-red-700">
                <?= e($errorMessage) ?>
            </div>
        <?php endif; ?>

        <!-- Validation errors -->
        <?php if (!empty($errors)): ?>
            <div class="p-4 rounded-xl bg-red-50 border border-red-100 text-red-700">
                <ul class="list-disc pl-5 space-y-1 text-sm">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">

            <!-- Main details -->
            <div class="xl:col-span-2 space-y-6">

                <!-- Employee -->
                <section class="bg-white rounded-2xl border border-gray-100 p-6">

                    <h2 class="font-semibold text-payvora-navy">
                        Employee Information
                    </h2>

                    <div class="mt-5 flex items-center gap-4">

                        <div class="w-14 h-14 rounded-2xl bg-payvora-light text-payvora-primary flex items-center justify-center text-xl font-semibold">
                            <?= e(mb_strtoupper(mb_substr($request['first_name'], 0, 1))) ?>
                        </div>

                        <div>
                            <p class="text-lg font-semibold text-payvora-navy">
                                <?= e($request['first_name'] . ' ' . $request['last_name']) ?>
                            </p>

                            <p class="text-sm text-payvora-muted mt-1">
                                <?= e($request['employee_number']) ?>
                            </p>
                        </div>

                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 mt-6">

                        <div>
                            <p class="text-xs text-payvora-muted">Department</p>
                            <p class="mt-1 text-sm font-medium text-payvora-navy">
                                <?= e($request['department_name'] ?: 'Not assigned') ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-xs text-payvora-muted">Position</p>
                            <p class="mt-1 text-sm font-medium text-payvora-navy">
                                <?= e($request['position_name'] ?: 'Not assigned') ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-xs text-payvora-muted">Work Email</p>
                            <p class="mt-1 text-sm font-medium text-payvora-navy">
                                <?= e($request['work_email'] ?: 'Not provided') ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-xs text-payvora-muted">Phone</p>
                            <p class="mt-1 text-sm font-medium text-payvora-navy">
                                <?= e($request['phone'] ?: 'Not provided') ?>
                            </p>
                        </div>

                    </div>

                </section>

                <!-- Leave details -->
                <section class="bg-white rounded-2xl border border-gray-100 p-6">

                    <h2 class="font-semibold text-payvora-navy">
                        Application Details
                    </h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mt-5">

                        <div>
                            <p class="text-xs text-payvora-muted">Leave Type</p>
                            <p class="mt-1 font-semibold text-payvora-navy">
                                <?= e($request['leave_type_name']) ?>
                            </p>
                            <p class="text-xs text-payvora-muted mt-1">
                                <?= e($request['leave_type_code']) ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-xs text-payvora-muted">Payment</p>
                            <p class="mt-1 font-semibold text-payvora-navy">
                                <?= (int) $request['is_paid'] === 1 ? 'Paid Leave' : 'Unpaid Leave' ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-xs text-payvora-muted">Start Date</p>
                            <p class="mt-1 font-medium text-payvora-navy">
                                <?= date('d F Y', strtotime($request['start_date'])) ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-xs text-payvora-muted">End Date</p>
                            <p class="mt-1 font-medium text-payvora-navy">
                                <?= date('d F Y', strtotime($request['end_date'])) ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-xs text-payvora-muted">Working Days Requested</p>
                            <p class="mt-1 text-2xl font-semibold text-payvora-primary">
                                <?= number_format((float) $request['total_days'], 2) ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-xs text-payvora-muted">Application Submitted</p>
                            <p class="mt-1 font-medium text-payvora-navy">
                                <?= date('d F Y, H:i', strtotime($request['created_at'])) ?>
                            </p>
                        </div>

                    </div>

                    <div class="mt-6 pt-5 border-t border-gray-100">

                        <p class="text-xs text-payvora-muted">
                            Reason for Leave
                        </p>

                        <p class="mt-2 text-sm leading-6 text-payvora-navy whitespace-pre-line">
                            <?= e($request['reason'] ?: 'No reason provided.') ?>
                        </p>

                    </div>

                </section>

                <!-- Review information -->
                <?php if ($request['reviewed_by']): ?>

                    <section class="bg-white rounded-2xl border border-gray-100 p-6">

                        <h2 class="font-semibold text-payvora-navy">
                            Review Information
                        </h2>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 mt-5">

                            <div>
                                <p class="text-xs text-payvora-muted">Reviewed By</p>
                                <p class="mt-1 text-sm font-medium text-payvora-navy">
                                    <?= e($request['reviewer_name'] ?: 'Not available') ?>
                                </p>
                            </div>

                            <div>
                                <p class="text-xs text-payvora-muted">Reviewed On</p>
                                <p class="mt-1 text-sm font-medium text-payvora-navy">
                                    <?= $request['reviewed_at']
                                        ? date('d F Y, H:i', strtotime($request['reviewed_at']))
                                        : 'Not available' ?>
                                </p>
                            </div>

                        </div>

                        <div class="mt-5 pt-5 border-t border-gray-100">

                            <p class="text-xs text-payvora-muted">
                                Review Comments
                            </p>

                            <p class="mt-2 text-sm text-payvora-navy whitespace-pre-line">
                                <?= e($request['review_comments'] ?: 'No review comments provided.') ?>
                            </p>

                        </div>

                    </section>

                <?php endif; ?>

                <!-- Cancellation information -->
                <?php if ($request['status'] === 'cancelled'): ?>

                    <section class="bg-gray-50 rounded-2xl border border-gray-200 p-6">

                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-gray-200 text-gray-700 flex items-center justify-center">
                                <i data-lucide="ban" class="w-5 h-5"></i>
                            </div>

                            <div>
                                <h2 class="font-semibold text-payvora-navy">
                                    Cancellation Information
                                </h2>
                                <p class="text-xs text-payvora-muted mt-1">
                                    This application has been cancelled.
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 mt-6">

                            <div>
                                <p class="text-xs text-payvora-muted">Cancelled By</p>
                                <p class="mt-1 text-sm font-medium text-payvora-navy">
                                    <?= e($request['canceller_name'] ?: 'Not available') ?>
                                </p>
                            </div>

                            <div>
                                <p class="text-xs text-payvora-muted">Cancelled On</p>
                                <p class="mt-1 text-sm font-medium text-payvora-navy">
                                    <?= $request['cancelled_at']
                                        ? date('d F Y, H:i', strtotime($request['cancelled_at']))
                                        : 'Not available' ?>
                                </p>
                            </div>

                        </div>

                        <div class="mt-5 pt-5 border-t border-gray-200">
                            <p class="text-xs text-payvora-muted">
                                Cancellation Reason
                            </p>

                            <p class="mt-2 text-sm text-payvora-navy whitespace-pre-line">
                                <?= e($request['cancellation_reason'] ?: 'No cancellation reason recorded.') ?>
                            </p>
                        </div>

                    </section>

                <?php endif; ?>

            </div>

            <!-- Actions -->
            <div class="space-y-6">

                <section class="bg-white rounded-2xl border border-gray-100 p-6">

                    <h2 class="font-semibold text-payvora-navy">
                        Review Application
                    </h2>

                    <?php if ($request['status'] === 'pending'): ?>

                        <p class="mt-2 text-sm text-payvora-muted leading-6">
                            Review the application carefully before making a decision.
                        </p>

                        <form method="POST" class="mt-6 space-y-5">

                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                            <div>
                                <label for="review_comments" class="block text-sm font-medium text-payvora-navy mb-2">
                                    Review Comments
                                </label>

                                <textarea
                                    name="review_comments"
                                    id="review_comments"
                                    rows="5"
                                    placeholder="Add comments about your decision..."
                                    class="w-full rounded-xl border border-gray-200 p-3 text-sm focus:outline-none focus:ring-2 focus:ring-payvora-primary/20"
                                ><?= e($_POST['review_comments'] ?? '') ?></textarea>

                                <p class="mt-2 text-xs text-payvora-muted">
                                    Comments are optional.
                                </p>
                            </div>

                            <?php if ((int) $request['is_paid'] === 1): ?>

                                <div class="p-4 rounded-xl bg-blue-50 border border-blue-100">
                                    <div class="flex items-start gap-3">
                                        <i data-lucide="info" class="w-5 h-5 text-blue-600 shrink-0 mt-0.5"></i>

                                        <p class="text-xs text-blue-800 leading-5">
                                            Approval will check the employee's available leave balance and deduct the approved working days.
                                        </p>
                                    </div>
                                </div>

                            <?php else: ?>

                                <div class="p-4 rounded-xl bg-amber-50 border border-amber-100">
                                    <p class="text-xs text-amber-800 leading-5">
                                        This is unpaid leave. Approval will not deduct days from a paid leave balance.
                                    </p>
                                </div>

                            <?php endif; ?>

                            <button
                                type="submit"
                                name="action"
                                value="approve"
                                class="w-full h-12 rounded-xl bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-700"
                                onclick="return confirm('Are you sure you want to approve this leave application?');"
                            >
                                Approve Application
                            </button>

                            <button
                                type="submit"
                                name="action"
                                value="reject"
                                class="w-full h-12 rounded-xl bg-white border border-red-200 text-red-600 text-sm font-semibold hover:bg-red-50"
                                onclick="return confirm('Are you sure you want to reject this leave application?');"
                            >
                                Reject Application
                            </button>

                        </form>

                    <?php else: ?>

                        <div class="mt-5 p-4 rounded-xl bg-gray-50">

                            <p class="text-sm font-medium text-payvora-navy">
                                This application has already been reviewed.
                            </p>

                            <p class="mt-2 text-xs text-payvora-muted leading-5">
                                Its current status is <?= e($request['status']) ?>.
                            </p>

                        </div>

                    <?php endif; ?>

                    <!-- Cancellation action -->
                    <?php if (in_array($request['status'], ['pending', 'approved'], true)): ?>

                        <div class="mt-6 pt-5 border-t border-gray-100">

                            <h3 class="text-sm font-semibold text-payvora-navy">
                                Cancel Application
                            </h3>

                            <p class="mt-2 text-xs text-payvora-muted leading-5">
                                Cancel this application if it should no longer proceed.
                                <?php if ($request['status'] === 'approved' && (int) $request['is_paid'] === 1): ?>
                                    The deducted leave days will be restored.
                                <?php endif; ?>
                            </p>

                            <a
                                href="<?= e(app_url('leave/cancel-request.php?id=' . $requestId)) ?>"
                                class="mt-4 w-full h-12 rounded-xl border border-red-200 text-red-600 text-sm font-semibold hover:bg-red-50 flex items-center justify-center gap-2"
                            >
                                <i data-lucide="ban" class="w-4 h-4"></i>
                                Cancel Leave Request
                            </a>

                        </div>

                    <?php endif; ?>

                </section>

                <a href="<?= app_url('leave/requests.php') ?>"
                   class="flex items-center justify-center gap-2 w-full h-12 rounded-xl border border-gray-200 bg-white text-sm font-medium text-payvora-navy hover:bg-gray-50">

                    <i data-lucide="list" class="w-4 h-4"></i>
                    All Leave Requests

                </a>

            </div>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
