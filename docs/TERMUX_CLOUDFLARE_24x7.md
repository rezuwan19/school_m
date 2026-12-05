# Running School SMS 24/7 on Android (Multi-Project + Google Drive Sync + Cloudflare Tunnel)

You can run **multiple isolated web projects** simultaneously on one Android phone in **Termux** with zero file, database, port, or tunnel conflicts—and keep every project's **SQL database backups and uploaded files** synced to **Google Drive** 24/7.

---

## 1. Clean Multi-Project Folder Layout (Zero Conflicts)

Keep each project in its own code folder and its own dedicated data/backup folder:

```text
~/projects/
  ├── school_m/          -> Port 8081 | DB: school_m  | tmux: app_school_m
  └── other_project/     -> Port 8082 | DB: other_db  | tmux: app_other_project

~/storage/shared/ServerData/   (Visible in Android File Manager -> Internal Storage/ServerData/)
  ├── school_m/
  │   ├── uploads/       <- All student & staff photos/documents (symlinked)
  │   └── backups/       <- Automatic compressed SQL dumps every 6 hours (.sql.gz)
  └── other_project/
      └── ...
```

Because `~/storage/shared/ServerData/` lives on Android shared storage, you can sync it directly to **Google Drive**.

---

## 2. Install School SMS in Termux (Isolated)

1. Install **Termux** and **Termux:Boot** from **F-Droid** (not Google Play).
2. Run in Termux:

```bash
termux-setup-storage
pkg update -y && pkg install -y git
mkdir -p ~/projects
git clone https://github.com/rezuwan19/school_m.git ~/projects/school_m
cd ~/projects/school_m

PROJECT_NAME=school_m \
APP_PORT=8081 \
DATA_DIR="$HOME/storage/shared/ServerData/school_m" \
bash termux-install.sh
```

This saves the project's isolated settings in `.termux.env` (never tracked by Git), creates its own database `school_m`, symlinks `src/storage/app/private` to `$DATA_DIR/uploads`, and takes an initial SQL backup.

---

## 3. Public Live URL via Cloudflare Tunnel (Per Project)

Each project runs its own `cloudflared` tunnel pointing to its own `APP_PORT`:
- In **Cloudflare Zero Trust -> Networks -> Tunnels**, create a tunnel for `school_m` pointing to `http://127.0.0.1:8081` (and for a second project, point its tunnel to `http://127.0.0.1:8082`).
- Start `school_m` 24/7:
  ```bash
  cd ~/projects/school_m
  CF_TUNNEL_TOKEN="YOUR_SCHOOL_M_TUNNEL_TOKEN" bash termux-start.sh
  ```
  *(Saved to `~/.cf_token_school_m`, so future starts only need `bash termux-start.sh`.)*

---

## 4. Automatic Database Backup + Google Drive Sync

Every 6 hours, `termux-backup.sh` dumps the MariaDB database (`mariadb-dump | gzip`) into `$DATA_DIR/backups/` and keeps the last 30 days. You can sync `$DATA_DIR` to Google Drive in **either** of two ways:

### Option A: Automatic `rclone` Sync inside Termux (Recommended)
1. Install `rclone` and connect Google Drive once:
   ```bash
   pkg install -y rclone
   rclone config   # Create a remote named: gdrive (type: drive)
   ```
2. Set `GDRIVE_REMOTE="gdrive:ServerData/school_m"` inside `~/projects/school_m/.termux.env`.
3. Restart `bash termux-start.sh` — now every 6-hour SQL backup & all uploaded files automatically sync to Google Drive!
   *(Run a manual backup + sync anytime with `bash termux-backup.sh`.)*

### Option B: Android App Sync (No CLI Setup)
1. Install **Autosync for Google Drive (DriveSync)** or **FolderSync** on Android.
2. Pair local folder `Internal Storage/ServerData/school_m` with your Google Drive folder `ServerData/school_m` (Upload-only or Two-way).

---

## 5. Keeping It Running 24/7 (Including After Reboot)
- Set **Android Settings -> Apps -> Termux** & **Termux:Boot -> Battery -> Unrestricted**.
- Auto-start all projects on phone reboot:
  ```bash
  mkdir -p ~/.termux/boot
  cat > ~/.termux/boot/start-all-servers.sh <<'EOF'
  #!/data/data/com.termux/files/usr/bin/bash
  sleep 15
  cd ~/projects/school_m && bash termux-start.sh
  # Add future projects here on their own ports:
  # cd ~/projects/other_project && bash termux-start.sh
  EOF
  chmod +x ~/.termux/boot/start-all-servers.sh
  ```
