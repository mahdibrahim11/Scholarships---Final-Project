<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }   // tests change the database: they run from the command line only, never from a browser (NFR-02)
/**
 * Usage statistics test (FR-DASH-03). Seeds known data, checks every number the page shows, then loads the real page.
 *   php tests/stats_test.php      Creates @stats.invalid users and "STATTEST" scholarships and removes them at the end.
 */
define('CLI_TEST', true);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/users.php';
require_once __DIR__ . '/../includes/stats.php';
require_once __DIR__ . '/../includes/profiles.php';

$root = dirname(__DIR__); $port = (int)(getenv('TEST_PORT') ?: 8094); $base = "http://127.0.0.1:$port"; $pdo = db();
$pass = $fail = 0;
function ok(string $label, $actual, $expected): void {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; } else { $fail++; echo "FAIL: $label\n  expected " . json_encode($expected) . "\n  actual   " . json_encode($actual) . "\n"; }
}
function cleanup(PDO $pdo): void {
    $pdo->exec("DELETE FROM audit_log WHERE user_id IN (SELECT id FROM users WHERE email LIKE '%@stats.invalid') OR details LIKE '%stats.invalid%'");
    $pdo->exec("DELETE FROM login_attempts WHERE email_key LIKE '%@stats.invalid' OR email_key LIKE 'rl:%'");
    $pdo->exec("DELETE FROM users WHERE email LIKE '%@stats.invalid'");          // cascades to profiles and saved rows
    $pdo->exec("DELETE FROM scholarships WHERE name LIKE 'STATTEST %'");
    $pdo->exec("DELETE FROM providers WHERE name = 'STATTEST Provider'");
    $pdo->exec("DELETE FROM search_log WHERE grade = 99");
}
cleanup($pdo);

// ---- baselines (the database may already hold other data)
$b = ['roles' => stats_users_by_role($pdo), 'fam' => stats_family_totals($pdo), 'status' => stats_saved_by_status($pdo), 'weeks' => stats_signups_by_week($pdo, 8),
      'state' => stats_searches_by_state($pdo, 'all', 60), 'field' => stats_searches_by_field($pdo, 'all', 60), 'state30' => stats_searches_by_state($pdo, '30', 60), 'total' => stats_search_total($pdo, 'all'), 'total7' => stats_search_total($pdo, '7')];

// ---- seed
$mk = fn(string $n, string $role) => create_user($pdo, ['display_name' => $n, 'email' => strtolower(str_replace(' ', '', $n)) . '@stats.invalid', 'role' => $role], 'Stats-Pass-2026', false);
$parents = []; for ($i = 1; $i <= 5; $i++) { $parents[$i] = $mk("Stat Parent $i", 'parent'); }
$stu = $mk('Stat Student', 'student'); $adm = $mk('Stat Admin', 'administrator');
$off = $mk('Stat Off', 'student'); $pdo->exec("UPDATE users SET is_active = 0 WHERE id = $off");
$old = $mk('Stat Old', 'student'); $pdo->exec("UPDATE users SET created_at = (NOW() - INTERVAL 100 DAY) WHERE id = $old");
$pdo->exec("INSERT INTO providers (name, name_key) VALUES ('STATTEST Provider', 'stattest provider')"); $prov = (int)$pdo->lastInsertId();
$sch = [];
foreach (['A', 'B', 'C'] as $k) {
    $pdo->prepare("INSERT INTO scholarships (name, provider_id, official_url, url_key, state_code, scope, status) VALUES (?, ?, ?, ?, 'CA', 'state_local', 'active')")
        ->execute(["STATTEST $k", $prov, "https://stattest$k.example.org", "stattest$k.example.org"]);
    $sch[$k] = (int)$pdo->lastInsertId();
}
$prof = []; foreach ($parents as $i => $pid) { $pdo->prepare("INSERT INTO student_profiles (owner_user_id, display_name, grade, state_code) VALUES (?, 'Kid', 9, 'CA')")->execute([$pid]); $prof[$i] = (int)$pdo->lastInsertId(); }
$save = function (int $p, int $s, string $status = 'Interested', string $when = 'NOW()') use ($pdo) { $pdo->exec("INSERT INTO saved_scholarships (profile_id, scholarship_id, app_status, saved_at) VALUES ($p, $s, '$status', $when)"); };
foreach ([1, 2, 3, 4, 5] as $i) { $save($prof[$i], $sch['A'], $i === 1 ? 'Submitted' : 'Interested'); }       // A: 5 saves, 1 applied
foreach ([1, 2, 3] as $i) { $save($prof[$i], $sch['B'], $i === 2 ? 'Awarded' : 'In Progress'); }               // B: 3 saves, 1 applied
$save($prof[1], $sch['C'], 'Not Awarded', '(NOW() - INTERVAL 200 DAY)');                                           // C: 1 save, old
$pdo->exec("INSERT INTO search_log (state_code, grade, field_id, searched_at) VALUES ('CA', 99, 5, NOW()), ('CA', 99, 5, NOW()), ('CA', 99, NULL, NOW()), ('TX', 99, 5, (NOW() - INTERVAL 40 DAY)), (NULL, 99, NULL, (NOW() - INTERVAL 400 DAY))");

// ---- users by role
$r = stats_users_by_role($pdo);
$d = fn(string $k, string $label) => $r[$label][$k] - $b['roles'][$label][$k];
ok('parents: 5 new active accounts', $d('active', 'Parent'), 5);
ok('students: 2 new active (the old one counts), 1 switched off', [$d('active', 'Student'), $d('inactive', 'Student')], [2, 1]);
ok('administrators: 1 new active', $d('active', 'Administrator'), 1);
ok('roles are listed in a fixed order and never include "Visitor"', [array_keys($r), isset($r['Visitor'])], [['Student', 'Parent', 'Administrator', 'Super-admin'], false]);

// ---- sign-ups per week: 4 new accounts this week besides the old one
$w = stats_signups_by_week($pdo, 8);
$thisWeek = array_key_last($w);
ok('8 weeks are always listed, oldest first, this week last', [count($w), $thisWeek], [8, 'Week of ' . date('M j', strtotime('monday this week'))]);
ok('this week counts the new accounts (8) and not the 100-day-old one', $w[$thisWeek] - $b['weeks'][$thisWeek], 8);

// ---- families
$f = stats_family_totals($pdo);
ok('profiles +5, accounts with profiles +5', [$f['profiles'] - $b['fam']['profiles'], $f['families_active'] - $b['fam']['families_active']], [5, 5]);
ok('saved items +9, profiles that saved +5', [$f['saved_total'] - $b['fam']['saved_total'], $f['profiles_saving'] - $b['fam']['profiles_saving']], [9, 5]);
$s = stats_saved_by_status($pdo);
$sd = fn(string $k) => $s[$k] - $b['status'][$k];
ok('by status: Interested 4, In Progress 2, Submitted 1, Awarded 1, Not Awarded 1', array_map($sd, array_keys($s)), [4, 2, 1, 1, 1]);
ok('status order is fixed', array_keys($s), ['Interested', 'In Progress', 'Submitted', 'Awarded', 'Not Awarded']);

// ---- most saved
$m = stats_most_saved($pdo, 'all', 50);
$by = array_column($m, null, 'name');
ok('most saved (all time): A=5 saves/1 applied, B=3/1, C=1/1', [[(int)$by['STATTEST A']['saves'], (int)$by['STATTEST A']['applied']], [(int)$by['STATTEST B']['saves'], (int)$by['STATTEST B']['applied']], [(int)$by['STATTEST C']['saves'], (int)$by['STATTEST C']['applied']]], [[5, 1], [3, 1], [1, 1]]);
$names = array_column($m, 'name'); $iA = array_search('STATTEST A', $names); $iB = array_search('STATTEST B', $names);
ok('ranked by number of saves', $iA < $iB, true);
$m30 = array_column(stats_most_saved($pdo, '30', 50), null, 'name');
ok('a period leaves out older saves (C was saved 200 days ago)', [isset($m30['STATTEST A']), isset($m30['STATTEST C'])], [true, false]);
ok('limit is respected and clamped', [count(stats_most_saved($pdo, 'all', 2)) <= 2, count(stats_most_saved($pdo, 'all', -5)) <= 1], [true, true]);

// ---- searches
$st = stats_searches_by_state($pdo, 'all', 60); $fd = stats_searches_by_field($pdo, 'all', 60);
ok('searches by state (all time): California +3, Texas +1, "Any state" +1', [($st['California'] ?? 0) - ($b['state']['California'] ?? 0), ($st['Texas'] ?? 0) - ($b['state']['Texas'] ?? 0), ($st['Any state'] ?? 0) - ($b['state']['Any state'] ?? 0)], [3, 1, 1]);
ok('searches by field (all time): Computer science and IT +3, "Any field" +2', [($fd['Computer science and IT'] ?? 0) - ($b['field']['Computer science and IT'] ?? 0), ($fd['Any field'] ?? 0) - ($b['field']['Any field'] ?? 0)], [3, 2]);
$st30 = stats_searches_by_state($pdo, '30', 60);
ok('30-day period leaves out the 40-day-old Texas search but counts the 3 new California ones', [($st30['Texas'] ?? 0) - ($b['state30']['Texas'] ?? 0), ($st30['California'] ?? 0) - ($b['state30']['California'] ?? 0)], [0, 3]);
ok('search totals by period (+5 all time, +3 in 7 days)', [stats_search_total($pdo, 'all') - $b['total'], stats_search_total($pdo, '7') - $b['total7']], [5, 3]);
ok('results are sorted most first', array_values($st) === (function ($a) { arsort($a); return array_values($a); })($st), true);

// ---- period handling
ok('period accepts only the known values', [stats_period('7'), stats_period('all'), stats_period('abc'), stats_period("1; DROP TABLE users"), stats_period(['x']), stats_period(null), stats_period('30')], ['7', 'all', '30', '30', '30', '30', '30']);
ok('SQL fragment for a period contains only digits', [stats_since('x', 'all'), stats_since('x', '90')], ['1=1', 'x >= (NOW() - INTERVAL 90 DAY)']);

// ---- the real page, signed in as an administrator
$server = proc_open([PHP_BINARY, '-d', 'opcache.enable=0', '-S', "127.0.0.1:$port", '-t', $root], [['file', (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), 'r'], ['file', (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), 'w'], ['file', (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'), 'w']], $pipes, null, array_merge(getenv(), ['PTS_TEST_BASE_URL' => '/']));
register_shutdown_function(function () use ($server, $pdo) { if (is_resource($server)) { proc_terminate($server); } cleanup($pdo); });
for ($i = 0; $i < 50; $i++) { if (@fsockopen('127.0.0.1', $port)) { break; } usleep(100000); }
$jar = sys_get_temp_dir() . '/stats_' . getmypid() . '.txt'; @unlink($jar);
$get = function (string $method, string $path, array $post = []) use ($base, $jar) {
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 30]);
    if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return [$code, $body];
};
[, $lp] = $get('GET', '/login.php'); preg_match('/name="csrf" value="([a-f0-9]+)"/', $lp, $mm);
$get('POST', '/login.php', ['csrf' => $mm[1], 'email' => 'statadmin@stats.invalid', 'password' => 'Stats-Pass-2026']);
[$code, $html] = $get('GET', '/admin/stats.php?period=all');
ok('the page loads for an administrator', $code, 200);
ok('it shows the most-saved scholarships with their numbers', (bool)preg_match('#STATTEST A</a>.*?<strong>5</strong>#s', $html) && (bool)preg_match('#STATTEST B</a>.*?<strong>3</strong>#s', $html), true);
ok('it shows charts for roles, sign-ups, status, states and fields', [substr_count($html, 'class="js-chart"') >= 5], [true]);
ok('every chart has a text version ("Show the numbers")', substr_count($html, 'Show the numbers') >= 5, true);
ok('no email, no person name, no profile name appears', [str_contains($html, '@stats.invalid'), str_contains($html, 'Stat Parent'), str_contains($html, '>Kid<')], [false, false, false]);
[$code, $html] = $get('GET', '/admin/stats.php?period=' . rawurlencode("1' OR '1'='1"));
ok('a tampered period falls back to 30 days and shows no error', [$code, str_contains($html, 'Last 30 days'), (bool)preg_match('/SQLSTATE|Fatal|Warning:/', $html)], [200, true, false]);
[$code, $html] = $get('GET', '/admin/stats.php?period=7');
ok('the period chosen is selected in the form', str_contains($html, '<option value="7" selected>'), true);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
