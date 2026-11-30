# Known limitations (v1.0)

Honest list of what the application does **not** do, so nobody is surprised in the demo or by the instructor.

## Product
- **No email.** No forgot-password email, no email verification, no deadline reminders (the project has no mail server). A Super-admin resets passwords.
- **Matching is simple.** Matches use state (plus national), grade, interests and open deadlines only. GPA, essay preferences, financial need and residency are shown on each scholarship but not used to match.
- **Grades 6 to 12 only.** No elementary school, college or adult learners.
- **One profile per student, up to 8 children per parent.** No sharing a child between two parent accounts.
- **Data is only as good as what the class collected.** Deadlines change; "last verified" dates show how old each record is; rows older than 180 days are flagged but stay visible.
- **English only.**
- **Search keywords** use database text matching, not typo-tolerant search.

## Security (accepted risks; see docs/iteration9_checklist.md)
- Registration tells a stranger whether an email already has an account (rate-limited, 20 per hour per address).
- Content-Security-Policy allows inline *styles* (Bootstrap and the bar charts need them).
- Chart.js and DataTables load from a CDN without Subresource Integrity hashes. If the CDN is blocked, charts do not draw and admin tables are plain (still usable).
- The `.htaccess` protections need Apache with `AllowOverride All`. On other servers (nginx, the PHP built-in server) the same folders must be blocked in the server settings. `php tools/preflight.php --url=...` tells you.
- Sign-in lock-out and rate limits are counted in the database, per email and per address; a determined attacker with many addresses is not stopped by them.
- No two-factor sign-in.

## Import
- A file whose name is not `LastName_FirstName` is still staged (marked *Student: Unknown*); if it is committed anyway the rows have no contributing student. `tools/final_data_report.php` flags this.
- `.xlsx` files: the first sheet only; formulas are read as their saved values; very large workbooks (more than 30 MB per part) are refused.
- Duplicate detection uses the official URL (exact, after cleaning) plus a name+provider similarity check on the Data quality page. Two real scholarships that share one landing page URL are treated as duplicates.

## Performance
- Tested to 20,000 scholarships (slowest page 683 ms). The admin scholarships list loads every row into the browser (4 MB at 20,000); fine for a few hundred or thousand.
- Search results are paged; no caching layer.

## Accessibility and devices
- Checked with axe-core and the keyboard on 44 pages at four widths; **not yet** with a real screen reader or on a range of real phones unless the team records it in `docs/test_plan_and_results.md` (M01, M04).
- Printing is supported on reports; other pages are not tuned for print.

## Process
- Requirement numbers NFR-01 to NFR-08 are mapped by assumption (see `docs/open_questions.md`).
- The production server, the user-acceptance testers and the final class data are provided by the team; the repository holds the tools and checklists for each.
