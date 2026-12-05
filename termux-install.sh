#!/data/data/com.termux/files/usr/bin/bash
# Android Termux One-Command Installer for School SMS
# Usage: bash termux-install.sh [--demo]
set -euo pipefail

cd "$(dirname "$0")"
ROOT_DIR="$(pwd)"
SRC_DIR="$ROOT_DIR/src"

echo "==> [1/6] Updating Termux packages & installing PHP, MariaDB, Cloudflared, tmux..."
pkg update -y
pkg install -y php composer mariadb git cloudflared tmux curl unzip

echo "==> [2/6] Initializing MariaDB..."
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

mariadb -u root <<'SQL'
CREATE DATABASE IF NOT EXISTS school_sms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'sms'@'127.0.0.1' IDENTIFIED BY 'sms_secret';
CREATE USER IF NOT EXISTS 'sms'@'localhost' IDENTIFIED BY 'sms_secret';
GRANT ALL PRIVILEGES ON school_sms.* TO 'sms'@'127.0.0.1';
GRANT ALL PRIVILEGES ON school_sms.* TO 'sms'@'localhost';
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
fi

echo "==> [4/6] Applying School SMS overlay..."
cp -r "$ROOT_DIR/overlay/." "$SRC_DIR/"

echo "==> [5/6] Configuring .env (Asia/Dhaka + MariaDB)..."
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
setenv APP_URL http://127.0.0.1:8080
setenv APP_TIMEZONE Asia/Dhaka
setenv DB_CONNECTION mysql
setenv DB_HOST 127.0.0.1
setenv DB_PORT 3306
setenv DB_DATABASE school_sms
setenv DB_USERNAME sms
setenv DB_PASSWORD sms_secret
setenv SESSION_DRIVER database

if ! grep -q "^APP_KEY=base64:" "$SRC_DIR/.env"; then
  php artisan key:generate --force
fi

echo "==> [6/6] Running database migrations & seeders..."
php artisan migrate --force
php artisan db:seed --force
if [ "${1:-}" = "--demo" ]; then
  php artisan db:seed --class=DemoSeeder --force
fi

php artisan optimize:clear
chmod +x "$ROOT_DIR/termux-start.sh" "$ROOT_DIR/termux-stop.sh"

echo
echo "✅ Termux setup complete!"
echo "   Start 24/7 server:  bash termux-start.sh"
echo "   With Cloudflare token: CF_TUNNEL_TOKEN=<YOUR_TOKEN> bash termux-start.sh"
echo "   Default Login: admin@school.test / ChangeMe123!"
