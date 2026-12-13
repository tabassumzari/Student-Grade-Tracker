mkdir -p /run/mysqld; chown mysql:mysql /run/mysqld
mysqladmin ping --silent 2>/dev/null || { (mysqld_safe >/tmp/mysqld.log 2>&1 </dev/null &); for i in $(seq 1 40); do mysqladmin ping --silent 2>/dev/null && break; sleep 1; done; }
cd /home/claude/sgt; P=0; F=0
pass(){ echo "PASS  $1"; P=$((P+1)); }; failt(){ echo "FAIL  $1  -> $2"; F=$((F+1)); }
q(){ mysql -uroot -N sppu_grade_tracker -e "$1"; }
# Build the ORIGINAL (pre-terms) schema: subjects without a semester column, only Sem 5 data
mysql -uroot < database.sql
q "DELETE FROM results WHERE semester<>5; DELETE FROM subjects WHERE semester<>5; ALTER TABLE subjects DROP COLUMN semester"
[ "$(q "SHOW COLUMNS FROM subjects LIKE 'semester'" | wc -l)" = "0" ] && pass "old-style database prepared (no semester column)" || failt "setup" ""
HASH=$(php -r "echo password_hash('admin123', PASSWORD_DEFAULT);"); q "UPDATE users SET must_change=0, password_hash='$HASH' WHERE username='admin'"
pkill -f "php.*8099" 2>/dev/null; sleep 1; (php -d display_errors=1 -d error_reporting=E_ALL -S 127.0.0.1:8099 >/tmp/php.log 2>&1 </dev/null &); sleep 2
B=http://127.0.0.1:8099; J=/tmp/mj; rm -f $J
T=$(curl -s -c $J $B/login.php | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b $J -c $J -o /dev/null --data-urlencode "csrf=$T" -d "username=admin&password=admin123" $B/login.php
code=$(curl -s -b $J -o /tmp/mig.html -w "%{http_code}" $B/index.php)
[ "$code" = "200" ] && pass "first request on the old database returns 200" || failt "index" "$code"
grep -Eq "Fatal|Warning|Unknown column" /tmp/mig.html && failt "errors on old DB" "$(grep -Eo 'Fatal[^<]*|Unknown column[^<]*' /tmp/mig.html | head -1)" || pass "no errors on first request"
[ "$(q "SHOW COLUMNS FROM subjects LIKE 'semester'" | wc -l)" = "1" ] && pass "semester column was added automatically" || failt "no auto-migration" ""
[ "$(q "SELECT COUNT(*) FROM subjects WHERE semester=5")" = "6" ] && pass "existing subjects defaulted to semester 5" || failt "default sem" "$(q "SELECT semester,COUNT(*) FROM subjects GROUP BY semester")"
[ "$(grep -c 'data-status=' /tmp/mig.html)" = "8" ] && pass "all 8 students and their marks intact after migration" || failt "data" "$(grep -c 'data-status=' /tmp/mig.html)"
curl -s -b $J "$B/view_student.php?id=1" | grep -q "8.50" && pass "SGPA still correct (8.50)" || failt "sgpa" ""
echo "php log problems: $(grep -Eci 'warning|notice|fatal|deprecated' /tmp/php.log)"
echo "TOTAL: $P passed, $F failed"
pkill -f "php.*8099"; mysql -uroot < database.sql; mysqladmin shutdown 2>/dev/null
