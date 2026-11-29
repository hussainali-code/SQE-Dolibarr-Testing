**Defect:** D-06 · **Severity:** Trivial · **Priority:** P4 · **Status:** Open
**Workflow:** Both (history read-back) · **Tests:** AT-GEN `listStockMovements.*`, `getProduct.*` · **Risk:** R03 · **Pareto category:** Input validation

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. `GET /stockmovements?limit=-9`, `?limit=510`, `?page=-1`, `?sortorder=INVALID`
2. `GET /products/1?includestockdata=2`
3. `GET /products/-9`

**Expected:** 400 for parameters outside the spec.
**Actual:** 200 for all list/query cases; 404 (not 400) for id −9.
**Evidence:** pytest XFAIL (D-06 reason).

### Root cause (5 Whys)
1. Out-of-range parameters are silently accepted.
2. Restler annotations have no ranges for these parameters.
3. Dolibarr sanitises `sortorder` before SQL, so no harm results.

**Fishbone category:** Code (missing validation)
**Corrective action:** Add range annotations.
**Preventive action:** Generated BVA on query parameters.

**Triage decision:** Won't fix — no harm found

Full write-up: `docs/defects/defect-log.md` (D-06).
