# ভিএস কোডে চালানোর নির্দেশ

সিস্টেম Docker-এ চলে (PHP + Nginx + MySQL একসাথে)। আপনাকে PHP বা MySQL আলাদা ইনস্টল করতে হবে না।
**Windows হলে ক্রমানুসারে "ক" ধাপ, লিনাক্স/Ubuntu হলে সরাসরি "খ" ধাপ।**

## ক. Windows (এক-কালীন প্রস্তুতি, ~২০ মিনিট)
1. **WSL2 + Ubuntu:** PowerShell **Run as administrator** খুলে `wsl --install` চালান, পিসি রিস্টার্ট দিন, খুলে Ubuntu-র জন্য ইউজারনেম/পাসওয়ার্ড দিন।
2. **Docker Desktop** ইনস্টল করুন (docker.com)। Settings → General → "Use the WSL 2 based engine" চালু; Settings → Resources → WSL integration → **Ubuntu** চালু।
3. **VS Code** ইনস্টল করে এক্সটেনশন বসান: **WSL** (Microsoft), **Docker** (Microsoft)। ইচ্ছে হলে **PHP Intelephense**, **Laravel Blade Snippets**।
4. VS Code-এ `F1` চেপে **"WSL: Connect to WSL"** দিন। নিচের বাম কোণে "WSL: Ubuntu" দেখালে ঠিক আছে।

> সবচেয়ে জরুরি: প্রজেক্ট **Ubuntu-র হোম ফোল্ডারে** রাখুন (`~/`), `C:\` বা `/mnt/c/` এ নয়। নইলে খুব ধীর চলে এবং ফাইল-পারমিশনে ভুগবেন।

## খ. ইনস্টল ও প্রথম রান
VS Code-এ **Terminal → New Terminal** (এটা এখন Ubuntu টার্মিনাল) খুলে:
```bash
sudo apt-get update && sudo apt-get install -y unzip          # একবারই; unzip না থাকলে
cp /mnt/c/Users/<আপনার-উইন্ডোজ-নাম>/Downloads/school-sms-v0_1_2.zip ~/    # জিপটা Downloads-এ থাকলে
cd ~ && unzip school-sms-v0_1_2.zip && cd school-sms
chmod +x install.sh
./install.sh --demo
```
লিনাক্সে জিপ যেখানেই থাকুক, `unzip` করে `school-sms` ফোল্ডারে ঢুকে শেষ দুই লাইন চালান।

প্রথমবারে ৫-১০ মিনিট লাগতে পারে (Docker ইমেজ নামানো, Laravel ও প্যাকেজ ইনস্টল)। শেষে দেখাবে:
```
✅ প্রস্তুত:  http://localhost:8080
   লগইন: admin@school.test  /  ChangeMe123!
```
ব্রাউজারে **http://localhost:8080** খুলুন। ডেমো লগইন (সবার পাসওয়ার্ড `ChangeMe123!`): `admin@school.test`, `principal@school.test`, `accountant@school.test`, `classteacher@school.test`, `subjectteacher@school.test`, `otherteacher@school.test`।

## গ. ফোল্ডার ভিএস কোডে খোলা
টার্মিনালে `school-sms` ফোল্ডারে থেকে: `code .` (বা File → Open Folder → `/home/<নাম>/school-sms`)।
- `src/` = চালু থাকা Laravel অ্যাপ (ইনস্টলের সময় তৈরি হয়)।
- `overlay/` = আমার লেখা কোড (ইনস্টলে `src/`-তে কপি হয়)।
- `updates/` = ওয়েব-আপডেটারের জিপ।

## ঘ. টেস্ট চালানো (প্রথম রানে অবশ্যই)
```bash
docker compose exec app php artisan test
```
সব সবুজ হওয়ার কথা। কিছু লাল হলে **পুরো আউটপুট কপি করে আমাকে পাঠান** (HTTP টেস্টগুলো এই প্রথম আসল অ্যাপে চলবে)। এরপর `docs/TESTING.md`-এর চেকলিস্ট ধরে ব্রাউজারে দেখুন।

## ঙ. প্রতিদিনের কমান্ড
| কাজ | কমান্ড (`school-sms` ফোল্ডারে) |
|---|---|
| চালু | `docker compose up -d` |
| বন্ধ | `docker compose down` (ডেটা থাকে) |
| লগ দেখা | `docker compose logs -f web app` |
| অ্যাপের এরর লগ | `docker compose exec app tail -n 80 storage/logs/laravel.log` |
| নতুন স্টাফ ইউজার | `docker compose exec app php artisan sms:make-user accountant2@school.test "Name" accountant` |
| ডাটাবেস মাইগ্রেশন | `docker compose exec app php artisan migrate` |
| **সব ডেটা মুছে নতুন করে** (ডেমো রিসেট) | `docker compose down -v && rm -rf src && ./install.sh --demo` |

## চ. আগে ইনস্টল থাকলে আপডেট
লগইন `admin@school.test` → **Update** → `updates/` ফোল্ডারের জিপ ক্রমানুসারে আপলোড (`update-0.1.2-fees.zip`, তারপর `update-0.1.3-student-page-fix.zip`)। সিস্টেম নিজে ব্যাকআপ নেয় ও মাইগ্রেট চালায়। গোলমাল হলে একই পাতা থেকে আগের ভার্সনে ফেরা যায়।

## ছ. সমস্যা হলে
| লক্ষণ | সমাধান |
|---|---|
| `install.sh: cannot execute` / `bad interpreter ^M` | `sed -i 's/\r$//' install.sh && chmod +x install.sh` |
| `docker: command not found` (WSL) | Docker Desktop চালু আছে কি এবং WSL integration-এ Ubuntu চালু কি দেখুন |
| `port 8080 is already allocated` | যে প্রোগ্রাম ৮০৮০ ব্যবহার করছে সেটা বন্ধ করুন, বা `docker-compose.yml`-এ `"8080:80"` → `"8081:80"` করে `http://localhost:8081` খুলুন (`APP_URL`-ও বদলান) |
| `composer` ধাপে ব্যর্থ / নেটওয়ার্ক এরর | ইন্টারনেট ঠিক আছে কি দেখুন, তারপর `rm -rf src && ./install.sh --demo` আবার |
| মাইগ্রেশন ব্যর্থ (MySQL প্রস্তুত নয়) | ১ মিনিট পরে `docker compose exec app php artisan migrate` ও `... db:seed --force` |
| ব্রাউজারে 500 এরর | উপরের "অ্যাপের এরর লগ" কমান্ডের আউটপুট আমাকে পাঠান |
| `Permission denied` (storage) | `.env`-এর `UID`/`GID` আপনার `id -u` / `id -g`-এর সমান কি দেখুন, তারপর `docker compose down && ./install.sh` |
| ক্লাস-নট-ফাউন্ড এরর | `docker compose exec app composer dump-autoload && docker compose exec app php artisan optimize:clear` |

## জ. ইন্টারনেট সার্ভারে দেওয়ার আগে
`../README.md`-র শেষ অংশ **"ইন্টারনেট সার্ভারে দেওয়ার আগে"** অবশ্যই পড়ুন। বিশেষ করে ডাটাবেস পোর্ট বন্ধ করা, ডেমো অ্যাডমিন পাসওয়ার্ড বাদ দেওয়া, `APP_DEBUG=false`, HTTPS ও ব্যাকআপ।
