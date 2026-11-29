# Usability & Accessibility Evaluation (Member 2 — 24i-3073)

**Screens (key screen of each use case)**
- S1 — *Correct stock* form: `/product/stock/product.php?id=<id>&action=correction` (task screen of UC1 and UC2)
- S2 — product *Stock* tab: `/product/stock/product.php?id=<id>` (result / postcondition screen)

**Tools:** axe-core 4.x via `@axe-core/playwright` (`tests/team/e2e/accessibility.spec.js`, tags WCAG 2.0/2.1 A+AA + best-practice) and Google Lighthouse (Chrome DevTools, logged in as `admin`; categories Accessibility, Best Practices, SEO).
**Automated task tests:** `uc1-receive.spec.js`, `uc2-dispatch.spec.js` (confirmation shown, BR-2 rejection → correction → success, keyboard-only test).

## 1. Automated task and keyboard tests

| Check | Result |
|---|---|
| UC1 task: receive 30 → stock table shows 30 | pass |
| UC2 task: 19 > 18 rejected; message shown: *"You don't have enough stock from your source warehouse and your setup does not allow negative stocks."* → corrected to 5 → stock 13 | pass — message names the cause (stock in source warehouse) but **does not say how many units are available**; see finding U-1 |
| Keyboard order on S1 | `Warehouse → Add/Delete → Number of units → Unit price → Label → Inventory code → Save`; Enter submits — pass |

## 2. Findings (an issue found by both tools is counted once)

Counts are axe *nodes* on S1 / S2. Priority = user impact × how often the screen is used.

| ID | Rule / audit | Impact | Element(s) | User impact | Proposed fix | Found by | Priority |
|---|---|---|---|---|---|---|---|
| AXE-F1 | `label` | critical | `#nbpiece`, `#unitprice`, `input[name=label]`, `#inventorycode` (S1) | Screen reader says only "edit text" — a blind clerk cannot tell which field is the quantity | `<label for=…>` around each caption (**fixed**, see §3) | axe; Lighthouse "Form elements do not have associated labels" *(confirm)* | **P1** |
| AXE-F2 | `color-contrast` | serious | 18 nodes on S1, 17 on S2 (select2 placeholder, *For sale/For purchase* badges, grey help text) | Low-vision users cannot read status badges and placeholders | Darken theme colours to ≥ 4.5 : 1 (Eldy theme CSS variables) | axe + Lighthouse *(confirm)* | P2 |
| AXE-F3 | `link-name` | serious | top-bar help link `a[target=_blank]`, `.help` icon | Links announced as "link" with no purpose | Add `aria-label`/visually hidden text to icon links | axe + Lighthouse *(confirm)* | P2 |
| AXE-F4 | `aria-input-field-name` | serious | `#select2-searchselectcombo-container` (global search) | Search box has no accessible name | `aria-label="Search"` on the select2 widget | axe | P3 |
| AXE-F5 | `listitem` | serious | `#mainmenutd_home`, `#mainmenutd_products`, … | Menu items not announced as a list / count | Put top-menu `<li>` inside `<ul>` | axe | P3 |
| AXE-F6 | `link-in-text-block` | serious | link inside the product card table | Link only distinguishable by colour | Underline links in text | axe | P3 |
| AXE-F7 | `landmark-one-main`, `region`, `page-has-heading-one` | moderate | whole page | Screen-reader users cannot jump to main content | Add `<main>` and one `<h1>` per page | axe + Lighthouse *(confirm)* | P3 |
| AXE-F8 | `aria-allowed-role` | minor | `ul[role=navigation]` | Little | Use `<nav>` instead of role on `<ul>` | axe | P4 |
| U-1 | usability (task test) | – | BR-2 error message | User has to open the stock tab to find how many units can be dispatched | Add available quantity to the message, e.g. "Only 18 in stock" | Playwright UC2-E1 | P3 |
| LH-… | *Lighthouse-only audits (Best Practices / SEO)* | | | | | Lighthouse | |

## 3. Fix and before/after comparison (screen S1)

Fix: `tests/team/accessibility/a11y-fix.sh apply` — adds `<label for>` to the four captions in `product/stock/tpl/stockcorrection.tpl.php` (diff: `tests/team/accessibility/stockcorrection-labels.diff`).

| Measure | Before | After |
|---|---|---|
| axe rules violated on S1 | 10 | 9 |
| axe **critical** violations on S1 | 1 rule (`label`, 4 elements) | **0** |
| `AXE-01` (exit criterion EC-6: 0 critical) | fails | passes |
| UC1/UC2 Playwright tests on the fixed screen | 12/12 | 12/12 (no regression) |
| Lighthouse Accessibility score S1 | *(fill in)* | *(fill in)* |
| Lighthouse Best Practices / SEO S1 | *(fill in)* | *(fill in)* |

Reports: `build/logs/axe-correct-stock-form-before.json`, `…-after.json`, Playwright HTML report `build/playwright-report/`, Lighthouse HTML exports in `tests/team/accessibility/lighthouse/`.
