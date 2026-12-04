#!/usr/bin/env bash
# এক কমান্ডে ইনস্টল:  ./install.sh        (ডেমো ডেটাসহ:  ./install.sh --demo)
set -euo pipefail
cd "$(dirname "$0")"

[ -f .env ] || cp .env.example .env
sed -i "s/^UID=.*/UID=$(id -u)/; s/^GID=.*/GID=$(id -g)/" .env
mkdir -p src

echo "==> Docker ইমেজ বানানো হচ্ছে..."
docker compose build

if [ ! -f src/artisan ]; then
  echo "==> Laravel ইনস্টল হচ্ছে (প্রথমবার, কয়েক মিনিট লাগতে পারে)..."
  docker compose run --rm app composer create-project laravel/laravel . --no-interaction
fi

echo "==> রোল-পারমিশন প্যাকেজ..."
docker compose run --rm app composer require spatie/laravel-permission --no-interaction
docker compose run --rm app php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider" --no-interaction

echo "==> সিস্টেমের ফাইল বসানো হচ্ছে..."
cp -r overlay/. src/

setenv() { # setenv KEY VALUE
  if grep -q "^$1=" src/.env; then sed -i "s|^$1=.*|$1=$2|" src/.env
  elif grep -q "^# *$1=" src/.env; then sed -i "s|^# *$1=.*|$1=$2|" src/.env
  else echo "$1=$2" >> src/.env; fi
}
setenv APP_ENV local
setenv APP_URL http://localhost:8080
setenv APP_TIMEZONE Asia/Dhaka
setenv DB_CONNECTION mysql
setenv DB_HOST db
setenv DB_PORT 3306
setenv DB_DATABASE school_sms
setenv DB_USERNAME sms
setenv DB_PASSWORD sms_secret

docker compose up -d
echo "==> ডাটাবেস প্রস্তুত হওয়ার অপেক্ষা..."
for i in $(seq 1 30); do
  if docker compose exec -T app php artisan migrate --force >/tmp/sms_migrate.log 2>&1; then break; fi
  [ "$i" = 30 ] && { cat /tmp/sms_migrate.log; echo "মাইগ্রেশন ব্যর্থ"; exit 1; }
  sleep 3
done
cat /tmp/sms_migrate.log | tail -5
docker compose exec -T app php artisan db:seed --force
if [ "${1:-}" = "--demo" ]; then docker compose exec -T app php artisan db:seed --class=DemoSeeder --force; fi

echo
echo "✅ প্রস্তুত:  http://localhost:8080"
echo "   লগইন: admin@school.test  /  ChangeMe123!"
echo "   টেস্ট চালাতে: docker compose exec app php artisan test"
