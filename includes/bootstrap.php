<?php
/**
 * Include this FIRST on every page:  require_once __DIR__ . '/includes/bootstrap.php';
 * (from a subfolder: require_once __DIR__ . '/../includes/bootstrap.php';)
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.0.0');   // Iteration 10: features frozen; change only for bug fixes (1.0.1 ...)

$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Missing config/config.php. Copy config/config.sample.php to config/config.php and edit it.');
}
$GLOBALS['config'] = require $configFile;
// Test hook: the automated tests start PHP's built-in server and need the site at the web root even when config says '/scholarships'.
if (PHP_SAPI === 'cli-server' && getenv('PTS_TEST_BASE_URL') !== false) { $GLOBALS['config']['app']['base_url'] = rtrim((string)getenv('PTS_TEST_BASE_URL'), '/'); }   // '/' = web root (an empty value would not survive proc_open)

function config(string $path, $default = null)
{
    $v = $GLOBALS['config'];
    foreach (explode('.', $path) as $part) {
        if (!is_array($v) || !array_key_exists($part, $v)) {
            return $default;
        }
        $v = $v[$part];
    }
    return $v;
}

// Errors: show while developing, never in production (they can leak file paths, queries and passwords).
// One clock for PHP and MySQL (v1.0.1). Without this PHP can be on UTC while MySQL uses the server's local time, so "today"
// differs by a day for several hours each evening (deadline counts, "Mark verified today"). db() copies the same offset to MySQL.
$tz = (string)config('app.timezone', 'America/Chicago');
if (!@date_default_timezone_set($tz)) { date_default_timezone_set('America/Chicago'); }

$isDev = config('app.env') === 'development';
ini_set('display_errors', $isDev ? '1' : '0');
ini_set('display_startup_errors', $isDev ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
if (!$isDev && PHP_SAPI !== 'cli') {
    $logDir = APP_ROOT . '/storage/logs';
    if (!is_dir($logDir)) { @mkdir($logDir, 0750, true); }
    if (is_dir($logDir) && is_writable($logDir)) { ini_set('error_log', $logDir . '/php-error.log'); }
    // Anything uncaught: log the detail, show the visitor a plain page with no technical information (NFR-02).
    set_exception_handler(function (Throwable $e): void {
        error_log('Uncaught ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Something went wrong</title></head>'
           . '<body style="font-family:sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem"><h1>Something went wrong</h1>'
           . '<p>We could not finish that. Nothing was lost. Please go back and try again, or come back in a few minutes.</p>'
           . '<p><a href="' . htmlspecialchars((string)config('app.base_url', '') . '/index.php', ENT_QUOTES) . '">Back to the home page</a></p></body></html>';
    });
}

// Behind a hosting provider's proxy or load balancer the connection to PHP may be plain HTTP even though the visitor used HTTPS.
$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (!$isHttps && config('app.trust_proxy', false) && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') { $isHttps = true; }
if (config('app.https_only', false) && !$isHttps && PHP_SAPI !== 'cli') {
    $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
    header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

// Session cookie hardening (FR-AUTH-04 groundwork).
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');      // never accept a session id the server did not create
    ini_set('session.use_only_cookies', '1');
    session_cache_limiter('');                    // we send our own Cache-Control below (PHP's default would make every page uncacheable)
    session_name('PTS_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Per-request random value that lets our own inline scripts run while an injected script (XSS) cannot (NFR-02).
function csp_nonce(): string
{
    static $n = null;
    return $n ??= rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
}

// Security headers. CDN hosts are listed explicitly; add to this list if you add a library.
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()');
header('Cross-Origin-Opener-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; "
     . "script-src 'self' 'nonce-" . csp_nonce() . "' https://cdn.jsdelivr.net https://code.jquery.com https://cdn.datatables.net; "
     . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdn.datatables.net https://fonts.googleapis.com; "
     . "font-src 'self' https://fonts.gstatic.com https://cdn.jsdelivr.net; img-src 'self' data:; connect-src 'self'; "
     . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
if ($isHttps && config('app.https_only', false)) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/audit.php';

auth_boot();   // reads the session: signed-in user, inactivity timeout, forced password change (Iteration 7)

function headers_list_has(string $name): bool
{
    foreach (headers_list() as $h) { if (stripos($h, $name . ':') === 0) { return true; } }
    return false;
}

// A signed-in page must not be shown again from the browser's cache after sign-out (the Back button), and a sign-in form must not be stored.
if (PHP_SAPI !== 'cli' && (is_logged_in() || in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['login.php', 'register.php', 'change_password.php'], true))) {
    header('Cache-Control: no-store');
    header('Pragma: no-cache');
} elseif (PHP_SAPI !== 'cli' && !headers_list_has('Cache-Control')) {
    header('Cache-Control: private, no-cache');   // visitors see a different menu than signed-in people, so never a shared cache
}
