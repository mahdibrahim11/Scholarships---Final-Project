# User acceptance test (UAT) plan

**Who:** at least **two people outside the team**: one acts as a **parent**, one as a **student** (a classmate from another group, a family member, a friend of a similar age). More is better; use different people for the two scripts.
**Where:** the **production URL** (or staging) on **their own** phone or computer. Do not set it up for them.
**Privacy:** tell them to use a made-up nickname and email (for example `tester1@example.org`) and **no real personal information**. Delete the test accounts afterwards (Admin > Users > Deactivate, or ask a Super-admin).
**How:** one team member **observes silently** and writes notes; the tester thinks aloud. Do not help unless they are stuck for 2 minutes (then note it and help). Give the tester only the task cards below, not instructions on where to click. About 20 minutes each.
**Before:** tell them: *"We are testing the website, not you. Anything confusing is our fault."*

## Task card P: parent
1. You have a 7th grader (Leo) and a 10th grader (Maya) and want scholarships for each. Find a scholarship for Maya's state without making an account. What do you need to apply?
2. Make an account as a parent.
3. Add Maya and Leo.
4. Look at Maya's matches. Pick two you like and save them.
5. Switch to Leo and save one.
6. Find out which scholarship is due soonest across both children.
7. Mark one of Maya's scholarships "In Progress".
8. Remove Leo. Sign out. Sign back in.
9. Open the site on the phone/computer you did *not* use so far (or just resize the window). Is anything hard?

## Task card S: student
1. Search for scholarships for your grade in your state, with no essay. How many are there?
2. Open one and tell me when it is due and where you would apply.
3. Make an account as a student and fill in your profile.
4. Save three matches. Change one status to "Submitted".
5. Which deadline is closest? How do you know?
6. Change your password.
7. Use the Contact page to ask a question.
8. Try the whole thing again using only the keyboard (Tab, Enter) for one page.

## Observer sheet (copy one per tester)
| Task | Done unaided? (Y/N) | Time | Where did they hesitate or click wrong? | What they said |
|---|---|---|---|---|
| 1 |  |  |  |  |
| 2 |  |  |  |  |
| 3 |  |  |  |  |
| 4 |  |  |  |  |
| 5 |  |  |  |  |
| 6 |  |  |  |  |
| 7 |  |  |  |  |
| 8 |  |  |  |  |
| 9 |  |  |  |  |

**Questions at the end:** What was the most confusing thing? What did you like? Would you use it? What would you change first? Anything that looked broken on your device? (Rating 1 to 5: easy to use ___ looks trustworthy ___ would recommend ___.)

## Feedback log (fill in after both sessions; this is a deliverable)
| # | Tester (role, device, date) | Feedback | Severity (blocker / annoying / idea) | Decision (fix now / later / won't) | Fix made (commit or PR) | Verified by |
|---|---|---|---|---|---|---|
| 1 |  |  |  |  |  |  |
| 2 |  |  |  |  |  |  |
| 3 |  |  |  |  |  |  |

**Rules for fixes:** features are frozen. Fix only defects and wording/clarity problems; anything bigger goes on the "later" list in `docs/known_limitations.md`. After each fix, run `php tests/<affected>_test.php` and `node tests/e2e/run.js`, then bump the patch version (1.0.1) in `VERSION`, `includes/bootstrap.php` and `CHANGELOG.md`.
