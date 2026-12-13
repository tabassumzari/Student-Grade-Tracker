<?php
require_once 'includes/ml.php';

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT * FROM students WHERE id = ?");
$stmt->bind_param('i', $id); $stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
if (!$student) { setFlash('That student no longer exists.', 'error'); header('Location: index.php'); exit; }

$y = termYear(); $sem = termSem();
$q = $db->prepare("
    SELECT sub.id AS subject_id, sub.code, sub.name, sub.credits, r.marks,
           (SELECT ROUND(AVG(r2.marks),1) FROM results r2 WHERE r2.subject_id = sub.id AND r2.exam_year = r.exam_year AND r2.semester = r.semester) AS class_avg
    FROM results r JOIN subjects sub ON sub.id = r.subject_id
    WHERE r.student_id = ? AND r.exam_year = ? AND r.semester = ?
    ORDER BY sub.id");
$q->bind_param('iii', $id, $y, $sem); $q->execute();
$results = $q->get_result()->fetch_all(MYSQLI_ASSOC);

$everyone = getSummaries();
$summary  = $everyone[$id];
$classN   = count(array_filter($everyone, fn($s) => $s['complete']));
$need     = count(getSubjects());
$total    = $summary['sum'];
$maxMarks = count($results) * 100;
$pct      = $maxMarks ? round($total / $maxMarks * 100, 2) : 0;
$sgpa     = calcSGPA($results);
$hasFail  = $summary['fails'] > 0;
$overall  = $results ? gradeFromSGPA($sgpa) : null;
$ringCol  = !$results ? 'var(--brand)' : ($hasFail ? 'var(--fail)' : 'var(--pass)');
$C        = 402.12;
$hist     = getHistory($id);

$best = $worst = null;
foreach ($results as $r) {
    if (!$best  || $r['marks'] > $best['marks'])  $best  = $r;
    if (!$worst || $r['marks'] < $worst['marks']) $worst = $r;
}

$pageTitle = $student['name'] . ' · Marksheet';
$activeNav = 'dashboard';
include 'includes/header.php';
?>
<div class="page-head">
  <div><h2>Marksheet</h2><p>Semester <?= termSem() ?> · <?= termYear() ?></p></div>
  <div class="head-actions">
    <?php if ($results): ?><a href="marksheet_pdf.php?id=<?= $id ?>" class="btn" target="_blank" rel="noopener">Download PDF</a><?php endif; ?>
    <button class="btn" onclick="window.print()">Print</button>
    <a href="edit_student.php?id=<?= $id ?>" class="btn">Edit details</a>
    <a href="add_result.php?id=<?= $id ?>" class="btn btn-primary">Edit marks</a>
  </div>
</div>

<?php if ($results && preg_match('/[^\x00-\x{00FF}]/u', $student['name'])): ?>
<div class="alert no-print" style="background:color-mix(in srgb,var(--warn) 12%,transparent);color:var(--warn);border-color:color-mix(in srgb,var(--warn) 35%,transparent)">
  Heads-up: the PDF can only print Latin letters, so some characters in this name will appear as “?”. Add an English spelling to the name if the PDF is for official use. The web page, print view and CSV are not affected.
</div>
<?php endif; ?>
<section class="card sheet-hero" style="--ring:<?= $ringCol ?>">
  <div class="ring" role="img" aria-label="SGPA <?= $sgpa ?> out of 10">
    <svg viewBox="0 0 148 148"><circle class="trk" cx="74" cy="74" r="64"/>
      <circle class="val" cx="74" cy="74" r="64" stroke-dasharray="<?= $C ?>" stroke-dashoffset="<?= $C ?>" data-offset="<?= round($C * (1 - $sgpa / 10), 2) ?>"/></svg>
    <div class="mid"><b><?= $results ? number_format($sgpa, 2) : '—' ?></b><span>SGPA / 10</span></div>
  </div>
  <div>
    <div class="hero-id">
      <?= avatar($student['name'], 'lg') ?>
      <div>
        <h3><?= e($student['name']) ?></h3>
        <p class="muted sm"><code><?= e($student['roll_no']) ?></code>
          <?= $student['division'] ? ' · Division ' . e($student['division']) : '' ?>
          <?= $student['email'] ? ' · ' . e($student['email']) : '' ?></p>
      </div>
    </div>
    <?php if ($results): ?>
    <div class="facts">
      <div>Total<b class="tnum"><?= $total ?>/<?= $maxMarks ?></b></div>
      <div>Percentage<b class="tnum"><?= $pct ?>%</b></div>
      <div>Grade<b><?= $overall ? e($overall['grade']) . ' · ' . e($overall['label']) : '—' ?></b></div>
      <div>Class rank<b><?= $summary['rank'] ? ordinal($summary['rank']) . ' of ' . $classN : '—' ?></b></div>
      <?php if ($hist['cgpa'] !== null): ?><div>CGPA<b class="tnum"><?= number_format($hist['cgpa'], 2) ?></b></div><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <?php if ($results && $summary['complete']): ?>
    <div class="stamp <?= $hasFail ? 'fail' : 'pass' ?>"><?= $hasFail ? 'FAIL' : 'PASS' ?></div>
  <?php elseif ($results): ?>
    <span class="badge badge-incomplete"><?= count($results) ?>/<?= $need ?> subjects entered</span>
  <?php endif; ?>
</section>

<?php $ai = mlStudentContext($id); $pr = $ai['pred'] ?? null; ?>
<div class="card" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
  <strong style="font-family:var(--display)">AI snapshot</strong>
  <?php if ($ai['group']): ?><span class="badge badge-<?= $ai['group']['tone'] === 'warn' ? 'incomplete' : $ai['group']['tone'] ?>"><?= e($ai['group']['label']) ?></span><?php endif; ?>
  <?php if ($pr && $pr['full']): ?><span class="sm">Projected SGPA <b><?= number_format($pr['sgpa'], 2) ?></b><?= $pr['fails'] ? ' · <span class="text-fail" style="color:var(--fail)">' . $pr['fails'] . ' subject(s) at risk</span>' : '' ?></span><?php endif; ?>
  <?php if ($ai['anoms']): ?><span class="sm" style="color:var(--warn)"><?= count($ai['anoms']) ?> unusual mark<?= count($ai['anoms']) > 1 ? 's' : '' ?></span><?php endif; ?>
  <a href="ai_insights.php?id=<?= $id ?>" class="btn btn-sm no-print" style="margin-left:auto">Open insights</a>
</div>
<?php if ($results): ?>
<div class="card flush">
  <div class="table-scroll">
  <table class="data-table">
    <thead><tr><th>Code</th><th>Subject</th><th>Credits</th><th>Marks</th><th>Grade</th><th>Points</th><th style="min-width:200px">Marks vs class average <span class="muted">(line)</span></th></tr></thead>
    <tbody>
    <?php foreach ($results as $r):
        $m = (int)$r['marks']; $g = getGrade($m); ?>
      <tr class="<?= $m < PASS_MARK ? 'row-fail' : '' ?>">
        <td><code><?= e($r['code']) ?></code></td>
        <td><?= e($r['name']) ?></td>
        <td class="tnum"><?= (int)$r['credits'] ?></td>
        <td class="tnum"><b><?= $m ?></b></td>
        <td><span class="chip <?= gradeClass($g['grade']) ?>"><?= e($g['grade']) ?></span></td>
        <td class="tnum"><?= $g['point'] ?></td>
        <td>
          <div class="bar" style="--c:var(<?= '--c-' . substr(gradeClass($g['grade']), 2) ?>)"><b data-w="<?= $m ?>"></b><u style="left:<?= (float)$r['class_avg'] ?>%" title="Class average <?= $r['class_avg'] ?>"></u></div>
          <span class="muted sm">Class avg <?= $r['class_avg'] ?> <?= $m >= $r['class_avg'] ? '· +' : '· ' ?><?= round($m - $r['class_avg'], 1) ?></span>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<?php if ($hasFail): ?>
  <div class="alert" role="alert">Below the pass mark of <?= PASS_MARK ?> in <?= $summary['fails'] ?> subject<?= $summary['fails'] > 1 ? 's' : '' ?>. Overall result: <strong>FAIL</strong>.</div>
<?php endif; ?>

<div class="card">
  <div class="card-title">Highlights</div>
  <div class="insights">
    <div class="insight"><small>Strongest subject</small><b><?= e($best['name']) ?> · <?= (int)$best['marks'] ?></b></div>
    <div class="insight"><small>Needs most work</small><b><?= e($worst['name']) ?> · <?= (int)$worst['marks'] ?></b></div>
    <div class="insight"><small>Credits earned</small><b><?= array_sum(array_map(fn($r) => $r['marks'] >= PASS_MARK ? (int)$r['credits'] : 0, $results)) ?> of <?= array_sum(array_column($results, 'credits')) ?></b></div>
  </div>
</div>

<?php if (count($hist['terms']) > 0): ?>
<div class="card">
  <div class="card-title">Semester history <small><?= $hist['cgpa'] !== null ? 'CGPA ' . number_format($hist['cgpa'], 2) . ' across complete semesters' : 'CGPA appears once a semester is complete' ?></small></div>
  <div class="board">
  <?php foreach (array_reverse($hist['terms']) as $t): $cur = $t['year'] === termYear() && $t['sem'] === termSem(); ?>
    <div style="display:flex;align-items:center;gap:14px;padding:11px 14px;border:1px solid <?= $cur ? 'var(--brand)' : 'var(--line)' ?>;border-radius:12px">
      <div style="min-width:104px"><strong>Sem <?= $t['sem'] ?></strong> <span class="muted sm"><?= $t['year'] ?></span></div>
      <div class="bar" style="flex:1;--c:var(<?= $t['fails'] ? '--fail' : '--pass' ?>)"><b data-w="<?= min(100, $t['sgpa'] * 10) ?>"></b></div>
      <span class="tnum" style="min-width:150px;text-align:right"><b><?= $t['complete'] ? number_format($t['sgpa'], 2) : '—' ?></b>
        <small class="muted"><?= $t['complete'] ? ($t['fails'] ? ' · ' . $t['fails'] . ' failed' : ' · pass') : ' · ' . $t['n'] . '/' . $t['total'] . ' entered' ?></small></span>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="card no-print">
  <div class="card-title">SPPU grading scale <small>SGPA = Σ(grade point × credits) ÷ Σ credits</small></div>
  <div class="scale">
    <?php foreach ([['O','90–100',10],['A+','80–89',9],['A','70–79',8],['B+','60–69',7],['B','50–59',6],['C','40–49',5],['F','Below 40',0]] as [$gl,$rg,$pt]): ?>
      <div><span class="chip <?= gradeClass($gl) ?>"><?= $gl ?></span><span><?= $rg ?></span><?= $pt ?> pts</div>
    <?php endforeach; ?>
  </div>
</div>
<?php else: ?>
<div class="card empty" style="padding:48px">
  <h3 style="margin-bottom:6px;color:var(--ink)">No marks yet</h3>
  <p style="margin-bottom:18px">Enter the <?= $need ?> subject marks to see SGPA, grade and class rank.</p>
  <a href="add_result.php?id=<?= $id ?>" class="btn btn-primary">Enter marks</a>
</div>
<?php endif; ?>
<?php include 'includes/footer.php'; ?>
