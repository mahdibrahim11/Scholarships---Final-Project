<?php
/**
 * Usage statistics for administrators (FR-DASH-03): who uses the site and what they look at.
 * Everything here is an aggregate (counts). No query returns a person's name, email or profile, and the search log
 * holds no user id or IP address, so these numbers cannot be traced back to anyone.
 */

const STATS_PERIODS = ['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months', 'all' => 'All time'];

/** Clean the ?period= value: only a key of STATS_PERIODS is accepted. */
function stats_period($raw): string
{
    return is_string($raw) && array_key_exists($raw, STATS_PERIODS) ? $raw : '30';
}

/** SQL fragment (no user input inside) limiting a timestamp column to the period. */
function stats_since(string $column, string $period): string
{
    return $period === 'all' ? '1=1' : "$column >= (NOW() - INTERVAL " . (int)$period . ' DAY)';
}

/** Accounts by role, counting only active accounts. Roles with no accounts show 0. Includes the inactive count. */
function stats_users_by_role(PDO $pdo): array
{
    $rows = $pdo->query("SELECT r.name AS role, SUM(u.is_active = 1) AS active, SUM(u.is_active = 0) AS inactive
                           FROM roles r LEFT JOIN users u ON u.role_id = r.id
                          WHERE r.name <> 'visitor' GROUP BY r.id, r.name ORDER BY r.id")->fetchAll();
    $out = [];
    foreach ($rows as $r) { $out[role_label((string)$r['role'])] = ['active' => (int)$r['active'], 'inactive' => (int)$r['inactive']]; }
    return $out;
}

/** New accounts per week, oldest first, for the last $weeks weeks (weeks with none show 0). */
function stats_signups_by_week(PDO $pdo, int $weeks = 8): array
{
    $weeks = max(1, min(52, $weeks));
    $st = $pdo->query("SELECT YEARWEEK(created_at, 3) AS yw, COUNT(*) AS n FROM users
                        WHERE created_at >= (CURDATE() - INTERVAL " . ($weeks * 7) . " DAY) AND email <> 'dev-placeholder@localhost.invalid'
                        GROUP BY yw");
    $by = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    $out = [];
    for ($i = $weeks - 1; $i >= 0; $i--) {
        $ts = strtotime("monday this week -$i weeks");
        $out['Week of ' . date('M j', $ts)] = (int)($by[(int)date('oW', $ts)] ?? 0);
    }
    return $out;
}

/** Family activity totals. */
function stats_family_totals(PDO $pdo): array
{
    $one = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
    return [
        'profiles'        => $one('SELECT COUNT(*) FROM student_profiles'),
        'families_active' => $one('SELECT COUNT(DISTINCT p.owner_user_id) FROM student_profiles p'),
        'saved_total'     => $one('SELECT COUNT(*) FROM saved_scholarships'),
        'profiles_saving' => $one('SELECT COUNT(DISTINCT profile_id) FROM saved_scholarships'),
    ];
}

/** Saved items by application status, in the fixed order of APP_STATUSES. */
function stats_saved_by_status(PDO $pdo): array
{
    $by = $pdo->query('SELECT app_status, COUNT(*) FROM saved_scholarships GROUP BY app_status')->fetchAll(PDO::FETCH_KEY_PAIR);
    $out = [];
    foreach (['Interested', 'In Progress', 'Submitted', 'Awarded', 'Not Awarded'] as $s) { $out[$s] = (int)($by[$s] ?? 0); }
    return $out;
}

/** The scholarships saved by the most profiles. Ties are broken by name so the order is stable. */
function stats_most_saved(PDO $pdo, string $period, int $limit = 10): array
{
    $limit = max(1, min(50, $limit));
    // Step 1: count the saves per scholarship (an index-only pass) and keep the top few.
    $top = $pdo->query("SELECT sv.scholarship_id, COUNT(*) AS saves, SUM(sv.app_status IN ('Submitted','Awarded','Not Awarded')) AS applied
                          FROM saved_scholarships sv WHERE " . stats_since('sv.saved_at', $period) . "
                         GROUP BY sv.scholarship_id ORDER BY saves DESC, sv.scholarship_id LIMIT $limit")->fetchAll();
    if (!$top) { return []; }
    // Step 2: look up the names of just those few. (Two small queries are faster than one query that joins everything first.)
    $ids = array_map(fn($r) => (int)$r['scholarship_id'], $top);
    $st = $pdo->prepare('SELECT s.id, s.name, pr.name AS provider, s.state_code, s.status FROM scholarships s JOIN providers pr ON pr.id = s.provider_id WHERE s.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $st->execute($ids);
    $info = [];
    foreach ($st->fetchAll() as $r) { $info[(int)$r['id']] = $r; }
    $out = [];
    foreach ($top as $t) {
        if (!isset($info[(int)$t['scholarship_id']])) { continue; }
        $out[] = $info[(int)$t['scholarship_id']] + ['saves' => (int)$t['saves'], 'applied' => (int)$t['applied']];
    }
    usort($out, fn($a, $b) => [$b['saves'], $a['name'], $a['id']] <=> [$a['saves'], $b['name'], $b['id']]);
    return $out;
}

/**
 * Searches grouped by a column of search_log, most first, with readable names. Groups on the plain code/id column (an
 * index-only scan, fast on hundreds of thousands of rows), then looks up the names of the few groups that are left.
 * $col is one of two fixed column names chosen below, never request input.
 */
function _stats_search_groups(PDO $pdo, string $col, string $period, int $limit, bool $includeAny): array
{
    $limit = max(1, min(60, $limit));
    $lookup = $col === 'state_code' ? ['states', 'code'] : ['fields_of_study', 'id'];
    $anyLabel = $col === 'state_code' ? 'Any state' : 'Any field';
    $rows = $pdo->query("SELECT l.$col AS k, COUNT(*) AS n FROM search_log l WHERE " . stats_since('l.searched_at', $period) . "
                          " . ($includeAny ? '' : "AND l.$col IS NOT NULL") . " GROUP BY l.$col ORDER BY n DESC LIMIT " . ($limit + 20))->fetchAll();
    if (!$rows) { return []; }
    $names = $pdo->query("SELECT {$lookup[1]}, name FROM {$lookup[0]}")->fetchAll(PDO::FETCH_KEY_PAIR);
    $out = [];
    foreach ($rows as $r) {
        $label = $r['k'] === null ? $anyLabel : ($names[$r['k']] ?? (string)$r['k']);
        $out[$label] = ($out[$label] ?? 0) + (int)$r['n'];
    }
    uksort($out, fn($a, $b) => [$out[$b], $a] <=> [$out[$a], $b]);
    return array_slice($out, 0, $limit, true);
}

/** Searches per state (blank = no state chosen, shown as "Any state"), most first. */
function stats_searches_by_state(PDO $pdo, string $period, int $limit = 10, bool $includeAny = true): array
{
    return _stats_search_groups($pdo, 'state_code', $period, $limit, $includeAny);
}

/** Searches per field of study (blank = no field chosen, shown as "Any field"), most first. */
function stats_searches_by_field(PDO $pdo, string $period, int $limit = 10, bool $includeAny = true): array
{
    return _stats_search_groups($pdo, 'field_id', $period, $limit, $includeAny);
}

function stats_search_total(PDO $pdo, string $period): int
{
    return (int)$pdo->query('SELECT COUNT(*) FROM search_log WHERE ' . stats_since('searched_at', $period))->fetchColumn();
}
