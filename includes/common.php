<?php
declare(strict_types=1);

const SESSION_IDLE_TIMEOUT = 1800;
const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_SECONDS = 300;

function isHttpsRequest(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function currentUserAgent(): string
{
    return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512);
}

function sendNoCacheHeaders(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

function destroyCurrentSession(): void
{
    $_SESSION = [];

    if (session_status() === PHP_SESSION_ACTIVE && ini_get('session.use_cookies')) {
        $parameters = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $parameters['path'] ?? '/',
            'domain' => $parameters['domain'] ?? '',
            'secure' => (bool) ($parameters['secure'] ?? false),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function redirectToLogin(?string $reason = null): void
{
    sendNoCacheHeaders();
    $location = 'index.php';
    if ($reason !== null) {
        $location .= '?' . http_build_query([$reason => '1']);
    }
    header('Location: ' . $location, true, 302);
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => isHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

if (isset($_SESSION['role'])) {
    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
    $storedUserAgent = (string) ($_SESSION['user_agent'] ?? '');
    $currentAgent = currentUserAgent();

    if ($lastActivity === 0 || time() - $lastActivity > SESSION_IDLE_TIMEOUT) {
        destroyCurrentSession();
        redirectToLogin('timeout');
    }

    if ($storedUserAgent === '' || !hash_equals($storedUserAgent, $currentAgent)) {
        destroyCurrentSession();
        redirectToLogin('session_invalid');
    }

    $_SESSION['last_activity'] = time();
}

function escapeHtml(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function hasValidCsrfToken(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function establishAuthenticatedSession(string $role, ?string $username = null): void
{
    session_regenerate_id(true);
    $_SESSION = [
        'role' => $role,
        'last_activity' => time(),
        'user_agent' => currentUserAgent(),
        'csrf_token' => bin2hex(random_bytes(32)),
    ];

    if ($role === 'student' && $username !== null) {
        $_SESSION['student_username'] = $username;
    }
}

function loginLockSecondsRemaining(): int
{
    $lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);
    $secondsRemaining = $lockedUntil - time();

    if ($secondsRemaining > 0) {
        return $secondsRemaining;
    }

    unset($_SESSION['login_locked_until'], $_SESSION['login_attempts']);

    return 0;
}

function recordFailedLogin(): int
{
    $attempts = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
    $_SESSION['login_attempts'] = $attempts;

    if ($attempts >= LOGIN_MAX_ATTEMPTS) {
        $_SESSION['login_locked_until'] = time() + LOGIN_LOCK_SECONDS;
        $_SESSION['login_attempts'] = 0;

        return LOGIN_LOCK_SECONDS;
    }

    return 0;
}

function clearLoginRateLimit(): void
{
    unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
}

function positiveInteger(mixed $value): ?int
{
    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    return $number === false ? null : (int) $number;
}

function validateStudentUsername(string $username): array
{
    $reservedUsernames = [
        'admin', 'administrator', 'root', 'system', 'student', 'students',
        'moderator', 'support', 'null', 'undefined',
    ];

    if (preg_match('/[A-Z]/', $username) === 1) {
        return ['valid' => false, 'message' => 'Username must use lowercase English letters only.'];
    }

    if (preg_match('/\s/', $username) === 1) {
        return ['valid' => false, 'message' => 'Username cannot contain spaces.'];
    }

    if (preg_match('/[^a-z0-9._]/', $username) === 1) {
        return ['valid' => false, 'message' => 'Username may use only lowercase letters, numbers, periods, and underscores.'];
    }

    if (strlen($username) < 3 || strlen($username) > 30) {
        return ['valid' => false, 'message' => 'Username must be between 3 and 30 characters long.'];
    }

    if (in_array($username, $reservedUsernames, true)) {
        return ['valid' => false, 'message' => 'This username is reserved and cannot be used.'];
    }

    if (preg_match('/^(?![_.])(?!.*[_.]{2})[a-z][a-z0-9._]{2,29}(?<![_.])$/', $username) !== 1) {
        return ['valid' => false, 'message' => 'Username must start with a lowercase letter and cannot end with or repeat periods or underscores.'];
    }

    return ['valid' => true, 'message' => ''];
}

function hasAdminRole(): bool
{
    return ($_SESSION['role'] ?? null) === 'admin';
}

function hasStudentRole(): bool
{
    return ($_SESSION['role'] ?? null) === 'student'
        && !empty($_SESSION['student_username']);
}

function requireAdminRole(): void
{
    sendNoCacheHeaders();
    if (!hasAdminRole()) {
        redirectToLogin();
    }
}

function requireStudentAreaAccess(PDO $pdo): void
{
    sendNoCacheHeaders();

    if (hasAdminRole()) {
        return;
    }

    if (!hasStudentRole()) {
        redirectToLogin();
    }

    try {
        $studentStatement = $pdo->prepare(
            'SELECT id FROM students WHERE BINARY username = :username LIMIT 1'
        );
        $studentStatement->execute(['username' => $_SESSION['student_username']]);

        if ($studentStatement->fetch() !== false) {
            return;
        }
    } catch (Throwable) {
    }

    destroyCurrentSession();
    redirectToLogin('access_revoked');
}

function sessionStudentName(): string
{
    return hasStudentRole() ? (string) $_SESSION['student_username'] : 'Admin Preview';
}

function formatDateTime(string $value): string
{
    $date = new DateTime($value);

    return $date->format('M j, Y, g:i A');
}
