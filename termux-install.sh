#!/data/data/com.termux/files/usr/bin/bash
# Android Termux Multi-Project Isolated Installer for School SMS
# Usage:
#   PROJECT_NAME=school_m APP_PORT=8081 DATA_DIR="$HOME/storage/shared/ServerData/school_m" bash termux-install.sh [--demo]
set -euo pipefail

cd "$(dirname "$0")"
ROOT_DIR="$(pwd)"
SRC_DIR="$ROOT_DIR/src"

PROJECT_NAME="${PROJECT_NAME:-school_m}"
APP_PORT="${APP_PORT:-8081}"
DB_NAME="${DB_NAME:-$PROJECT_NAME}"
DB_USER="${DB_USER:-sms_${PROJECT_NAME}}"
DB_PASS="${DB_PASS:-sms_secret}"

if [ -z "${DATA_DIR:-}" ]; then
  if [ -d "$HOME/storage/shared" ]; then
    DATA_DIR="$HOME/storage/shared/ServerData/$PROJECT_NAME"
  else
    DATA_DIR="$HOME/ServerData/$PROJECT_NAME"
  fi
fi

mkdir -p "$DATA_DIR/uploads" "$DATA_DIR/backups" "$ROOT_DIR/logs"

# Save per-project isolated configuration
cat > "$ROOT_DIR/.termux.env" <<EOF
PROJECT_NAME="$PROJECT_NAME"
APP_PORT="$APP_PORT"
DB_NAME="$DB_NAME"
DB_USER="$DB_USER"
DB_PASS="$DB_PASS"
DATA_DIR="$DATA_DIR"
BACKUP_INTERVAL_HOURS="6"
BACKUP_KEEP_DAYS="30"
GDRIVE_REMOTE=""
EOF

echo "==> [1/6] Installing Termux packages (PHP, Composer, MariaDB, Cloudflared, tmux)..."
pkg update -y
pkg install -y php composer mariadb git cloudflared tmux curl unzip gzip

echo "==> [2/6] Initializing MariaDB & isolated database '$DB_NAME'..."
if [ ! -d "$PREFIX/var/lib/mysql/mysql" ]; then
  mariadb-install-db
fi

if ! pgrep -x mariadbd >/dev/null 2>&1 && ! pgrep -x mysqld >/dev/null 2>&1; then
  nohup mariadbd-safe --datadir="$PREFIX/var/lib/mysql" >/dev/null 2>&1 &
  for i in $(seq 1 20); do
    if mariadb-admin ping >/dev/null 2>&1; then break; fi
    sleep 1
  done
fi

mariadb -u root <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL

echo "==> [3/6] Installing Laravel & Spatie Permission into src/..."
mkdir -p "$SRC_DIR"
if [ ! -f "$SRC_DIR/artisan" ]; then
  composer create-project laravel/laravel "$SRC_DIR" --no-interaction
fi

cd "$SRC_DIR"
if ! grep -q '"spatie/laravel-permission"' composer.json; then
  composer require spatie/laravel-permission --no-interaction
  php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider" --no-interaction
  for pf in "$SRC_DIR/database/migrations/"*_create_permission_tables.php; do
    [ -f "$pf" ] && mv "$pf" "$SRC_DIR/database/migrations/2026_12_03_102339_create_permission_tables.php" && break
  done
fi

echo "==> [4/6] Applying School SMS overlay & linking DATA_DIR..."
cp -r "$ROOT_DIR/overlay/." "$SRC_DIR/"

# Store all uploaded student/teacher files directly in $DATA_DIR/uploads for Google Drive sync
mkdir -p "$SRC_DIR/storage/app"
if [ -d "$SRC_DIR/storage/app/private" ] && [ ! -L "$SRC_DIR/storage/app/private" ]; then
  cp -rn "$SRC_DIR/storage/app/private/." "$DATA_DIR/uploads/" 2>/dev/null || true
  rm -rf "$SRC_DIR/storage/app/private"
fi
ln -sfn "$DATA_DIR/uploads" "$SRC_DIR/storage/app/private"

echo "==> [5/6] Configuring .env (Asia/Dhaka + isolated port $APP_PORT + DB $DB_NAME)..."
[ -f "$SRC_DIR/.env" ] || cp "$SRC_DIR/.env.example" "$SRC_DIR/.env"

setenv() {
  if grep -q "^$1=" "$SRC_DIR/.env"; then
    sed -i "s|^$1=.*|$1=$2|" "$SRC_DIR/.env"
  elif grep -q "^# *$1=" "$SRC_DIR/.env"; then
    sed -i "s|^# *$1=.*|$1=$2|" "$SRC_DIR/.env"
  else
    echo "$1=$2" >> "$SRC_DIR/.env"
  fi
}

setenv APP_NAME "\"School SMS\""
setenv APP_ENV production
setenv APP_DEBUG false
setenv APP_URL "http://127.0.0.1:${APP_PORT}"
setenv APP_TIMEZONE Asia/Dhaka
setenv DB_CONNECTION mysql
setenv DB_HOST 127.0.0.1
setenv DB_PORT 3306
setenv DB_DATABASE "$DB_NAME"
setenv DB_USERNAME "$DB_USER"
setenv DB_PASSWORD "$DB_PASS"
setenv SESSION_DRIVER database

if ! grep -q "^APP_KEY=base64:" "$SRC_DIR/.env"; then
  php artisan key:generate --force
fi

echo "==> [6/6] Running migrations, seeders & initial SQL backup..."
php artisan migrate --force
php artisan db:seed --force
if [ "${1:-}" = "--demo" ]; then
  php artisan db:seed --class=DemoSeeder --force
fi

php artisan optimize:clear
chmod +x "$ROOT_DIR/termux-start.sh" "$ROOT_DIR/termux-stop.sh" "$ROOT_DIR/termux-backup.sh"
bash "$ROOT_DIR/termux-backup.sh"

echo
echo "✅ Project '$PROJECT_NAME' installed cleanly!"
echo "   Port      : $APP_PORT"
echo "   Database  : $DB_NAME"
echo "   Data/Sync : $DATA_DIR  (point Google Drive / rclone here)"
echo "   Start 24/7: bash termux-start.sh"
