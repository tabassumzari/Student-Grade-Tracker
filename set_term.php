<?php
require_once 'includes/config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $year = (int)($_POST['year'] ?? 0); $sem = (int)($_POST['sem'] ?? 0);
    $t = availableTerms();
    if (in_array($year, $t['years'], true) && in_array($sem, $t['sems'], true)) {
        $_SESSION['term'] = ['year' => $year, 'sem' => $sem];
    } else {
        setFlash('That semester or year is not available.', 'error');
    }
}
header('Location: ' . safeNext((string)($_POST['back'] ?? '')));
exit;
