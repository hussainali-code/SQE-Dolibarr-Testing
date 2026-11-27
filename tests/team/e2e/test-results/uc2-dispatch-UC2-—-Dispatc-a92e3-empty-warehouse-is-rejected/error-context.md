# Instructions

- Following Playwright test failed.
- Explain why, be concise, respect Playwright best practices.
- Provide a snippet of code with the fix, if possible.

# Test info

- Name: uc2-dispatch.spec.js >> UC2 — Dispatch stock >> E2E-UC2-E2 exception (BR-3): dispatch from an empty warehouse is rejected
- Location: uc2-dispatch.spec.js:66:3

# Error details

```
Error: expect(locator).toBeVisible() failed

Locator: getByText(/enough stock/i).first()
Expected: visible
Timeout: 5000ms
Error: element(s) not found

Call log:
  - Expect "toBeVisible" getByText(/enough stock/i).first() with timeout 5000ms
  - waiting for getByText(/enough stock/i).first()

```

```yaml
- banner:
  - navigation:
    - listitem:
      - link "":
        - /url: /index.php?mainmenu=home&leftmenu=home
      - link "Home":
        - /url: /index.php?mainmenu=home&leftmenu=home
    - listitem:
      - link "":
        - /url: /product/index.php?mainmenu=products&leftmenu=
      - link "Products":
        - /url: /product/index.php?mainmenu=products&leftmenu=
    - listitem:
      - link "":
        - /url: /core/tools.php?mainmenu=tools&leftmenu=
      - link "Tools":
        - /url: /core/tools.php?mainmenu=tools&leftmenu=
  - link "":
    - /url: /product/stock/product.php?id=155&optioncss=print
  - link " ":
    - /url: http://wiki.dolibarr.org/index.php/Module_Products
  - text: 20.0.0
  - link "admin ":
    - /url: /user/card.php?id=1
- combobox "Search":
  - textbox: 
- link " My Dashboard":
  - /url: /index.php?mainmenu=home&leftmenu=home
- link " Setup":
  - /url: /admin/index.php?mainmenu=home&leftmenu=setup
- link "Company/Organization ":
  - /url: /admin/company.php?mainmenu=home
- link "Modules/Applications":
  - /url: /admin/modules.php?mainmenu=home
- link "Display":
  - /url: /admin/ihm.php?mainmenu=home
- link "Menus":
  - /url: /admin/menus.php?mainmenu=home
- link "Translation":
  - /url: /admin/translation.php?mainmenu=home
- link "Default values/filters/sorting":
  - /url: /admin/defaultvalues.php?mainmenu=home
- link "Widgets":
  - /url: /admin/boxes.php?mainmenu=home
- link "Alerts":
  - /url: /admin/delais.php?mainmenu=home
- link "Security":
  - /url: /admin/security_other.php?mainmenu=home
- link "Limits and accuracy":
  - /url: /admin/limits.php?mainmenu=home
- link "PDF":
  - /url: /admin/pdf.php?mainmenu=home
- link "Emails":
  - /url: /admin/mails.php?mainmenu=home
- link "SMS":
  - /url: /admin/sms.php?mainmenu=home
- link "Dictionaries":
  - /url: /admin/dict.php?mainmenu=home
- link "Other Setup":
  - /url: /admin/const.php?mainmenu=home
- link " Admin Tools":
  - /url: /admin/tools/index.php?mainmenu=home&leftmenu=admintools
- link " Users & Groups":
  - /url: /user/home.php?leftmenu=users
- text: 
- link "Product":
  - /url: /product/card.php?id=155
- link "Selling prices":
  - /url: /product/price.php?id=155
- link "Stock":
  - /url: /product/stock/product.php?id=155
- link "Related items":
  - /url: /product/stats/facture.php?showmessage=1&id=155
- link "Statistics":
  - /url: /product/stats/card.php?id=155
- link "Notes":
  - /url: /product/note.php?id=155
- link "Linked files":
  - /url: /product/document.php?id=155
- link "Events":
  - /url: /product/messaging.php?id=155
- list:
  - listitem:
    - link "Back to list":
      - /url: /product/list.php?restore_lastsearch_values=1&type=0
  - listitem:
    - link "":
      - /url: /product/stock/product.php?ref=E2E-MWYV4NDV
  - listitem:
    - link "":
      - /url: /product/stock/product.php?ref=KBD-001
- text: For sale For purchase
- img "No photo"
- text: E2E-MWYV4OE0 E2E E2E-MWYV4OE0
- table:
  - rowgroup:
    - row "Cost price  ":
      - cell "Cost price  ":
        - table:
          - rowgroup:
            - row "Cost price  ":
              - cell "Cost price "
              - cell "":
                - link "":
                  - /url: /product/stock/product.php?action=editcost_price&token=1ed3e1b1f427b27af28ffd58334dfe9d&id=155
      - cell
    - row "Weighted average price ":
      - cell "Weighted average price "
      - cell
    - row "Best buying price":
      - cell "Best buying price"
      - cell
    - row "Selling price 0.00":
      - cell "Selling price"
      - cell "0.00"
    - row "Min. selling price 0.00":
      - cell "Min. selling price"
      - cell "0.00"
- table:
  - rowgroup:
    - row "Stock limit for alert   0":
      - cell "Stock limit for alert  ":
        - table:
          - rowgroup:
            - row "Stock limit for alert  ":
              - cell "Stock limit for alert "
              - cell "":
                - link "":
                  - /url: /product/stock/product.php?action=editseuil_stock_alerte&token=1ed3e1b1f427b27af28ffd58334dfe9d&id=155
      - cell "0"
    - row "Desired Stock   0":
      - cell "Desired Stock  ":
        - table:
          - rowgroup:
            - row "Desired Stock  ":
              - cell "Desired Stock "
              - cell "":
                - link "":
                  - /url: /product/stock/product.php?action=editdesiredstock&token=1ed3e1b1f427b27af28ffd58334dfe9d&id=155
      - cell "0"
    - row "Physical Stock  -1  Stocks at date":
      - cell "Physical Stock "
      - cell "-1  Stocks at date":
        - text: "-1 "
        - link "Stocks at date":
          - /url: /product/stock/stockatdate.php?productid=155
    - row "Virtual stock  -1   Virtual stock at a future date":
      - cell "Virtual stock "
      - cell "-1   Virtual stock at a future date":
        - text: "-1  "
        - link "Virtual stock at a future date":
          - /url: /product/stock/stockatdate.php?mode=future&productid=155
    - row "Latest movement 11/27/2026 10:53 AM  Full list":
      - cell "Latest movement"
      - cell "11/27/2026 10:53 AM  Full list":
        - text: 11/27/2026 10:53 AM 
        - link "Full list":
          - /url: /product/stock/movement_list.php?idproduct=155
- link "Transfer stock":
  - /url: /product/stock/product.php?id=155&action=transfert&token=1ed3e1b1f427b27af28ffd58334dfe9d
- link "Correct stock":
  - /url: /product/stock/product.php?id=155&action=correction&token=1ed3e1b1f427b27af28ffd58334dfe9d
- table:
  - rowgroup:
    - row "Warehouse Number of units Weighted average price  Input stock value Selling Unit Price Value for sell":
      - cell "Warehouse"
      - cell "Number of units"
      - cell "Weighted average price "
      - cell "Input stock value"
      - cell "Selling Unit Price"
      - cell "Value for sell"
      - cell
      - cell
    - row " SQE Test Warehouse -1  0.00 0.00":
      - cell " SQE Test Warehouse":
        - link " SQE Test Warehouse":
          - /url: /product/stock/card.php?id=1
      - cell "-1 "
      - cell
      - cell
      - cell "0.00"
      - cell "0.00"
      - cell
      - cell
    - 'row "Total: -1 0.00 0.00"':
      - cell "Total:"
      - cell "-1"
      - cell
      - cell
      - cell "0.00"
      - cell "0.00"
      - cell
      - cell
- log
- log
- log
- log
- log
- log
- log
- log
- log
- log
- log
- log
- log
- log
- log
- log
- log
- log
```

# Test source

```ts
  1  | // UC2 — Dispatch stock (WF2). Spec: docs/use-cases/use-cases.md
  2  | // Precondition of every test: a new product that already has 10 (or 6) units in WH-TEST.
  3  | const { test, expect } = require('@playwright/test');
  4  | const d = require('./helpers/dolibarr');
  5  | 
  6  | test.describe('UC2 — Dispatch stock', () => {
  7  |   let product;
  8  | 
  9  |   test.beforeEach(async ({ page, request }) => {
  10 |     product = await d.newProduct(request);
  11 |     await d.apiReceive(request, product.id, 10);          // UC1 postcondition = UC2 precondition
  12 |     await d.login(page, 'manager');
  13 |   });
  14 | 
  15 |   test('E2E-UC2-M main flow: dispatch 4 of 10 -> balance 6', async ({ page, request }) => {
  16 |     await d.openCorrection(page, product.id);
  17 |     await d.fillCorrection(page, { direction: 'delete', qty: 4 });
  18 |     await d.save(page);
  19 | 
  20 |     await expect(d.stockCell(page)).toHaveText('6');
  21 |     expect(await d.apiStock(request, product.id)).toBe(6);
  22 |     const rows = await d.apiMovements(request, product.id);
  23 |     expect(Number(rows[0].qty)).toBe(-4);
  24 |   });
  25 | 
  26 |   test('E2E-UC2-A1 alternative (BVA at the limit): dispatch the whole balance -> 0', async ({ page, request }) => {
  27 |     await d.openCorrection(page, product.id);
  28 |     await d.fillCorrection(page, { direction: 'delete', qty: 10 });
  29 |     await d.save(page);
  30 | 
  31 |     expect(await d.apiStock(request, product.id)).toBe(0);
  32 |     await expect(d.stockCell(page)).toHaveCount(0);       // Dolibarr removes the empty row
  33 |   });
  34 | 
  35 |   test('E2E-UC2-A2 alternative: Cancel creates nothing', async ({ page, request }) => {
  36 |     await d.openCorrection(page, product.id);
  37 |     await d.fillCorrection(page, { direction: 'delete', qty: 4 });
  38 |     await page.locator('input[name="cancel"]').click();
  39 | 
  40 |     expect(await d.apiStock(request, product.id)).toBe(10);
  41 |     expect(await d.apiMovements(request, product.id)).toHaveLength(1);   // only the set-up receipt
  42 |   });
  43 | 
  44 |   test('E2E-UC2-E1 exception (BR-2): 7 > 6 rejected with a clear message, then corrected to 1', async ({ page, request }) => {
  45 |     await d.apiReceive(request, product.id, -4);          // balance 6, like the brief's example
  46 | 
  47 |     // 1. Submit a value the business rule rejects
  48 |     await d.openCorrection(page, product.id);
  49 |     await d.fillCorrection(page, { direction: 'delete', qty: 7 });
  50 |     await d.save(page);
  51 | 
  52 |     // 2. The error explains what to correct (not enough stock in the source warehouse)
  53 |     const error = page.getByText(/enough stock/i).first();
  54 |     await expect(error).toBeVisible();
  55 |     console.log('BR-2 error shown to user:', (await error.textContent()).trim());
  56 |     expect(await d.apiStock(request, product.id)).toBe(6);
  57 | 
  58 |     // 3. Correct the value and verify success
  59 |     await d.openCorrection(page, product.id);
  60 |     await d.fillCorrection(page, { direction: 'delete', qty: 1 });
  61 |     await d.save(page);
  62 |     await expect(d.stockCell(page)).toHaveText('5');
  63 |     expect(await d.apiStock(request, product.id)).toBe(5);
  64 |   });
  65 | 
  66 |   test('E2E-UC2-E2 exception (BR-3): dispatch from an empty warehouse is rejected', async ({ page, request }) => {
  67 |     // Known defect D-01: Dolibarr accepts this and the stock becomes -1.
  68 |     test.fail(true, 'D-01 negative-stock rule bypassed when the warehouse balance is 0');
  69 |     await d.apiReceive(request, product.id, -10);         // balance 0 (state EMPTY)
  70 | 
  71 |     await d.openCorrection(page, product.id);
  72 |     await d.fillCorrection(page, { direction: 'delete', qty: 1 });
  73 |     await d.save(page);
  74 | 
> 75 |     await expect(page.getByText(/enough stock/i).first()).toBeVisible({ timeout: 5_000 });
     |                                                           ^ Error: expect(locator).toBeVisible() failed
  76 |     expect(await d.apiStock(request, product.id)).toBe(0);
  77 |   });
  78 | 
  79 |   test('E2E-UC2-E3 exception: blank quantity -> "Number of units is required"', async ({ page, request }) => {
  80 |     await d.openCorrection(page, product.id);
  81 |     await d.fillCorrection(page, { direction: 'delete' });
  82 |     await d.save(page);
  83 | 
  84 |     await expect(page.getByText("Field 'Number of units' is required")).toBeVisible();
  85 |     expect(await d.apiStock(request, product.id)).toBe(10);
  86 |   });
  87 | });
  88 | 
```