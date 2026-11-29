# Use Case Specifications (UC1–UC2: 24i-3073 · UC3–UC4: 24i-3029)

Derived from FR-1 … FR-9 and BR-2/BR-3/BR-4 in [test-basis.md](../test-plan/test-basis.md).
Screen used by both: **Product card → *Stock* tab → *Correct stock*** (`/product/stock/product.php?id=<id>&action=correction`).
Every flow is automated in Playwright: `tests/team/e2e/uc1-receive.spec.js`, `uc2-dispatch.spec.js` (test id in the last column).

Form fields: *Warehouse* (`#id_entrepot`), movement direction (`#mouvement`: **Add** = receive, **Delete** = dispatch), *Number of units* (`#nbpiece`), *Label* (`label`), *Unit price* (optional), **Save** / **Cancel**.

---

## UC1 — Receive stock (WF1)

| Field | Value |
|---|---|
| Actor | Stock Manager (`admin`) or Warehouse Clerk (`operator`) |
| Goal | Record goods received into a warehouse so the stock balance is correct |
| Requirements | FR-1, FR-2, FR-3, FR-4, FR-8 |
| Preconditions | Actor logged in with right 1005 *Create/modify stock movements*; product exists; warehouse WH-TEST exists; product stock in WH-TEST = 0 |
| Postconditions (success) | Stock of the product in WH-TEST = previous + quantity; one new movement row (qty +N, label, date, author) in the movement list |
| Postconditions (failure) | Stock and movement list unchanged; the form tells the actor what to fix |

**Main flow**

| Step | Actor | System |
|---|---|---|
| 1 | Opens the product card and the *Stock* tab | Shows stock per warehouse (none yet) |
| 2 | Clicks **Correct stock** | Shows the correction form |
| 3 | Selects warehouse *SQE Test Warehouse*, direction **Add**, enters **30** units | |
| 4 | Clicks **Save** | Creates the movement, updates the balance, shows the stock table with **30** for WH-TEST |

**Alternative flows**

| ID | At step | Flow | Expected result | Test |
|---|---|---|---|---|
| UC1-A1 | 3 | Actor types a custom label | Same as main flow; the movement in the movement list carries the custom label | E2E-UC1-A1 |
| UC1-A2 | 4 | Actor clicks **Cancel** instead of Save | Form closes; no movement; stock unchanged | E2E-UC1-A2 |
| UC1-A3 | 3-4 | Actor uses only the keyboard (Tab / type / Enter) | Focus reaches Warehouse → direction → units → … → Save in order; Enter submits; same result as main flow | E2E-UC1-KB |

**Exception flows**

| ID | At step | Flow | Expected result | Test |
|---|---|---|---|---|
| UC1-E1 | 4 | *Number of units* left blank | Error "Field 'Number of units' is required"; stock unchanged | E2E-UC1-E1 |
| UC1-E2 | 4 | No warehouse selected | Error "Field 'Warehouse' is required"; stock unchanged | E2E-UC1-E2 |
| UC1-E3 | 1 | Actor without right 1005 (no movement right) | *Correct stock* button is disabled ("Not enough permissions"); direct URL does not create a movement | E2E-ACC-* (access matrix) |

---

## UC2 — Dispatch stock (WF2)

| Field | Value |
|---|---|
| Actor | Stock Manager or Warehouse Clerk |
| Goal | Record goods leaving a warehouse without allowing stock below zero |
| Requirements | FR-3, FR-5, FR-6, FR-7, FR-8; BR-2, BR-3 |
| Preconditions | Actor logged in with right 1005; product has stock **30** in WH-TEST (from UC1); negative stock disabled |
| Postconditions (success) | Stock = previous − quantity; one new movement row with qty −N |
| Postconditions (failure) | Stock unchanged; no movement row; error says the stock is not enough |

**Main flow**

| Step | Actor | System |
|---|---|---|
| 1 | Opens product → *Stock* tab → **Correct stock** | Shows the form |
| 2 | Selects WH-TEST, direction **Delete**, enters **12** | |
| 3 | Clicks **Save** | Records the dispatch; stock table shows **18** |

**Alternative flows**

| ID | At step | Flow | Expected result | Test |
|---|---|---|---|---|
| UC2-A1 | 2 | Actor dispatches the **whole balance** (30 of 30) — BVA at the limit | Accepted; stock becomes 0 (state IN_STOCK → EMPTY) | E2E-UC2-A1 |
| UC2-A2 | 3 | Actor clicks **Cancel** | No movement; stock unchanged | E2E-UC2-A2 |

**Exception flows**

| ID | At step | Flow | Expected result | Test |
|---|---|---|---|---|
| UC2-E1 | 3 | Quantity **19** > stock **18** (BR-2, balance + 1) | Rejected with an error explaining there is not enough stock in the source warehouse; stock still 18. Actor corrects to **5**, saves → accepted, stock 13 | E2E-UC2-E1 |
| UC2-E2 | 3 | Dispatch **1** from a warehouse where the stock is **0** (BR-3 disallowed EMPTY → NEGATIVE) | Rejected; stock stays 0 | E2E-UC2-E2 (fails → **D-01**) |
| UC2-E3 | 3 | *Number of units* blank | Error "Field 'Number of units' is required"; stock unchanged | E2E-UC2-E3 |

---

# Use Cases of Member 1 — 24i-3029

Same screens and roles; one extra warehouse **SQE Transfer Warehouse**, created by the tests through the API if
it does not exist. Automated in `tests/team/e2e/uc3-transfer.spec.js` and `uc4-history.spec.js`. Quantities are our own
(30 / 12 / 31), not the brief's example.

Transfer form (`product.php?id=<id>&action=transfert`, button **Transfer stock**): *Warehouse source* (`#id_entrepot`),
*Warehouse target* (`#id_entrepot_destination`), *Number of units* (`nbpiece`), *Label* (`label`), *Inventory code*
(`inventorycode`), **Save** / **Cancel**. Server checks: `product/stock/product.php:341-500`.

## UC3 — Transfer stock between warehouses (WF1 + WF2 in one action)

| Field | Value |
|---|---|
| Actor | Stock Manager (`admin`) or Warehouse Clerk (`operator`) |
| Goal | Move units from one warehouse to another so both balances are correct |
| Requirements | FR-2, FR-3, FR-5, FR-6, FR-7, FR-8 (a transfer = one dispatch from the source + one receipt into the target) |
| Preconditions | Actor logged in with right 1005; product has **30** units in WH-TEST and none in SQE Transfer Warehouse |
| Postconditions (success) | WH-TEST = 30 − n, SQE Transfer Warehouse = n, product total unchanged (30); two movements (−n in WH-TEST, +n in SQE Transfer Warehouse) with the same label |
| Postconditions (failure) | Both balances unchanged, no new movement; the form says what to fix |

**Main flow**

| Step | Actor | System |
|---|---|---|
| 1 | Opens the product *Stock* tab, clicks **Transfer stock** | Shows the transfer form |
| 2 | Source *SQE Test Warehouse*, target *SQE Transfer Warehouse*, **12** units | |
| 3 | Clicks **Save** | Records −12 / +12 in one transaction; stock tab shows **18** and **12**, total 30 |

**Alternative flows**

| ID | At step | Flow | Expected result | Test |
|---|---|---|---|---|
| UC3-A1 | 2 | Transfers the **whole balance** (30 of 30) — BVA at the limit | Accepted; WH-TEST row disappears (0), SQE Transfer Warehouse = 30 | E2E-UC3-A1 |
| UC3-A2 | 2 | Enters a label and an inventory code | Both movements carry that label and inventory code | E2E-UC3-A2 |
| UC3-A3 | 3 | Clicks **Cancel** | No movement; balances unchanged | E2E-UC3-A3 |

**Exception flows**

| ID | At step | Flow | Expected result | Test |
|---|---|---|---|---|
| UC3-E1 | 2 | **31** units > stock 30 (BR-2) | Rejected "You don't have enough stock from your source warehouse…"; balances unchanged, no half transfer | E2E-UC3-E1 |
| UC3-E2 | 2 | Source = target warehouse | Rejected "Source and target warehouses must differs"; balances unchanged | E2E-UC3-E2 |
| UC3-E3 | 2 | *Number of units* blank | "Field 'Number of units' is required"; balances unchanged | E2E-UC3-E3 |

## UC4 — Review stock and movement history

| Field | Value |
|---|---|
| Actor | Stock Manager (`admin`), Warehouse Clerk (`operator`, read rights 1001 / 1004) |
| Goal | See the current balance per warehouse and the movements that produced it (audit trail of WF1/WF2) |
| Requirements | FR-2, FR-3, FR-8 |
| Preconditions | Product received **30** and dispatched **12** in WH-TEST (prepared through the API) |
| Postconditions | Nothing changes (read-only use case); the screens show the stored state |

**Main flow**

| Step | Actor | System |
|---|---|---|
| 1 | Opens the product *Stock* tab | Shows WH-TEST = **18** |
| 2 | Opens **Stock movements** for the product (`movement_list.php?idproduct=<id>`) | Lists exactly 2 movements: +30 and −12, with label and author |

**Alternative flows**

| ID | At step | Flow | Expected result | Test |
|---|---|---|---|---|
| UC4-A1 | 2 | Filters the list by **warehouse** (product moved in WH-TEST and SQE Transfer Warehouse) | Only the movements of the chosen warehouse are listed | E2E-UC4-A1 |
| UC4-A2 | 2 | Filters by **product ref** from the global list | Only that product's movements are listed | E2E-UC4-A2 |
| UC4-A3 | 1-2 | Warehouse Clerk (read rights) reviews the same product | Same balance and history (read access allowed) | E2E-UC4-A3 |

**Exception flows**

| ID | At step | Flow | Expected result | Test |
|---|---|---|---|---|
| UC4-E1 | 1 | Opens the *Stock* tab of a **product id that does not exist** | No stock data shown, an error / empty page instead of another product's data | E2E-UC4-E1 |
| UC4-E2 | 2 | Filters by a product ref that matches nothing | "No record found"; no rows | E2E-UC4-E2 |

## Screenshots (UC1 / UC2 automation)

Taken by 24i-3073; full index: [docs/evidence/m2/screenshots](../evidence/m2/screenshots/README.md).

**23b — Playwright report 29 Nov: UC1 / UC2 with the new data (30 / 12 / 18 / 19)**

![Playwright report 29 Nov: UC1 / UC2 with the new data (30 / 12 / 18 / 19)](../evidence/m2/screenshots/23b-playwright-report-uc1-uc2.png)

**12 — E2E-UC1-KB: focus order id_entrepot > mouvement > nbpiece > unitprice > label > inventorycode > save**

![E2E-UC1-KB: focus order id_entrepot > mouvement > nbpiece > unitprice > label > inventorycode > save](../evidence/m2/screenshots/12-keyboard-focus-order.png)

Also: [23a Playwright report 29 Nov: 35 tests, 34 passed, AXE-01 the expected before-fix failure](../evidence/m2/screenshots/23a-playwright-report-new-data.png) · [11b Playwright report before the a11y fix: UC1 / UC2 flows (old example data)](../evidence/m2/screenshots/11b-playwright-report-before-fix-uc.png)
