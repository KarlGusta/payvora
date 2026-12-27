
<?php

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/permissions.php';

require_login();
require_role('employee');

$user = current_user();
$userId = (int) $user['id'];
$companyId = (int) $user['company_id'];

$stmt = $pdo->prepare("
    SELECT id
    FROM employees
    WHERE user_id = ?
      AND company_id = ?
    LIMIT 1
");

$stmt->execute([$userId, $companyId]);
$employee = $stmt->fetch();

if (!$employee) {
    http_response_code(404);
    exit('Your employee record has not been linked to your account. Please contact your HR manager.');
}

redirect(app_url('employees/view.php?id=' . (int) $employee['id']));
