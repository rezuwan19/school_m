# School SMS — Agent Brain & Project Memory

> **READ THIS FIRST IN EVERY NEW CHAT!**
> This folder (`AGENT_MEMORY/`) is the persistent project memory for **School SMS (`d:\school_m`)**. Read `README.md`, `DECISIONS.md`, `CHANGELOG.md`, and `ROADMAP.md` before making architectural changes so past decisions, business rules, and deployment invariants are always preserved.

---

## 1. Project Identity & Topology
- **Framework:** Laravel 13.x (`PHP >= 8.3`), Spatie Laravel Permission (`^8.5`), custom Apple-inspired CSS (`public/css/apple-ui.css`, layout `resources/views/layout.blade.php` — NOT Tailwind CDN).
- **Local PC Workspace:** `d:\school_m\`
  - **`src/`** — Active Laravel application (git-ignored). Always edit and test here first.
  - **`overlay/`** — 1-to-1 Git-tracked mirror of all customized/added files. **Every edited/created file in `src/` MUST be synced to `overlay/` with 100% SHA-256 hash parity.**
- **GitHub Repository:** `https://github.com/rezuwan19/school_m.git` (branch: `main`).
- **Production Server (Termux on Android):**
  - Host: `192.168.0.116`, SSH Port: `8022`, User: `u0_a270`, PHP `8.5.13`, MariaDB (`ams`).
  - App path: `~/projects/ams/src` (and `~/projects/ams/overlay`).
  - Local HTTP server port: `127.0.0.1:8080`, exposed publicly via **Cloudflare Tunnel** at `https://ams.antbogura.com.bd`.
  - **Uploaded Files Storage (`CRITICAL`):** `~/projects/ams/src/storage/app/private` is symlinked to `~/ServerData/ams/uploads` (native Termux Linux ext4). **NEVER point uploads to `/sdcard/...`** — Android FUSE breaks Flysystem `chmod`/`LOCK_EX` and writes 0-byte files!
- **Local Automated Testing (PHPUnit):**
  - Local Windows CLI PHP is `8.1.21` (too old for Laravel 13).
  - Use **WSL2 Ubuntu (`PHP 8.3.37`)** with SQLite in-memory (`src/phpunit.xml`):
    ```powershell
    wsl -d Ubuntu-22.04 -- bash -lc "cd /mnt/d/school_m/src && ./vendor/bin/phpunit"
    ```

---

## 2. Memory Files Index
- **[DECISIONS.md](DECISIONS.md)** — All agreed business rules, attendance formulas, security boundaries, and coding invariants.
- **[CHANGELOG.md](CHANGELOG.md)** — Chronological record of all implemented features, bug fixes, and Git commits.
- **[ROADMAP.md](ROADMAP.md)** — Pending physical hardware verification (ZKTeco SenseFace 2A) and future feature plans.

---

## 3. Critical Engineering Rules (Never Violate)
1. **No Hardcoded Attendance Rules:** All shift times, grace minutes, cutoffs, holidays, and calculation methods must remain database/Admin-Panel configurable.
2. **Never Store Biometric Templates in MySQL:** Fingerprint/face templates stay strictly on the ZKTeco SenseFace 2A device.
3. **Blade Compiler Rule:** Never mix `@php(...)` inline expressions and `@php ... @endphp` blocks inside the same Blade file.
4. **Always Sync `src/` ↔ `overlay/`:** Verify SHA-256 match on every modified file before committing or deploying.
5. **Never Deploy Without Testing:** Run relevant PHPUnit suites in WSL2 (`PHP 8.3`) and `php -l` before pushing to Termux/GitHub.
6. **Keep This Memory Updated:** Whenever a major feature, business rule, or architecture decision changes, append an entry to `CHANGELOG.md` and update `DECISIONS.md` / `ROADMAP.md`.
