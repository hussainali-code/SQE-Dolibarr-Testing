**Defect:** D-11 · **Severity:** Critical · **Priority:** P1 · **Status:** Open
**Workflow:** WF1 + WF2 · **Tests:** k6 `lost_writes` threshold (5vu-run1/run2), AT-10 `test_concurrency.py` · **Risk:** R02, R06 · **Pareto category:** Code logic (concurrency)

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. New product; 10 clients send `POST /stockmovements {… "qty":1}` at the same moment, 3 times
2. Compare balance, number of accepted requests and the sum of the movement history
3. Or: `VUS=5 LABEL=5vu-run1 bash tests/team/performance/k6-run.sh`

**Expected:** Balance = accepted requests = sum of history.
**Actual:** AT-10: 23 accepted, 23 history rows, **balance 9**; some first requests fail with `Duplicate entry … for key` (503). k6 5 users: 330 history rows but balance 155 / 157 → **175 and 173 lost writes**.
**Evidence:** `docs/evidence/m2/k6/k6-5vu-run1.txt`, `k6-5vu-run2.txt`; pytest XFAIL AT-10.

### Root cause (5 Whys)
1. Some updates write a stale balance.
2. `_create()` reads `reel` with a plain `SELECT` (line 514) and writes `SET reel = <old> + qty` (line 565).
3. Without `FOR UPDATE` two transactions read the same snapshot (REPEATABLE READ).
4. Each request succeeds alone, so the error is invisible to single users.
5. Upstream tests are single-user; no integrity check after load.

**Fishbone category:** Code (non-atomic update) · Test (no concurrency tests) · Environment (multi-user use)
**Corrective action:** `UPDATE … SET reel = reel + qty` and `INSERT … ON DUPLICATE KEY UPDATE`, or `SELECT … FOR UPDATE`.
**Preventive action:** k6 integrity threshold `lost_writes == 0` and AT-10 kept in the suite.

**Triage decision:** Defer (upstream) — fix proposed; blocks release (HOLD)

Full write-up: `docs/defects/defect-log.md` (D-11).
