# Future Roadmap & Pending Verification

## 1. Pending Physical Hardware Verification (High Priority)
- **ZKTeco SenseFace 2A Live Device Test:**
  - All Phase 3A–3C tests used simulated TA Push payloads. Real hardware verification is still required once the physical terminal is connected to school Wi-Fi:
    1. Register the physical SenseFace 2A Serial Number (SN) at `/admin/biometric/devices`.
    2. Point the device's Cloud Server (ADMS / TA Push) to `ams.antbogura.com.bd` (Port `443`, HTTPS via Cloudflare Tunnel).
    3. Verify live `GET /iclock/cdata?options=all` handshake, `GET /iclock/getrequest` heartbeat, and `POST /iclock/cdata?table=ATTLOG` punch uploads in **Device Communication Logs**.
    4. Confirm actual punch state codes (`0`–`5`) sent by the physical firmware and map Teacher PINs at `/admin/biometric/mappings`.

## 2. Operational & Reliability Checklist
- **Termux Scheduler (`schedule:work` / cron):** Ensure Laravel scheduler stays running in Termux so `attendance:finalize-daily`, `telegram:daily-summary` (`17:00`), and `backup:database --mode=full` (`02:00`) fire reliably every day.
- **Off-Device Backup Copy:** Periodically download the latest Full ZIP from `/admin/backups` to a PC or Google Drive so backups survive if the Android phone hardware fails.

## 3. Planned Future Enhancements (Ideas / Backlog)
- **Off-Site Automated Cloud Backup:** Optional auto-upload of the daily Full Backup ZIP to Google Drive / Telegram private backup channel.
- **Monthly Attendance Printable / PDF Sheet:** One-click printable/PDF monthly teacher attendance register directly from `/attendance/teachers/monthly`.
- **Student Biometric / RFID Extension:** Extend `biometric_user_mappings` if biometric/RFID terminals are later added for students.
- **SMS / WhatsApp Guardian Notifications:** Optional guardian alerts for fee receipts and student absence alongside Telegram.
