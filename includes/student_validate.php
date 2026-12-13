<?php
/** Reads + validates POSTed student fields. Returns [$old, $errors]. */
function readStudentPost(): array {
    $old = [];
    foreach (['name','roll_no','email','division'] as $k) $old[$k] = trim($_POST[$k] ?? '');
    $errors = [];
    if (!csrf_ok()) $errors[] = 'Your session expired. Please submit the form again.';
    if ($old['name'] === '')    $errors[] = 'Enter the student’s name.';
    if ($old['roll_no'] === '') $errors[] = 'Enter a roll number.';
    if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL))
        $errors[] = 'Enter a valid email address, or leave it empty.';
    if (!in_array($old['division'], ['', 'A', 'B', 'C', 'D'], true)) $errors[] = 'Pick a division from the list.';
    return [$old, $errors];
}
