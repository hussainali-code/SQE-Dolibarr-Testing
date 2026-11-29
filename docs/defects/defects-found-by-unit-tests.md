# Defects found by white-box testing (24i-3029)

> The **team defect log** is [defect-log.md](defect-log.md) (IDs D-xx, Pareto categories, GitHub issue numbers).
> D-01 and D-03 were found independently by the API tests (M2) and the unit tests (M1); D-09 and D-10 are new from the
> unit tests and are added to the team log. Details and evidence for those two are below.

> Filed as GitHub Issues on https://github.com/hussainali-code/SQE-Dolibarr-Testing/issues (team labels: `Major`/`Minor`/`critical`,
> `P1`–`P4`). 24i-3029 added the unit-test evidence, root cause, reproduction and triage as a comment on #1, #14 and #15.

| ID | Title | Severity | Priority | Status | Triage | Issue # |
|---|---|---|---|---|---|---|
| D-01 | Dispatch from a warehouse without a stock line bypasses "negative stock not allowed" (unit evidence UT-29, UT-27) | Critical (team log) | P1 | Fixed in our baseline (PR, patch) | Fix via local patch; upstream still affected | #1 |
| D-02 | API checks right 1002 instead of 1005 (unit evidence UT-172) | Major (team log) | P2 | Open | see team log | #2 |
| D-03 | API returns 503 for client/business errors (unit evidence UT-112, UT-120) | Major (team log) | P2 | Open | see team log | #3 |
| **D-09** | `correct_stock()` reports success when no movement was recorded | Minor | P3 | Open | Defer (upstream) | #14 |
| **D-10** | API `POST /stockmovements` stores eat-by and sell-by dates swapped | Major | P2 | Open | Defer (upstream) — fix PR candidate | #15 |

Risk register links: D-01 → R01 · D-02 → R04 · D-03 → R05 · D-09 → R02 (UI says saved but stock unchanged) · D-10 → R03 (input stored incorrectly).

---

## D-01 — Dispatch from a warehouse with no stock line bypasses BR-1

**Workflow:** WF2 Dispatch · **Rule:** BR-1 / BR-3 · **Found by:** UT-29 (unit), confirm with API/E2E test
**Environment:** Dolibarr 20.0.0 (baseline 697bf019), negative stock disabled (`STOCK_ALLOW_NEGATIVE_TRANSFER` = 0)

**Steps to reproduce (UI)**
1. Create product *SQE-KB-01* and warehouse *WH-A*. Do **not** receive anything into *WH-A*.
2. Product → *Stock* tab → *Correct stock* → warehouse *WH-A*, *Remove* 5 → Save.
   (Variant that also shows it: receive 6, remove 6, then remove 5 again.)

**Expected:** refused with "You don't have enough stock…", stock stays 0.
**Actual:** movement recorded, stock of *WH-A* = **−5**.

**Root cause (code):** `mouvementstock.class.php:449`
```php
if (isset($product->stock_warehouse[$entrepot_id]) && (empty(...->real) || ...->real < abs($qty))) { reject }
```
When the (product, warehouse) line does not exist, `isset()` is false and the whole check is skipped.
Line 622 deletes lines whose stock reaches 0, so the situation re-appears after every complete dispatch.

### 5 Whys
1. *Why did stock become negative?* — The sufficiency check did not reject the dispatch.
2. *Why was the check not applied?* — It is guarded by `isset($product->stock_warehouse[$warehouse])`, false when there is no stock line.
3. *Why is there no stock line?* — Lines are only created by a first receipt and are **deleted** when they reach 0 (clean-up at :622).
4. *Why does the check depend on the line existing?* — The code treats "no line" as "unknown" instead of "0 in stock" (implicit assumption: a dispatch only happens where stock was received).
5. *Why was this not caught upstream?* — No test covers the state NONE → NEGATIVE; tests start from a warehouse that already holds stock.

### Fishbone (Ishikawa)
| Category | Contributing cause |
|---|---|
| Method / Code | `isset()` guard conflates "no row" with "skip check"; clean-up deletes zero rows |
| Requirements | Rule "negative stock not allowed" not stated for warehouses with no history |
| Test | No state-transition test from NONE; only boundary tests on existing stock |
| Data | Zero-stock rows are removed → state NONE is frequent in real use |
| Environment | Default config (negative stock disabled) is the one exposed |
| People | Implicit assumption "you only dispatch where you received" |

**Corrective action:** treat a missing line as `real = 0`:
`if (empty($product->stock_warehouse[$entrepot_id]->real) || $product->stock_warehouse[$entrepot_id]->real < abs($qty))`.
**Fix applied (documented fix PR):** `patches/D-01-negative-stock-without-line.patch` removes the `isset()` guard; it is
applied to the pinned baseline by `scripts/get-dolibarr-src.sh`. UT-29 was flipped first to assert the expected
behaviour (fails before the patch, passes after). Scope: the white-box gates (unit, mutation, Sonar) run the patched
source; the API/E2E suites run the unpatched Docker image, so their D-01 tests still document the upstream defect.

**Preventive action:** add state-transition tests (every state incl. NONE) for each stock rule; keep UT-29 and flip
its assertion when the fix is applied (this is the "documented fix through a PR" candidate — see docs/ci/ci-pipeline.md).

---

## D-09 — `correct_stock()` returns success when nothing was recorded

`product.class.php:5729` (`if ($result >= 0)`) treats `_create() >= 0` as success, but `_create()` returns **0** when it did nothing
(id ≤ 0, unknown product, hook replaced processing). Example: warehouse id −1 → returns 1, no movement (UT-106).
Impact: the UI can show "Record saved" while no stock changed. Fix: `if ($result > 0)`.

---

## D-10 — API stores `dlc`/`dluo` swapped

Docblock (contract shown in the API explorer): `dlc` = **Eat-by** date, `dluo` = **Sell-by** date.
Code (`api_stockmovements.class.php:195-196`): `$eatBy = … $dluo`, `$sellBy = … $dlc`.
Reproduce: `POST /api/index.php/stockmovements {"product_id":1,"warehouse_id":1,"qty":5,"lot":"L1","dlc":"2027-03-01","dluo":"2027-02-01"}`
then `GET /stockmovements?sqlfilters=(t.batch:=:'L1')` → `eatby` = 2027-02-01, `sellby` = 2027-03-01 (UT-164).
Impact: wrong expiry on lots received through integrations (food/pharma: expired goods may be sold).
Fix: swap the two assignments (or the docblock if the code is the intended contract).

---

## D-03 — 503 for client errors

`qty = 0` and "not enough stock" both raise `RestException(503, …)`. 503 = *Service Unavailable* tells clients to
retry later → automated clients may retry a request that can never succeed. Should be 400 / 422.
