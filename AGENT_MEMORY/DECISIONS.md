# Architecture & Business Logic Decisions

## 1. Attendance Schedule & Scanning Rules
- **Separate Teacher vs Class Start Times:**
  - `attendance.teacher_start_time` = **`08:45`** (Teachers arriving at/before `08:45 AM` = `Present`, after `08:45 AM` + grace = `Late`).
  - `attendance.start_time` = **`09:00`** (Student/Class start time).
  - `attendance.end_time` = **`16:00`** (`04:00 PM` school closing & check-out time; leaving before `end_time - early_leave_minutes` sets `is_early_leave = true` + `early_leave_minutes`).
  - `attendance.half_day_weekday` = **`sat`** & `attendance.half_day_end_time` = **`13:00`** (configurable weekly half-day closing time for Saturday; leaving at/after `01:00 PM` on Saturday is on-time, not Early Leave).
  - `attendance.late_after_minutes` = **`0`** (live on Termux; configurable from `/settings`).
- **20-Minute Check-Out Cooldown & First-In / Last-Out:**
  - `attendance.checkout_min_minutes` = **`20`** (configurable in `/settings`).
  - 1st scan = `check_in_at` (stays fixed as First-In).
  - Re-scan within `min_gap_seconds` (`60s`) = `Duplicate scan ignored`.
  - Re-scan within `20` minutes of `check_in_at` = `Already present today`.
  - Any scan after `20` minutes of `check_in_at` = records/updates `check_out_at` (allows emergency early leave anytime; if scanned multiple times in a day, the **last scan** wins as `check_out_at`).
  - Scanning OUT on an `incomplete_punch` row automatically restores `status` to `present`/`late` and clears `is_incomplete_punch = false`.
  - Scanning IN on a system-generated `absent`/`holiday`/`leave` row (`check_in_at = NULL`) updates the row cleanly without throwing a 500 error.

## 2. ZKTeco SenseFace 2A Biometric Integration (Phases 3A, 3B, 3C)
- **ADMS / TA Push Endpoints (CSRF-exempt, rate-limited `120/min`, excluded from `AuditMutationMiddleware`):**
  - `GET /iclock/cdata`, `POST /iclock/cdata`, `GET /iclock/getrequest`, `POST /iclock/devicecmd`.
  - Device authenticated by registered active `serial_number` + optional per-device `push_token` (never logged).
  - Per-line deduplication via `payload_hash = sha256(UPPER(SN) | trimmed_raw_line)` so duplicate retries never break valid lines in a batch.
  - Unknown `device_user_id` stored as `unmapped_user` (`teacher_id = null`) — never auto-creates a `Teacher`.
- **Teacher PIN Mapping Priority:**
  - Non-null `scope_key` (`'global'` or `'device:{id}'`) enforces uniqueness on both MySQL/MariaDB and SQLite.
  - Strict resolution priority: **Device-Specific (`device:{id}`) > Global (`global`)**.
- **3-Tier Rule Precedence (`AttendanceRuleResolver`):**
  - **Tier 1:** Teacher-Specific Shift (`teachers.attendance_shift_id`)
  - **Tier 2:** Default School Shift (`attendance_shifts.is_default = true`)
  - **Tier 3:** Global Settings (`app_settings`)
  - Every nullable shift column falls through tier-by-tier.
- **Single-Grace Late Formula:** `late_cutoff = shift_start_at + late_after_minutes` (no double grace).
- **Manual Override Protection:** Records with `is_manual_override = true` or `source = 'manual'` are never overwritten by automatic biometric processing or daily finalization unless `$force = true`.
- **Daily Finalizer (`attendance:finalize-daily`):** Scheduled daily after `absent_cutoff_time` and at `17:05`. Precedence: Holiday → Teacher Leave → Incomplete Punch (past `shift_end_at`) → Absent (past `absent_cutoff_time`).

## 3. Roles, Scanner Kiosk & Privacy
- **Dedicated Scanner PC (`attendance_scanner` role):**
  - Created via **Access Control (`/access`)** (not Staff Directory).
  - **Exempt from Attendance Tracking** (`Teacher::ATTENDANCE_EXEMPT_ROLES` + `scopeAttendanceTracked()`): excluded from Dashboard, Attendance Reports, Visual Attendance, Daily Finalizer, Telegram Summary, and barcode attendance scans.
- **Peon / Staff with Scanner Permission:**
  - Granting direct `attendance.scan` permission via `/access` or Staff Profile gives them the extra **Attendance Scan** option while their own attendance continues to be tracked normally (self-scanning blocked).
- **Teacher Privacy:** Regular teachers only see their own attendance (`/my-attendance`); monthly date-by-date teacher attendance (`/attendance/teachers/monthly` and `/teachers/{uid}#attendance-history`) is restricted to `super_admin`, `principal`, and `head_teacher`.

## 4. Money Receipts (80mm POS, QR Verification & Direct PDF)
- **A-to-Z Configurable Fields (`ReceiptConfig::VISIBLE_FIELDS`):** 33 grouped checkboxes in `/settings#receipt-settings` controlling POS receipt, public QR verify page, and PDF.
- **Collector (Staff) Variations:** Separate toggles for Collector Name, Designation/Role, Employee No., Staff UID, Email, Phone, and Entry Time.
- **Main Scan (`/scan`) Support:** Accepts Student UID (`S...`), Teacher UID (`T...`), Money Receipt numbers (`B...`/`RCP-...`), and full QR verification URLs (`/verify/receipt/...`).

## 5. Telegram Alert Variations
- **Real-Time Alerts (`telegram.realtime_scope`):** `both` | `teacher` | `student` | `none`.
- **Daily Summary (`telegram.summary_scope`):** `both` | `teacher` | `student` (plus on-demand preview & send scope selector on `/alerts`).
- **Personal Teacher Attendance Alerts (`teachers.telegram_chat_id`):** Each teacher can have their own Telegram Chat ID set on their profile; whenever they check in or check out (barcode, manual, or ZKTeco biometric), they receive a personal confirmation message directly on their Telegram.

## 6. System Backup & Restore Center (`/admin/backups`)
- **Single Complete Full ZIP (`database.sql` + `files/private` + `files/public` + `manifest.json` with SHA-256).**
- **Auto-Replace Previous:** Creating a new backup automatically deletes all older backups on the server so only the single latest archive is stored.
- **1-Click Restore:** Upload any backup `.zip` (or restore latest server backup) to recover exact database + uploaded photos/documents. Scheduled daily at `02:00 AM`.

## 7. Settings UX
- All Settings labels and descriptions in `/settings` are **Bilingual (English + বাংলা)** for clear admin usability.

## 8. Attendance PDF Print Center (`attendance.print`)
- **4-Period A4 Landscape Reporting (`/attendance/print`, `/attendance/print/sheet`, `/attendance/print/pdf`):**
  - `AttendanceReportBuilder` builds O(1) batched DTOs across 4 periods: **Daily**, **Weekly** (Bangladesh Sat–Fri with Saturday half-day `01:00 PM` marker), **Monthly** (Days 01–31 full compact 1-page 283mm matrix or `month_layout=split` Days 01–15 / 16–31), and **Yearly** (Jan–Dec summary matrix) for both Teachers/Staff and Students (with left-side names and 12-hour AM/PM In/Out times via `SchoolTime::fmt12()` / `fmt12Compact()`).
  - **Primary Print Sheet (`/attendance/print/sheet`):** Standalone A4 Landscape Blade view (`@page { size: A4 landscape; margin: 7mm; }`, `283mm` fixed column layout, `print-color-adjust: exact`, screen-only toolbar with `show_times` and `month_layout` toggles, `auto_print=1` support).
  - **Direct Binary PDF (`/attendance/print/pdf`):** Pure-PHP `AttendanceReportPdf` upgraded for A4 Landscape (`MediaBox [0 0 842.00 595.00]`) with multi-line `\n` stacked cells, center alignment, holiday/half-day shading, 3-column signature block (`Prepared By | Headmaster | Principal`), and automatic `1–15 / 16–31` split for monthly exports with In/Out times.
  - **Attended Formula & Privacy:** `incomplete_punch` (`INC`) counts toward attended days (`P + L + INC`) in Landscape matrices; `HolidayCalendar::forRange()` batches holidays in 1 query; Headmaster visibility is gated strictly by `! $u->hasAnyRole(['super_admin', 'principal'])` so a delegated `computer_operator` can never view or print the Headmaster's row or individual sheet.
- Permission `attendance.print` is granted by default to `super_admin`, `principal`, and `head_teacher`.
- `computer_operator` is a built-in general staff role with **NO** `attendance.print` access by default; Super Admin, Principal, or Headmaster can delegate or revoke it per user from `/teachers/{uid}` (or per role from `/access`).
