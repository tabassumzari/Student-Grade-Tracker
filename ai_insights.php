<?php
require_once 'includes/ml.php';
require_once 'includes/ai_client.php';

$sum = getSummaries();
$sel = (int)($_GET['id'] ?? 0); if (!isset($sum[$sel])) $sel = 0;
$cl = mlClusters(); $reg = mlRegressions(); $subs = getSubjects();
$ctx = $sel ? mlStudentContext($sel) : null;
$subNames = array_column($subs, 'name', 'id');
$tones = ['fail' => '--fail', 'warn' => '--warn', 'pass' => '--pass'];

$pageTitle = 'AI insights';
$activeNav = 'ai';
include 'includes/header.php';
?>
<div class="page-head">
  <div><h2>AI insights</h2><p>Machine learning on your class data. Runs offline; Claude adds written feedback when an API key is set.</p></div>
  <form method="GET" class="head-actions">
    <select name="id" onchange="this.form.submit()" aria-label="Choose a student" style="min-width:230px">
      <option value="">Choose a student…</option>
      <?php foreach ($sum as $s): ?><option value="<?= $s['id'] ?>" <?= $s['id'] === $sel ? 'selected' : '' ?>><?= e($s['roll_no'] . ' · ' . $s['name']) ?></option><?php endforeach; ?>
    </select>
  </form>
</div>
<input type="hidden" id="csrf" value="<?= e(csrf_field() ? $_SESSION['csrf'] : '') ?>">

<?php if ($ctx): $s = $ctx['s']; $p = $ctx['pred']; ?>
<section class="card">
  <div class="hero-id" style="margin-bottom:6px">
    <?= avatar($s['name'], 'lg') ?>
    <div style="flex:1">
      <h3 style="font-size:22px"><?= e($s['name']) ?></h3>
      <p class="muted sm"><code><?= e($s['roll_no']) ?></code> · <?= $s['entered'] ?>/<?= count($subs) ?> subjects entered</p>
    </div>
    <?php if ($ctx['group']): ?><span class="badge badge-<?= $ctx['group']['tone'] === 'warn' ? 'incomplete' : $ctx['group']['tone'] ?>">Group: <?= e($ctx['group']['label']) ?></span><?php endif; ?>
    <a href="view_student.php?id=<?= $sel ?>" class="btn btn-sm">Marksheet</a>
  </div>
</section>

<?php if ($p): ?>
<section class="card">
  <div class="card-title">Projection for subjects not entered yet <small>k-nearest-neighbours · confidence <?= $p['conf'] ?>%</small></div>
  <p class="muted sm" style="margin-bottom:14px">Finds the 3 most similar students on the marks already entered and averages what they scored.</p>
  <div class="insights">
    <?php foreach ($p['pred'] as $j => $m): ?>
      <div class="insight"><small><?= e($subNames[$j]) ?></small><b>≈ <?= $m ?> <?= gradeChip($m) ?></b></div>
    <?php endforeach; ?>
    <?php if ($p['full']): ?>
      <div class="insight"><small>Projected SGPA</small><b><?= number_format($p['sgpa'], 2) ?> · <?= $p['fails'] ? $p['fails'] . ' at risk' : 'no fails' ?></b></div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<div class="grid-2">
  <div class="card">
    <div class="card-title">Cheapest ways to raise SGPA <small>greedy optimiser</small></div>
    <?php if (!$ctx['plan']): ?><p class="muted">Enter marks to see suggestions.</p><?php endif; ?>
    <div class="board">
      <?php foreach ($ctx['plan'] as $x): ?>
        <div style="display:flex;align-items:center;gap:12px;padding:11px 14px;border:1px solid var(--line);border-radius:12px">
          <span class="chip <?= gradeClass($x['to']) ?>"><?= e($x['to']) ?></span>
          <span><strong><?= e($x['subject']) ?></strong><br><small class="muted"><?= $x['marks'] ?> → <?= $x['target'] ?> (+<?= $x['need'] ?> marks)<?= $x['fail'] ? ' · clears a fail' : '' ?></small></span>
          <span class="sc tnum" style="margin-left:auto;font:800 16px var(--display);color:var(--pass)">+<?= number_format($x['gain'], 2) ?><small style="display:block;font:400 11px var(--font);color:var(--muted)">SGPA</small></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card">
    <div class="card-title">Unusual marks <small>outlier detection</small></div>
    <?php if (!$ctx['anoms']): ?><p class="muted">Nothing stands out. Every mark fits this student’s overall pattern and the subject’s difficulty.</p><?php endif; ?>
    <div class="board">
      <?php foreach ($ctx['anoms'] as $a): ?>
        <div style="padding:11px 14px;border:1px solid var(--line);border-radius:12px">
          <strong><?= e($a['subject']) ?>: <?= $a['marks'] ?></strong>
          <span class="muted sm"> · expected ≈ <?= $a['expected'] ?> · <?= $a['z'] > 0 ? 'higher' : 'lower' ?> than usual (z = <?= $a['z'] ?>)</span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<section class="card">
  <div class="card-title">Personal feedback <small><?= aiConfigured() ? 'Claude is connected' : 'offline summary · add an API key for Claude' ?></small></div>
  <button class="btn btn-primary" id="fbBtn" data-id="<?= $sel ?>">Generate feedback</button>
  <div id="fbOut" class="ai-out" hidden></div>
  <?php if (aiConfigured()): ?><p class="muted sm" style="margin-top:10px">Only marks and subject names are sent. Name, roll number and email stay on your server.</p><?php endif; ?>
</section>
<?php else: ?>
<div class="card empty" style="padding:34px">Pick a student above for a projection, a study plan, unusual-mark checks and written feedback. Class-wide models are below.</div>
<?php endif; ?>

<section class="card">
  <div class="card-title">Student groups <small>k-means clustering on all subject marks</small></div>
  <?php if (!$cl): ?><p class="muted">Needs at least 3 students with all subjects entered.</p><?php else: ?>
  <div class="groups">
    <?php foreach ($cl['groups'] as $g): ?>
      <div class="group" style="--tone:var(<?= $tones[$g['tone']] ?>)">
        <div class="gh"><strong><?= e($g['label']) ?></strong><span class="muted sm"><?= count($g['members']) ?> · avg <?= $g['mean'] ?></span></div>
        <?php foreach ($g['members'] as $m): ?>
          <a href="ai_insights.php?id=<?= $m['id'] ?>" class="gm"><?= avatar($m['name']) ?><span><?= e($m['name']) ?></span><b class="tnum"><?= number_format($m['sgpa'], 2) ?></b></a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="muted sm" style="margin-top:14px">Students in the same group have similar strengths and weaknesses across all subjects, not just similar totals. Useful for targeted remedial batches.</p>
  <?php endif; ?>
</section>

<div class="grid-2">
  <section class="card" id="whatif">
    <div class="card-title">What-if predictor <small>linear regression</small></div>
    <?php if (!$reg): ?><p class="muted">Needs at least 4 students with marks in the same subjects.</p><?php else: ?>
    <div class="form-group" style="margin-bottom:14px"><label for="wfSub">If a student scores</label>
      <div style="display:flex;gap:12px;align-items:center">
        <select id="wfSub" style="flex:1"><?php foreach ($subs as $sb): if (isset($reg[$sb['id']])): ?><option value="<?= $sb['id'] ?>"><?= e($sb['name']) ?></option><?php endif; endforeach; ?></select>
        <b id="wfVal" class="tnum" style="font:800 22px var(--display);min-width:36px;text-align:right">70</b>
      </div>
      <input type="range" id="wfMark" min="0" max="100" value="70" style="accent-color:var(--brand)">
    </div>
    <div id="wfOut"></div>
    <script>window.REG = <?= json_encode($reg) ?>; window.SUBN = <?= json_encode($subNames) ?>;</script>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-title">Ask your class data <small>Claude</small></div>
    <div class="chat" id="chatLog" aria-live="polite"><div class="msg bot">Ask about toughest subjects, who is struggling, or how divisions compare.</div></div>
    <div class="suggest"><button type="button">Who needs the most help and why?</button><button type="button">Which subject should we revise as a class?</button></div>
    <form id="askForm" class="chat-form">
      <input type="text" name="q" maxlength="300" placeholder="Ask a question about the class…" autocomplete="off" aria-label="Question">
      <button class="btn btn-primary" type="submit">Ask</button>
    </form>
    <p class="muted sm" style="margin-top:10px">Students are sent as S01, S02… with no names or roll numbers.</p>
  </section>
</div>
<script src="assets/js/ai.js"></script>
<?php include 'includes/footer.php'; ?>
