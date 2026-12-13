<?php
require_once 'includes/config.php';
require_once 'includes/student_validate.php';

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT name, roll_no, email, division FROM students WHERE id = ?");
$stmt->bind_param('i', $id); $stmt->execute();
$old = $stmt->get_result()->fetch_assoc();
if (!$old) { setFlash('That student no longer exists.', 'error'); header('Location: index.php'); exit; }
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$old, $errors] = readStudentPost();
    if (!$errors) {
        $u = $db->prepare("UPDATE students SET name=?, roll_no=?, email=?, division=? WHERE id=?");
        $u->bind_param('ssssi', $old['name'], $old['roll_no'], $old['email'], $old['division'], $id);
        if ($u->execute()) {
            setFlash('Saved changes to <strong>' . e($old['name']) . '</strong>.');
            header("Location: view_student.php?id=$id"); exit;
        }
        $errors[] = $db->errno === 1062
            ? 'Roll number <strong>' . e($old['roll_no']) . '</strong> already belongs to another student.'
            : 'Could not save changes. Try again.';
    }
}
$pageTitle = 'Edit ' . $old['name'];
$activeNav = 'dashboard';
include 'includes/header.php';
?>
<div class="page-head"><div><h2>Edit student</h2><p><?= e($old['name']) ?></p></div></div>
<?php
$action = 'edit_student.php?id=' . $id; $submitLabel = 'Save changes'; $cancelHref = 'view_student.php?id=' . $id;
include 'includes/student_form.php';
include 'includes/footer.php';
