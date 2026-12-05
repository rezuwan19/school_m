# Running School SMS 24/7 on Android (Termux + Cloudflare Tunnel)

You can run the entire **School SMS** backend, frontend, MariaDB database, scheduled Telegram alerts, and public HTTPS access directly from an Android phone using **Termux** and **Cloudflare Tunnel**—just like a VPS.

---

## 1. Install Required Android Apps (From F-Droid, NOT Google Play)
> **Important:** Google Play's Termux is outdated and unsupported. Install from **F-Droid**:
1. **Termux**
2. **Termux:Boot** (optional, for auto-starting after phone reboot)

---

## 2. One-Command Project Installation in Termux
Open **Termux** and run:

```bash
termux-setup-storage
pkg update -y && pkg install -y git
git clone https://github.com/rezuwan19/school_m.git ~/school_m
cd ~/school_m
bash termux-install.sh
```
*(Add `--demo` at the end if you want demo students/teachers seeded.)*

This automatically installs **PHP 8.3+**, **Composer**, **MariaDB**, **Cloudflared**, **tmux**, sets up the `school_sms` database, configures `Asia/Dhaka` (`+06:00`), and runs all migrations.

---

## 3. Public Live URL via Cloudflare Tunnel

### Option A: Permanent Custom Domain (Recommended for Production)
1. Go to **Cloudflare Zero Trust Dashboard** -> **Networks** -> **Tunnels** -> **Create a tunnel** -> **Cloudflared**.
2. Add a **Public Hostname** (e.g. `school.yourdomain.com`) pointing to:
   - **Type:** `HTTP`
   - **URL:** `127.0.0.1:8080`
3. Copy the tunnel token and start the 24/7 server:
   ```bash
   cd ~/school_m
   CF_TUNNEL_TOKEN="YOUR_CLOUDFLARE_TUNNEL_TOKEN" bash termux-start.sh
   ```
   *(The token is saved to `~/.school_sms_cf_token`, so future runs only need `bash termux-start.sh`.)*
4. Update `APP_URL` in `~/school_m/src/.env` to `https://school.yourdomain.com` and run `php src/artisan optimize:clear`.

### Option B: Instant Free Quick Tunnel (No Domain Needed)
Just run:
```bash
cd ~/school_m
bash termux-start.sh
```
It will print a public `https://....trycloudflare.com` URL (or check `grep trycloudflare ~/school_m/logs/cloudflared.log`).

---

## 4. Keeping It Running 24/7 Like a VPS
`termux-start.sh` already uses:
- `termux-wake-lock` to prevent CPU sleep.
- `tmux` + auto-restart loops for **MariaDB**, **4-worker PHP server (`127.0.0.1:8080`)**, **Laravel Scheduler (`schedule:work`)**, and **Cloudflare Tunnel (`cloudflared`)**.

To prevent Android from killing Termux in the background:
1. **Android Settings -> Apps -> Termux -> Battery -> Unrestricted** (disable battery optimization).
2. **Android Settings -> Apps -> Termux:Boot -> Battery -> Unrestricted**.
3. Lock Termux in Android's recent apps switcher (if your phone supports app pinning/locking).

### Auto-Start on Phone Reboot (Termux:Boot)
Open **Termux:Boot** once, then run in Termux:
```bash
mkdir -p ~/.termux/boot
cat > ~/.termux/boot/start-school-sms.sh <<'EOF'
#!/data/data/com.termux/files/usr/bin/bash
sleep 15
cd ~/school_m && bash termux-start.sh
EOF
chmod +x ~/.termux/boot/start-school-sms.sh
```

---

## 5. Useful Management Commands
- **Attach to live processes:** `tmux attach -t school_sms` (press `Ctrl+B` then `D` to detach without stopping)
- **Stop everything:** `bash ~/school_m/termux-stop.sh`
- **Update from GitHub:**
  ```bash
  cd ~/school_m
  git pull origin main
  cp -r overlay/. src/
  cd src && php artisan migrate --force && php artisan optimize:clear
  cd .. && bash termux-start.sh
  ```
