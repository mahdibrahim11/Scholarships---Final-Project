# Performance results (Iteration 9)

Test data was generated with `tools/perf_data.php` (marks its rows `PERF DATA`; refuses to run on a database whose name does not contain "perf" or "test"). Timings are the median of repeated requests to the PHP built-in server on one laptop-class machine, HTTP time, MariaDB 10.11. Treat them as relative; the staging host will differ.

| Dataset | Rows |
|---|---|
| Small (the realistic class dataset x several) | 1,500 scholarships |
| Full stress | 20,000 scholarships, thousands of saved items and search-log rows |

## Before and after, 20,000 scholarships (ms)
| Page | Before | After | Note |
|---|---|---|---|
| Search, no filters | 119 | 121 | page of 25 + count |
| Search keyword "Robotics" | 156 | 91 | |
| Search, keyword with no match | 131 | 84 | |
| Scholarship Facts | 173 | 184 | |
| Admin dashboard | 717 | 683 | several aggregate queries; fine for an admin page |
| **Admin usage statistics** | **529** | **93** | new indexes on `search_log` |
| Admin data quality | 376 | 387 | |
| Admin export CSV (all rows, 5 MB) | 430 | 465 | |
| Admin providers | 59 | 72 | duplicate list capped at 100 pairs (the page was 10 MB with fake data) |
| Family pages (matches, saved, deadlines, profiles) | 2-30 | 3-30 | |

At 1,500 scholarships almost everything is under 60 ms (dashboard 56, quality 32, search 3-9).

## What changed
- `sql/009_iteration9_changes.sql` (and `sql/001_schema.sql` for fresh installs) adds indexes: `search_log(state_code, searched_at)`, `(field_id, searched_at)`, `(searched_at)`, `saved_scholarships(scholarship_id, app_status)`, `(saved_at)`. The migration is safe to run twice.
- "Most saved" uses two queries (top ids, then names) because joining a LIMITed subquery returned 17,743 rows on MariaDB 10.11.
- The providers page caps the duplicate-pair list at 100 and says "Showing the first N of M".
- Search results are paged (25 per page); nothing loads the whole table into the browser except the admin scholarships list DataTable (4 MB at 20,000 rows; acceptable for an admin page, noted as a limit).

## Targets
No target was given in the spec, so the team goal used here was: public pages under about 300 ms and admin pages under about 1 second at 20,000 scholarships. All pages met it (slowest: admin dashboard, 683 ms). The real dataset will be a few hundred rows.
