#!/data/data/com.termux/files/usr/bin/bash
# 24/7 Isolated Multi-Project Runner for Android Termux
set -euo pipefail

cd "$(dirname "$0")"
ROOT_DIR="$(pwd)"
SRC_DIR="$ROOT_DIR/src"
LOG_DIR="$ROOT_DIR/logs"
mkdir -p "$LOG_DIR"

if [ -f "$ROOT_DIR/.termux.env" ]; then
  # shellcheck disable=SC1091
  source "$ROOT_DIR/.termux.env"
fi

PROJECT_NAME="${PROJECT_NAME:-school_m}"
APP_PORT="${APP_PORT:-8081}"
BACKUP_INTERVAL_HOURS="${BACKUP_INTERVAL_HOURS:-6}"
SESSION_NAME="app_${PROJECT_NAME}"
TOKEN_FILE="$HOME/.cf_token_${PROJECT_NAME}"

if [ -z "${CF_TUNNEL_TOKEN:-}" ] && [ -f "$TOKEN_FILE" ]; then
  CF_TUNNEL_TOKEN="$(tr -d '[:space:]' < "$TOKEN_FILE")"
fi

if command -v termux-wake-lock >/dev/null 2>&1; then
  termux-wake-lock || true
fi

# 1. Shared MariaDB daemon (each project uses its own isolated database)
if ! pgrep -x mariadbd >/dev/null 2>&1 && ! pgrep -x mysqld >/dev/null 2>&1; then
  echo "==> Starting MariaDB..."
  nohup mariadbd-safe --datadir="$PREFIX/var/lib/mysql" >"$LOG_DIR/mariadb.log" 2>&1 &
  for i in $(seq 1 20); do
    if mariadb-admin ping >/dev/null 2>&1; then break; fi
    sleep 1
  done
fi

if tmux has-session -t "$SESSION_NAME" 2>/dev/null; then
  tmux kill-session -t "$SESSION_NAME"
fi

echo "==> Starting 24/7 isolated session '$SESSION_NAME' on port $APP_PORT..."

# Window 1: PHP Multi-Worker Web Server
tmux new-session -d -s "$SESSION_NAME" -n web \
  "cd '$SRC_DIR' && while true; do PHP_CLI_SERVER_WORKERS=4 php -d upload_max_filesize=64M -d post_max_size=64M -S 127.0.0.1:${APP_PORT} -t public >> '$LOG_DIR/web.log' 2>&1; sleep 2; done"

# Window 2: Laravel Scheduler
tmux new-window -t "$SESSION_NAME" -n scheduler \
  "cd '$SRC_DIR' && while true; do php artisan schedule:work >> '$LOG_DIR/scheduler.log' 2>&1; sleep 5; done"

# Window 3: Periodic SQL Backup + Google Drive Sync
SLEEP_SEC=$((BACKUP_INTERVAL_HOURS * 3600))
tmux new-window -t "$SESSION_NAME" -n backup \
  "cd '$ROOT_DIR' && while true; do bash termux-backup.sh >> '$LOG_DIR/backup.log' 2>&1 || true; sleep ${SLEEP_SEC}; done"

# Window 4: Cloudflare Tunnel for this specific project/port
if [ -n "${CF_TUNNEL_TOKEN:-}" ]; then
  echo "${CF_TUNNEL_TOKEN}" > "$TOKEN_FILE"
  tmux new-window -t "$SESSION_NAME" -n tunnel \
    "while true; do cloudflared tunnel --no-autoupdate run --token '${CF_TUNNEL_TOKEN}' >> '$LOG_DIR/cloudflared.log' 2>&1; sleep 3; done"
  TUNNEL_MODE="Named Tunnel (Permanent Domain -> 127.0.0.1:${APP_PORT})"
else
  tmux new-window -t "$SESSION_NAME" -n tunnel \
    "while true; do cloudflared tunnel --no-autoupdate --url http://127.0.0.1:${APP_PORT} >> '$LOG_DIR/cloudflared.log' 2>&1; sleep 3; done"
  TUNNEL_MODE="Quick Tunnel (Temporary trycloudflare.com URL -> 127.0.0.1:${APP_PORT})"
fi

sleep 3
echo
echo "✅ '$PROJECT_NAME' is running 24/7!"
echo "   Local URL : http://127.0.0.1:${APP_PORT}"
echo "   Data/Sync : ${DATA_DIR:-not set}"
echo "   Tunnel    : $TUNNEL_MODE"
echo "   Logs/View : tmux attach -t $SESSION_NAME"
echo "   Stop      : bash termux-stop.sh"
