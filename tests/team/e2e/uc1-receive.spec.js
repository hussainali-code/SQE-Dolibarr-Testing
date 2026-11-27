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

  test('E2E-UC1-M main flow: receive 10 units -> balance 10', async ({ page, request }) => {
    await d.openCorrection(page, product.id);
    await d.fillCorrection(page, { direction: 'add', qty: 10 });
    await d.save(page);

    // Result shown to the user
    await expect(d.stockCell(page)).toHaveText('10');
    // Postconditions: shared record + one history row
    expect(await d.apiStock(request, product.id)).toBe(10);
    const rows = await d.apiMovements(request, product.id);
    expect(rows).toHaveLength(1);
    expect(Number(rows[0].qty)).toBe(10);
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
    await d.fillCorrection(page, { direction: 'add', qty: 10 });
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

    // Start just before the form: focus the warehouse widget, then walk with Tab only.
    // Dolibarr wraps <select> in a select2 widget placed right after it; name the widget
    // after the real <select> (id_entrepot / mouvement) so the order is readable.
    const describe = () => page.evaluate(() => {
      const e = document.activeElement;
      if (!e) return '';
      const s2 = e.closest('.select2-container');
      if (s2 && s2.previousElementSibling) return s2.previousElementSibling.id;
      return e.id || e.name || e.tagName.toLowerCase();
    });
    await page.locator('#id_entrepot + .select2-container .select2-selection').focus();
    const visited = [await describe()];
    for (let i = 0; i < 60 && visited[visited.length - 1] !== 'save'; i++) {
      if (visited[visited.length - 1] === 'nbpiece') await page.keyboard.type('7');
      await page.keyboard.press('Tab');
      visited.push(await describe());
    }
    console.log('Keyboard focus order:', visited.join(' -> '));

    // Required fields and the submit button are reached, in the order shown on screen
    const pos = (name) => visited.indexOf(name);
    expect(pos('id_entrepot')).toBe(0);
    expect(pos('mouvement')).toBeGreaterThan(pos('id_entrepot'));
    expect(pos('nbpiece')).toBeGreaterThan(pos('mouvement'));
    expect(pos('save')).toBeGreaterThan(pos('nbpiece'));

    // The keyboard alone submits the form
    await page.keyboard.press('Enter');
    await page.waitForLoadState('load');
    await expect(d.stockCell(page)).toHaveText('7');
    expect(await d.apiStock(request, product.id)).toBe(7);
  });
});
