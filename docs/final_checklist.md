# Final checklist (v1.0 release)

`[x]` = done and checked by a test in this repository. `[ ]` = a person must do it. Untick nothing without evidence.

## Software
- [x] Features frozen at v1.0.0 (`VERSION`, footer shows the version).
- [x] Automated suites pass: cleaner 107, import_db 23, scholarship_admin 30, search 91, quality 127, auth 73, access matrix 371, family 101, security 67, stats 28.
- [x] End-to-end plan in a real browser: 56 of 56 automated cases pass (`docs/test_plan_and_results.md`); 1 defect found and fixed (Users page "you" badge).
- [x] Accessibility audit 0 violations, responsive 0 overflow (`docs/responsive_test_results.md`).
- [x] Performance measured to 20,000 rows (`docs/performance_results.md`).

## Data (team)
- [ ] Final class files loaded (`docs/final_data_load.md`); `tools/final_data_report.php` all PASS or explained.
- [ ] Demo, SAMPLE and performance rows removed.
- [ ] Merged dataset exported and sent to the Data Science class.

## Production (team)
- [ ] Database and limited-privilege user created; `001`-`003` imported (fresh) or `005`-`009` (upgrade).
- [ ] `config.php`: `env=production`, `https_only=true`, strong DB password, correct `base_url`.
- [ ] Own Super-admin created; `superadmin@pathways.local` deactivated; test accounts removed.
- [ ] `php tools/preflight.php --url=https://...` all PASS; `tools/`, `tests/`, `docs/`, `sql/` removed from the server.
- [ ] Phone and desktop checks M01, M02 done and written in `docs/test_plan_and_results.md`.
- [ ] Database backup taken after the final load.

## UAT (outside people)
- [ ] Two or more testers (one parent, one student) completed `docs/uat_plan.md`; feedback log filled in; fixes made and re-tested.

## Repository
- [ ] Everything merged to `main` by pull request, reviewed.
- [ ] Tag the release: `git tag -a v1.0 -m "Pathways to Scholarships v1.0" && git push origin v1.0`, then on GitHub: Releases > Draft a new release > choose `v1.0` > paste the top section of `CHANGELOG.md`.
- [ ] README, install guide, user guide, admin guide, ERD, known limitations are in `docs/` (done) and linked from README.

## Presentation
- [ ] Rehearsed once end to end with a timer (10 to 15 minutes); demo run on the production URL and a backup screen recording or screenshots in case the network fails (`docs/demo_script.md`).
