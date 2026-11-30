# Admin guide: administrators and Super-admins (v1.0)

**Administrators** look after the scholarship data. **Super-admins** can do everything an administrator can, plus manage accounts, reference lists and read the audit log. See `docs/access_control_matrix.md` for exactly who can open what (371 checks).

## Daily tasks
### Dashboard
Totals, progress of each student toward the target (20), deadlines coming up, data-quality counts, and what visitors search for.

### Loading data (Import)
1. **Import data > Download the template (CSV)** if a student needs the column layout (29 columns). Each student sends one file named `LastName_FirstName.csv` or `.xlsx`.
2. *Optional, for many files:* `php tools/combine_files.php <folder> --out=combined.csv` merges every file into one, checks every row, and writes `combined_skipped.csv` with the rows that need fixing and why.
3. **Import data**: choose the files and upload. Choose the files. Each becomes a *batch* in the **staged** state: nothing is saved yet.
4. Open the **batch report**. Every row is **Ready**, **Warning** (imported, but check the reason), **Duplicate** (same official link as an existing scholarship; never imported) or **Error** (never imported; reason given). Fix errors in the student's file and upload again, or add the row by hand later.
5. If the report header says *Student: Unknown*, the file name was not recognised: **Discard** it and rename the file.
6. **Commit** saves the Ready and Warning rows. **Discard** throws the batch away.
7. **Import history** shows every batch. **Roll back** removes exactly the rows one batch created (use it if a bad file was committed).
8. **Import issues report** lists everything that was flagged across all files, grouped by pattern, with a CSV download to send back to students.

### Manage scholarships
List, filter and search everything. **Add** or **edit** with the form (messages appear next to each field). On a scholarship's page: **Mark verified today**, **Archive** (hides it from the public; reversible with **Restore**). Select several rows to archive or verify in bulk. Every change is written to the audit log.

### Providers
Shows each provider with its scholarship count and a list of **possible duplicates** (same provider spelled differently). **Merge** two providers to keep the list clean.

### Data quality and Coverage
- **Data quality:** expired deadlines, rows not verified in 180 days, rows missing important fields, and likely duplicates, each with a CSV download and a per-student count.
- **Coverage:** states and national themes with none or few scholarships (flagged), and each student against the target. Use it to decide who needs to collect more.

### Usage statistics
Users by role, sign-ups by week, families and saved items, **most-saved scholarships**, **most-searched states and fields**. Choose the period at the top.

### Export CSV
The merged dataset for the Data Science class: same column names as the import template, filter by status, state, student. Each download is written to the audit log. The file can be uploaded again (the tool `tools/final_data_report.php` checks that it can).

## Super-admin tasks
- **Users:** create an account (a one-time temporary password is shown **once**; give it privately), change a role, deactivate or reactivate, reset a password. A new or reset account must change its password at first sign-in. You cannot deactivate or demote yourself, and the last active Super-admin is protected.
- **Reference data:** states, provider types, categories, fields of study, national themes. Rename or add; an item that is in use cannot be deleted.
- **Audit log:** who did what and when (sign-ins, imports, edits, exports, user changes). Filter by person, action, date.
- **If every Super-admin is locked out:** run `php tools/create_superadmin.php email "Name"` on the server.

## Before the final hand-over
Run `php tools/final_data_report.php --out=docs/final_data_report.md`. It checks: no staged batches waiting, every student at target, no sample rows, no duplicates, no expired or unverified rows, coverage, that the export re-reads cleanly, and prints the numbers for the presentation. See `docs/final_data_load.md`.

## Safety rules
- Never put real student details in notes or messages.
- Do not share an admin password; create each person their own account.
- Staging and production use HTTPS only. Keep `config/config.php` out of Git.
- Read `storage/logs/php-error.log` if a page shows "Something went wrong".
