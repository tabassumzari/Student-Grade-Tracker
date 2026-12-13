<?php
define('PUBLIC_PAGE', true);
require_once 'includes/config.php';

$next = safeNext((string)($_GET['next'] ?? $_POST['next'] ?? ''));
if (currentUser()) { header('Location: ' . $next); exit; }

const MAX_FAILS = 5; const LOCK_MINUTES = 5;
$error = ''; $username = '';
if (isset($_GET['out'])) $notice = 'You have been signed out.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!csrf_ok()) {
        $error = 'Your session expired. Please try again.';
    } else {
        $db = getDB();
        $st = $db->prepare("SELECT *, COALESCE(GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), locked_until)), 0) AS lock_left FROM users WHERE username = ?");
        $st->bind_param('s', $username); $st->execute();
        $u = $st->get_result()->fetch_assoc();

        if ($u && (int)$u['lock_left'] > 0) {
            $error = 'Too many failed attempts. Try again in ' . ceil($u['lock_left'] / 60) . ' minute(s).';
        } elseif ($u && password_verify($password, $u['password_hash'])) {
            $db->query("UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login = NOW() WHERE id = " . (int)$u['id']);
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                $h = password_hash($password, PASSWORD_DEFAULT);
                $rh = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?"); $uid = (int)$u['id']; $rh->bind_param('si', $h, $uid); $rh->execute();
            }
            session_regenerate_id(true);                 // stops session fixation
            unset($_SESSION['csrf']);
            $_SESSION['user'] = ['id' => (int)$u['id'], 'username' => $u['username'], 'name' => $u['display_name'],
                                 'role' => $u['role'], 'must_change' => (int)$u['must_change']];
            header('Location: ' . ($u['must_change'] ? 'change_password.php' : $next)); exit;
        } else {
            if (!$u) password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG'); // equalise timing
            else {
                $fails = (int)$u['failed_attempts'] + 1; $uid = (int)$u['id'];
                if ($fails >= MAX_FAILS) $db->query("UPDATE users SET failed_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL " . LOCK_MINUTES . " MINUTE) WHERE id = $uid");
                else $db->query("UPDATE users SET failed_attempts = $fails WHERE id = $uid");
            }
            $error = 'Wrong username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign in · SPPU Grade Tracker</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@500;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<script>document.documentElement.dataset.theme = localStorage.getItem('sgt-theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');</script>
</head>
<body>
<main class="login-wrap">
  <div class="login-art" aria-hidden="true">
    <span class="brand-mark">S</span>
    <h1>Grade Tracker</h1>
    <p>Marks, SGPA and class insights for SPPU TE Computer Engineering.</p>
    <div class="art-chips"><span class="chip g-o">O</span><span class="chip g-aplus">A+</span><span class="chip g-a">A</span><span class="chip g-bplus">B+</span><span class="chip g-b">B</span></div>
  </div>
  <form class="login-card" method="POST" action="login.php" autocomplete="on">
    <h2>Teacher sign in</h2>
    <p class="muted sm">Sign in to view and manage student results.</p>
    <?php if ($error): ?><div class="alert" role="alert" style="margin-top:16px"><?= e($error) ?></div>
    <?php elseif (!empty($notice)): ?><div class="ok-note" style="margin-top:16px"><?= e($notice) ?></div><?php endif; ?>
    <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
    <div class="form-group" style="margin-top:18px"><label for="username">Username</label>
      <input type="text" id="username" name="username" value="<?= e($username) ?>" autocomplete="username" autofocus required></div>
    <div class="form-group" style="margin-top:14px"><label for="password">Password</label>
      <div class="pw"><input type="password" id="password" name="password" autocomplete="current-password" required>
        <button type="button" class="pw-toggle" onclick="var i=document.getElementById('password');i.type=i.type==='password'?'text':'password';this.textContent=i.type==='password'?'Show':'Hide'">Show</button></div></div>
    <button class="btn btn-primary" style="width:100%;margin-top:20px;padding:12px">Sign in</button>
  </form>
</main>
</body>
</html>
