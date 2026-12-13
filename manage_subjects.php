<?php
require_once 'includes/config.php';
require_admin();
$db = getDB(); $errors = []; $old = ['code' => '', 'name' => '', 'credits' => '4', 'semester' => (string)termSem()];

/** True if another subject in this semester already uses the code. Reads the result fully so the connection stays usable. */
function codeTaken(mysqli $db, string $code, int $sem, int $exceptId = 0): bool {
    $st = $db->prepare("SELECT 1 FROM subjects WHERE code = ? AND semester = ? AND id <> ?");
    $st->bind_param('sii', $code, $sem, $exceptId); $st->execute();
    $n = $st->get_result()->num_rows; $st->close();
    return $n > 0;
}
function validSubject(array $d): array {
    $e = [];
    if (!preg_match('/^[A-Za-z0-9._-]{2,15}$/', $d['code'])) $e[] = 'Code: 2–15 letters, numbers, dot, dash or underscore (e.g. CS501).';
    if ($d['name'] === '' || mb_strlen($d['name']) > 100) $e[] = 'Enter a subject name (up to 100 characters).';
    if ($d['credits'] < 1 || $d['credits'] > 10) $e[] = 'Credits must be between 1 and 10.';
    if ($d['semester'] < 1 || $d['semester'] > 8) $e[] = 'Semester must be between 1 and 8.';
    return $e;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $d = ['code' => trim($_POST['code'] ?? ''), 'name' => trim($_POST['name'] ?? ''),
          'credits' => (int)($_POST['credits'] ?? 0), 'semester' => (int)($_POST['semester'] ?? 0)];
    if (!csrf_ok()) $errors[] = 'Your session expired. Please try again.';
    elseif ($act === 'add') {
        $old = array_map('strval', $d); $errors = validSubject($d);
        if (!$errors && codeTaken($db, $d['code'], $d['semester'])) $errors[] = 'That code already exists in semester ' . $d['semester'] . '.';
        if (!$errors) {
            $st = $db->prepare("INSERT INTO subjects (code, name, credits, semester) VALUES (?,?,?,?)");
            $st->bind_param('ssii', $d['code'], $d['name'], $d['credits'], $d['semester']); $st->execute();
            setFlash('Added <strong>' . e($d['name']) . '</strong> to semester ' . $d['semester'] . '.'); header('Location: manage_subjects.php'); exit;
        }
    } elseif ($act === 'save') {
        $id = (int)($_POST['id'] ?? 0); $errors = validSubject($d);
        if (!$errors && codeTaken($db, $d['code'], $d['semester'], $id)) $errors[] = 'Another subject in semester ' . $d['semester'] . ' already uses that code.';
        if (!$errors) {
            $st = $db->prepare("UPDATE subjects SET code=?, name=?, credits=?, semester=? WHERE id=?");
            $st->bind_param('ssiii', $d['code'], $d['name'], $d['credits'], $d['semester'], $id); $st->execute();
            setFlash('Subject updated. Saved marks keep their grades and SGPA is recalculated with the new credits.'); header('Location: manage_subjects.php'); exit;
        }
    } elseif ($act === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $db->query("DELETE FROM subjects WHERE id = $id"); setFlash('Subject and its marks removed.'); header('Location: manage_subjects.php'); exit;
    }
}
$rows = $db->query("SELECT s.*, (SELECT COUNT(*) FROM results r WHERE r.subject_id = s.id) AS marks_n FROM subjects s ORDER BY semester, id")->fetch_all(MYSQLI_ASSOC);
$bySem = []; foreach ($rows as $r) $bySem[(int)$r['semester']][] = $r;
ksort($bySem);
$pageTitle = 'Subjects'; $activeNav = 'subjects';
include 'includes/header.php';
?>
<div class="page-head"><div><h2>Subjects</h2><p>Each semester has its own subject list. Credits drive SGPA and CGPA.</p></div></div>
<?php if ($errors): ?><div class="alert" role="alert"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div><?php endif; ?>

<?php foreach ($bySem as $sem => $list): ?>
<div class="card flush"><div class="toolbar" style="justify-content:space-between"><strong style="font-family:var(--display);font-size:17px">Semester <?= $sem ?></strong><span class="muted sm"><?= count($list) ?> subjects · <?= array_sum(array_column($list, 'credits')) ?> credits</span></div>
<div class="table-scroll"><table class="data-table"><thead><tr><th>Code</th><th>Name</th><th>Credits</th><th>Sem</th><th>Marks saved</th><th></th></tr></thead><tbody>
<?php foreach ($list as $s): $fid = 'f' . (int)$s['id']; ?>
  <tr>
    <td><input form="<?= $fid ?>" type="text" name="code" value="<?= e($s['code']) ?>" maxlength="15" style="width:100px" aria-label="Code"></td>
    <td><input form="<?= $fid ?>" type="text" name="name" value="<?= e($s['name']) ?>" maxlength="100" style="min-width:200px" aria-label="Name"></td>
    <td><input form="<?= $fid ?>" type="number" name="credits" value="<?= (int)$s['credits'] ?>" min="1" max="10" style="width:70px" aria-label="Credits"></td>
    <td><input form="<?= $fid ?>" type="number" name="semester" value="<?= (int)$s['semester'] ?>" min="1" max="8" style="width:70px" aria-label="Semester"></td>
    <td class="muted sm tnum"><?= (int)$s['marks_n'] ?></td>
    <td><div class="actions">
      <form id="<?= $fid ?>" method="POST" action="manage_subjects.php"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm" name="action" value="save">Save</button></form>
      <form method="POST" action="manage_subjects.php" class="js-delete" data-name="<?= e($s['name']) ?>" data-msg="This removes <?= e($s['name']) ?> and the <?= (int)$s['marks_n'] ?> mark(s) saved for it. This cannot be undone.">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-danger">Delete</button></form>
    </div></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php endforeach; ?>

<div class="card form-card"><div class="card-title">Add a subject <small>use a new semester number to create a new semester</small></div>
<form method="POST" action="manage_subjects.php"><?= csrf_field() ?><input type="hidden" name="action" value="add">
  <div class="form-grid">
    <div class="form-group"><label for="code">Code</label><input type="text" id="code" name="code" value="<?= e($old['code']) ?>" placeholder="CS507" required></div>
    <div class="form-group"><label for="name">Name</label><input type="text" id="name" name="name" value="<?= e($old['name']) ?>" required></div>
    <div class="form-group"><label for="credits">Credits</label><input type="number" id="credits" name="credits" value="<?= e($old['credits']) ?>" min="1" max="10" required></div>
    <div class="form-group"><label for="semester">Semester</label><input type="number" id="semester" name="semester" value="<?= e($old['semester']) ?>" min="1" max="8" required></div>
  </div>
  <button class="btn btn-primary">Add subject</button></form></div>
<?php include 'includes/footer.php'; ?>
