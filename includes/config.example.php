<?php
// ── DB credentials — change to match your XAMPP setup ────────
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'sppu_grade_tracker');

// ── Default term (each user can switch terms in the sidebar) ─
define('DEFAULT_YEAR', 2024);   // term shown when someone first signs in
define('DEFAULT_SEM', 5);       // (switch terms any time from the sidebar)
define('PASS_MARK', 40);

// ── Optional AI assistant (Claude). Leave empty to use offline ML only.
// Get a key at console.anthropic.com. Better: set env var ANTHROPIC_API_KEY.
define('ANTHROPIC_API_KEY', getenv('ANTHROPIC_API_KEY') ?: '');
define('AI_MODEL', 'claude-sonnet-5-5');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_start();
}

// ── Term (exam year + semester) chosen by the signed-in user ──
function termYear(): int { return (int)($_SESSION['term']['year'] ?? DEFAULT_YEAR); }
function termSem(): int  { return (int)($_SESSION['term']['sem']  ?? DEFAULT_SEM); }
function termLabel(): string { return 'Semester ' . termSem() . ' · ' . termYear(); }
/** Years and semesters that can be selected. Semesters come from the Subjects table. */
function availableTerms(): array {
    $db = getDB(); $sems = []; $years = [DEFAULT_YEAR, termYear()];
    foreach ($db->query("SELECT DISTINCT semester FROM subjects ORDER BY semester") as $r) $sems[] = (int)$r['semester'];
    foreach ($db->query("SELECT DISTINCT exam_year FROM results") as $r) $years[] = (int)$r['exam_year'];
    $years = range(min($years), max($years) + 1);
    return ['years' => array_reverse($years), 'sems' => $sems ?: [DEFAULT_SEM]];
}
/** Only allow redirects to this app's own pages (blocks open-redirect tricks). */
function safeNext(string $n): string {
    if (preg_match('/^[a-z_]+\.php(\?[A-Za-z0-9=&_%.\-]*)?$/', $n)
        && is_file(dirname(__DIR__) . '/' . strtok($n, '?'))
        && !in_array(strtok($n, '?'), ['login.php', 'logout.php', 'set_term.php'], true)) return $n;
    return 'index.php';
}

function getDB(): mysqli {
    static $conn = null;
    if ($conn === null) {
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            die('<div style="font-family:system-ui;max-width:520px;margin:12vh auto;padding:24px;border:1px solid #f3c1c8;border-radius:12px;background:#fff5f6;color:#7a1f2c">
                <h2>Can\'t reach the database</h2>
                <p style="margin:8px 0">' . htmlspecialchars($conn->connect_error) . '</p>
                <p>Start MySQL in XAMPP, import <code>database.sql</code>, and check <code>includes/config.php</code>.</p></div>');
        }
        $conn->set_charset('utf8mb4');
        // Older installs: add the per-semester column once (needs ALTER permission; harmless if it already exists).
        if (empty($_SESSION['schema_ok'])) {
            $has = $conn->query("SHOW COLUMNS FROM subjects LIKE 'semester'");
            if ($has && $has->num_rows === 0) @$conn->query("ALTER TABLE subjects ADD COLUMN semester TINYINT NOT NULL DEFAULT 5");
            $_SESSION['schema_ok'] = true;
        }
    }
    return $conn;
}

// ── SPPU grading ─────────────────────────────────────────────
function getGrade(int $marks): array {
    if ($marks >= 90) return ['grade' => 'O',  'point' => 10, 'label' => 'Outstanding'];
    if ($marks >= 80) return ['grade' => 'A+', 'point' => 9,  'label' => 'Excellent'];
    if ($marks >= 70) return ['grade' => 'A',  'point' => 8,  'label' => 'Very Good'];
    if ($marks >= 60) return ['grade' => 'B+', 'point' => 7,  'label' => 'Good'];
    if ($marks >= 50) return ['grade' => 'B',  'point' => 6,  'label' => 'Average'];
    if ($marks >= 40) return ['grade' => 'C',  'point' => 5,  'label' => 'Pass'];
    return                   ['grade' => 'F',  'point' => 0,  'label' => 'Fail'];
}
function gradeFromSGPA(float $s): array {      // SGPA (0-10) -> nearest grade band
    return getGrade($s >= 9 ? 90 : ($s >= 8 ? 80 : ($s >= 7 ? 70 : ($s >= 6 ? 60 : ($s >= 5 ? 50 : ($s >= 4 ? 40 : 0))))));
}
function gradeClass(string $grade): string {
    $map = ['O'=>'o','A+'=>'aplus','A'=>'a','B+'=>'bplus','B'=>'b','C'=>'c','F'=>'f'];
    return 'g-' . ($map[$grade] ?? 'f');
}
function gradeChip(int $marks): string {
    $g = getGrade($marks);
    return '<span class="chip ' . gradeClass($g['grade']) . '">' . e($g['grade']) . '</span>';
}
function calcSGPA(array $results): float {
    $cr = 0; $w = 0;
    foreach ($results as $r) {
        $w  += getGrade((int)$r['marks'])['point'] * (int)$r['credits'];
        $cr += (int)$r['credits'];
    }
    return $cr > 0 ? round($w / $cr, 2) : 0.0;
}

// ── Data helpers ─────────────────────────────────────────────
function getSubjects(): array {
    static $cache = [];
    $sem = termSem();
    if (!isset($cache[$sem])) {
        $st = getDB()->prepare("SELECT * FROM subjects WHERE semester = ? ORDER BY id");
        $st->bind_param('i', $sem); $st->execute();
        $cache[$sem] = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    }
    return $cache[$sem];
}

/** One query -> every student with totals, SGPA, status and class rank. */
function getSummaries(): array {
    $db = getDB(); $need = count(getSubjects());
    $y = termYear(); $s = termSem();
    $st = $db->prepare("SELECT st.id, st.name, st.roll_no, st.email, st.division, r.marks, sub.credits
        FROM students st
        LEFT JOIN results r   ON r.student_id = st.id AND r.exam_year = ? AND r.semester = ?
        LEFT JOIN subjects sub ON sub.id = r.subject_id
        ORDER BY st.roll_no");
    $st->bind_param('ii', $y, $s);
    $st->execute();
    $out = [];
    $q = $st->get_result();
    while ($row = $q->fetch_assoc()) {
        $id = (int)$row['id'];
        if (!isset($out[$id])) {
            $out[$id] = ['id'=>$id,'name'=>$row['name'],'roll_no'=>$row['roll_no'],'email'=>$row['email'],
                'division'=>$row['division'],'entered'=>0,'sum'=>0,'wp'=>0,'cr'=>0,'fails'=>0];
        }
        if ($row['marks'] !== null) {
            $m = (int)$row['marks']; $c = (int)$row['credits'];
            $out[$id]['entered']++; $out[$id]['sum'] += $m;
            $out[$id]['wp'] += getGrade($m)['point'] * $c; $out[$id]['cr'] += $c;
            if ($m < PASS_MARK) $out[$id]['fails']++;
        }
    }
    foreach ($out as &$o) {
        $o['complete'] = $need > 0 && $o['entered'] === $need;
        $o['avg']  = $o['entered'] ? round($o['sum'] / $o['entered'], 1) : 0;
        $o['sgpa'] = $o['cr'] ? round($o['wp'] / $o['cr'], 2) : 0;
        $o['status'] = !$o['complete'] ? 'incomplete' : ($o['fails'] ? 'fail' : 'pass');
        $o['rank'] = null;
    }
    unset($o);
    $ranked = array_filter($out, fn($o) => $o['complete']);
    uasort($ranked, fn($a, $b) => [$b['sgpa'], $b['avg']] <=> [$a['sgpa'], $a['avg']]);
    $pos = 0; $prev = null; $rank = 0;
    foreach ($ranked as $id => $o) {
        $pos++;
        if ($prev === null || [$o['sgpa'], $o['avg']] !== $prev) $rank = $pos;
        $out[$id]['rank'] = $rank; $prev = [$o['sgpa'], $o['avg']];
    }
    return $out;
}

// ── Output / misc helpers ────────────────────────────────────
function e($val): string { return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8'); }
function initials(string $n): string {
    $p = preg_split('/\s+/', trim($n));
    $i = mb_substr($p[0] ?? '', 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : mb_substr($p[0] ?? '', 1, 1));
    return mb_strtoupper($i);
}
function hue(string $s): int { return crc32($s) % 360; }
function avatar(string $name, string $size = ''): string {
    return '<span class="avatar ' . $size . '" style="--h:' . hue($name) . '">' . e(initials($name)) . '</span>';
}
function ordinal(int $n): string {
    $s = ['th','st','nd','rd']; $v = $n % 100;
    return $n . ($s[($v - 20) % 10] ?? $s[$v] ?? $s[0]);
}

// ── CSRF ─────────────────────────────────────────────────────
function csrf_field(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}
function csrf_ok(): bool {
    return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
}

// ── Flash messages ───────────────────────────────────────────
function setFlash(string $msg, string $type = 'success'): void {
    $_SESSION['flash'] = $msg; $_SESSION['flash_type'] = $type;
}
function getFlash(): ?array {
    if (!isset($_SESSION['flash'])) return null;
    $f = ['msg' => $_SESSION['flash'], 'type' => $_SESSION['flash_type'] ?? 'success'];
    unset($_SESSION['flash'], $_SESSION['flash_type']);
    return $f;
}

// ── Authentication ───────────────────────────────────────────
function currentUser(): ?array { return $_SESSION['user'] ?? null; }
function isAdmin(): bool { return (currentUser()['role'] ?? '') === 'admin'; }

/** Send visitors who aren't logged in to login.php (JSON 401 for the AI endpoint). */
function require_login(): void {
    $self = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($u = currentUser()) {
        // Re-check the account on every request, so deleting a teacher, changing a role or
        // resetting a password takes effect immediately, even for sessions that are already open.
        $st = getDB()->prepare("SELECT username, display_name, role, must_change FROM users WHERE id = ?");
        $st->bind_param('i', $u['id']); $st->execute();
        if ($fresh = $st->get_result()->fetch_assoc()) {
            $_SESSION['user'] = ['id' => (int)$u['id'], 'username' => $fresh['username'], 'name' => $fresh['display_name'],
                                 'role' => $fresh['role'], 'must_change' => (int)$fresh['must_change']];
            $u = $_SESSION['user'];
        } else {
            $_SESSION = []; session_destroy(); session_start();   // account was deleted
            $u = null;
        }
    }
    if ($u) {
        if (!empty($u['must_change']) && !in_array($self, ['change_password.php', 'logout.php'], true)) {
            header('Location: change_password.php'); exit;
        }
        return;
    }
    if ($self === 'ai_api.php') {
        http_response_code(401); header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Please sign in again.']); exit;
    }
    $next = ($_SERVER['REQUEST_METHOD'] === 'GET')
        ? '?next=' . urlencode($self . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '')) : '';
    header('Location: login.php' . $next); exit;
}
function require_admin(): void {
    if (!isAdmin()) { setFlash('Only administrators can open that page.', 'error'); header('Location: index.php'); exit; }
}

// Every page is private unless it declares PUBLIC_PAGE (only login.php does).
if (PHP_SAPI !== 'cli' && !defined('PUBLIC_PAGE')) require_login();

// ── Semester history and CGPA ────────────────────────────────
/** Per-term SGPA for one student plus CGPA over their complete semesters. */
function getHistory(int $sid): array {
    $db = getDB();
    $need = [];
    foreach ($db->query("SELECT semester, COUNT(*) c FROM subjects GROUP BY semester") as $r) $need[(int)$r['semester']] = (int)$r['c'];
    $st = $db->prepare("SELECT r.exam_year y, r.semester s, r.marks, sub.credits FROM results r
                        JOIN subjects sub ON sub.id = r.subject_id WHERE r.student_id = ? ORDER BY y, s");
    $st->bind_param('i', $sid); $st->execute();
    $terms = [];
    foreach ($st->get_result() as $r) {
        $k = $r['y'] . '-' . $r['s'];
        $terms[$k] ??= ['year' => (int)$r['y'], 'sem' => (int)$r['s'], 'wp' => 0, 'cr' => 0, 'n' => 0, 'fails' => 0, 'sum' => 0];
        $m = (int)$r['marks']; $c = (int)$r['credits'];
        $terms[$k]['wp'] += getGrade($m)['point'] * $c; $terms[$k]['cr'] += $c; $terms[$k]['n']++; $terms[$k]['sum'] += $m;
        if ($m < PASS_MARK) $terms[$k]['fails']++;
    }
    $wp = $cr = 0;
    foreach ($terms as &$t) {
        $t['complete'] = ($need[$t['sem']] ?? 0) > 0 && $t['n'] === $need[$t['sem']];
        $t['sgpa'] = $t['cr'] ? round($t['wp'] / $t['cr'], 2) : 0;
        $t['total'] = $need[$t['sem']] ?? 0;
        if ($t['complete']) { $wp += $t['wp']; $cr += $t['cr']; }
    }
    unset($t);
    return ['terms' => array_values($terms), 'cgpa' => $cr ? round($wp / $cr, 2) : null];
}
