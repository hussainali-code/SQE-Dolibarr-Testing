// UC1 — Receive stock (WF1). Spec: docs/use-cases/use-cases.md
// Every test starts from a NEW product with zero stock, created through the API,
// and checks the postcondition twice: on screen (Stock tab) and through the API.
const { test, expect } = require('@playwright/test');
const d = require('./helpers/dolibarr');

test.describe('UC1 — Receive stock', () => {
  let product;

  test.beforeEach(async ({ page, request }) => {
    product = await d.newProduct(request);
    await d.login(page, 'manager');
  });

  test('E2E-UC1-M main flow: receive 30 units -> balance 30', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'add', qty: 30 });
    await d.save(page);

    // Result shown to the user
    await expect(d.stockCell(page)).toHaveText('30');
    // Postconditions: shared record + one history row
    expect(await d.apiStock(request, product.id)).toBe(30);
    const rows = await d.apiMovements(request, product.id);
    expect(rows).toHaveLength(1);
    expect(Number(rows[0].qty)).toBe(30);
  });

  test('E2E-UC1-A1 alternative: custom label is stored on the movement', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'add', qty: 3, label: 'Delivery note DN-42' });
    await d.save(page);

    await expect(d.stockCell(page)).toHaveText('3');
    const rows = await d.apiMovements(request, product.id);
    expect(rows[0].label).toBe('Delivery note DN-42');
  });

  test('E2E-UC1-A2 alternative: Cancel creates nothing', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'add', qty: 30 });
    await page.locator('input[name="cancel"]').click();

    await expect(page.locator('#nbpiece')).toHaveCount(0);       // form closed
    expect(await d.apiStock(request, product.id)).toBe(0);
    expect(await d.apiMovements(request, product.id)).toHaveLength(0);
  });

  test('E2E-UC1-E1 exception: blank quantity -> "Number of units is required"', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'add' });           // no qty
    await d.save(page);

    await expect(page.getByText("Field 'Number of units' is required")).toBeVisible();
    expect(await d.apiStock(request, product.id)).toBe(0);
  });

  test('E2E-UC1-E2 exception: no warehouse -> "Warehouse is required"', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { warehouse: -1, direction: 'add', qty: 5 });
    await d.save(page);

    await expect(page.getByText("Field 'Warehouse' is required")).toBeVisible();
    expect(await d.apiStock(request, product.id)).toBe(0);
  });

  test('E2E-UC1-KB keyboard: focus order reaches required fields then Save, Enter submits', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'add' });           // pre-select warehouse + direction

    // Dolibarr wraps <select> in a select2 widget placed right after it; name the widget
    // after the real <select> (id_entrepot / mouvement) so the order is readable.
    const describe = () => page.evaluate(() => {
      const e = document.activeElement;
      if (!e) return '';
      const s2 = e.closest('.select2-container');
      if (s2 && s2.previousElementSibling) return s2.previousElementSibling.id;
      return e.id || e.name || e.tagName.toLowerCase();
    });

    // Robustness (it failed once in CI on timing): wait until select2 has built the widget,
    // focus it, and check the focus really landed there before walking with Tab.
    const warehouseWidget = page.locator('#id_entrepot + .select2-container .select2-selection');
    await expect(warehouseWidget).toBeVisible();
    await warehouseWidget.focus();
    await expect.poll(describe).toBe('id_entrepot');

    const visited = ['id_entrepot'];
    for (let i = 0; i < 60 && visited[visited.length - 1] !== 'save'; i++) {
      const current = visited[visited.length - 1];
      if (current === 'nbpiece') {
        await page.keyboard.type('25');
        await expect(page.locator('#nbpiece')).toHaveValue('25');
      }
      await page.keyboard.press('Tab');
      // wait for the focus to actually move instead of reading it immediately
      await expect.poll(describe, { timeout: 2_000 }).not.toBe(current);
      visited.push(await describe());
    }
    console.log('Keyboard focus order:', visited.join(' -> '));

    // Required fields and the submit button are reached, in the order shown on screen
    const pos = (name) => visited.indexOf(name);
    expect(pos('id_entrepot')).toBe(0);
    expect(pos('mouvement')).toBeGreaterThan(pos('id_entrepot'));
    expect(pos('nbpiece')).toBeGreaterThan(pos('mouvement'));
    expect(pos('save')).toBeGreaterThan(pos('nbpiece'));

    // The keyboard alone submits the form: wait for the POST answer, not for "load"
    // (the old page is already loaded, so waitForLoadState returned too early before).
    const submitted = page.waitForResponse((r) =>
      r.request().method() === 'POST' && r.url().includes('/product/stock/product.php'));
    await page.keyboard.press('Enter');
    await submitted;
    await expect(d.stockCell(page)).toHaveText('25', { timeout: 15_000 });
    await expect.poll(() => d.apiStock(request, product.id)).toBe(25);
  });
});
