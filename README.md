# Airport Visitor & Contractor Temporary Permit Management System

Implements the flows from the project brief: visitor/contractor requests, required attachments, multi-step approvals (Sponsor → Security → Permit Office), QR permits, gate logging, audit trail, and admin controls (revoke/close).

## Run locally (MAMP + PhpMyAdmin)
1) Start MySQL in MAMP (default: host `127.0.0.1`, port `8889`, user `root`, pass `root`).
2) Import `db.sql` in PhpMyAdmin to create the `airport_permits` database and seed roles.
   - All seeded accounts share the default password `Pass@123` (change in PhpMyAdmin if needed).
3) Serve the app from MAMP htdocs (already placed in `/Applications/MAMP/htdocs/New project`):
```bash
php -S 0.0.0.0:8000
# open http://localhost:8000
```

Login accounts (email / role)
- permits@airport.local — permit_office
- security@airport.local — security
- sponsor@airport.local — sponsor
- gate@airport.local — gate
- audit@airport.local — audit
- it@airport.local — it
- admin@airport.local — admin

## Key pages
- `/index.php` – email/password login.
- `/request_new.php` – submit visitor/contractor request **with required attachments**.
- `/request_view.php?id=1` – approvals, issue permit (QR), revoke/close, gate & audit logs.
- `/gate.php` – gate officer verifies permit code/QR status.
- `/reports.php` – status counts + sample SQL for BI export.

## Schema
MySQL schema lives in `db.sql` (tables: `users, requests, approvals, gate_logs, audit_logs`). The app auto-creates tables at runtime if they do not exist.

## Notes
- Attachments are saved under `uploads/`.
- QR images come from quickchart.io; if offline, the permit code text is shown instead. Swap `assets/app.js` for an offline QR lib if needed.
- Timezone is set to Asia/Riyadh.
