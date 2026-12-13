<?php
// Never let warnings, notices or stray whitespace end up inside the PDF bytes.
ob_start();
@ini_set('display_errors', '0');
@ini_set('zlib.output_compression', '0');
@set_time_limit(120);
if ((int)ini_get('memory_limit') > 0 && (int)ini_get('memory_limit') < 128) @ini_set('memory_limit', '128M');

require_once 'includes/config.php';

/** Send the user back to the dashboard with a message that says what went wrong. */
function pdfFail(string $msg): void {
    while (ob_get_level()) ob_end_clean();
    setFlash(e($msg), 'error');
    header('Location: index.php'); exit;
}
$pdfDone = false;
// A fatal error (e.g. out of memory) can't be caught with try/catch, so catch it here.
register_shutdown_function(function () use (&$pdfDone) {
    $err = error_get_last();
    if (!$pdfDone && $err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true) && !headers_sent()) {
        while (ob_get_level()) ob_end_clean();
        setFlash(e('Could not create the PDF: ' . preg_replace('~ in /?.*$~s', '', $err['message']) . '. Open System check (admin) for details.'), 'error');
        header('Location: index.php');
    }
});

if (!is_file(__DIR__ . '/includes/pdf.php')) pdfFail('PDF files are missing (includes/pdf.php). Copy the whole project folder again instead of single files.');
if (!function_exists('mb_convert_encoding')) pdfFail('PDF needs the PHP mbstring extension. Enable extension=mbstring in php.ini and restart Apache.');
require_once 'includes/pdf.php';

try {
    $all = isset($_GET['all']); $id = (int)($_GET['id'] ?? 0);
    $d = pdfTermData(); $sum = $d['sum'];
    $classN = count(array_filter($sum, fn($s) => $s['complete']));

    if ($all) {
        $ids = array_values(array_filter(array_keys($sum), fn($k) => !empty($d['rows'][$k])));
        $file = 'marksheets_sem' . termSem() . '_' . termYear() . '.pdf';
    } else {
        if (!isset($sum[$id])) pdfFail('That student no longer exists.');
        $ids = [$id];
        $file = 'marksheet_' . preg_replace('/[^A-Za-z0-9_-]/', '', $sum[$id]['roll_no']) . '_sem' . termSem() . '_' . termYear() . '.pdf';
    }
    if (!$ids) pdfFail('No marks have been entered for ' . termLabel() . ' yet, so there is nothing to print. Use the Semester/Year switcher in the sidebar if your marks are in another term.');

    $pdf = new MiniPDF($all ? 'Marksheets ' . termLabel() : 'Marksheet ' . $sum[$id]['name']);
    foreach ($ids as $sid) pdfMarksheet($pdf, $sum[$sid], $d['rows'][$sid] ?? [], $d['avg'], getHistory($sid)['cgpa'], $classN);
    $bin = $pdf->output();
    if (strncmp($bin, '%PDF-', 5) !== 0) throw new RuntimeException('the generated file is not a valid PDF');
} catch (Throwable $ex) {
    error_log('marksheet_pdf: ' . $ex->getMessage());
    pdfFail('Could not create the PDF: ' . $ex->getMessage() . '. Open System check (admin) for details.');
}

$pdfDone = true;
while (ob_get_level()) ob_end_clean();      // drop anything printed so far, then send only the PDF bytes
header('Content-Type: application/pdf');
header('Content-Disposition: ' . ($all ? 'attachment' : 'inline') . '; filename="' . $file . '"');
header('Content-Length: ' . strlen($bin));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $bin;