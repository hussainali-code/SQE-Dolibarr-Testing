# Traceability Matrix

Test ids: **AT** = API/integration (M2, `tests/team/api`), **AT-GEN** = generated EP/BVA cases (`test_generated_inputs.py`), **UT** = unit (M1, `tests/team/unit`), **E2E** = Playwright use-case tests (M2, `tests/team/e2e`).
Unit tests (M1) are code-level: IDs from `tests/team/unit` (see docs/unit-testing/white-box-test-basis.md for the mapping).
Status: ✅ pass · ❌ fails → defect logged (test is `xfail(strict)` until fixed) · ⏳ not yet written.

## Requirements → tests

| FR | Requirement (short) | API / integration | Unit (M1) | E2E | Status | Defect |
|---|---|---|---|---|---|---|
| FR-1 | Accept valid receipt, return id | AT-01, AT-GEN qty valid-positive / BVA 1, 999998, 999999 | UT-01, UT-44, UT-113, UT-130 | E2E-UC1-M, UC1-A1 | ✅ | |
| FR-2 | Stock + exactly qty after receipt | AT-01, AT-07, read-back in every AT-GEN case | UT-01, UT-02, UT-100, UT-160 | E2E-UC1-M, UC1-KB, UC3-M, UC3-A1, UC4-M | ✅ | |
| FR-3 | Movement logged with product, wh, qty, type, label, date, author | AT-02, AT-03 | UT-03, UT-11, UT-12, UT-23, UT-130, UT-131 | E2E-UC1-A1 (label), UC2-M (−4 row), UC3-A2 (label + inventory code on both rows), UC4-M, UC4-A1, UC4-A2 | ✅ | |
| FR-4 | Reject qty 0 / bad ids / bad types; stock unchanged | AT-09, AT-GEN invalid-* (product_id, warehouse_id, qty, type, movementlabel) | UT-40..49, UT-112, UT-132, UT-162 | E2E-UC1-A2, UC1-E1, UC1-E2, UC2-A2, UC2-E3 | ❌ | D-03, D-04, D-05 |
| FR-5 | Accept dispatch ≤ stock, − exactly qty | AT-03, AT-05 balance-1/balance, AT-06 R2, AT-07 | UT-20, UT-21, UT-23, UT-24, UT-27, UT-86, UT-87 | E2E-UC2-M, UC2-A1, UC3-M, UC3-A1 | ✅ | |
| FR-6 | Reject dispatch > stock (also at 0), stock unchanged | AT-04, AT-05 balance+1, AT-06 R3, AT-07 disallowed ×3 | UT-22, UT-25, MCC-1..8, UT-29 (D-01), UT-104, UT-140 | E2E-UC2-E1, UC2-E2, UC3-E1 (31 > 30, no half transfer) | ❌ in the Docker app (D-01 upstream) · ✅ in our patched source (UT-29, PR #18) | D-01 |
| FR-7 | Rejection message says stock is not enough | AT-04 (message), AT-04b (status) | UT-134, UT-135, UT-171 | E2E-UC2-E1 (message shown), UC3-E1 (message shown) | ❌ (status) | D-03, D-08 |
| FR-8 | Auth + rights 1004/1005 | AT-20 … AT-26 | UT-110, UT-172 (D-02) | ACC-01 … ACC-08 (UI allows clerk, API refuses), UC4-A3 (clerk read access) | ❌ | D-02 |
| FR-9 | One request = one record, repeats not merged/lost | AT-08, history count check in every AT-GEN movement case | UT-53..58, UT-136 (rollback, no partial write) | – | ✅ | |

**Requirements coverage (API level):** 9 / 9 FRs have at least one executed test = **100 %**. FRs fully passing: 5 / 9 (FR-1, 2, 3, 5, 9).

## Business rules → technique → tests

| BR | Technique | Tests |
|---|---|---|
| BR-1 qty ≠ 0, \|qty\| ≤ 999 999 | EP + 3-point BVA (−1 000 000 / −999 999 / −999 998, −1 / 0 / 1, 999 998 / 999 999 / 1 000 000) | AT-GEN `createStockMovement.qty.*` · Unit: UT-111..113 (qty −1/0/+1), UT-20..22 (balance 29/30/31) |
| BR-2 reject if C1 ∧ C2 ∧ ¬C3 | Decision table R1–R5 + BVA at the balance (balance−1 / balance / balance+1) | AT-06 (5 rows), AT-05 (3 cases) · Unit: MCC-1..8 + MC/DC pairs (A,B,C), UT-26, UT-140 |
| BR-3 EMPTY / IN_STOCK, no NEGATIVE | State transition: all allowed transitions + one disallowed from each state | AT-07 (4 tests) · Unit: UT-01, UT-02, UT-27, UT-28, UT-29 |
| BR-4 rights 1004 / 1005 | Access matrix, allowed + denied per role | AT-20 … AT-26 · Unit: UT-110, UT-172 |

## Inputs → EP / BVA (generated)

| Endpoint | Inputs covered | EP classes | BVA points |
|---|---|---|---|
| `POST /stockmovements` | product_id, warehouse_id, qty, type, movementlabel | valid, below-min, above-max, excluded 0, fractional, wrong type, not existing, missing, not in enum, too long | min / max / excluded value / maxLength, 3 points each |
| `GET /stockmovements` | limit, page, sortorder | valid, below-min, above-max, fractional, wrong type, not in enum | min / max |
| `GET /products/{id}` | id, includestockdata | valid, below-min, fractional, wrong type, not existing, not in enum | min / enum range |

Total generated: 89 input cases + 3 business-rule boundary cases (counted once each).

## Requirements coverage (final, 29 Nov 2026)

| Measure | Value |
|---|---|
| FRs with at least one executed test at every level that applies | **9 / 9 = 100 %** (EC-5 met) |
| FRs whose tests all pass | 5 / 9 (FR-1, FR-2, FR-3, FR-5, FR-9) |
| FRs failing because of an open defect | FR-4 (D-05), FR-6 (D-01 in the Docker app), FR-7 (D-03, D-08), FR-8 (D-02) |
| Business rules covered by every applicable technique (EP, BVA, decision table, state transition, MCC / MC-DC) | 4 / 4 |
