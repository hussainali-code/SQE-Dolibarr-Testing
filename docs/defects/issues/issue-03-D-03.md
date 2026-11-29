**Defect:** D-03 · **Severity:** Major · **Priority:** P2 · **Status:** Open
**Workflow:** WF1 + WF2 · **Tests:** AT-04b, AT-GEN `qty.*excluded*`, `*.invalid-does-not-exist` · **Risk:** R05 · **Pareto category:** API contract

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. `POST /stockmovements {… "qty":0}`
2. `POST /stockmovements {"product_id":999999,"warehouse_id":1,"qty":5}`
3. With balance 18: `POST /stockmovements {… "qty":-19}`

**Expected:** Client errors: 400 (qty 0), 404 (unknown product), 409 (not enough stock).
**Actual:** All three return **503 Service Unavailable**.
**Evidence:** pytest XFAIL AT-04b and the AT-GEN cases listed above (D-03 reason).

### Root cause (5 Whys)
1. Clients see 503 for their own mistakes.
2. `post()` throws `RestException(503, …)` for qty 0 (line 183) and for every failure of `_create()` (line 205).
3. The return code of `_create()` (−8 not enough stock, 0 unknown product, …) is not mapped to an HTTP status.
4. The API layer was written as a thin wrapper without an error contract.
5. No contract tests on status codes upstream.

**Fishbone category:** Code (no error mapping) · Requirement (no API error contract)
**Corrective action:** Map `_create()` results: −8 → 409, not found → 404, validation → 400.
**Preventive action:** Contract assertions on status codes in the API tests (AT-GEN expected_status).

**Triage decision:** Defer (upstream)

Full write-up: `docs/defects/defect-log.md` (D-03).
