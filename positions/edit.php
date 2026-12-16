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

// Shared field styling (Gmail / Google outlined fields).
$labelClass = 'block text-xs font-medium text-payvora-muted mb-1.5';
$inputClass = 'w-full px-4 py-2.5 text-sm text-payvora-navy bg-white border border-payvora-border rounded-lg placeholder:text-payvora-muted/70 hover:border-payvora-muted focus:outline-none focus:border-payvora-primary focus:ring-1 focus:ring-payvora-primary transition';

require_once __DIR__ . '/../includes/header.php';

?>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<div class="flex-1 min-w-0 min-h-screen bg-[#f6f7fb]">

    <?php require_once __DIR__ . '/../includes/topbar.php'; ?>

    <main class="px-3 pb-4 lg:pr-5">

        <div class="max-w-3xl">

            <!-- Heading -->
            <div class="flex items-center gap-3 mb-4 px-1">

                <a
                    href="<?= app_url('positions/index.php') ?>"
                    class="w-10 h-10 flex items-center justify-center rounded-full text-payvora-navy hover:bg-black/5 transition-colors"
                    aria-label="Back to job positions"
                >
                    <i data-lucide="arrow-left" class="w-5 h-5"></i>
                </a>

                <div>
                    <h1 class="text-[22px] text-payvora-navy">Edit job position</h1>
                    <p class="text-sm text-payvora-muted">Update job position information and status.</p>
                </div>

            </div>

            <!-- Validation errors -->
            <?php if (!empty($errors)): ?>

                <div class="mb-3 flex gap-3 p-4 rounded-2xl bg-red-50 text-payvora-danger">

                    <i data-lucide="alert-circle" class="w-5 h-5 shrink-0 mt-0.5"></i>

                    <div>
                        <p class="text-sm font-medium mb-1">Please correct the following:</p>

                        <ul class="list-disc list-inside text-sm space-y-0.5">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                </div>

            <?php endif; ?>

            <section class="bg-white rounded-2xl overflow-hidden">

                <div class="flex items-center gap-3 px-5 py-4 border-b border-black/5">
                    <span class="w-9 h-9 rounded-full bg-payvora-light text-payvora-primary flex items-center justify-center">
                        <i data-lucide="briefcase-business" class="w-4 h-4"></i>
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-sm font-medium text-payvora-navy">Position information</h2>
                        <p class="text-xs text-payvora-muted truncate">Editing: <?= e($position['title']) ?></p>
                    </div>
                </div>

                <form method="POST" action="">

                    <?= csrf_field() ?>

                    <div class="p-5 space-y-5">

                        <div>
                            <label for="title" class="<?= $labelClass ?>">
                                Position title <span class="text-payvora-danger">*</span>
                            </label>
                            <input
                                type="text"
                                id="title"
                                name="title"
                                value="<?= e($title) ?>"
                                maxlength="150"
                                required
                                class="<?= $inputClass ?>"
                            >
                        </div>

                        <div>
                            <label for="description" class="<?= $labelClass ?>">Description</label>
                            <textarea
                                id="description"
                                name="description"
                                rows="4"
                                placeholder="Describe the responsibilities of this position..."
                                class="<?= $inputClass ?>"
                            ><?= e($description) ?></textarea>
                        </div>

                        <div>
                            <label for="status" class="<?= $labelClass ?>">Position status</label>
                            <select id="status" name="status" class="<?= $inputClass ?>">
                                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>

                    </div>

                    <div class="px-5 py-4 border-t border-black/5 flex flex-col-reverse sm:flex-row justify-end items-center gap-2">

                        <a
                            href="<?= app_url('positions/index.php') ?>"
                            class="w-full sm:w-auto px-6 py-2.5 text-center rounded-full text-sm font-medium text-payvora-primary hover:bg-payvora-light transition-colors"
                        >
                            Cancel
                        </a>

                        <button
                            type="submit"
                            class="w-full sm:w-auto px-7 py-2.5 rounded-full bg-payvora-primary hover:bg-payvora-primaryHover text-white text-sm font-medium shadow-soft hover:shadow-elevated transition"
                        >
                            Update position
                        </button>

                    </div>

                </form>

            </section>

        </div>

    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</div>