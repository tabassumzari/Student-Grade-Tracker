<?php
require_once 'includes/config.php';
$db = getDB();
$all = getSummaries();
$complete = array_filter($all, fn($s) => $s['complete']);
$pass = count(array_filter($complete, fn($s) => $s['status'] === 'pass'));
$fail = count($complete) - $pass;
$passRate = $complete ? round($pass / count($complete) * 100) : 0;
$classSgpa = $complete ? round(array_sum(array_column($complete, 'sgpa')) / count($complete), 2) : null;

// Subject stats
$y = termYear(); $sem = termSem();
$st = $db->prepare("SELECT sub.id, sub.name, sub.code, ROUND(AVG(r.marks),1) avg_m, MIN(r.marks) min_m, MAX(r.marks) max_m,
    COUNT(r.id) n, SUM(r.marks < ?) fails
    FROM subjects sub LEFT JOIN results r ON r.subject_id = sub.id AND r.exam_year = ? AND r.semester = ?
    GROUP BY sub.id, sub.name, sub.code ORDER BY sub.id");
$pm = PASS_MARK;
$st->bind_param('iii', $pm, $y, $sem); $st->execute();
$subs = array_filter($st->get_result()->fetch_all(MYSQLI_ASSOC), fn($s) => $s['n'] > 0);
$hardest = $subs ? array_reduce($subs, fn($c, $s) => !$c || $s['avg_m'] < $c['avg_m'] ? $s : $c) : null;
$easiest = $subs ? array_reduce($subs, fn($c, $s) => !$c || $s['avg_m'] > $c['avg_m'] ? $s : $c) : null;

// Grade distribution
$keys = ['O','A+','A','B+','B','C','F'];
$dist = array_fill_keys($keys, 0);
$gr = $db->prepare("SELECT marks FROM results WHERE exam_year = ? AND semester = ?");
$gr->bind_param('ii', $y, $sem); $gr->execute();
foreach ($gr->get_result() as $r) $dist[getGrade((int)$r['marks'])['grade']]++;
$totalG = array_sum($dist);
$colors = ['O'=>'--c-o','A+'=>'--c-aplus','A'=>'--c-a','B+'=>'--c-bplus','B'=>'--c-b','C'=>'--c-c','F'=>'--c-f'];
$stops = []; $acc = 0;
foreach ($keys as $k) {
    if (!$totalG || !$dist[$k]) continue;
    $from = $acc; $acc += $dist[$k] / $totalG * 100;
    $stops[] = "var({$colors[$k]}) {$from}% {$acc}%";
}
$grad = $stops ? 'conic-gradient(' . implode(',', $stops) . ')' : 'var(--line)';

// SGPA histogram
$bins = ['<5' => 0, '5–6' => 0, '6–7' => 0, '7–8' => 0, '8–9' => 0, '9–10' => 0];
foreach ($complete as $s) {
    $v = $s['sgpa'];
    $bins[$v < 5 ? '<5' : ($v < 6 ? '5–6' : ($v < 7 ? '6–7' : ($v < 8 ? '7–8' : ($v < 9 ? '8–9' : '9–10'))))]++;
}
$maxBin = max(1, max($bins));

// Division comparison
$byDiv = [];
foreach ($complete as $s) { $d = $s['division'] ?: 'None'; $byDiv[$d][] = $s['sgpa']; }
ksort($byDiv);

$rank = $complete; uasort($rank, fn($a, $b) => $a['rank'] <=> $b['rank']);
$top  = array_slice($rank, 0, 5, true);
$risk = array_filter($all, fn($s) => $s['status'] === 'fail');

$pageTitle = 'Analytics';
$activeNav = 'analytics';
include 'includes/header.php';
?>
<div class="page-head"><div><h2>Class analytics</h2><p>Semester <?= termSem() ?> · <?= termYear() ?> · based on <?= count($complete) ?> complete result<?= count($complete) === 1 ? '' : 's' ?></p></div></div>

<?php if (!$totalG): ?>
  <div class="card empty" style="padding:48px">No marks entered yet. <a href="index.php">Open a student</a> and enter marks to see analytics.</div>
<?php else: ?>
<section class="card pulse">
  <div><div class="lbl">Pass rate</div><div class="big"><?= $passRate ?>%</div>
    <div class="seg"><i class="s-pass" style="flex:<?= $pass ?>"></i><i class="s-fail" style="flex:<?= $fail ?>"></i></div>
    <div class="legend"><span style="--d:var(--pass)"><b><?= $pass ?></b> passed</span><span style="--d:var(--fail)"><b><?= $fail ?></b> failed</span></div></div>
  <div><div class="lbl">Class SGPA</div><div class="big"><?= $classSgpa !== null ? number_format($classSgpa, 2) : '—' ?></div></div>
  <div><div class="lbl">Easiest subject</div><div class="big" style="font-size:18px;margin-top:10px"><?= $easiest ? e($easiest['name']) : '—' ?></div><div class="muted sm"><?= $easiest ? 'avg ' . $easiest['avg_m'] : '' ?></div></div>
  <div><div class="lbl">Toughest subject</div><div class="big" style="font-size:18px;margin-top:10px"><?= $hardest ? e($hardest['name']) : '—' ?></div><div class="muted sm"><?= $hardest ? 'avg ' . $hardest['avg_m'] : '' ?></div></div>
</section>

<div class="grid-2">
  <div class="card">
    <div class="card-title">Subject averages <small>min · max · fails</small></div>
    <?php foreach ($subs as $s): $c = $s['avg_m'] >= 60 ? '--c-o' : ($s['avg_m'] >= 40 ? '--c-b' : '--c-f'); ?>
      <div class="sub-row">
        <div class="top"><span><?= e($s['name']) ?></span><b class="tnum"><?= $s['avg_m'] ?></b></div>
        <div class="bar" style="--c:var(<?= $c ?>)"><b data-w="<?= min(100, (float)$s['avg_m']) ?>"></b></div>
        <div class="meta"><?= $s['min_m'] ?> · <?= $s['max_m'] ?> · <?= (int)$s['fails'] ?> below <?= PASS_MARK ?> · <?= $s['n'] ?> students</div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <div class="card-title">Grade distribution <small>all subjects</small></div>
    <div class="donut-wrap">
      <div class="donut" style="--grad:<?= $grad ?>"><b><?= $totalG ?></b><span>grades</span></div>
      <div class="dlist">
        <?php foreach ($keys as $k): ?>
          <div><span class="chip <?= gradeClass($k) ?>"><?= $k ?></span><span class="n tnum"><?= $dist[$k] ?> · <?= $totalG ? round($dist[$k] / $totalG * 100) : 0 ?>%</span></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-title">SGPA spread <small>students per band</small></div>
    <div class="hist">
      <?php foreach ($bins as $label => $n): ?>
        <div><b><?= $n ?></b><i style="height:<?= round($n / $maxBin * 100) ?>%;<?= $label === '<5' ? 'background:var(--fail)' : '' ?>"></i><?= $label ?></div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card">
    <div class="card-title">Division comparison <small>average SGPA</small></div>
    <?php foreach ($byDiv as $d => $list): $av = round(array_sum($list) / count($list), 2); ?>
      <div class="sub-row">
        <div class="top"><span>Division <?= e($d) ?> <span class="muted sm">· <?= count($list) ?> student<?= count($list) > 1 ? 's' : '' ?></span></span><b class="tnum"><?= number_format($av, 2) ?></b></div>
        <div class="bar" style="--c:var(--brand)"><b data-w="<?= $av * 10 ?>"></b></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-title">Top performers</div>
    <div class="board">
      <?php foreach ($top as $s): ?>
        <a href="view_student.php?id=<?= $s['id'] ?>">
          <span class="rk rank r<?= $s['rank'] ?>">#<?= $s['rank'] ?></span><?= avatar($s['name']) ?>
          <span><strong><?= e($s['name']) ?></strong><br><small class="muted"><?= e($s['roll_no']) ?></small></span>
          <span class="sc tnum"><?= number_format($s['sgpa'], 2) ?><small><?= $s['avg'] ?>% avg</small></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card">
    <div class="card-title">Needs attention <small>failed one or more subjects</small></div>
    <?php if (!$risk): ?><p class="muted">Nobody has failed a subject. 🎉</p><?php else: ?>
    <div class="board">
      <?php foreach ($risk as $s): ?>
        <a href="view_student.php?id=<?= $s['id'] ?>">
          <?= avatar($s['name']) ?>
          <span><strong><?= e($s['name']) ?></strong><br><small class="muted"><?= e($s['roll_no']) ?></small></span>
          <span class="sc" style="color:var(--fail)"><?= $s['fails'] ?><small>subject<?= $s['fails'] > 1 ? 's' : '' ?> failed</small></span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once 'includes/ml.php'; $reg = mlRegressions(); $subsAll = getSubjects(); if ($reg): ?>
<div class="card">
  <div class="card-title">How subjects move together <small>Pearson correlation · <a href="ai_insights.php">Try the what-if predictor</a></small></div>
  <div class="table-scroll"><table class="heat">
    <tr><th></th><?php foreach ($subsAll as $b): ?><th><?= e($b['code']) ?></th><?php endforeach; ?></tr>
    <?php foreach ($subsAll as $a): ?><tr><th style="text-align:right"><?= e($a['code']) ?></th>
      <?php foreach ($subsAll as $b): $r = $a['id'] === $b['id'] ? 1.0 : ($reg[$a['id']][$b['id']]['r'] ?? null); ?>
        <?php if ($r === null): ?><td class="muted">·</td><?php else: $c = $r >= 0 ? '--brand' : '--fail'; ?>
        <td style="background:color-mix(in srgb,var(<?= $c ?>) <?= round(abs($r) * 70) ?>%,transparent);color:<?= abs($r) > .6 ? '#fff' : 'var(--ink)' ?>" title="<?= e($a['name'] . ' vs ' . $b['name']) ?>"><?= number_format($r, 2) ?></td><?php endif; ?>
      <?php endforeach; ?></tr><?php endforeach; ?>
  </table></div>
  <p class="muted sm" style="margin-top:12px">Close to 1 means students who do well in one subject tend to do well in the other. Near 0 means no link.</p>
</div>
<?php endif; ?>
<?php endif; ?>
<?php include 'includes/footer.php'; ?>
