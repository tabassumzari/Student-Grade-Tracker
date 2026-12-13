mkdir -p /run/mysqld; chown mysql:mysql /run/mysqld
mysqladmin ping --silent 2>/dev/null || { (mysqld_safe >/tmp/mysqld.log 2>&1 </dev/null &); for i in $(seq 1 40); do mysqladmin ping --silent 2>/dev/null && break; sleep 1; done; }
cd /home/claude/sgt; mkdir -p /tmp/ft
mysql -uroot -e "DROP TABLE IF EXISTS sppu_grade_tracker.users" 2>/dev/null; mysql -uroot < database.sql
HASH=$(php -r "echo password_hash('admin123', PASSWORD_DEFAULT);")
mysql -uroot sppu_grade_tracker -e "UPDATE users SET must_change=0, password_hash='$HASH' WHERE username='admin'; INSERT INTO users(username,display_name,password_hash,role,must_change) VALUES('teach','Teacher One','$HASH','teacher',0)"
pkill -f "php.*8099" 2>/dev/null; sleep 1; (php -d display_errors=1 -d error_reporting=E_ALL -S 127.0.0.1:8099 >/tmp/php.log 2>&1 </dev/null &); sleep 2
B=http://127.0.0.1:8099; P=0; F=0
pass(){ echo "PASS  $1"; P=$((P+1)); }; failt(){ echo "FAIL  $1  -> $2"; F=$((F+1)); }
chk(){ [ "$1" = "$2" ] && pass "$3" || failt "$3" "got '$1' want '$2'"; }
has(){ echo "$1" | grep -qF -- "$2" && pass "$3" || failt "$3" "$(echo "$1" | head -c 200)"; }
hasnt(){ echo "$1" | grep -qF -- "$2" && failt "$3" "found '$2'" || pass "$3"; }
q(){ mysql -uroot -N --default-character-set=utf8mb4 sppu_grade_tracker -e "$1"; }
tokof(){ grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
login(){ rm -f $1; local T=$(curl -s -c $1 "$B/login.php" | tokof); curl -s -b $1 -c $1 -o /dev/null --data-urlencode "csrf=$T" -d "username=${2:-admin}&password=admin123" "$B/login.php"; }
page(){ curl -s -m 15 -b $1 -c $1 "$B/$2"; }
loc(){ curl -s -m 15 -o /dev/null -w "%{redirect_url}" "$@" | sed "s#$B/##"; }
setterm(){ local T=$(page $1 index.php | tokof); curl -s -b $1 -c $1 -o /dev/null --data-urlencode "csrf=$T" -d "sem=$2&year=$3&back=${4:-index.php}" $B/set_term.php; }
A=/tmp/ft/a; login $A

echo "=== 1. Terms: switching and isolation ==="
D=$(page $A index.php); has "$D" 'data-status="pass"' "default term (Sem 5, 2024) loads"; chk "$(echo "$D" | grep -c 'data-status="incomplete"')" "1" "Sem 5: 1 incomplete student (Karan)"
has "$D" 'name="sem"' "sidebar shows semester switcher"; has "$D" '<option value="4"' "Sem 4 offered"; has "$D" '<option value="6"' "Sem 6 offered"; has "$D" '<option value="2023"' "year 2023 offered"
setterm $A 4 2023; D=$(page $A index.php)
chk "$(echo "$D" | grep -c 'data-status="incomplete"')" "2" "Sem 4/2023: 2 students have no marks"
chk "$(echo "$D" | grep -c 'data-status="fail"')" "1" "Sem 4/2023: 1 failed (Amit, 38 in CS401)"
chk "$(echo "$D" | grep -c 'data-status="pass"')" "5" "Sem 4/2023: 5 passed"
has "$(page $A index.php)" "Semester 4 · 2023" "page heading shows the selected term"
has "$(page $A 'view_student.php?id=1')" "7.68" "marksheet for Sem 4 shows that term's SGPA (169/22 = 7.68)"
has "$(page $A 'add_result.php?id=1')" "Engineering Mathematics III" "marks form lists Sem 4 subjects only"
hasnt "$(page $A 'add_result.php?id=1')" "Data Structures &amp; Algorithms" "Sem 5 subjects not shown in Sem 4"
setterm $A 5 2024; has "$(page $A 'view_student.php?id=1')" "8.50" "back to Sem 5: SGPA 8.50"
setterm $A 9 1999; has "$(page $A index.php)" "Semester 5 · 2024" "invalid term (Sem 9 / 1999) rejected, term unchanged"
curl -s -b $A -c $A -o /dev/null -d "sem=4&year=2023" $B/set_term.php; has "$(page $A index.php)" "Semester 5 · 2024" "set_term without CSRF token ignored"
curl -s -b $A -c $A -o /dev/null "$B/set_term.php?sem=4&year=2023"; has "$(page $A index.php)" "Semester 5 · 2024" "set_term via GET ignored"
T=$(page $A index.php | tokof)
chk "$(loc -b $A -c $A --data-urlencode "csrf=$T" -d 'sem=4&year=2023&back=analytics.php' $B/set_term.php)" "analytics.php" "term switch returns to the page you were on"
chk "$(loc -b $A -c $A --data-urlencode "csrf=$T" -d 'sem=5&year=2024&back=http://evil.com' $B/set_term.php)" "index.php" "external 'back' URL ignored"
chk "$(loc -b $A -c $A --data-urlencode "csrf=$T" -d 'sem=5&year=2024&back=//evil.com' $B/set_term.php)" "index.php" "protocol-relative 'back' ignored"
chk "$(loc -b $A -c $A --data-urlencode "csrf=$T" -d 'sem=5&year=2024&back=set_term.php' $B/set_term.php)" "index.php" "no redirect loop to set_term.php"
B2=/tmp/ft/b; login $B2; has "$(page $B2 index.php)" "Semester 5 · 2024" "a fresh login starts on the default term"

echo "=== 2. Writing marks in one term does not touch another ==="
setterm $A 4 2023; T=$(page $A 'add_result.php?id=7' | tokof)
curl -s -b $A -c $A -o /dev/null --data-urlencode "csrf=$T" -d "marks_13=60&marks_14=61&marks_15=62&marks_16=63&marks_17=64&marks_18=65" "$B/add_result.php?id=7"
chk "$(q "SELECT COUNT(*) FROM results WHERE student_id=7 AND semester=4 AND exam_year=2023")" "6" "Sem 4 marks saved with year 2023 / semester 4"
chk "$(q "SELECT COUNT(*) FROM results WHERE student_id=7 AND semester=5 AND exam_year=2024")" "3" "Sem 5 marks for the same student untouched"
setterm $A 6 2024; D=$(page $A index.php); chk "$(echo "$D" | grep -c 'data-status="incomplete"')" "8" "Sem 6 (no marks yet): all 8 incomplete"
for u in analytics.php ai_insights.php "ai_insights.php?id=1" "view_student.php?id=1" export_csv.php; do
  out=$(curl -s -b $A -w "\n%{http_code}" "$B/$u"); [ "${out##*$'\n'}" = "200" ] && ! echo "$out" | grep -Eq "(Warning|Notice|Fatal error|Deprecated)" && pass "empty Sem 6: $u renders" || failt "empty Sem 6: $u" "${out##*$'\n'}"; done
has "$(curl -s -b $A $B/export_csv.php)" "CS601" "Sem 6 CSV uses Sem 6 subject codes"
chk "$(loc -b $A "$B/marksheet_pdf.php?all=1")" "index.php" "bulk PDF with no marks redirects (no empty PDF)"
has "$(page $A index.php)" "nothing to print" "…with a clear message"
setterm $A 5 2024

echo "=== 3. CGPA and semester history ==="
S=$(page $A 'view_student.php?id=1'); has "$S" "CGPA" "CGPA shown for student with 2 complete semesters"; has "$S" "8.09" "Rohit CGPA = (169+187)/44 = 8.09"; has "$S" "Semester history" "history card present"; has "$S" "Sem 4" "history lists Sem 4"
has "$(page $A 'view_student.php?id=3')" "4.98" "Amit CGPA = (94+125)/44 = 4.98 (includes the failed term)"
S8=$(page $A 'view_student.php?id=8'); has "$S8" "8.32" "single-semester student: CGPA = SGPA 8.32"
q "DELETE FROM results WHERE student_id=7 AND semester=4"
S7=$(page $A 'view_student.php?id=7'); hasnt "$S7" "CGPA (complete" "incomplete-only student: no CGPA shown" 

echo "=== 4. Subjects management ==="
T1=/tmp/ft/t; login $T1 teach; chk "$(loc -b $T1 $B/manage_subjects.php)" "index.php" "teacher blocked from Subjects page"
H=$(page $A manage_subjects.php); has "$H" "Semester 4" "subjects grouped by semester"; has "$H" 'form="f1"' "row inputs are linked to their form (valid HTML)"; has "$H" 'id="f1"' "…and that form exists"
hasnt "$H" "<tr><form" "no <form> directly inside <tr>"; has "$H" "6 mark(s)" "delete warning shows how many marks go with it"
addsub(){ local T=$(page $A manage_subjects.php | tokof); curl -s -b $A -c $A -o /tmp/ft/o -w "%{redirect_url}" --data-urlencode "csrf=$T" -d "action=add" --data-urlencode "code=$1" --data-urlencode "name=$2" -d "credits=$3&semester=$4" $B/manage_subjects.php | sed "s#$B/##"; }
addsub "X" "Bad code" 3 5 >/dev/null; has "$(cat /tmp/ft/o)" "Code:" "short code rejected"
addsub "CS999" "Bad credits" 0 5 >/dev/null; has "$(cat /tmp/ft/o)" "Credits must be" "0 credits rejected"
addsub "CS999" "Bad credits" 11 5 >/dev/null; has "$(cat /tmp/ft/o)" "Credits must be" "11 credits rejected"
addsub "CS999" "Bad sem" 3 9 >/dev/null; has "$(cat /tmp/ft/o)" "Semester must be" "semester 9 rejected"
addsub "CS999" "" 3 5 >/dev/null; has "$(cat /tmp/ft/o)" "Enter a subject name" "empty name rejected"
addsub "CS501" "Dup" 3 5 >/dev/null; has "$(cat /tmp/ft/o)" "already exists" "duplicate code in same semester rejected"
chk "$(addsub CS701 '<i>Elective</i>' 3 7)" "manage_subjects.php" "new subject in new semester 7 accepted"
has "$(page $A index.php)" '<option value="7"' "new Semester 7 appears in the switcher"
has "$(page $A manage_subjects.php)" "&lt;i&gt;Elective" "subject name HTML-escaped"
chk "$(addsub CS501 'Same code other sem' 3 7)" "manage_subjects.php" "same code allowed in a different semester"
T=$(page $A manage_subjects.php | tokof)
curl -s -b $A -c $A -o /dev/null --data-urlencode "csrf=$T" -d "action=save&id=1&code=CS501&name=Data+Structures+%26+Algorithms&credits=2&semester=5" $B/manage_subjects.php
has "$(page $A 'view_student.php?id=1')" "8.45" "credits 4->2 recalculates SGPA: 169/20 = 8.45"
curl -s -b $A -c $A -o /dev/null --data-urlencode "csrf=$T" -d "action=save&id=1&code=CS501&name=Data+Structures+%26+Algorithms&credits=4&semester=5" $B/manage_subjects.php
has "$(page $A 'view_student.php?id=1')" "8.50" "credits restored -> 8.50"
curl -s -b $A -c $A -o /tmp/ft/o --data-urlencode "csrf=$T" -d "action=save&id=1&code=CS502&name=x&credits=4&semester=5" $B/manage_subjects.php; has "$(cat /tmp/ft/o)" "already uses that code" "edit cannot collide with another code"
SID=$(q "SELECT id FROM subjects WHERE code='CS701' AND semester=7 LIMIT 1"); q "INSERT INTO results(student_id,subject_id,marks,exam_year,semester) VALUES(1,$SID,50,2024,7)"
curl -s -b $A -c $A -o /dev/null --data-urlencode "csrf=$T" -d "action=delete&id=$SID" $B/manage_subjects.php
chk "$(q "SELECT COUNT(*) FROM subjects WHERE id=$SID")" "0" "subject deleted"; chk "$(q "SELECT COUNT(*) FROM results WHERE subject_id=$SID")" "0" "its marks deleted with it (cascade)"
curl -s -b $T1 -c $T1 -o /dev/null -d "action=delete&id=1" $B/manage_subjects.php; chk "$(q "SELECT COUNT(*) FROM subjects WHERE id=1")" "1" "teacher cannot delete subjects by POSTing directly"
q "DELETE FROM subjects WHERE semester=7"

echo "=== 5. CSV import ==="
page $A "import.php?template=1" > /tmp/ft/tpl.csv
chk "$(head -c3 /tmp/ft/tpl.csv | od -An -tx1 | tr -d ' \n')" "efbbbf" "template starts with UTF-8 BOM (Excel-safe)"
chk "$(sed 1d /tmp/ft/tpl.csv | head -0; sed 's/^\xef\xbb\xbf//' /tmp/ft/tpl.csv | head -1 | tr -d '\r')" "roll_no,name,division,email,CS501,CS502,CS503,CS504,CS505,CS506" "template header = student fields + this semester's subject codes"
chk "$(sed 1d /tmp/ft/tpl.csv | wc -l)" "2" "template has 2 example rows"
up(){ local T=$(page $A import.php | tokof); curl -s -b $A -c $A -o /tmp/ft/o -F "csrf=$T" -F "action=preview" -F "csv=@$1;filename=${2:-data.csv}" $B/import.php; }
python3 - <<'PY'
import os
d='/tmp/ft/'
def w(n,b): open(d+n,'wb').write(b)
H=b"roll_no,name,division,email,CS501,CS502,CS503,CS504,CS505,CS506"
w('empty.csv',b''); w('hdronly.csv',H+b"\n"); w('noroll.csv',b"name,division\nBob,A\n")
w('evil.exe',b"roll_no,name\n1,x\n")
w('big.csv',H+b"\n"+b"22X001,Name,A,,1,1,1,1,1,1\n"*1+b"#"*1100000)
w('many.csv',H+b"\n"+b"".join(b"M%04d,Name %d,A,,50,50,50,50,50,50\n"%(i,i) for i in range(2001)))
rows=[
 b"21CE007,,, ,,,,70,80,90",                                 # existing Karan: complete remaining subjects, CS501..503 blank = unchanged
 "22CE101,José Álvarez,a,jose@example.com,78,82,69,74,88,91".encode('cp1252'),   # new, accented (Windows-1252), lowercase div
 b"22CE102,,B,,55,55,55,55,55,55",                            # error: new student without name
 b"22CE103,Bad Marks,A,,101,50,50,50,50,50",                  # error: 101
 b"22CE104,Decimal,A,,85.5,50,50,50,50,50",                   # error: decimal
 b"22CE101,Dup Of 101,A,,50,50,50,50,50,50",                  # error: duplicate roll in file
 b"22CE105,Bad Mail,A,not-an-email,50,50,50,50,50,50",        # error: email
 b"22CE106,Bad Div,Z,,50,50,50,50,50,50",                     # error: division
 b"22CE107,<script>alert(1)</script>,D,,60,60,60,60,60,60",   # XSS payload (valid row)
 b"21CE001,,C,,,,,,,",                                        # existing: only division changes, name blank = keep
 b"",                                                         # blank line ignored
 b"=CMD|' /C calc'!A0,-2+3 Name,B,,50,50,50,50,50,50",        # formula-injection payload (valid row)
]
H2=b"Roll No,Student Name,Div,E-mail,cs501,CS502,CS503,CS504,CS505,CS506,Remarks"
w('main.csv',b"\xef\xbb\xbf"+H2+b"\r\n"+b"\r\n".join(r+(b",note" if r else b"") for r in rows)+b"\r\n")
w('semi.csv',b"roll_no;name;CS501;CS502\n22SC001;Semi Colon;71;72\n22SC002;Tab Two;81;82\n")
w('rollback.csv',H+b"\n22RB001,Rolls Back,A,,60,60,60,60,60,60\n22RB002,Trigger Row,A,,77,60,60,60,60,60\n")
PY
up /tmp/ft/empty.csv; has "$(cat /tmp/ft/o)" "file is empty" "empty file rejected"
up /tmp/ft/hdronly.csv; has "$(cat /tmp/ft/o)" "No data rows" "header-only file rejected"
up /tmp/ft/noroll.csv; has "$(cat /tmp/ft/o)" "needs a roll_no column" "missing roll_no column rejected"
up /tmp/ft/evil.exe evil.exe; has "$(cat /tmp/ft/o)" "upload a .csv" "non-CSV extension rejected"
up /tmp/ft/big.csv; has "$(cat /tmp/ft/o)" "too large" "file over 1 MB rejected"
up /tmp/ft/many.csv; has "$(cat /tmp/ft/o)" "More than 2000 rows" "over 2000 rows rejected"
T=$(page $A import.php | tokof); curl -s -b $A -c $A -o /tmp/ft/o -F "action=preview" -F "csv=@/tmp/ft/main.csv;filename=m.csv" $B/import.php; has "$(cat /tmp/ft/o)" "session expired" "import without CSRF token rejected"
curl -s -b $A -c $A -o /tmp/ft/o -F "csrf=$T" -F "action=preview" $B/import.php; has "$(cat /tmp/ft/o)" "Choose a CSV file" "missing file handled"
BEFORE=$(q "SELECT COUNT(*) FROM students")
up /tmp/ft/main.csv main.csv; PV=$(cat /tmp/ft/o)
has "$PV" "Remarks" "unknown column reported as ignored"; has "$PV" "6 rows have problems" "6 bad rows detected"
has "$PV" "name is required for a new student" "…missing name"; has "$PV" "CS501 marks" "…marks 101 / 85.5"; has "$PV" "duplicate of row" "…duplicate roll in file"; has "$PV" "email is not valid" "…bad email"; has "$PV" "division must be" "…bad division"
has "$PV" "José Álvarez" "Windows-1252 accents decoded to UTF-8"; has "$PV" "&lt;script&gt;alert(1)" "XSS payload escaped in preview"; hasnt "$PV" "<script>alert(1)" "no raw <script> from CSV in preview"
chk "$(q "SELECT COUNT(*) FROM students")" "$BEFORE" "preview writes NOTHING to the database"
TOK=$(echo "$PV" | grep -o 'name="token" value="[a-f0-9]*"' | sed 's/.*value="//;s/"//'); T=$(echo "$PV" | tokof)
curl -s -b $A -c $A -o /tmp/ft/o --data-urlencode "csrf=$T" -d "action=confirm&token=deadbeef" $B/import.php; has "$(cat /tmp/ft/o)" "preview has expired" "confirm with a wrong token rejected"
setterm $A 4 2023; curl -s -b $A -c $A -o /tmp/ft/o --data-urlencode "csrf=$T" -d "action=confirm&token=$TOK" $B/import.php; has "$(cat /tmp/ft/o)" "switched semester" "confirm after switching term rejected"; setterm $A 5 2024
T=$(page $A import.php | tokof)
chk "$(loc -b $A -c $A --data-urlencode "csrf=$T" -d "action=confirm&token=$TOK" $B/import.php)" "index.php" "valid confirm -> dashboard"
has "$(page $A index.php)" "Import finished" "…with a summary message"
chk "$(q "SELECT COUNT(*) FROM students")" "$((BEFORE+3))" "3 new students created (José, XSS-named, formula-named); 6 bad rows skipped"
chk "$(q "SELECT name FROM students WHERE roll_no='22CE101'")" "José Álvarez" "accented name stored as proper UTF-8"
chk "$(q "SELECT division FROM students WHERE roll_no='22CE101'")" "A" "lowercase division normalised"
chk "$(q "SELECT COUNT(*) FROM students WHERE roll_no IN ('22CE102','22CE103','22CE104','22CE105','22CE106')")" "0" "no invalid row was imported"
chk "$(q "SELECT COUNT(*) FROM results r JOIN students s ON s.id=r.student_id WHERE s.roll_no='22CE101' AND exam_year=2024 AND semester=5")" "6" "new student has 6 marks in the current term"
chk "$(q "SELECT GROUP_CONCAT(marks ORDER BY subject_id) FROM results r JOIN students s ON s.id=r.student_id WHERE s.roll_no='21CE007' AND semester=5 AND exam_year=2024")" "55,47,60,70,80,90" "existing student: blanks keep old marks (55,47,60), new cells saved (70,80,90)"
chk "$(q "SELECT CONCAT(name,'|',division) FROM students WHERE roll_no='21CE001'")" "Rohit Patil|C" "existing student: blank name kept, division updated"
chk "$(q "SELECT name FROM students WHERE roll_no='22CE107'")" "<script>alert(1)</script>" "XSS text stored verbatim (escaped on output)"
hasnt "$(page $A index.php)" "<script>alert(1)" "…and never rendered raw on the dashboard"
curl -s -b $A -c $A -o /tmp/ft/o --data-urlencode "csrf=$T" -d "action=confirm&token=$TOK" $B/import.php; has "$(cat /tmp/ft/o)" "preview has expired" "replaying the same confirm does nothing"
chk "$(q "SELECT COUNT(*) FROM students")" "$((BEFORE+3))" "…no duplicate students after replay"
curl -s -b $A "$B/export_csv.php" > /tmp/ft/exp.csv
has "$(cat /tmp/ft/exp.csv)" "'=CMD" "export: formula in a name is neutralised with a leading '"; has "$(cat /tmp/ft/exp.csv)" "'-2+3" "export: leading '-' neutralised too"
python3 - <<'PY'
import csv,io
t=open('/tmp/ft/exp.csv',encoding='utf-8-sig',newline='').read()
rows=list(csv.reader(io.StringIO(t))); n=len(rows[0])
print("PASS  export CSV parses; every row has", n, "columns" if all(len(r)==n for r in rows) else "FAIL ragged")
PY
up /tmp/ft/semi.csv semi.csv; has "$(cat /tmp/ft/o)" "Semi Colon" "semicolon-separated file parsed"
T=$(cat /tmp/ft/o | tokof); TOK=$(grep -o 'name="token" value="[a-f0-9]*"' /tmp/ft/o | sed 's/.*value="//;s/"//')
curl -s -b $A -c $A -o /dev/null --data-urlencode "csrf=$T" -d "action=cancel" $B/import.php
curl -s -b $A -c $A -o /tmp/ft/o --data-urlencode "csrf=$T" -d "action=confirm&token=$TOK" $B/import.php; has "$(cat /tmp/ft/o)" "preview has expired" "Cancel discards the pending preview"
chk "$(q "SELECT COUNT(*) FROM students WHERE roll_no='22SC001'")" "0" "…nothing imported after cancel"
# Rollback proof: a DB trigger makes the 2nd student's insert fail mid-import
mysql -uroot sppu_grade_tracker -e "CREATE TRIGGER t_fail BEFORE INSERT ON results FOR EACH ROW SET NEW.marks = IF(NEW.marks=77, (SELECT 1 UNION SELECT 2), NEW.marks)"
up /tmp/ft/rollback.csv rb.csv; T=$(cat /tmp/ft/o | tokof); TOK=$(grep -o 'name="token" value="[a-f0-9]*"' /tmp/ft/o | sed 's/.*value="//;s/"//')
curl -s -b $A -c $A -o /tmp/ft/o --data-urlencode "csrf=$T" -d "action=confirm&token=$TOK" $B/import.php
has "$(cat /tmp/ft/o)" "nothing was saved" "mid-import database failure reported"
chk "$(q "SELECT COUNT(*) FROM students WHERE roll_no IN ('22RB001','22RB002')")" "0" "ROLLBACK: earlier rows from the same file were undone too"
mysql -uroot sppu_grade_tracker -e "DROP TRIGGER t_fail"
# term-aware import: Sem 4 codes go to year 2023 / semester 4
setterm $A 4 2023; printf 'roll_no,CS401,CS402\n22CE101,66,67\n' > /tmp/ft/s4.csv; up /tmp/ft/s4.csv s4.csv; T=$(cat /tmp/ft/o | tokof); TOK=$(grep -o 'name="token" value="[a-f0-9]*"' /tmp/ft/o | sed 's/.*value="//;s/"//')
curl -s -b $A -c $A -o /dev/null --data-urlencode "csrf=$T" -d "action=confirm&token=$TOK" $B/import.php
chk "$(q "SELECT COUNT(*) FROM results r JOIN students s ON s.id=r.student_id WHERE s.roll_no='22CE101' AND r.exam_year=2023 AND r.semester=4")" "2" "Sem 4 import saved under year 2023 / semester 4"
setterm $A 5 2024; printf 'roll_no,CS401\n22CE101,66\n' > /tmp/ft/wrong.csv; up /tmp/ft/wrong.csv w.csv; has "$(cat /tmp/ft/o)" "Ignored column" "Sem 4 code ignored while viewing Sem 5"

echo "=== 6. PDF robustness (files checked by a real PDF parser in the next step) ==="
chk "$(loc $B/marksheet_pdf.php?id=1)" "login.php?next=marksheet_pdf.php%3Fid%3D1" "PDF requires sign-in"
curl -s -b $A -D /tmp/ft/h -o /tmp/ft/p1.pdf "$B/marksheet_pdf.php?id=1"; has "$(cat /tmp/ft/h)" "application/pdf" "single PDF content-type"; has "$(cat /tmp/ft/h)" "inline" "…shown inline in the browser"
curl -s -b $A -D /tmp/ft/h -o /tmp/ft/pall.pdf "$B/marksheet_pdf.php?all=1"; has "$(cat /tmp/ft/h)" "attachment" "bulk PDF is a download"
chk "$(loc -b $A "$B/marksheet_pdf.php?id=9999")" "index.php" "unknown student id -> back to dashboard (no crash)"
chk "$(loc -b $A "$B/marksheet_pdf.php?id=abc")" "index.php" "non-numeric id handled"
NM=$(python3 -c "print('Aarav '+'Verylongsurname'*6)"); q "INSERT INTO students(name,roll_no,email,division) VALUES('$NM','LONG1','a@b.co','A'),('Ravi (Jr.) \\\\ Kumar','PAREN1','','B'),('राहुल Ünïcödé','UNI1','','C'),('No Marks Yet','NOM1','','')"
q "INSERT INTO results(student_id,subject_id,marks,exam_year,semester) SELECT id,sid,70,2024,5 FROM students JOIN (SELECT 1 sid UNION SELECT 2) x WHERE roll_no IN ('LONG1','PAREN1','UNI1')"
q "INSERT INTO students(name,roll_no,email,division) VALUES('Slash','A/B\"C?',  '', 'A')"
for r in LONG1 PAREN1 UNI1 NOM1; do id=$(q "SELECT id FROM students WHERE roll_no='$r'"); curl -s -b $A -o /tmp/ft/x_$r.pdf "$B/marksheet_pdf.php?id=$id"; done
id=$(q "SELECT id FROM students WHERE name='Slash'"); q "INSERT INTO results(student_id,subject_id,marks,exam_year,semester) VALUES($id,1,60,2024,5)"; curl -s -b $A -D /tmp/ft/h -o /tmp/ft/x_slash.pdf "$B/marksheet_pdf.php?id=$id"
has "$(cat /tmp/ft/h)" 'filename="marksheet_ABC_sem5_2024.pdf"' "filename sanitised (roll A/B\"C? -> ABC)"
setterm $A 4 2023; curl -s -b $A -o /tmp/ft/p4.pdf "$B/marksheet_pdf.php?id=1"; setterm $A 5 2024
echo "PHP log problems: $(grep -Eci 'warning|notice|fatal|deprecated' /tmp/php.log)"
echo "SHELL_TOTAL: $P passed, $F failed"
pkill -f "php.*8099"; mysqladmin shutdown 2>/dev/null
