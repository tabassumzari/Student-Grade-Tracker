<?php
require_once 'includes/config.php';
$db = getDB();
/** Stop spreadsheet formulas (=, +, -, @) in names or roll numbers from running when opened in Excel. */
function csvSafe($v): string { $v = (string)$v; return $v !== '' && strpos("=+-@\t\r", $v[0]) !== false ? "'" . $v : $v; }
$subjects = getSubjects();
$y = termYear(); $sem = termSem();

$marks = [];
$q = $db->prepare("SELECT student_id, subject_id, marks FROM results WHERE exam_year = ? AND semester = ?");
$q->bind_param('ii', $y, $sem); $q->execute();
foreach ($q->get_result() as $r) $marks[(int)$r['student_id']][(int)$r['subject_id']] = (int)$r['marks'];

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="sem' . termSem() . '_' . termYear() . '_results_' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");   // BOM so Excel reads UTF-8 correctly
fputcsv($out, array_merge(['Roll No', 'Name', 'Division'], array_column($subjects, 'code'),
    ['Total', 'Percentage', 'SGPA', 'Result', 'Rank']), ',', '"', '');
foreach (getSummaries() as $s) {
    $row = [csvSafe($s['roll_no']), csvSafe($s['name']), csvSafe($s['division'])];
    foreach ($subjects as $sub) $row[] = $marks[$s['id']][(int)$sub['id']] ?? '';
    $row[] = $s['entered'] ? $s['sum'] : '';
    $row[] = $s['entered'] ? round($s['sum'] / ($s['entered'] * 100) * 100, 2) : '';
    $row[] = $s['complete'] ? $s['sgpa'] : '';
    $row[] = ['pass' => 'PASS', 'fail' => 'FAIL', 'incomplete' => 'INCOMPLETE'][$s['status']];
    $row[] = $s['rank'] ?? '';
    fputcsv($out, $row, ',', '"', '');
}
fclose($out);
