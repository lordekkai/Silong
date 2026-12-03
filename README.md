# SILONG – Boarding House Tenant & Payment Management System
*Stay Organized. Manage Smarter.*

> **DEMO MODE – All tenant information and transactions displayed in this system are fictional and intended for academic demonstration only.**

SILONG (Filipino for "shelter") manages tenants, rooms, monthly billing, payments and receipts for a boarding house, with eight required security features. Stack: HTML/CSS/vanilla JavaScript, native PHP 8 + PDO, MySQL (XAMPP). Chart.js, Font Awesome and Google Fonts load from CDNs, so the browser needs internet for charts and icons.

---
## 1. Installation (XAMPP, Windows)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel. PHP must be 8.0+ with `pdo_mysql` and `openssl` enabled (default in XAMPP).
2. Copy the `silong` folder to `C:\xampp\htdocs\silong`.
3. **Import the database** in phpMyAdmin (`http://localhost/phpmyadmin`):
   1. **Import** → choose `database.sql` → Import (creates `silong_db`, tables, admin account, settings).
   2. Click `silong_db` → **Import** → choose `database_seed.sql` → Import (fictional demo data; safe to repeat).
4. **Create the private configuration** (outside `htdocs`, so the browser can never reach it):
   1. Create the folder `C:\xampp\silong_private`.
   2. Copy `private_example\env.example` (same content as the hidden `.env.example`) to `C:\xampp\silong_private\.env` (rename it to `.env`).
   3. Open a terminal in `C:\xampp\htdocs\silong` and run `C:\xampp\php\php.exe setup\generate_key.php`.
   4. Paste the printed `APP_ENCRYPTION_KEY=...` line into the `.env` file. If MySQL has a root password, set `DB_PASS`.
5. Encrypt the sample emergency contacts: `C:\xampp\php\php.exe setup\encrypt_demo_data.php`
6. Verify: `C:\xampp\php\php.exe setup\check_setup.php` → expect **All checks passed**.
7. Open **http://localhost/silong** .

**Back up the AES key.** Without it, encrypted tenant data cannot be read. If the project folder has another name, set `APP_BASE_URL` in `.env`.

### Demonstration accounts (DEMO ONLY)
| Role | Username | Password |
|---|---|---|
| Admin | `admin` | `Admin@123` |
| Staff | `staff` | `Staff@123` |

These are for the classroom demo. Change both passwords (Change password link in the top bar) and never expose this system publicly with them.

---
## 2. What is included

| Area | Files |
|---|---|
| Login, logout, password change | `login.php`, `logout.php`, `change_password.php`, `includes/auth.php` |
| Dashboard (live SQL + Chart.js) | `dashboard.php`, `assets/js/charts.js` |
| Tenants (add, view, edit, soft-delete, search, filters) | `tenants/` |
| Rooms (CRUD, occupancy, maintenance) | `rooms/` |
| Billing (monthly generation, statement) | `billing/`, `includes/billing_logic.php` |
| Payments (record, edit, void, history, receipt) | `payments/` |
| Reports (8 reports, print, CSV) | `reports/index.php` |
| Users and roles | `users/index.php`, `includes/permissions.php` |
| Security Center, alerts, audit, login attempts | `security/` |
| Backup and restore | `security/backup.php`, `includes/backup_lib.php` |
| Settings | `settings.php` |
| Database | `database.sql` (schema), `database_seed.sql` (fictional data) |
| Setup tools (CLI only) | `setup/` |

### Business rules worth knowing for the defense
- **One bill per tenant per month**, enforced by a database UNIQUE key; regenerating a month never duplicates and old bills never change when rent changes.
- **Bill status:** balance 0 → *Paid*; balance > 0 and past due → *Overdue*; something paid → *Partial*; else *Unpaid*. (A part-paid bill past its due date shows as Overdue; the paid amount is still recorded.)
- **Payments:** must belong to a bill, cannot exceed the balance, can be partial, are saved with the bill update in one transaction, and a one-time form token blocks double submission.
- **Voiding** keeps the payment in history (status *voided*) and restores the balance. The **amount of a payment cannot be edited**; void and re-record instead.
- **Tenants are never hard-deleted**: "Delete" deactivates the tenant, frees the room and keeps every bill and payment.
- **Rooms:** full and maintenance rooms refuse new tenants; occupancy is calculated from active tenants.
- **Staff** can view the dashboard, tenants (emergency number masked), register tenants, view rooms and bills, record payments, view history, print receipts, and open five reports. **Everything else is admin-only.**

---
## 3. The eight security features: where each one lives

| # | Feature | Implementation |
|---|---|---|
| 01 | Secure login | `password_hash` / `password_verify` (bcrypt), hash never shown, session ID regenerated at login, HttpOnly + SameSite=Strict cookies (+ Secure on HTTPS), idle timeout, full session destroy on logout, same time for unknown users (`includes/auth.php`) |
| 02 | Password rules + lockout | `passwordPolicyErrors()` (8+, upper, lower, number, special); counters in `users.failed_attempts/locked_until`; locks after 5 (configurable 3–5) for 15 min (configurable); admin unlock; current password required to change it |
| 03 | RBAC | `includes/permissions.php`; `requirePermission()` on every page and action; direct URLs return **403** and are logged |
| 04 | Audit log | `logAudit()` in `includes/audit.php` used by every module; filter by user, action, module, date; no edit/delete screen |
| 05 | Intrusion alert | `includes/alerts.php`: repeated failed logins (account and IP), lockouts, blocked pages, invalid requests, CSRF failures; in-app notifications; review/resolve is audited; nothing is banned automatically |
| 06 | AES encryption | `config/security.php`: AES-256-GCM, random 12-byte IV, 16-byte tag, key only in the private `.env`; stored in `tenants.emergency_contact_enc/_iv/_tag` |
| 07 | Backup / restore | `includes/backup_lib.php`: signed SQL files outside the web root, download, password-confirmed restore, automatic pre-restore backup, validation, rollback on failure |
| 08 | Validation + SQLi | PDO real prepared statements, server-side validation, `htmlspecialchars` on output, CSRF tokens on every POST, whitelists for roles/statuses/methods, multi-statement SQL disabled |

Design notes (honest limits):
- The "account is locked" message is shown as required, so it can reveal that a username exists *at the moment it locks*; all other failures use one generic message.
- A restore replaces tenants, rooms, bills, payments, users and settings but **never rewinds** the audit log, alerts, login attempts or notifications (the evidence stays).
- Backups use PHP + PDO (no `mysqldump` needed) and are HMAC-signed with the application key; only files SILONG created can be restored and there is no upload feature.
- Enable HTTPS before any real use; the Secure cookie flag turns on automatically.

---
## 4. Presenting the system (suggested order, ~15 minutes)

1. **Login** as `admin` → dashboard cards and charts (all from SQL; ₱32,200 expected, ₱101,800 collected, ₱26,700 outstanding in the demo data).
2. **Tenants** → search, open a tenant (admin sees the decrypted emergency number). **Rooms** → occupancy.
3. **Billing** → Generate bills for a new month, run it again (0 created). **Payments** → record a partial payment, print the receipt, record the rest, void one.
4. **Reports** → open Monthly Income, print, export CSV.
5. **Security Center** → the nine green statuses, then run TEST 01–08 below.

---
## 5. Security testing checklist (expected results)

| Test | Steps | Expected result |
|---|---|---|
| **01 Secure login** | Users → *Create User* (e.g. `demo1`, `Demo@1234`). In phpMyAdmin open `users` and look at `password_hash`. | A `$2y$10$…` hash, never the password. Security Center shows "salted bcrypt hashes". |
| **02 Password rules + lockout** | Create a user with password `password` → rejected with the missing rules. Log out; enter a wrong password for `staff` five times. | Weak password refused. After the 5th failure: "locked for 15 minutes"; even the correct password is refused. Security Center lists the locked account; Admin can **Unlock**. |
| **03 RBAC** | As `admin` show the full menu. Log out, log in as `staff`: restricted menu. Type `…/silong/users/index.php` and `…/silong/security/backup.php` directly. | Admin sees all 12 items; staff sees only Dashboard, Tenants, Rooms, Billing, Payments, Payment History, Reports. Typed admin URLs show **403 Access denied** and are logged. |
| **04 Audit log** | Log in, add a tenant, edit a room, record a payment. Open **Audit Logs** as admin. | Entries for each action with username, module, description, IP and time; filters work; staff cannot open the page. |
| **05 Intrusion alert** | Fail the login several times (also with unknown names). Open **Security Center → Alerts** as admin. | Alerts such as *Multiple Failed Logins*, *Account Locked*, *Repeated Failed Logins From One IP*; red badge on the bell; dashboard lists them; *Resolve* is recorded in the audit log. |
| **06 AES encryption** | Add a tenant with emergency number `09123456789`. In phpMyAdmin open `tenants` (the new row). Then open the tenant as admin. | Database shows binary `emergency_contact_enc`, 12-byte `_iv`, 16-byte `_tag`, no readable number. The app shows the number only to authorized users (staff see it masked). |
| **07 Backup / restore** | **Backup & Restore → Create Backup Now**. Make a change (generate bills for another month or edit a room rate). Click **Restore**, enter the admin password, tick the box. | File listed with date, size, status. Restore refuses a wrong password. After restoring the change is gone, a *pre-restore* safety backup exists, and "Database Restored" is in the audit log. |
| **08 Input validation** | Submit empty/invalid tenant and payment forms. Type `' OR '1'='1` into a search box. Try a payment above the balance. Remove the hidden `csrf_token` field (browser inspector) and submit. | Clear error messages; the SQL text is treated as plain text and returns nothing; overpayment refused; missing token → **403 Security check failed** (logged, alert raised). |

### Automated check
The project was exercised end-to-end over HTTP (PHP 8.3 + MariaDB 10.11): login, lockout, intrusion alerts, RBAC on 13 restricted pages, tenant/room rules, SQL injection, XSS, billing, payments (overpayment, duplicate, void, receipt), reports and CSV, backup, tampered backup, restore, and logout. **147 of 147 checks passed.** Please still run the manual checklist on your own XAMPP.

---
## 6. Troubleshooting
- **Blank page / "could not connect to the database"** → check `DB_*` in `C:\xampp\silong_private\.env` and that MySQL is running. Technical errors are written to `C:\xampp\silong_private\logs\error.log`.
- **Cannot add tenants ("Encryption is not configured")** → add `APP_ENCRYPTION_KEY` (step 4).
- **No charts/icons** → the browser needs internet for the CDN files.
- **Wrong date in demo data** → bills are dated Sep–Dec 2026; the status of past-due bills follows your computer's date.
- Run `setup\check_setup.php` any time to see what is missing.
