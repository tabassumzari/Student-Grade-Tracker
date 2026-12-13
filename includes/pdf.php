<?php
/**
 * MiniPDF: a tiny, dependency-free PDF writer (A4, standard Helvetica fonts, WinAnsi text).
 * Coordinates are in points, measured from the TOP-LEFT of the page.
 */
class MiniPDF {
    public const W = 595.28; public const H = 841.89;
    private array $pages = []; private int $cur = -1; private string $title;
    private static ?array $reg = null, $bold = null;

    public function __construct(string $title = 'Document') { $this->title = $title; }

    private static function widths(bool $bold): array {
        if (self::$reg === null) {
            self::$reg = array_merge([278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278], array_fill(0, 10, 556),
                [278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611],
                [278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500],
                [334,260,334,584]);
            self::$bold = array_merge([278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278], array_fill(0, 10, 556),
                [333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611],
                [333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500],
                [389,280,389,584]);
        }
        return $bold ? self::$bold : self::$reg;
    }
    /** Convert UTF-8 to the single-byte encoding the PDF fonts use ('?' for unsupported letters). */
    public static function enc(string $s): string {
        $s = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', str_replace(["\r", "\n", "\t"], ' ', $s));
        return mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    }
    public function width(string $s, float $size, bool $bold = false): float {
        $w = self::widths($bold); $t = 0;
        foreach (str_split(self::enc($s)) as $ch) { $o = ord($ch); $t += ($o >= 32 && $o <= 126) ? $w[$o - 32] : 556; }
        return $t * $size / 1000;
    }
    /** Shorten text with "..." so it fits in $maxW points. */
    public function fit(string $s, float $size, bool $bold, float $maxW): string {
        if ($this->width($s, $size, $bold) <= $maxW) return $s;
        while ($s !== '' && $this->width($s . '...', $size, $bold) > $maxW) $s = mb_substr($s, 0, -1);
        return rtrim($s) . '...';
    }
    public function addPage(): void { $this->pages[] = ''; $this->cur = count($this->pages) - 1; }
    public function pageCount(): int { return count($this->pages); }
    private function op(string $o): void { $this->pages[$this->cur] .= $o . "\n"; }
    private static function c(array $rgb): string { return sprintf('%.3f %.3f %.3f', $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255); }

    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, array $rgb = [20, 26, 51], string $align = 'L'): void {
        if ($s === '') return;
        $w = $this->width($s, $size, $bold);
        if ($align === 'R') $x -= $w; elseif ($align === 'C') $x -= $w / 2;
        $e = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::enc($s));
        $this->op(sprintf('BT /%s %.2f Tf %s rg %.2f %.2f Td (%s) Tj ET', $bold ? 'F2' : 'F1', $size, self::c($rgb), $x, self::H - $y, $e));
    }
    public function rect(float $x, float $y, float $w, float $h, ?array $fill = null, ?array $stroke = null, float $lw = 0.6): void {
        $y = self::H - $y - $h; $o = sprintf('%.2f %.2f %.2f %.2f re', $x, $y, $w, $h);
        if ($fill && $stroke) $this->op(sprintf('%s rg %s RG %.2f w %s B', self::c($fill), self::c($stroke), $lw, $o));
        elseif ($fill) $this->op(sprintf('%s rg %s f', self::c($fill), $o));
        elseif ($stroke) $this->op(sprintf('%s RG %.2f w %s S', self::c($stroke), $lw, $o));
    }
    public function line(float $x1, float $y1, float $x2, float $y2, array $rgb = [225, 230, 241], float $lw = 0.6): void {
        $this->op(sprintf('%s RG %.2f w %.2f %.2f m %.2f %.2f l S', self::c($rgb), $lw, $x1, self::H - $y1, $x2, self::H - $y2));
    }

    public function output(): string {
        $n = count($this->pages); $objs = [];
        $kids = []; for ($i = 0; $i < $n; $i++) $kids[] = (5 + 2 * $i) . ' 0 R';
        $info = 5 + 2 * $n;
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $n . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        foreach ($this->pages as $i => $content) {
            $objs[5 + 2 * $i] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::W, self::H, 6 + 2 * $i);
            $data = $content; $flt = '';
            if (function_exists('gzcompress')) { $data = gzcompress($content, 6); $flt = ' /Filter /FlateDecode'; }
            $objs[6 + 2 * $i] = '<< /Length ' . strlen($data) . $flt . " >>\nstream\n" . $data . "\nendstream";
        }
        $t = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::enc($this->title));
        $objs[$info] = '<< /Title (' . $t . ') /Producer (SPPU Grade Tracker) /CreationDate (D:' . date('YmdHis') . ') >>';
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off = [];
        foreach ($objs as $id => $body) { $off[$id] = strlen($out); $out .= "$id 0 obj\n$body\nendobj\n"; }
        $x = strlen($out);
        $out .= "xref\n0 " . ($info + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $info; $i++) $out .= sprintf("%010d 00000 n \n", $off[$i]);
        return $out . "trailer\n<< /Size " . ($info + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$x\n%%EOF\n";
    }
}

/** Everything needed to print marksheets for the current term in two queries. */
function pdfTermData(): array {
    $db = getDB(); $y = termYear(); $s = termSem();
    $st = $db->prepare("SELECT r.student_id, sub.id AS sid, sub.code, sub.name, sub.credits, r.marks
        FROM results r JOIN subjects sub ON sub.id = r.subject_id WHERE r.exam_year = ? AND r.semester = ? ORDER BY sub.id");
    $st->bind_param('ii', $y, $s); $st->execute();
    $rows = []; $acc = [];
    foreach ($st->get_result() as $r) {
        $rows[(int)$r['student_id']][] = $r;
        $acc[(int)$r['sid']][] = (int)$r['marks'];
    }
    $avg = array_map(fn($a) => array_sum($a) / count($a), $acc);
    return ['sum' => getSummaries(), 'rows' => $rows, 'avg' => $avg];
}

/** Draw one student's statement of marks on a new page. */
function pdfMarksheet(MiniPDF $p, array $s, array $rows, array $avg, ?float $cgpa, int $classN): void {
    $ink = [20, 26, 51]; $mut = [101, 112, 137]; $brand = [61, 90, 241]; $pass = [15, 157, 116]; $fail = [214, 69, 93]; $line = [225, 230, 241]; $soft = [246, 248, 252];
    $L = 40; $R = MiniPDF::W - 40; $cw = $R - $L;
    $p->addPage();
    // header band
    $p->rect(0, 0, MiniPDF::W, 92, [18, 24, 56]);
    $p->rect(0, 92, MiniPDF::W, 4, [245, 165, 36]);
    $p->text($L, 46, 'SPPU Grade Tracker', 22, true, [255, 255, 255]);
    $p->text($L, 68, 'Statement of Marks', 11, false, [185, 193, 224]);
    $p->text($R, 46, 'Semester ' . termSem(), 16, true, [255, 255, 255], 'R');
    $p->text($R, 68, 'Exam year ' . termYear(), 11, false, [185, 193, 224], 'R');
    // student
    $p->text($L, 130, $p->fit($s['name'], 20, true, $cw), 20, true, $ink);
    $meta = 'Roll No: ' . $s['roll_no'] . ($s['division'] !== '' ? '     Division: ' . $s['division'] : '') . ($s['email'] !== '' ? '     ' . $s['email'] : '');
    $p->text($L, 150, $p->fit($meta, 10.5, false, $cw), 10.5, false, $mut);

    $total = array_sum(array_column($rows, 'marks')); $max = count($rows) * 100;
    $pct = $max ? round($total / $max * 100, 2) : 0;
    $result = !$s['complete'] ? 'INCOMPLETE' : ($s['fails'] ? 'FAIL' : 'PASS');
    $rc = $result === 'PASS' ? $pass : ($result === 'FAIL' ? $fail : [208, 138, 11]);
    $boxes = [['TOTAL MARKS', $total . ' / ' . $max, $ink], ['PERCENTAGE', $pct . '%', $ink], ['SGPA (OUT OF 10)', $s['complete'] ? number_format($s['sgpa'], 2) : '-', $ink], ['RESULT', $result, $rc]];
    $bw = ($cw - 3 * 10) / 4;
    foreach ($boxes as $i => [$lab, $val, $col]) {
        $x = $L + $i * ($bw + 10);
        $p->rect($x, 170, $bw, 56, $soft, $line);
        $p->rect($x, 170, $bw, 3, $i === 3 ? $rc : $brand);
        $p->text($x + 12, 194, $lab, 7.5, true, $mut); $p->text($x + 12, 216, $val, 17, true, $col);
    }
    $extra = [];
    if ($s['rank']) $extra[] = 'Class rank: ' . ordinal($s['rank']) . ' of ' . $classN;
    if ($cgpa !== null) $extra[] = 'CGPA (complete semesters): ' . number_format($cgpa, 2);
    if ($extra) $p->text($L, 246, implode('        ', $extra), 10, true, $ink);

    // table
    $cols = [['Code', 62, 'L'], ['Subject', 205, 'L'], ['Credits', 48, 'R'], ['Marks', 48, 'R'], ['Grade', 50, 'R'], ['Points', 46, 'R'], ['Class avg', 56, 'R']];
    $y = 262; $x0 = $L;
    $p->rect($L, $y, $cw, 24, [232, 236, 248]);
    $x = $x0; foreach ($cols as [$h, $w, $a]) { $p->text($a === 'R' ? $x + $w - 8 : $x + 8, $y + 16, $h, 8.5, true, $mut, $a); $x += $w; }
    $y += 24; $totCr = 0; $wp = 0;
    foreach ($rows as $i => $r) {
        $m = (int)$r['marks']; $g = getGrade($m); $cr = (int)$r['credits']; $totCr += $cr; $wp += $g['point'] * $cr;
        if ($i % 2) $p->rect($L, $y, $cw, 26, $soft);
        $gc = $m < PASS_MARK ? $fail : ($m >= 80 ? $pass : $ink);
        $cells = [$r['code'], $p->fit($r['name'], 10, false, 189), (string)$cr, (string)$m, $g['grade'], (string)$g['point'], isset($avg[$r['sid']]) ? number_format($avg[$r['sid']], 1) : '-'];
        $x = $x0;
        foreach ($cols as $k => [$h, $w, $a]) {
            $bold = $k === 3 || $k === 4;
            $p->text($a === 'R' ? $x + $w - 8 : $x + 8, $y + 17, $cells[$k], 10, $bold, ($k === 3 || $k === 4) ? $gc : ($k === 6 ? $mut : $ink), $a);
            $x += $w;
        }
        $p->line($L, $y + 26, $R, $y + 26); $y += 26;
    }
    if (!$rows) { $p->text($L + $cw / 2, $y + 24, 'No marks entered for this semester.', 10, false, $mut, 'C'); $y += 40; }
    $p->rect($L, $y, $cw, 26, [232, 236, 248]);
    $p->text($L + 8, $y + 17, 'Total', 10, true, $ink);
    $p->text($L + 62 + 205 + 48 - 8, $y + 17, (string)$totCr, 10, true, $ink, 'R');
    $p->text($L + 62 + 205 + 48 + 48 - 8, $y + 17, (string)$total, 10, true, $ink, 'R');
    $y += 26;
    if ($totCr) $p->text($L, $y + 26, sprintf('SGPA = sum(grade point x credits) / sum(credits) = %d / %d = %s', $wp, $totCr, number_format($wp / $totCr, 2)), 9.5, false, $mut);
    if ($s['fails']) $p->text($L, $y + 44, $s['fails'] . ' subject(s) below the pass mark of ' . PASS_MARK . '.', 9.5, true, $fail);

    // grading scale
    $gy = max($y + 70, 640); $p->text($L, $gy, 'SPPU GRADING SCALE', 8, true, $mut);
    $scale = [['O', '90-100', 10], ['A+', '80-89', 9], ['A', '70-79', 8], ['B+', '60-69', 7], ['B', '50-59', 6], ['C', '40-49', 5], ['F', '<40', 0]]; $sw = $cw / 7;
    foreach ($scale as $i => [$gl, $rg, $pt]) {
        $x = $L + $i * $sw; $p->rect($x, $gy + 8, $sw - 6, 40, $soft, $line);
        $p->text($x + ($sw - 6) / 2, $gy + 25, $gl, 11, true, $ink, 'C'); $p->text($x + ($sw - 6) / 2, $gy + 40, $rg . '  |  ' . $pt . ' pts', 7.5, false, $mut, 'C');
    }
    // footer
    $p->line($L, 790, $R, 790);
    $p->text($L, 806, 'Generated ' . date('d M Y, H:i') . ' by ' . (currentUser()['name'] ?? 'system') . '.', 8, false, $mut);
    $p->text($R, 806, 'System-generated statement. Verify against the official university result.', 8, false, $mut, 'R');
}

/** Structural check of a generated PDF. Returns null if fine, or a short description of the problem. */
function pdfSelfCheck(string $bin): ?string {
    if (strncmp($bin, '%PDF-', 5) !== 0) return 'does not start with %PDF-';
    if (substr(rtrim($bin), -5) !== '%%EOF') return 'does not end with %%EOF';
    $sx = strrpos($bin, 'startxref'); if ($sx === false) return 'startxref missing';
    $off = (int)trim(substr($bin, $sx + 9, 12));
    $rows = preg_split('/\n/', substr($bin, $off, 4000));
    if (($rows[0] ?? '') !== 'xref') return 'xref table not where startxref points';
    [, $n] = array_pad(explode(' ', $rows[1] ?? ''), 2, 0); $n = (int)$n;
    for ($i = 1; $i < $n; $i++) {
        $o = (int)substr($rows[2 + $i] ?? '', 0, 10);
        if (strncmp(substr($bin, $o, 12), $i . ' 0 obj', strlen($i . ' 0 obj')) !== 0) return "object $i is not at its xref offset";
    }
    return null;
}
 
