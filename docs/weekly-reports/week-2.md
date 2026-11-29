# Weekly progress report — Week 2 (29 Nov – 5 Dec 2026)

**Group:** 24i-3029 (M1) & 24i-3073 (M2) · Section B · *Status as of 29 Nov; update before submission.*

## 1. Progress against the plan

| Planned / carried over | Owner | Status | Evidence |
|---|---|---|---|
| CI gate green on `main`, branch protection | M1 | ✅ 29 Nov | run "CI: new SonarQube version label…", evidence 16–17 |
| Pull request **blocked** by the pipeline | M1 | ✅ PR #17 (mutation MSI 92 % → 71 %, closed unmerged) | evidence 18–19 |
| **Documented fix** through a PR (fails before / passes after) | M1 | ✅ PR #18, D-01; issue #1 closed | evidence 20–22 |
| UC3 Transfer + UC4 History, 13 Playwright tests | M1 | ✅ PR #20, green in CI | evidence 25 |
| Security: access matrix 8/8, ZAP passive (33 tests, 14 alerts), dependency audit (55 advisories / 7 packages) | M1 | ✅ PR #21 | evidence 23–28, `security-report.md` |
| Pareto, weekly reports, completion report draft | M1 | ✅ drafts | `defect-log.md`, `weekly-reports/`, `test-completion-report.md` |
| k6: 4 official runs (1 VU ×2, 5 VU ×2) | M2 | ✅ 27 Nov — p95 31–36 ms, 0 % failures; 175 / 173 lost writes at 5 users (D-11) | `docs/evidence/m2/k6/`, `performance-report.md` §3 |
| Lighthouse before / after | M2 | ✅ 27 Nov — S1 Accessibility 75 → 79, `label` audit green | `docs/evidence/m2/lighthouse/`, `accessibility-report.md` §3 |
| Issue bodies for #1 – #13 | M2 | ✅ written (steps, expected/actual, RCA, triage); posted with `scripts/update-issue-bodies.sh` | `docs/defects/issues/` |
| Replace the brief's example data (10 / 4 / 6 / 7 keyboards) | M2 | ✅ 29 Nov — SQE-CBL-05 cable, 30 / 12 / 18 / 19 (balance + 1) | `test-basis.md`, `seed.sh`, UC1/UC2, API + E2E tests |
| Generator drill (2 constraints changed, regenerated, diff) | M2 | ✅ 29 Nov | `docs/evidence/m2/generator-drill/` |
| Stabilise E2E-UC1-KB | M2 | ✅ 29 Nov — 10/10 with `--repeat-each=10` | `uc1-receive.spec.js` |

## 2. Problems and control actions

| Problem | Effect | Control action |
|---|---|---|
| SonarQube Cloud judged all 30 k upstream lines as "new code" (coverage 2.3 %, duplication 21 %) | gate permanently red, independent of our changes | dated the upstream baseline in CI + new version label → gate judges only changed lines; documented in `ci-pipeline.md` |
| Removing UT-22 did not fail any gate | planned blocked-PR demo would not be blocked | chose a real weakening (delete `MutantKillerTest.php`): coverage stays 100 %, MSI 71 % → blocked; shows why both gates are needed |
| E2E-UC1-KB failed once in CI (timing), passed in the 7 runs before and after | flaky gate risk | M2 replaced `waitForLoadState` with waiting for the POST response and polls focus after each Tab (done 29 Nov) |
| Official k6 runs: speed fine, but 175 / 173 of 330 receipts missing from the balance at 5 users | release cannot rely on EC-3 alone | integrity threshold kept in the k6 script; D-11 raised to Critical and made a HOLD reason |
| Test data copied the brief's keyboard example | plagiarism flag across groups | own product and quantities chosen; all tests re-run green |
| Security report cited `api/index.php:63` (preflight only) and a short CSP range | wrong evidence in the viva | M1 re-checked every citation in the source and corrected them (PR #19) |
| Performance and Lighthouse still open with the demo week near (risk **P02**) | release decision cannot be completed | M2 prioritised them: both completed 27 Nov, results in the completion report |

## 3. GQM metrics (29 Nov)

| Metric | Week 1 | Now | Reading |
|---|---|---|---|
| Defect density | 0.74 / kLOC | 0.74 / kLOC (15 defects, none new) | testing has moved from finding to fixing and evidencing |
| Requirements coverage | 9 / 9 executed, 5 / 9 pass | 9 / 9 executed, 5 / 9 pass (FR-6 passes in our patched source, still fails in the Docker app) | coverage complete; remaining failures are open upstream defects |
| Reopen rate | 0 / 0 | **0 / 1** (D-01 closed by PR #18, not reopened) | fix held: UT-29 runs on every PR |

## 4. Effort this week (hours, filled in by each member)

| Member | Planned | Actual |
|---|---|---|
| 24i-3029 | Area 1 and Area 3 7 hours| Completed 8 hours |
| 24i-3073 | Area 3 4 hours | Completed 5 hours|
