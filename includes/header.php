<?php
// Expects $pageTitle and $activeNav ('dashboard'|'add_student'|'analytics')
$pageTitle = $pageTitle ?? 'SPPU Grade Tracker';
$activeNav = $activeNav ?? '';
$nav = [
    'dashboard'   => ['index.php',       'Students',    '<path d="M3 5h18M3 12h18M3 19h12"/>'],
    'add_student' => ['add_student.php', 'Add student', '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6M19 8v6M16 11h6"/>'],
    'ai'          => ['ai_insights.php', 'AI insights', '<path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>'],
    'analytics'   => ['analytics.php',   'Analytics',   '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>'],
];
$nav['import'] = ['import.php', 'Import CSV', '<path d="M12 15V3m0 0L8 7m4-4l4 4M4 15v4a2 2 0 002 2h12a2 2 0 002-2v-4"/>'];
if (isAdmin()) $nav['subjects'] = ['manage_subjects.php', 'Subjects', '<path d="M4 5a2 2 0 012-2h13v16H6a2 2 0 00-2 2zM4 19a2 2 0 012-2h13"/>'];
if (isAdmin()) $nav['diagnose'] = ['diagnose.php', 'System check', '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>'];
if (isAdmin()) $nav['users'] = ['manage_users.php', 'Teachers', '<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6M17 11l2 2 4-4"/>'];
$me = currentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> · SPPU Grade Tracker</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@500;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<script>document.documentElement.dataset.theme = localStorage.getItem('sgt-theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');</script>
</head>
<body>
<div class="shell">
  <aside class="side" id="side">
    <div class="brand">
      <span class="brand-mark">S</span>
      <div><strong>Grade Tracker</strong><small>SPPU · Computer Engineering</small></div>
    </div>
    <nav class="side-nav" aria-label="Main">
      <?php foreach ($nav as $key => [$href, $label, $icon]): ?>
        <a href="<?= $href ?>" class="<?= $activeNav === $key ? 'active' : '' ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $icon ?></svg>
          <?= $label ?>
        </a>
      <?php endforeach; ?>
      <a href="export_csv.php">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m0 0l-4-4m4 4l4-4M4 21h16"/></svg>
        Export CSV
      </a>
    </nav>
    <div class="side-foot">
      <form method="POST" action="set_term.php" class="term-box" aria-label="Choose semester and year">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e(basename($_SERVER['SCRIPT_NAME']) . (($_SERVER['QUERY_STRING'] ?? '') !== '' && $_SERVER['REQUEST_METHOD'] === 'GET' ? '?' . $_SERVER['QUERY_STRING'] : '')) ?>">
        <span>Viewing</span>
        <div class="term-row">
          <select name="sem" aria-label="Semester" onchange="this.form.submit()"><?php foreach (availableTerms()['sems'] as $sv): ?><option value="<?= $sv ?>" <?= $sv === termSem() ? 'selected' : '' ?>>Sem <?= $sv ?></option><?php endforeach; ?></select>
          <select name="year" aria-label="Exam year" onchange="this.form.submit()"><?php foreach (availableTerms()['years'] as $yv): ?><option value="<?= $yv ?>" <?= $yv === termYear() ? 'selected' : '' ?>><?= $yv ?></option><?php endforeach; ?></select>
        </div>
        <noscript><button class="btn btn-sm">Go</button></noscript>
      </form>
      <div class="user-box">
        <?= avatar($me['name']) ?>
        <div><strong><?= e($me['name']) ?></strong><small><?= e($me['role']) ?> · <a href="change_password.php">password</a></small></div>
        <form method="POST" action="logout.php"><?= csrf_field() ?><button class="icon-btn" title="Sign out" aria-label="Sign out"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg></button></form>
      </div>
      <button class="theme-btn" id="themeBtn" type="button" aria-label="Toggle dark mode">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
        <span>Dark mode</span>
      </button>
    </div>
  </aside>

  <div class="main-wrap">
    <header class="mobile-bar">
      <button id="menuBtn" type="button" aria-label="Open menu"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
      <strong>Grade Tracker</strong>
    </header>
    <main class="container">
<?php if ($flash = getFlash()): ?>
      <div class="toast toast-<?= e($flash['type']) ?>" role="status"><?= $flash['msg'] ?></div>
<?php endif; ?>
