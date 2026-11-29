// UC2 — Dispatch stock (WF2). Spec: docs/use-cases/use-cases.md
// Precondition of every test: a new product that already has 30 (or 18) units in WH-TEST.
const { test, expect } = require('@playwright/test');
const d = require('./helpers/dolibarr');

test.describe('UC2 — Dispatch stock', () => {
  let product;

  test.beforeEach(async ({ page, request }) => {
    product = await d.newProduct(request);
    await d.apiReceive(request, product.id, 30);          // UC1 postcondition = UC2 precondition
    await d.login(page, 'manager');
  });

  test('E2E-UC2-M main flow: dispatch 12 of 30 -> balance 18', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'delete', qty: 12 });
    await d.save(page);

    await expect(d.stockCell(page)).toHaveText('18');
    expect(await d.apiStock(request, product.id)).toBe(18);
    const rows = await d.apiMovements(request, product.id);
    expect(Number(rows[0].qty)).toBe(-12);
  });

  test('E2E-UC2-A1 alternative (BVA at the limit): dispatch the whole balance -> 0', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'delete', qty: 30 });
    await d.save(page);

    expect(await d.apiStock(request, product.id)).toBe(0);
    await expect(d.stockCell(page)).toHaveCount(0);       // Dolibarr removes the empty row
  });

  test('E2E-UC2-A2 alternative: Cancel creates nothing', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'delete', qty: 12 });
    await page.locator('input[name="cancel"]').click();

    expect(await d.apiStock(request, product.id)).toBe(30);
    expect(await d.apiMovements(request, product.id)).toHaveLength(1);   // only the set-up receipt
  });

  test('E2E-UC2-E1 exception (BR-2): 19 > 18 rejected with a clear message, then corrected to 5', async ({ page, request }) => {
    await d.apiReceive(request, product.id, -12);         // balance 18

    // 1. Submit a value the business rule rejects
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'delete', qty: 19 });
    await d.save(page);

    // 2. The error explains what to correct (not enough stock in the source warehouse)
    const error = page.getByText(/enough stock/i).first();
    await expect(error).toBeVisible();
    console.log('BR-2 error shown to user:', (await error.textContent()).trim());
    expect(await d.apiStock(request, product.id)).toBe(18);

    // 3. Correct the value and verify success
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'delete', qty: 5 });
    await d.save(page);
    await expect(d.stockCell(page)).toHaveText('13');
    expect(await d.apiStock(request, product.id)).toBe(13);
  });

  test('E2E-UC2-E2 exception (BR-3): dispatch from an empty warehouse is rejected', async ({ page, request }) => {
    // Known defect D-01: Dolibarr accepts this and the stock becomes -1.
    test.fail(true, 'D-01 negative-stock rule bypassed when the warehouse balance is 0');
    await d.apiReceive(request, product.id, -30);         // balance 0 (state EMPTY)

    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'delete', qty: 1 });
    await d.save(page);

    await expect(page.getByText(/enough stock/i).first()).toBeVisible({ timeout: 5_000 });
    expect(await d.apiStock(request, product.id)).toBe(0);
  });

  test('E2E-UC2-E3 exception: blank quantity -> "Number of units is required"', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'delete' });
    await d.save(page);

    await expect(page.getByText("Field 'Number of units' is required")).toBeVisible();
    expect(await d.apiStock(request, product.id)).toBe(30);
  });
});
