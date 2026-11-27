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
| R08 | `POST /stockmovements` too slow under concurrent use (row locking) | 2 | 3 | 6 | Medium | k6 1 VU and 5 VU, each twice | M2 | Smoke: p95 ≈ 20 ms; official runs pending |
| R09 | Session cookies / headers weak (no HttpOnly/SameSite, missing security headers) | 3 | 3 | 9 | Medium | ZAP passive + source/config review | M1 | Partly — HttpOnly+SameSite OK; no Secure flag on HTTP, no CSP, CORS `*` (D-15) |
| R10 | *Correct stock* form not usable by keyboard / screen reader | 3 | 2 | 6 | Medium | Playwright keyboard test, axe-core, Lighthouse | M2 | Keyboard OK; unlabeled fields fixed (D-07) |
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
