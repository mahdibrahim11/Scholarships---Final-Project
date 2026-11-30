# Responsive and accessibility test results (Iteration 9)

Requirements: NFR-03 (accessibility), NFR-04 (responsive). Mapping of NFR numbers is assumed; see `docs/open_questions.md`.

## How it was tested
- Real Chromium (Playwright) against the running app with practice data, signed in as each role (visitor, parent, student, administrator/Super-admin).
- **44 pages x 4 widths = 176 page loads.** The three required widths are 375 px (phone), 768 px (tablet), 1280 px (desktop); 320 px was added as a reflow check (WCAG 1.4.10).
- At each width: horizontal overflow test (`scrollWidth <= innerWidth`), axe-core 4.14 (WCAG 2.0/2.1/2.2 A and AA plus best-practice rules, which include color contrast, labels, landmarks, target size), and a keyboard walk (first Tab stop must be "Skip to main content"; every focus stop must show a visible focus indicator).
- Screenshots of key pages at all three widths are in `docs/screenshots_iter9/`.
- Script: kept with the team's test tools (`it9_audit.js`, not shipped in the app zip because it needs Node + Playwright).

## Findings and fixes
| # | Finding | Where | Fix |
|---|---|---|---|
| 1 | Color contrast under 4.5:1 for Bootstrap's stock outline buttons (secondary, primary, success, danger) and inactive tab/pill links on the light page background | 21 pages (every page with those buttons) | Darker shades set once in `assets/css/site.css` (iteration 9 block). Each checked at 4.5:1 or better on white and on the page background. |
| 2 | Scrollable tables could not be reached with the keyboard (WCAG 2.1.1) | 15 files with `.table-responsive` (import issues/batch report, coverage report, etc.) | `tabindex="0"` on every scrolling table wrapper plus a visible focus outline. |
| 3 | Focus ring on form fields relied on Bootstrap's faint glow | all forms | `:focus-visible` outline (3 px) on inputs and selects. |

No page scrolled sideways at any width, on the first run or the last. No layout fixes were needed.

## Final run
- Horizontal overflow: **0 of 176** page loads.
- axe-core violations: **0** on all 132 audited loads (the 320 px pass checks reflow only).
- First Tab stop is the skip link on every page. Every focus stop shows an indicator.
- Two things the script reports that are not defects: (a) short pages (About, error pages) "run out" of focusable items within 14 Tabs and focus leaves the page into the browser's own controls; (b) the date input on the Audit log has an inner browser-drawn calendar button whose ring the browser draws itself.
- DataTables tables fall back to plain HTML tables when the CDN script cannot load (the test machine blocks it); the pages still work.

## Per-page result (visitor/parent/student/admin as listed)
| Page | Role | 375 | 768 | 1280 | 320 reflow |
|---|---|---|---|---|---|
| Home | visitor | fits | fits | fits | fits |
| Search | visitor | fits | fits | fits | fits |
| Search (no results) | visitor | fits | fits | fits | fits |
| Scholarship detail | visitor | fits | fits | fits | fits |
| Scholarship Facts | visitor | fits | fits | fits | fits |
| About | visitor | fits | fits | fits | fits |
| FAQ | visitor | fits | fits | fits | fits |
| Contact | visitor | fits | fits | fits | fits |
| Sign in | visitor | fits | fits | fits | fits |
| Create account | visitor | fits | fits | fits | fits |
| Not found page | visitor | fits | fits | fits | fits |
| Account (My account) | parent | fits | fits | fits | fits |
| Change password | parent | fits | fits | fits | fits |
| Family dashboard | parent | fits | fits | fits | fits |
| My Matches | parent | fits | fits | fits | fits |
| Saved | parent | fits | fits | fits | fits |
| Upcoming Deadlines | parent | fits | fits | fits | fits |
| Upcoming Deadlines (all children) | parent | fits | fits | fits | fits |
| My children | parent | fits | fits | fits | fits |
| Edit child profile | parent | fits | fits | fits | fits |
| Add a child | parent | fits | fits | fits | fits |
| Profile not found | parent | fits | fits | fits | fits |
| No access (403) | parent | fits | fits | fits | fits |
| Student: My Matches | student | fits | fits | fits | fits |
| Student: My scholarship profile | student | fits | fits | fits | fits |
| Admin dashboard | admin | fits | fits | fits | fits |
| Usage statistics | admin | fits | fits | fits | fits |
| Manage scholarships | admin | fits | fits | fits | fits |
| Edit scholarship (new) | admin | fits | fits | fits | fits |
| Edit scholarship | admin | fits | fits | fits | fits |
| View scholarship (admin) | admin | fits | fits | fits | fits |
| Providers | admin | fits | fits | fits | fits |
| Edit provider | admin | fits | fits | fits | fits |
| Import: upload | admin | fits | fits | fits | fits |
| Import: history | admin | fits | fits | fits | fits |
| Import: issues report | admin | fits | fits | fits | fits |
| Import: batch report | admin | fits | fits | fits | fits |
| Data quality | admin | fits | fits | fits | fits |
| Coverage report | admin | fits | fits | fits | fits |
| Export CSV | admin | fits | fits | fits | fits |
| Users | admin | fits | fits | fits | fits |
| Create user | admin | fits | fits | fits | fits |
| Reference data | admin | fits | fits | fits | fits |
| Audit log | admin | fits | fits | fits | fits |

"fits" = no sideways scrolling and no axe violations at that width.

## Still to do by a person (cannot be done by a script)
- Open each page once with a screen reader (NVDA is free on Windows) and listen to the home page, search results and the Saved page.
- Zoom the browser to 200% and 400% on a laptop and confirm nothing is cut off.
- Look at the real phone you own. Chrome DevTools "Toggle device toolbar" at 375 x 812 is a fair stand-in.
