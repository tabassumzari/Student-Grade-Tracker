<?php
require_once 'includes/config.php';
require_admin();
$db = getDB(); $me = currentUser(); $errors = []; $old = ['username' => '', 'display_name' => '', 'role' => 'teacher'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) { $errors[] = 'Your session expired. Please try again.'; }
    else {
        $act = $_POST['action'] ?? '';
        if ($act === 'add') {
            $old = ['username' => trim($_POST['username'] ?? ''), 'display_name' => trim($_POST['display_name'] ?? ''),
                    'role' => ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'teacher'];
            $pw = (string)($_POST['password'] ?? '');
            if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $old['username'])) $errors[] = 'Username: 3–50 letters, numbers, dot, dash or underscore.';
            if ($old['display_name'] === '') $errors[] = 'Enter the teacher’s name.';
            if (strlen($pw) < 8) $errors[] = 'Temporary password must be at least 8 characters.';
            if (!$errors) {
                $h = password_hash($pw, PASSWORD_DEFAULT);
                $st = $db->prepare("INSERT INTO users (username, display_name, password_hash, role, must_change) VALUES (?,?,?,?,1)");
                $st->bind_param('ssss', $old['username'], $old['display_name'], $h, $old['role']);
                if ($st->execute()) { setFlash('Added <strong>' . e($old['display_name']) . '</strong>. They must set a new password at first sign-in.'); header('Location: manage_users.php'); exit; }
                $errors[] = $db->errno === 1062 ? 'That username is already taken.' : 'Could not add the user.';
            }
        } elseif (in_array($act, ['delete', 'reset'], true)) {
            $id = (int)($_POST['id'] ?? 0);
            if ($act === 'delete') {
                if ($id === (int)$me['id']) $errors[] = 'You cannot delete your own account.';
                else {
                    $admins = (int)$db->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetch_row()[0];
                    $isAdm = $db->query("SELECT role FROM users WHERE id=$id")->fetch_row()[0] ?? '';
                    if ($isAdm === 'admin' && $admins <= 1) $errors[] = 'At least one administrator must remain.';
                    else { $db->query("DELETE FROM users WHERE id = $id"); setFlash('Account removed.'); header('Location: manage_users.php'); exit; }
                }
            } else {
                $pw = (string)($_POST['password'] ?? '');
                if (strlen($pw) < 8) $errors[] = 'Temporary password must be at least 8 characters.';
                else {
                    $h = password_hash($pw, PASSWORD_DEFAULT);
                    $st = $db->prepare("UPDATE users SET password_hash = ?, must_change = 1, failed_attempts = 0, locked_until = NULL WHERE id = ?");
                    $st->bind_param('si', $h, $id); $st->execute();
                    setFlash('Password reset. The teacher must choose a new one at next sign-in.'); header('Location: manage_users.php'); exit;
                }
            }
        }
    }
}
$users = $db->query("SELECT id, username, display_name, role, last_login, locked_until > NOW() AS locked FROM users ORDER BY role, username")->fetch_all(MYSQLI_ASSOC);
$pageTitle = 'Teachers'; $activeNav = 'users';
include 'includes/header.php';
?>
<div class="page-head"><div><h2>Teachers</h2><p>People who can sign in and manage results.</p></div></div>
<?php if ($errors): ?><div class="alert" role="alert"><?php foreach ($errors as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div><?php endif; ?>

<div class="card flush"><div class="table-scroll"><table class="data-table">
  <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Last sign-in</th><th></th></tr></thead><tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td><div class="who"><?= avatar($u['display_name']) ?><strong><?= e($u['display_name']) ?><?= (int)$u['id'] === (int)$me['id'] ? ' <small>(you)</small>' : '' ?></strong></div></td>
      <td><code><?= e($u['username']) ?></code></td>
      <td><span class="badge badge-<?= $u['role'] === 'admin' ? 'pass' : 'incomplete' ?>"><?= e($u['role']) ?></span><?= $u['locked'] ? ' <span class="badge badge-fail">locked</span>' : '' ?></td>
      <td class="muted sm"><?= $u['last_login'] ? e($u['last_login']) : 'Never' ?></td>
      <td><div class="actions">
        <form method="POST" onsubmit="var p=prompt('Temporary password for <?= e($u['username']) ?> (min 8 characters):');if(!p)return false;this.password.value=p;">
          <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="password">
          <button class="btn btn-sm">Reset password</button></form>
        <?php if ((int)$u['id'] !== (int)$me['id']): ?>
        <form method="POST" class="js-delete" data-name="<?= e($u['display_name']) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
          <button class="btn btn-sm btn-danger">Delete</button></form>
        <?php endif; ?>
      </div></td>
    </tr>
  <?php endforeach; ?></tbody></table></div></div>

<div class="card form-card"><div class="card-title">Add a teacher</div>
<form method="POST" action="manage_users.php">
  <?= csrf_field() ?><input type="hidden" name="action" value="add">
  <div class="form-grid">
    <div class="form-group"><label for="display_name">Full name</label><input type="text" id="display_name" name="display_name" value="<?= e($old['display_name']) ?>" required></div>
    <div class="form-group"><label for="username">Username</label><input type="text" id="username" name="username" value="<?= e($old['username']) ?>" autocomplete="off" required></div>
    <div class="form-group"><label for="password">Temporary password</label><input type="text" id="password" name="password" autocomplete="off" minlength="8" required><span class="hint">They’ll be asked to change it at first sign-in.</span></div>
    <div class="form-group"><label for="role">Role</label><select id="role" name="role"><option value="teacher" <?= $old['role'] === 'teacher' ? 'selected' : '' ?>>Teacher</option><option value="admin" <?= $old['role'] === 'admin' ? 'selected' : '' ?>>Administrator (can manage teachers)</option></select></div>
  </div>
  <button class="btn btn-primary">Add teacher</button>
</form></div>
<?php include 'includes/footer.php'; ?>
