# Test plan and results (Iteration 10)

Every row is a test case with its steps, the expected result and the actual result. Rows marked **PASS/FAIL** were run automatically in a real browser (Chromium) against a fresh database with demo data, in production mode (`tests/e2e/`). Rows marked **TO DO** need a person; fill in the Actual column yourself.

**Run: 2026-11-24 | 56 passed, 0 failed, 7 for a person | app version 1.0.0**

Other automated suites (run with `php tests/<name>_test.php`): see the totals in `docs/final_checklist.md`.

## Defects found by this run

| # | Found by | Defect | Fix |
|---|---|---|---|
| 1 | SA07 | On the Users page the header code reused the variable `$me`, so your own row was not marked "you" and its Deactivate and role controls were enabled (the server still refused the action). | Variables renamed (`$navUser` in the header, `$myId` on the page). SA07 passes now and stays as the regression check. |
| 2 | quality_test, search_test, scholarship_admin_test (rerun in the evening) | PHP used UTC and MySQL used the server's local time, so for several hours each evening "today" differed by a day: deadline counts and "Mark verified today" were off by one. | One timezone (`app.timezone`, default America/Chicago) is set for PHP and copied to the MySQL connection. Two checks added to `tests/quality_test.php`. |

Test-script mistakes found and fixed while writing the plan (not app defects): two cases clicked the wrong control, and one case un-saved an item it had just saved.

## Visitor

| ID | Test case | Steps | Expected result | Actual result | Result |
|---|---|---|---|---|---|
| V01 | Home page | 1. Open the home page. | Page shows the project name, a search form (state, grade, field) and the main menu. | 200; h1 "Scholarships you can apply for before college."; search form and 8 menu links present | **PASS** |
| V02 | Search by state and grade | 1. Open Search. 2. Choose state CA and grade 9. 3. Read the results. | Only scholarships open to grade 9 in California (and national ones) are listed; each result links to its detail page. | 15 result links shown | **PASS** |
| V03 | Search with no match | 1. Search the keyword "zzzzqqxx". | A friendly "no scholarships found" message with a way to widen the search; no error. | friendly "No scholarships match those choices" message shown, with a hint to widen the search | **PASS** |
| V04 | Scholarship detail and official link | 1. Search. 2. Open the first result. 3. Look at the official link. | Detail page shows name, provider, deadline, requirements; the official link opens in a new tab with rel="noopener". | opened "DEMO: Art Award 5"; official link target=_blank rel="noopener noreferrer" | **PASS** |
| V05 | Scholarship Facts page | 1. Open Scholarship Facts. | Totals and charts appear (each chart with a text table), no errors. | 200; 8 charts; totals shown | **PASS** |
| V06 | About and FAQ | 1. Open About. 2. Open FAQ. | Both pages load with a heading and content. | both 200 with one h1 | **PASS** |
| V07 | Contact form, valid message | 1. Open Contact. 2. Fill name, email, subject, message. 3. Wait a few seconds. 4. Send. | A thank-you message appears and the message is stored for admins. | thank-you shown; 1 message stored | **PASS** |
| V08 | Contact form, empty | 1. Open Contact. 2. Click Send with nothing filled in. | Fields are marked with specific messages; nothing is sent. | 4 fields flagged with messages; still on Contact | **PASS** |
| V09 | Admin page while signed out | 1. Type /admin/dashboard.php in the address bar. | Sent to the sign-in page; admin content not shown. | redirected to /login.php | **PASS** |
| V10 | Family page while signed out | 1. Type /my/matches.php in the address bar. | Sent to the sign-in page. | redirected to /login.php | **PASS** |
| V11 | Hostile text in search | 1. Search for  ' OR 1=1 --  2. Search for  <script>alert(1)</script> | No database or PHP error; the text is shown as plain text; no script runs. | both answered 200, no error text, script text escaped, no dialog | **PASS** |
| V12 | Save button for visitors | 1. Open a scholarship detail page. | Shows "Sign in to save" instead of a save button. | "Sign in to save" link shown | **PASS** |
| V13 | Keyboard: skip link | 1. Open Home. 2. Press Tab once. | The first stop is "Skip to main content" and is visible. | first Tab stop: "Skip to main content" | **PASS** |

## Accounts

| ID | Test case | Steps | Expected result | Actual result | Result |
|---|---|---|---|---|---|
| A01 | Register a parent | 1. Open Create account. 2. Enter name, new email, strong password twice, choose Parent. 3. Submit. | Account is created, you are signed in and land on the Family dashboard. | landed on /my/dashboard.php | **PASS** |
| A02 | Register with a weak password | 1. Create account with password "abc". | Refused with a message that explains the rule; no account created. | refused; stayed on Create account with the rule "at least 10 characters, with a letter and a number"; no account created | **PASS** |
| A03 | Register with an email already used | 1. Create account using student@e2e.invalid. | Refused with a message; the existing account is unchanged. | refused: "already registered" message | **PASS** |
| A04 | Sign in with a wrong password | 1. Sign in with a real email and wrong password. 2. Sign in with an email that does not exist. | The same generic message both times (does not reveal which emails exist). | same message both times: "Email or password is not correct." | **PASS** |
| A05 | Sign in and sign out | 1. Sign in as the student. 2. Use the menu to sign out. 3. Press Back / open My Matches. | Signed in shows the name in the menu; after sign out, family pages ask for sign-in again. | signed in (landed /my/profile_edit.php); after sign out My Matches asks for sign-in | **PASS** |
| A06 | Change password | 1. Signed in as Pat, open Change password. 2. Enter a wrong current password. 3. Enter the right one and a new strong password. 4. Sign out and sign in with the new password. | Wrong current password is refused; correct change succeeds; new password works. | wrong current refused; change accepted; new password signs in | **PASS** |
| A07 | Lock-out after repeated failures | 1. Try a wrong password 5 times for one account. 2. Try the correct password. | Sign-in is blocked for 15 minutes with a clear message, even for the correct password. | correct password refused while locked: "Sign in Too many failed attempts." | **PASS** |

## Student

| ID | Test case | Steps | Expected result | Actual result | Result |
|---|---|---|---|---|---|
| S01 | First sign-in: create the profile | 1. Sign in as a new student. 2. Fill nickname, grade, state, interests. 3. Save. | Empty form is blocked with messages; saving lands on My Matches. | blocked when empty; saved and landed on /my/matches.php | **PASS** |
| S02 | My Matches explains each match | 1. Open My Matches. | Scholarships fit the profile (state or national, grade 9, interest, not past deadline) and each says why it matches. | 4 matches, each with a reason line | **PASS** |
| S03 | Save from search results (no reload) | 1. Open Search with state CA, grade 9. 2. Click Save on the first result. | The button changes to "Saved" at once, without the page reloading. | "DEMO: Art Award 5" saved without reload | **PASS** |
| S04 | Saved list and status | 1. Open Saved. 2. Change the status to In Progress. 3. Reload. | The saved scholarship is listed; the status is still In Progress after reload. | listed; status persisted as In Progress | **PASS** |
| S05 | Upcoming deadlines with words | 1. Save a scholarship that has a deadline. 2. Open Upcoming Deadlines. | The deadline is listed with how many days remain, written out (colour is not the only signal). | shows: "Due in 20 days" | **PASS** |
| S06 | Un-save | 1. On Saved, remove the first scholarship (or click Saved again on its detail page). | It disappears from Saved. | toggled back to not saved | **PASS** |
| S07 | Student cannot open admin or family-dashboard pages | 1. As the student open /admin/dashboard.php. 2. Open /my/dashboard.php (parents only). | Both show a "no access" page (403); nothing private is shown. | both answered 403 | **PASS** |
| S08 | Edit own profile | 1. Open My profiles. 2. Change grade to 10. 3. Save. 4. Reopen. | Change is saved. | grade changed to 10 and stored | **PASS** |

## Parent

| ID | Test case | Steps | Expected result | Actual result | Result |
|---|---|---|---|---|---|
| P01 | Add a first child | 1. Signed in as Pat (parent), open Add a child. 2. Fill nickname, grade, state. 3. Save. | Child is created and My Matches shows for that child. | created; landed on /my/matches.php | **PASS** |
| P02 | Add a second child and switch | 1. Add child "Leo", grade 7, Texas. 2. Use the child switcher on My Matches. | Both children exist; switching changes whose matches are shown. | two children; switcher changes heading to the chosen child | **PASS** |
| P03 | Family dashboard | 1. Open Family dashboard. | Both children are listed with saved counts and upcoming deadlines. | Maya and Leo both listed | **PASS** |
| P04 | Another family's profile id | 1. Note the student's profile id. 2. As the parent open /my/matches.php?profile=<that id>. 3. Also try an id that does not exist. | Both give the same "could not find" page (404); nothing of the other family is shown. | both 404 with identical page text | **PASS** |
| P05 | Delete a child | 1. On My children choose Remove for Leo. 2. Confirm. | Leo and his saved items are gone (after confirming the browser box); Maya remains. | Leo deleted, Maya kept | **PASS** |
| P06 | Parent cannot open admin pages | 1. As the parent open /admin/dashboard.php. | No-access page (403). | 403 | **PASS** |

## Administrator

| ID | Test case | Steps | Expected result | Actual result | Result |
|---|---|---|---|---|---|
| AD01 | Admin dashboard | 1. Sign in as the administrator. 2. Read the dashboard. | Totals, charts, progress per student and the issue counts appear. | 200; totals and charts present (6 charts) | **PASS** |
| AD02 | Import: upload a file and read the report | 1. Open Import. 2. Choose Young_Fuchee.csv. 3. Upload. | A report lists each row as Ready, Warning, Duplicate or Error with reasons; nothing is saved yet. | report shown (8 Ready 5 Warning 1 Duplicate 1 Error 1 Fuchee has 0 active scholarships in the ...); nothing saved yet | **PASS** |
| AD03 | Import: commit | 1. On the report click Commit. | Ready and Warning rows are saved; rows appear in Manage scholarships and in public Search. | 6 scholarships added (72 -> 78) | **PASS** |
| AD04 | Import: roll back | 1. Open Import history. 2. Roll back the batch. 3. Confirm. | Exactly the rows from that batch are removed; the batch shows as rolled back. | 6 rows removed (78 -> 72) | **PASS** |
| AD05 | Import: file name does not match a student | 1. Upload a file named Nobody_Person.csv (correct columns, but no such student). | The report says "Student: Unknown" so it can be discarded or renamed before Commit; nothing is saved until Commit. | report header says "Student: Unknown (file name was not LastName_FirstName)"; staged only, 0 rows saved | **PASS** |
| AD06 | Add a scholarship (valid) | 1. Manage scholarships > Add. 2. Fill name, provider, URL, state, a grade, a deadline in the future. 3. Save. | Saved; appears in the admin list and in public search. | saved as id 79 | **PASS** |
| AD07 | Add a scholarship (invalid) | 1. Add a scholarship with nothing filled in, then with a bad URL and a deadline before the open date. | Specific messages next to each field; nothing saved. | 4 fields flagged; nothing saved | **PASS** |
| AD08 | Edit a scholarship | 1. Open the new scholarship. 2. Change the largest award to 3000. 3. Save. | New value shown; an audit entry exists. | award now 3000; audit entry written | **PASS** |
| AD09 | Archive and restore | 1. Open the scholarship page in admin. 2. Archive. 3. Check public search. 4. Restore. | Archived rows vanish from public search; Restore brings them back. | archived -> public 404 -> restored | **PASS** |
| AD10 | Providers and merge page | 1. Open Providers. | List loads with counts; duplicate suggestions (if any) are shown. | 200; 179 providers listed | **PASS** |
| AD11 | Data quality report | 1. Open Data quality. | Counts for expired, stale, missing fields and duplicates, each with a downloadable list. | 200; counts shown | **PASS** |
| AD12 | Coverage report | 1. Open Coverage. | States, themes and each student against the target of 20. | 200; tabs for students, states, themes | **PASS** |
| AD13 | Export CSV | 1. Open Export CSV. 2. Download all active. | A CSV with the template headers and one row per active scholarship downloads; the download is logged. | 73 data rows (73 active); logged | **PASS** |
| AD14 | Usage statistics | 1. Open Usage statistics. 2. Change the period. | Users by role, most-saved scholarships, most-searched states and fields. | 200; roles, most saved, searches shown | **PASS** |
| AD15 | Administrator cannot manage users | 1. As the administrator open /admin/users/index.php, /admin/reference/index.php and /admin/audit.php. | All three show a no-access page (Super-admin only). | all three 403 | **PASS** |

## Super-admin

| ID | Test case | Steps | Expected result | Actual result | Result |
|---|---|---|---|---|---|
| SA01 | Create a user | 1. Sign in as the Super-admin. 2. Users > Create user. 3. Enter name, email, role Administrator. 4. Create. | The account exists; a one-time temporary password is shown once. | created; temporary password shown once (14 characters) | **PASS** |
| SA02 | New user must change the temporary password | 1. Sign in as the new user with the temporary password. | Before anything else the user is sent to Change password; after changing it, the admin pages open. | forced to Change password first; admin dashboard opens afterwards | **PASS** |
| SA03 | Deactivate and reactivate | 1. Users > Deactivate New Admin. 2. Try to sign in as them. 3. Activate again. | Deactivated user cannot sign in (same generic message); active again works. | deactivated -> sign-in refused -> reactivated | **PASS** |
| SA04 | Reset a password | 1. Users > Reset password for New Admin. | A new temporary password is shown; the old password stops working. | new temporary password shown; old password refused | **PASS** |
| SA05 | Reference data | 1. Reference data > Scholarship categories > add "E2E Category". | The new entry appears in the list. (Rename, delete and "cannot delete an item in use" are covered by tests/auth_test.php.) | added "E2E Category" | **PASS** |
| SA06 | Audit log | 1. Open Audit log and filter for "user". | Entries for the created user, deactivation and password reset are listed with who and when. | entries listed for user creation, deactivation and password reset | **PASS** |
| SA07 | Cannot lock everyone out | 1. In Users, look at the Deactivate button on your own row. | It is disabled for yourself. | Deactivate is disabled on own row | **PASS** |

## Production

| ID | Test case | Steps | Expected result | Actual result | Result |
|---|---|---|---|---|---|
| M01 | Phone check on the production URL | On a real phone (not DevTools): open the production URL; search CA grade 9; open a result; register or sign in; save a scholarship; open Saved. | No sideways scrolling, buttons easy to tap, text readable, save works. | Not run by the script: a person must do this (see steps). | **TO DO** |
| M02 | Desktop check on the production URL | On a desktop browser: repeat M01; sign in as admin; open Dashboard, Import history, Export. | Everything works over https; the padlock shows; no browser warnings. | Not run by the script: a person must do this (see steps). | **TO DO** |
| M03 | tools/preflight.php --url on production | Run php tools/preflight.php --url=https://YOUR-URL on the server. | Every line PASS. | Not run by the script: a person must do this (see steps). | **TO DO** |

## Accessibility

| ID | Test case | Steps | Expected result | Actual result | Result |
|---|---|---|---|---|---|
| M04 | Screen reader pass | With NVDA/VoiceOver: Home, Search, Saved. | Headings, form labels, results and buttons are announced sensibly. | Not run by the script: a person must do this (see steps). | **TO DO** |

## UAT

| ID | Test case | Steps | Expected result | Actual result | Result |
|---|---|---|---|---|---|
| M05 | Outside tester acting as a parent | See docs/uat_plan.md script P (about 20 minutes). | Tester completes every task unaided; feedback recorded. | Not run by the script: a person must do this (see steps). | **TO DO** |
| M06 | Outside tester acting as a student | See docs/uat_plan.md script S (about 15 minutes). | Tester completes every task unaided; feedback recorded. | Not run by the script: a person must do this (see steps). | **TO DO** |

## Data

| ID | Test case | Steps | Expected result | Actual result | Result |
|---|---|---|---|---|---|
| M07 | Final data load and duplicate resolution | Combine the final class files, upload, review, commit; resolve duplicates; run tools/final_data_report.php. | All checks PASS or have a written reason; export opens in Excel. | Not run by the script: a person must do this (see steps). | **TO DO** |

## Notes
- The browser run blocks the DataTables CDN script, so admin tables run as plain tables; the one JavaScript error logged ("DataTable is not a function") comes from that and is expected.
- Row counts and ids in Actual come from the demo data and will differ on the real dataset.
