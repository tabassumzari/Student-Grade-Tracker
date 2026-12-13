mysqladmin ping --silent 2>/dev/null || { mkdir -p /run/mysqld; chown mysql:mysql /run/mysqld; nohup mysqld_safe >/tmp/mysqld.log 2>&1 & for i in $(seq 1 40); do mysqladmin ping --silent 2>/dev/null && break; sleep 1; done; }
mysql -uroot < /home/claude/sgt/database.sql
dologin(){ rm -f $1; local T=$(curl -s -c $1 "$B/login.php" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'); curl -s -b $1 -c $1 -o /dev/null --data-urlencode "csrf=$T" -d "username=admin&password=admin123" "$B/login.php"; }
seedauth(){ mysql -uroot -e "UPDATE sppu_grade_tracker.users SET must_change=0, failed_attempts=0, locked_until=NULL, password_hash='$(php -r "echo password_hash('admin123', PASSWORD_DEFAULT);")' WHERE username='admin'"; }
start(){ pkill -f "php.*8099" 2>/dev/null; sleep 1; cd /home/claude/sgt; ANTHROPIC_API_KEY="$1" nohup php -d display_errors=1 -d error_reporting=E_ALL -S 127.0.0.1:8099 >/tmp/php.log 2>&1 & sleep 2; }
B=http://127.0.0.1:8099; P=0; F=0
pass(){ echo "PASS  $1"; P=$((P+1)); }; failt(){ echo "FAIL  $1  -> $2"; F=$((F+1)); }
has(){ echo "$1" | grep -q "$2" && pass "$3" || failt "$3" "$1"; }
run(){ J=/tmp/cj4; seedauth; dologin $J; T=$(curl -s -b $J -c $J "$B/ai_insights.php?id=7" | grep -o 'id="csrf" value="[a-f0-9]*"' | sed 's/.*value="//;s/"//'); }

echo "=== A) No API key (offline mode) ==="
start ""; run
has "$(curl -s -X POST -d 'action=feedback&id=7' $B/ai_api.php)" "sign in again" "ai_api rejects signed-out callers"
has "$(curl -s -b $J -X POST -d 'action=feedback&id=7' $B/ai_api.php)" "Session expired" "ai_api rejects signed-in call without CSRF token"
has "$(curl -s -b $J -c $J -d "csrf=$T&action=feedback&id=7" $B/ai_api.php)" '"source":"offline"' "feedback falls back to offline summary"
has "$(curl -s -b $J -c $J -d "csrf=$T&action=feedback&id=7" $B/ai_api.php)" "wait a few seconds" "rate limit blocks rapid repeat"
sleep 3.5
R=$(curl -s -b $J -c $J -d "csrf=$T&action=feedback&id=2" $B/ai_api.php); has "$R" '"ok":true' "offline narrative for a complete student"; echo "     sample: $(echo "$R" | python3 -c 'import sys,json;print(json.load(sys.stdin)["text"][:230].replace("\n"," | "))')"
sleep 3.5; has "$(curl -s -b $J -c $J -d "csrf=$T&action=ask&q=who+is+top" $B/ai_api.php)" "needs an API key" "chat reports missing key clearly"
sleep 3.5; has "$(curl -s -b $J -c $J -d "csrf=$T&action=feedback&id=9999" $B/ai_api.php)" "Enter marks" "unknown student handled"
sleep 3.5; has "$(curl -s -b $J -c $J -d "csrf=$T&action=bogus" $B/ai_api.php)" "Unknown action" "unknown action rejected"
sleep 3.5; has "$(curl -s -b $J -c $J --data-urlencode "csrf=$T" -d "action=ask" --data-urlencode "q=$(python3 -c 'print("x"*301)')" $B/ai_api.php)" "up to 300" "over-long question rejected"

echo "=== B) Invalid API key (real call to api.anthropic.com, expect graceful fallback) ==="
start "sk-ant-invalid-test-key"; run
R=$(curl -s -b $J -c $J -d "csrf=$T&action=feedback&id=2" $B/ai_api.php); echo "     raw: $(echo "$R" | cut -c1-260)"
has "$R" '"source":"offline"' "falls back to offline when API rejects key"
echo "$R" | grep -q "AI unavailable" && pass "user-facing note explains why" || failt "note missing" "$R"
sleep 3.5; R=$(curl -s -b $J -c $J -d "csrf=$T&action=ask&q=who+is+top" $B/ai_api.php); echo "     chat: $(echo "$R" | cut -c1-200)"
has "$R" '"ok":false' "chat returns clean JSON error (no crash/warning)"
echo "$R" | grep -qi "warning\|fatal\|notice" && failt "PHP warning leaked into JSON" "$R" || pass "no PHP warnings in JSON responses"
echo "TOTAL: $P passed, $F failed"
