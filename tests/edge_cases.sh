mkdir -p /run/mysqld; chown mysql:mysql /run/mysqld
(mysqld_safe >/tmp/mysqld.log 2>&1 </dev/null &); for i in $(seq 1 40); do mysqladmin ping --silent 2>/dev/null && break; sleep 1; done
cd /home/claude/sgt; (php -d display_errors=1 -d error_reporting=E_ALL -S 127.0.0.1:8099 >/tmp/php.log 2>&1 </dev/null &); sleep 2
B=http://127.0.0.1:8099; P=0; F=0;
dologin(){ rm -f $1; local T=$(curl -s -c $1 "$B/login.php" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'); curl -s -b $1 -c $1 -o /dev/null --data-urlencode "csrf=$T" -d "username=admin&password=admin123" "$B/login.php"; }
seedauth(){ mysql -uroot -e "UPDATE sppu_grade_tracker.users SET must_change=0, failed_attempts=0, locked_until=NULL, password_hash='$(php -r "echo password_hash('admin123', PASSWORD_DEFAULT);")' WHERE username='admin'"; }
mysql -uroot < /home/claude/sgt/database.sql; seedauth; dologin /tmp/cj5
 q(){ mysql -uroot sppu_grade_tracker -e "$1"; }
scan(){ # $1 label
  bad=0; for u in index.php analytics.php ai_insights.php "ai_insights.php?id=1" "view_student.php?id=1" "add_result.php?id=1" export_csv.php; do
    J=/tmp/cj5; out=$(curl -s -m 10 -b $J -c $J -w "\n%{http_code}" "$B/$u"); code=${out##*$'\n'}
    if [ "$code" != "200" ] && [ "$code" != "302" ]; then echo "   HTTP $code on $u"; bad=1; fi
    echo "$out" | grep -Eiq "(<b>)?(Warning|Notice|Fatal error|Deprecated|Uncaught|Parse error)" && { echo "   PHP problem on $u: $(echo "$out" | grep -Eio '(Warning|Notice|Fatal error|Deprecated|Uncaught)[^<]{0,110}' | head -1)"; bad=1; }
  done
  [ $bad = 0 ] && { echo "PASS  $1"; P=$((P+1)); } || { echo "FAIL  $1"; F=$((F+1)); }
  grep -Ei "warning|notice|fatal|deprecated" /tmp/php.log | grep -v "Development Server" | tail -3
}
reset(){ mysql -uroot < /home/claude/sgt/database.sql; : > /tmp/php.log; }

reset; scan "baseline sample data"
reset; q "DELETE FROM results"; scan "students exist but no marks at all"
reset; q "DELETE FROM students"; scan "completely empty database (0 students)"
reset; q "DELETE FROM students WHERE id>2"; scan "only 2 students (ML needs >=3, must not crash)"
reset; q "UPDATE results SET marks=70"; scan "everyone scored identical marks (zero variance: k-means, regression, z-score)"
reset; q "UPDATE results SET marks=100"; scan "all students 100/100"
reset; q "UPDATE results SET marks=0"; scan "all students 0 marks"
reset; q "DELETE FROM results WHERE student_id>1"; scan "single student with marks"
reset; q "DELETE FROM subjects WHERE id>3"; scan "only 3 subjects configured (subject count not hard-coded)"
reset; q "INSERT INTO subjects(code,name,credits) VALUES('CS507','Extra Elective',2)"; scan "7th subject added (everyone becomes incomplete)"
echo "TOTAL: $P passed, $F failed"
reset
pkill -f "php.*8099"; mysqladmin shutdown 2>/dev/null
