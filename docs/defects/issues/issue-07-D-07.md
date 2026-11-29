**Defect:** D-07 · **Severity:** Major · **Priority:** P2 · **Status:** Fixed in our build (`a11y-fix.sh`), verified by AXE-01 after the fix
**Workflow:** WF1 + WF2 (task screen) · **Tests:** AXE-01 (`tests/team/e2e/accessibility.spec.js`) · **Risk:** R10 · **Pareto category:** UI / accessibility

**Environment:** Dolibarr 20.0.0 (Docker `dolibarr/dolibarr:20.0.0`, baseline `697bf019`), MariaDB 10.11, after `scripts/reset.sh && scripts/setup.sh && scripts/seed.sh`, `STOCK_ALLOW_NEGATIVE_TRANSFER = 0`. API calls use header `DOLAPIKEY` (admin unless stated).

### Steps to reproduce
1. Product → Stock → *Correct stock*
2. Run `npx playwright test accessibility.spec.js` (axe-core, WCAG 2.1 A/AA)

**Expected:** Every form field has an accessible name.
**Actual:** axe `label` (critical) on `#nbpiece`, `#unitprice`, `input[name=label]`, `#inventorycode`.
**Evidence:** `docs/evidence/m2/axe/axe-correct-stock-form-before.json` → `…-after.json`.

### Root cause (5 Whys)
1. Screen readers announce the fields as "edit text".
2. Captions are printed in a separate `<td>` without `<label for>` (`stockcorrection.tpl.php`).
3. Dolibarr templates rely on the visual table layout.

**Fishbone category:** Code (template markup)
**Corrective action:** `tests/team/accessibility/a11y-fix.sh` adds `<label for>` (diff committed).
**Preventive action:** AXE-01 in CI fails on any critical axe violation (EC-6).

**Triage decision:** Fix

Full write-up: `docs/defects/defect-log.md` (D-07).
