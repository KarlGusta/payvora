
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Edit Leave Type';

$errors = [];

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    set_flash('error', 'Invalid leave type selected.');
    redirect(app_url('leave/index.php'));
}

// Fetch leave type belonging to this company.
$stmt = $pdo->prepare("
    SELECT *
    FROM leave_types
    WHERE id = ?
      AND company_id = ?
    LIMIT 1
");

$stmt->execute([$id, $companyId]);
$leaveType = $stmt->fetch();

if (!$leaveType) {
    set_flash('error', 'Leave type not found.');
    redirect(app_url('leave/index.php'));
}

// Existing values.
$name = $leaveType['name'];
$code = $leaveType['code'];
$description = $leaveType['description'] ?? '';
$daysPerYear = $leaveType['days_per_year'];
$isPaid = (int) $leaveType['is_paid'];
$carryForwardAllowed = (int) $leaveType['carry_forward_allowed'];
$maxCarryForwardDays = $leaveType['max_carry_forward_days'];
$isActive = (int) $leaveType['is_active'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $code = strtoupper(trim($_POST['code'] ?? ''));
    $description = trim($_POST['description'] ?? '');
    $daysPerYear = trim($_POST['days_per_year'] ?? '0');

    $isPaid = isset($_POST['is_paid']) ? 1 : 0;
    $carryForwardAllowed = isset($_POST['carry_forward_allowed']) ? 1 : 0;
    $maxCarryForwardDays = trim($_POST['max_carry_forward_days'] ?? '0');
    $isActive = isset($_POST['is_active']) ? 1 : 0;

    // Validate name.
    if ($name === '') {
        $errors[] = 'Leave type name is required.';
    }

    // Validate code.
    if ($code === '') {
        $errors[] = 'Leave type code is required.';
    } elseif (!preg_match('/^[A-Z0-9_-]+$/', $code)) {
        $errors[] = 'Code can only contain letters, numbers, hyphens and underscores.';
    }

    // Validate annual entitlement.
    if (!is_numeric($daysPerYear) || (float) $daysPerYear < 0) {
        $errors[] = 'Annual entitlement must be a valid non-negative number.';
    }

    // Validate carry-forward days.
    if (!is_numeric($maxCarryForwardDays) || (float) $maxCarryForwardDays < 0) {
        $errors[] = 'Maximum carry-forward days must be a valid non-negative number.';
    }

    if (!$carryForwardAllowed) {
        $maxCarryForwardDays = '0';
    }

    // Check duplicate code.
    if (empty($errors)) {

        $checkStmt = $pdo->prepare("
            SELECT id
            FROM leave_types
            WHERE company_id = ?
              AND code = ?
              AND id != ?
            LIMIT 1
        ");

        $checkStmt->execute([$companyId, $code, $id]);

        if ($checkStmt->fetch()) {
            $errors[] = 'Another leave type already uses this code.';
        }
    }

    // Update leave type.
    if (empty($errors)) {

        try {

            $updateStmt = $pdo->prepare("
                UPDATE leave_types
                SET
                    name = ?,
                    code = ?,
                    description = ?,
                    days_per_year = ?,
                    is_paid = ?,
                    carry_forward_allowed = ?,
                    max_carry_forward_days = ?,
                    is_active = ?
                WHERE id = ?
                  AND company_id = ?
            ");

            $updateStmt->execute([
                $name,
                $code,
                $description !== '' ? $description : null,
                (float) $daysPerYear,
                $isPaid,
                $carryForwardAllowed,
                (float) $maxCarryForwardDays,
                $isActive,
                $id,
                $companyId
            ]);

            set_flash('success', 'Leave type updated successfully.');
            redirect(app_url('leave/index.php'));

        } catch (PDOException $e) {

            $errors[] = 'Unable to update leave type. Please try again.';

        }
    }
}

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-6 lg:p-8">

        <div class="max-w-4xl mx-auto">

            <!-- Heading -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">

                <div>
                    <h1 class="text-2xl font-bold text-gray-900">
                        Edit Leave Type
                    </h1>

                    <p class="text-sm text-gray-500 mt-1">
                        Update leave category details and entitlement settings.
                    </p>
                </div>

                <a
                    href="<?= e(app_url('leave/index.php')) ?>"
                    class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl border border-gray-200 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-50"
                >
                    Back to Leave Management
                </a>

            </div>

            <!-- Errors -->
            <?php if (!empty($errors)): ?>

                <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4">

                    <p class="font-semibold text-red-800 mb-2">
                        Please correct the following:
                    </p>

                    <ul class="list-disc pl-5 text-sm text-red-700 space-y-1">

                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>

            <form method="POST" class="bg-white border border-gray-100 rounded-2xl shadow-sm">

                <!-- Basic information -->
                <div class="p-6 border-b border-gray-100">

                    <h2 class="text-lg font-bold text-gray-900">
                        Basic Information
                    </h2>

                    <p class="text-sm text-gray-500 mt-1">
                        Update the name and identification code for this leave type.
                    </p>

                </div>

                <div class="p-6 space-y-6">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                        <div>

                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Leave Type Name *
                            </label>

                            <input
                                type="text"
                                name="name"
                                value="<?= e($name) ?>"
                                required
                                placeholder="e.g. Annual Leave"
                                class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >

                        </div>

                        <div>

                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Leave Code *
                            </label>

                            <input
                                type="text"
                                name="code"
                                value="<?= e($code) ?>"
                                required
                                placeholder="e.g. ANNUAL"
                                class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm uppercase focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >

                            <p class="text-xs text-gray-400 mt-2">
                                Each leave type must have a unique code.
                            </p>

                        </div>

                    </div>

                    <div>

                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            Description
                        </label>

                        <textarea
                            name="description"
                            rows="3"
                            placeholder="Describe when employees can use this leave."
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        ><?= e($description) ?></textarea>

                    </div>

                    <!-- Entitlement -->
                    <div class="border-t border-gray-100 pt-6">

                        <h2 class="text-lg font-bold text-gray-900">
                            Leave Entitlement
                        </h2>

                        <p class="text-sm text-gray-500 mt-1 mb-5">
                            Configure the number of days employees receive each year.
                        </p>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                            <div>

                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Days Per Year *
                                </label>

                                <input
                                    type="number"
                                    name="days_per_year"
                                    value="<?= e((string) $daysPerYear) ?>"
                                    min="0"
                                    step="0.5"
                                    required
                                    class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                >

                            </div>

                            <div>

                                <label class="block text-sm font-semibold text-gray-700 mb-2">
                                    Maximum Carry-Forward Days
                                </label>

                                <input
                                    type="number"
                                    name="max_carry_forward_days"
                                    value="<?= e((string) $maxCarryForwardDays) ?>"
                                    min="0"
                                    step="0.5"
                                    class="w-full rounded-xl border border-gray-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                >

                            </div>

                        </div>

                    </div>

                    <!-- Settings -->
                    <div class="border-t border-gray-100 pt-6">

                        <h2 class="text-lg font-bold text-gray-900 mb-5">
                            Leave Settings
                        </h2>

                        <div class="space-y-4">

                            <label class="flex items-start gap-3 cursor-pointer">

                                <input
                                    type="checkbox"
                                    name="is_paid"
                                    value="1"
                                    <?= $isPaid ? 'checked' : '' ?>
                                    class="mt-1 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                >

                                <span>
                                    <span class="block text-sm font-semibold text-gray-800">
                                        Paid Leave
                                    </span>

                                    <span class="block text-xs text-gray-500 mt-1">
                                        Employees receive their normal pay during this leave.
                                    </span>
                                </span>

                            </label>

                            <label class="flex items-start gap-3 cursor-pointer">

                                <input
                                    type="checkbox"
                                    name="carry_forward_allowed"
                                    value="1"
                                    <?= $carryForwardAllowed ? 'checked' : '' ?>
                                    class="mt-1 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                >

                                <span>
                                    <span class="block text-sm font-semibold text-gray-800">
                                        Allow Carry Forward
                                    </span>

                                    <span class="block text-xs text-gray-500 mt-1">
                                        Allow unused leave days to be carried into the next leave year.
                                    </span>
                                </span>

                            </label>

                            <label class="flex items-start gap-3 cursor-pointer">

                                <input
                                    type="checkbox"
                                    name="is_active"
                                    value="1"
                                    <?= $isActive ? 'checked' : '' ?>
                                    class="mt-1 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                >

                                <span>
                                    <span class="block text-sm font-semibold text-gray-800">
                                        Active
                                    </span>

                                    <span class="block text-xs text-gray-500 mt-1">
                                        Make this leave type available for use.
                                    </span>
                                </span>

                            </label>

                        </div>

                    </div>

                </div>

                <!-- Actions -->
                <div class="px-6 py-5 bg-gray-50 border-t border-gray-100 rounded-b-2xl flex flex-col sm:flex-row justify-end gap-3">

                    <a
                        href="<?= e(app_url('leave/index.php')) ?>"
                        class="px-5 py-3 rounded-xl border border-gray-200 bg-white text-sm font-semibold text-gray-700 text-center hover:bg-gray-50"
                    >
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="px-5 py-3 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
                    >
                        Save Changes
                    </button>

                </div>

            </form>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>
