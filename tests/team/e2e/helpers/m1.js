// Helpers for UC3 (transfer) and UC4 (history) — Member 1 (24i-3029).
// Re-uses the shared helpers of 24i-3073 (login, API calls, stock cell) and adds the second warehouse,
// the transfer form and the movement list.
const { expect } = require('@playwright/test');
const d = require('./dolibarr');

// Dolibarr keeps the warehouse name in the `ref` column (unique); the API maps `label` onto it.
const XFER = { label: 'SQE Transfer Warehouse' };

/** Id of the transfer target warehouse; created through the API on first use. */
async function transferWarehouse(request) {
  const found = await d.apiCall(request, 'GET', `/warehouses?sqlfilters=(t.ref:=:'${XFER.label}')`);
  if (found.status === 200 && Array.isArray(found.body) && found.body.length) return Number(found.body[0].id);
  const r = await d.apiCall(request, 'POST', '/warehouses', { label: XFER.label, statut: 1 });
  expect(r.status, JSON.stringify(r.body)).toBe(200);
  return Number(r.body);
}

/** Receipt (qty > 0) or dispatch (qty < 0) through the API, in any warehouse — test set-up only. */
async function apiMove(request, productId, warehouseId, qty, label = 'E2E setup') {
  const r = await d.apiCall(request, 'POST', '/stockmovements',
    { product_id: productId, warehouse_id: warehouseId, qty, movementlabel: label });
  expect(r.status, JSON.stringify(r.body)).toBe(200);
}

/** Read-back of the stock of one product in one warehouse (0 when there is no line). */
async function apiStockIn(request, productId, warehouseId) {
  const r = await d.apiCall(request, 'GET', `/products/${productId}?includestockdata=1`);
  const row = (r.body.stock_warehouse || {})[String(warehouseId)];
  return row ? Number(row.real) : 0;
}

/** Opens the transfer form through the "Transfer stock" button, like a user. */
async function openTransfer(page, productId) {
  await d.openStockTab(page, productId);
  await page.locator('a.butAction', { hasText: 'Transfer stock' }).first().click();
  await expect(page.locator('input[name="nbpiece"]')).toBeVisible();   // the transfer form's field has no id
}

/** Fills the transfer form (warehouse <select>s are behind select2, so the real element is set). */
async function fillTransfer(page, { from, to, qty, label, inventorycode }) {
  if (from !== undefined) await page.locator('#id_entrepot').selectOption(String(from), { force: true });
  if (to !== undefined) await page.locator('#id_entrepot_destination').selectOption(String(to), { force: true });
  if (qty !== undefined) await page.fill('input[name="nbpiece"]', String(qty));
  if (label !== undefined) await page.fill('input[name="label"]', label);
  if (inventorycode !== undefined) await page.fill('input[name="inventorycode"]', inventorycode);
}

async function saveTransfer(page) {
  await page.locator('input.button-save').click();
  await page.waitForLoadState('load');
}

/** Rows of the movement list (one <tr class="oddeven"> per movement). */
function movementRows(page) {
  return page.locator('table.liste tr.oddeven');
}

module.exports = {
  XFER, transferWarehouse, apiMove, apiStockIn, openTransfer, fillTransfer, saveTransfer, movementRows,
};
