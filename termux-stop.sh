#!/data/data/com.termux/files/usr/bin/bash
set -euo pipefail

if tmux has-session -t school_sms 2>/dev/null; then
  tmux kill-session -t school_sms
  echo "Stopped school_sms tmux session (web, scheduler, cloudflared)."
else
  echo "school_sms tmux session is not running."
fi

if command -v termux-wake-unlock >/dev/null 2>&1; then
  termux-wake-unlock || true
fi
