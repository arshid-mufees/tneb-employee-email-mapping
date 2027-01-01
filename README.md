# Employee Email Mapping System — TNEB internship portfolio

Unofficial, independently reconstructed training software. No connection to TNEB infrastructure, no official affiliation, and no real employee details. This project uses PHP 8.1+, PDO and MySQL 8/MariaDB with InnoDB. All assets are local and there are no subscription dependencies.

## Quick start on Windows (XAMPP)

1. Install XAMPP with PHP 8.1 or newer. Use the official Apache Friends page: https://www.apachefriends.org/download.html. Start Apache and MySQL in XAMPP Control Panel.
2. Extract the folder `tneb-email-mapping` into `C:\xampp\htdocs\`. The file `C:\xampp\htdocs\tneb-email-mapping\index.php` must exist.
3. Double-click `Install-Local.bat`. It prompts for MySQL host (127.0.0.1), port (3306), a fresh schema name (tneb_mapping), installer username (root for a standard local XAMPP install), root password (blank only if actually blank), and a demo choice. Choose **yes** and set your own temporary demonstration password (12–72 characters). Password input is visible in the local terminal. The installer creates a dedicated restricted MySQL user and config file. Do not share this file or root password.
4. Open http://localhost/tneb-email-mapping/ or double-click `Start-Employee-Mapping.bat`. This launches the browser in independent app-window mode using Edge or Chrome when available; it is not a native Windows executable.
5. Sign in using the chosen demo password with **EMP0001** (Admin), **EMP0003** (Manager), or **EMP0007** (End User). Email sign-in also works using `emp0001@example.invalid`, `emp0003@example.invalid`, or `emp0007@example.invalid`. These addresses cannot receive real email.

For a new non-demo instance, choose no at installation. Only the administrator is created; change the initial password on first login, create managers and then employees. Never expose a shared-password demo publicly without additional network access controls.

### If XAMPP does not start
- Apache port conflicts: check XAMPP logs and stop the conflicting service or configure Apache on another port (e.g. 8080). Change the URL in the launcher accordingly.
- MySQL port conflicts: check the actual port in XAMPP and enter it during setup. Do not delete or replace the MySQL data directory.
- PDO driver error: enable `extension=pdo_mysql` in the active PHP configuration and restart Apache.
- Permission errors: install into a writable directory and use the correct MySQL installer credentials. The installer requires CREATE DATABASE, CREATE USER and GRANT privileges.
- Partial install: review the terminal error; use a new empty schema or back up and inspect the existing one. Installer refuses to overwrite records/config.
- Auto-install is local CLI-only; no browser installation endpoint.

## User journey

Employee EMP0007 opens My record, changes official email to e.g. `demo.updated@example.invalid`, enters a reason and submits. Sign out; Manager EMP0003 signs in, approves the pending request. Sign out; Admin EMP0001 approves. Sign in as employee again: new email and notification appear. Rejections require a reason; no record changes. A manager filing a change for a direct report is explicitly endorsing it, and Admin still makes the final decision. Only the assigned manager can review a pending manager-stage request. No self-approval is allowed. The head manager and the administrator have no reviewing manager in this demo; assign an appropriate independent manager or have a separate administrator arrange governance for their own corrections.

## Feature coverage

- Employee ID, unique Position ID, unique official email, optional personal email and mobile; designation, department, business unit, hire date, city and country.
- End User scoped to self; Manager scoped to direct reports and self; Admin all users.
- Two approval stages; request history, manager/admin notes, stale-value and duplicate checks, atomic database changes.
- Admin creates accounts, assigns roles and reporting managers, soft-archives accounts, reactivates accounts, resets temporary passwords and creates reference records. Existing employee field changes use the approval process. Account administration is a separately audited administrative operation.
- Scoped search, sorting, filters, CSV export and atomic admin CSV import (new records only). Open exported CSV in Excel. No native XLSX dependency. Import template is inside assets.
- In-app unread notifications, optional email outbox, audit history, light/dark themes, accessible basic controls and responsive layout.

## Backup / restore

Use `Backup-Database.bat` or the XAMPP shell:
```powershell
C:\xampp\mysql\bin\mysqldump.exe -u root -p --single-transaction --databases tneb_mapping --result-file=C:\PrivateBackups\eems.backup.sql
```
Create the backup folder first, keep backups outside htdocs and do not commit them. Back up the local config separately and securely. Restore only to an authorized local instance, after making a current backup. Stop Apache, inspect the SQL dump and database name, then run in **Command Prompt**:
```bat
C:\xampp\mysql\bin\mysql.exe -u root -p < C:\PrivateBackups\eems.backup.sql
```
Restore to a fresh isolated instance first to verify. Restore the config or recreate its DB user and grants as appropriate. Restart Apache. Restoration is intentionally not exposed over HTTP.

## Actual email (optional)

In-app notifications work regardless of email. The demo intentionally never sends email. To use authorized real recipients in a non-demo private instance, set up an SMTP relay through the local XAMPP PHP mail/sendmail configuration or hosting provider. Configure sender address and mail transport securely; never commit SMTP credentials. Set `email_enabled` true and `mail_from` to the authorized sender in app/config.php (non-demo only). Execute `C:\xampp\php\php.exe tools\email-worker.php` periodically using Windows Task Scheduler. The UI shows pending/sending/sent/failed/skipped. Sent denotes transport acceptance, not confirmed inbox delivery. Failed and interrupted sending records require operator investigation before requeueing; worker avoids automatic duplicate retries. Fictional .invalid recipients are skipped.

## Online hosting

Use a free PHP/MySQL host only after checking its current service constraints. Host must support PHP 8.1+, PDO MySQL, InnoDB, HTTPS, protected directories and private configuration. Import database/schema.sql into a new database using phpMyAdmin and provision the initial admin with tools/seed.php from an authorized CLI session. If the host lacks CLI access, prepare the schema and account privately on a local matching MySQL instance and export/import a private dump; never publish it. Set the DSN and restricted credentials using app/config.example.php as a guide and keep config outside public document root wherever possible. Ensure app/, database/, tools/, tests/ and private config are not accessible over HTTP. No hosted instance has been deployed by this package. GitHub Pages cannot execute PHP or run MySQL. Do not deploy shared-password demo accounts on the public Internet.

## Logo and branding
The v1.1 interface uses an original government-portal-inspired navy-and-white design and TNPDCL Data Centre branding. The supplied TNPDCL emblem is bundled in the source repository and is displayed automatically. The original WebP bytes are served by `assets/tnpdcl-logo.php`; the local UI package also supports `assets/tnpdcl-logo.webp`. No separate logo download or external image service is required. The emblem identifies the corporation; the project is not an official live service. This is the internship project reconstruction and the sample data is fictional; it is not connected to the live corporation systems. The application does not assert live deployment.

## Verification
Run `php -l index.php` and lint the other PHP files. The included disposable-database integration test covers ID/email auth, authorization, two-stage approval, manager endorsement, rejection, duplicate prevention, audit and notification storage. See tests/integration.php and the GitHub Actions workflow. Never run tests against a live schema. The test requires an empty DB, the EEMS_TEST_DSN, EEMS_TEST_USER, EEMS_TEST_PASSWORD and EEMS_TEST_CONFIRM=DISPOSABLE environment variables.

## Project documentation
See PROJECT-DOCUMENTATION.md for design, ER diagram, security decisions, limitations and acceptance checklist. All fictional seed records are generated by tools/seed.php. No uploaded employee CSV is present.
