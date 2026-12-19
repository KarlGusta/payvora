
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Leave Calendar';

$month = isset($_GET['month']) ? (int) $_GET['month'] : (int) date('n');
$year = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');

if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
    $month = (int) date('n');
    $year = (int) date('Y');
}

$firstDay = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
$daysInMonth = (int) $firstDay->format('t');
$startWeekday = (int) $firstDay->format('w');

$previousMonth = $firstDay->modify('-1 month');
$nextMonth = $firstDay->modify('+1 month');

$previousUrl = app_url('leave/calendar.php?month=' . $previousMonth->format('n') . '&year=' . $previousMonth->format('Y'));
$nextUrl = app_url('leave/calendar.php?month=' . $nextMonth->format('n') . '&year=' . $nextMonth->format('Y'));

$monthStart = $firstDay->format('Y-m-01');
$monthEnd = $firstDay->format('Y-m-t');

$stmt = $pdo->prepare("
    SELECT
        lr.id,
        lr.start_date,
        lr.end_date,
        lr.total_days,
        lr.status,
        e.first_name,
        e.last_name,
        e.employee_number,
        lt.name AS leave_type,
        lt.is_paid
    FROM leave_requests lr
    INNER JOIN employees e ON e.id = lr.employee_id
    INNER JOIN leave_types lt ON lt.id = lr.leave_type_id
    WHERE lr.company_id = ?
      AND lr.start_date <= ?
      AND lr.end_date >= ?
      AND e.archived_at IS NULL
    ORDER BY lr.start_date ASC, e.first_name ASC
");

$stmt->execute([$companyId, $monthEnd, $monthStart]);
$requests = $stmt->fetchAll();

$eventsByDay = [];

foreach ($requests as $request) {
    $start = new DateTimeImmutable($request['start_date']);
    $end = new DateTimeImmutable($request['end_date']);

    $rangeStart = $start < $firstDay ? $firstDay : $start;
    $lastDay = new DateTimeImmutable($monthEnd);
    $rangeEnd = $end > $lastDay ? $lastDay : $end;

    for ($date = $rangeStart; $date <= $rangeEnd; $date = $date->modify('+1 day')) {
        $day = (int) $date->format('j');
        $eventsByDay[$day][] = $request;
    }
}

$statusStyles = [
    'pending' => 'bg-amber-100 text-amber-800',
    'approved' => 'bg-emerald-100 text-emerald-800',
    'rejected' => 'bg-red-100 text-red-800',
    'cancelled' => 'bg-gray-100 text-gray-600',
];

$statusCounts = [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
    'cancelled' => 0,
];

foreach ($requests as $request) {
    if (isset($statusCounts[$request['status']])) {
        $statusCounts[$request['status']]++;
    }
}

$monthName = $firstDay->format('F Y');
$today = date('Y-m-d');

require_once __DIR__ . '/../includes/header.php';
?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-4 md:p-8 max-w-7xl mx-auto">

        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-8">

            <div>
                <h1 class="text-2xl font-semibold text-payvora-navy">Leave Calendar</h1>
                <p class="text-sm text-payvora-muted mt-1">
                    View employee leave schedules and application statuses.
                </p>
            </div>

            <div class="flex flex-wrap gap-2">

                <a href="<?= e(app_url('leave/requests.php')) ?>"
                   class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 rounded-xl text-sm font-medium text-payvora-navy hover:bg-gray-50">
                    <i data-lucide="clipboard-list" class="w-4 h-4"></i>
                    Leave Requests
                </a>

                <a href="<?= e(app_url('leave/apply.php')) ?>"
                   class="inline-flex items-center gap-2 px-4 py-2.5 bg-payvora-primary text-white rounded-xl text-sm font-medium hover:opacity-90">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    Apply for Leave
                </a>

            </div>

        </div>

        <!-- Summary -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">

            <?php foreach ([
                'pending' => ['Pending', 'text-amber-700', 'bg-amber-50'],
                'approved' => ['Approved', 'text-emerald-700', 'bg-emerald-50'],
                'rejected' => ['Rejected', 'text-red-700', 'bg-red-50'],
                'cancelled' => ['Cancelled', 'text-gray-700', 'bg-gray-100'],
            ] as $status => [$label, $color, $background]): ?>

                <div class="bg-white rounded-2xl border border-gray-100 p-5">
                    <p class="text-sm text-payvora-muted"><?= e($label) ?></p>
                    <p class="text-2xl font-semibold <?= e($color) ?> mt-2">
                        <?= number_format($statusCounts[$status]) ?>
                    </p>
                    <p class="text-xs text-payvora-muted mt-1">Applications this month</p>
                </div>

            <?php endforeach; ?>

        </div>

        <!-- Calendar -->
        <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden">

            <div class="p-5 md:p-6 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">

                <div>
                    <h2 class="text-lg font-semibold text-payvora-navy">
                        <?= e($monthName) ?>
                    </h2>
                    <p class="text-sm text-payvora-muted mt-1">
                        <?= count($requests) ?> leave application(s) overlapping this month
                    </p>
                </div>

                <div class="flex items-center gap-2">

                    <a href="<?= e($previousUrl) ?>"
                       aria-label="Previous month"
                       class="w-10 h-10 flex items-center justify-center rounded-xl border border-gray-200 hover:bg-gray-50">
                        <i data-lucide="chevron-left" class="w-5 h-5"></i>
                    </a>

                    <a href="<?= e(app_url('leave/calendar.php')) ?>"
                       class="px-4 h-10 flex items-center justify-center rounded-xl border border-gray-200 text-sm font-medium hover:bg-gray-50">
                        Today
                    </a>

                    <a href="<?= e($nextUrl) ?>"
                       aria-label="Next month"
                       class="w-10 h-10 flex items-center justify-center rounded-xl border border-gray-200 hover:bg-gray-50">
                        <i data-lucide="chevron-right" class="w-5 h-5"></i>
                    </a>

                </div>

            </div>

            <div class="overflow-x-auto">

                <div class="min-w-[700px]">

                    <div class="grid grid-cols-7 bg-gray-50 border-b border-gray-100">

                        <?php foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $weekday): ?>

                            <div class="py-3 text-center text-xs font-semibold text-payvora-muted uppercase">
                                <?= e($weekday) ?>
                            </div>

                        <?php endforeach; ?>

                    </div>

                    <div class="grid grid-cols-7">

                        <?php for ($blank = 0; $blank < $startWeekday; $blank++): ?>

                            <div class="min-h-[125px] bg-gray-50/60 border-r border-b border-gray-100"></div>

                        <?php endfor; ?>

                        <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>

                            <?php
                            $dateValue = sprintf('%04d-%02d-%02d', $year, $month, $day);
                            $isToday = $dateValue === $today;
                            $dayEvents = $eventsByDay[$day] ?? [];
                            ?>

                            <div class="min-h-[125px] p-2 border-r border-b border-gray-100">

                                <div class="flex justify-between items-center mb-2">

                                    <span class="w-7 h-7 flex items-center justify-center rounded-full text-sm font-medium <?= $isToday ? 'bg-payvora-primary text-white' : 'text-payvora-navy' ?>">
                                        <?= $day ?>
                                    </span>

                                    <?php if (count($dayEvents) > 0): ?>
                                        <span class="text-[10px] text-payvora-muted">
                                            <?= count($dayEvents) ?> leave(s)
                                        </span>
                                    <?php endif; ?>

                                </div>

                                <div class="space-y-1">

                                    <?php foreach (array_slice($dayEvents, 0, 3) as $event): ?>

                                        <?php
                                        $eventStatus = $event['status'];
                                        $style = $statusStyles[$eventStatus] ?? 'bg-gray-100 text-gray-700';
                                        ?>

                                        <a href="<?= e(app_url('leave/view-request.php?id=' . (int) $event['id'])) ?>"
                                           title="<?= e($event['first_name'] . ' ' . $event['last_name'] . ' - ' . $event['leave_type'] . ' (' . ucfirst($eventStatus) . ')') ?>"
                                           class="block rounded-md px-2 py-1 text-[10px] leading-tight truncate <?= e($style) ?> hover:opacity-80">

                                            <span class="font-semibold">
                                                <?= e($event['first_name']) ?>
                                            </span>

                                            <?= e($event['leave_type']) ?>

                                        </a>

                                    <?php endforeach; ?>

                                    <?php if (count($dayEvents) > 3): ?>

                                        <p class="text-[10px] text-payvora-muted px-1">
                                            +<?= count($dayEvents) - 3 ?> more
                                        </p>

                                    <?php endif; ?>

                                </div>

                            </div>

                        <?php endfor; ?>

                        <?php
                        $totalCells = $startWeekday + $daysInMonth;
                        $remainingCells = (7 - ($totalCells % 7)) % 7;
                        ?>

                        <?php for ($blank = 0; $blank < $remainingCells; $blank++): ?>

                            <div class="min-h-[125px] bg-gray-50/60 border-r border-b border-gray-100"></div>

                        <?php endfor; ?>

                    </div>

                </div>

            </div>

            <!-- Legend -->
            <div class="p-5 border-t border-gray-100 flex flex-wrap gap-5">

                <?php foreach ($statusStyles as $status => $style): ?>

                    <div class="flex items-center gap-2 text-xs text-payvora-muted">

                        <span class="w-3 h-3 rounded-sm <?= e($style) ?>"></span>
                        <?= e(ucfirst($status)) ?>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

        <div class="mt-4 text-xs text-payvora-muted">
            Calendar entries show the full date range of each application. Click an entry to view its details.
        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
