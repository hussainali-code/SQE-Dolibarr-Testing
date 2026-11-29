# Defect Log

Every defect is also raised as a **GitHub Issue** on this repo (column *Issue*) with labels `severity:*`, `priority:*`, `area:*`.
Lifecycle: Open → Triaged → (Fixed → Verified → Closed) or Deferred / Won't fix. Dolibarr is upstream code, so for defects in Dolibarr itself the usual triage is **Defer + report upstream**; the tests stay `xfail(strict=True)` so a fix is noticed.

Environment for all: Dolibarr 20.0.0 Docker image, baseline `697bf019`, MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`.

| ID | Title | Severity | Priority | Category (Pareto) | Found by | Risk | Status | Triage | Issue |
|---|---|---|---|---|---|---|---|---|---|
| D-01 | Negative-stock rule bypassed when product has no stock row in the warehouse | Critical | P1 | Code logic | AT-07, AT-GEN qty min-1 | R01 | Fixed in baseline (patch) | Fixed locally by our patch PR (`patches/`); upstream still affected | #1 |
| D-02 | API create-movement checks the warehouse right (1002) instead of the movement right (1005) | Major | P2 | Permissions | AT-23 | R04 | Open | Defer (upstream) | #2 |
| D-03 | Client errors (qty 0, unknown product/warehouse, over-dispatch, long label) return HTTP 503 | Major | P2 | API contract | AT-04b, AT-GEN | R05 | Open | Defer (upstream) | #3 |
| D-04 | Raw SQL error text returned to API clients | Major | P2 | Security / info disclosure | AT-GEN warehouse_id, movementlabel | R05, R09 | Open | Defer (upstream) | #4 |
| D-05 | qty range, whole units and `type` enum are not validated | Minor | P3 | Input validation | AT-GEN qty, type | R03 | Open | Won't fix in Dolibarr (team limit A1/A4 is ours) — document | #5 |
| D-06 | List/read query parameters out of range are not rejected | Trivial | P4 | Input validation | AT-GEN limit, page, sortorder, includestockdata | R03 | Open | Won't fix — no harm found | #6 |
| D-07 | Correct-stock form inputs have no labels (axe `label`, critical) | Major | P2 | UI / accessibility | AXE-01 | R10 | Fixed in our build (`a11y-fix.sh`), verified by AXE-01 after | Fix | #7 |
| D-08 | BR-2 error message does not say how many units are available | Minor | P3 | UI / usability | E2E-UC2-E1 | R10 | Open | Defer | #8 |
| D-11 | Lost update: concurrent movements overwrite the stock balance; first concurrent receipts fail with duplicate key | Critical | P1 | Code logic (concurrency) | k6 integrity check, AT-10 | R02, R06 | Open | Defer (upstream) — fix proposed | #9 |
| D-12 | DB outage answered with HTTP 202 + HTML page instead of 503 | Major | P2 | API contract | REC-01b | R05, R06 | Open | Defer (upstream) | #10 |
| D-13 | No idempotency: retry after a timeout duplicates the movement | Major | P2 | API contract | REC-02b | R06 | Open | Won't fix upstream — clients must read back (documented) | #11 |
| D-14 | Vulnerable bundled libraries (Swagger-UI 2.2.10, TCPDF 6.3.2, PhpSpreadsheet 1.12.0) and PHP 8.2.7 | Major | P2 | Security / dependencies | dependency audit, ZAP | R11 | Open | Defer (upstream) | #12 |
| D-15 | API sends `Access-Control-Allow-Origin: *`; no CSP; version headers exposed | Minor | P3 | Security / configuration | ZAP passive | R09 | Open | Defer (config change in production) | #13 |
| D-09 | `Product::correct_stock()` (UI *Correct stock*) reports success when no movement was recorded | Minor | P3 | Code logic | UT-106 (M1) | R02 | Open | Defer (upstream) | #14 |
| D-10 | API `POST /stockmovements` stores eat-by (`dlc`) and sell-by (`dluo`) dates swapped vs its documented contract | Major | P2 | API contract | UT-164 (M1) | R03 | Open | Defer (upstream) | #15 |

---

## D-01 — Negative-stock rule bypassed when there is no stock row

**Severity:** Critical · **Priority:** P1 · **Workflow:** WF2 Dispatch · **Tests:** `test_AT07_disallowed_empty_never_stocked_to_negative`, `test_AT07_disallowed_emptied_to_negative`

**Steps to reproduce**
1. Negative stock disabled (`STOCK_ALLOW_NEGATIVE_TRANSFER = 0`, done by `setup.sh`).
2. `POST /stockmovements {"product_id":P,"warehouse_id":1,"qty":18}` → 200 (balance 18).
3. `POST … "qty":-18` → 200 (balance 0).
4. `POST … "qty":-1`.

**Expected:** rejected ("not enough stock"), balance stays 0.
**Actual:** HTTP 200, balance becomes **−1**. Same for a product that was never stocked in the warehouse.
**Evidence:** pytest output (`XFAIL … D-01`), probe on 2026-11-27: `dispatch -1 from zero: 200 … stock_reel= -1`.

**Root cause (5 Whys)**
1. Why was the dispatch accepted? The "not enough stock" check in `MouvementStock::_create()` did not run.
2. Why did it not run? The check is `if (isset($product->stock_warehouse[$entrepot_id]) && (… real < abs($qty)))` (`mouvementstock.class.php:449`) — it only runs when a stock row exists for that warehouse.
3. Why is there no stock row at 0? `Product::load_stock()` only loads warehouses with a non-zero stock row, and a product never received in the warehouse has no row at all.
4. Why was the missing row not treated as "stock = 0"? The condition was written for the "row exists but is too small" case; the "no row" case was not considered.
5. Why was it not caught upstream? No upstream test covers a dispatch from an empty/never-stocked warehouse (boundary at 0).

**Fishbone:** Code (wrong condition) · Test (missing boundary test at 0) · Requirement (rule not stated for "no row") · Environment (—).
**Corrective action:** treat a missing row as 0: `if (empty($product->stock_warehouse[$entrepot_id]->real) || $product->stock_warehouse[$entrepot_id]->real < abs($qty))`.
**Preventive action:** keep AT-07 state-transition tests (disallowed transition from EMPTY) in CI; add unit test for the "no row" branch (M1); BVA on every business boundary includes the value 0.

## D-02 — API checks the wrong permission for creating a movement

**Severity:** Major · **Priority:** P2 · **Tests:** `test_AT23_clerk_can_create_movement`

**Steps:** log in to API as `operator` (rights 31, 1001, 1004, 1005) → `POST /stockmovements {"product_id":1,"warehouse_id":1,"qty":1}`.
**Expected:** 200 — the user has *Create/modify stock movements* (1005), and the UI (`product/stock/product.php:121`) allows the same user to correct stock.
**Actual:** `403 Forbidden`, source `api_stockmovements.class.php:179`.

**Root cause (5 Whys)**
1. Why 403? `post()` checks `hasRight('stock', 'creer')`.
2. Why is that wrong? `stock->creer` is right 1002 *Create/Modify stocks* (warehouses); movements are `stock->mouvement->creer` (1005).
3. Why does the UI work? The UI uses `hasRight('stock','mouvement','creer')`; API and UI were written separately.
4. Why not noticed? Admin users have every right, so the mismatch is invisible when testing only as admin.
5. Why only admin? No role-based API tests upstream.

**Fishbone:** Code (wrong right key) · Requirement (right not specified for API) · Test (admin-only testing).
**Corrective:** check `hasRight('stock', 'mouvement', 'creer')` in `post()` (and `lire` → `mouvement->lire` in `index()`).
**Preventive:** access-matrix tests for every role on API and UI (AT-20…26 + Playwright).
**Security note:** the reverse is also true — a user with only 1002 (edit warehouses) can create movements through the API although the UI forbids it (privilege mismatch).

## D-03 — Client errors are answered with HTTP 503

**Severity:** Major · **Priority:** P2 · **Tests:** `test_AT04b_*`, AT-GEN `qty.*excluded*`, `*.invalid-does-not-exist`, `movementlabel.*too-long*`, `warehouse_id.BVA.min+1`
**Expected (A2):** 400 / 404 / 409. **Actual:** `503 Service Unavailable` for qty 0, unknown product, unknown warehouse, over-dispatch and too-long label.
**Impact:** clients and load balancers treat 503 as "server down, retry later" → automatic retries of a request that can never succeed; monitoring shows false outages; k6 "unexpected failure" counts are polluted.
**Root cause:** `post()` throws `RestException(503, …)` for every failure of `_create()` without looking at the reason (`api_stockmovements.class.php:183, 205`).
**Corrective:** map `_create()` return codes: −8 → 409, product/warehouse not found → 404, validation → 400. **Preventive:** contract assertions on status codes in API tests.

## D-04 — Raw SQL error text returned to the client

**Severity:** Major · **Priority:** P2 · **Category:** Security (information disclosure, OWASP A05) · **Tests:** AT-GEN `warehouse_id.EP.invalid-does-not-exist`, `movementlabel.*`
**Evidence:**
- `warehouse_id: 999999` → `Cannot add or update a child row: a foreign key constraint fails (`dolibarr`.`llx_product_stock`, CONSTRAINT `fk_entrepot_entrepot_rowid` …)`
- `movementlabel` of 256 chars → `Data too long for column 'label' at row 1`

**Impact:** reveals database name, table names, constraint names and column sizes to any API user.
**Root cause:** the DB error from `$this->db->lasterror()` is copied into `$this->error` and the API puts it in the response. Warehouse existence and label length are never checked before the INSERT.
**Corrective:** validate warehouse existence and label length first; return a generic message and log details server-side. **Preventive:** ZAP passive + API tests assert error bodies contain no SQL keywords.

## D-05 — qty range, whole units and type enum not validated

**Severity:** Minor · **Priority:** P3 · **Evidence:** `qty: 1000000`, `qty: 1.5` (cable, a unit product), `type: 4`, `type: -1` all return 200.
**Root cause:** Restler annotations only give `{@type int}` for `type` and `float` for `qty` — no `{@min}`, `{@max}`, `{@choice}`.
**Note:** the 999 999 limit and whole units are team assumptions (A1, A4). Triage: Won't fix upstream; documented as an endpoint weakness.

## D-06 — Query parameters not range-checked

**Severity:** Trivial · **Priority:** P4 · **Evidence:** `limit=-9`, `limit=510`, `page=-1`, `sortorder=INVALID`, `includestockdata=2` → 200; `GET /products/-9` → 404 instead of 400.
**Impact:** none found (Dolibarr sanitises `sortorder` before SQL). Triage: Won't fix.

---

## D-07 — Correct-stock form fields have no labels

**Severity:** Major (WCAG 2.1 A, 1.3.1 / 4.1.2; axe impact *critical*) · **Test:** `AXE-01` · **Evidence:** `build/logs/axe-correct-stock-form-before.json` — `#nbpiece`, `#unitprice`, `input[name=label]`, `#inventorycode`.
**Root cause:** `stockcorrection.tpl.php` prints captions in a separate `<td>` without `<label for>`; Dolibarr templates rely on visual table layout.
**Corrective:** `tests/team/accessibility/a11y-fix.sh` adds `<label for>` (diff in `stockcorrection-labels.diff`). After: 0 critical, UC tests unchanged.
**Preventive:** AXE-01 in CI fails on any critical axe violation (EC-6).

## D-11 — Lost update under concurrent stock movements

**Severity:** Critical · **Priority:** P1 · **Tests:** k6 `lost_writes` threshold, `test_AT10_concurrent_receipts_keep_balance_consistent`
**Steps:** 10 clients send `POST /stockmovements {"qty":1}` for the same product and warehouse at the same moment, 3 times.
**Expected:** balance = number of accepted requests = sum of history. **Actual:** 23 accepted, 23 history rows, **balance 9**. Some first requests fail with `Duplicate entry '313-1' for key` (503).
**Root cause (5 Whys)**
1. Why is the balance lower than the history? Some `UPDATE`s wrote a stale value.
2. Why stale? `_create()` reads `reel` with a plain `SELECT` (line 514) and writes `SET reel = <old> + qty` (line 565): read-modify-write.
3. Why do two requests read the same value? MariaDB's REPEATABLE READ gives each transaction a snapshot; without `FOR UPDATE` the row is not locked.
4. Why does nobody notice? Each request succeeds alone; the error only shows with parallel writers.
5. Why not tested? Upstream tests are single-user; no load or integrity check.
**Fishbone:** Code (non-atomic update) · Test (no concurrency tests) · Environment (multi-user use).
**Corrective:** `UPDATE llx_product_stock SET reel = reel + qty …` and `INSERT … ON DUPLICATE KEY UPDATE`; or `SELECT … FOR UPDATE`.
**Preventive:** keep the k6 integrity threshold (`lost_writes == 0`) and AT-10 in the test suite.

## D-12 / D-13 — Outage and retry behaviour

D-12: with the DB stopped the API returns **202** and an HTML maintenance page (REC-01b). Cause: `dol_print_error()` sets `http_response_code(202)` on purpose (`core/lib/functions.lib.php:5931`). D-13: with the DB frozen the client times out, the write commits later, and a blind retry creates a second movement (REC-02b). Corrective: return 503 with JSON on DB failure; accept an idempotency key (e.g. `movementcode`) and reject duplicates. Details: `docs/performance/performance-report.md`.

## D-14 / D-15 — Security findings

See `docs/security/security-report.md` §3–§6.

## Finding summary — root cause, severity, risk and fix (all 15)

One line per finding, grouped by testing activity, linked to the [risk register](../risk-register/risk-register.md).
Full write-ups are in the sections above, in [defects-found-by-unit-tests.md](defects-found-by-unit-tests.md) (D-01, D-09,
D-10), the [security report](../security/security-report.md) (D-14, D-15), the
[performance report](../performance/performance-report.md) (D-11 to D-13) and the issue bodies in [issues/](issues/).

| Activity | ID | Severity | Risk | Root cause | Fix (corrective · preventive) |
|---|---|---|---|---|---|
| API | D-01 | Critical | R01 | "not enough stock" check guarded by `isset($product->stock_warehouse[$id])` (`mouvementstock.class.php:449`); no stock row → check skipped | treat a missing row as 0 (our patch, PR #18) · AT-07 and UT-29 in CI, BVA always includes 0 |
| API | D-02 | Major | R04 | `post()` checks right 1002 (`stock->creer`) instead of 1005 (`stock->mouvement->creer`) used by the UI | check `stock->mouvement->creer` · role-based API + UI access tests (AT-20…26, ACC-01…08) |
| API | D-03 | Major | R05 | `post()` throws `RestException(503)` for every `_create()` failure without looking at the reason | map return codes to 400 / 404 / 409 · status-code assertions in API tests |
| API / security | D-04 | Major | R05, R09 | DB error text (`lasterror()`) copied into the response; warehouse and label length not checked before INSERT | validate first, generic message, log details server-side · tests assert no SQL text in error bodies |
| API | D-05 | Minor | R03 | Restler annotations give only `int` / `float`, no `{@min}`, `{@max}`, `{@choice}` | add range / enum annotations · generator BVA on every constrained input |
| API | D-06 | Trivial | R03 | query parameters not range-checked (no harm found) | won't fix · documented |
| API | D-10 | Major | R03 | `dlc` / `dluo` assigned to the wrong variables (`api_stockmovements.class.php:195-196`) | swap the assignments · UT-164 reads back both dates |
| Unit (UI path) | D-09 | Minor | R02 | `correct_stock()` treats `_create() >= 0` as success, but 0 means nothing was recorded (`product.class.php:5729`) | `if ($result > 0)` · UT-106 |
| Accessibility | D-07 | Major | R10 | `stockcorrection.tpl.php` prints captions in a separate `<td>` without `<label for>` | `a11y-fix.sh` adds labels (verified by axe + Lighthouse before/after) · AXE-01 in CI |
| Usability | D-08 | Minor | R10 | lang key `qtyToTranferIsNotEnough` has no placeholder for the available quantity | show the available quantity · task tests check message content |
| Performance | D-11 | Critical | R02, R06 | read-modify-write of `reel` without row lock (`mouvementstock.class.php:514, 565`) | atomic `SET reel = reel + qty` or `SELECT … FOR UPDATE` · k6 `lost_writes == 0`, AT-10 |
| Recovery | D-12 | Major | R05, R06 | `dol_print_error()` sets HTTP 202 on DB failure (`functions.lib.php:5931`) | return 503 + JSON · REC-01b |
| Recovery | D-13 | Major | R06 | no idempotency key, so a blind retry after a timeout writes twice | accept and enforce an idempotency key · REC-02b; clients read back before retrying |
| Security | D-14 | Major | R11 | old libraries vendored in `htdocs/includes` with no lock file or update automation | upgrade (Swagger-UI ≥ 4.1.3, TCPDF ≥ 6.8.0, …) or disable the API explorer · dependency audit in the pipeline |
| Security | D-15 | Minor | R09 | CORS `*` hard-coded (`api/index.php:76-80`); CSP empty by default; version headers on | origin allow-list, set CSP, `expose_php=Off` · ZAP passive scan each release |

## Pareto analysis (final, 15 defects)

Categories merged so each defect counts once (M1's and M2's sub-categories folded together).

| Category | Defects | Count | % | Cumulative % |
|---|---|---|---|---|
| API contract | D-03, D-10, D-12, D-13 | 4 | 26.7 | 26.7 |
| Code logic | D-01, D-09, D-11 | 3 | 20.0 | 46.7 |
| Security | D-04, D-14, D-15 | 3 | 20.0 | 66.7 |
| Input validation | D-05, D-06 | 2 | 13.3 | **80.0** |
| UI / accessibility & usability | D-07, D-08 | 2 | 13.3 | 93.3 |
| Permissions | D-02 | 1 | 6.7 | 100.0 |

![Pareto chart of defects by category](img/pareto.svg)

**Reading:** four categories (API contract, code logic, security, input validation) hold 80 % of the defects; all four sit
on the API / business-rule layer behind `POST /stockmovements`. Severity changes the priority inside that 80 %: both
Critical defects are *code logic* (D-01 negative stock, D-11 lost update), so code logic is fixed first even though API
contract has the most defects. Preventive action for the biggest group: a contract test per status code and an
explicit validation layer in the API: D-03, D-05 and D-06 share one root cause — the API passes raw input to `_create()`
and maps every failure to 503 — and D-10 / D-12 show that the documented contract was never checked against the code.

---|---|---|
| Input validation | 2 (D-05, D-06) | |
| API contract | 3 (D-03, D-12, D-13) | |
| Security | 3 (D-04, D-14, D-15) | |
| Code logic | 2 (D-01, D-11) | |
| Permissions | 1 (D-02) | |
| UI / accessibility & usability | 2 (D-07, D-08) | |
| Code logic (M1) | +1 (D-09) | |
| API contract (M1) | +1 (D-10) | |

*Add M1's unit/static-analysis defects and M2's E2E/accessibility/security/performance defects here, then re-sort and draw the bar chart.*

---

## D-09, D-10 — found by the unit tests (M1)

Full description, reproduction steps, root cause and fix: [defects-found-by-unit-tests.md](defects-found-by-unit-tests.md).
The unit tests also confirm D-01 (UT-29, UT-27), D-02 (UT-172) and D-03 (UT-112, UT-120) at code level.

## Screenshot: issue body on GitHub (M2)

Taken by 24i-3073; full index: [docs/evidence/m2/screenshots](../evidence/m2/screenshots/README.md).

**25 — GitHub issue #9 (D-11) with steps, expected/actual and 5 Whys**

![GitHub issue #9 (D-11) with steps, expected/actual and 5 Whys](../evidence/m2/screenshots/25-issue-9-D-11-body.png)
