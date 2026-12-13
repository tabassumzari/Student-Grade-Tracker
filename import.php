<?php
require_once 'includes/config.php';

const IMPORT_MAX_BYTES = 1048576;   // 1 MB
const IMPORT_MAX_ROWS  = 2000;


$db = getDB(); $subjects = getSubjects(); $errors = [];

// ── Template download ────────────────────────────────────────
if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sem' . termSem() . '_import_template.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, array_merge(['roll_no', 'name', 'division', 'email'], array_column($subjects, 'code')), ',', '"', '');
    $demo = [['22CE101', 'Asha Kulkarni', 'A', 'asha@example.com', 78, 82, 69, 74, 88, 91], ['22CE102', 'Vikram Rao', 'B', '', 55, 61, 48, 66, '', '']];
    foreach ($demo as $d) fputcsv($o, array_slice($d, 0, 4 + count($subjects)) + array_fill(0, 4 + count($subjects), ''), ',', '"', '');
    exit;
}

/** Read and validate a CSV. Returns [rows, notices, fatalError]. */
function importParse(string $path, array $subjects, array $existing): array {
    $raw = @file_get_contents($path);
    if ($raw === false || trim($raw) === '') return [[], [], 'The file is empty.'];
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);
    if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');   // Excel "CSV" files
    $raw = str_replace(["\r\n", "\r"], "\n", $raw);
    $first = strtok($raw, "\n");
    $delims = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
    arsort($delims); $d = array_key_first($delims);
    $fh = fopen('php://temp', 'r+'); fwrite($fh, $raw); rewind($fh);
    $head = fgetcsv($fh, 0, $d, '"', '');
    if (!$head) return [[], [], 'Could not read the header row.'];

    $alias = ['roll_no' => ['roll_no', 'rollno', 'roll', 'roll_number', 'roll_no.'], 'name' => ['name', 'student_name', 'full_name', 'student'],
              'division' => ['division', 'div'], 'email' => ['email', 'email_address', 'e-mail']];
    $byCode = []; foreach ($subjects as $s) $byCode[strtolower($s['code'])] = (int)$s['id'];
    $map = []; $notices = []; $seenSubj = 0;
    foreach ($head as $i => $h) {
        $k = strtolower(trim(preg_replace('/\s+/', '_', (string)$h)));
        $hit = null;
        foreach ($alias as $field => $names) if (in_array($k, $names, true)) $hit = $field;
        if (!$hit && isset($byCode[$k])) { $hit = 'm'; $map[$i] = ['m', $byCode[$k], strtoupper($k)]; $seenSubj++; continue; }
        if ($hit) $map[$i] = [$hit]; elseif (trim((string)$h) !== '') $notices[] = 'Ignored column “' . trim((string)$h) . '” (not a student field or a Semester ' . termSem() . ' subject code).';
    }
    if (!in_array(['roll_no'], $map, true)) return [[], [], 'The header row needs a roll_no column. Download the template to see the layout.'];
    if (!$seenSubj) $notices[] = 'No Semester ' . termSem() . ' subject columns found, so only student details will be imported.';

    $rows = []; $seen = []; $n = 1;
    while (($r = fgetcsv($fh, 0, $d, '"', '')) !== false) {
        $n++;
        if ($r === [null] || !array_filter($r, fn($c) => trim((string)$c) !== '')) continue;
        if (count($rows) >= IMPORT_MAX_ROWS) return [[], [], 'More than ' . IMPORT_MAX_ROWS . ' rows. Split the file and import it in parts.'];
        $row = ['line' => $n, 'roll' => '', 'name' => '', 'division' => '', 'email' => '', 'marks' => [], 'errors' => []];
        foreach ($map as $i => $m) {
            $v = trim((string)($r[$i] ?? ''));
            if ($m[0] === 'm') {
                if ($v === '') continue;
                if (!ctype_digit($v) || (int)$v > 100) $row['errors'][] = $m[2] . ' marks “' . mb_substr($v, 0, 12) . '” must be a whole number 0–100';
                else $row['marks'][$m[1]] = (int)$v;
            } elseif ($m[0] === 'roll_no') $row['roll'] = $v;
            else $row[$m[0]] = $v;
        }
        if ($row['roll'] === '') $row['errors'][] = 'roll_no is empty';
        elseif (mb_strlen($row['roll']) > 20) $row['errors'][] = 'roll_no is longer than 20 characters';
        elseif (isset($seen[strtolower($row['roll'])])) $row['errors'][] = 'duplicate of row ' . $seen[strtolower($row['roll'])];
        else $seen[strtolower($row['roll'])] = $n;
        $row['new'] = $row['roll'] !== '' && !isset($existing[strtolower($row['roll'])]);
        if ($row['new'] && $row['name'] === '') $row['errors'][] = 'name is required for a new student';
        if (mb_strlen($row['name']) > 100) $row['errors'][] = 'name is longer than 100 characters';
        if ($row['email'] !== '' && (!filter_var($row['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($row['email']) > 100)) $row['errors'][] = 'email is not valid';
        $row['division'] = strtoupper($row['division']);
        if (!in_array($row['division'], ['', 'A', 'B', 'C', 'D'], true)) $row['errors'][] = 'division must be A, B, C or D';
        $rows[] = $row;
    }
    if (!$rows) return [[], $notices, 'No data rows found under the header.'];
    return [$rows, $notices, null];
}

$existing = [];
foreach ($db->query("SELECT id, roll_no FROM students") as $r) $existing[strtolower($r['roll_no'])] = (int)$r['id'];
$preview = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if (!csrf_ok()) $errors[] = 'Your session expired. Please try again.';
    elseif ($act === 'preview') {
        $f = $_FILES['csv'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) $errors[] = 'Choose a CSV file first.';
        elseif ($f['error'] !== UPLOAD_ERR_OK) $errors[] = $f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE ? 'That file is too large (limit 1 MB).' : 'The upload failed. Please try again.';
        elseif ($f['size'] > IMPORT_MAX_BYTES) $errors[] = 'That file is too large (limit 1 MB).';
        elseif (!preg_match('/\.(csv|txt)$/i', $f['name'])) $errors[] = 'Please upload a .csv file (in Excel: Save As → CSV).';
        else {
            [$rows, $notices, $fatal] = importParse($f['tmp_name'], $subjects, $existing);
            if ($fatal) $errors[] = $fatal;
            else {
                $token = bin2hex(random_bytes(8));
                $_SESSION['import'] = ['token' => $token, 'year' => termYear(), 'sem' => termSem(), 'rows' => $rows, 'file' => basename($f['name'])];
                $preview = ['rows' => $rows, 'notices' => $notices, 'token' => $token, 'file' => basename($f['name'])];
            }
        }
    } elseif ($act === 'confirm') {
        $im = $_SESSION['import'] ?? null;
        if (!$im || !hash_equals($im['token'], (string)($_POST['token'] ?? ''))) $errors[] = 'That preview has expired. Upload the file again.';
        elseif ($im['year'] !== termYear() || $im['sem'] !== termSem()) $errors[] = 'You switched semester or year after the preview. Upload the file again.';
        else {
            $y = termYear(); $s = termSem(); $newN = $updN = $markN = 0; $ok = true;
            $db->begin_transaction();
            try {
                $find = $db->prepare("SELECT id FROM students WHERE roll_no = ?");
                $ins  = $db->prepare("INSERT INTO students (name, roll_no, email, division) VALUES (?,?,?,?)");
                $upd  = $db->prepare("UPDATE students SET name = IF(? <> '', ?, name), email = IF(? <> '', ?, email), division = IF(? <> '', ?, division) WHERE id = ?");
                $mk   = $db->prepare("INSERT INTO results (student_id, subject_id, marks, exam_year, semester) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE marks = VALUES(marks)");
                foreach ($im['rows'] as $r) {
                    if ($r['errors']) continue;
                    $find->bind_param('s', $r['roll']); $find->execute();
                    $sid = $find->get_result()->fetch_row()[0] ?? null;
                    if ($sid === null) {
                        $ins->bind_param('ssss', $r['name'], $r['roll'], $r['email'], $r['division']);
                        if (!$ins->execute()) throw new Exception('insert');
                        $sid = $db->insert_id; $newN++;
                    } else {
                        $sid = (int)$sid;
                        $upd->bind_param('ssssssi', $r['name'], $r['name'], $r['email'], $r['email'], $r['division'], $r['division'], $sid);
                        if (!$upd->execute()) throw new Exception('update');
                        $updN++;
                    }
                    foreach ($r['marks'] as $subId => $m) {
                        $mk->bind_param('iiiii', $sid, $subId, $m, $y, $s);
                        if (!$mk->execute()) throw new Exception('marks');
                        $markN++;
                    }
                }
                $db->commit();
            } catch (Throwable $ex) { $db->rollback(); $ok = false; }
            if ($ok) {
                unset($_SESSION['import']);
                setFlash("Import finished: <strong>$newN</strong> new, <strong>$updN</strong> updated, <strong>$markN</strong> marks saved for " . e(termLabel()) . '.');
                header('Location: index.php'); exit;
            }
            $errors[] = 'The import failed and nothing was saved. Check the file and try again.';
        }
    } elseif ($act === 'cancel') { unset($_SESSION['import']); header('Location: import.php'); exit; }
}

$pageTitle = 'Import CSV'; $activeNav = 'import';
include 'includes/header.php';
?>
<div class="page-head"><div><h2>Import from CSV</h2><p>Add many students and marks at once for <strong><?= e(termLabel()) ?></strong>.</p></div>
  <div class="head-actions"><a href="import.php?template=1" class="btn">Download template</a></div></div>
<?php if ($errors): ?><div class="alert" role="alert"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div><?php endif; ?>

<?php if ($preview):
    $rows = $preview['rows']; $bad = count(array_filter($rows, fn($r) => $r['errors'])); $good = count($rows) - $bad;
    $newC = count(array_filter($rows, fn($r) => !$r['errors'] && $r['new'])); $updC = $good - $newC;
    $cells = array_sum(array_map(fn($r) => $r['errors'] ? 0 : count($r['marks']), $rows)); $codes = array_column($subjects, 'code', 'id'); ?>
<section class="card pulse">
  <div><div class="lbl">File</div><div class="big" style="font-size:18px;margin-top:10px;word-break:break-all"><?= e($preview['file']) ?></div></div>
  <div><div class="lbl">New students</div><div class="big"><?= $newC ?></div></div>
  <div><div class="lbl">Existing, updated</div><div class="big"><?= $updC ?></div></div>
  <div><div class="lbl">Marks to save</div><div class="big"><?= $cells ?></div></div>
</section>
<?php foreach ($preview['notices'] as $nt): ?><p class="muted sm" style="margin-bottom:6px">ℹ <?= e($nt) ?></p><?php endforeach; ?>
<?php if ($bad): ?><div class="alert" style="margin-top:12px"><strong><?= $bad ?> row<?= $bad > 1 ? 's' : '' ?> have problems</strong> and will be skipped. Fix them in your file and upload again, or import the <?= $good ?> good row<?= $good === 1 ? '' : 's' ?> now.</div><?php endif; ?>
<div class="card flush" style="margin-top:12px"><div class="table-scroll"><table class="data-table">
  <thead><tr><th>Row</th><th>Roll no.</th><th>Name</th><th>Div</th><th>Marks</th><th>Result</th></tr></thead><tbody>
  <?php foreach (array_slice($rows, 0, 60) as $r): ?>
    <tr class="<?= $r['errors'] ? 'row-fail' : '' ?>"><td class="muted tnum"><?= $r['line'] ?></td><td><code><?= e($r['roll']) ?></code></td><td><?= e($r['name'] ?: '—') ?></td><td><?= e($r['division'] ?: '—') ?></td>
      <td class="sm"><?= $r['marks'] ? e(implode(' · ', array_map(fn($id, $m) => $codes[$id] . ' ' . $m, array_keys($r['marks']), $r['marks']))) : '<span class="muted">none</span>' ?></td>
      <td><?php if ($r['errors']): ?><span class="badge badge-fail">Skip</span> <span class="sm" style="color:var(--fail)"><?= e(implode('; ', $r['errors'])) ?></span>
          <?php else: ?><span class="badge badge-<?= $r['new'] ? 'pass' : 'incomplete' ?>"><?= $r['new'] ? 'New' : 'Update' ?></span><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php if (count($rows) > 60): ?><p class="muted sm" style="padding:12px 16px">Showing the first 60 of <?= count($rows) ?> rows. All rows are checked.</p><?php endif; ?></div>
<form method="POST" action="import.php" class="form-actions"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($preview['token']) ?>">
  <button class="btn btn-primary" name="action" value="confirm" <?= $good ? '' : 'disabled' ?>>Import <?= $good ?> row<?= $good === 1 ? '' : 's' ?></button>
  <button class="btn" name="action" value="cancel">Cancel</button></form>

<?php else: ?>
<div class="grid-2">
  <div class="card"><div class="card-title">1 · Upload your file</div>
    <form method="POST" action="import.php" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="preview">
      <div class="form-group"><label for="csv">CSV file <span class="hint">(up to 1 MB, <?= IMPORT_MAX_ROWS ?> rows)</span></label><input type="file" id="csv" name="csv" accept=".csv,.txt,text/csv" required style="padding:10px;border:1px dashed var(--line);border-radius:10px;background:var(--surface2)"></div>
      <p class="muted sm" style="margin:12px 0 16px">You’ll see a preview first. Nothing is saved until you confirm.</p>
      <button class="btn btn-primary">Check file</button></form></div>
  <div class="card"><div class="card-title">File format</div>
    <p class="sm" style="margin-bottom:10px">First row is the header. Columns can be in any order:</p>
    <ul class="sm" style="padding-left:18px;display:grid;gap:6px">
      <li><code>roll_no</code> required; matches existing students</li>
      <li><code>name</code> required for new students</li>
      <li><code>division</code> (A–D) and <code>email</code> optional</li>
      <li>Subject codes for this semester: <?php foreach ($subjects as $s): ?><code><?= e($s['code']) ?></code> <?php endforeach; ?><?= $subjects ? '' : '<em>none yet, add them on the Subjects page</em>' ?></li>
    </ul>
    <p class="muted sm" style="margin-top:12px">Blank mark cells are left unchanged. Comma, semicolon and tab separators all work, including Excel’s CSV.</p></div>
</div>
<?php endif; ?>
<?php include 'includes/footer.php'; ?>
