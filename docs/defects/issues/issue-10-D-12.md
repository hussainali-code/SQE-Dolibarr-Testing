**Defect:** D-12 · **Severity:** Major · **Priority:** P2 · **Status:** Open
**Workflow:** WF1 · **Tests:** REC-01b (`test_recovery.py`) · **Risk:** R05, R06 · **Pareto category:** API contract

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. `docker stop sqe_dolibarr_db`
2. `POST /stockmovements {… "qty":5}`
3. `docker start sqe_dolibarr_db`

**Expected:** 503 with a JSON error (service unavailable).
**Actual:** **202 Accepted** with an HTML maintenance page; nothing written.
**Evidence:** pytest XFAIL REC-01b; REC-01 prints `During outage: HTTP 202`.

### Root cause (5 Whys)
1. A 2xx tells clients the request may have succeeded.
2. When the DB connection fails, Dolibarr prints its generic error page with `dol_print_error()`.
3. `dol_print_error()` deliberately sets `http_response_code(202)` (`core/lib/functions.lib.php:5931`; comment: 500 would hide the message from command-line tools).
4. The REST entry point does not handle a missing DB connection itself, so the API inherits that page and status.

**Fishbone category:** Code (error page status) · Requirement (no outage contract)
**Corrective action:** Return 503 + JSON when the DB is unavailable.
**Preventive action:** Recovery tests in CI (`api-tests` job).

**Triage decision:** Defer (upstream)

Full write-up: `docs/defects/defect-log.md` (D-12).
