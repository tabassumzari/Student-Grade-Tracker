<?php
require_once 'includes/config.php';
$db = getDB(); $me = currentUser(); $errors = [];
$forced = !empty($me['must_change']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? ''); $con = (string)($_POST['confirm'] ?? '');
    if (!csrf_ok()) $errors[] = 'Your session expired. Please try again.';
    $st = $db->prepare("SELECT password_hash FROM users WHERE id = ?"); $st->bind_param('i', $me['id']); $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if (!$row || !password_verify($cur, $row['password_hash'])) $errors[] = 'Your current password is incorrect.';
    if (strlen($new) < 8) $errors[] = 'The new password must be at least 8 characters.';
    if ($new === $cur) $errors[] = 'Choose a password different from the current one.';
    if (in_array(strtolower($new), ['admin123', 'password', '12345678', 'password1'], true)) $errors[] = 'That password is too easy to guess.';
    if ($new !== $con) $errors[] = 'The two new passwords do not match.';
    if (!$errors) {
        $h = password_hash($new, PASSWORD_DEFAULT);
        $u = $db->prepare("UPDATE users SET password_hash = ?, must_change = 0 WHERE id = ?"); $u->bind_param('si', $h, $me['id']); $u->execute();
        session_regenerate_id(true);
        $_SESSION['user']['must_change'] = 0;
        setFlash('Password updated.');
        header('Location: index.php'); exit;
    }
}
$pageTitle = 'Change password'; $activeNav = '';
include 'includes/header.php';
?>
<div class="page-head"><div><h2>Change password</h2><p><?= $forced ? 'Choose a new password before you continue.' : 'Signed in as ' . e($me['username']) . '.' ?></p></div></div>
<?php if ($errors): ?><div class="alert" role="alert"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div><?php endif; ?>
<div class="card form-card"><form method="POST" action="change_password.php">
  <?= csrf_field() ?>
  <div class="form-grid" style="grid-template-columns:1fr">
    <div class="form-group"><label for="current">Current password</label><input type="password" id="current" name="current" autocomplete="current-password" required autofocus></div>
    <div class="form-group"><label for="new">New password</label><input type="password" id="new" name="new" autocomplete="new-password" minlength="8" required><span class="hint">At least 8 characters.</span></div>
    <div class="form-group"><label for="confirm">Repeat new password</label><input type="password" id="confirm" name="confirm" autocomplete="new-password" required></div>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Update password</button><?php if (!$forced): ?><a href="index.php" class="btn">Cancel</a><?php endif; ?></div>
</form></div>
<?php include 'includes/footer.php'; ?>
