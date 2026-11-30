# End-to-end test plan runner (Iteration 10)

`cases.js` is the written test plan (ID, steps, expected) AND the script that checks it in a real browser, so the plan and the results cannot drift apart. Cases marked `manual` (phone, production, UAT, screen reader) are for people.

Needs: Node 18+, `npm i playwright@1.63 jquery@3.7.1 bootstrap@5.3.3 chart.js@4.4.3`, `npx playwright install chromium`, MariaDB/MySQL with a root login without a password (a scratch database `pts_e2e` is created and dropped), PHP 8.

    bash tests/e2e/setup.sh     # scratch database + a copy of the site on http://127.0.0.1:8093 (production mode)
    node tests/e2e/run.js       # runs every case; prints PASS/FAIL; writes results.json
    node tests/e2e/run.js SA    # only cases whose ID starts with SA

The CDN scripts are served from the local `node_modules` so the run works offline. `docs/test_plan_and_results.md` is made from `results.json`.
