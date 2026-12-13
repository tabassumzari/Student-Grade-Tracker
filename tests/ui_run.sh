mkdir -p /run/mysqld; chown mysql:mysql /run/mysqld
mysqladmin ping --silent 2>/dev/null || { (mysqld_safe >/tmp/mysqld.log 2>&1 </dev/null &); for i in $(seq 1 40); do mysqladmin ping --silent 2>/dev/null && break; sleep 1; done; }
mysql -uroot < /home/claude/sgt/database.sql
HASH=$(php -r "echo password_hash('admin123', PASSWORD_DEFAULT);")
mysql -uroot -e "UPDATE sppu_grade_tracker.users SET must_change=0, failed_attempts=0, locked_until=NULL, password_hash='$HASH' WHERE username='admin'"
pkill -f "php.*8099" 2>/dev/null; sleep 1
cd /home/claude/sgt; (php -d display_errors=1 -S 127.0.0.1:8099 >/tmp/php.log 2>&1 </dev/null &); sleep 2
cp /home/claude/sgt/tests/ui_jsdom.js /tmp/jt/ui.js; cd /tmp/jt && timeout 150 node ui.js 2>&1 | tail -45
echo "--- php log warnings: $(grep -Eic 'warning|notice|fatal|deprecated' /tmp/php.log)"
pkill -f "php.*8099"; mysqladmin shutdown 2>/dev/null
