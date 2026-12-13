<?php
require_once 'includes/config.php';

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT * FROM students WHERE id = ?");
$stmt->bind_param('i', $id); $stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
if (!$student) { setFlash('That student no longer exists.', 'error'); header('Location: index.php'); exit; }

$subjects = getSubjects();
$y = termYear(); $sem = termSem();
$existing = [];
$q = $db->prepare("SELECT subject_id, marks FROM results WHERE student_id = ? AND exam_year = ? AND semester = ?");
$q->bind_param('iii', $id, $y, $sem); $q->execute();
foreach ($q->get_result() as $r) $existing[(int)$r['subject_id']] = (int)$r['marks'];

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $errors[] = 'Your session expired. Please save again.';
    $input = [];
    foreach ($subjects as $sub) {
        $val = trim((string)($_POST['marks_' . $sub['id']] ?? ''));
        if ($val === '' || !ctype_digit($val) || (int)$val > 100) {
            $errors[] = 'Enter whole-number marks between 0 and 100 for <strong>' . e($sub['name']) . '</strong>.';
        } else {
            $input[(int)$sub['id']] = (int)$val;
        }
    }
    if (!$errors) {
        $db->begin_transaction();
        $up = $db->prepare("INSERT INTO results (student_id, subject_id, marks, exam_year, semester) VALUES (?, ?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE marks = VALUES(marks)");
        $ok = true;
        foreach ($input as $sid => $m) {
            $up->bind_param('iiiii', $id, $sid, $m, $y, $sem);
            if (!$up->execute()) { $ok = false; break; }
        }
        if ($ok) {
            $db->commit();
            setFlash('Marks saved for <strong>' . e($student['name']) . '</strong>.');
            header("Location: view_student.php?id=$id"); exit;
        }
        $db->rollback();
        $errors[] = 'Could not save marks. Nothing was changed; try again.';
    }
    $existing = $input + $existing;
}

$pageTitle = 'Marks · ' . $student['name'];
$activeNav = 'dashboard';
include 'includes/header.php';
?>
<div class="page-head">
  <div class="hero-id" style="margin:0">
    <?= avatar($student['name'], 'lg') ?>
    <div><h2 style="font-size:26px"><?= e($student['name']) ?></h2><p><code><?= e($student['roll_no']) ?></code><?= $student['division'] ? ' · Division ' . e($student['division']) : '' ?></p></div>
  </div>
  <div class="head-actions"><a href="index.php" class="btn">Back to students</a></div>
</div>

<?php if ($errors): ?>
  <div class="alert" role="alert"><?php foreach ($errors as $err): ?><div><?= $err ?></div><?php endforeach; ?></div>
<?php endif; ?>

<form method="POST" action="add_result.php?id=<?= $id ?>" class="entry">
  <?= csrf_field() ?>
  <div class="card">
    <div class="card-title">Semester <?= termSem() ?> marks <small>Out of 100 · press Enter to move to the next subject</small></div>
    <?php foreach ($subjects as $sub): $sid = (int)$sub['id']; $prev = $existing[$sid] ?? ''; ?>
      <div class="mark-row">
        <div><strong><?= e($sub['name']) ?></strong><small><?= e($sub['code']) ?> · <?= (int)$sub['credits'] ?> credits</small></div>
        <input type="number" name="marks_<?= $sid ?>" id="m<?= $sid ?>" min="0" max="100" step="1" inputmode="numeric"
               value="<?= $prev === '' ? '' : (int)$prev ?>" placeholder="—" required aria-label="Marks for <?= e($sub['name']) ?>">
        <div id="grade_<?= $sid ?>"><span class="muted">—</span></div>
      </div>
    <?php endforeach; ?>
    <div class="form-actions" style="margin-top:20px">
      <button type="submit" class="btn btn-primary">Save marks</button>
      <button type="button" class="btn" id="clearBtn">Clear all</button>
      <a href="view_student.php?id=<?= $id ?>" class="btn btn-ghost">Cancel</a>
    </div>
  </div>

  <aside class="card live" aria-live="polite">
    <div class="ring">
      <svg viewBox="0 0 148 148"><circle class="trk" cx="74" cy="74" r="64"/><circle class="val" id="liveRing" cx="74" cy="74" r="64" stroke-dasharray="402.12" stroke-dashoffset="402.12"/></svg>
      <div class="mid"><b id="liveSGPA">—</b><span>SGPA / 10</span></div>
    </div>
    <div class="state" id="liveState"></div>
    <ul>
      <li>Subjects filled <b id="liveFilled">0</b></li>
      <li>Average <b id="liveAvg">—</b></li>
      <li>Pass mark <b><?= PASS_MARK ?></b></li>
    </ul>
  </aside>
</form>

<script>const PASS_MARK = <?= PASS_MARK ?>;</script>
<script src="assets/js/marks.js"></script>
<script>initMarks(<?= json_encode(array_map(fn($s) => ['id' => (int)$s['id'], 'credits' => (int)$s['credits']], $subjects)) ?>);</script>
<?php include 'includes/footer.php'; ?>
