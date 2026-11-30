# Install guide (v1.0)

Two setups: **your own computer** (XAMPP, for development and demos) and **a web host** (staging or production).

## A. On your computer (Windows, XAMPP)
1. Install XAMPP (PHP 8.1 or newer). Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy the project folder to `C:\xampp\htdocs\scholarships`.
3. Open `http://localhost/phpmyadmin`. Click **New**, create a database named `scholarships`, collation `utf8mb4_unicode_ci`.
4. Click the `scholarships` database in the left list, open the **Import** tab and import, in this order, from the `sql` folder: `001_schema.sql`, `002_seed_reference.sql`, `003_seed_assignments.sql`. (Do not import `004_*`; those are demo rows.)
5. Copy `config/config.sample.php` to `config/config.php`. Set `base_url` to `'/scholarships'`. The database name is `scholarships`, user `root`, password empty (XAMPP default). Leave `env` as `development`.
6. Make your first Super-admin. Open a terminal in the project folder (in XAMPP: Shell button) and run `php tools/create_superadmin.php you@example.org "Your Name"`. It prints a temporary password; you must change it at first sign-in. (If `php` is not found, use `C:\xampp\php\php.exe`.)
7. Open `http://localhost/scholarships/` and sign in at **Sign in**.
8. Optional: `php tools/demo_data.php add` fills in 72 fictional scholarships so search has something to show. **Remove them before the real data load:** `php tools/demo_data.php remove`.
9. To enable `.xlsx` upload and the combined download, open `C:\xampp\php\php.ini`, remove the `;` before `extension=zip`, restart Apache.

**Upgrading an older database:** run the files `005` ... `009` that you have not run yet, in order, in phpMyAdmin (click the database first, then the SQL tab). They are safe to run twice.

## B. On a web host (staging or production)
Follow `docs/staging_deploy.md` step by step (database user, upload, `config.php` with `env = production` and `https_only = true`, Super-admin, then `php tools/preflight.php --url=...`). Production is the same procedure with the final URL. Before the production launch also do the checklist in `docs/final_checklist.md`.

## C. Requirements
PHP 8.1+ with `pdo_mysql`, `mbstring`, `json`, `ctype`, `fileinfo` (and `zip` for `.xlsx`); MySQL 8 or MariaDB 10.5+; Apache with `AllowOverride All` (the `.htaccess` files protect `config/`, `sql/`, `docs/`, `tests/`, `tools/`, `storage/`). Browsers: current Chrome, Edge, Firefox, Safari; phones from the last few years.

## D. Running the tests
`php tests/<name>_test.php` for each of: cleaner, import_db, scholarship_admin, search, quality, auth, access, family, security, stats. **Four of them (import_db, scholarship_admin, quality, search) delete all scholarship data and refuse to run unless the database name contains "test".** Create a database `scholarships_test` (import 001, 002, 003), point `config/config.php` at it while testing, then point it back. The others only create and remove their own `@*.invalid` users. They need `config/config.php` and a database with the schema and seeds, create their own `@*.invalid` test users and remove them afterwards, and are blocked from the browser. The end-to-end browser plan is in `tests/e2e/README.md`.

## E. Folders
| Folder | What is in it |
|---|---|
| `/` | public pages: index, search, scholarship, facts, about, faq, contact, login, register, profile |
| `my/` | student and parent pages |
| `admin/` | administrator and Super-admin pages (import, scholarships, providers, quality, coverage, stats, export, users, reference data, audit) |
| `includes/` | shared PHP: database, security, login, import pipeline, queries |
| `assets/` | CSS and JavaScript |
| `sql/` | schema, seed data and numbered upgrade scripts |
| `config/` | `config.php` (yours, never committed) |
| `tools/` | command-line helpers (create_superadmin, load_csv, combine_files, final_data_report, preflight, demo_data, perf_data) |
| `tests/` | automated tests; `tests/e2e` = browser test plan |
| `docs/` | everything written down |
| `storage/` | error log |
