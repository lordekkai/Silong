# SILONG – System Guide for the Defense

Use this to explain the system. Every claim points to the file where you can show it.

## 1. The big picture (say this in 30 seconds)
SILONG is a PHP + MySQL web app that runs on XAMPP. The browser shows pages built by PHP; PHP talks to MySQL through PDO; secrets live in a private file outside `htdocs`. Every page starts with `includes/bootstrap.php`, which loads the settings, security headers, the session and all helper functions.

```
Browser ──► PHP page (e.g. payments/add.php)
              │ 1. bootstrap.php  (session, headers, libraries)
              │ 2. requirePermission('payments.add')   ← login + role check
              │ 3. verifyCsrf()                         ← form token check
              │ 4. validate input, run PDO prepared query inside a transaction
              │ 5. logAudit(...)                        ← who did what
              ▼
            MySQL (silong_db)  ◄── private .env (DB password, AES key) outside htdocs
```

## 2. Folder map
| Folder / file | Purpose |
|---|---|
| `config/` | `env.php` reads the private .env; `database.php` PDO connection; `security.php` AES-256-GCM |
| `includes/` | shared logic: `auth.php` (login/lockout/session), `permissions.php` (roles), `csrf.php`, `audit.php`, `alerts.php`, `BillingLogic.php` (bill status, balances), `BackupLib.php`, layout files |
| `tenants/ rooms/ billing/ payments/ reports/ users/ security/` | one folder per module |
| `assets/` | CSS and JavaScript (`script.js` modals/toasts/validation, `charts.js`) |
| `database.sql` / `DatabaseSeed.sql` | schema / fictional demo data |
| `setup/` | command-line tools (key generation, setup check) |

## 3. How the important parts work

**Login (Security 01, 02)** – `includes/auth.php`, function `attemptLogin()`.
It looks up the user with a prepared query, checks the lock, verifies with `password_verify()`, and on failure increments `users.failed_attempts`. At 5 failures it sets `locked_until` (15 min). On success it resets the counters and calls `session_regenerate_id(true)` so an attacker cannot reuse an old session ID. Unknown usernames and wrong passwords give the same message.

**Passwords** – only `password_hash()` output is stored (bcrypt, random salt built in). Show it in phpMyAdmin: `users.password_hash`.

**Roles (Security 03)** – `includes/permissions.php`. A table maps each role to permission names. Every page calls `requirePermission('...')`. Hiding the menu is only cosmetic; typing the URL gives 403 and writes an audit entry.

**Audit log (Security 04)** – one function, `logAudit()`, called by every module. There is no edit or delete page for the table.

**Intrusion alerts (Security 05)** – `includes/alerts.php`. Rules: 3+ failures on one account, 5+ failures from one IP in 15 min, account locked, 3 lockouts in 24 h, blocked page requests, CSRF failures, malformed ids. Alerts also notify admins (bell icon). Nobody is banned automatically.

**AES encryption (Security 06)** – `config/security.php`. `encryptData()` makes a new random 12-byte IV, encrypts with AES-256-GCM and returns ciphertext + IV + 16-byte tag; `decryptData()` fails if anything was changed. The key is only in the private `.env`. Only the emergency contact number is encrypted; the database stores ciphertext, and the app reveals the number only to authorized users.

**Backup / restore (Security 07)** – `includes/BackupLib.php`. A backup is a text file of SQL, signed with an HMAC. Restore checks the signature and every line against an allow-list, makes an automatic "pre-restore" backup, runs the statements, and puts the old data back if anything fails. It needs the admin password.

**Input validation (Security 08)** – PDO prepared statements everywhere (the user's text is sent separately from the SQL, so `' OR '1'='1` is just text); `e()` (htmlspecialchars) on all output; CSRF token in every form; whitelists for roles, statuses and payment methods; the same checks run on the server even though the browser also checks.

**Tenant Portal** - `portal/` and `includes/portal.php`. A third role, `tenant`, is linked to one tenant record (`users.tenant_id`). Every portal query uses the tenant of the signed-in account, never a value from the URL, so a tenant cannot read someone else's data by changing a number. `includes/ReceiptView.php` refuses another tenant's receipt and logs it. Tenants have no permission for any staff or admin page (403).

**Money rules** – `includes/BillingLogic.php` and `payments/add.php`. Payment + bill update happen in one database transaction; the bill row is locked (`FOR UPDATE`) so two cashiers can't overpay it; `UNIQUE(tenant, month, year)` prevents duplicate bills; a one-time token prevents double submission; voided payments stay in the history.

## 4. Questions a professor may ask
| Question | Answer |
|---|---|
| Why PDO prepared statements? | The SQL and the data travel separately, so input can never change the query. |
| Why bcrypt, not MD5/SHA? | bcrypt is slow on purpose and salts automatically, so stolen hashes are hard to crack. |
| What is a CSRF token? | A secret value in each form that only our site knows; a forged form from another site cannot include it. |
| Why GCM mode? | It encrypts and also detects tampering (the tag). Caesar/Base64 are not encryption. |
| Can a tenant see other tenants' data? | No. The portal always uses the tenant linked to the signed-in account; changing an id in the URL gives 'not found' and is logged. |
| Where is the key? | `C:\xampp\silong_private\.env`, outside the web folder, not in the database or JavaScript. |
| Why a transaction for payments? | So the payment row and the bill balance either both save or both fail. |
| Why not delete tenants? | Their bills and payments must stay for the financial records, so "delete" deactivates. |
| Why are backups outside htdocs? | So the browser can never download them by URL; only the admin page can. |
| Does restore erase the audit log? | No, logs are deliberately never rolled back. |
| How do you stop a staff user opening admin pages? | `requirePermission()` on the server; the attempt is logged and raises an alert. |

## 5. Honest limitations (say them before they ask)
- Demo data is fictional; no real SMS, e-mail, GCash, Maya or bank connection exists.
- HTTPS is not configured on XAMPP by default; the Secure cookie flag turns on once it is.
- The "account locked" message can reveal that a username exists (required by the project spec).
- Only the emergency contact number is encrypted; other fields are stored as normal text.
- Charts, icons and fonts load from CDNs, so the demo computer needs internet.
- The demo passwords (`Admin@123`, `Staff@123`) must be changed before any real use.
- Payment amounts cannot be edited; the correct way is void and re-record.
- The repository does not include a repeatable automated test suite. Run `setup/CheckSetup.php` and use the README checklist to review behavior on your XAMPP installation.
