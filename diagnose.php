<?php
require_once 'includes/config.php';
require_admin();

$checks = [];   // [group, name, status(ok|warn|fail), detail, how to fix]
function chk(string $g, string $n, string $s, string $d = '', string $fix = ''): void { global $checks; $checks[] = [$g, $n, $s, $d, $fix]; }
$ini = fn($k) => (string)ini_get($k);
$bytes = function ($v) { $v = trim((string)$v); $n = (int)$v; switch (strtolower(substr($v, -1))) { case 'g': $n *= 1024; case 'm': $n *= 1024; case 'k': $n *= 1024; } return $n; };

// ── PHP ──────────────────────────────────────────────────────
chk('PHP', 'PHP version', version_compare(PHP_VERSION, '7.4.0', '>=') ? 'ok' : 'fail', PHP_VERSION . ' (' . PHP_SAPI . ')', 'Install XAMPP with PHP 7.4 or newer.');
foreach (['mysqli' => 'fail', 'mbstring' => 'fail', 'json' => 'fail', 'session' => 'fail', 'zlib' => 'warn', 'curl' => 'warn'] as $ext => $level) {
    $has = extension_loaded($ext);
    $why = ['zlib' => 'Optional: PDFs are smaller with it.', 'curl' => 'Optional: only needed for the Claude features.'][$ext] ?? 'Required.';
    chk('PHP', "Extension $ext", $has ? 'ok' : $level, $has ? 'loaded' : "missing. $why", "In C:\\xampp\\php\\php.ini remove the ';' before extension=$ext, then restart Apache.");
}
chk('PHP', 'mysqlnd (needed for get_result)', function_exists('mysqli_stmt_get_result') ? 'ok' : 'fail', function_exists('mysqli_stmt_get_result') ? 'available' : 'missing', 'Use XAMPP, which ships with mysqlnd.');
$up = $ini('file_uploads') ? 'ok' : 'fail';
chk('PHP', 'File uploads (CSV import)', $up, 'file_uploads=' . ($ini('file_uploads') ?: 'Off') . ', upload_max_filesize=' . $ini('upload_max_filesize') . ', post_max_size=' . $ini('post_max_size'), 'Set file_uploads=On in php.ini.');
$mem = $bytes($ini('memory_limit'));
chk('PHP', 'memory_limit', ($mem === -1 || $mem >= 128 * 1048576) ? 'ok' : 'warn', $ini('memory_limit'), 'Raise memory_limit to 128M in php.ini if a big class PDF fails.');
chk('PHP', 'zlib.output_compression', $ini('zlib.output_compression') ? 'warn' : 'ok', $ini('zlib.output_compression') ?: 'Off', 'The PDF page turns this off by itself; leave it Off in php.ini if downloads look broken.');

// ── Files ────────────────────────────────────────────────────
$need = ['includes/config.php', 'includes/header.php', 'includes/footer.php', 'includes/pdf.php', 'includes/ml.php', 'includes/ai_client.php',
         'includes/student_form.php', 'includes/student_validate.php', 'assets/css/style.css', 'assets/js/app.js', 'assets/js/marks.js', 'assets/js/ai.js',
         'index.php', 'login.php', 'logout.php', 'add_student.php', 'edit_student.php', 'add_result.php', 'view_student.php', 'delete_student.php', 'analytics.php',
         'ai_insights.php', 'ai_api.php', 'export_csv.php', 'import.php', 'marksheet_pdf.php', 'set_term.php', 'manage_users.php', 'manage_subjects.php', 'change_password.php'];
$missing = array_values(array_filter($need, fn($f) => !is_file(__DIR__ . '/' . $f)));
chk('Files', count($need) . ' project files present', $missing ? 'fail' : 'ok', $missing ? 'missing: ' . implode(', ', $missing) : 'all found', 'Copy the WHOLE project folder again (every file and the includes/ and assets/ folders).');

// ── Database ─────────────────────────────────────────────────
$db = getDB();
chk('Database', 'Connection', 'ok', DB_NAME . ' on ' . DB_HOST . ', server ' . $db->server_info);
foreach (['students', 'subjects', 'results', 'users'] as $t) {
    $ok = $db->query("SHOW TABLES LIKE '$t'")->num_rows > 0;
    chk('Database', "Table $t", $ok ? 'ok' : 'fail', $ok ? (int)$db->query("SELECT COUNT(*) FROM $t")->fetch_row()[0] . ' rows' : 'missing', $t === 'users' ? 'Run upgrade_auth.sql in phpMyAdmin.' : 'Import database.sql in phpMyAdmin.');
}
$hasSem = $db->query("SHOW COLUMNS FROM subjects LIKE 'semester'")->num_rows > 0;
chk('Database', 'subjects.semester column', $hasSem ? 'ok' : 'fail', $hasSem ? 'present' : 'missing', 'Run upgrade_terms.sql in phpMyAdmin.');
$nullCols = [];
foreach (['email', 'division'] as $c) { $r = $db->query("SELECT COUNT(*) FROM students WHERE $c IS NULL")->fetch_row()[0]; if ($r) $nullCols[] = "$c ($r)"; }
chk('Database', 'Empty (NULL) student fields', 'ok', $nullCols ? 'found in ' . implode(', ', $nullCols) . '. The app handles these.' : 'none');

// ── Current term and PDF ─────────────────────────────────────
$n = (int)$db->query("SELECT COUNT(DISTINCT student_id) FROM results WHERE exam_year = " . termYear() . " AND semester = " . termSem())->fetch_row()[0];
chk('PDF', 'Marks in ' . termLabel(), $n ? 'ok' : 'warn', $n ? "$n student(s) have marks, so 'All marksheets (PDF)' will have $n page(s)." : 'No marks in this term, so the PDF buttons show "nothing to print".', 'Pick the term your marks are in (sidebar switcher), or enter marks.');
if (!is_file(__DIR__ . '/includes/pdf.php')) {
    chk('PDF', 'PDF generator', 'fail', 'includes/pdf.php is missing', 'Copy includes/pdf.php.');
} else {
    try {
        require_once 'includes/pdf.php';
        $t0 = microtime(true); $d = pdfTermData(); $sum = $d['sum']; $pdf = new MiniPDF('System check');
        $sid = array_key_first(array_filter($d['rows'], fn($r) => !empty($r)));
        if ($sid !== null) pdfMarksheet($pdf, $sum[$sid], $d['rows'][$sid], $d['avg'], null, 1);
        else { $pdf->addPage(); $pdf->text(40, 60, 'Self-test page (no marks in this term)', 14, true); }
        $bin = $pdf->output(); $err = pdfSelfCheck($bin);
        chk('PDF', 'Generate and validate a sample PDF', $err ? 'fail' : 'ok', $err ?: sprintf('%s KB in %d ms%s', number_format(strlen($bin) / 1024, 1), (microtime(true) - $t0) * 1000, function_exists('gzcompress') ? ', compressed' : ', uncompressed'), 'See the error above.');
    } catch (Throwable $ex) {
        chk('PDF', 'Generate and validate a sample PDF', 'fail', get_class($ex) . ': ' . $ex->getMessage(), 'Send this message to whoever maintains the app.');
    }
}

$bad = count(array_filter($checks, fn($c) => $c[2] === 'fail')); $warn = count(array_filter($checks, fn($c) => $c[2] === 'warn'));
$pageTitle = 'System check'; $activeNav = 'diagnose';
include 'includes/header.php';
?>
<div class="page-head"><div><h2>System check</h2><p>Tests PHP, files, database and the PDF generator on this server.</p></div>
  <div class="head-actions"><a href="diagnose.php" class="btn">Run again</a></div></div>
<div class="<?= $bad ? 'alert' : 'ok-note' ?>" style="margin-bottom:18px"><strong><?= $bad ? "$bad problem" . ($bad > 1 ? 's' : '') . ' found.' : 'Everything required is working.' ?></strong> <?= $warn ? "$warn warning" . ($warn > 1 ? 's' : '') . ' (optional).' : '' ?> <?= $bad ? 'Fix the red rows below, then run again.' : '' ?></div>
<?php $last = ''; foreach ($checks as [$g, $n2, $s, $dt, $fix]): if ($g !== $last): if ($last !== '') echo '</tbody></table></div></div>'; $last = $g; ?>
<div class="card flush"><div class="toolbar"><strong style="font-family:var(--display);font-size:16px"><?= e($g) ?></strong></div><div class="table-scroll"><table class="data-table"><tbody>
<?php endif; ?>
  <tr><td style="width:34%"><?= e($n2) ?></td>
      <td style="width:90px"><span class="badge badge-<?= ['ok' => 'pass', 'warn' => 'incomplete', 'fail' => 'fail'][$s] ?>"><?= ['ok' => 'OK', 'warn' => 'Note', 'fail' => 'Problem'][$s] ?></span></td>
      <td class="sm"><?= e($dt) ?><?= $s !== 'ok' && $fix ? '<br><span class="muted">Fix: ' . e($fix) . '</span>' : '' ?></td></tr>
<?php endforeach; echo '</tbody></table></div></div>'; ?>
<?php include 'includes/footer.php'; ?>