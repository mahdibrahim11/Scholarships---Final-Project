<?php
/**
 * Staging / production check. Run it on the server (or anywhere) after uploading:
 *
 *   php tools/preflight.php                              # checks config + database from the server's own files
 *   php tools/preflight.php --url=https://staging.example.org/scholarships   # also probes the live site over HTTP
 *
 * It only reads. Exit code 0 = every check passed, 1 = something failed.
 * On the live server, delete the tools/ folder after the first successful run (tools/.htaccess also blocks the web).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$url = null; foreach (array_slice($argv, 1) as $a) { if (strpos($a, '--url=') === 0) { $url = rtrim(substr($a, 6), '/'); } }
$fail = 0; $warn = 0;
if (is_file(__DIR__ . '/../config/config.php')) { ob_start(); try { require_once __DIR__ . '/../includes/bootstrap.php'; } catch (Throwable $e) { } ob_end_clean(); }
function ok(string $m): void { echo "  PASS  $m\n"; }
function bad(string $m): void { global $fail; $fail++; echo "  FAIL  $m\n"; }
function note(string $m): void { global $warn; $warn++; echo "  WARN  $m\n"; }

echo "Server\n";
version_compare(PHP_VERSION, '8.1', '>=') ? ok('PHP ' . PHP_VERSION) : bad('PHP 8.1 or newer is needed, found ' . PHP_VERSION);
foreach (['pdo_mysql', 'mbstring', 'json', 'ctype', 'fileinfo'] as $ext) { extension_loaded($ext) ? ok("extension $ext") : bad("extension $ext is missing"); }
extension_loaded('zip') ? ok('extension zip (needed for .xlsx upload and the combined-files download)') : note('extension zip is off: .xlsx upload and combined download will not work; CSV still does');

echo "Config\n";
$cfgFile = __DIR__ . '/../config/config.php';
if (!is_file($cfgFile)) { bad('config/config.php is missing (copy config.sample.php and edit it)'); }
else {
    $cfg = require $cfgFile; $app = $cfg['app'] ?? [];
    ($app['env'] ?? '') === 'production' ? ok("app.env = production") : bad("app.env is '" . ($app['env'] ?? '') . "'; set it to 'production' so errors are not shown to visitors");
    !empty($app['https_only']) ? ok('app.https_only = true') : bad('app.https_only is not true (needed for HSTS, secure cookies and the http->https redirect)');
    $bu = (string)($app['base_url'] ?? ''); ($bu === '' || ($bu[0] === '/' && substr($bu, -1) !== '/')) ? ok("base_url '$bu' (the folder the site lives in, no trailing slash)") : bad("base_url should be '' or a path like '/scholarships' with no trailing slash (is '$bu')");
    $pw = (string)($cfg['db']['pass'] ?? ''); ($pw !== '') ? ok('database password is set') : bad('database password is empty (XAMPP default); use a real one on the server');
    ($cfg['db']['user'] ?? '') !== 'root' ? ok('database user is not root') : bad('database user is root; create a limited user with SELECT/INSERT/UPDATE/DELETE on this database only');
    ok('config file permissions ' . substr(sprintf('%o', fileperms($cfgFile)), -4) . ' (aim for 0640 or 0600 on shared hosting)');
}
echo "Database\n";
try {
    $pdo = db(); ok('connected');
    $need = ['users', 'login_attempts', 'student_profiles', 'saved_scholarships', 'search_log', 'scholarships', 'audit_log'];
    foreach ($need as $t) { $n = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($t))->fetchColumn(); $n ? ok("table $t") : bad("table $t is missing: run the sql/ files in order"); }
    $idx = $pdo->query("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name='search_log' AND index_name = 'idx_state_time'")->fetchColumn();
    ($idx >= 1) ? ok('search_log indexes present (migration 009)') : note('search_log indexes not found: run sql/009_iteration9_changes.sql');
    $sa = $pdo->query("SELECT email, must_change_password, is_active FROM users WHERE role_id = 4")->fetchAll(PDO::FETCH_ASSOC);
    $act = array_filter($sa, fn($u) => (int)$u['is_active'] === 1);
    $act ? ok(count($act) . ' active Super-admin account(s)') : bad('no active Super-admin: run php tools/create_superadmin.php you@example.org "Your Name"');
    foreach ($sa as $u) { if ($u['email'] === 'superadmin@pathways.local' && (int)$u['is_active'] === 1) { bad('the shared default Super-admin superadmin@pathways.local is still active: create your own and deactivate it'); } }
    $dev = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@perf.invalid' OR email LIKE '%@example.test'")->fetchColumn();
    $dev === 0 ? ok('no test accounts') : bad("$dev test accounts exist (perf.invalid / example.test): remove them");
    $pd = (int)$pdo->query("SELECT COUNT(*) FROM scholarships WHERE discovery_source IN ('PERF DATA')")->fetchColumn();
    $pd === 0 ? ok('no performance-test scholarships') : bad("$pd PERF DATA scholarships exist: php tools/perf_data.php remove");
} catch (Throwable $e) { bad('database check failed: ' . $e->getMessage()); }

echo "Files\n";
$dirs = ['storage', 'storage/logs'];
foreach ($dirs as $d) { $p = __DIR__ . '/../' . $d; (is_dir($p) && is_writable($p)) ? ok("$d is writable") : bad("$d must exist and be writable by the web server"); }
foreach (['tests', 'docs', 'sql'] as $d) { is_dir(__DIR__ . '/../' . $d) ? note("$d/ is on the server: not needed there; it is blocked by .htaccess, but removing it is safer") : ok("$d/ not uploaded"); }

if ($url) {
    echo "Live site: $url\n";
    $get = function (string $path, bool $follow = false) use ($url) {
        $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => $follow ? 1 : 0, 'timeout' => 15, 'method' => 'GET', 'header' => "User-Agent: preflight\r\n"], 'ssl' => ['verify_peer' => true]]);
        $body = @file_get_contents($url . $path, false, $ctx);
        $hdr = $http_response_header ?? []; $code = 0; if ($hdr && preg_match('#HTTP/\S+ (\d{3})#', $hdr[0], $m)) { $code = (int)$m[1]; }
        $h = []; foreach ($hdr as $l) { if (strpos($l, ':') !== false) { [$k, $v] = explode(':', $l, 2); $h[strtolower(trim($k))][] = trim($v); } }
        return [$code, $h, (string)$body];
    };
    [$c, $h, $b] = $get('/index.php');
    $c === 200 ? ok('home page answers 200') : bad("home page answered $c (is the URL right? it must point at the folder that holds index.php)");
    if (strpos($url, 'https://') === 0) {
        isset($h['strict-transport-security']) ? ok('HSTS header') : bad('no Strict-Transport-Security header (is app.https_only on?)');
        $httpUrl = 'http://' . substr($url, 8);
        $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15]]);
        @file_get_contents($httpUrl . '/index.php', false, $ctx); $rh = $http_response_header ?? [];
        $redir = $rh && preg_match('#HTTP/\S+ 30[12378]#', $rh[0]) && preg_grep('#^Location:\s*https://#i', $rh);
        $redir ? ok('http:// redirects to https://') : note('http:// did not redirect to https:// (some hosts block port 80; check by hand)');
    } else { note('URL is not https://, so HTTPS checks were skipped'); }
    isset($h['content-security-policy']) ? ok('Content-Security-Policy header') : bad('no Content-Security-Policy header');
    isset($h['x-content-type-options']) ? ok('X-Content-Type-Options') : bad('no X-Content-Type-Options header');
    isset($h['x-powered-by']) ? note('X-Powered-By is sent (' . $h['x-powered-by'][0] . '); set expose_php=Off if the host allows') : ok('PHP version is not advertised');
    $cookie = implode(' ', $h['set-cookie'] ?? []);
    if ($cookie !== '') { (stripos($cookie, 'httponly') !== false && stripos($cookie, 'samesite') !== false) ? ok('session cookie is HttpOnly + SameSite' . (strpos($url, 'https://') === 0 ? (stripos($cookie, 'secure') !== false ? ' + Secure' : ' (but NOT Secure)') : '')) : bad('session cookie missing HttpOnly/SameSite'); }
    [$c, , $b] = $get('/admin/dashboard.php');
    in_array($c, [302, 303, 401, 403], true) ? ok("admin page is not public (answered $c)") : bad("admin/dashboard.php answered $c without a login");
    [$c, , $b] = $get('/login.php'); ($c === 200 && stripos($b, 'type="password"') !== false) ? ok('login page works') : bad("login page answered $c");
    [$c, , $b] = $get('/search.php?q=%27%22%3Cscript%3E'); (strpos($b, '<script>') === false || strpos($b, '&lt;script&gt;') !== false) ? ok('hostile search text is escaped') : bad('search echoes raw <script>');
    foreach (['/config/config.php', '/config/config.sample.php', '/sql/001_schema.sql', '/sql/', '/tests/security_test.php', '/tools/perf_data.php', '/tools/preflight.php', '/docs/open_questions.md', '/storage/logs/php-error.log', '/includes/bootstrap.php', '/.git/config', '/README.md', '/.htaccess', '/phpinfo.php'] as $p) {
        [$c, , $b] = $get($p);
        if (in_array($c, [403, 404], true)) { ok("$p is blocked ($c)"); }
        elseif ($c === 200 && trim($b) === '') { ok("$p returns nothing"); }
        elseif ($p === '/phpinfo.php') { bad("$p answered $c"); }
        else { bad("$p answered $c: it is readable from the internet. Check that AllowOverride All is on so .htaccess works, or delete the file/folder."); }
    }
    [$c, , $b] = $get('/scholarship.php?id=999999999'); ($c === 404 && stripos($b, 'fatal') === false && stripos($b, 'stack trace') === false) ? ok('missing page is a clean 404 (no error text)') : bad("missing scholarship answered $c or leaked error text");
    [$c, , $b] = $get('/search.php?state[]=%27'); (stripos($b, 'sql') === false && stripos($b, 'warning') === false && stripos($b, 'fatal') === false) ? ok('bad input does not show SQL/PHP errors') : bad('error text shown for bad input');
}
echo "\n" . ($fail ? "$fail check(s) FAILED" : 'All checks passed') . ($warn ? ", $warn warning(s)" : '') . ".\n";
exit($fail ? 1 : 0);
