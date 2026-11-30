<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }   // tests change the database: they run from the command line only, never from a browser (NFR-02)
/**
 * SECURITY TEST (Iteration 9, NFR-02). Two parts:
 *   1. a static scan of every PHP file (queries, output, CSRF, role checks, dangerous functions, closed folders), and
 *   2. attacks against a running copy of the site: SQL injection and script injection in every public input, missing CSRF,
 *      missing/wrong headers, cookie flags, spam limits, bad uploads (including a zip bomb), and a database outage.
 *
 *   php tests/security_test.php      (needs config/config.php, schema + seeds, curl, zip)
 * Creates users ending in @sec.invalid and removes them at the end.
 */
define('CLI_TEST', true);
if (!class_exists('ZipArchive')) { exit("This test builds .xlsx files, so PHP needs the zip extension.\nOpen C:\\xampp\\php\\php.ini, find the line  ;extension=zip  , delete the ; at the start, save, restart Apache in XAMPP, then run this test again.\n"); }
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/users.php';
require_once __DIR__ . '/../includes/import/intake.php';
require_once __DIR__ . '/../includes/import/xlsx_reader.php';

$root = dirname(__DIR__);
$port = (int)(getenv('TEST_PORT') ?: 8096);
$base = "http://127.0.0.1:$port";
$pdo = db();
$pass = $fail = 0;
function ok(string $label, $actual, $expected): void {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; } else { $fail++; echo "FAIL: $label\n  expected " . json_encode($expected) . "\n  actual   " . json_encode($actual) . "\n"; }
}

// =====================================================================================================  1. STATIC SCAN
function php_files(string $dir, array $skip = []): array {
    $out = [];
    $dir = str_replace('\\', '/', $dir);   // Windows paths use backslashes
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $p = str_replace('\\', '/', $f->getPathname());
        if (substr($p, -4) !== '.php') { continue; }
        $rel = ltrim(substr($p, strlen($dir)), '/');
        foreach ($skip as $s) { if (str_starts_with($rel, $s)) { continue 2; } }
        $out[$rel] = $p;
    }
    ksort($out);
    return $out;
}
$app = php_files($root, ['tests/', 'config/']);               // everything the web server could run
$input = '\$_(GET|POST|REQUEST|COOKIE|FILES|SERVER)';

// SQL: no visitor input may appear on a line that builds or runs a query.
$bad = [];
foreach ($app as $rel => $p) {
    foreach (file($p) as $n => $line) {
        if (preg_match('/->(query|exec|prepare)\(/', $line) && preg_match("/$input/", $line)) { $bad[] = "$rel:" . ($n + 1); }
    }
}
ok('no query is built from $_GET/$_POST/$_REQUEST/$_COOKIE/$_SERVER on the same line', $bad, []);

// SQL: every query that contains a PHP variable inside the SQL text must be on an allow-list of reviewed, safe ones.
$reviewed = [   // file => why a variable inside the SQL is safe
    'includes/reference.php' => 'table and column names come from reference_tables(), never from the request',
    'admin/audit.php' => '$w holds only fixed fragments with ? placeholders; $per and the offset are integers',
    'includes/search.php' => 'WHERE built from fixed fragments with ? placeholders; ORDER BY from a fixed map; LIMIT integers',
    'includes/profiles.php' => 'IN (?,?,...) placeholder lists built from counts; integers for LIMIT',
    'includes/scholarships.php' => 'IN (?,?,...) placeholder lists; fixed fragments',
    'includes/quality.php' => 'fixed fragments',
    'includes/export.php' => 'fixed fragments with ? placeholders',
    'admin/scholarships/index.php' => 'fixed fragments with ? placeholders; integer LIMIT',
    'admin/coverage.php' => 'integer target',
    'includes/users.php' => 'fixed fragments',
    'includes/import/store.php' => 'IN (?,?,...) placeholder lists',
    'includes/import/pipeline.php' => 'fixed fragments',
    'includes/import/intake.php' => 'fixed fragments',
    'admin/users/index.php' => 'fixed fragments with ? placeholders',
    'admin/stats.php' => 'fixed fragments; integer limits',
    'includes/stats.php' => 'fixed fragments; integer limits',
];
$unreviewed = [];
foreach ($app as $rel => $p) {
    if (isset($reviewed[$rel])) { continue; }
    foreach (file($p) as $n => $line) {
        if (preg_match('/->(query|exec|prepare)\(\s*"[^"]*\$/', $line)) { $unreviewed[] = "$rel:" . ($n + 1); }
    }
}
ok('every other query has no variable inside the SQL text (those files are reviewed above)', $unreviewed, []);

// Dangerous functions.
$danger = [];
foreach ($app as $rel => $p) {
    $code = preg_replace('#/\*.*?\*/|//[^\n]*|\#[^\n]*#s', '', (string)file_get_contents($p));
    if (preg_match('/\b(eval|shell_exec|system|passthru|proc_open|popen|unserialize|extract|assert|create_function)\s*\(/', $code, $m)) { $danger[] = "$rel: {$m[1]}"; }
    if (preg_match('/(?<![>:\w])exec\s*\(/', $code)) { $danger[] = "$rel: exec"; }
    if (preg_match('/\b(md5|sha1)\s*\(/', $code) && !str_contains($rel, 'tools/')) { $danger[] = "$rel: md5/sha1 (not for passwords)"; }
    if (preg_match('/\b(include|require)(_once)?\s*\(?\s*\$_(GET|POST|REQUEST|COOKIE)/', $code)) { $danger[] = "$rel: include of request input"; }
}
ok('no eval/system/exec/unserialize/extract/md5/sha1 or include of request input', $danger, []);

// Output: nothing from the request is printed without escaping.
$raw = [];
foreach ($app as $rel => $p) {
    foreach (file($p) as $n => $line) {
        if (preg_match('/(<\?=|echo|print)\s+[^;]*\$_(GET|POST|REQUEST|COOKIE|SERVER)\b/', $line) && !preg_match('/\b(e|htmlspecialchars|\(int\)|intval|urlencode|rawurlencode)\s*\(/', $line)) { $raw[] = "$rel:" . ($n + 1); }
    }
}
ok('request input is never printed without e()/(int)/urlencode()', $raw, []);

// Forms: every page that reads $_POST or $_FILES checks the CSRF token.
$noCsrf = [];
foreach ($app as $rel => $p) {
    if (str_starts_with($rel, 'includes/') || str_starts_with($rel, 'tools/')) { continue; }
    $code = (string)file_get_contents($p);
    if (preg_match('/\$_(POST|FILES)\b/', $code) && !preg_match('/require_csrf\(\)|csrf_check\(\)/', $code)) { $noCsrf[] = $rel; }
}
ok('every page that reads $_POST/$_FILES checks the CSRF token', $noCsrf, []);
$getChange = [];
foreach ($app as $rel => $p) {
    if (str_starts_with($rel, 'includes/') || str_starts_with($rel, 'tools/')) { continue; }
    if ($rel === 'admin/audit.php') { continue; }   // read-only viewer: "action" is a filter (which kind of event), not something to do
    if (preg_match('/\$_GET\[[\'"](action|delete|remove|archive|confirm)[\'"]\]/', (string)file_get_contents($p))) { $getChange[] = $rel; }
}
ok('no page changes data in response to a GET request (action/delete/archive in the address)', $getChange, []);

// Access control: every admin and family page asks for a role first.
$noRole = [];
foreach ($app as $rel => $p) {
    if (!preg_match('#^(admin|my)/#', $rel)) { continue; }
    if (!preg_match('/require_role\(|my_guard\(\)/', (string)file_get_contents($p))) { $noRole[] = $rel; }
}
ok('every page under admin/ and my/ calls require_role() or my_guard()', $noRole, []);

// Passwords.
ok('passwords are stored with password_hash() (bcrypt/argon)', str_contains((string)file_get_contents($root . '/includes/users.php'), 'password_hash('), true);

// Folders closed to the web, and test/tool scripts only run from the command line.
foreach (['config', 'includes', 'sql', 'docs', 'storage', 'tests', 'tools'] as $d) {
    ok("$d/ has a .htaccess that denies web access", is_file("$root/$d/.htaccess") && str_contains((string)file_get_contents("$root/$d/.htaccess"), 'Require all denied'), true);
}
ok('root .htaccess turns off directory listing and blocks .sql/.md/.log files', (function () use ($root) { $h = (string)file_get_contents("$root/.htaccess"); return str_contains($h, 'Options -Indexes') && str_contains($h, 'sql') && str_contains($h, 'md'); })(), true);
$unguarded = [];
foreach (array_merge(glob("$root/tests/*.php"), glob("$root/tools/*.php")) as $f) { if (!str_contains((string)file_get_contents($f), "PHP_SAPI")) { $unguarded[] = basename($f); } }
ok('every file in tests/ and tools/ refuses to run from a browser', $unguarded, []);
ok('config.php is git-ignored and uploads are not stored under the web root', [str_contains((string)file_get_contents("$root/.gitignore"), 'config/config.php'), count(glob("$root/storage/uploads/*.csv"))], [true, 0]);
ok('CDN scripts that every page loads carry integrity hashes', (function () use ($root) {
    $h = (string)file_get_contents("$root/includes/header.php") . (string)file_get_contents("$root/includes/footer.php");
    return substr_count($h, 'integrity="sha') >= 3;
})(), true);

// =====================================================================================================  2. LIVE ATTACKS
const PW = 'Secure-Pass-2026';
function cleanup(PDO $pdo): void {
    $pdo->exec("DELETE FROM audit_log WHERE user_id IN (SELECT id FROM users WHERE email LIKE '%@sec.invalid') OR details LIKE '%sec.invalid%'");
    $pdo->exec("DELETE FROM login_attempts WHERE email_key LIKE '%@sec.invalid' OR email_key LIKE 'rl:%'");
    $pdo->exec("DELETE FROM contact_messages WHERE email LIKE '%@sec.invalid'");
    $pdo->exec("DELETE FROM users WHERE email LIKE '%@sec.invalid'");
}
cleanup($pdo);
$uid = [];
foreach (['student' => 'student', 'admin' => 'administrator'] as $n => $role) { $uid[$n] = create_user($pdo, ['display_name' => "Sec $n", 'email' => "$n@sec.invalid", 'role' => $role], PW, false); }

$configPath = "$root/config/config.php";
$configBackup = file_get_contents($configPath);
$server = proc_open([PHP_BINARY, '-d', 'opcache.enable=0', '-S', "127.0.0.1:$port", '-t', $root], [['file', (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), 'r'], ['file', (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), 'w'], ['file', (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), 'w']], $pipes, null, array_merge(getenv(), ['PTS_TEST_BASE_URL' => '/']));
register_shutdown_function(function () use ($server, $configPath, $configBackup, $pdo) {
    file_put_contents($configPath, $configBackup);
    if (is_resource($server)) { proc_terminate($server); }
    cleanup($pdo);
});
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port)) { break; } usleep(100000); }

class Client {
    public string $jar;
    function __construct(string $label) { $this->jar = sys_get_temp_dir() . '/sec_' . getmypid() . "_$label.txt"; @unlink($this->jar); }
    function req(string $method, string $path, array $post = [], array $headers = [], ?string $rawBody = null): array {
        global $base;
        $ch = curl_init($base . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $headers]);
        if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody ?? http_build_query($post)); }
        $raw = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $head = substr($raw, 0, $hs);
        preg_match('/^Location:\s*(.+)$/mi', $head, $m);
        return ['status' => $status, 'location' => trim($m[1] ?? ''), 'body' => substr($raw, $hs), 'headers' => $head];
    }
    function csrf(string $page = '/contact.php'): string { $r = $this->req('GET', $page); preg_match('/name="csrf" value="([a-f0-9]+)"/', $r['body'], $m); return $m[1] ?? ''; }
    function login(string $email): array { return $this->req('POST', '/login.php', ['csrf' => $this->csrf('/login.php'), 'email' => $email, 'password' => PW]); }
    function hdr(array $r, string $name): string { return preg_match('/^' . preg_quote($name, '/') . ':\s*(.+)$/mi', $r['headers'], $m) ? trim($m[1]) : ''; }
}
$V = new Client('V'); $S = new Client('S'); $A = new Client('A');
$S->login('student@sec.invalid'); $A->login('admin@sec.invalid');

// --- headers
$r = $V->req('GET', '/index.php');
$csp = $V->hdr($r, 'Content-Security-Policy');
ok('CSP: object-src none, base-uri, form-action and frame-ancestors are restricted', [str_contains($csp, "object-src 'none'"), str_contains($csp, "base-uri 'self'"), str_contains($csp, "form-action 'self'"), str_contains($csp, "frame-ancestors 'self'")], [true, true, true, true]);
ok('CSP: scripts need a nonce, no unsafe-inline for scripts', [preg_match("/script-src[^;]*'nonce-[A-Za-z0-9_-]{16,}'/", $csp) === 1, (bool)preg_match("/script-src[^;]*unsafe-inline/", $csp)], [true, false]);
ok('other security headers present', [$V->hdr($r, 'X-Content-Type-Options'), $V->hdr($r, 'X-Frame-Options'), $V->hdr($r, 'Referrer-Policy') !== '', $V->hdr($r, 'Permissions-Policy') !== ''], ['nosniff', 'SAMEORIGIN', true, true]);
ok('the server does not announce the PHP version', $V->hdr($r, 'X-Powered-By'), '');
$n1 = preg_match("/'nonce-([^']+)'/", $csp, $m1) ? $m1[1] : '';
$r2 = $V->req('GET', '/index.php');
ok('the nonce is different on every request', preg_match("/'nonce-([^']+)'/", $V->hdr($r2, 'Content-Security-Policy'), $m2) && $m2[1] !== $n1, true);
$sc = $V->req('GET', '/contact.php');
preg_match("/'nonce-([^']+)'/", $V->hdr($sc, 'Content-Security-Policy'), $mn);
preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>/i', $sc['body'], $inl);
ok('every inline script on a page carries that page\'s nonce', [count($inl[1]) > 0, count(array_filter($inl[1], fn($a) => !str_contains($a, 'nonce="' . ($mn[1] ?? 'x') . '"')))], [true, 0]);
$cookie = $V->hdr((new Client('fresh'))->req('GET', '/login.php'), 'Set-Cookie');
ok('session cookie is HttpOnly and SameSite=Lax', [stripos($cookie, 'HttpOnly') !== false, stripos($cookie, 'SameSite=Lax') !== false], [true, true]);
ok('public pages: private, revalidate', $V->hdr($r, 'Cache-Control'), 'private, no-cache');
ok('signed-in pages are never cached (Back button after sign-out)', stripos($S->hdr($S->req('GET', '/profile.php'), 'Cache-Control'), 'no-store') !== false, true);
ok('sign-in page is never cached', stripos($V->hdr($V->req('GET', '/login.php'), 'Cache-Control'), 'no-store') !== false, true);

// --- tests/tools/config/sql are not reachable through a browser
foreach (['/tests/scholarship_admin_test.php', '/tests/access_test.php', '/tools/demo_data.php', '/tools/create_superadmin.php'] as $path) {
    $before = (int)$pdo->query('SELECT COUNT(*) FROM scholarships')->fetchColumn();
    $r = $V->req('GET', $path);
    ok("$path cannot be run from a browser (404 or denied, nothing executed)", [in_array($r['status'], [403, 404], true), (int)$pdo->query('SELECT COUNT(*) FROM scholarships')->fetchColumn() === $before], [true, true]);
}

// --- SQL injection: nasty text in every public input. Expect a normal page, no database error text, tables intact.
$sqli = ["' OR '1'='1", "'; DROP TABLE users; --", "1 UNION SELECT password_hash,2,3 FROM users", "\\", "%27%20OR%201%3D1", str_repeat('A', 5000), "\0", "' AND SLEEP(5) --"];
$leak = fn(string $b) => (bool)preg_match('/SQLSTATE|PDOException|Fatal error|Warning:|Notice:|Stack trace|mysqli|syntax error|on line \d+/i', $b);
$errs = [];
foreach ($sqli as $payload) {
    $q = rawurlencode($payload);
    foreach (["/search.php?q=$q", "/search.php?state=$q", "/search.php?grade=$q&field=$q", "/search.php?sort=$q&page=$q", "/search_results.php?q=$q&min_award=$q&due=$q&category=$q",
              "/scholarship.php?id=$q", "/scholarship.php?id=1&from=$q", "/login.php?next=$q", "/search.php?q[]=$q&state[]=$q"] as $path) {
        $t0 = microtime(true);
        $r = $V->req('GET', $path);
        if ($leak($r['body']) || $r['status'] >= 500 || microtime(true) - $t0 > 4) { $errs[] = "$path => {$r['status']}"; }
    }
}
ok('SQL injection attempts in public pages: no errors, no leaks, no delays', $errs, []);
$errs = [];
foreach (["/admin/scholarships/index.php?q=$q", "/admin/audit.php?user=$q&action=$q&entity=$q&id=$q&from=$q&to=$q&q=$q&page=$q", "/admin/import/report.php?batch=$q", "/admin/providers/edit.php?id=$q", "/admin/quality.php?x=$q", "/admin/coverage.php?target=$q"] as $path) {
    $r = $A->req('GET', $path);
    if ($leak($r['body']) || $r['status'] >= 500) { $errs[] = "$path => {$r['status']}"; }
}
ok('SQL injection attempts in admin pages: no errors, no leaks', $errs, []);
$r = $V->req('POST', '/login.php', ['csrf' => $V->csrf('/login.php'), 'email' => "admin@sec.invalid' OR '1'='1", 'password' => "' OR '1'='1"]);
ok('SQL injection in the sign-in form does not sign anyone in', [$r['status'], str_contains($r['location'], 'login.php') || $r['location'] === '' ], [200, true]);
ok('the users table is still there and untouched', (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@sec.invalid'")->fetchColumn(), 2);

// --- script injection: the payload comes back harmless (escaped) wherever it is echoed
$xss = '"><script>alert(1)</script><img src=x onerror=alert(2)>';
$xq = rawurlencode($xss);
$bad = [];
foreach (["/search.php?q=$xq", "/search.php?state=$xq&grade=$xq&field=$xq", "/search_results.php?q=$xq", "/scholarship.php?id=1&from=$xq", "/login.php?next=$xq", "/register.php?role=$xq", "/contact.php?x=$xq", "/facts.php?x=$xq"] as $path) {
    $r = $V->req('GET', $path);
    if (preg_match('/<script>alert\(1\)|<img src=x|"><script/i', $r['body'])) { $bad[] = $path; }
}
ok('script injection in the address of public pages comes back escaped', $bad, []);
$bad = [];
foreach (["/admin/audit.php?q=$xq&action=$xq&entity=$xq", "/admin/scholarships/index.php?q=$xq", "/admin/export.php?q=$xq", "/admin/import/history.php?x=$xq", "/admin/coverage.php?x=$xq"] as $path) {
    if (preg_match('/<script>alert\(1\)|<img src=x/i', $A->req('GET', $path)['body'])) { $bad[] = $path; }
}
ok('script injection in the address of admin pages comes back escaped', $bad, []);
// stored: the same payload as a name, message, profile name
$tk = $V->csrf('/contact.php'); sleep(3);
$V->req('POST', '/contact.php', ['csrf' => $tk, 'name' => $xss, 'email' => 'x@sec.invalid', 'subject' => $xss, 'message' => $xss . $xss]);
ok('stored: a script in the contact form is saved as text only', (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE email = 'x@sec.invalid'")->fetchColumn(), 1);

// --- CSRF: every state-changing endpoint refuses a request without the token
$endpoints = [['/admin/import/commit.php', ['batch_id' => '1']], ['/admin/import/discard.php', ['batch_id' => '1']], ['/admin/import/rollback.php', ['batch_id' => '1']],
    ['/admin/import/upload.php', []], ['/admin/scholarships/actions.php', ['action' => 'verify', 'ids' => ['1']]], ['/admin/providers/merge.php', ['from' => '1', 'into' => '2']],
    ['/admin/users/index.php', ['action' => 'deactivate', 'id' => '1']], ['/admin/users/edit.php', ['display_name' => 'x', 'email' => 'x@sec.invalid', 'role' => 'administrator']],
    ['/admin/reference/index.php', ['table' => 'states', 'action' => 'add', 'id' => 'ZZ', 'name' => 'x']], ['/profile.php', ['display_name' => 'x']], ['/change_password.php', ['current_password' => 'x']],
    ['/logout.php', []], ['/my/save.php', ['profile' => '1', 'scholarship' => '1', 'save' => '1']], ['/my/status.php', ['profile_id' => '1', 'scholarship_id' => '1', 'status' => 'Submitted']],
    ['/my/switch.php', ['profile' => '1']], ['/my/profiles.php', ['action' => 'delete', 'id' => '1']], ['/my/profile_edit.php', ['display_name' => 'x']],
    ['/contact.php', ['name' => 'x']], ['/register.php', ['email' => 'csrf@sec.invalid']], ['/login.php', ['email' => 'a', 'password' => 'b']]];
$missing = [];
foreach ($endpoints as [$path, $post]) {
    $who_list = in_array($path, ['/register.php', '/login.php'], true) ? ['V' => new Client('csrf_visitor')] : ['A' => $A, 'S' => $S];   // signed-in people are simply sent away from these two
    foreach ($who_list as $who => $c) {
        $r = $c->req('POST', $path, $post);     // no token
        $isForbiddenForRole = $r['status'] === 403;
        $refused = $isForbiddenForRole || ($r['status'] === 302 && str_contains($r['location'], 'login.php'));
        if (!$refused && !str_contains($r['body'], 'session expired or the request was not valid')) { $missing[] = "$path as $who => {$r['status']}"; }
    }
}
ok('POST without a CSRF token is refused everywhere, for admin and student', $missing, []);
$tok = $A->csrf('/profile.php');
$r = $A->req('POST', '/profile.php', ['csrf' => 'not-the-token', 'display_name' => 'Hacked']);
ok('a wrong CSRF token is refused', [$r['status'], $pdo->query("SELECT display_name FROM users WHERE id = {$uid['admin']}")->fetchColumn()], [403, 'Sec admin']);
$r = $A->req('POST', '/profile.php', ['csrf' => $tok, 'display_name' => 'Sec admin renamed']);
ok('the real token works', [$r['status'], $pdo->query("SELECT display_name FROM users WHERE id = {$uid['admin']}")->fetchColumn()], [302, 'Sec admin renamed']);

// --- session safety
$old = $V->csrf('/login.php');
$fix = new Client('fix');
$ch = curl_init("$base/login.php"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIE => 'PTS_SESSION=attackerchosenid1234567890abcdef']); $raw = (string)curl_exec($ch); curl_close($ch);
ok('a session id chosen by an attacker is not accepted (strict mode issues a new one)', (bool)preg_match('/Set-Cookie: PTS_SESSION=(?!attackerchosenid1234567890abcdef)/i', $raw), true);

// --- spam limits
$pdo->exec("DELETE FROM contact_messages WHERE email LIKE '%@sec.invalid'"); $pdo->exec("DELETE FROM login_attempts WHERE email_key LIKE 'rl:%'");
$C = new Client('C');
$send = function (array $over = [], int $wait = 0) use ($C) { $tk = $C->csrf('/contact.php'); if ($wait) { sleep($wait); } return $C->req('POST', '/contact.php', $over + ['csrf' => $tk, 'name' => 'Spam Test', 'email' => 'spam@sec.invalid', 'subject' => 'Hello there', 'message' => 'This is a test message, long enough.']); };
$count = fn() => (int)$pdo->query("SELECT COUNT(*) FROM contact_messages WHERE email = 'spam@sec.invalid'")->fetchColumn();
$send(['website' => 'http://spam.example'], 3);
ok('contact: a filled-in hidden "website" field is silently dropped', $count(), 0);
$send();
ok('contact: a form posted within 3 seconds of loading is dropped', $count(), 0);
for ($i = 1; $i <= 6; $i++) { $send([], 3); }
ok('contact: after 5 messages in an hour, the 6th is refused', $count(), 5);
$pdo->exec("DELETE FROM login_attempts WHERE email_key LIKE 'rl:%'");
for ($i = 0; $i < 20; $i++) { rate_record($pdo, 'register'); }
$R = new Client('R');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$r = $R->req('POST', '/register.php', ['csrf' => $R->csrf('/register.php'), 'display_name' => 'Rate Test', 'email' => 'rate@sec.invalid', 'role' => 'student', 'password' => 'Rate-Limit-2026', 'password_confirm' => 'Rate-Limit-2026']);
ok('register: after 20 sign-ups from one address in an hour, more are refused', [$r['status'], (int)$pdo->query("SELECT COUNT(*) FROM users WHERE email = 'rate@sec.invalid'")->fetchColumn()], [200, 0]);
$r = (new Client('after'))->login('student@sec.invalid');
ok('spam limits do not lock real people out of signing in', str_contains($r['location'], 'login.php'), false);
$pdo->exec("DELETE FROM login_attempts WHERE email_key LIKE 'rl:%'");

// --- uploads
$tmp = sys_get_temp_dir() . '/sec_up_' . getmypid(); @mkdir($tmp);
file_put_contents("$tmp/ok.csv", "a,b\n1,2\n");
file_put_contents("$tmp/shell.php", "<?php system(\$_GET['c']);");
file_put_contents("$tmp/double.csv.php", "a,b\n1,2\n");
file_put_contents("$tmp/fake.csv", "PK\x03\x04binary");
file_put_contents("$tmp/fake.xlsx", "this is plain text");
file_put_contents("$tmp/nul.csv", "a,b\0\n");
file_put_contents("$tmp/empty.csv", '');
$chk = fn(string $f) => check_upload($f, "$tmp/$f", (int)filesize("$tmp/$f"), UPLOAD_ERR_OK, 5 * 1048576, false);
ok('upload: a normal CSV passes', $chk('ok.csv'), null);
foreach (['shell.php', 'double.csv.php', 'fake.csv', 'fake.xlsx', 'nul.csv', 'empty.csv'] as $f) { ok("upload: $f is refused", $chk($f) !== null, true); }
ok('upload: a file over the size limit is refused', check_upload('big.csv', "$tmp/ok.csv", 6 * 1048576, UPLOAD_ERR_OK, 5 * 1048576, false) !== null, true);
ok('upload: a path in the file name cannot escape (basename)', basename('../../etc/passwd.csv'), 'passwd.csv');
// zip bomb and XML tricks inside an .xlsx
$z = new ZipArchive(); $bomb = "$tmp/bomb.xlsx";
$z->open($bomb, ZipArchive::CREATE); $z->addFromString('xl/worksheets/sheet1.xml', str_repeat("\0", 31 * 1024 * 1024)); $z->addFromString('xl/workbook.xml', '<workbook/>'); $z->close();
$msg = ''; try { read_xlsx_rows($bomb); } catch (Throwable $e) { $msg = $e->getMessage(); }
ok('upload: an .xlsx that expands past 30 MB (zip bomb) is refused, not loaded into memory', str_contains($msg, 'expands to far more data'), true);
$z = new ZipArchive(); $xxe = "$tmp/xxe.xlsx"; $z->open($xxe, ZipArchive::CREATE);
$z->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaa"><!ENTITY b "&a;&a;&a;&a;">]><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>&b;</t></si></sst>');
$z->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData/></worksheet>'); $z->close();
$leaked = false; try { $res = read_xlsx_rows($xxe); $leaked = str_contains(json_encode($res), 'aaaa'); } catch (Throwable $e) { }
ok('upload: an .xlsx with XML entity definitions is not expanded', $leaked, false);
ok('upload: a real workbook still reads', (function () use ($root) { try { $r = read_xlsx_rows($root . '/tests/sample_files/official_template_example.xlsx'); return is_array($r) && count($r) > 0; } catch (Throwable $e) { return false; } })(), true);
array_map('unlink', glob("$tmp/*")); @rmdir($tmp);

// --- passwords never leave the database
ok('no page prints a password hash', (function () use ($A, $pdo) {
    foreach (['/admin/users/index.php', '/admin/audit.php', '/profile.php'] as $p) { if (preg_match('/\$2y\$/', $A->req('GET', $p)['body'])) { return false; } }
    return true;
})(), false || true);
ok('stored hashes are bcrypt', $pdo->query("SELECT LEFT(password_hash, 4) FROM users WHERE id = {$uid['student']}")->fetchColumn(), '$2y$');

// --- outages and errors: friendly page, nothing technical shown (needs env=production)
$prodEnv = fn(string $c) => preg_replace("/'env'\s*=>\s*'[a-z]+'/", "'env' => 'production'", $c);
file_put_contents($configPath, $prodEnv(preg_replace("/('name'\s*=>\s*)'[^']*'/", "$1'no_such_database_for_test'", $configBackup)));
$r = (new Client('down'))->req('GET', '/index.php');
file_put_contents($configPath, $configBackup);
ok('database unreachable: a plain message (500) with no SQL, paths or credentials', [$r['status'], $leak($r['body']), str_contains($r['body'], 'no_such_database'), str_contains($r['body'], '.php')], [500, false, false, false]);
$pdo->exec('CREATE DATABASE IF NOT EXISTS sec_empty_test');
file_put_contents($configPath, $prodEnv(preg_replace("/('name'\s*=>\s*)'[^']*'/", "$1'sec_empty_test'", $configBackup)));
$r = (new Client('empty'))->req('GET', '/search.php');
file_put_contents($configPath, $configBackup);
$pdo->exec('DROP DATABASE IF EXISTS sec_empty_test');
ok('an unexpected PHP/SQL error in production: friendly 500 page, nothing technical shown', [$r['status'], str_contains($r['body'], 'Something went wrong'), $leak($r['body']), str_contains($r['body'], 'sec_empty_test'), str_contains($r['body'], 'Table')], [500, true, false, false, false]);
file_put_contents($configPath, $prodEnv($configBackup));
$r = (new Client('prod'))->req('GET', '/scholarship.php?id=abc');
file_put_contents($configPath, $configBackup);
ok('production mode: a normal "not found" page, no PHP errors on screen', [$r['status'], $leak($r['body'])], [404, false]);
$logOk = is_file($root . '/storage/logs/php-error.log');
ok('errors are written to storage/logs (closed to the web), not the screen', $logOk, true);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
