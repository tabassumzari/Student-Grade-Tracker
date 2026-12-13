<?php
require_once 'includes/config.php';
require_once 'includes/student_validate.php';

$errors = [];
$old = ['name'=>'','roll_no'=>'','email'=>'','division'=>''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$old, $errors] = readStudentPost();
    if (!$errors) {
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO students (name, roll_no, email, division) VALUES (?, ?, ?, ?)");
        $stmt->bind_param('ssss', $old['name'], $old['roll_no'], $old['email'], $old['division']);
        if ($stmt->execute()) {
            $newId = $db->insert_id;
            setFlash('<strong>' . e($old['name']) . '</strong> added. Now enter their marks.');
            header("Location: add_result.php?id=$newId");
            exit;
        }
        $errors[] = $db->errno === 1062
            ? 'Roll number <strong>' . e($old['roll_no']) . '</strong> already belongs to another student.'
            : 'Could not save the student. Try again.';
    }
}

$pageTitle = 'Add student';
$activeNav = 'add_student';
include 'includes/header.php';
?>
<div class="page-head"><div><h2>Add student</h2><p>Create the record first, then enter marks.</p></div></div>
<?php
$action = 'add_student.php'; $submitLabel = 'Save and enter marks'; $cancelHref = 'index.php';
include 'includes/student_form.php';
include 'includes/footer.php';
