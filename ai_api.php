<?php
require_once 'includes/ml.php';
require_once 'includes/ai_client.php';
header('Content-Type: application/json; charset=utf-8');

function out(array $a, int $code = 200): void { http_response_code($code); echo json_encode($a); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) out(['ok' => false, 'error' => 'Session expired. Reload the page.'], 403);
if (time() - ($_SESSION['ai_last'] ?? 0) < 3) out(['ok' => false, 'error' => 'Please wait a few seconds between requests.'], 429);
$_SESSION['ai_last'] = time();

$action = $_POST['action'] ?? '';

if ($action === 'feedback') {
    $c = mlStudentContext((int)($_POST['id'] ?? 0));
    if (!$c || !$c['rows']) out(['ok' => false, 'error' => 'Enter marks for this student first.']);
    $offline = mlNarrative($c);
    if (!aiConfigured()) out(['ok' => true, 'source' => 'offline', 'text' => $offline]);

    // Privacy: no name, roll number or email leaves the server.
    $facts = [
        'sgpa' => $c['s']['sgpa'], 'result' => $c['s']['status'], 'rank' => $c['s']['rank'],
        'cluster' => $c['group']['label'] ?? null, 'pass_mark' => PASS_MARK,
        'subjects' => array_map(fn($r) => ['name' => $r['name'], 'marks' => (int)$r['marks'], 'credits' => (int)$r['credits'],
            'class_avg' => $c['classAvg'][(int)$r['subject_id']]], $c['rows']),
        'cheapest_improvements' => $c['plan'], 'unusual_marks' => $c['anoms'],
        'projected' => $c['pred'] ? ['sgpa' => $c['pred']['sgpa'], 'subjects_at_risk' => $c['pred']['fails']] : null,
    ];
    $r = aiAsk(
        "You are a supportive academic mentor for engineering students in India (SPPU, 10-point SGPA). " .
        "Write a short personal feedback note (max 170 words) from the JSON facts: one line on overall standing, " .
        "2 specific strengths, 2 priorities, and a concrete 2-week study plan as bullet points. " .
        "Use only the supplied numbers, never invent data, be encouraging but honest, and don't mention being an AI.",
        json_encode($facts), 600);
    $r['ok'] ? out(['ok' => true, 'source' => 'claude', 'text' => $r['text']])
             : out(['ok' => true, 'source' => 'offline', 'text' => $offline, 'note' => 'AI unavailable: ' . $r['error']]);
}

if ($action === 'ask') {
    $q = trim((string)($_POST['q'] ?? ''));
    if ($q === '' || mb_strlen($q) > 300) out(['ok' => false, 'error' => 'Ask a question of up to 300 characters.']);
    if (!aiConfigured()) out(['ok' => false, 'error' => 'Chat needs an API key. Add ANTHROPIC_API_KEY in includes/config.php.']);

    // Pseudonymise: the model sees S01, S02… never names or roll numbers.
    $sum = getSummaries(); $M = mlMatrix(); $subs = getSubjects(); $map = []; $data = []; $i = 0;
    foreach ($sum as $id => $s) {
        $code = sprintf('S%02d', ++$i); $map[$code] = $s['name'];
        $marks = []; foreach ($subs as $sub) $marks[$sub['name']] = $M[$id][(int)$sub['id']] ?? null;
        $data[] = ['id' => $code, 'division' => $s['division'], 'marks' => $marks, 'sgpa' => $s['complete'] ? $s['sgpa'] : null,
                   'status' => $s['status'], 'rank' => $s['rank']];
    }
    $r = aiAsk(
        "You analyse one class's results. Answer ONLY from the JSON data (SGPA is out of 10, pass mark " . PASS_MARK . "). " .
        "Refer to students by their id like S03. Be concise (under 150 words). If the data can't answer, say so.",
        "DATA:\n" . json_encode($data) . "\n\nQUESTION: " . $q, 500);
    if (!$r['ok']) out(['ok' => false, 'error' => $r['error']]);
    $text = preg_replace_callback('/\bS(\d{2})\b/', fn($m) => $map[$m[0]] ?? $m[0], $r['text']);
    out(['ok' => true, 'source' => 'claude', 'text' => $text]);
}
out(['ok' => false, 'error' => 'Unknown action.'], 400);
