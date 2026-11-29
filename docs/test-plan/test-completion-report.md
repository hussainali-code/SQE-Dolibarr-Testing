# Test completion report — Dolibarr 20.0.0 Stock module

**Group:** 24i-3029 (M1) & 24i-3073 (M2) · Section B · **Final, 29 Nov 2026** (drafted by M1; performance rows by M2 from the official k6 runs) — the Lighthouse rows (§1, §6) come
from M2's own Lighthouse runs (27 Nov); decision (§7) reviewed and agreed by both members.
System under test: Dolibarr 20.0.0, upstream https://github.com/Dolibarr/dolibarr (GPL-3.0-or-later), baseline commit
`697bf01970740a3339cd99cf055b4428fc5e051c`. Workflows: WF1 *Receive stock*, WF2 *Dispatch stock*
(shared record: `llx_product_stock.reel`). Test basis: [test-basis.md](test-basis.md). Plan: [test-plan.md](test-plan.md).

## 1. What was tested

| Level / activity | Owner | Scope | Result (latest CI run on `main`) | Report |
|---|---|---|---|---|
| Static analysis | M1 | `product/stock/**` + `product.class.php` (42 files, 20.3 kLOC) | SonarQube: CC 5,006, cognitive 10,153, duplication 21.1 %, reliability C, maintainability A; `post()` V(G) = 12 by hand | [sonarqube-report.md](../static-analysis/sonarqube-report.md) |
| White-box unit | M1 | `_create`, `livraison`, `reception`, `correct_stock`, `post` | 151 tests, **100 % line + 100 % branch** on all 5 methods; MCC 8 rows + MC/DC pairs for BR-2 | [unit-test-report.md](../unit-testing/unit-test-report.md) |
| Mutation | M1 | same 5 methods, 4 custom operators | **MSI 92 %** (684 killed, 57 equivalent analysed, 1 time-out) | [mutation-analysis.md](../mutation/mutation-analysis.md) |
| API & integration | M2 | `POST/GET /stockmovements`, products, warehouses; generated EP/BVA | 86 passed, 31 xfailed (each linked to a defect, `xfail_strict`) + recovery 2 passed / 2 xfailed | `tests/team/api` |
| Use cases (E2E) | M2: UC1, UC2 · M1: UC3, UC4 | every main / alternative / exception flow | 35 Playwright tests pass in CI (UC2-E2 is the expected D-01 failure) | [use-cases.md](../use-cases/use-cases.md) |
| Usability & accessibility | M2 | Correct-stock form, stock tab | keyboard test passes; axe critical `label` fixed (D-07); Lighthouse S1 Accessibility 75 → 79, `label` audit green after the fix | [accessibility-report.md](../accessibility/accessibility-report.md) |
| Security (defensive) | M1 | both workflows, 2 roles | access matrix 8/8; ZAP passive 14 alerts (1 High, 3 Medium, 1 false positive); 55 advisories in 7 of 26 libraries | [security-report.md](../security/security-report.md) |
| Performance & recovery | M2 | `POST /stockmovements` | 4 official k6 runs: p95 31–36 ms, 0 % unexpected failures (EC-3 met); integrity check: 0 lost writes at 1 user, **175 / 173 lost writes at 5 users** (D-11); recovery 2 passed / 2 xfailed | [performance-report.md](../performance/performance-report.md) |
| CI quality gate | M1 | every PR: unit + coverage gate, mutation, SonarQube Cloud, API, E2E | blocked PR #17, documented fix PR #18 | [ci-pipeline.md](../ci/ci-pipeline.md) |

## 2. What was not tested (and why)

| Not tested | Reason | Residual effect |
|---|---|---|
| Lots / serial numbers in the UI (`productbatch` module) | module disabled in the test configuration; covered only at unit level (UT-70 … UT-98) | lot-specific UI defects would go unnoticed |
| Stock transfers through the *Stock transfer* document module (`stocktransfer/`) | outside the two workflows; UC3 uses the product-level transfer | – |
| Multi-company, other DB engines (PostgreSQL), PHP versions ≠ 8.2.7 | single pinned environment (Docker image) | results hold for this stack only |
| Active security testing (spider, active scan, exploitation) | not allowed by the brief (defensive / passive only) | exploitability of D-14 not demonstrated |
| Browsers other than Chromium | brief requires Chromium | – |
| Upstream Dolibarr tests | earn no marks; our tests are separate in `tests/team/` | – |

## 3. Exit and release criteria — actual vs target

| ID | Criterion | Target | Actual | Met? |
|---|---|---|---|---|
| **EC-1** (release) | Statement + branch coverage of the business-rule functions | 100 % | 100 % / 100 % (5 / 5 methods, gate in CI) | ✅ |
| EC-2 | Mutation score on the business-rule module | ≥ 90 % (CI gate) | 92 % | ✅ |
| **EC-3** (release) | `POST /stockmovements` at 5 users: p95, unexpected failures | p95 ≤ 500 ms, < 1 % | 5 users: p95 **34.7 / 33.6 ms**, **0 %** unexpected failures (run 1 / run 2); 1 user: 35.6 / 31.0 ms, 0 %. Raw output in `docs/evidence/m2/k6/` | ✅ (speed) — but data integrity fails: 175 / 173 lost writes (D-11, see EC-4 / §7) |
| **EC-4** (release) | Open Critical defects against BR-2 / BR-3 (negative stock) | 0 | 0 in our patched source (D-01 fixed, PR #18); **1 in the shipped Docker image** (D-01 upstream) | ❌ for the deployed build |
| EC-5 | FRs with ≥ 1 executed test | 9 / 9 | 9 / 9 (5 / 9 fully passing) | ✅ |
| EC-6 | Critical axe violations on *Correct stock* | 0 | 0 after the a11y fix (D-07) | ✅ (our build) |

## 4. Deviations from the plan

- **Fix applied to the baseline:** D-01 is fixed by `patches/D-01-negative-stock-without-line.patch`, applied to the
  pinned source by `scripts/get-dolibarr-src.sh`. The white-box gates use the patched source; API and E2E run the
  unpatched image `dolibarr/dolibarr:20.0.0`, so they still document the upstream behaviour.
- **Accessibility fix** (D-07) is applied in CI by `a11y-fix.sh`, not in upstream code.
- **SonarQube gate** judges new code only (upstream baseline dated 16 Sep 2024 in CI); overall upstream values are reported, not gated.
- **EC-2** raised from 80 % (plan v1.0) to 90 % (CI gate), because the achieved 92 % showed 80 % would not detect a weakened suite (PR #17 fell to 71 %).
- **Schedule:** unit, mutation and CI were done in week 1 instead of weeks 2–3; performance and Lighthouse slipped to week 2.
- **Effort:** 21 h actual against a PERT estimate of 65.5 h (−68 %; 24i-3029: 11 h vs 33.4 h, 24i-3073: 10 h vs 32.1 h). The estimate assumed fully manual work; AI-drafted code and documents (AI-use record) cut writing time, while running tools, reviewing output and capturing evidence took the remaining hours. Details: [test plan §10](test-plan.md).

## 5. Open defects

15 logged, 1 closed (D-01, issue #1), 14 open. Pareto: [defect-log.md](../defects/defect-log.md#pareto-analysis-final-15-defects).

| Severity | Open | Defects |
|---|---|---|
| Critical | 1 | D-11 lost update under concurrent movements |
| Major | 8 | D-02, D-03, D-04, D-07 *(fixed in our build)*, D-10, D-12, D-13, D-14 |
| Minor | 4 | D-05, D-08, D-09, D-15 |
| Trivial | 1 | D-06 |

All are upstream Dolibarr defects; triage is *Defer + report upstream* except D-01 (fixed by our patch) and D-07 (fixed in our build).

## 6. Residual risk per risk

| Risk | Before (L × I) | Evidence from testing | Residual (L × I) | Level |
|---|---|---|---|---|
| R01 negative stock bypassed | 4 × 5 = 20 | D-01 found; fixed in patched source, UT-29 guards it; still in upstream image | 2 × 5 = 10 (patched) · 4 × 5 = 20 (upstream) | Medium / High |
| R02 balance not changed by exactly qty | 2 × 5 = 10 | 100 % branch + MSI 92 % on `_create`; but **D-11 lost update** under concurrency | 4 × 5 = 20 | **High** |
| R03 invalid input accepted | 4 × 3 = 12 | D-05, D-06, D-10 | 3 × 3 = 9 | Medium |
| R04 wrong role checks | 3 × 4 = 12 | UI matrix 8/8 correct; API checks wrong right (D-02) | 3 × 4 = 12 | High |
| R05 5xx for client errors / SQL leak | 4 × 2 = 8 | D-03, D-04 confirmed | 4 × 2 = 8 | Medium |
| R06 duplicate / missing records on retry | 2 × 4 = 8 | recovery test: no duplicate on controlled retry; blind retry after timeout duplicates (D-13) | 3 × 4 = 12 | High |
| R07 code too complex to test | 4 × 3 = 12 | 100 % branch + MC/DC achieved on `_create` | 2 × 3 = 6 | Medium |
| R08 slow under concurrency | 2 × 3 = 6 | official runs: p95 ≤ 36 ms at 1 and 5 users (limit 500 ms), runs agree within 5 ms; speed is not the problem, integrity is (moved to R02 / D-11) | 1 × 3 = 3 | Low |
| R09 weak cookies / headers | 3 × 3 = 9 | HttpOnly + SameSite OK; no Secure over HTTP, no CSP, CORS `*` (D-15) | 3 × 3 = 9 | Medium |
| R10 form not accessible | 3 × 2 = 6 | keyboard OK, labels fixed (D-07); Lighthouse 75 → 79 | 2 × 2 = 4 | Low |
| R11 vulnerable libraries | 4 × 3 = 12 | 55 advisories; Swagger-UI critical on the API explorer (D-14) | 4 × 3 = 12 | High |

## 7. Recommendation: **HOLD**

The build should **not be released** for the two workflows in its upstream form:

1. **EC-4 not met for the deployed build** — the shipped image still lets a dispatch push stock negative (D-01). Our
   one-line patch fixes it and is proven by UT-29 (fails before, passes after), so this blocker can be removed by
   shipping the patch.
2. **D-11 (Critical) is open** — concurrent movements lose updates, so the shared record (`stock reel`) can be wrong
   even when every single request succeeds. This breaks FR-2 under load and needs an upstream fix (atomic update or row
   lock).
3. **EC-3 is met for speed, but the same runs show the integrity failure** — at 5 users p95 is 34.7 / 33.6 ms with 0 %
   unexpected failures, yet 175 and 173 of 330 receipts are missing from the balance (D-11). A fast but wrong balance is
   not releasable.

Release would be reconsidered when: the D-01 patch is shipped, D-11 is fixed and verified by the concurrency test, and
the k6 integrity check reports 0 lost writes in two comparable 5-user runs. EC-1 is met (100 % / 100 %), so the remaining blockers are defects and measurements, not missing tests.

## CI evidence (M2 screenshots)

Taken by 24i-3073; full index: [docs/evidence/m2/screenshots](../evidence/m2/screenshots/README.md).

**24 — CI after merging PR #24 (m2/completion): all jobs and the quality gate green**

![CI after merging PR #24 (m2/completion): all jobs and the quality gate green](../evidence/m2/screenshots/24-ci-green-pr24-merged.png)

Also: [10 CI run #8: API and Playwright E2E jobs green (M1 jobs still being fixed at that time)](../evidence/m2/screenshots/10-ci-run-api-e2e-green.png)
