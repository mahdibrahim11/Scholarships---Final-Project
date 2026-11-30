<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Makes a LARGE fictional dataset so you can check that the site is still fast with real-world volume (NFR-04).
 *   php tools/perf_data.php add [scholarships=20000] [families=3000]     adds scholarships, families, saved items, searches
 *   php tools/perf_data.php remove                                       removes exactly what "add" created
 * Everything is marked: scholarships "PERF DATA", accounts @perf.invalid, search rows grade 98. Use a PRACTICE database,
 * never the one you demo from. It refuses to run unless the database name contains "perf" or "test", or you add --force.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
$pdo = db();
$cmd = $argv[1] ?? '';
$dbName = (string)config('db.name');
if (!in_array($cmd, ['add', 'remove'], true)) { exit("Usage: php tools/perf_data.php add [scholarships] [families] | remove   [--force]\n"); }
if (!preg_match('/perf|test/i', $dbName) && !in_array('--force', $argv, true)) {
    exit("This looks like your real database ('$dbName'). Use a practice database, or add --force if you are sure.\n");
}

if ($cmd === 'remove') {
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec("DELETE FROM users WHERE email LIKE '%@perf.invalid'");
    $n = $pdo->exec("DELETE FROM scholarships WHERE discovery_source = 'PERF DATA'");
    $pdo->exec("DELETE FROM providers WHERE name LIKE 'Perf Provider %'");
    $pdo->exec('DELETE FROM search_log WHERE grade = 98');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    exit("Removed $n generated scholarships and their families and searches.\n");
}

$N = max(100, (int)($argv[2] ?? 20000));
$F = max(10, (int)($argv[3] ?? 3000));
mt_srand(325);
$t0 = microtime(true);
$states = $pdo->query("SELECT code FROM states WHERE code <> 'US'")->fetchAll(PDO::FETCH_COLUMN);
$fields = $pdo->query('SELECT id FROM fields_of_study')->fetchAll(PDO::FETCH_COLUMN);
$cats = $pdo->query('SELECT id FROM categories')->fetchAll(PDO::FETCH_COLUMN);
$themes = $pdo->query('SELECT id FROM national_themes')->fetchAll(PDO::FETCH_COLUMN);
$topics = ['Robotics', 'Nursing', 'Writing', 'Leadership', 'Coding', 'Art', 'Music', 'Farming', 'Community Service', 'Math', 'Biology', 'Business', 'Teaching', 'Engineering', 'Science', 'Journalism', 'Athletics', 'Heritage', 'Veterans', 'STEM'];
$yn = ['Yes', 'No', 'Unknown'];
$bulk = function (string $sql, array $rows) use ($pdo) {
    foreach (array_chunk($rows, 1000) as $chunk) {
        $ph = '(' . implode(',', array_fill(0, count($chunk[0]), '?')) . ')';
        $pdo->prepare($sql . ' ' . implode(',', array_fill(0, count($chunk), $ph)))->execute(array_merge(...array_map('array_values', $chunk)));
    }
};

$pdo->beginTransaction();
// providers: about one per four scholarships
$P = intdiv($N, 4) + 1; $rows = [];
for ($i = 1; $i <= $P; $i++) { $rows[] = ["Perf Provider $i", "perf provider $i"]; }
$bulk('INSERT INTO providers (name, name_key) VALUES', $rows);
$provIds = $pdo->query("SELECT id FROM providers WHERE name LIKE 'Perf Provider %' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);

// scholarships
$rows = [];
for ($i = 1; $i <= $N; $i++) {
    $national = $i % 6 === 0; $topic = $topics[$i % count($topics)];
    $lo = 6 + ($i % 5); $hi = min(12, $lo + 2 + ($i % 4));
    $mode = $i % 11;
    $deadline = match (true) { $mode === 0 => date('Y-m-d', strtotime('-' . (5 + $i % 300) . ' days')), $mode <= 2 => null, default => date('Y-m-d', strtotime('+' . (1 + $i % 400) . ' days')) };
    $award = [250, 500, 1000, 2000, 5000, 10000, 25000][$i % 7];
    $rows[] = ["$topic Award $i for students", $provIds[$i % count($provIds)], "https://perf$i.example.org/apply", "perf$i.example.org/apply", 'PERF DATA',
        $national ? 'US' : $states[$i % count($states)], $national ? 'national' : 'state_local', $hi <= 8 ? 'middle' : ($lo >= 9 ? 'high' : 'both'),
        $award, $i % 4 === 0 ? $award * 2 : $award, $yn[$i % 3], $deadline, $mode === 1 ? 1 : 0, $i % 3 === 0 ? '3.00' : null, $yn[($i + 1) % 3], $yn[($i + 2) % 3], $yn[$i % 3],
        $i % 7 === 0 ? null : date('Y-m-d', strtotime('-' . ($i % 400) . ' days')), $national ? $themes[$i % count($themes)] : null, 'active'];
}
$bulk('INSERT INTO scholarships (name, provider_id, official_url, url_key, discovery_source, state_code, scope, school_level, award_min, award_max, renewable, deadline, is_rolling,
        min_gpa, need_required, essay_required, recommendation_required, verification_date, national_theme_id, status) VALUES', $rows);
$ids = $pdo->query("SELECT id FROM scholarships WHERE discovery_source = 'PERF DATA' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
$g = []; $f = []; $c = [];
foreach ($ids as $k => $sid) {
    $i = $k + 1; $lo = 6 + ($i % 5); $hi = min(12, $lo + 2 + ($i % 4));
    for ($gr = $lo; $gr <= $hi; $gr++) { $g[] = [$sid, $gr]; }
    $f[$sid . '-' . $fields[$i % count($fields)]] = [$sid, $fields[$i % count($fields)]];
    if ($i % 5 === 0) { $f[$sid . '-' . $fields[($i + 3) % count($fields)]] = [$sid, $fields[($i + 3) % count($fields)]]; }
    $c[] = [$sid, $cats[$i % count($cats)]];
}
$bulk('INSERT INTO scholarship_grades (scholarship_id, grade) VALUES', $g);
$bulk('INSERT IGNORE INTO scholarship_fields (scholarship_id, field_id) VALUES', array_values($f));
$bulk('INSERT IGNORE INTO scholarship_categories (scholarship_id, category_id) VALUES', $c);

// families
$hash = password_hash('Perf-Pass-2026', PASSWORD_DEFAULT);
$rows = []; for ($i = 1; $i <= $F; $i++) { $rows[] = [$i % 5 === 0 ? 1 : 2, "family$i@perf.invalid", $hash, "Perf Family $i"]; }   // role 1 = student, 2 = parent
$roleIds = $pdo->query("SELECT name, id FROM roles")->fetchAll(PDO::FETCH_KEY_PAIR);
foreach ($rows as &$r) { $r[0] = $r[0] === 1 ? $roleIds['student'] : $roleIds['parent']; } unset($r);
$bulk('INSERT INTO users (role_id, email, password_hash, display_name) VALUES', $rows);
$uids = $pdo->query("SELECT id, role_id FROM users WHERE email LIKE '%@perf.invalid' ORDER BY id")->fetchAll(PDO::FETCH_KEY_PAIR);
$rows = [];
foreach ($uids as $uid => $role) { $kids = $role == $roleIds['student'] ? 1 : 1 + ($uid % 3); for ($k = 1; $k <= $kids; $k++) { $rows[] = [$uid, "Kid $k", 6 + (($uid + $k) % 7), $states[($uid + $k) % count($states)]]; } }
$bulk('INSERT INTO student_profiles (owner_user_id, display_name, grade, state_code) VALUES', $rows);
$pids = $pdo->query("SELECT p.id FROM student_profiles p JOIN users u ON u.id = p.owner_user_id WHERE u.email LIKE '%@perf.invalid'")->fetchAll(PDO::FETCH_COLUMN);
$rows = []; $seen = [];
foreach ($pids as $pid) {
    for ($k = 0; $k < 8; $k++) {
        $sid = $ids[($pid * 31 + $k * 97 + mt_rand(0, 40)) % count($ids)];
        if (isset($seen["$pid-$sid"])) { continue; }
        $seen["$pid-$sid"] = 1;
        $rows[] = [$pid, $sid, ['Interested', 'In Progress', 'Submitted', 'Awarded', 'Not Awarded'][mt_rand(0, 4)], date('Y-m-d', time() - mt_rand(0, 120) * 86400) . sprintf(' %02d:%02d:00', mt_rand(12, 18), mt_rand(0, 59))];
    }
}
$bulk('INSERT INTO saved_scholarships (profile_id, scholarship_id, app_status, saved_at) VALUES', $rows);
$rows = []; foreach ($pids as $pid) { $rows[] = [$pid, $fields[$pid % count($fields)]]; }
$bulk('INSERT IGNORE INTO profile_interests (profile_id, field_id) VALUES', $rows);

// searches
$rows = []; $S = $F * 40;
for ($i = 0; $i < $S; $i++) { $rows[] = [mt_rand(0, 5) ? $states[mt_rand(0, count($states) - 1)] : null, 98, mt_rand(0, 3) ? $fields[mt_rand(0, count($fields) - 1)] : null, date('Y-m-d', time() - mt_rand(0, 365) * 86400) . sprintf(' %02d:%02d:00', mt_rand(12, 18), mt_rand(0, 59))]; }
$bulk('INSERT INTO search_log (state_code, grade, field_id, searched_at) VALUES', $rows);
$pdo->commit();
printf("Added %d scholarships, %d accounts, %d profiles, %d saved items, %d searches in %.1f s.\n", $N, count($uids), count($pids), count($seen), $S, microtime(true) - $t0);
