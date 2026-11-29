# White-box Unit Testing — Report

**Owner:** 24i-3029 (Member 1) · **Tools:** PHPUnit 11.5, Xdebug 3 (path/branch coverage), PHP 8.2
**Code under test:** the REAL Dolibarr 20.0.0 classes from `dolibarr-src/` (baseline `697bf019`), not copies.

## 1. Scope — "server-side business logic" of WF1/WF2

| Method | File | Why in scope |
|---|---|---|
| `MouvementStock::_create()` | product/stock/class/mouvementstock.class.php:191 | **Critical module** — implements BR-1, BR-2, BR-3, AWP (FR-03), atomicity |
| `MouvementStock::reception()` | :855 | WF1 entry point (type 3) |
| `MouvementStock::livraison()` | :828 | WF2 entry point (type 2, negated qty) |
| `Product::correct_stock()` | product/class/product.class.php:5707 | Browser path of WF1/WF2 (*Correct stock* form) |
| `StockMovements::post()` | product/stock/class/api_stockmovements.class.php:176 | API path of WF1/WF2, BR-4, qty ≠ 0 |

Out of scope (not business logic of the two workflows): display helpers (`getNomUrl`, `LibStatut`), list/fetch
CRUD, PDF/ODT generation, `_createSubProduct()`/`createBatch()` internals (they are *executed* by our tests
through `_create()` but measured by their own callers' branches).

## 2. How the real code is tested without a database

`tests/team/unit/support/ScriptedDB.php` subclasses Dolibarr's real `DoliDBMysqli` driver but never connects:
- SELECTs are answered from rules scripted per test (`$db->on(regex, rows)`),
- any statement can be made to **fail** (`$db->on(regex, false)`) → error branches are reachable,
- every SQL statement is **logged** → tests assert the exact rows that would be written
  (e.g. `UPDATE llx_product_stock SET reel = 6 …`), i.e. the post-conditions,
- `begin/commit/rollback` are counted → atomicity is asserted.

Other test doubles: `StubHookManager` (decides what the `stockMovementCreate` hook returns and records its
context) and `TestableMouvementStock` (can replace **only** `call_trigger()`; when null the real trigger
dispatcher runs). `_create()`, `livraison()`, `reception()` and the private helpers are never overridden.

## 3. Results

| Metric | Value |
|---|---|
| Test classes / tests / assertions | 8 / **151** / 318 |
| Execution order | random (`executionOrder="random"`), all green on repeated seeds |
| Statement coverage of the 5 methods | **100 %** (346/346 lines) |
| Branch coverage of the 5 methods | **100 %** (259/259 Xdebug branches) |

```
Method                           Lines   Line%  Branches   Branch%  Result
MouvementStock::_create        296/296  100.0%  220/220    100.0%  PASS
MouvementStock::livraison        3/3    100.0%    1/1      100.0%  PASS
MouvementStock::reception        3/3    100.0%    1/1      100.0%  PASS
Product::correct_stock          25/25   100.0%   11/11     100.0%  PASS
StockMovements::post            19/19   100.0%   26/26     100.0%  PASS
```
(produced by `composer test:coverage && composer coverage:gate`; CI fails below 100 %).

**Uncovered code to justify:** none in scope. Note: `if (is_object($hookmanager))` (mouvementstock:207) has an
*infeasible* false branch — `$hookmanager->initHooks()` is called on the line before, so a non-object would
already have caused a fatal error. Xdebug does not count it as a separate branch, so the 100 % is not affected.

## 4. Test design by technique (each executable case counted once)

| Technique | Where | Test IDs |
|---|---|---|
| EP | ids (valid ≥1 / 0 / negative), dates (negative / 0), movement direction, product type, rights | UT-40..49, UT-100..105, UT-110, UT-150 |
| 3-point BVA | BR-1 dispatch 29/30/31 of 30 · lot 7/8/9 of 8 · API qty −1/0/+1 · ids 0/1 | UT-20..22, UT-86..88, UT-111..113, UT-40..44 |
| Decision table | API type × sign (6 rules) · correct_stock nbpiece × movement (4) · lot dates (9) | UT-114..119, UT-100..103, UT-75..83 |
| State transition | NONE→POSITIVE, POSITIVE→POSITIVE, POSITIVE→NONE, POSITIVE→NEGATIVE (allowed/refused), NONE→NEGATIVE | UT-01, UT-02, UT-27, UT-28, UT-22, UT-29 |
| MCC + MC/DC | BR-2 guard A∧B∧C (8 combinations) | MCC-1..8 |
| Fault injection | SQL failure at every write, trigger failure, kit failure | UT-53..58, UT-63, UT-136 |

## 5. MCC and MC/DC — BR-2 (critical decision, mouvementstock.class.php:420)

`if ($movestock && $qty < 0 && !getDolGlobalInt('STOCK_ALLOW_NEGATIVE_TRANSFER'))`
A = `$movestock` (product stock-managed) · B = `$qty < 0` · C = `!STOCK_ALLOW_NEGATIVE_TRANSFER`
(stock on hand 30, |qty| 31 ⇒ D true whenever evaluated)

| # | A | B | C | Guard | Outcome | Test |
|---|---|---|---|---|---|---|
| 1 | T | T | T | **T** | reject −8 | MCC-1 |
| 2 | T | T | F | F | accept | MCC-2 |
| 3 | T | F | T | F | accept | MCC-3 |
| 4 | T | F | F | F | accept | MCC-4 |
| 5 | F | T | T | F | accept (service: no stock write) | MCC-5 |
| 6 | F | T | F | F | accept | MCC-6 |
| 7 | F | F | T | F | accept | MCC-7 |
| 8 | F | F | F | F | accept | MCC-8 |

**MC/DC independence pairs** (taken from the MCC table — only the named condition changes and the outcome flips):
- **A:** rows (1, 5) — **B:** rows (1, 3) — **C:** rows (1, 2)
Minimal MC/DC set = {1, 2, 3, 5} (n+1 = 4 tests); all 8 MCC rows are implemented anyway.

Inner condition A = `type != SERVICE || STOCK_SUPPORTS_SERVICES` (line 293) — MC/DC pairs:
- *type*: MCC-1 (physical, option off → A=T → reject) vs MCC-5 (service, option off → A=F → accept)
- *option*: MCC-5 (service, option off → accept) vs UT-26 (service, option on → A=T → reject)

## 6. Defects found / confirmed by unit tests (IDs of the team defect log)

| ID | Summary | Test |
|---|---|---|
| D-01 *(fixed in our baseline by `patches/D-01-…patch`; UT-29 now asserts the rejection)* | Dispatch from a warehouse with **no stock line** is accepted although negative stock is disabled (guard wrapped in `isset()`); with FR-09 (empty line deleted) "receive 6 → dispatch 6 → dispatch 5" ends at −5. Also found by the API tests. | UT-29 (+UT-27) |
| D-02 | API checks right 1002 (`stock→creer`) instead of 1005 (`stock→mouvement→creer`). Found by the API tests; pinned at code level. | UT-172 |
| D-03 | API answers **503** for client errors (qty 0, business rejection) instead of 4xx. | UT-112, UT-120 |
| **D-09** (new) | `correct_stock()` reports success (1) when `_create()` did nothing (returned 0), e.g. negative warehouse id. | UT-106 |
| **D-10** (new) | API `POST /stockmovements` stores `dlc` as sell-by and `dluo` as eat-by, the opposite of its documented contract. | UT-164 |
| OBS-01 | `RestException(403)` without message triggers a PHP 8.1+ deprecation in Restler (upstream library). | PHPUnit deprecation report |

## 7. Running

```bash
bash scripts/get-dolibarr-src.sh        # pinned baseline
composer install
composer test                           # fast run, no coverage
composer test:coverage                  # Xdebug path coverage -> build/logs/
composer coverage:gate                  # per-method 100 % gate (same as CI)
open build/logs/html-coverage/index.html
```
