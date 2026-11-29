**Defect:** D-05 · **Severity:** Minor · **Priority:** P3 · **Status:** Open
**Workflow:** WF1 + WF2 · **Tests:** AT-GEN `qty.*above/below*`, `qty.EP.invalid-fractional`, `type.*` · **Risk:** R03 · **Pareto category:** Input validation

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. `POST /stockmovements {… "qty":1000000}`
2. `POST /stockmovements {… "qty":1.5}` (unit product SQE-CBL-05)
3. `POST /stockmovements {… "qty":1, "type":4}` and `"type":-1`

**Expected:** 400 — outside the team limit A1 (|qty| ≤ 999 999), whole units (A4), type ∈ {0,1,2,3}.
**Actual:** All accepted with **200**.
**Evidence:** pytest XFAIL (D-05 reason) on the listed AT-GEN cases.

### Root cause (5 Whys)
1. Invalid values are stored.
2. Restler annotations give only `{@type int}` / `float`, no `{@min}`, `{@max}`, `{@choice}`.
3. Dolibarr has no business maximum per movement.
4. Units of measure are not checked for whole-unit products.
5. Not considered a validation concern upstream.

**Fishbone category:** Code (missing validation) · Requirement (limits are our assumptions A1/A4)
**Corrective action:** Add `{@choice 0,1,2,3}` for type and range / whole-unit checks for qty.
**Preventive action:** Generated EP/BVA tests from the OpenAPI spec.

**Triage decision:** Won't fix upstream — documented as an endpoint weakness

Full write-up: `docs/defects/defect-log.md` (D-05).
