# Risk Register

Scale 1–5 for likelihood (L) and impact (I). Score = L × I. Level: **High ≥ 12**, Medium 6–11, Low ≤ 5.
The level decides the technique and depth (test plan §2). Residual values are filled in at test completion.

## Product risks

| ID | Risk | L | I | Score | Level | Technique & depth | Owner | Status / evidence |
|---|---|---|---|---|---|---|---|---|
| R01 | Negative-stock rule (BR-2/BR-3) can be bypassed so stock goes below zero | 4 | 5 | 20 | High | Decision table + state transition API tests, unit MC/DC, mutation | M2 / M1 | **Materialised** — dispatch from a zero balance is accepted (see defect log D-01) |
| R02 | Stock balance not changed by exactly `qty` (lost or double update) after receipt/dispatch | 2 | 5 | 10 | Medium (tested at High depth: it is the shared record) | API read-back after every write, unit tests, recovery test, concurrency test | M2 / M1 | **Materialised** under concurrency — lost updates (D-11); re-score L=4 → 20 |
| R03 | Invalid input (qty 0, bad ids, wrong types, too-long label) accepted or crashes the API | 4 | 3 | 12 | High | EP + 3-point BVA on every input with generated data | M2 | Partly materialised — invalid `type`, fractional qty and qty > limit accepted; long label gives 503 |
| R04 | Role checks wrong: clerk can do manager actions or cannot do own job | 3 | 4 | 12 | High | Access matrix verified by Playwright + API 401/403 tests | M1 (UI matrix) / M2 (API) | **Materialised** — clerk with movement-create right gets 403 on API (D-02) |
| R05 | API reports client errors as server errors (5xx) / leaks SQL details in messages | 4 | 2 | 8 | Medium | API contract assertions, ZAP passive | M2 / M1 | Materialised — 503 for business rejections, SQL text in error (D-03, D-04) |
| R06 | Duplicate or missing movement records on repeated/retried requests | 2 | 4 | 8 | Medium | Repeated-request API test, recovery test with DB paused | M2 | Materialised — blind retry after timeout duplicates (D-13); outage returns 202 (D-12) |
| R07 | Business-rule code too complex to test fully (`_create()` is long, many branches) | 4 | 3 | 12 | High | SonarQube complexity, CC by hand, branch coverage, mutation | M1 | |
| R08 | `POST /stockmovements` too slow under concurrent use (row locking) | 2 | 3 | 6 | Medium | k6 1 VU and 5 VU, each twice | M2 | Not materialised — official runs p95 31–36 ms, 0 % failures (limit 500 ms) |
| R09 | Session cookies / headers weak (no HttpOnly/SameSite, missing security headers) | 3 | 3 | 9 | Medium | ZAP passive + source/config review | M1 | Partly — HttpOnly+SameSite OK; no Secure flag on HTTP, no CSP, CORS `*` (D-15) |
| R10 | *Correct stock* form not usable by keyboard / screen reader | 3 | 2 | 6 | Medium | Playwright keyboard test, axe-core, Lighthouse | M2 | Keyboard OK; unlabeled fields fixed (D-07); Lighthouse 75 → 79 |
| R11 | Vulnerable third-party libraries bundled in Dolibarr | 4 | 3 | 12 | High | Dependency audit (OSV) + ZAP passive | M1 | Materialised — D-14 |

## Project risks

| ID | Risk | L | I | Score | Level | Mitigation | Owner |
|---|---|---|---|---|---|---|---|
| P01 | Environment differs between members' machines (Windows vs other OS, Docker issues) | 3 | 4 | 12 | High | Everything scripted (`setup.sh`, `seed.sh`, `reset.sh`), same pinned images, CI as reference | Both |
| P02 | Not enough time before deadline / demos | 3 | 5 | 15 | High | Weekly report vs plan with control actions; high risks tested first | Both |
| P03 | PHPUnit/Infection cannot load Dolibarr classes outside the app (globals, DB) | 3 | 4 | 12 | High | Bootstrap with test doubles for `$db`/`$conf` | M1 |
| P04 | Member cannot explain an area in the viva (AI-assisted work not understood) | 2 | 5 | 10 | Medium | Every member re-runs and explains own tests; AI-use record kept | Both |

## 5 × 5 matrix (current; * = re-scored after evidence)

| L \ I | 1 | 2 | 3 | 4 | 5 |
|---|---|---|---|---|---|
| **5** | | | | | |
| **4** | | R05 | R03, R07, R11 | | R01, R02* |
| **3** | | R10 | R09 | R04, P01, P03 | P02 |
| **2** | | | R08 | R06 | P04 |
| **1** | | | | | |

## Residual risk after testing (29 Nov 2026)

Residual = likelihood × impact that remains for the **shipped Docker build** after testing, fixes and accepted mitigations (same values as test completion report §6). Acceptable = Low, or Medium with a documented mitigation.

| ID | Before | What testing showed | Residual L × I | Level | Acceptable? |
|---|---|---|---|---|---|
| R01 | 4 × 5 = 20 | D-01 found; fixed in our patched source (PR #18, UT-29); upstream image still affected | 2 × 5 = 10 (patched) · 4 × 5 = 20 (upstream) | Medium / High | Only with the patch shipped |
| R02 | 2 × 5 = 10 | Single requests exact (100 % branch, MSI 92 %); **D-11 lost update** under concurrency (175 / 173 lost writes at 5 users) | 4 × 5 = 20 | **High** | **No — release blocker** |
| R03 | 4 × 3 = 12 | EP/BVA on every input: D-05, D-06 (no validation), D-10 (dates swapped) | 3 × 3 = 9 | Medium | Yes (documented weaknesses) |
| R04 | 3 × 4 = 12 | UI matrix 8/8 correct; API checks the wrong right (D-02) | 3 × 4 = 12 | High | No for API users; UI OK |
| R05 | 4 × 2 = 8 | D-03 (503 for client errors), D-04 (SQL text) confirmed | 4 × 2 = 8 | Medium | Yes with D-04 hardening in production |
| R06 | 2 × 4 = 8 | Recovery: no partial write, safe retry OK; blind retry duplicates (D-13); outage answers 202 (D-12) | 3 × 4 = 12 | High | Only for clients that read back before retry |
| R07 | 4 × 3 = 12 | 100 % statement + branch, MC/DC on `_create()` | 2 × 3 = 6 | Medium | Yes |
| R08 | 2 × 3 = 6 | p95 ≤ 36 ms at 1 and 5 users, 0 % failures, two comparable runs each | 1 × 3 = 3 | Low | Yes |
| R09 | 3 × 3 = 9 | HttpOnly + SameSite OK; no `Secure` on HTTP, no CSP, CORS `*` (D-15) | 3 × 3 = 9 | Medium | Yes behind HTTPS + config change |
| R10 | 3 × 2 = 6 | Keyboard path OK; critical label issue fixed (D-07); theme-wide contrast issues remain | 2 × 2 = 4 | Low | Yes |
| R11 | 4 × 3 = 12 | 55 OSV advisories; Swagger-UI critical on the API explorer (D-14) | 4 × 3 = 12 | High | No — upgrade or disable explorer |
| P01 | 3 × 4 = 12 | Scripts run on Windows (M2) and macOS (M1) and in CI | 1 × 4 = 4 | Low | Yes |
| P02 | 3 × 5 = 15 | All test activities done; only PDF / ZIP left | 2 × 5 = 10 | Medium | Yes (tracked in weekly report 2) |
| P03 | 3 × 4 = 12 | Harness loads real Dolibarr classes with a scripted DB | 1 × 4 = 4 | Low | Yes |
| P04 | 2 × 5 = 10 | Each member re-runs and explains own tests; AI-use record filled | 2 × 5 = 10 | Medium | Yes with viva drills |
