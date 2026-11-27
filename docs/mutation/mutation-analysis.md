# Mutation Analysis — Infection 0.29 on the business-rule module

**Owner:** 24i-3029 (Member 1)
**Scope (generated `infection.json5`):** `MouvementStock::_create / livraison / reception`, `Product::correct_stock`,
`StockMovements::post` — every other method of the three files is in `global-ignore` (see
`tests/team/mutation/generate-infection-config.php`). Logging lines (`dol_syslog(...)`) are ignored (no business effect).

## 1. Scores over the three iterations

| Run | Tests | Mutants (non-ignored) | Killed | Escaped | Timeout | **MSI** | Covered MSI |
|---|---|---|---|---|---|---|---|
| 1 — first suite | 108 | 742 | 535 | 206 | 1 | **72.2 %** | 72.2 % |
| 2 — after killing round 1 | 143 | 742 | 664 | 77 | 1 | **89.6 %** | 89.6 % |
| 3 — after killing round 2 | 150 | 742 | 684 | 57 | 1 | **92.3 %** | 92.3 % |

(832 generated, 90 ignored by configuration; mutation code coverage 100 %. Re-run: `composer mutate`.)

## 2. Custom mutation operators (business-rule based)

| Operator | Rule | Fault modelled | Mutants | Killed |
|---|---|---|---|---|
| `SQE\Mutation\AbsQuantityRemoval` | BR-1 | `real < abs($qty)` → `real < $qty` (sign of dispatch forgotten) | 3 | 3 |
| `SQE\Mutation\StockConfigDefaultFlip` | BR-2 | `getDolGlobalInt('STOCK_ALLOW_NEGATIVE_TRANSFER')` → `…, 1)` (wrong default for unset flag) | 5 | 5 (2 survived in run 1) |
| `SQE\Mutation\MovementDirectionSwap` | BR-3 | movement type 0↔1, 2↔3 (input/output confused) | 6 | 6 |
| `SQE\Mutation\StockRightDowngrade` | BR-4 | `hasRight('stock','creer')` → `hasRight('stock','lire')` | 1 | 1 |

`StockConfigDefaultFlip` was the most useful: in run 1 it **survived** on lines 420, 540 and 629 because every
test set the flags explicitly — the suite never tested a fresh installation where the constant is absent.
Tests UT-140..142 were added and killed them.

## 3. Analysis of surviving mutants (run 1 → run 3)

Classification: **E** = equivalent (no test can distinguish it) · **MT** = missing test · **WA** = weak assertion.
Killable ones (MT/WA) were killed by the test in the last column.

### 3.1 Killed after analysis (representative — 149 in total)

| # | Line | Mutator | Mutation | Class | Why it survived | Killed by |
|---|---|---|---|---|---|---|
| 1 | 420 | SQE_StockConfigDefaultFlip | `getDolGlobalInt('STOCK_ALLOW_NEGATIVE_TRANSFER', 1)` | MT | flag never left unset | UT-140 |
| 2 | 420 | LessThan | `$qty < 0` → `$qty <= 0` | MT | qty 0 at domain layer never tested | UT-148 |
| 3 | 451-452 | Concat / ConcatOperandRemoval (9) | error message pieces reordered/removed | WA | only `assertNotEmpty($m->errors)` | UT-134 (exact message) |
| 4 | 480-489 | Concat / CastInt / Ternary (~45) | INSERT statement pieces | WA | SQL matched with partial regex | UT-130, UT-131 (golden SQL) |
| 5 | 515, 566, 570, 609 | CastInt | `(int) $entrepot_id` → `$entrepot_id` | MT | ids always ints in tests; **security-relevant** (SQL injection) | UT-132, UT-133 |
| 6 | 543 | GreaterThan | `$oldpmp > 0` → `>= 0` | MT | "stock exists but AWP never set" untested | UT-147 |
| 7 | 336-337, 365-366 | IncrementInteger / LogicalAnd | `dol_mktime(1,0,0,…)`, `&&`→`||` | MT | lot dates never had a time of day | UT-149 |
| 8 | 357, 385, 407, 413, 445 | MethodCallRemoval | `$this->db->rollback()` removed | WA | return code checked, rollback not | UT-136, UT-135 |
| 9 | 204, 207 | ArrayItemRemoval / MethodCallRemoval | hook context removed | WA | stub ignored its arguments | UT-139 |
| 10 | 305, 421, 584, 641 | LogicalAnd | `A && B` → `A || B` (module/lot flags) | MT | lot product with module disabled untested | UT-150, UT-151, UT-170 |
| 11 | 633 | LogicalAnd | `$movestock && !$error` → `||` | MT | services never had a failing trigger | UT-158 |
| 12 | 834, 861, 5727 | Inc/DecrementInteger | sub-product flag 0 → ±1 | MT | no kit (component) scenario | UT-143..145 |
| 13 | 191, 828, 855, 5707 | Inc/DecrementInteger, FalseValue | default argument values | MT | tests always passed every argument | UT-165..167 |
| 14 | 5722-5723 | UnwrapTrim | `trim()` removed on typed quantity | MT | quantity with spaces from the form untested | UT-160 |
| 15 | 195-196 (API) | Ternary | eat-by/sell-by conversion swapped | WA | dates never asserted → revealed **DEF-03** | UT-164 |
| 16 | 200 (API) | LessThanOrEqualTo | `<= 0` → `< 0` | MT | unknown product via API untested | UT-162 |
| 17 | 205 (API) | Concat | message prefix order | WA | message not compared | UT-171 |
| 18 | 307, 339, 438, 450 | MethodCallRemoval | `$langs->load(...)` removed | WA | test bootstrap pre-loaded translations | bootstrap now loads only `main`; UT-168/169/134 |

### 3.2 Remaining 57 survivors — all equivalent

| # | Line(s) | Mutator | Mutation | Why EQUIVALENT |
|---|---|---|---|---|
| E1 | 503, 529, 577, 615 (8) | Inc/DecrementInteger | `$error = -1` → `-2` etc. | Only truthiness of `$error` is used; `_create()` always returns −6 on error. |
| E2 | 596, 637, 644 (3) | Increment | `$error++` → `$error--` | 0−1 = −1 is truthy like +1. |
| E3 | 294 | IncrementInteger | `$movestock = 1` → `2` | Only truthiness used. |
| E4 | 509, 512, 522, 534 (4) | Inc/DecrementInteger | initial `$oldqtywarehouse`, `$alreadyarecord`, `$newpmp` | Overwritten before use, or only compared with `> 0` where −1 ≡ 0 and 2 ≡ 1. |
| E5 | 336, 365 (6) | DecrementInteger | `dol_mktime(-1, …)` | `dol_mktime()` maps −1 to 0 (functions.lib.php:3529). |
| E6 | 354, 382 (2) | LessThanOrEqualTo | `$result <= 0` → `< 0` | `Productlot::update()` returns 1 or a negative number, never 0. |
| E7 | 395-396 (6) | LogicalNot/Ternary/Inc/Dec | lot `origin`, `origin_id` | `Productlot::create()` does not persist origin fields → unobservable. |
| E8 | 426 (2) | CastString | `(string) $batch` removed | PHP 8 compares numeric strings numerically with or without the cast. |
| E9 | 430 | IncrementInteger | `$foundforbatch = 2` | truthiness only. |
| E10 | 434 | Break_ | `break` → `continue` | lot numbers are array keys (unique): no second match possible. |
| E11 | 481-484 (4) | ConcatOperandRemoval | leading `" "` in SQL | SQL whitespace is insignificant (same statement for the DB). |
| E12 | 488, 565, 607 (4) | CastFloat | `(float)` removed | inputs are already numeric strings produced by `price2num()`/DB; PHP prints the same text. |
| E13 | 526 | MethodCallRemoval | `$this->db->free()` | memory release only. |
| E14 | 541 | GreaterThanOrEqualTo | `$oldqty >= 0` → `> 0` | at 0 both branches give 0. |
| E15 | 630 (2) | Inc/DecrementInteger | price passed to `_createSubProduct()` | the callee ignores it and hard-codes 0 (line 791). |
| E16 | 191, 828, 855 (3) | DecrementInteger | `$id_product_batch = -1` | used only in `if ($id_product_batch > 0)`: −1 ≡ 0. |
| E17 | 5727 (2) | Inc/DecrementInteger | `id_product_batch` 0 → ±1 in `correct_stock()` | `correct_stock()` passes no lot, so lot products fail earlier (−2) and plain products never reach `createBatch()`. |
| E18 | 5722-5723 (3) | CastString / ConcatOperandRemoval | `trim((string)$n)` → `trim($n)`; `"+".$n` → `$n` | `trim()` casts; `(float)"+5"` = `(float)"5"`. |
| E19 | API 176 (2) | Inc/DecrementInteger | `$origin_id = 0` → ±1 | when `origin_type` is empty `_create()` forces origin id 0. |
| E20 | API 187, 190 (2) | GreaterThanOrEqualTo | `$qty >= 0` → `> 0` | qty 0 is rejected 4 lines earlier; never reaches this test. |

Total equivalent = 57 ⇒ the maximum reachable MSI with these operators is (684 killed + 1 time-out)/742 = **92.3 %**, which we reach.

## 4. CI thresholds (justified from the evidence)

| Gate | Threshold | Justification |
|---|---|---|
| Statement + branch coverage of the 5 methods | **100 %** | Required by the brief; achieved; any new uncovered branch = missing test. |
| Infection MSI / Covered MSI | **≥ 90 %** | Measured 92.3 % with 57 documented equivalent mutants (7.7 % unkillable). 90 % leaves ~2 pts (≈ 17 mutants) for timing noise (1 time-out observed) while any regression that lets ≥ 18 more mutants escape blocks the PR. |
| SonarQube quality gate | "Sonar way" on **new code** | Legacy upstream code has known debt (see static-analysis report); gating new code only prevents us from adding debt without failing on upstream history. |
