# Test Basis — Dolibarr Stock Module (Receive / Dispatch)

| Item | Value |
|---|---|
| MIS | Dolibarr ERP & CRM — https://github.com/Dolibarr/dolibarr |
| Licence | GNU GPL v3 |
| Version under test | 20.0.0 (Docker image `dolibarr/dolibarr:20.0.0`) |
| Baseline commit | `697bf01970740a3339cd99cf055b4428fc5e051c` (tag `20.0.0`) |
| Module | Products & Stocks (`htdocs/product/stock`) |
| Source of expected behaviour | Dolibarr source (paths cited below), Dolibarr API Explorer docstrings, Dolibarr UI labels/permission names, and team assumptions marked **A#** |

## 1. Workflows

| | WF1 — Receive stock | WF2 — Dispatch stock |
|---|---|---|
| Starting condition | Product `SQE-CBL-05` (USB-C cable 2 m) exists, warehouse `WH-TEST` exists and is open, stock of SQE-CBL-05 in WH-TEST = 0 | Stock of SQE-CBL-05 in WH-TEST = 30 (after WF1) |
| User action | Create a stock movement with a **positive** quantity (UI: product → *Stock* tab → *Correct stock* → *Add*; API: `POST /stockmovements` with `qty: 30`) | Create a stock movement with a **negative** quantity (UI: *Correct stock* → *Remove*; API: `qty: -12`), then try `qty: -19` |
| Expected outcome | Movement recorded; stock balance = 30 | Dispatch of 12 recorded, balance = 18. With negative stock disabled, dispatch of 19 (balance + 1) is **rejected**, error says stock is not enough, balance stays 18 and no movement is recorded |

**Shared record:** the row in `llx_product_stock` for (SQE-CBL-05, WH-TEST) — column `reel` — plus the derived total `llx_product.stock` (`stock_reel` in the API).
WF1 **writes** it (increase). WF2 **reads** it to decide if the dispatch is allowed (BR-2) and then **writes** it (decrease).
Both workflows append to the movement history `llx_stock_mouvement`.

> Note from the source: a dispatch is not a separate endpoint. Dolibarr uses one endpoint and the **sign of `qty`** decides the direction (`api_stockmovements.class.php:161`). `type` 0/3 = increase, 1/2 = decrease.

## 2. Functional requirements

| FR | Workflow | Requirement | Basis |
|---|---|---|---|
| FR-1 | WF1 | Accept a receipt (qty > 0) for an existing product and warehouse and return the new movement id | `api_stockmovements.class.php:173-208` |
| FR-2 | WF1 | After a receipt, the warehouse stock and the product `stock_reel` increase by exactly `qty` | `mouvementstock.class.php` `_create()` |
| FR-3 | WF1/WF2 | Every accepted movement is stored in the history with product, warehouse, signed qty, type, label, date and author | `llx_stock_mouvement` columns; `GET /stockmovements` |
| FR-4 | WF1 | Reject a movement with qty = 0, a missing/non-numeric field, a non-existent product or warehouse; stock must stay unchanged | `api_stockmovements.class.php:182`, Restler `{@min 1}` / `{@required}` |
| FR-5 | WF2 | Accept a dispatch when \|qty\| ≤ warehouse stock and decrease stock by exactly \|qty\| | `_create()` line 420-457 |
| FR-6 | WF2 | With negative stock disabled, reject a dispatch where \|qty\| > warehouse stock (including when stock is 0); stock and history unchanged | `_create()` line 420; setting `STOCK_ALLOW_NEGATIVE_TRANSFER` |
| FR-7 | WF2 | A rejected dispatch tells the user what is wrong (not enough stock in the source warehouse) | lang key `qtyToTranferIsNotEnough` |
| FR-8 | Both | Only authenticated users with the *Create/modify stock movements* right can create movements; users with *Read stock movements* can list them | `modStock.class.php` rights 1004/1005; `product/stock/product.php:121` |
| FR-9 | Both | Each request creates exactly one movement; repeating an identical request creates exactly one more record and the balance reflects both (no lost or phantom writes) | **A3** |

## 3. Business rules

| BR | Type required by brief | Rule |
|---|---|---|
| **BR-1** | Boundary / limit | Movement quantity must be **non-zero** (enforced by Dolibarr) and **\|qty\| ≤ 999 999** per single movement (**A1**). Boundaries: −1 / 0 / 1 and 999 998 / 999 999 / 1 000 000. |
| **BR-2** | Decision with ≥ 2 Boolean conditions | A movement is **rejected** when **C1** `qty < 0` (it is a dispatch) **AND C2** negative stock is disabled **AND NOT C3** warehouse stock ≥ \|qty\|. Otherwise it is accepted. |
| **BR-3** | Change of state | Stock state of a product in a warehouse: **EMPTY** (0) and **IN_STOCK** (> 0); **NEGATIVE** must be unreachable while negative stock is disabled. Allowed: EMPTY→IN_STOCK (receipt), IN_STOCK→IN_STOCK (receipt or partial dispatch), IN_STOCK→EMPTY (dispatch of exactly the balance). Disallowed: EMPTY→NEGATIVE (any dispatch), IN_STOCK→NEGATIVE (over-dispatch). |
| **BR-4** | Permission (two roles) | Creating a movement requires right 1005 *Create/modify stock movements*; reading requires 1004 *Read stock movements*; no API key → 401. |

### BR-2 decision table

| Rule | C1 qty<0 | C2 negative disabled | C3 stock ≥ \|qty\| | Outcome |
|---|---|---|---|---|
| R1 | F | – | – | Accept (receipt) |
| R2 | T | T | T | Accept |
| R3 | T | T | F | **Reject**, stock unchanged |
| R4 | T | F | T | Accept |
| R5 | T | F | F | Accept (stock goes negative — allowed by config) |

### BR-3 state transitions

| From \ Event | receipt q>0 | dispatch q < balance | dispatch q = balance | dispatch q > balance |
|---|---|---|---|---|
| EMPTY | → IN_STOCK | n/a | n/a | **reject**, stay EMPTY |
| IN_STOCK | → IN_STOCK | → IN_STOCK | → EMPTY | **reject**, stay IN_STOCK |

## 4. User roles

| Role | Test account | Rights | Should be able to |
|---|---|---|---|
| Stock Manager | `admin` | all (superadmin) | receive, dispatch, read history, create/delete warehouses |
| Warehouse Clerk | `operator` | 31 read products, 1001 read stock, 1004 read movements, 1005 create movements | receive, dispatch, read history — **not** create/delete warehouses or change setup |

Both accounts are created by `scripts/setup.sh` (synthetic test users).

## 5. Assumptions (test basis decisions)

| ID | Assumption | Why |
|---|---|---|
| A1 | Max 999 999 units per single movement | Dolibarr has no documented upper limit; a team limit lets us apply BVA at an upper boundary and check whether the API protects itself against absurd values |
| A2 | Business-rule rejections and bad references should return HTTP 4xx (400/404/422), not 5xx | HTTP semantics: 5xx means server fault; clients retry 503 |
| A3 | One request = one record (no implicit idempotency, but no duplicates or lost writes either) | Dolibarr has no idempotency key; we check the system does exactly what was asked |
| A4 | `type` must be one of 0,1,2,3 and a fractional qty is not valid for a unit product (`SQE-CBL-05`) | API docstring lists only 0-3; cables are counted in whole units |
