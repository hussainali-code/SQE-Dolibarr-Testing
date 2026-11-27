# Use Case Specifications (Member 2 — 24i-3073)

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
| 3 | Selects warehouse *SQE Test Warehouse*, direction **Add**, enters **10** units | |
| 4 | Clicks **Save** | Creates the movement, updates the balance, shows the stock table with **10** for WH-TEST |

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
| Preconditions | Actor logged in with right 1005; product has stock **10** in WH-TEST (from UC1); negative stock disabled |
| Postconditions (success) | Stock = previous − quantity; one new movement row with qty −N |
| Postconditions (failure) | Stock unchanged; no movement row; error says the stock is not enough |

**Main flow**

| Step | Actor | System |
|---|---|---|
| 1 | Opens product → *Stock* tab → **Correct stock** | Shows the form |
| 2 | Selects WH-TEST, direction **Delete**, enters **4** | |
| 3 | Clicks **Save** | Records the dispatch; stock table shows **6** |

**Alternative flows**

| ID | At step | Flow | Expected result | Test |
|---|---|---|---|---|
| UC2-A1 | 2 | Actor dispatches the **whole balance** (6 of 6) — BVA at the limit | Accepted; stock becomes 0 (state IN_STOCK → EMPTY) | E2E-UC2-A1 |
| UC2-A2 | 3 | Actor clicks **Cancel** | No movement; stock unchanged | E2E-UC2-A2 |

**Exception flows**

| ID | At step | Flow | Expected result | Test |
|---|---|---|---|---|
| UC2-E1 | 3 | Quantity **7** > stock **6** (BR-2) | Rejected with an error explaining there is not enough stock in the source warehouse; stock still 6. Actor corrects to **1**, saves → accepted, stock 5 | E2E-UC2-E1 |
| UC2-E2 | 3 | Dispatch **1** from a warehouse where the stock is **0** (BR-3 disallowed EMPTY → NEGATIVE) | Rejected; stock stays 0 | E2E-UC2-E2 (fails → **D-01**) |
| UC2-E3 | 3 | *Number of units* blank | Error "Field 'Number of units' is required"; stock unchanged | E2E-UC2-E3 |
