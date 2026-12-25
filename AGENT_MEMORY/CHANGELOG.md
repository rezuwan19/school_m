# Project Changelog

## 2026-12-25
- **A4 Landscape 4-Period Attendance Print Center & PDF Upgrade (`/attendance/print/sheet` & `/attendance/print/pdf`):**
  - Added `App\Services\Attendance\AttendanceReportBuilder` (O(1) batched queries for Daily, Weekly Sat–Fri, Monthly 01–31 / split 01–15 & 16–31, and Yearly Jan–Dec across Teachers & Students), `HolidayCalendar::forRange()`, and `SchoolTime::fmt12()` / `fmt12Compact()`.
  - Added standalone A4 Landscape Blade Print View (`resources/views/attendance/print-landscape.blade.php`, `@page { size: A4 landscape; margin: 7mm; }`, 283mm exact table fit, In/Out 12h AM/PM toggle, Full/Split monthly toggle, `auto_print=1`).
  - Upgraded pure-PHP `AttendanceReportPdf` for `landscape => true` (`842x595pt` MediaBox, multi-line stacked cells, center align, compact matrix mode, 3-column signature block) and `AttendancePrintController` (`sheet()` + 4-period `pdf()` + strict `! $canSeeHead` Headmaster privacy fix).
  - Upgraded `print-center.blade.php`, `report.blade.php`, `teachers-monthly.blade.php`, and `teachers/show.blade.php` to wire into the 4-period A4 Landscape workflow, plus `AttendanceLandscapePrintTest` (`10 tests, 216 assertions` passing in WSL2 PHP 8.3).

## 2026-12-24
- **Telegram Date & 12h Time + Biometric 12-Hour Display:**
  - Added `SchoolTime::fmtDateTime()` (`d M Y, h:i(:s) A` in 12h mode) and updated all Telegram notifications (`TelegramAlertService`: real-time attendance, personal teacher IN/OUT, daily summary, notices, test alerts) to always include both **Date** and **12-hour Time**.
  - Updated all Biometric Admin UI tables (`raw-logs.blade.php`, `devices.blade.php`, `mappings.blade.php`, `shifts.blade.php`) from 24-hour (`H:i:s`) to 12-hour AM/PM format via `SchoolTime::fmtDateTime()` / `SchoolTime::fmt()`.
- **Daily & Monthly Attendance PDF Print Center (`/attendance/print`) & Computer Operator Delegation:**
  - Added pure-PHP multi-page A4 PDF generator (`App\Support\AttendanceReportPdf`) and `AttendancePrintController` for Daily & Monthly Teacher/Staff and Student attendance reports (inline print + direct download + individual teacher date-by-date monthly PDF).
  - Added Spatie permission `attendance.print` (migration `2026_12_24_000001_seed_attendance_print_permission.php` + `CoreAccessSeeder`), granted by default to `super_admin`, `principal`, and `head_teacher`.
  - Added built-in `computer_operator` staff role with `attendance.print` **disabled by default**, plus a 1-click delegation toggle on `/teachers/{uid}` (`teachers.attendance_print_access`) and `/access` so Super Admin/Principal/Headmaster can grant or revoke PDF print access anytime.
  - Wired Print PDF buttons across `layout.blade.php`, `attendance/report.blade.php`, `attendance/teachers-monthly.blade.php`, `attendance/visual.blade.php`, and `teachers/show.blade.php`.

## 2026-12-15
- **Weekly Half-Day Closing Time (Saturday) & Personal Teacher Telegram Alerts:**
  - Added configurable `attendance.half_day_weekday` (default `sat`) and `attendance.half_day_end_time` (default `13:00`) in `/settings`, honored by both `AttendanceRuleResolver` (biometric) and `AttendanceService` (barcode).
  - Added migration `2026_12_15_000001_add_telegram_chat_id_to_teachers_table.php`, UI field on Teacher Create/Edit/Profile, and `TelegramAlertService::notifyPersonalTeacherAttendance()` so every teacher receives personal Check-In / Check-Out confirmations on their own Telegram.

## 2026-12-10
- **`c417f97` — Teacher In Time (08:45 AM) & Bilingual Settings:**
  - Added separate `attendance.teacher_start_time` (`08:45 AM`) distinct from Class/Student `attendance.start_time` (`09:00 AM`) and Closing/Check-Out `attendance.end_time` (`04:00 PM`).
  - Converted all `/settings` labels and descriptions to **English + বাংলা**.
- **`d0f09b3` — Universal Search Fix, Money Receipts Search & Live Filters:**
  - Fixed `UniversalSearchController` SQL error (`birth_cert_no` → `birth_certificate_no`).
  - Added **Money Receipts (Bills)** category to Universal Search (`/search?scope=receipts`) and Dashboard Quick Shortcuts.
  - Added zero-latency instant table filtering on Staff Directory (`/teachers`), Students (`/students`), and Collection Report (`/fees/collection`).
- **`746375d` & `d7aeea4` — System Backup & Restore Center (`/admin/backups`):**
  - Built 1-click **Full System Backup (DB + Uploaded Photos/Docs + SHA-256 manifest ZIP)**.
  - Enforced auto-replace (creating a new backup deletes previous server backups; keeps only latest 1).
  - Added **1-Click ZIP Upload Restore** with SQL statement parser, zip-slip protection, and checksum verification.
  - Scheduled automatic daily backup at `02:00 AM` (`backup:database --mode=full`).
- **`9c6d2a2` — Termux Photo Upload Fix (Android `/sdcard` FUSE Bug):**
  - Diagnosed 0-byte photo uploads on Termux caused by `/sdcard` FUSE blocking Flysystem `chmod`/`LOCK_EX`.
  - Moved Termux `storage/app/private` symlink to native Linux ext4 (`~/ServerData/ams/uploads`) and added copy-verify fallback in `TeacherProfileRequestController`.

## 2026-12-09
- **`b68d4cf` — Monthly Teacher Attendance History & Clickable Dashboard Cards:**
  - Added `/attendance/teachers/monthly` summary matrix and per-teacher date-by-date attendance history card (`#attendance-history`) on `/teachers/{uid}`.
  - Made all Dashboard stat cards clickable drill-downs (Today's Collections, Monthly Collections, Dues, Overall Collections, Active Students, Visual Attendance, Monthly Teacher Attendance).
- **`f1fe4cc` — Dedicated Scanner PC Exemption:**
  - Exempted `attendance_scanner` (and `super_admin`/`principal`) from all attendance tracking, reports, finalizer, and Telegram absent lists (`Teacher::scopeAttendanceTracked()`).
- **`cc9fef1` — Universal Search & Telegram Variations:**
  - Built `/search` (Universal Search) and Staff Directory search.
  - Added configurable Telegram alert scope variations (`Teachers Only` / `Students Only` / `Both` / `Off`) for both real-time alerts and daily summaries.
- **`8c67f56` — Main Scan Money Receipt Lookup & A-to-Z Receipt Customization:**
  - Enabled `/scan` to open Money Receipts by barcode number or QR URL.
  - Expanded `ReceiptConfig` to 33 grouped A-to-Z field toggles including individual Collector/Staff variations (Name, Role, Employee No., Staff UID, Email, Phone, Entry Time).
- **`1534a72` — 20-Min Check-Out Cooldown & First-In / Last-Out:**
  - Replaced rigid `12:00` checkout lock with configurable `attendance.checkout_min_minutes` (`20` min) so emergency early leaves work anytime while last scan of the day updates `check_out_at`.
- **`eb786ed` — Hotfix for System-Absent Scan 500 & Checkout Status Recovery:**
  - Fixed `500 Server Error` when scanning a teacher marked system `absent` (`check_in_at = NULL`).
  - Fixed `AttendanceService::scan()` check-out to restore `status` from `incomplete_punch` back to `present`/`late`.

## 2026-12-08
- **`420715b` — ZKTeco SenseFace 2A Biometric Attendance Integration (Phases 3A + 3B + 3C):**
  - **Phase 3A:** 3 migrations (`attendance_shifts`, `biometric_devices`, `biometric_device_logs`, `biometric_user_mappings`, `biometric_raw_logs`, `teacher_leaves`, extended `teachers` & `attendances`), 6 models, `ZktecoPayloadParser`, `ZktecoAdmsController` (`/iclock/*`), `BiometricAdmsIntegrationTest`.
  - **Phase 3B:** Raw-log audit link migration (`2026_12_08_000004`), `AttendanceRuleResolver` (3-tier precedence), `BiometricAttendanceProcessor` (rapid-tap filter, states 0–5, single-grace late, early leave, half-day, manual override guard, retroactive recalculation, `finalizeDaily`), `attendance:finalize-daily` scheduler, `BiometricAttendanceProcessorTest`.
  - **Phase 3C:** Admin UI for Biometric Devices (`/admin/biometric/devices`), Teacher PIN Mappings (`/admin/biometric/mappings`), Shifts (`/admin/attendance/shifts`), Teacher Leaves (`/admin/attendance/leaves`), Raw Logs & Recalculation (`/admin/biometric/raw-logs`), Settings integration, Attendance Report badges, `BiometricAdminUiTest` (`39 tests, 384 assertions` passing).

## Earlier Milestones (2026-12-05 → 2026-12-07)
- Audit Log System (`/audit-logs`, `AuditMutationMiddleware`).
- Bulk CSV import of 27 teachers on Termux, multi-identifier login (email/phone/UID/emp_no), admin password reset.
- Teacher attendance privacy (`/my-attendance`) & self-profile update approval workflow (`/my-profile`).
- 80mm Xprinter XP-Q807K thermal POS Guardian Receipt with QR verification & pure-PHP PDF (`/verify/receipt/{receiptNo}`).
