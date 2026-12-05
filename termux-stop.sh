#!/data/data/com.termux/files/usr/bin/bash
set -euo pipefail

cd "$(dirname "$0")"
if [ -f ".termux.env" ]; then
  # shellcheck disable=SC1091
  source ".termux.env"
fi

PROJECT_NAME="${PROJECT_NAME:-school_m}"
SESSION_NAME="app_${PROJECT_NAME}"

if tmux has-session -t "$SESSION_NAME" 2>/dev/null; then
  tmux kill-session -t "$SESSION_NAME"
  echo "Stopped '$SESSION_NAME' (web, scheduler, backup, cloudflared)."
else
  echo "Session '$SESSION_NAME' is not running."
fi
