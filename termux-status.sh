#!/data/data/com.termux/files/usr/bin/bash
# Show all running projects, assigned ports, databases, and active listening TCP ports on Termux
set -u

echo "============================================================"
echo "  ANDROID TERMUX SERVER STATUS  ($(date '+%Y-%m-%d %I:%M %p'))"
echo "============================================================"

if mariadb-admin ping >/dev/null 2>&1; then
  echo "  MariaDB : RUNNING (port 3306)"
else
  echo "  MariaDB : STOPPED"
fi

if pgrep -x sshd >/dev/null 2>&1; then
  echo "  SSH     : RUNNING (port 8022)"
else
  echo "  SSH     : STOPPED"
fi

echo
echo "--- Configured Projects (~/projects/*) ---"
printf "  %-14s %-7s %-12s %-10s %s\n" "PROJECT" "PORT" "DATABASE" "STATUS" "DATA_DIR"
printf "  %-14s %-7s %-12s %-10s %s\n" "-------" "----" "--------" "------" "--------"

USED_PORTS=""
for dir in "$HOME"/projects/*; do
  [ -d "$dir" ] || continue
  env_file="$dir/.termux.env"
  name="$(basename "$dir")"
  port="-"
  db="-"
  data="-"
  if [ -f "$env_file" ]; then
    # shellcheck disable=SC1090
    source "$env_file"
    name="${PROJECT_NAME:-$name}"
    port="${APP_PORT:--}"
    db="${DB_NAME:--}"
    data="${DATA_DIR:--}"
  fi
  if [ "$port" != "-" ]; then
    USED_PORTS="$USED_PORTS $port"
  fi
  if tmux has-session -t "app_${name}" 2>/dev/null; then
    st="RUNNING"
  else
    st="STOPPED"
  fi
  printf "  %-14s %-7s %-12s %-10s %s\n" "$name" "$port" "$db" "$st" "$data"
done

echo
echo "--- Active Project Endpoints & Ports ---"
if mariadb-admin ping >/dev/null 2>&1; then
  echo "  [OK] 127.0.0.1:3306  -> MariaDB"
fi
if pgrep -f "sshd" >/dev/null 2>&1; then
  echo "  [OK] 0.0.0.0:8022    -> SSH"
fi
for p in $USED_PORTS; do
  code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 2 "http://127.0.0.1:${p}/login" || echo "000")
  if [ "$code" != "000" ]; then
    echo "  [OK] 127.0.0.1:${p}  -> HTTP ${code}"
  else
    echo "  [--] 127.0.0.1:${p}  -> Not responding"
  fi
done

echo
echo "--- Suggested Next Free Port ---"
next_port=8080
while echo "$USED_PORTS" | grep -qw "$next_port"; do
  next_port=$((next_port + 1))
done
echo "  Next available APP_PORT: $next_port"
echo
echo "  Live logs : tmux attach -t app_ams   (detach: Ctrl+B then D)"
echo "============================================================"
