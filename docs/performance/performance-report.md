# Performance and Recovery (Member 2 — 24i-3073)

## 1. Operation and limits (set before testing)

**Operation:** `POST /api/index.php/stockmovements` — receipt of 1 unit (WF1). It is the state-changing step of both workflows (a dispatch is the same call with a negative qty) and writes three tables in one transaction (`llx_stock_mouvement`, `llx_product_stock`, `llx_product`).

| Workload | p95 limit | Unexpected failures | Data integrity |
|---|---|---|---|
| 1 simulated user | ≤ 500 ms | < 1 % | Balance = sum of movement history |
| 5 simultaneous users | ≤ 500 ms | < 1 % | Balance = sum of movement history |

**Why these limits:** The clerk waits for this call after pressing *Save*. A response time of 0.5 seconds on the server leaves room for rendering the page within the approximately 1-second limit where the user's flow is not interrupted. The same limit is used at 5 users so that any slowdown caused by locking the same stock row is visible. A failed stock write is a data error, not just slowness, so fewer than 1 in 100 requests may fail. "Unexpected failure" means anything except HTTP 200 with a numeric movement ID, because every request sent is valid. The integrity check was added because a fast but incorrect stock balance is worse than a slow, correct one (risk R02).

## 2. Method

- **Script:** `tests/team/performance/stock-load.js`.
- **Runner:** `tests/team/performance/k6-run.sh` (Grafana k6 OSS **v2.4.0**, Docker image `grafana/k6:2.4.0`, on the same Docker network as Dolibarr).
- **Profile:** Ramp up to N users in 10 seconds → **hold for 60 seconds** → ramp down over 5 seconds. Only requests sent during the 60-second hold are tagged `phase=steady` and used for p95 and the failure rate. Each user sends one POST and then waits 1 second (think time).
- **Same starting data for every run:** `setup()` creates a new product with 0 stock. The same build (Dolibarr 20.0.0 image, baseline `697bf019`) and the same machine were used.
- **Runs:** Each workload was executed twice: `1vu-run1`, `1vu-run2`, `5vu-run1`, and `5vu-run2`.
- **Raw output:** committed in [`docs/evidence/m2/k6/`](../evidence/m2/k6/) (`k6-<label>.txt` console output and `k6-<label>-summary.json`); runs made on 27 Nov 2026, 18:10–18:20.

**Environment:** Windows 11 Pro for Workstations (10.0.26300) · Docker Desktop 29.9.2 (WSL2) · 12 CPU · 16 GB RAM · Dolibarr 20.0.0 (PHP 8.2.7, Apache 2.4.59) · MariaDB 10.11 · k6 2.4.0.

## 3. Results

*Filled in from the four official runs (raw output in `build/logs/`).*

| Run | Users | p95 (ms) | Median (ms) | Requests/s (steady) | Unexpected failures % | Lost writes | p95 ≤ 500? | Fail < 1 %? |
|---|---:|---:|---:|---:|---:|---:|---|---|
| 1vu-run1 | 1 | 35.6 | 24.6 | 0.98 | 0 | 0 | Pass | Pass |
| 1vu-run2 | 1 | 31.0 | 23.0 | 0.98 | 0 | 0 | Pass | Pass |
| 5vu-run1 | 5 | 34.7 | 26.7 | 4.92 | 0 | 175 | Pass | Pass |
| 5vu-run2 | 5 | 33.6 | 24.5 | 4.92 | 0 | 173 | Pass | Pass |

**Interpretation:** Both 1-user runs passed the response-time, failure-rate, and data-integrity checks. Their p95 response times were 35.6 ms and 31.0 ms, with zero unexpected failures and zero lost writes.

At 5 users, response times remained below the 500 ms limit, and unexpected failures remained at 0%. However, the integrity check detected 175 and 173 lost writes in the two runs. This shows that concurrent stock updates can cause lost updates even when requests appear successful. Both 5-user runs therefore failed the overall performance test because of data-integrity problems.

Although all four runs passed the individual response-time and unexpected-failure limits, the 5-user runs failed the overall integrity requirement because of lost writes.

> **Script validation (not part of the official results):** A 15-second smoke run at 5 users gave p95 ≈ 18–22 ms and 0% failures, but the integrity check found **3 and 16 lost writes**: 110 movements were recorded, but the balance was 107 / 94. This is defect **D-11**.

## 4. Concurrency finding — D-11 lost update (Critical)

`MouvementStock::_create()` (`mouvementstock.class.php:514-565`) reads `SELECT rowid, reel FROM llx_product_stock` **without** `FOR UPDATE`, then writes `UPDATE ... SET reel = <old reel + qty>`. Two requests that read at the same time can both write "old + 1", so one receipt disappears from the balance while its history row stays.

When the stock row does not exist yet, simultaneous requests can all try to `INSERT` it. The extra inserts can fail with `Duplicate entry ... for key` (HTTP 503).

- **Reproduced by k6:** Both 5-user runs recorded 330 movement-history rows, but the final stock balance was only 155 and 157, resulting in 175 and 173 lost writes.
- **Also reproduced by:** `tests/team/api/test_concurrency.py` (10 parallel clients × 3 rounds: 23 accepted, 23 history rows, stock 9).
- The same read-then-write pattern also makes the BR-2 check unsafe: two parallel dispatches can both see enough stock and proceed.
- **Suggested fix:** Use `UPDATE ... SET reel = reel + qty` (atomic), or `SELECT ... FOR UPDATE` before the check, plus `INSERT ... ON DUPLICATE KEY UPDATE` for the first stock row.

## 5. Failure-and-recovery test

Automated in `tests/team/performance/test_recovery.py`. Run it with:

```bash
python -m pytest tests/team/performance -v -s
```

The dependency that fails is the database container.

| Test | Failure injected | Persisted state after failure | Restore + retry | Final state | Result |
|---|---|---|---|---|---|
| REC-01 | DB stopped before the write | Stock 30 (unchanged), no history row | `docker start`, wait until the API answers, retry once | Stock 35, exactly 1 row with the label | **Pass** |
| REC-01b | Same | API answered **HTTP 202 "Accepted"** with an HTML maintenance page | — | — | XFAIL → **D-12** (should be 503; a 2xx response misleads clients into thinking the write may have worked) |
| REC-02 | DB paused during the write (client times out after 5 seconds) | Write committed later, after unpause (1 row, stock 35) | Read back first; retry only if nothing was written | Stock 35, 1 row | **Pass** (safe client) |
| REC-02b | Same | — | Blind retry | 2 rows, stock 40 | XFAIL → **D-13** (no idempotency key, so a duplicate can occur on retry) |

**Recovery test result:** 2 passed, 2 expected failures (XFAIL).

**Conclusion:** Dolibarr uses a database transaction for the stock movement, which protects against partial writes across the affected tables. However, a client cannot always tell from the API response whether a write happened. During a database outage, the API returns HTTP 202 instead of 503. Also, a write can commit after the client has timed out. Since the API does not provide an idempotency key, a blind retry can create a duplicate stock movement. A safer client should read back the movement state before retrying.

Overall, the application performs well in response time and unexpected request failures under both workloads. However, the 5-user tests reveal a serious concurrency problem that causes lost stock updates. The recovery tests also identify problems with outage responses and duplicate requests. These issues should be addressed before the stock movement API is considered reliable under concurrent use and failure conditions.

## Screenshots (k6 runs and recovery)

Taken by 24i-3073; full index: [docs/evidence/m2/screenshots](../evidence/m2/screenshots/README.md).

**16 — k6 1 VU run 1**

![k6 1 VU run 1](../evidence/m2/screenshots/16-k6-1vu-run1.png)

**17 — k6 1 VU run 2**

![k6 1 VU run 2](../evidence/m2/screenshots/17-k6-1vu-run2.png)

**18 — k6 5 VU run 1 (lost writes detected, D-11)**

![k6 5 VU run 1 (lost writes detected, D-11)](../evidence/m2/screenshots/18-k6-5vu-run1.png)

**19 — k6 5 VU run 2 (lost writes detected, D-11)**

![k6 5 VU run 2 (lost writes detected, D-11)](../evidence/m2/screenshots/19-k6-5vu-run2.png)

**20 — Failure-and-recovery tests: 2 passed, 2 xfailed (D-12, D-13)**

![Failure-and-recovery tests: 2 passed, 2 xfailed (D-12, D-13)](../evidence/m2/screenshots/20-recovery-tests.png)
