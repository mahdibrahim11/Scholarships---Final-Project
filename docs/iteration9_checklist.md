# Iteration 9 checklist: security (NFR-02), accessibility (NFR-03), responsive (NFR-04), performance (NFR-01/05), statistics (FR-DASH-03)

Requirement IDs NFR-01..05 are mapped by assumption (01 performance, 02 security, 03 accessibility, 04 responsive, 05 reliability/maintainability); see `docs/open_questions.md`. `[x]` = done and checked by an automated test or the audit scripts; `[ ]` = a person must do or confirm it.

## Security review (NFR-02)
### Queries
- [x] Every query uses PDO prepared statements; the only SQL built with variables is a reviewed allow-list of files where the variable is a column/table name from code or a list of `?` placeholders (`security_test.php` fails if a new file appears or request data reaches SQL text).
- [x] SQL-injection strings sent to every public and admin input (search, filters, login, contact, profile forms, admin filters) cause no error text and no changed data.
- [x] Emulated prepares are off; MySQL errors throw exceptions that the production handler turns into a generic page.
### Output
- [x] Every echoed value goes through `e()`; a scan finds no raw `<?= $_GET/POST ... ?>` or unescaped echoes.
- [x] Stored and reflected XSS payloads (script/img/event handler text in names, nicknames, notes, search text) appear escaped.
- [x] Content-Security-Policy with a nonce: no inline script runs without it; `frame-ancestors 'none'`, `object-src 'none'`, `base-uri`, `form-action 'self'`.
- [x] Bootstrap/jQuery loaded with Subresource Integrity hashes. *Accepted risk:* Chart.js and DataTables load without SRI.
### Forms and sessions
- [x] Every POST page and AJAX call requires a CSRF token (about 20 endpoints tested: refused without it).
- [x] No state-changing GET (the only GET with a parameter named action is the audit-log filter).
- [x] Session id is renewed at sign-in (fixation test), cookie is HttpOnly + SameSite, Secure over HTTPS; idle timeout 30 minutes; password change ends other sessions (`session_version`).
- [x] Passwords hashed with `password_hash`; no password hash appears on any page; sign-in lockout and now Contact/registration rate limits.
- [x] Role check on every `admin/` and `my/` page (matrix test, 371 checks); family isolation (101 checks).
### Uploads
- [x] Extension, size, MIME and content checks on CSV/XLSX; uploads are parsed, never stored in a web-reachable folder.
- [x] Zip-bomb limits (30 MB per entry, 200 entries) and XML DOCTYPE/ENTITY rejection (no XXE) tested with hostile files.
### Server and errors
- [x] Production error handler: no stack traces, DB host or file paths on screen; log in `storage/logs/php-error.log`.
- [x] `.htaccess` closes `config/ includes/ sql/ docs/ storage/ tests/ tools/` and `.sql .md .log .ini` files; CLI-only guards on all test/tool scripts (verified over HTTP: 404). **Apache rules cannot be proven on a PHP-only test server; `tools/preflight.php --url=` proves them on the real host.**
- [x] `config/config.php` and `storage/logs/*` are in `.gitignore`.
### Accepted risks (in `docs/open_questions.md`)
- Registration says "email already registered" (reveals accounts) — chosen so a mistyped email is obvious; rate-limited.
- No forgot-password or email verification (no mail server in the project).
- CSP allows inline styles (`style-src 'unsafe-inline'`) because Bootstrap components and chart bars use style attributes.
- Chart.js and DataTables have no SRI.

## Accessibility review (NFR-03)
- [x] Skip link is the first Tab stop on every one of 44 pages.
- [x] Every focus stop shows a visible indicator (3 px outline; form fields too).
- [x] Every form control has a label (axe `label` rule: 0 violations); form errors appear in a message box at the top of the form (checked by eye, not by a screen reader).
- [x] Color contrast 4.5:1 for text (axe: 0 violations) after darkening outline buttons/tabs; color is never the only signal (deadline badges say "5 days").
- [x] axe rules for heading order, one `<h1>`, landmarks, `lang` and page title all pass on every page.
- [x] Scrolling tables reachable by keyboard; menus and tabs are Bootstrap components (keyboard support comes from Bootstrap).
- [x] axe image-alt and WCAG 2.2 target-size rules pass. *Check by eye:* each chart on Usage statistics/Dashboard has its numbers in a table beside it.
- [ ] **Person:** one pass with NVDA/VoiceOver on Home, Search, Saved.
- [ ] **Person:** browser zoom 200% and 400% on one laptop.

## Responsive (NFR-04)
- [x] 44 pages at 375, 768, 1280 (and 320): no sideways scrolling. See `docs/responsive_test_results.md` and `docs/screenshots_iter9/`.
- [ ] **Person:** look at the site on a real phone.

## Performance (NFR-01)
- [x] Measured at 1,500 and 20,000 scholarships; indexes added (`009`); slow queries rewritten. See `docs/performance_results.md`.

## Admin usage statistics (FR-DASH-03)
- [x] Users by role, most-saved scholarships, most-searched states and fields, sign-ups by week, family totals, time-period selector; Administrator and Super-admin only (matrix row). `tests/stats_test.php` 28/28.

## Staging
- [x] Deploy guide and automatic check: `docs/staging_deploy.md`, `tools/preflight.php`.
- [ ] **Person:** deploy and write the URL here: ______________________  (the app cannot be uploaded from this build environment)
