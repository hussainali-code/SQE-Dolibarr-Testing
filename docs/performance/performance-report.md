# Performance and Recovery (Member 2 — 24i-3073)

## 1. Operation and limits (set before testing)

**Operation:** `POST /api/index.php/stockmovements` — receipt of 1 unit (WF1). It is the state-changing step of both workflows (a dispatch is the same call with a negative qty) and writes three tables in one transaction (`llx_stock_mouvement`, `llx_product_stock`, `llx_product`).

| Workload | p95 limit | Unexpected failures | Data integrity |
|---|---|---|---|
| 1 simulated user | ≤ 500 ms | < 1 % | balance = sum of movement history |
| 5 simultaneous users | ≤ 500 ms | < 1 % | balance = sum of movement history |

**Why these limits:** the clerk waits for this call after pressing *Save*. 0.5 s on the server leaves room for rendering the page inside the ~1 s limit where the user's flow is not interrupted. The same limit is used at 5 users so that any slowdown caused by locking the same stock row is visible. A failed stock write is a data error, not just slowness, so fewer than 1 in 100 requests may fail. "Unexpected failure" means anything except HTTP 200 with a numeric movement id, because every request sent is valid. The integrity check was added because a fast but wrong stock balance is worse than a slow correct one (risk R02).

## 2. Method

- Script: `tests/team/performance/stock-load.js`. Runner: `tests/team/performance/k6-run.sh` (Grafana k6 OSS **v2.4.0**, Docker image `grafana/k6:2.4.0`, on the same Docker network as Dolibarr).
- Profile: ramp to N users in 10 s → **hold 60 s** → ramp down 5 s. Only requests sent during the 60 s hold are tagged `phase=steady` and used for p95 and the failure rate. Each user sends one POST and then waits 1 s (think time).
- Same starting data for every run: `setup()` creates a new product with 0 stock. Same build (Dolibarr 20.0.0 image, baseline `697bf019`) and same machine.
- Each setup is run twice: `1vu-run1`, `1vu-run2`, `5vu-run1`, `5vu-run2`. Raw output is in `build/logs/k6-<label>.txt` and `k6-<label>-summary.json`.

**Environment:** Windows 11 Pro for Workstations (10.0.26300) · Docker Desktop 29.9.2 (WSL2) · 12 CPU · 16 GB RAM · Dolibarr 20.0.0 (PHP 8.2.7, Apache 2.4.59) · MariaDB 10.11 · k6 2.4.0.

## 3. Results

*Filled in from the four official runs (raw output in `build/logs/`).*

| Run | Users | p95 (ms) | Median (ms) | Requests/s (steady) | Unexpected failures % | Lost writes | p95 ≤ 500? | Fail < 1 %? |
|---|---|---|---|---|---|---|---|---|
| 1vu-run1 | 1 | | | | | | | |
| 1vu-run2 | 1 | | | | | | | |
| 5vu-run1 | 5 | | | | | | | |
| 5vu-run2 | 5 | | | | | | | |

**Interpretation** *(to write after the runs)*: compare p95 at 1 and 5 users with the limit; check that run1 and run2 agree; explain the lost writes.

> Script validation, not part of the results: a 15 s smoke run at 5 users gave p95 ≈ 18–22 ms and 0 % failures, but the integrity check found **3 and 16 lost writes**: 110 movements were recorded but the balance was 107 / 94. This is defect **D-09**.

## 4. Concurrency finding — D-09 lost update (Critical)

`MouvementStock::_create()` (`mouvementstock.class.php:514-565`) reads `SELECT rowid, reel FROM llx_product_stock` **without** `FOR UPDATE`, then writes `UPDATE … SET reel = <old reel + qty>`. Two requests that read at the same time both write "old + 1", so one receipt disappears from the balance while its history row stays. When the stock row does not exist yet, simultaneous requests all try to `INSERT` it, and the extra ones fail with `Duplicate entry … for key` (HTTP 503).

- Reproduced by k6 (5 users) and by `tests/team/api/test_concurrency.py` (10 parallel clients × 3 rounds: 23 accepted, 23 history rows, stock 9).
- The same read-then-write pattern also makes the BR-2 check unsafe: two parallel dispatches can both see enough stock.
- **Fix:** `UPDATE … SET reel = reel + qty` (atomic), or `SELECT … FOR UPDATE` before the check, plus `INSERT … ON DUPLICATE KEY UPDATE` for the first row.

## 5. Failure-and-recovery test

Automated in `tests/team/performance/test_recovery.py`. Run it with `python -m pytest tests/team/performance -v`. The dependency that fails is the database container.

| Test | Failure injected | Persisted state after failure | Restore + retry | Final state | Result |
|---|---|---|---|---|---|
| REC-01 | DB **stopped** before the write | stock 10 (unchanged), no history row | `docker start`, wait until the API answers, retry once | stock 15, exactly 1 row with the label | **pass** |
| REC-01b | same | API answered **HTTP 202 "Accepted"** with an HTML maintenance page | – | – | xfail → **D-10** (should be 503; a 2xx misleads clients into thinking the write may have worked) |
| REC-02 | DB **paused** during the write (client times out after 5 s) | write **committed later**, after unpause (1 row, stock 15) | read back first; retry only if nothing was written | stock 15, 1 row | **pass** (safe client) |
| REC-02b | same, naive client retries blindly | – | blind retry | 2 rows, stock 20 | xfail → **D-11** (no idempotency key, so a duplicate on retry) |

**Conclusion:** Dolibarr never leaves a half-written movement: each write is all or nothing in one transaction. However, a client cannot tell from the answer whether the write happened, because of the 202 on outage and the late commit after a timeout. The API has no idempotency key, so clients must read back before retrying.
