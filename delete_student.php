<?php
require_once 'includes/config.php';
// Deleting changes data, so it only works via POST with a valid CSRF token.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) {
    setFlash('Delete cancelled: the request could not be verified.', 'error');
    header('Location: index.php'); exit;
}
$id = (int)($_POST['id'] ?? 0);
$db = getDB();
$stmt = $db->prepare("SELECT name FROM students WHERE id = ?");
$stmt->bind_param('i', $id); $stmt->execute();
if ($row = $stmt->get_result()->fetch_assoc()) {
    $del = $db->prepare("DELETE FROM students WHERE id = ?");
    $del->bind_param('i', $id);
    $del->execute()
        ? setFlash('Deleted <strong>' . e($row['name']) . '</strong>.')
        : setFlash('Could not delete the student. Try again.', 'error');
}
header('Location: index.php');
exit;
