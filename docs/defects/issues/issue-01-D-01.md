**Defect:** D-01 · **Severity:** Critical · **Priority:** P1 · **Status:** Closed — fixed in our patched baseline (PR #18); upstream Dolibarr still affected
**Workflow:** WF2 Dispatch · **Tests:** AT-07 (`test_AT07_disallowed_empty_never_stocked_to_negative`, `test_AT07_disallowed_emptied_to_negative`), E2E-UC2-E2, UT-29 · **Risk:** R01 · **Pareto category:** Code logic

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. `POST /stockmovements {"product_id":P,"warehouse_id":1,"qty":18}` → 200 (balance 18)
2. `POST /stockmovements {… "qty":-18}` → 200 (balance 0)
3. `POST /stockmovements {… "qty":-1}`

**Expected:** Rejected with "not enough stock"; balance stays 0.
**Actual:** HTTP 200; the balance becomes **−1**. The same happens for a product that was never stocked in the warehouse.
**Evidence:** pytest XFAIL D-01 (AT-07), Playwright E2E-UC2-E2 (`test.fail`), unit test UT-29 (M1).

### Root cause (5 Whys)
1. The "not enough stock" check in `MouvementStock::_create()` did not run.
2. It is guarded by `isset($product->stock_warehouse[$entrepot_id])` (`mouvementstock.class.php:449`).
3. `load_stock()` only loads warehouses with a non-zero stock row; at 0 (or never stocked) there is no row.
4. A missing row was not treated as "stock = 0" — only the "row too small" case was handled.
5. No upstream test covers the boundary at 0 (dispatch from an empty warehouse).

**Fishbone category:** Code (wrong condition) · Test (boundary 0 not tested) · Requirement ("no row" not specified)
**Corrective action:** Treat a missing row as 0 (`empty(...->real) || ...->real < abs($qty)`); done in `patches/` via PR #18.
**Preventive action:** Keep the disallowed-transition tests (AT-07, UT-29) in CI; every BVA includes the value 0.

**Triage decision:** Fix (in our baseline) · report upstream

Full write-up: `docs/defects/defect-log.md` (D-01).
