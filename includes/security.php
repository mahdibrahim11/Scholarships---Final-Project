<?php
/** Output escaping, CSRF, flash messages, redirects. Used from the first page on (NFR-02). */

/** Escape for HTML output. Use on EVERYTHING that came from a user or the database. */
function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim((string)config('app.base_url', ''), '/') . '/' . ltrim($path, '/');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Put inside every <form method="post">. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(?string $token = null): bool
{
    $token ??= $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

/** Call at the top of every handler that changes data. Dies with 403 on a bad/missing token. */
function require_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check()) {
        http_response_code(403);
        exit('Your session expired or the request was not valid. Go back, reload the page, and try again.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_render(): string
{
    $html = '';
    foreach ($_SESSION['flash'] ?? [] as $f) {
        $type = in_array($f['type'], ['success', 'danger', 'warning', 'info'], true) ? $f['type'] : 'info';
        $html .= '<div class="alert alert-' . $type . '" role="alert">' . e($f['message']) . '</div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/** Send a JSON response (for AJAX endpoints). */
function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}


/**
 * Simple per-visitor limit for forms that anyone can submit (contact, registration). Uses the login_attempts table with a
 * bucket name that starts with "rl:" so it never affects sign-in lockouts. Returns true when the limit is already reached.
 */
function rate_limited(PDO $pdo, string $bucket, int $max, int $minutes): bool
{
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
    $st = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email_key = ? AND ip = ? AND attempted_at > (NOW() - INTERVAL ' . (int)$minutes . ' MINUTE)');
    $st->execute(['rl:' . $bucket, $ip]);
    return (int)$st->fetchColumn() >= $max;
}

function rate_record(PDO $pdo, string $bucket): void
{
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
    $pdo->prepare('INSERT INTO login_attempts (email_key, ip, succeeded) VALUES (?, ?, 0)')->execute(['rl:' . $bucket, $ip]);
}
