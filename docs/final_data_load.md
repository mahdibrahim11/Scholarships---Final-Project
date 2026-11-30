# Final data load: runbook

Goal: the full class dataset is in the database, duplicates and errors are resolved, and the merged file goes to the Data Science class.
Do this on your own computer first (a copy of the database), then repeat on production (or move the database with phpMyAdmin Export/Import).

## 0. Prepare
- [ ] Remove demo rows: `php tools/demo_data.php remove`; run `sql/004_remove_sample_scholarships.sql` if the SAMPLE rows are in.
- [ ] Take a **backup**: phpMyAdmin > Export the database (Quick, SQL). Keep the file.
- [ ] Collect every student's final file. Names must be `LastName_FirstName.csv` or `.xlsx` and match `student_assignments` (58 students are in `003_seed_assignments.sql`; Admin > Coverage lists them).

## 1. Combine and pre-check (command line)
    php tools/combine_files.php path/to/final_files --out=combined.csv
It prints one line per student (rows, ready, warnings, duplicates, errors, usable / 20) and tells you which students sent nothing. `combined_skipped.csv` lists every row that was left out and **why**; send each student their rows.

## 2. Upload and review
- [ ] Admin > Import data: upload `combined.csv` (or the individual files).
- [ ] Open the batch report. Read every **Warning**. Typical ones: date could not be read, award is a range, state spelled out. Fix at the source if many; otherwise accept and correct in Manage scholarships.
- [ ] **Commit.** Errors and duplicates are never imported.
- [ ] If anything went wrong: Import history > **Roll back** that batch, fix, upload again.

## 3. Resolve duplicates and gaps
- [ ] Admin > Data quality > Likely duplicates: for each pair open both, keep the better record, **Archive** the other.
- [ ] Admin > Providers > possible duplicates: **Merge** (e.g. "Gates Foundation" / "The Gates Foundation").
- [ ] Admin > Data quality: expired, stale (not verified in 180 days), missing fields. Open each, check the official page, fix, **Mark verified today**.
- [ ] Admin > Coverage: states and themes marked *none* or *thin* and students short of 20: ask those students for more, upload as new batches.

## 4. Check, then export
    php tools/final_data_report.php --out=docs/final_data_report.md
- [ ] Every line says PASS, or you have written the reason next to it.
- [ ] Admin > Export CSV > active only > **Download**. Open it in Excel: headers match the template, special characters (é, ñ, quotes) look right.
- [ ] Send the file to the Data Science class. Save a copy in the repository only if it contains no private data (it should not).

## 5. Record it
Paste the numbers from `final_data_report.md` into the presentation (slide "Data insights") and the sign-off sheet.
