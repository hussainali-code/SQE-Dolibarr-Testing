# Test Basis — Dolibarr 20.0.0 · Stock Management

> **Status:** draft by 24i-3029 — to be reviewed and confirmed by 24i-3073 (shared document).
> Every statement below is traced to the **source code** of the baseline (file:line) or recorded as an
> **assumption (A-x)** with its justification, as required by section 1 of the project brief.

## 1. System under test

| Item | Value |
|---|---|
| MIS | Dolibarr ERP & CRM (open source, web-based) |
| Upstream | https://github.com/Dolibarr/dolibarr |
| Licence | GPL-3.0-or-later (`COPYING` in upstream) |
| Version / tag | 20.0.0 |
| Baseline commit | `697bf01970740a3339cd99cf055b4428fc5e051c` (fetched by `scripts/get-dolibarr-src.sh`) |
| Runtime used for testing | Docker image `dolibarr/dolibarr:20.0.0` + MariaDB 10.11 (`docker-compose.yml`) |
| Browser UI | `product/stock/product.php?id=<product>` → *Correct stock* form (`action=correction`) |
| HTTP API | `POST /api/index.php/stockmovements`, `GET /api/index.php/stockmovements`, `GET /api/index.php/products/{id}` (header `DOLAPIKEY`) |
| Persistent storage | MariaDB tables `llx_stock_mouvement`, `llx_product_stock`, `llx_product` |
| Module | Stocks (`modStock`) — two related workflows |

## 2. Workflows

| | WF1 — Receive stock | WF2 — Dispatch stock |
|---|---|---|
| Starting condition | Product *P* exists (physical product), warehouse *W* is open, user has right *stock → create movement*. Stock of *P* in *W* = *S* (may be 0 / no line). | Same, with *S* > 0 normally. Option "allow negative stock" **disabled** (`STOCK_ALLOW_NEGATIVE_TRANSFER` = 0). |
| User action | UI: *Correct stock → Add* quantity *q*; API: `POST /stockmovements {qty:+q}` | UI: *Correct stock → Remove* quantity *q*; API: `POST /stockmovements {qty:-q}` |
| Expected outcome | Movement journaled (`type_mouvement` 3 / 0, value +q); stock of *P* in *W* becomes *S+q*; AWP recalculated if a price is given. | If *q ≤ S*: movement journaled (type 2 / 1, value −q), stock becomes *S−q*. If *q > S*: refused with message, **nothing** persisted, stock stays *S*. |
| Code | `Product::correct_stock()` (product.class.php:5707), `StockMovements::post()` (api_stockmovements.class.php:176), `MouvementStock::reception()` (mouvementstock.class.php:855) → `_create()` (:191) | same + `MouvementStock::livraison()` (:828) |

**Shared record:** the stock line **`llx_product_stock.reel` for (product *P*, warehouse *W*)** (and its
denormalised total `llx_product.stock`). WF1 **writes** it (increase); WF2 **reads** it (BR-1 sufficiency check,
mouvementstock.class.php:449) and then **writes** it (decrease). Both append to `llx_stock_mouvement`.

| Record | WF1 | WF2 |
|---|---|---|
| `llx_product_stock.reel` (P,W) | read (exists?) + write | read (BR-1) + write |
| `llx_product.stock`, `llx_product.pmp` | write (stock, AWP) | write (stock) |
| `llx_stock_mouvement` | insert | insert |
| `llx_const` STOCK_* flags | read | read |

## 3. Functional requirements (≥ 8, ≥ 3 per workflow)

| ID | WF | Requirement | Source |
|---|---|---|---|
| FR-01 | 1 | A receipt of *q > 0* increases the stock of *P* in *W* by exactly *q* (creates the stock line if none exists). | mouvementstock.class.php:563-575 |
| FR-02 | 1 | Every receipt is journaled with date, product, warehouse, signed quantity, type, author, label, inventory code, price, origin. | :476-492 |
| FR-03 | 1 | A receipt with unit price > 0 recomputes the AWP: `(oldQty·oldAWP + q·price)/(oldQty+q)`, negative old stock counted as 0; first price sets the AWP; price 0 keeps the AWP (unless option + supplier origin). | :535-559 |
| FR-04 | 1,2 | The API rejects a movement with quantity 0. | api_stockmovements.class.php:182 |
| FR-05 | 1,2 | A movement for a product/warehouse id ≤ 0 or an unknown product is refused and nothing is written. | :245-250, :278-288 |
| FR-06 | 2 | A dispatch of *q ≤ stock* decreases the stock line by exactly *q* and is journaled with a negative value (type 2 / 1); AWP unchanged. | :563-566, :548-555 |
| FR-07 | 2 | With negative stock disabled, a dispatch of *q > stock* is refused (code −8, explanatory message), the transaction is rolled back and the stock is unchanged. | :420-456 |
| FR-08 | 2 | With negative stock enabled, a dispatch beyond the stock is accepted (stock may become negative). | :420 |
| FR-09 | 2 | When a dispatch brings the stock line to 0 the empty line is removed. | :617-624 |
| FR-10 | 1,2 | Only users holding the right *stock → creer* can record a movement (API answers 403 otherwise). | api_stockmovements.class.php:178 |
| FR-11 | 1,2 | Services are not stock-managed unless `STOCK_SUPPORTS_SERVICES` is set (no stock line written). | :292-295 |
| FR-12 | 1,2 | All writes of one movement are atomic: any failure (SQL, trigger, lot, kit component) rolls back the whole movement. | :651-659 |

## 4. Business rules

| ID | Kind (brief) | Rule | Source |
|---|---|---|---|
| **BR-1** | **Boundary / limit** | A stock decrease of *q* from warehouse *W* is accepted only if *q ≤ stock(P,W)*. Boundary at *q = stock*: test stock−1, stock, stock+1. (Per-lot equivalent for lot products.) API: *qty ≠ 0* (boundary −1 / 0 / +1). | :449 `real < abs($qty)` ; api :182 |
| **BR-2** | **Decision ≥ 2 Boolean conditions** | The sufficiency check is applied iff **A ∧ B ∧ C** — A: stock managed (`type ≠ service ∨ STOCK_SUPPORTS_SERVICES`), B: decrease (`qty < 0`), C: negative stock not allowed (`¬STOCK_ALLOW_NEGATIVE_TRANSFER`). The movement is rejected iff the check applies **and** D: line exists ∧ (real empty ∨ real < \|q\|). | :293, :420, :449 |
| **BR-3** | **Change of state** | State of the stock line (P,W): **NONE → POSITIVE** (receipt, line inserted), **POSITIVE → POSITIVE** (receipt / partial dispatch), **POSITIVE → NONE** (dispatch of all, line deleted), **POSITIVE → NEGATIVE** only if negative stock allowed, **NONE → NEGATIVE** must be refused when negative stock is disabled (see DEF-01). | :563-575, :617-624 |
| **BR-4** | Permission | Recording a movement requires *stock → creer*; reading requires *stock → lire*. | api :178, :103 |

## 5. User roles (test accounts)

| Role | Dolibarr rights | Allowed | Denied |
|---|---|---|---|
| **Stock Manager** (`sqe_manager`) | Products: read · Stock: read, create/modify movements | view stock, receive, dispatch, correct stock | — |
| **Warehouse Viewer** (`sqe_viewer`) | Products: read · Stock: read | view stock and movement list | receive, dispatch, correct stock (UI button hidden / API 403) |

## 6. Assumptions (justified)

| ID | Assumption | Justification |
|---|---|---|
| A-1 | Negative stock is **disabled** in the test environment. | Dolibarr default (constant absent = 0); matches the example scenario of the brief. |
| A-2 | Lot/serial module (`productbatch`) is **disabled** in the running test instance; lot branches are still unit-tested because they are part of the critical function. | Keeps E2E/API data simple; unit tests cover the code. |
| A-3 | NONE → NEGATIVE should be refused when negative stock is disabled. | The option label "allow negative stock" says stock must not go below 0; the code comment at :418 "Check if stock is enough when qty is < 0" states the intent. The observed behaviour violates it → DEF-01. |
| A-4 | The API docblock is the specification of `POST /stockmovements` (`dlc` = eat-by, `dluo` = sell-by). | It is the published contract shown in the API explorer → DEF-03 when code differs. |
| A-5 | A client error (qty 0) should be HTTP 4xx, not 503. | RFC 9110: 503 means the server is temporarily unable to handle the request → endpoint weakness EW-01. |
