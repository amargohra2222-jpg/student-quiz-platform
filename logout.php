<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
sendNoCacheHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hasValidCsrfToken($_POST['csrf_token'] ?? null)) {
    redirectToLogin();
}

destroyCurrentSession();

header('Location: index.php', true, 302);
exit;
