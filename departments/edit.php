
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role(['company_admin', 'hr_manager']);

$user = current_user();
$companyId = (int) $user['company_id'];

$pageTitle = 'Edit Department';

$departmentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$departmentId || $departmentId < 1) {
    set_flash('error', 'Invalid department selected.');
    redirect(app_url('departments/index.php'));
}

// Get department belonging to this company.
$stmt = $pdo->prepare("
    SELECT id, name, description, status
    FROM departments
    WHERE id = ?
    AND company_id = ?
    LIMIT 1
");

$stmt->execute([$departmentId, $companyId]);
$department = $stmt->fetch();

if (!$department) {
    set_flash('error', 'Department not found.');
    redirect(app_url('departments/index.php'));
}

$name = $department['name'];
$description = $department['description'] ?? '';
$status = $department['status'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'active';

    if ($name === '') {
        $errors[] = 'Department name is required.';
    } elseif (mb_strlen($name) > 150) {
        $errors[] = 'Department name cannot exceed 150 characters.';
    }

    if (mb_strlen($description) > 5000) {
        $errors[] = 'Description is too long.';
    }

    if (!in_array($status, ['active', 'inactive'], true)) {
        $errors[] = 'Please select a valid department status.';
    }

    // Check for duplicate department names.
    if (empty($errors)) {

        $checkStmt = $pdo->prepare("
            SELECT id
            FROM departments
            WHERE company_id = ?
            AND name = ?
            AND id != ?
            LIMIT 1
        ");

        $checkStmt->execute([
            $companyId,
            $name,
            $departmentId
        ]);

        if ($checkStmt->fetch()) {
            $errors[] = 'Another department already uses this name.';
        }
    }

    if (empty($errors)) {

        try {

            $updateStmt = $pdo->prepare("
                UPDATE departments
                SET
                    name = ?,
                    description = ?,
                    status = ?
                WHERE id = ?
                AND company_id = ?
            ");

            $updateStmt->execute([
                $name,
                $description !== '' ? $description : null,
                $status,
                $departmentId,
                $companyId
            ]);

            set_flash('success', 'Department updated successfully.');

            redirect(app_url('departments/index.php'));

        } catch (PDOException $e) {

            error_log($e->getMessage());

            if ($e->getCode() === '23000') {
                $errors[] = 'Another department already uses this name.';
            } else {
                $errors[] = 'Unable to update department. Please try again.';
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="p-6 lg:p-8">

        <div class="mb-8">

            <a href="<?= app_url('departments/index.php') ?>"
               class="inline-flex items-center gap-2 text-sm text-gray-500 hover:text-indigo-600 mb-4">

                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                Back to Departments

            </a>

            <h1 class="text-2xl font-bold text-gray-900">
                Edit Department
            </h1>

            <p class="text-gray-500 mt-1">
                Update department information and status.
            </p>

        </div>

        <?php if (!empty($errors)): ?>

            <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">

                <div class="flex gap-3">

                    <i data-lucide="alert-circle" class="w-5 h-5 text-red-600 shrink-0"></i>

                    <div>

                        <p class="font-semibold text-red-800">
                            Please correct the following:
                        </p>

                        <ul class="list-disc pl-5 mt-2 text-sm text-red-700 space-y-1">

                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>

                        </ul>

                    </div>

                </div>

            </div>

        <?php endif; ?>

        <div class="bg-white border border-gray-100 rounded-2xl overflow-hidden max-w-3xl">

            <div class="p-6 border-b border-gray-100">

                <h2 class="text-lg font-bold text-gray-900">
                    Department Information
                </h2>

                <p class="text-sm text-gray-500 mt-1">
                    Editing: <?= e($department['name']) ?>
                </p>

            </div>

            <form method="POST" action="">

                <?= csrf_field() ?>

                <div class="p-6 space-y-6">

                    <div>

                        <label for="name" class="block text-sm font-semibold text-gray-700 mb-2">
                            Department Name <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="name"
                            name="name"
                            value="<?= e($name) ?>"
                            maxlength="150"
                            required
                            class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >

                    </div>

                    <div>

                        <label for="description" class="block text-sm font-semibold text-gray-700 mb-2">
                            Description
                        </label>

                        <textarea
                            id="description"
                            name="description"
                            rows="4"
                            placeholder="Describe the department's responsibilities..."
                            class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        ><?= e($description) ?></textarea>

                    </div>

                    <div>

                        <label for="status" class="block text-sm font-semibold text-gray-700 mb-2">
                            Department Status
                        </label>

                        <select
                            id="status"
                            name="status"
                            class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        >

                            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>
                                Active
                            </option>

                            <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>
                                Inactive
                            </option>

                        </select>

                    </div>

                </div>

                <div class="px-6 py-5 bg-gray-50 border-t border-gray-100 flex flex-col sm:flex-row justify-end gap-3">

                    <a href="<?= app_url('departments/index.php') ?>"
                       class="px-6 py-3 text-center border border-gray-200 bg-white text-gray-700 rounded-xl font-semibold hover:bg-gray-50">
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="px-6 py-3 bg-payvora-primary text-white rounded-xl font-semibold hover:bg-indigo-700"
                    >
                        Update Department
                    </button>

                </div>

            </form>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
