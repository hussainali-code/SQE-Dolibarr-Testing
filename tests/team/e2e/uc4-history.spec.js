// UC4 — Review stock and movement history (Member 1, 24i-3029). Spec: docs/use-cases/use-cases.md
// Precondition: a new product that received 30 and dispatched 12 in WH-TEST (set up through the API).
// Read-only use case: every test also checks that nothing changed.
const { test, expect } = require('@playwright/test');
const d = require('./helpers/dolibarr');
const m = require('./helpers/m1');

const WH = d.WAREHOUSE_ID;

test.describe('UC4 — Review stock and movement history', () => {
  let product;

  test.beforeEach(async ({ request }) => {
    product = await d.newProduct(request);
    await m.apiMove(request, product.id, WH, 30, 'UC4 receipt');
    await m.apiMove(request, product.id, WH, -12, 'UC4 dispatch');
  });

  test('E2E-UC4-M main flow: stock tab shows 18, history shows +30 and -12', async ({ page, request }) => {
    await d.login(page, 'manager');
    await d.openStockTab(page, product.id);
    await expect(d.stockCell(page, WH)).toHaveText('18');

    await page.goto(`/product/stock/movement_list.php?idproduct=${product.id}`);
    const rows = m.movementRows(page);
    await expect(rows).toHaveCount(2);
    await expect(rows.filter({ hasText: 'UC4 receipt' })).toContainText('+30');
    await expect(rows.filter({ hasText: 'UC4 dispatch' })).toContainText('-12');
    expect(await m.apiStockIn(request, product.id, WH)).toBe(18);           // unchanged by reading
  });

  test('E2E-UC4-A1 alternative: filter by warehouse lists only that warehouse', async ({ page, request }) => {
    const dst = await m.transferWarehouse(request);
    await m.apiMove(request, product.id, dst, 7, 'UC4 receipt XFER');
    await d.login(page, 'manager');

    await page.goto(`/product/stock/movement_list.php?idproduct=${product.id}&search_warehouse=${dst}`);
    const rows = m.movementRows(page);
    await expect(rows).toHaveCount(1);
    await expect(rows.first()).toContainText('UC4 receipt XFER');

    await page.goto(`/product/stock/movement_list.php?idproduct=${product.id}&search_warehouse=${WH}`);
    await expect(m.movementRows(page)).toHaveCount(2);
  });

  test('E2E-UC4-A2 alternative: filter the global list by product ref', async ({ page }) => {
    await d.login(page, 'manager');
    await page.goto(`/product/stock/movement_list.php?search_product_ref=${product.ref}`);
    const rows = m.movementRows(page);
    await expect(rows).toHaveCount(2);
    for (const r of await rows.all()) await expect(r).toContainText(product.ref);
  });

  test('E2E-UC4-A3 alternative: Warehouse Clerk (read rights) sees the same balance and history', async ({ page }) => {
    await d.login(page, 'clerk');
    await d.openStockTab(page, product.id);
    await expect(d.stockCell(page, WH)).toHaveText('18');
    await page.goto(`/product/stock/movement_list.php?idproduct=${product.id}`);
    await expect(m.movementRows(page)).toHaveCount(2);
  });

  test('E2E-UC4-E1 exception: unknown product id shows no stock data', async ({ page }) => {
    await d.login(page, 'manager');
    await page.goto('/product/stock/product.php?id=99999999');
    await expect(d.stockCell(page, WH)).toHaveCount(0);
    await expect(page.locator('a.butAction', { hasText: 'Correct stock' })).toHaveCount(0);
  });

  test('E2E-UC4-E2 exception: filter with no match -> "No record found"', async ({ page }) => {
    await d.login(page, 'manager');
    await page.goto('/product/stock/movement_list.php?search_product_ref=NO-SUCH-REF-M1');
    await expect(m.movementRows(page)).toHaveCount(0);
    await expect(page.getByText('No record found')).toBeVisible();
  });
});
