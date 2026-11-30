<?php
/** FR-DASH-03: usage statistics. Users by role, most-saved scholarships, most-searched states and fields. Administrators and Super-admins. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/stats.php';
require_once __DIR__ . '/../includes/profiles.php';
require_once __DIR__ . '/../includes/ui.php';
require_role([ROLE_ADMIN, ROLE_SUPER_ADMIN]);

$pdo = db();
$period = stats_period($_GET['period'] ?? '30');
$roles = stats_users_by_role($pdo);
$fam = stats_family_totals($pdo);
$byStatus = stats_saved_by_status($pdo);
$saved = stats_most_saved($pdo, $period, 10);
$byState = stats_searches_by_state($pdo, $period, 10);
$byField = stats_searches_by_field($pdo, $period, 10);
$searches = stats_search_total($pdo, $period);
$signups = stats_signups_by_week($pdo, 8);
$activeAccounts = array_sum(array_column($roles, 'active'));
$pageTitle = 'Usage statistics';
$extraScripts = chart_scripts();
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
  <div><h1 class="mb-1">Usage statistics</h1>
    <p class="text-muted mb-0">Counts only. Nothing here names a person, and searches are logged without a user or an address.</p></div>
  <form method="get" class="no-print d-flex align-items-end gap-2">
    <div><label class="form-label mb-0" for="period">Period</label>
      <select class="form-select" id="period" name="period"><?php foreach (STATS_PERIODS as $k => $label): ?><option value="<?= e((string)$k) ?>"<?= (string)$k === $period ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-primary" type="submit">Update</button>
  </form>
</div>

<div class="row g-3 mb-4">
  <?= stat_card((string)$activeAccounts, 'Active accounts', 'All roles') ?>
  <?= stat_card((string)$fam['profiles'], 'Child and student profiles', $fam['families_active'] . ' accounts have one') ?>
  <?= stat_card((string)$fam['saved_total'], 'Saved scholarships', $fam['profiles_saving'] . ' profiles have saved something') ?>
  <?= stat_card(number_format($searches), 'Searches', STATS_PERIODS[$period]) ?>
</div>

<div class="row g-3">
  <?= chart_block('c-roles', 'Active accounts by role', 'bar', array_map(fn($r) => $r['active'], $roles), 'accounts') ?>
  <?= chart_block('c-signups', 'New accounts per week (last 8 weeks)', 'line', $signups, 'accounts') ?>
  <?= chart_block('c-status', 'Saved scholarships by application status', 'doughnut', $byStatus, 'saved items') ?>
  <?= chart_block('c-sstate', 'Most searched states: ' . STATS_PERIODS[$period], 'hbar', $byState, 'searches') ?>
  <?= chart_block('c-sfield', 'Most searched fields: ' . STATS_PERIODS[$period], 'hbar', $byField, 'searches', 'col-12') ?>
</div>

<h2 class="h4 mt-4">Most saved scholarships: <?= e(STATS_PERIODS[$period]) ?></h2>
<?php if (!$saved): ?>
  <div class="empty-state">Nothing was saved in this period.</div>
<?php else: ?>
<div class="table-responsive" tabindex="0"><table class="table align-middle" id="most-saved">
  <caption class="visually-hidden">Scholarships saved by the most profiles</caption>
  <thead><tr><th scope="col">#</th><th scope="col">Scholarship</th><th scope="col">Provider</th><th scope="col" class="text-end">Saved by</th><th scope="col" class="text-end">Applied</th></tr></thead>
  <tbody>
  <?php foreach ($saved as $i => $r): ?>
    <tr>
      <td><?= $i + 1 ?></td>
      <td><a href="<?= e(url('admin/scholarships/view.php?id=' . (int)$r['id'])) ?>"><?= e($r['name']) ?></a><?= $r['status'] !== 'active' ? ' <span class="badge text-bg-secondary">Archived</span>' : '' ?></td>
      <td><?= e($r['provider']) ?></td>
      <td class="text-end"><strong><?= (int)$r['saves'] ?></strong></td>
      <td class="text-end"><?= (int)$r['applied'] ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
<p class="text-muted small">"Applied" means the family marked it Submitted, Awarded or Not Awarded.</p>
<?php endif; ?>

<h2 class="h4 mt-4">Accounts by role</h2>
<div class="table-responsive" tabindex="0"><table class="table align-middle w-auto">
  <caption class="visually-hidden">Accounts by role</caption>
  <thead><tr><th scope="col">Role</th><th scope="col" class="text-end">Active</th><th scope="col" class="text-end">Switched off</th></tr></thead>
  <tbody><?php foreach ($roles as $label => $r): ?><tr><th scope="row" class="fw-normal"><?= e($label) ?></th><td class="text-end"><?= $r['active'] ?></td><td class="text-end"><?= $r['inactive'] ?></td></tr><?php endforeach; ?></tbody>
</table></div>
<?php require __DIR__ . '/../includes/footer.php';
