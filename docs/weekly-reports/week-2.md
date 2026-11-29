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
| k6: 4 official runs (1 VU ×2, 5 VU ×2) | M2 | ⬜ open | `performance-report.md` §3 empty |
| Lighthouse before / after | M2 | ⬜ open | `accessibility-report.md` "(fill in)" |
| Issue bodies for #2 – #13 | M2 | ⬜ open | GitHub Issues |
| Replace the brief's example data (10 / 4 / 6 / 7 keyboards) | M2 | ⬜ to decide | `test-basis.md`, `seed.sh`, UC1/UC2 |

## 2. Problems and control actions

| Problem | Effect | Control action |
|---|---|---|
| SonarQube Cloud judged all 30 k upstream lines as "new code" (coverage 2.3 %, duplication 21 %) | gate permanently red, independent of our changes | dated the upstream baseline in CI + new version label → gate judges only changed lines; documented in `ci-pipeline.md` |
| Removing UT-22 did not fail any gate | planned blocked-PR demo would not be blocked | chose a real weakening (delete `MutantKillerTest.php`): coverage stays 100 %, MSI 71 % → blocked; shows why both gates are needed |
| E2E-UC1-KB failed once in CI (timing), passed in the 7 runs before and after | flaky gate risk | M2 to replace fixed waits with web-first assertions |
| Security report cited `api/index.php:63` (preflight only) and a short CSP range | wrong evidence in the viva | M1 re-checked every citation in the source and corrected them (PR #19) |
| Performance and Lighthouse still open with the demo week near (risk **P02**) | release decision cannot be completed | M2 prioritises k6 and Lighthouse before any new work |

## 3. GQM metrics (29 Nov)

| Metric | Week 1 | Now | Reading |
|---|---|---|---|
| Defect density | 0.74 / kLOC | 0.74 / kLOC (15 defects, none new) | testing has moved from finding to fixing and evidencing |
| Requirements coverage | 9 / 9 executed, 5 / 9 pass | 9 / 9 executed, 5 / 9 pass (FR-6 passes in our patched source, still fails in the Docker app) | coverage complete; remaining failures are open upstream defects |
| Reopen rate | 0 / 0 | **0 / 1** (D-01 closed by PR #18, not reopened) | fix held: UT-29 runs on every PR |

## 4. Effort this week (hours, filled in by each member)

| Member | Planned | Actual |
|---|---|---|
| 24i-3029 | | *(M1 fills in)* |
| 24i-3073 | | *(M2 fills in)* |
