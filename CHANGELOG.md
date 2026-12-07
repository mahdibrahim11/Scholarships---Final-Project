# Changelog

## v1.0.0 (Iteration 10: final delivery)
Feature freeze. Production-ready.
- Added: `tools/final_data_report.php` (readiness checks, export round-trip, numbers for the presentation), `tests/e2e/` (written test plan that also runs in a browser), UAT plan, final documentation set, version number in the footer.
- Fixed: Users page did not mark your own row ("you") and left Deactivate/role controls enabled for it (the server already refused the action).
- Fixed: PHP and MySQL could disagree about what "today" is (PHP on UTC, MySQL on the server's local time), so for several hours each evening deadline counts and "Mark verified today" were off by a day. One timezone now (`app.timezone`, default America/Chicago) is applied to both; two checks added to `tests/quality_test.php`.
- Fixed: the access, family, stats and security test scripts now run on Windows/XAMPP (Linux-only /dev/null path, backslash file paths, site installed under /scholarships, and a clear message when the zip extension is off).
- Safety: the four tests that empty the scholarship tables (import_db, scholarship_admin, quality, search) now stop unless the database name contains "test" (or --force is given).
- Documentation: install, user and admin guides; final ERD generated from the database; known limitations; final data-load runbook.

## Iteration 9
Security hardening (CSP with nonce, SRI, rate limits, honeypot, zip-bomb and XXE limits, `.htaccess` rules, production error page), accessibility (contrast, keyboard-reachable tables, focus rings), responsive checks at 375/768/1280, performance indexes (`sql/009`), usage statistics, staging guide and `tools/preflight.php`.

## Iteration 8
Student and parent profiles, My Matches, save/un-save, status tracking, upcoming deadlines, family dashboard, family data isolation.

## Iteration 7
Sign-in, registration, roles on every page, Super-admin users/reference data/audit log, access-control matrix.

## Iteration 6
Data quality and coverage reports, CSV export, Scholarship Facts, admin dashboard, combine tool.

## Iterations 3 to 5
Import pipeline (CSV/XLSX, cleaning, validation, dedup, rollback), admin CRUD and provider management, public search.

## Iterations 1 and 2
Setup, requirements, ERD, schema, seed data, shared layout.

## Logo
- Added the site logo (`assets/img/logo-mark.svg`, `logo-full.svg/png`, `logo-mark-512.png`, `favicon.svg`). The navigation bar now shows the mark next to the site name, and the browser tab uses the favicon.
- About page now links to the project's GitHub repository.
