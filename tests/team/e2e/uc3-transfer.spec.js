// UC3 — Transfer stock between warehouses (Member 1, 24i-3029). Spec: docs/use-cases/use-cases.md
// Precondition of every test: a new product with 30 units in WH-TEST and none in WH-XFER.
// Every test asserts the message shown AND the postcondition, read back through the API.
const { test, expect } = require('@playwright/test');
const d = require('./helpers/dolibarr');
const m = require('./helpers/m1');

const SRC = d.WAREHOUSE_ID;

test.describe('UC3 — Transfer stock between warehouses', () => {
  let product;
  let dst;

  test.beforeEach(async ({ page, request }) => {
    dst = await m.transferWarehouse(request);
    product = await d.newProduct(request);
    await m.apiMove(request, product.id, SRC, 30);
    await d.login(page, 'manager');
  });

  async function balances(request) {
    return [await m.apiStockIn(request, product.id, SRC), await m.apiStockIn(request, product.id, dst)];
  }

  test('E2E-UC3-M main flow: transfer 12 of 30 -> 18 / 12, total unchanged', async ({ page, request }) => {
    await m.openTransfer(page, product.id);
    await m.fillTransfer(page, { from: SRC, to: dst, qty: 12 });
    await m.saveTransfer(page);

    await expect(d.stockCell(page, SRC)).toHaveText('18');
    await expect(d.stockCell(page, dst)).toHaveText('12');
    expect(await balances(request)).toEqual([18, 12]);
    const moves = (await d.apiMovements(request, product.id)).slice(0, 2).map((r) => Number(r.qty)).sort((a, b) => a - b);
    expect(moves).toEqual([-12, 12]);                      // one dispatch + one receipt
  });

  test('E2E-UC3-A1 alternative (BVA at the limit): transfer the whole balance 30 -> 0 / 30', async ({ page, request }) => {
    await m.openTransfer(page, product.id);
    await m.fillTransfer(page, { from: SRC, to: dst, qty: 30 });
    await m.saveTransfer(page);

    await expect(d.stockCell(page, SRC)).toHaveCount(0);   // empty source line is removed
    await expect(d.stockCell(page, dst)).toHaveText('30');
    expect(await balances(request)).toEqual([0, 30]);
  });

  test('E2E-UC3-A2 alternative: label and inventory code are stored on both movements', async ({ page, request }) => {
    await m.openTransfer(page, product.id);
    await m.fillTransfer(page, { from: SRC, to: dst, qty: 5, label: 'Rebalance aisle 3', inventorycode: 'INV-M1-001' });
    await m.saveTransfer(page);

    expect(await balances(request)).toEqual([25, 5]);
    const moves = (await d.apiMovements(request, product.id)).filter((r) => r.inventorycode === 'INV-M1-001');
    expect(moves).toHaveLength(2);
    for (const r of moves) expect(r.label).toBe('Rebalance aisle 3');
  });

  test('E2E-UC3-A3 alternative: Cancel creates nothing', async ({ page, request }) => {
    await m.openTransfer(page, product.id);
    await m.fillTransfer(page, { from: SRC, to: dst, qty: 12 });
    await page.locator('input[name="cancel"]').click();
    await page.waitForLoadState('load');

    expect(await balances(request)).toEqual([30, 0]);
    expect(await d.apiMovements(request, product.id)).toHaveLength(1);   // only the set-up receipt
  });

  test('E2E-UC3-E1 exception (BR-2): 31 > 30 rejected, no half transfer', async ({ page, request }) => {
    await m.openTransfer(page, product.id);
    await m.fillTransfer(page, { from: SRC, to: dst, qty: 31 });
    await m.saveTransfer(page);

    await expect(page.getByText("You don't have enough stock from your source warehouse")).toBeVisible();
    expect(await balances(request)).toEqual([30, 0]);
    expect(await d.apiMovements(request, product.id)).toHaveLength(1);
  });

  test('E2E-UC3-E2 exception: source = target rejected', async ({ page, request }) => {
    await m.openTransfer(page, product.id);
    await m.fillTransfer(page, { from: SRC, to: SRC, qty: 12 });
    await m.saveTransfer(page);

    await expect(page.getByText('Source and target warehouses must differs')).toBeVisible();
    expect(await balances(request)).toEqual([30, 0]);
    expect(await d.apiMovements(request, product.id)).toHaveLength(1);
  });

  test('E2E-UC3-E3 exception: blank quantity -> "Number of units" is required', async ({ page, request }) => {
    await m.openTransfer(page, product.id);
    await m.fillTransfer(page, { from: SRC, to: dst });
    await page.fill('input[name="nbpiece"]', '');
    await m.saveTransfer(page);

    await expect(page.getByText("Field 'Number of units' is required")).toBeVisible();
    expect(await balances(request)).toEqual([30, 0]);
  });
});
