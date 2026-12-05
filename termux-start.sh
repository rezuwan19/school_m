#!/data/data/com.termux/files/usr/bin/bash
# 24/7 VPS-like Runner for Android Termux (MariaDB + PHP Workers + Laravel Scheduler + Cloudflare Tunnel)
set -euo pipefail

cd "$(dirname "$0")"
ROOT_DIR="$(pwd)"
SRC_DIR="$ROOT_DIR/src"
LOG_DIR="$ROOT_DIR/logs"
mkdir -p "$LOG_DIR"

# Load optional saved Cloudflare Tunnel token from ~/.school_sms_cf_token
if [ -z "${CF_TUNNEL_TOKEN:-}" ] && [ -f "$HOME/.school_sms_cf_token" ]; then
  CF_TUNNEL_TOKEN="$(cat "$HOME/.school_sms_cf_token" | tr -d '[:space:]')"
fi

# Keep Android CPU awake 24/7
if command -v termux-wake-lock >/dev/null 2>&1; then
  termux-wake-lock || true
fi

# 1. Ensure MariaDB is running
if ! pgrep -x mariadbd >/dev/null 2>&1 && ! pgrep -x mysqld >/dev/null 2>&1; then
  echo "==> Starting MariaDB..."
  nohup mariadbd-safe --datadir="$PREFIX/var/lib/mysql" >"$LOG_DIR/mariadb.log" 2>&1 &
  for i in $(seq 1 20); do
    if mariadb-admin ping >/dev/null 2>&1; then break; fi
    sleep 1
  done
fi

# Kill existing tmux session if restarting
if tmux has-session -t school_sms 2>/dev/null; then
  tmux kill-session -t school_sms
fi

echo "==> Starting 24/7 tmux session 'school_sms'..."

# Window 1: PHP Built-in Multi-Worker Web Server (auto-restart loop)
tmux new-session -d -s school_sms -n web \
  "cd '$SRC_DIR' && while true; do PHP_CLI_SERVER_WORKERS=4 php -d upload_max_filesize=64M -d post_max_size=64M -S 127.0.0.1:8080 -t public >> '$LOG_DIR/web.log' 2>&1; sleep 2; done"

# Window 2: Laravel Scheduler (auto-restart loop — runs Telegram daily summary at 17:00 Asia/Dhaka)
tmux new-window -t school_sms -n scheduler \
  "cd '$SRC_DIR' && while true; do php artisan schedule:work >> '$LOG_DIR/scheduler.log' 2>&1; sleep 5; done"

# Window 3: Cloudflare Tunnel (permanent token if provided, otherwise instant Quick Tunnel)
if [ -n "${CF_TUNNEL_TOKEN:-}" ]; then
  echo "${CF_TUNNEL_TOKEN}" > "$HOME/.school_sms_cf_token"
  tmux new-window -t school_sms -n tunnel \
    "while true; do cloudflared tunnel --no-autoupdate run --token '${CF_TUNNEL_TOKEN}' >> '$LOG_DIR/cloudflared.log' 2>&1; sleep 3; done"
  TUNNEL_MODE="Named Tunnel (Permanent Domain)"
else
  tmux new-window -t school_sms -n tunnel \
    "while true; do cloudflared tunnel --no-autoupdate --url http://127.0.0.1:8080 >> '$LOG_DIR/cloudflared.log' 2>&1; sleep 3; done"
  TUNNEL_MODE="Quick Tunnel (Temporary trycloudflare.com URL — check logs/cloudflared.log)"
fi

sleep 3
echo
echo "✅ School SMS is running 24/7!"
echo "   Local URL : http://127.0.0.1:8080"
echo "   Tunnel    : $TUNNEL_MODE"
if [ -z "${CF_TUNNEL_TOKEN:-}" ]; then
  QUICK_URL=$(grep -oE 'https://[a-zA-Z0-9.-]+\.trycloudflare\.com' "$LOG_DIR/cloudflared.log" | tail -n 1 || true)
  if [ -n "$QUICK_URL" ]; then
    echo "   Public URL: $QUICK_URL"
  else
    echo "   Public URL: run 'grep trycloudflare logs/cloudflared.log' in a few seconds"
  fi
fi
echo "   View live logs : tmux attach -t school_sms"
echo "   Stop all       : bash termux-stop.sh"
