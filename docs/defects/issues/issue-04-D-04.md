**Defect:** D-04 · **Severity:** Major · **Priority:** P2 · **Status:** Open
**Workflow:** WF1 · **Tests:** AT-GEN `warehouse_id.EP.invalid-does-not-exist`, `movementlabel.*.too-long / maxLength+1` · **Risk:** R05, R09 · **Pareto category:** Security (information disclosure)

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. `POST /stockmovements {"product_id":1,"warehouse_id":999999,"qty":5}`
2. `POST /stockmovements {… "movementlabel": <256 characters>}`

**Expected:** 400/404 with a generic message.
**Actual:** 503 with raw SQL text: `Cannot add or update a child row: a foreign key constraint fails (`dolibarr`.`llx_product_stock`, CONSTRAINT `fk_entrepot_entrepot_rowid` …)` and `Data too long for column 'label' at row 1`.
**Evidence:** pytest XFAIL (D-03/D-04 reason) on the AT-GEN cases; response bodies quoted above.

### Root cause (5 Whys)
1. The client sees database internals (DB, table, constraint, column names).
2. `$this->db->lasterror()` is copied into the movement error and returned by `post()` (line 205).
3. Warehouse existence and label length are not validated before the INSERT.
4. Error messages were written for administrators, not API clients.
5. No security review of API error bodies.

**Fishbone category:** Code (no input validation, raw error) · Requirement (no error policy)
**Corrective action:** Validate warehouse id and label length first; return a generic message and log details server-side.
**Preventive action:** API tests assert error bodies contain no SQL keywords; ZAP passive scan of API responses.

**Triage decision:** Defer (upstream)

Full write-up: `docs/defects/defect-log.md` (D-04).
