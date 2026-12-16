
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

$pageTitle = 'Edit Job Position';

$positionId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$positionId || $positionId < 1) {
    set_flash('error', 'Invalid position selected.');
    redirect(app_url('positions/index.php'));
}

// Get position belonging to this company.
$stmt = $pdo->prepare("
    SELECT id, title, description, status
    FROM positions
    WHERE id = ?
    AND company_id = ?
    LIMIT 1
");

$stmt->execute([$positionId, $companyId]);
$position = $stmt->fetch();

if (!$position) {
    set_flash('error', 'Job position not found.');
    redirect(app_url('positions/index.php'));
}

$title = $position['title'];
$description = $position['description'] ?? '';
$status = $position['status'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'active';

    if ($title === '') {
        $errors[] = 'Position title is required.';
    } elseif (mb_strlen($title) > 150) {
        $errors[] = 'Position title cannot exceed 150 characters.';
    }

    if (mb_strlen($description) > 5000) {
        $errors[] = 'Description is too long.';
    }

    if (!in_array($status, ['active', 'inactive'], true)) {
        $errors[] = 'Please select a valid position status.';
    }

    // Check for duplicate position titles.
    if (empty($errors)) {

        $checkStmt = $pdo->prepare("
            SELECT id
            FROM positions
            WHERE company_id = ?
            AND title = ?
            AND id != ?
            LIMIT 1
        ");

        $checkStmt->execute([
            $companyId,
            $title,
            $positionId
        ]);

        if ($checkStmt->fetch()) {
            $errors[] = 'Another position already uses this title.';
        }
    }

    if (empty($errors)) {

        try {

            $updateStmt = $pdo->prepare("
                UPDATE positions
                SET
                    title = ?,
                    description = ?,
                    status = ?
                WHERE id = ?
                AND company_id = ?
            ");

            $updateStmt->execute([
                $title,
                $description !== '' ? $description : null,
                $status,
                $positionId,
                $companyId
            ]);

            set_flash('success', 'Job position updated successfully.');

            redirect(app_url('positions/index.php'));

        } catch (PDOException $e) {

            error_log($e->getMessage());

            if ($e->getCode() === '23000') {
                $errors[] = 'Another position already uses this title.';
            } else {
                $errors[] = 'Unable to update position. Please try again.';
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

            <a href="<?= app_url('positions/index.php') ?>"
               class="inline-flex items-center gap-2 text-sm text-gray-500 hover:text-indigo-600 mb-4">

                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                Back to Job Positions

            </a>

            <h1 class="text-2xl font-bold text-gray-900">
                Edit Job Position
            </h1>

            <p class="text-gray-500 mt-1">
                Update job position information and status.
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
                    Position Information
                </h2>

                <p class="text-sm text-gray-500 mt-1">
                    Editing: <?= e($position['title']) ?>
                </p>

            </div>

            <form method="POST" action="">

                <?= csrf_field() ?>

                <div class="p-6 space-y-6">

                    <div>

                        <label for="title" class="block text-sm font-semibold text-gray-700 mb-2">
                            Position Title <span class="text-red-500">*</span>
                        </label>

                        <input
                            type="text"
                            id="title"
                            name="title"
                            value="<?= e($title) ?>"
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
                            placeholder="Describe the responsibilities of this position..."
                            class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        ><?= e($description) ?></textarea>

                    </div>

                    <div>

                        <label for="status" class="block text-sm font-semibold text-gray-700 mb-2">
                            Position Status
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

                    <a href="<?= app_url('positions/index.php') ?>"
                       class="px-6 py-3 text-center border border-gray-200 bg-white text-gray-700 rounded-xl font-semibold hover:bg-gray-50">
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="px-6 py-3 bg-payvora-primary text-white rounded-xl font-semibold hover:bg-indigo-700"
                    >
                        Update Position
                    </button>

                </div>

            </form>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
