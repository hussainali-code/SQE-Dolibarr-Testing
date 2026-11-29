**Defect:** D-08 · **Severity:** Minor · **Priority:** P3 · **Status:** Open
**Workflow:** WF2 · **Tests:** E2E-UC2-E1 · **Risk:** R10 · **Pareto category:** UI / usability

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. Product with stock 18 → *Correct stock* → Delete 19 → Save

**Expected:** The message says how many units are available (e.g. "Only 18 in stock").
**Actual:** "You don't have enough stock from your source warehouse and your setup does not allow negative stocks." — no available quantity.
**Evidence:** Playwright UC2-E1 console log.

### Root cause (5 Whys)
1. The user must open the Stock tab to know what to type.
2. The lang key `qtyToTranferIsNotEnough` has no placeholder for the available quantity.

**Fishbone category:** Requirement (message content)
**Corrective action:** Add the available quantity to the message.
**Preventive action:** Task tests check error-message content.

**Triage decision:** Defer

Full write-up: `docs/defects/defect-log.md` (D-08).
