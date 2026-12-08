<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/common.php';
sendNoCacheHeaders();
$pdo = require __DIR__ . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (hasAdminRole()) {
        header('Location: admin.php');
        exit;
    }
    if (hasStudentRole()) {
        header('Location: exams.php');
        exit;
    }
}

$alert = null;
$selectedRole = 'student';
$enteredUsername = '';
$lockSeconds = loginLockSecondsRemaining();

if (isset($_GET['timeout'])) {
    $alert = ['type' => 'error', 'message' => 'Your session expired after 30 minutes of inactivity. Please sign in again.'];
} elseif (isset($_GET['session_invalid'])) {
    $alert = ['type' => 'error', 'message' => 'Your session was invalidated for security. Please sign in again.'];
} elseif (isset($_GET['access_revoked'])) {
    $alert = ['type' => 'error', 'message' => 'Your student access is no longer available. Please contact the administrator.'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedRole = ($_POST['login_role'] ?? '') === 'admin' ? 'admin' : 'student';
    $enteredUsername = (string) ($_POST['username'] ?? '');

    if (!hasValidCsrfToken($_POST['csrf_token'] ?? null)) {
        $alert = ['type' => 'error', 'message' => 'Your session token was not valid. Please refresh and try again.'];
    } elseif ($lockSeconds > 0) {
        $alert = ['type' => 'error', 'message' => 'Too many failed sign-in attempts. Please wait ' . ceil($lockSeconds / 60) . ' minute(s) before trying again.'];
    } elseif ($selectedRole === 'admin') {
        $password = (string) ($_POST['admin_password'] ?? '');
        if (password_verify($password, ADMIN_PASSWORD_HASH)) {
            clearLoginRateLimit();
            establishAuthenticatedSession('admin');
            header('Location: admin.php');
            exit;
        }

        $lockSeconds = recordFailedLogin();
        $alert = $lockSeconds > 0
            ? ['type' => 'error', 'message' => 'Too many failed sign-in attempts. Please wait 5 minutes before trying again.']
            : ['type' => 'error', 'message' => 'The admin password is not correct.'];
    } else {
        $usernameCheck = validateStudentUsername($enteredUsername);
        if (!$usernameCheck['valid']) {
            $lockSeconds = recordFailedLogin();
            $alert = $lockSeconds > 0
                ? ['type' => 'error', 'message' => 'Too many failed sign-in attempts. Please wait 5 minutes before trying again.']
                : ['type' => 'error', 'message' => $usernameCheck['message']];
        } else {
            try {
                $studentStatement = $pdo->prepare(
                    'SELECT id, username FROM students WHERE BINARY username = :username LIMIT 1'
                );
                $studentStatement->execute(['username' => $enteredUsername]);
                $student = $studentStatement->fetch();

                if ($student === false) {
                    $lockSeconds = recordFailedLogin();
                    $alert = $lockSeconds > 0
                        ? ['type' => 'error', 'message' => 'Too many failed sign-in attempts. Please wait 5 minutes before trying again.']
                        : ['type' => 'error', 'message' => 'This username is not registered by the admin.'];
                } else {
                    clearLoginRateLimit();
                    establishAuthenticatedSession('student', $student['username']);
                    header('Location: exams.php');
                    exit;
                }
            } catch (Throwable) {
                $alert = ['type' => 'error', 'message' => 'Student sign-in is unavailable. Please check the database setup.'];
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quiz Platform | Login</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-page">
    <main class="login-shell">
        <section class="login-intro">
            <a class="brand" href="index.php">Quiz Platform</a>
            <p class="eyebrow">Welcome</p>
            <h1>Sign in to continue</h1>
            <p>Choose your role to create exams or take an assigned quiz.</p>
        </section>

        <section class="login-card" aria-label="Login options">
            <div class="role-tabs" role="tablist" aria-label="Choose your role">
                <button class="role-tab <?= $selectedRole === 'admin' ? 'active' : '' ?>" type="button" role="tab" aria-selected="<?= $selectedRole === 'admin' ? 'true' : 'false' ?>" aria-controls="admin-login" data-role-tab="admin">Admin</button>
                <button class="role-tab <?= $selectedRole === 'student' ? 'active' : '' ?>" type="button" role="tab" aria-selected="<?= $selectedRole === 'student' ? 'true' : 'false' ?>" aria-controls="student-login" data-role-tab="student">Student</button>
            </div>

            <?php if ($alert !== null): ?>
                <div class="alert <?= escapeHtml($alert['type']) ?>" role="alert"><?= escapeHtml($alert['message']) ?></div>
            <?php endif; ?>

            <form id="admin-login" method="post" class="login-form" data-role-panel="admin" <?= $selectedRole === 'admin' ? '' : 'hidden' ?>>
                <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
                <input type="hidden" name="login_role" value="admin">
                <h2>Administrator Sign In</h2>
                <p>Use the administrator password to manage exams and student accounts.</p>
                <label for="admin-password">
                    Password
                    <input id="admin-password" name="admin_password" type="password" required autocomplete="current-password" <?= $selectedRole === 'admin' ? 'autofocus' : '' ?>>
                </label>
                <button class="button wide-button" type="submit" <?= $lockSeconds > 0 ? 'disabled' : '' ?>>Sign In as Admin</button>
            </form>

            <form id="student-login" method="post" class="login-form" data-role-panel="student" <?= $selectedRole === 'student' ? '' : 'hidden' ?>>
                <input type="hidden" name="csrf_token" value="<?= escapeHtml(csrfToken()) ?>">
                <input type="hidden" name="login_role" value="student">
                <h2>Student Sign In</h2>
                <p>Enter the username registered for you by the administrator.</p>
                <label for="username">
                    Username
                    <input id="username" name="username" type="text" value="<?= escapeHtml($enteredUsername) ?>" pattern="[a-z][a-z0-9._]{2,29}" minlength="3" maxlength="30" autocapitalize="none" spellcheck="false" title="3 to 30 lowercase characters, starting with a letter" required autocomplete="username" <?= $selectedRole === 'student' ? 'autofocus' : '' ?>>
                </label>
                <p class="username-hint">3–30 lowercase characters. Start with a letter; use letters, numbers, periods, or underscores only.</p>
                <button class="button wide-button" type="submit" <?= $lockSeconds > 0 ? 'disabled' : '' ?>>Continue as Student</button>
            </form>
        </section>
    </main>
    <script src="assets/script.js"></script>
</body>
</html>
