
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';

require_login();

$user = current_user();

$companyId = (int) ($user['company_id'] ?? 0);

if ($companyId <= 0) {
    http_response_code(403);
    exit('You do not have access to this receipt.');
}

// Only authorised company roles can view payment receipts.
if (!has_role([
    'company_admin',
    'hr_manager',
    'payroll_manager'
])) {
    http_response_code(403);
    exit('You do not have permission to view payment receipts.');
}

// Check granular payroll viewing permission.
require_permission('payroll.view');

$paymentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$paymentId || $paymentId < 1) {
    http_response_code(400);
    exit('Invalid payment receipt.');
}

// Retrieve payment and verify company ownership.
$stmt = $pdo->prepare("
    SELECT
        p.id AS payment_id,
        p.amount,
        p.currency_code,
        p.payment_method,
        p.payment_reference,
        p.payment_date,
        p.notes,
        p.created_at,

        u.name AS recorded_by_name,

        pi.id AS payroll_item_id,
        pi.net_pay,

        e.employee_number,
        e.first_name,
        e.middle_name,
        e.last_name,

        pr.id AS payroll_run_id,
        pr.run_number,
        pr.status AS payroll_status,

        pp.period_name,

        co.company_name

    FROM payroll_item_payments p

    INNER JOIN payroll_items pi
        ON pi.id = p.payroll_item_id
       AND pi.company_id = p.company_id

    INNER JOIN employees e
        ON e.id = pi.employee_id
       AND e.company_id = pi.company_id

    INNER JOIN payroll_runs pr
        ON pr.id = pi.payroll_run_id
       AND pr.company_id = pi.company_id

    INNER JOIN payroll_periods pp
        ON pp.id = pr.payroll_period_id
       AND pp.company_id = pr.company_id

    INNER JOIN companies co
        ON co.id = p.company_id

    LEFT JOIN users u
        ON u.id = p.recorded_by

    WHERE p.id = ?
      AND p.company_id = ?

    LIMIT 1
");

$stmt->execute([
    $paymentId,
    $companyId
]);

$payment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$payment) {
    http_response_code(404);
    exit('Payment receipt not found.');
}

// Calculate total paid up to and including this transaction.
// Payment date is the primary ordering field.
// Transaction ID resolves payments made on the same date.
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(amount), 0)
    FROM payroll_item_payments
    WHERE payroll_item_id = ?
      AND company_id = ?
      AND (
            payment_date < ?
            OR (
                payment_date = ?
                AND id <= ?
            )
      )
");

$stmt->execute([
    $payment['payroll_item_id'],
    $companyId,
    $payment['payment_date'],
    $payment['payment_date'],
    $paymentId
]);

$totalPaidAtReceipt = round(
    (float) $stmt->fetchColumn(),
    2
);

$netPay = round(
    (float) $payment['net_pay'],
    2
);

$outstandingAtReceipt = max(
    0,
    round($netPay - $totalPaidAtReceipt, 2)
);

$employeeName = trim(
    $payment['first_name'] . ' ' .
    ($payment['middle_name'] ?? '') . ' ' .
    $payment['last_name']
);

$paymentMethods = [
    'bank_transfer' => 'Bank Transfer',
    'mpesa' => 'M-Pesa',
    'cash' => 'Cash',
    'cheque' => 'Cheque',
    'other' => 'Other',
];

$paymentMethod = $paymentMethods[$payment['payment_method']]
    ?? ucwords(str_replace(
        '_',
        ' ',
        $payment['payment_method']
    ));

$receiptNumber = 'PAY-' . str_pad(
    (string) $payment['payment_id'],
    6,
    '0',
    STR_PAD_LEFT
);

$currency = $payment['currency_code'];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Payment Receipt <?= e($receiptNumber) ?> | Payvora
    </title>

    <script src="https://cdn.tailwindcss.com"></script>

    <style>

        @media print {

            body {
                background: white !important;
                padding: 0 !important;
            }

            .no-print {
                display: none !important;
            }

            .receipt {
                box-shadow: none !important;
                border: none !important;
                border-radius: 0 !important;
                padding: 0 !important;
            }

            @page {
                size: A4;
                margin: 15mm;
            }

        }

    </style>

</head>

<body class="bg-gray-100 min-h-screen p-4 sm:p-8">

    <div class="max-w-3xl mx-auto">

        <!-- Receipt Actions -->

        <div class="flex justify-between items-center mb-6 no-print">

            <a href="<?= e(app_url(
                'payroll/run.php?id=' .
                (int) $payment['payroll_run_id']
            )) ?>"
               class="text-sm text-gray-600 hover:text-indigo-600">

                Back to Payroll Run

            </a>

            <button type="button"
                    onclick="window.print()"
                    class="px-5 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700">

                Print Receipt

            </button>

        </div>

        <!-- Receipt -->

        <div class="receipt bg-white rounded-xl shadow-sm border border-gray-200 p-6 sm:p-10">

            <!-- Header -->

            <div class="flex flex-col sm:flex-row sm:justify-between sm:items-start gap-6 pb-8 border-b border-gray-200">

                <div>

                    <h1 class="text-3xl font-bold text-indigo-700">
                        Payvora
                    </h1>

                    <p class="text-sm text-gray-500 mt-2">
                        Payroll Payment Receipt
                    </p>

                </div>

                <div class="sm:text-right">

                    <p class="text-xs text-gray-500 uppercase font-semibold">
                        Receipt Number
                    </p>

                    <p class="text-lg font-bold text-gray-900 mt-1">
                        <?= e($receiptNumber) ?>
                    </p>

                    <p class="text-sm text-gray-500 mt-2">
                        <?= e(date(
                            'd M Y',
                            strtotime($payment['payment_date'])
                        )) ?>
                    </p>

                </div>

            </div>

            <!-- Company and Employee -->

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-8 py-8 border-b border-gray-200">

                <div>

                    <h2 class="text-xs font-semibold text-gray-500 uppercase mb-3">
                        Paid By
                    </h2>

                    <p class="text-base font-semibold text-gray-900">
                        <?= e($payment['company_name']) ?>
                    </p>

                </div>

                <div>

                    <h2 class="text-xs font-semibold text-gray-500 uppercase mb-3">
                        Paid To
                    </h2>

                    <p class="text-base font-semibold text-gray-900">
                        <?= e($employeeName) ?>
                    </p>

                    <p class="text-sm text-gray-500 mt-1">
                        Employee No:
                        <?= e($payment['employee_number']) ?>
                    </p>

                </div>

            </div>

            <!-- Payment Details -->

            <div class="py-8 border-b border-gray-200">

                <h2 class="text-sm font-semibold text-gray-900 mb-5">
                    Payment Details
                </h2>

                <div class="space-y-4">

                    <div class="flex justify-between gap-4">

                        <span class="text-sm text-gray-500">
                            Payroll Run
                        </span>

                        <span class="text-sm font-medium text-gray-900">
                            <?= e($payment['run_number']) ?>
                        </span>

                    </div>

                    <div class="flex justify-between gap-4">

                        <span class="text-sm text-gray-500">
                            Pay Period
                        </span>

                        <span class="text-sm font-medium text-gray-900">
                            <?= e($payment['period_name']) ?>
                        </span>

                    </div>

                    <div class="flex justify-between gap-4">

                        <span class="text-sm text-gray-500">
                            Payment Method
                        </span>

                        <span class="text-sm font-medium text-gray-900">
                            <?= e($paymentMethod) ?>
                        </span>

                    </div>

                    <div class="flex justify-between gap-4">

                        <span class="text-sm text-gray-500">
                            Transaction Reference
                        </span>

                        <span class="text-sm font-medium text-gray-900 text-right break-all">
                            <?= e($payment['payment_reference'] ?: 'Not provided') ?>
                        </span>

                    </div>

                    <div class="flex justify-between gap-4">

                        <span class="text-sm text-gray-500">
                            Payment Date
                        </span>

                        <span class="text-sm font-medium text-gray-900">
                            <?= e(date(
                                'd M Y',
                                strtotime($payment['payment_date'])
                            )) ?>
                        </span>

                    </div>

                </div>

            </div>

            <!-- Amount -->

            <div class="py-8 border-b border-gray-200">

                <div class="bg-indigo-50 rounded-xl p-6">

                    <p class="text-sm text-indigo-700 font-medium">
                        Amount Paid
                    </p>

                    <p class="text-3xl font-bold text-indigo-900 mt-2">
                        <?= e($currency) ?>
                        <?= number_format(
                            (float) $payment['amount'],
                            2
                        ) ?>
                    </p>

                </div>

                <div class="space-y-4 mt-6">

                    <div class="flex justify-between gap-4">

                        <span class="text-sm text-gray-500">
                            Total Net Pay
                        </span>

                        <span class="text-sm font-medium text-gray-900">
                            <?= e($currency) ?>
                            <?= number_format($netPay, 2) ?>
                        </span>

                    </div>

                    <div class="flex justify-between gap-4">

                        <span class="text-sm text-gray-500">
                            Total Paid to Date
                        </span>

                        <span class="text-sm font-medium text-green-700">
                            <?= e($currency) ?>
                            <?= number_format(
                                $totalPaidAtReceipt,
                                2
                            ) ?>
                        </span>

                    </div>

                    <div class="flex justify-between gap-4 pt-4 border-t border-gray-200">

                        <span class="text-sm font-semibold text-gray-900">
                            Outstanding Balance
                        </span>

                        <span class="text-sm font-bold <?= $outstandingAtReceipt > 0.001
                            ? 'text-orange-700'
                            : 'text-green-700' ?>">

                            <?= e($currency) ?>
                            <?= number_format(
                                $outstandingAtReceipt,
                                2
                            ) ?>

                        </span>

                    </div>

                </div>

            </div>

            <!-- Notes -->

            <?php if (!empty($payment['notes'])): ?>

                <div class="py-6 border-b border-gray-200">

                    <h2 class="text-xs font-semibold text-gray-500 uppercase mb-2">
                        Payment Notes
                    </h2>

                    <p class="text-sm text-gray-700 whitespace-pre-line">
                        <?= e($payment['notes']) ?>
                    </p>

                </div>

            <?php endif; ?>

            <!-- Recorded By -->

            <div class="py-6">

                <p class="text-xs text-gray-500">
                    Recorded By
                </p>

                <p class="text-sm font-semibold text-gray-900 mt-1">
                    <?= e($payment['recorded_by_name'] ?? 'Unknown') ?>
                </p>

                <p class="text-xs text-gray-400 mt-1">
                    Receipt generated:
                    <?= e(date(
                        'd M Y H:i',
                        strtotime($payment['created_at'])
                    )) ?>
                </p>

            </div>

            <!-- Footer -->

            <div class="border-t border-gray-200 pt-6 text-center">

                <p class="text-sm font-medium text-gray-700">
                    Thank you.
                </p>

                <p class="text-xs text-gray-400 mt-2">
                    This receipt was generated electronically by Payvora.
                </p>

            </div>

        </div>

        <!-- Print Button -->

        <div class="text-center mt-6 no-print">

            <button type="button"
                    onclick="window.print()"
                    class="px-6 py-3 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700">

                Print Payment Receipt

            </button>

        </div>

    </div>

</body>
</html>
