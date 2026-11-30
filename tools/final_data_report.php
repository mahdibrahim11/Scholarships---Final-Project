<?php
/**
 * Final data report (Iteration 10). Read-only. Answers: "is the dataset ready to hand to the Data Science class, and what does it say?"
 *
 *   php tools/final_data_report.php                      # print to the screen
 *   php tools/final_data_report.php --out=docs/final_data_report.md   # also save as a Markdown file for the repo and slides
 *   php tools/final_data_report.php --target=20          # per-student target (default 20)
 *
 * Sections: 1 load readiness, 2 quality, 3 duplicates, 4 coverage gaps, 5 export round-trip, 6 insights for the presentation.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/quality.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/import/store.php';

$out = null; $target = STUDENT_TARGET;
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--out=')) { $out = substr($a, 6); }
    elseif (str_starts_with($a, '--target=')) { $target = max(1, (int)substr($a, 9)); }
}
$pdo = db(); $md = []; $verdict = [];
function h(string $t): void { global $md; $md[] = "\n## $t\n"; echo "\n== $t ==\n"; }
function line(string $t): void { global $md; $md[] = $t; echo $t . "\n"; }
function check(string $name, bool $ok, string $detail = ''): void { global $verdict; $verdict[] = [$name, $ok]; line('- ' . ($ok ? 'PASS' : 'ATTENTION') . ': ' . $name . ($detail !== '' ? " ($detail)" : '')); }
function table(array $head, array $rows): void { line('| ' . implode(' | ', $head) . ' |'); line('|' . str_repeat('---|', count($head))); foreach ($rows as $r) { line('| ' . implode(' | ', array_map(fn($c) => str_replace('|', '/', (string)$c), $r)) . ' |'); } }

$md[] = '# Final data report'; $md[] = 'Generated ' . date('Y-m-d H:i') . ' by `tools/final_data_report.php`. Counts are active scholarships unless stated.';
echo "Final data report, " . date('Y-m-d H:i') . "\n";

// 1 ---------------------------------------------------------------
h('1. Load readiness');
$staged = (int)$pdo->query("SELECT COUNT(*) FROM import_batches WHERE status = 'staged'")->fetchColumn();
check('No staged batches waiting to be committed or discarded', $staged === 0, "$staged waiting");
$assigned = (int)$pdo->query('SELECT COUNT(*) FROM student_assignments')->fetchColumn();
$prog = student_progress($pdo, $target);
$short = array_filter($prog, fn($r) => $r['total'] < $target);
check("Every assigned student has at least $target active scholarships", !$short, count($prog) - count($short) . " of $assigned students at target");
if ($short) { $sh = array_values($short); table(['Student', 'State', 'Active', 'Short by'], array_map(fn($r) => [$r['first_name'] . ' ' . $r['last_name'], $r['state_code'], $r['total'], $r['short']], array_slice($sh, 0, 12))); if (count($sh) > 12) { line('...and ' . (count($sh) - 12) . ' more (Admin > Coverage report lists everyone, with a CSV download).'); } }
$samples = (int)$pdo->query("SELECT COUNT(*) FROM scholarships WHERE name LIKE 'SAMPLE%' OR discovery_source = 'PERF DATA'")->fetchColumn();
check('No SAMPLE or performance-test rows left in the data', $samples === 0, "$samples found; run sql/004_remove_sample_scholarships.sql or php tools/perf_data.php remove");
$noStudent = (int)$pdo->query("SELECT COUNT(*) FROM scholarships WHERE status='active' AND contributing_student_id IS NULL")->fetchColumn();
check('Every active row credits a contributing student', $noStudent === 0, "$noStudent without");
$rolled = (int)$pdo->query("SELECT COUNT(*) FROM import_batches WHERE status = 'rolled_back'")->fetchColumn();
line("- Info: $rolled batch(es) were rolled back during the project (kept in history for the audit trail).");

// 2 ---------------------------------------------------------------
h('2. Data quality');
$q = quality_summary($pdo);
check('No active scholarship has a deadline that has already passed (unless rolling)', $q['expired'] === 0, $q['expired'] . ' expired');
check('Every active row verified within ' . STALE_VERIFICATION_DAYS . ' days', $q['stale'] === 0, $q['stale'] . ' stale');
check('No required field missing', $q['missing'] === 0, $q['missing'] . ' rows with a gap');
line("- Active: {$q['active']}; fully clean (none of the three problems): {$q['clean']}.");
$gapRows = [];
foreach ($q['missing_by'] as $m) { if ($m['count'] > 0) { $gapRows[] = [$m['label'], $m['count']]; } }
if ($gapRows) { table(['Missing', 'Rows'], $gapRows); }

// 3 ---------------------------------------------------------------
h('3. Duplicates');
$pairs = quality_duplicate_pairs($pdo);
check('No unresolved likely-duplicate pairs among active scholarships', count($pairs) === 0, count($pairs) . ' pairs; resolve on Admin > Providers / Scholarships (archive one, or merge providers)');
foreach (array_slice($pairs, 0, 15) as $p) { line('- #' . $p['a']['id'] . ' ' . ($p['a']['name'] ?? '') . '  <->  #' . $p['b']['id'] . ' ' . ($p['b']['name'] ?? '')); }
$dupUrl = (int)$pdo->query("SELECT COUNT(*) FROM (SELECT active_url_key FROM scholarships WHERE status='active' AND active_url_key IS NOT NULL GROUP BY active_url_key HAVING COUNT(*) > 1) t")->fetchColumn();
check('Official URL is unique among active rows', $dupUrl === 0, "$dupUrl repeated");

// 4 ---------------------------------------------------------------
h('4. Coverage');
$st = coverage_by_state($pdo);
$none = array_filter($st, fn($r) => $r['flag'] === 'none'); $thin = array_filter($st, fn($r) => $r['flag'] === 'thin');
check('Every state has at least one scholarship', !$none, count($none) . ' states with none: ' . implode(', ', array_map(fn($r) => $r['code'], $none)));
line('- ' . count($thin) . ' state(s) are thin (fewer than ' . COVERAGE_THIN_BELOW . '): ' . implode(', ', array_map(fn($r) => $r['code'] . '=' . $r['total'], $thin)));
$th = coverage_by_theme($pdo); $unthemed = coverage_unthemed_national($pdo);
check('Every national scholarship has a theme', $unthemed === 0, "$unthemed without");
$thinThemes = array_filter($th, fn($r) => ($r['total'] ?? 0) === 0);
line('- Themes with no national scholarship: ' . (count($thinThemes) ? count($thinThemes) . ' of ' . count($th) . ' (first few: ' . implode('; ', array_slice(array_map(fn($r) => $r['name'] ?? '?', array_values($thinThemes)), 0, 4)) . '). Admin > Coverage report lists all.' : 'none'));

// 5 ---------------------------------------------------------------
h('5. Export round-trip (what the Data Science class receives)');
$p = export_params(['status' => 'active', 'f' => 1]);
$tmp = tempnam(sys_get_temp_dir(), 'exp'); $fh = fopen($tmp, 'wb'); $n = export_write($pdo, $p, $fh); fclose($fh);
$active = (int)$pdo->query("SELECT COUNT(*) FROM scholarships WHERE status='active'")->fetchColumn();
check('Export has one row per active scholarship', $n === $active, "$n rows vs $active active");
[$headers, $rows] = read_csv_rows($tmp);
$ctx = load_import_context($pdo); $ctx['existing'] = [];
$v = validate_file($rows, $headers, 'Export_Dataset.csv', $ctx);
$c = $v['counts'];
check('Re-reading the export through the import checks gives no errors', $c['error'] === 0, "ready {$c['ready']}, warning {$c['warning']}, duplicate {$c['duplicate']}, error {$c['error']}");
$bytes = filesize($tmp); unlink($tmp);
line("- File size about " . number_format($bytes / 1024) . " KB. Download it from Admin > Export CSV (every download is logged).");

// 6 ---------------------------------------------------------------
h('6. Insights for the presentation');
$f = public_facts($pdo);
line("- **{$f['total']}** active scholarships from **{$f['providers']}** providers; **{$f['national']}** national; state-level data for **{$f['states']}** states.");
line('- Open now (rolling, no deadline, or future deadline): **' . $f['open_now'] . '** (' . ($f['total'] ? round(100 * $f['open_now'] / $f['total']) : 0) . '%). Rolling: ' . $f['rolling'] . '.');
line('- No essay: **' . $f['no_essay'] . '**; no financial-need test: **' . $f['no_need'] . '**; renewable: **' . $f['renewable'] . '**.');
line('- Average maximum award: **' . ($f['avg_award'] === null ? 'n/a' : '$' . number_format($f['avg_award'])) . '**; largest: **' . ($f['max_award'] === null ? 'n/a' : '$' . number_format($f['max_award'])) . '**.');
line('');
line('Award size'); table(['Award', 'Scholarships'], array_map(null, array_keys($f['award_buckets']), array_values($f['award_buckets'])));
line(''); line('School level'); table(['Level', 'Scholarships'], array_map(null, array_keys($f['level']), array_values($f['level'])));
line(''); line('Top states (state-level)'); table(['State', 'Scholarships'], array_map(null, array_keys($f['by_state']), array_values($f['by_state'])));
line(''); line('Fields of study'); table(['Field', 'Scholarships'], array_map(null, array_slice(array_keys($f['by_field']), 0, 10), array_slice(array_values($f['by_field']), 0, 10)));
line(''); line('Categories'); table(['Category', 'Scholarships'], array_map(null, array_slice(array_keys($f['by_category']), 0, 10), array_slice(array_values($f['by_category']), 0, 10)));
line(''); line('Requirements (how many ask for each)'); table(['Requirement', 'Scholarships'], array_map(null, array_keys($f['requirements']), array_values($f['requirements'])));
line(''); line('Deadlines by month, next 12 months'); table(['Month', 'Scholarships'], array_map(null, array_keys($f['deadline_months']), array_values($f['deadline_months'])));

$bad = array_filter($verdict, fn($v) => !$v[1]);
$summary = count($verdict) - count($bad) . ' of ' . count($verdict) . ' readiness checks pass' . ($bad ? '; ' . count($bad) . ' need attention.' : '. Dataset is ready to hand over.');
echo "\n$summary\n"; array_splice($md, 2, 0, ['', "**Result: $summary**"]);
if ($out !== null) { file_put_contents($out, implode("\n", $md) . "\n"); echo "Saved $out\n"; }
exit($bad ? 1 : 0);
