<?php
require_once 'includes/config.php';
$rows  = array_values(getSummaries());
$total = count($rows);
$cnt   = ['pass' => 0, 'fail' => 0, 'incomplete' => 0];
$sg    = [];
foreach ($rows as $s) { $cnt[$s['status']]++; if ($s['complete']) $sg[] = $s['sgpa']; }
$classSgpa = $sg ? round(array_sum($sg) / count($sg), 2) : null;
$pct = fn($n) => $total ? $n / $total * 100 : 0;
$divs = array_unique(array_filter(array_column($rows, 'division')));
sort($divs);
$need = count(getSubjects());

$pageTitle = 'Students';
$activeNav = 'dashboard';
include 'includes/header.php';
?>
<div class="page-head">
  <div><h2>Students</h2><p><?= e(termLabel()) ?> results for <?= $total ?> student<?= $total === 1 ? '' : 's' ?>.</p></div>
  <div class="head-actions">
    <a href="marksheet_pdf.php?all=1" class="btn">All marksheets (PDF)</a>
    <a href="export_csv.php" class="btn">Export CSV</a>
    <a href="add_student.php" class="btn btn-primary">+ Add student</a>
  </div>
</div>

<section class="card pulse" aria-label="Class summary">
  <div>
    <div class="lbl">Result status</div>
    <div class="seg" role="img" aria-label="<?= $cnt['pass'] ?> passed, <?= $cnt['fail'] ?> failed, <?= $cnt['incomplete'] ?> incomplete">
      <i class="s-pass" style="flex:<?= $cnt['pass'] ?>"></i><i class="s-fail" style="flex:<?= $cnt['fail'] ?>"></i><i class="s-inc" style="flex:<?= $cnt['incomplete'] ?>"></i>
    </div>
    <div class="legend">
      <span style="--d:var(--pass)"><b><?= $cnt['pass'] ?></b> passed</span>
      <span style="--d:var(--fail)"><b><?= $cnt['fail'] ?></b> failed</span>
      <span style="--d:var(--warn)"><b><?= $cnt['incomplete'] ?></b> incomplete</span>
    </div>
  </div>
  <div><div class="lbl">Students</div><div class="big"><?= $total ?></div></div>
  <div><div class="lbl">Class SGPA</div><div class="big"><?= $classSgpa !== null ? number_format($classSgpa, 2) : '—' ?></div></div>
  <div><div class="lbl">Pass rate</div><div class="big"><?= ($cnt['pass'] + $cnt['fail']) ? round($cnt['pass'] / ($cnt['pass'] + $cnt['fail']) * 100) . '%' : '—' ?></div></div>
</section>

<div class="card flush">
  <div class="toolbar">
    <label class="search">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
      <input type="search" id="q" style="padding-left: 2.5rem;" placeholder="Search by name, roll number or email" aria-label="Search students">
    </label>
    <div class="filters">
      <button class="pill on" data-filter="all">All<em><?= $total ?></em></button>
      <button class="pill" data-filter="pass">Pass<em><?= $cnt['pass'] ?></em></button>
      <button class="pill" data-filter="fail">Fail<em><?= $cnt['fail'] ?></em></button>
      <button class="pill" data-filter="incomplete">Incomplete<em><?= $cnt['incomplete'] ?></em></button>
    </div>
    <select id="divFilter" style="width:auto" aria-label="Filter by division">
      <option value="">All divisions</option>
      <?php foreach ($divs as $d): ?><option value="<?= e($d) ?>">Division <?= e($d) ?></option><?php endforeach; ?>
    </select>
  </div>

  <div class="table-scroll">
  <table class="data-table" id="studentTable">
    <thead><tr>
      <th data-sort>Student</th><th data-sort>Roll no.</th><th data-sort>Div</th>
      <th data-sort>Marks entered</th><th data-sort>SGPA</th><th data-sort>Rank</th><th>Status</th><th></th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
      <tr><td colspan="8" class="empty">No students yet. <a href="add_student.php">Add the first student</a> to start tracking marks.</td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $s):
        $g = $s['complete'] ? gradeFromSGPA($s['sgpa']) : null; ?>
      <tr class="<?= $s['status'] === 'fail' ? 'row-fail' : '' ?>"
          data-search="<?= e(strtolower($s['name'] . ' ' . $s['roll_no'] . ' ' . $s['email'])) ?>"
          data-status="<?= $s['status'] ?>" data-div="<?= e($s['division']) ?>">
        <td data-v="<?= e($s['name']) ?>">
          <a href="view_student.php?id=<?= $s['id'] ?>" class="who" style="color:inherit;text-decoration:none">
            <?= avatar($s['name']) ?>
            <span><strong><?= e($s['name']) ?></strong><small><?= e($s['email'] ?: 'No email') ?></small></span>
          </a>
        </td>
        <td data-v="<?= e($s['roll_no']) ?>"><code><?= e($s['roll_no']) ?></code></td>
        <td data-v="<?= e($s['division']) ?>"><?= e($s['division'] ?: '—') ?></td>
        <td data-v="<?= $s['entered'] ?>">
          <span class="dots" aria-hidden="true"><?php for ($i = 0; $i < $need; $i++) echo '<i class="' . ($i < $s['entered'] ? 'f' : '') . '"></i>'; ?></span>
          <span class="muted sm tnum"><?= $s['entered'] ?>/<?= $need ?></span>
        </td>
        <td data-v="<?= $s['complete'] ? $s['sgpa'] : -1 ?>">
          <?php if ($g): ?>
            <b class="tnum"><?= number_format($s['sgpa'], 2) ?></b> <span class="chip <?= gradeClass($g['grade']) ?>"><?= e($g['grade']) ?></span>
          <?php else: ?><span class="muted">—</span><?php endif; ?>
        </td>
        <td data-v="<?= $s['rank'] ?? 999 ?>">
          <?php if ($s['rank']): ?><span class="rank r<?= $s['rank'] ?>">#<?= $s['rank'] ?></span><?php else: ?><span class="muted">—</span><?php endif; ?>
        </td>
        <td><span class="badge badge-<?= $s['status'] ?>"><?= ['pass'=>'Pass','fail'=>'Fail','incomplete'=>'Incomplete'][$s['status']] ?></span></td>
        <td><div class="actions">
          <a href="add_result.php?id=<?= $s['id'] ?>" class="btn btn-sm"><?= $s['entered'] ? 'Edit marks' : 'Enter marks' ?></a>
          <a href="edit_student.php?id=<?= $s['id'] ?>" class="btn btn-sm btn-ghost">Edit</a>
          <form method="POST" action="delete_student.php" class="js-delete" data-name="<?= e($s['name']) ?>">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $s['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit" aria-label="Delete <?= e($s['name']) ?>">Delete</button>
          </form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <p id="noMatch" class="empty" hidden>No students match these filters. Clear the search or pick “All”.</p>
</div>
<?php include 'includes/footer.php'; ?>
