**Defect:** D-02 · **Severity:** Major · **Priority:** P2 · **Status:** Open
**Workflow:** WF1 + WF2 · **Tests:** AT-23 (xfail), ACC-02 (UI allows the same action) · **Risk:** R04 · **Pareto category:** Permissions

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. Use the API key of `operator` (rights 31, 1001, 1004, 1005 — *Create/modify stock movements*)
2. `POST /stockmovements {"product_id":1,"warehouse_id":1,"qty":1}`
3. Log in as `operator` in the UI → product → Stock → *Correct stock* → Add 2 → Save

**Expected:** Both allowed: the user has right 1005, and the UI uses exactly that right.
**Actual:** API: **403 Forbidden** (`api_stockmovements.class.php:179`). UI: allowed. The same user gets two different decisions.
**Evidence:** pytest XFAIL AT-23; Playwright ACC-02 (stock read back = 2).

### Root cause (5 Whys)
1. The API returns 403 for a user who has the movement right.
2. `post()` checks `hasRight('stock','creer')` = right 1002 (*Create/Modify stocks* = warehouses).
3. The UI checks `hasRight('stock','mouvement','creer')` = 1005 (`product/stock/product.php:121`).
4. API and UI were written separately and nobody compared the right keys.
5. Tests upstream run as admin (all rights), so the mismatch is invisible.

**Fishbone category:** Code (wrong right key) · Test (admin-only testing) · Requirement (API right not specified)
**Corrective action:** Check `hasRight('stock','mouvement','creer')` in `post()` (and `mouvement->lire` in `index()`).
**Preventive action:** Role-based access tests on API and UI for every role (AT-20…26, ACC-01…08).

**Triage decision:** Defer (upstream)

Full write-up: `docs/defects/defect-log.md` (D-02).
