mysqladmin ping --silent 2>/dev/null || { mkdir -p /run/mysqld; chown mysql:mysql /run/mysqld; nohup mysqld_safe >/tmp/mysqld.log 2>&1 & for i in $(seq 1 40); do mysqladmin ping --silent 2>/dev/null && break; sleep 1; done; }
curl -s -o /dev/null http://127.0.0.1:8099/index.php || { cd /home/claude/sgt; nohup php -d display_errors=1 -d error_reporting=E_ALL -S 127.0.0.1:8099 >/tmp/php.log 2>&1 & sleep 2; }
mysql -uroot < /home/claude/sgt/database.sql
dologin(){ rm -f $1; local T=$(curl -s -c $1 "$B/login.php" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'); curl -s -b $1 -c $1 -o /dev/null --data-urlencode "csrf=$T" -d "username=admin&password=admin123" "$B/login.php"; }
seedauth(){ mysql -uroot -e "UPDATE sppu_grade_tracker.users SET must_change=0, failed_attempts=0, locked_until=NULL, password_hash='$(php -r "echo password_hash('admin123', PASSWORD_DEFAULT);")' WHERE username='admin'"; }
B=http://127.0.0.1:8099; J=/tmp/cj3; seedauth; dologin $J
tok(){ curl -s -b $J -c $J "$B/$1" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
P=0; F=0
pass(){ echo "PASS  $1"; P=$((P+1)); }; failt(){ echo "FAIL  $1"; F=$((F+1)); }
chk(){ [ "$1" = "$2" ] && pass "$3" || failt "$3 (got '$1', want '$2')"; }
q(){ mysql -uroot -N -e "USE sppu_grade_tracker; $1"; }
T=$(tok add_student.php)
curl -s -b $J -c $J -o /tmp/o -d "name=X&roll_no=T1" $B/add_student.php; grep -q "session expired" /tmp/o && pass "add_student rejects missing CSRF" || failt "csrf add_student"
curl -s -b $J -c $J -o /tmp/o --data-urlencode "csrf=$T" -d "name=&roll_no=&email=bad" $B/add_student.php
grep -q "Enter the student" /tmp/o && grep -q "Enter a roll number" /tmp/o && grep -q "valid email" /tmp/o && pass "validation messages (name/roll/email)" || failt "validation"
curl -s -b $J -c $J -o /tmp/o --data-urlencode "csrf=$T" -d "name=Dup&roll_no=21CE001" $B/add_student.php
grep -q "already belongs" /tmp/o && pass "duplicate roll_no handled" || failt "duplicate roll"
curl -s -b $J -c $J -o /dev/null -w "%{redirect_url}" --data-urlencode "csrf=$T" --data-urlencode "name=<script>alert(1)</script>Test" -d "roll_no=99TEST&division=D" $B/add_student.php > /tmp/loc
NID=$(q "SELECT id FROM students WHERE roll_no='99TEST'"); [ -n "$NID" ] && pass "student inserted (id $NID) -> $(sed 's#.*/##' /tmp/loc)" || failt "insert"
curl -s -b $J "$B/index.php" | grep -q "<script>alert(1)" && failt "XSS leaks on index" || pass "XSS payload escaped on index"
T=$(tok "add_result.php?id=$NID")
curl -s -b $J -c $J -o /tmp/o --data-urlencode "csrf=$T" -d "marks_1=101&marks_2=abc&marks_3=-5&marks_4=50&marks_5=50&marks_6=" "$B/add_result.php?id=$NID"
chk "$(grep -o 'Enter whole-number marks' /tmp/o | wc -l)" "4" "marks validation rejects 101/abc/-5/blank"
chk "$(q "SELECT COUNT(*) FROM results WHERE student_id=$NID")" "0" "nothing saved on invalid input"
curl -s -b $J -c $J -o /dev/null --data-urlencode "csrf=$T" -d "marks_1=95&marks_2=85&marks_3=75&marks_4=65&marks_5=55&marks_6=45" "$B/add_result.php?id=$NID"
chk "$(q "SELECT COUNT(*) FROM results WHERE student_id=$NID")" "6" "6 marks saved"
curl -s -b $J "$B/view_student.php?id=$NID" | grep -q ">7.68<" && pass "SGPA = 7.68 (hand-calc 169/22)" || failt "SGPA calc"
curl -s -b $J -c $J -o /dev/null --data-urlencode "csrf=$T" -d "marks_1=30&marks_2=85&marks_3=75&marks_4=65&marks_5=55&marks_6=45" "$B/add_result.php?id=$NID"
chk "$(q "SELECT COUNT(*) FROM results WHERE student_id=$NID")" "6" "UPSERT keeps 6 rows"
chk "$(q "SELECT marks FROM results WHERE student_id=$NID AND subject_id=1")" "30" "UPSERT updated marks"
curl -s -b $J "$B/view_student.php?id=$NID" | grep -q ">FAIL<" && pass "marksheet shows FAIL stamp" || failt "FAIL stamp"
T=$(tok "edit_student.php?id=$NID")
curl -s -b $J -c $J -o /dev/null --data-urlencode "csrf=$T" -d "name=Edited&roll_no=99TEST&email=a@b.co&division=B" "$B/edit_student.php?id=$NID"
chk "$(q "SELECT name FROM students WHERE id=$NID")" "Edited" "edit student saved"
curl -s -b $J -c $J -o /tmp/o --data-urlencode "csrf=$T" -d "name=Edited&roll_no=21CE002" "$B/edit_student.php?id=$NID"; grep -q "already belongs" /tmp/o && pass "edit rejects another student's roll_no" || failt "edit dup"
curl -s -b $J -o /dev/null "$B/delete_student.php?id=$NID"; chk "$(q "SELECT COUNT(*) FROM students WHERE id=$NID")" "1" "GET delete ignored"
curl -s -b $J -c $J -o /dev/null -d "id=$NID" "$B/delete_student.php"; chk "$(q "SELECT COUNT(*) FROM students WHERE id=$NID")" "1" "POST without token ignored"
T=$(tok index.php)
curl -s -b $J -c $J -o /dev/null --data-urlencode "csrf=$T" -d "id=$NID" "$B/delete_student.php"
chk "$(q "SELECT COUNT(*) FROM students WHERE id=$NID")" "0" "POST with token deletes"
chk "$(q "SELECT COUNT(*) FROM results WHERE student_id=$NID")" "0" "ON DELETE CASCADE"
curl -s -b $J "$B/export_csv.php" -D /tmp/h -o /tmp/r.csv; grep -qi "text/csv" /tmp/h && pass "CSV content-type" || failt "csv header"
chk "$(sed 1d /tmp/r.csv | wc -l)" "8" "CSV has 8 student rows"
echo "CSV:"; sed 's/^\xef\xbb\xbf//' /tmp/r.csv | head -9
echo "TOTAL: $P passed, $F failed"
