mkdir -p /run/mysqld; chown mysql:mysql /run/mysqld
mysqladmin ping --silent 2>/dev/null || { (mysqld_safe >/tmp/mysqld.log 2>&1 </dev/null &); for i in $(seq 1 40); do mysqladmin ping --silent 2>/dev/null && break; sleep 1; done; }
cd /home/claude/sgt; pkill -f "php.*8099" 2>/dev/null; sleep 1; (php -d display_errors=1 -d error_reporting=E_ALL -S 127.0.0.1:8099 >/tmp/php.log 2>&1 </dev/null &); sleep 2
B=http://127.0.0.1:8099; P=0; F=0
pass(){ echo "PASS  $1"; P=$((P+1)); }; failt(){ echo "FAIL  $1  -> $2"; F=$((F+1)); }
chk(){ [ "$1" = "$2" ] && pass "$3" || failt "$3" "got '$1' want '$2'"; }
has(){ echo "$1" | grep -q -- "$2" && pass "$3" || failt "$3" "$(echo "$1" | head -c 160)"; }
q(){ mysql -uroot -N sppu_grade_tracker -e "$1"; }
tokof(){ grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
code(){ curl -s -m 8 -o /dev/null -w "%{http_code}" "$@"; }
loc(){ curl -s -m 8 -o /dev/null -w "%{redirect_url}" "$@" | sed "s#$B/##"; }
login(){ # jar user pass [next]  -> prints redirect target
  local jar=$1; local T=$(curl -s -b $jar -c $jar "$B/login.php" | tokof)
  curl -s -m 8 -b $jar -c $jar -o /dev/null -w "%{redirect_url}" --data-urlencode "csrf=$T" -d "username=$2&password=$3&next=$4" "$B/login.php" | sed "s#$B/##"; }
page(){ curl -s -m 8 -b $1 -c $1 "$B/$2"; }

mysql -uroot -e "DROP TABLE IF EXISTS sppu_grade_tracker.users" 2>/dev/null; mysql -uroot < database.sql; : > /tmp/php.log
echo "=== 1. Everything is private when signed out ==="
for u in index.php add_student.php "edit_student.php?id=1" "add_result.php?id=1" "view_student.php?id=1" analytics.php ai_insights.php export_csv.php manage_users.php change_password.php; do
  r=$(loc $B/$u); echo "$r" | grep -q "^login.php" && pass "$u -> $r" || failt "$u not protected" "$r"
done
chk "$(loc -X POST -d id=1 $B/delete_student.php)" "login.php" "delete_student.php (POST) -> login"
chk "$(code -X POST -d action=ask $B/ai_api.php)" "401" "ai_api.php -> 401 JSON"
has "$(curl -s -X POST $B/ai_api.php)" "sign in again" "ai_api.php JSON message"
chk "$(code $B/login.php)" "200" "login.php is public"; chk "$(code $B/assets/css/style.css)" "200" "CSS still public (login page needs it)"
chk "$(loc "$B/view_student.php?id=2")" "login.php?next=view_student.php%3Fid%3D2" "unauthenticated GET remembers 'next'"

echo "=== 2. Password storage + seed account ==="
HASH=$(q "SELECT password_hash FROM users WHERE username='admin'"); echo "$HASH" | grep -q '^\$2y\$' && pass "password stored as bcrypt hash" || failt "hash" "$HASH"
echo "$HASH" | grep -q admin123 && failt "plaintext in DB" || pass "no plaintext password in DB"
chk "$(q "SELECT must_change FROM users WHERE username='admin'")" "1" "seed admin must change password"

echo "=== 3. Login failures ==="
J=/tmp/a1; rm -f $J
T=$(curl -s -c $J $B/login.php | tokof)
has "$(curl -s -b $J -c $J -d 'username=admin&password=admin123' $B/login.php)" "session expired" "login without CSRF token rejected"
has "$(curl -s -b $J -c $J --data-urlencode "csrf=$T" -d 'username=admin&password=WRONG' $B/login.php)" "Wrong username or password" "wrong password -> generic error"
has "$(curl -s -b $J -c $J --data-urlencode "csrf=$T" -d 'username=nobody&password=x' $B/login.php)" "Wrong username or password" "unknown user -> same generic error (no user enumeration)"
chk "$(q "SELECT failed_attempts FROM users WHERE username='admin'")" "1" "failed attempt counted"
for i in 1 2 3 4; do curl -s -b $J -c $J -o /dev/null --data-urlencode "csrf=$T" -d 'username=admin&password=bad' $B/login.php; done
chk "$(q "SELECT locked_until IS NOT NULL AND locked_until > NOW() FROM users WHERE username='admin'")" "1" "5th failure locks the account"
has "$(curl -s -b $J -c $J --data-urlencode "csrf=$T" -d 'username=admin&password=admin123' $B/login.php)" "Too many failed attempts" "correct password refused while locked"
q "UPDATE users SET locked_until=NULL, failed_attempts=0 WHERE username='admin'"

echo "=== 4. Successful login, session + cookie hardening ==="
J=/tmp/a2; rm -f $J; curl -s -c $J -o /dev/null $B/login.php; SID1=$(grep PHPSESSID $J | awk '{print $7}')
T=$(curl -s -b $J -c $J $B/login.php | tokof)
curl -s -b $J -c $J -D /tmp/hd -o /dev/null --data-urlencode "csrf=$T" -d 'username=admin&password=admin123' $B/login.php
SID2=$(grep PHPSESSID $J | awk '{print $7}'); [ "$SID1" != "$SID2" ] && pass "session id regenerated on login (fixation-safe)" || failt "session fixation" "same id"
grep -qi "set-cookie: PHPSESSID.*HttpOnly" /tmp/hd && pass "session cookie is HttpOnly" || failt "HttpOnly" "$(grep -i set-cookie /tmp/hd)"
grep -qi "set-cookie: PHPSESSID.*SameSite=Lax" /tmp/hd && pass "session cookie SameSite=Lax" || failt "SameSite" "$(grep -i set-cookie /tmp/hd)"
chk "$(loc -b $J $B/index.php)" "change_password.php" "default password forces change before anything else"
chk "$(loc -b $J $B/analytics.php)" "change_password.php" "other pages also blocked until changed"
chk "$(code -b $J $B/change_password.php)" "200" "change_password page reachable while forced"

echo "=== 5. Change password rules ==="
cp(){ T=$(page $J change_password.php | tokof); curl -s -b $J -c $J -o /tmp/o -w "%{redirect_url}" --data-urlencode "csrf=$T" --data-urlencode "current=$1" --data-urlencode "new=$2" --data-urlencode "confirm=$3" $B/change_password.php | sed "s#$B/##"; }
cp wrong NewPass123 NewPass123 >/dev/null; has "$(cat /tmp/o)" "current password is incorrect" "wrong current password rejected"
cp admin123 short short >/dev/null; has "$(cat /tmp/o)" "at least 8" "short password rejected"
cp admin123 admin123 admin123 >/dev/null; has "$(cat /tmp/o)" "different from the current" "same password rejected"
cp admin123 password password >/dev/null; has "$(cat /tmp/o)" "too easy" "common password rejected"
cp admin123 NewPass123 Other1234 >/dev/null; has "$(cat /tmp/o)" "do not match" "mismatched confirmation rejected"
chk "$(cp admin123 NewPass123 NewPass123)" "index.php" "valid change succeeds -> dashboard"
chk "$(q "SELECT must_change FROM users WHERE username='admin'")" "0" "must_change cleared"
chk "$(code -b $J $B/index.php)" "200" "dashboard now accessible"
has "$(page $J index.php)" "Administrator" "header shows signed-in user"
has "$(page $J index.php)" 'href="manage_users.php"' "admin sees Teachers nav"

echo "=== 6. Logout ==="
curl -s -b $J -c $J -o /dev/null "$B/logout.php"; chk "$(code -b $J $B/index.php)" "200" "GET /logout.php does NOT log out (CSRF-safe)"
curl -s -b $J -c $J -o /dev/null -d x=1 "$B/logout.php"; chk "$(code -b $J $B/index.php)" "200" "POST without CSRF token does not log out"
T=$(page $J index.php | tokof); chk "$(loc -b $J -c $J -X POST --data-urlencode "csrf=$T" $B/logout.php)" "login.php?out=1" "POST with token logs out"
chk "$(loc -b $J $B/index.php)" "login.php?next=index.php" "after logout pages are private again"
has "$(curl -s "$B/login.php?out=1")" "signed out" "sign-out notice shown"

echo "=== 7. Where login sends you (open-redirect safety) ==="
L(){ rm -f /tmp/a3; login /tmp/a3 admin NewPass123 "$1"; }
chk "$(L analytics.php)" "analytics.php" "valid next honoured"
chk "$(L 'ai_insights.php?id=3')" "ai_insights.php?id=3" "next with query honoured"
chk "$(L 'http://evil.com')" "index.php" "absolute URL ignored"
chk "$(L '//evil.com')" "index.php" "protocol-relative URL ignored"
chk "$(L 'javascript:alert(1)')" "index.php" "javascript: ignored"
chk "$(L '../../etc/passwd')" "index.php" "path traversal ignored"
chk "$(L 'nonexistent.php')" "index.php" "unknown file ignored"
chk "$(L 'login.php')" "index.php" "no redirect loop to login.php"

echo "=== 8. Teacher management + roles ==="
A=/tmp/adm; rm -f $A; login $A admin NewPass123 "" >/dev/null
add(){ T=$(page $A manage_users.php | tokof); curl -s -b $A -c $A -o /tmp/o -w "%{redirect_url}" --data-urlencode "csrf=$T" -d "action=add" --data-urlencode "username=$1" --data-urlencode "display_name=$2" --data-urlencode "password=$3" -d "role=${4:-teacher}" $B/manage_users.php | sed "s#$B/##"; }
add "bad name!" "X" "Temp12345" >/dev/null; has "$(cat /tmp/o)" "Username:" "invalid username rejected"
add "ravi" "Ravi" "short" >/dev/null; has "$(cat /tmp/o)" "at least 8" "short temp password rejected"
chk "$(add ravi '<b>Ravi</b> Kumar' Temp12345)" "manage_users.php" "teacher added"
add ravi "Dup" Temp12345 >/dev/null; has "$(cat /tmp/o)" "already taken" "duplicate username rejected"
chk "$(q "SELECT role FROM users WHERE username='ravi'")" "teacher" "role stored as teacher"
has "$(page $A manage_users.php)" "&lt;b&gt;Ravi" "display name HTML-escaped (XSS-safe)"
R=/tmp/ravi; rm -f $R
chk "$(login $R ravi Temp12345 '')" "change_password.php" "new teacher forced to change temp password"
T=$(page $R change_password.php | tokof); curl -s -b $R -c $R -o /dev/null --data-urlencode "csrf=$T" -d "current=Temp12345&new=RaviSecret99&confirm=RaviSecret99" $B/change_password.php
chk "$(code -b $R $B/index.php)" "200" "teacher can use the app after changing password"
chk "$(code -b $R $B/analytics.php)" "200" "teacher can open analytics"
chk "$(loc -b $R $B/manage_users.php)" "index.php" "teacher blocked from manage_users.php"
has "$(page $R index.php)" "Only administrators" "teacher sees a clear message"
page $R index.php | grep -q 'href="manage_users.php"' && failt "teacher sees Teachers nav" "" || pass "Teachers nav hidden from teacher"
T=$(page $R index.php | tokof); curl -s -b $R -c $R -o /dev/null --data-urlencode "csrf=$T" -d "action=add&username=h4x&display_name=h&password=Temp12345&role=admin" $B/manage_users.php
chk "$(q "SELECT COUNT(*) FROM users WHERE username='h4x'")" "0" "teacher cannot create users by POSTing directly"
RID=$(q "SELECT id FROM users WHERE username='ravi'"); AID=$(q "SELECT id FROM users WHERE username='admin'")
# teacher can still do normal teacher work (edit marks), and delete a student with the CSRF token
T=$(page $R add_student.php | tokof); curl -s -b $R -c $R -o /dev/null --data-urlencode "csrf=$T" -d "name=ByRavi&roll_no=RV1" $B/add_student.php
chk "$(q "SELECT COUNT(*) FROM students WHERE roll_no='RV1'")" "1" "teacher can add students"
T=$(page $A manage_users.php | tokof)
curl -s -b $A -c $A -o /tmp/o --data-urlencode "csrf=$T" -d "action=delete&id=$AID" $B/manage_users.php; has "$(cat /tmp/o)" "cannot delete your own" "admin cannot delete self"
curl -s -b $A -c $A -o /dev/null --data-urlencode "csrf=$T" -d "action=reset&id=$RID" --data-urlencode "password=ResetPass1" $B/manage_users.php
chk "$(q "SELECT must_change FROM users WHERE id=$RID")" "1" "reset password forces change"
chk "$(loc -b $R $B/index.php)" "change_password.php" "already-open session is forced to change password after admin reset"
R2=/tmp/ravi2; rm -f $R2; chk "$(login $R2 ravi ResetPass1 '')" "change_password.php" "teacher signs in with reset password"
curl -s -b $A -c $A -o /dev/null --data-urlencode "csrf=$T" -d "action=delete&id=$RID" $B/manage_users.php
chk "$(q "SELECT COUNT(*) FROM users WHERE id=$RID")" "0" "admin deletes teacher"
chk "$(loc -b $R $B/index.php)" "login.php?next=index.php" "deleted teacher's open session is cut off immediately"
chk "$(code -b $R -X POST -d action=ask $B/ai_api.php)" "401" "deleted teacher's session also blocked on JSON endpoint"
q "UPDATE users SET role='teacher' WHERE username<>'admin'"
q "INSERT INTO users(username,display_name,password_hash,role,must_change) VALUES('adm2','A2','x','admin',0)"
A2=$(q "SELECT id FROM users WHERE username='adm2'"); q "DELETE FROM users WHERE id=$A2"
chk "$(q "SELECT COUNT(*) FROM users WHERE role='admin'")" "1" "exactly one admin remains for last-admin test"

echo "=== 9. Re-importing database.sql keeps accounts ==="
mysql -uroot < database.sql
chk "$(q "SELECT COUNT(*) FROM users WHERE username='admin'")" "1" "admin survives re-import, not duplicated"
chk "$(q "SELECT must_change FROM users WHERE username='admin'")" "0" "changed password survives re-import"
echo; echo "PHP log problems: $(grep -Ei 'warning|notice|fatal|deprecated' /tmp/php.log | wc -l)"
echo "TOTAL: $P passed, $F failed"
pkill -f "php.*8099"; mysqladmin shutdown 2>/dev/null
