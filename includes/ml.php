<?php
/**
 * Machine-learning helpers — pure PHP, no libraries, runs fully offline.
 *  1. K-Means clustering ........ groups students by their whole mark profile
 *  2. K-Nearest-Neighbours ...... predicts marks for subjects not entered yet
 *  3. Additive model residuals .. flags unusual marks (z-score outliers)
 *  4. Pearson correlation + linear regression between subjects
 *  5. Greedy optimiser .......... cheapest marks to gain the most SGPA
 */
require_once __DIR__ . '/config.php';

/** [studentId => [subjectId => marks]] for the current term */
function mlMatrix(): array {
    static $M = null;
    if ($M !== null) return $M;
    $db = getDB(); $y = termYear(); $s = termSem(); $M = [];
    $st = $db->prepare("SELECT student_id, subject_id, marks FROM results WHERE exam_year = ? AND semester = ?");
    $st->bind_param('ii', $y, $s); $st->execute();
    foreach ($st->get_result() as $r) $M[(int)$r['student_id']][(int)$r['subject_id']] = (int)$r['marks'];
    return $M;
}
function mlMean(array $a): float { return $a ? array_sum($a) / count($a) : 0.0; }

// ── 1. K-Means ───────────────────────────────────────────────
function mlKMeans(array $vec, int $k = 3, int $iters = 60): array {
    $ids = array_keys($vec); $n = count($ids); $k = min($k, $n);
    if ($k < 1) return ['assign' => [], 'cent' => []];
    usort($ids, fn($a, $b) => mlMean($vec[$a]) <=> mlMean($vec[$b]));   // deterministic init:
    $cent = [];                                                         // weakest, median, strongest
    for ($c = 0; $c < $k; $c++) $cent[$c] = $vec[$ids[$k === 1 ? 0 : (int)round($c * ($n - 1) / ($k - 1))]];
    $assign = [];
    for ($it = 0; $it < $iters; $it++) {
        $changed = false;
        foreach ($vec as $id => $v) {
            $best = 0; $bd = INF;
            foreach ($cent as $c => $cv) {
                $d = 0; foreach ($v as $i => $x) $d += ($x - $cv[$i]) ** 2;
                if ($d < $bd) { $bd = $d; $best = $c; }
            }
            if (($assign[$id] ?? -1) !== $best) { $assign[$id] = $best; $changed = true; }
        }
        foreach ($cent as $c => $_) {
            $members = array_keys(array_filter($assign, fn($a) => $a === $c));
            if (!$members) continue;
            foreach ($cent[$c] as $i => $_x) $cent[$c][$i] = mlMean(array_map(fn($m) => $vec[$m][$i], $members));
        }
        if (!$changed) break;
    }
    return ['assign' => $assign, 'cent' => $cent];
}

/** Groups complete students into up to 3 labelled clusters, or null if < 3 students. */
function mlClusters(): ?array {
    static $out = false;
    if ($out !== false) return $out;
    $sum = getSummaries(); $M = mlMatrix(); $subs = getSubjects(); $vec = [];
    foreach ($sum as $id => $s) {
        if (!$s['complete']) continue;
        $vec[$id] = array_map(fn($sub) => (float)$M[$id][(int)$sub['id']], $subs);
    }
    if (count($vec) < 3) return $out = null;
    $km = mlKMeans($vec, 3);
    $means = [];
    foreach ($km['cent'] as $c => $cv) {
        if (in_array($c, $km['assign'], true)) $means[$c] = mlMean($cv);
    }
    asort($means); $order = array_keys($means);
    $defs = count($order) === 3 ? [['Needs support', 'fail'], ['On track', 'warn'], ['Top tier', 'pass']]
          : (count($order) === 2 ? [['Needs support', 'fail'], ['Top tier', 'pass']] : [['On track', 'warn']]);
    $groups = []; $of = [];
    foreach ($order as $pos => $c) {
        $members = [];
        foreach ($km['assign'] as $id => $a) if ($a === $c) { $members[] = $sum[$id]; $of[$id] = ['label' => $defs[$pos][0], 'tone' => $defs[$pos][1]]; }
        usort($members, fn($a, $b) => $b['sgpa'] <=> $a['sgpa']);
        $groups[] = ['label' => $defs[$pos][0], 'tone' => $defs[$pos][1], 'mean' => round($means[$c], 1), 'members' => $members];
    }
    return $out = ['groups' => $groups, 'of' => $of];
}

// ── 2. KNN: predict marks not entered yet ────────────────────
function mlPredictMissing(int $sid, int $k = 3): ?array {
    $sum = getSummaries(); $M = mlMatrix(); $subs = getSubjects();
    $s = $sum[$sid] ?? null;
    if (!$s || $s['complete'] || $s['entered'] < 2) return null;
    $have = $M[$sid] ?? []; $pred = []; $dists = [];
    foreach ($subs as $sub) {
        $j = (int)$sub['id']; if (isset($have[$j])) continue;
        $cands = [];
        foreach ($sum as $oid => $o) {
            if ($oid === $sid || !isset($M[$oid][$j])) continue;
            $shared = array_intersect_key($have, $M[$oid]);
            if (count($shared) < 2) continue;
            $d = 0; foreach ($shared as $sj => $m) $d += ($m - $M[$oid][$sj]) ** 2;
            $cands[] = [sqrt($d / count($shared)), $M[$oid][$j]];
        }
        if (!$cands) continue;
        usort($cands, fn($a, $b) => $a[0] <=> $b[0]);
        $w = 0; $acc = 0;
        foreach (array_slice($cands, 0, $k) as [$d, $m]) { $wt = 1 / ($d + 1); $w += $wt; $acc += $wt * $m; $dists[] = $d; }
        $pred[$j] = (int)round($acc / $w);
    }
    if (!$pred) return null;
    $rows = [];
    foreach ($subs as $sub) {
        $j = (int)$sub['id']; $m = $have[$j] ?? $pred[$j] ?? null;
        if ($m !== null) $rows[] = ['marks' => $m, 'credits' => $sub['credits']];
    }
    return [
        'pred'  => $pred,
        'full'  => count($rows) === count($subs),
        'sgpa'  => calcSGPA($rows),
        'fails' => count(array_filter($rows, fn($r) => $r['marks'] < PASS_MARK)),
        'conf'  => (int)max(5, min(95, round(100 - mlMean($dists) * 3))),
    ];
}

// ── 3. Unusual marks (additive model residuals) ──────────────
function mlAnomalies(float $cut = 1.8): array {
    static $out = null;
    if ($out !== null) return $out;
    $M = mlMatrix(); $subs = getSubjects(); $names = array_column($subs, 'name', 'id');
    $stu = $sub = $all = [];
    foreach ($M as $sid => $row) foreach ($row as $j => $m) { $stu[$sid][] = $m; $sub[$j][] = $m; $all[] = $m; }
    if (count($all) < 12) return $out = [];
    $gm = mlMean($all); $res = [];
    foreach ($M as $sid => $row) foreach ($row as $j => $m) {
        $exp = mlMean($stu[$sid]) + (mlMean($sub[$j]) - $gm);
        $res[] = [$sid, $j, $m, $exp, $m - $exp];
    }
    $sd = sqrt(mlMean(array_map(fn($r) => $r[4] ** 2, $res)));
    $out = [];
    if ($sd < 1e-6) return $out;
    foreach ($res as [$sid, $j, $m, $exp, $r]) {
        if (abs($r / $sd) >= $cut)
            $out[$sid][] = ['subject' => $names[$j], 'marks' => $m, 'expected' => (int)round(max(0, min(100, $exp))), 'z' => round($r / $sd, 1)];
    }
    return $out;
}

// ── 4. Correlation & regression between subjects ─────────────
function mlPearson(array $x, array $y): float {
    $n = count($x); if ($n < 3) return 0.0;
    $mx = mlMean($x); $my = mlMean($y); $sxy = $sxx = $syy = 0;
    for ($i = 0; $i < $n; $i++) { $dx = $x[$i] - $mx; $dy = $y[$i] - $my; $sxy += $dx * $dy; $sxx += $dx * $dx; $syy += $dy * $dy; }
    return ($sxx > 0 && $syy > 0) ? $sxy / sqrt($sxx * $syy) : 0.0;
}
/** Every ordered subject pair -> slope, intercept, r (students with both subjects, n >= 4). */
function mlRegressions(): array {
    static $out = null;
    if ($out !== null) return $out;
    $M = mlMatrix(); $subs = getSubjects(); $out = [];
    foreach ($subs as $a) foreach ($subs as $b) {
        $i = (int)$a['id']; $j = (int)$b['id']; if ($i === $j) continue;
        $x = $y = [];
        foreach ($M as $row) if (isset($row[$i], $row[$j])) { $x[] = $row[$i]; $y[] = $row[$j]; }
        if (count($x) < 4) continue;
        $mx = mlMean($x); $my = mlMean($y); $sxy = $sxx = 0;
        foreach ($x as $k => $xv) { $sxy += ($xv - $mx) * ($y[$k] - $my); $sxx += ($xv - $mx) ** 2; }
        $slope = $sxx > 0 ? $sxy / $sxx : 0;
        $out[$i][$j] = ['m' => round($slope, 4), 'b' => round($my - $slope * $mx, 3), 'r' => round(mlPearson($x, $y), 2), 'n' => count($x)];
    }
    return $out;
}

// ── 5. Improvement planner ───────────────────────────────────
function mlPlan(array $rows, int $max = 4): array {
    $totCr = array_sum(array_column($rows, 'credits')); if (!$totCr) return [];
    $plan = [];
    foreach ($rows as $r) {
        $m = (int)$r['marks']; $cr = (int)$r['credits']; $cur = getGrade($m);
        $next = null; foreach ([40, 50, 60, 70, 80, 90] as $t) if ($t > $m) { $next = $t; break; }
        if ($next === null) continue;
        $to = getGrade($next); $gain = ($to['point'] - $cur['point']) * $cr / $totCr;
        $plan[] = ['subject' => $r['name'], 'marks' => $m, 'target' => $next, 'need' => $next - $m,
            'from' => $cur['grade'], 'to' => $to['grade'], 'gain' => round($gain, 2),
            'fail' => $m < PASS_MARK, 'score' => $gain / ($next - $m) + ($m < PASS_MARK ? 100 : 0)];
    }
    usort($plan, fn($a, $b) => $b['score'] <=> $a['score']);
    return array_slice($plan, 0, $max);
}

// ── Student context shared by the page and the AI endpoint ───
function mlStudentRows(int $sid): array {
    $db = getDB(); $y = termYear(); $s = termSem();
    $q = $db->prepare("SELECT sub.id AS subject_id, sub.name, sub.code, sub.credits, r.marks
        FROM results r JOIN subjects sub ON sub.id = r.subject_id
        WHERE r.student_id = ? AND r.exam_year = ? AND r.semester = ? ORDER BY sub.id");
    $q->bind_param('iii', $sid, $y, $s); $q->execute();
    return $q->get_result()->fetch_all(MYSQLI_ASSOC);
}
function mlStudentContext(int $sid): ?array {
    $sum = getSummaries(); if (!isset($sum[$sid])) return null;
    $rows = mlStudentRows($sid); $M = mlMatrix(); $classAvg = [];
    foreach ($rows as $r) {
        $col = array_column($M, (int)$r['subject_id']);
        $classAvg[(int)$r['subject_id']] = $col ? round(mlMean($col), 1) : null;
    }
    $cl = mlClusters();
    return ['s' => $sum[$sid], 'rows' => $rows, 'group' => $cl['of'][$sid] ?? null,
            'plan' => mlPlan($rows), 'anoms' => mlAnomalies()[$sid] ?? [],
            'pred' => mlPredictMissing($sid), 'classAvg' => $classAvg];
}

/** Offline, rule-based write-up used when no AI key is set (or the API fails). */
function mlNarrative(array $c): string {
    $s = $c['s']; $rows = $c['rows']; $L = [];
    if (!$rows) return "- No marks entered yet, so there's nothing to analyse.";
    usort($rows, fn($a, $b) => $b['marks'] <=> $a['marks']);
    $best = $rows[0]; $worst = end($rows);
    $L[] = "- **Overall:** " . ($s['complete']
        ? "SGPA " . number_format($s['sgpa'], 2) . " (" . ($s['status'] === 'pass' ? 'pass' : 'fail — ' . $s['fails'] . ' subject(s) below ' . PASS_MARK) . ")"
        : $s['entered'] . " subjects entered so far, average {$s['avg']}%.");
    if ($c['group']) $L[] = "- **Group:** clustered as “{$c['group']['label']}” based on the full mark profile.";
    $L[] = "- **Strength:** {$best['name']} ({$best['marks']}).";
    $L[] = "- **Focus area:** {$worst['name']} ({$worst['marks']})" . ($worst['marks'] < PASS_MARK ? " — below the pass mark." : ".");
    if ($c['plan']) { $p = $c['plan'][0];
        $L[] = "- **Quickest win:** +{$p['need']} marks in {$p['subject']} moves {$p['from']} → {$p['to']} (SGPA +" . number_format($p['gain'], 2) . ")."; }
    foreach (array_slice($c['anoms'], 0, 2) as $a)
        $L[] = "- **Check this:** {$a['subject']} = {$a['marks']} is far from the ~{$a['expected']} expected from the other results. Verify the entry or look for a cause.";
    if ($c['pred'] && $c['pred']['full'])
        $L[] = "- **Projection:** if remaining subjects follow similar students, SGPA ≈ " . number_format($c['pred']['sgpa'], 2) . ($c['pred']['fails'] ? " with " . $c['pred']['fails'] . " subject(s) at risk." : ", no subject at risk.");
    return implode("\n", $L);
}
