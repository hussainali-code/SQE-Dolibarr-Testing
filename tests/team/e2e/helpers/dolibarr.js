// Page helpers for the Dolibarr stock screens + API helpers for set-up and read-back.
const { expect } = require('@playwright/test');
const { loadEnv } = require('./env');

const env = loadEnv();
const API = `${env.DOLI_BASE_URL || 'http://localhost:8080'}/api/index.php`;
const WAREHOUSE_ID = Number(env.WAREHOUSE_ID || 1);

const USERS = {
  manager: { login: 'admin', password: env.DOLI_ADMIN_PASS || 'Admin@12345', apiKey: env.DOLAPIKEY },
  clerk: { login: 'operator', password: 'Operator@12345', apiKey: env.DOLAPIKEY_OPERATOR },
};

// ── API (used only to prepare data and to read back postconditions) ─────────
async function apiCall(request, method, path, body, key = USERS.manager.apiKey) {
  const res = await request.fetch(`${API}${path}`, {
    method,
    headers: { DOLAPIKEY: key, Accept: 'application/json' },
    data: body,
  });
  return { status: res.status(), body: await res.json().catch(() => null) };
}

/** New product with no stock -> every test starts from a known state. */
async function newProduct(request) {
  const ref = `E2E-${Date.now().toString(36).toUpperCase()}`;
  const r = await apiCall(request, 'POST', '/products',
    { ref, label: `E2E ${ref}`, type: 0, status: 1, status_buy: 1 });
  expect(r.status, JSON.stringify(r.body)).toBe(200);
  return { id: r.body, ref };
}

async function apiReceive(request, productId, qty) {
  const r = await apiCall(request, 'POST', '/stockmovements',
    { product_id: productId, warehouse_id: WAREHOUSE_ID, qty, movementlabel: 'E2E setup' });
  expect(r.status, JSON.stringify(r.body)).toBe(200);
}

/** Postcondition read-back: stock of the product in WH-TEST, from the API. */
async function apiStock(request, productId) {
  const r = await apiCall(request, 'GET', `/products/${productId}?includestockdata=1`);
  const row = (r.body.stock_warehouse || {})[String(WAREHOUSE_ID)];
  return row ? Number(row.real) : 0;
}

async function apiMovements(request, productId) {
  const r = await apiCall(request, 'GET',
    `/stockmovements?sqlfilters=(t.fk_product:=:${productId})&sortfield=t.rowid&sortorder=DESC&limit=100`);
  return r.status === 200 ? r.body : [];
}

// ── UI ──────────────────────────────────────────────────────────────────────
async function login(page, who = 'manager') {
  const u = USERS[who];
  await page.goto('/index.php');
  await page.fill('#username', u.login);
  await page.fill('#password', u.password);
  await page.click('input[type="submit"]');
  await expect(page.locator('#username')).toHaveCount(0);   // login form is gone
}

async function openStockTab(page, productId) {
  await page.goto(`/product/stock/product.php?id=${productId}`);
}

/** Opens the correction form through the button, like a user would. */
async function openCorrection(page, productId) {
  await openStockTab(page, productId);
  await page.locator('a.butAction', { hasText: 'Correct stock' }).first().click();
  await expect(page.locator('#nbpiece')).toBeVisible();
}

/**
 * Fills the correction form. direction: 'add' (receive) | 'delete' (dispatch).
 * The warehouse <select> is hidden behind a select2 widget, so its value is set on the
 * real element (that is what the browser submits).
 */
async function fillCorrection(page, { warehouse = WAREHOUSE_ID, direction = 'add', qty, label }) {
  await page.locator('#id_entrepot').selectOption(String(warehouse), { force: true });
  await page.locator('#mouvement').selectOption(direction === 'add' ? '0' : '1', { force: true });
  if (qty !== undefined) await page.fill('#nbpiece', String(qty));
  if (label !== undefined) await page.fill('input[name="label"]', label);
}

async function save(page) {
  await page.locator('input[name="save"]').click();
  await page.waitForLoadState('load');
}

/** Stock shown in the "SQE Test Warehouse" row of the Stock tab (0 when there is no row). */
function stockCell(page, warehouse = WAREHOUSE_ID) {
  return page.locator(`tr.oddeven:has(a[href*="stock/card.php?id=${warehouse}"]) td.right`).first();
}

/** Dolibarr shows messages with jnotify (green = ok, red = error). */
function errorMessage(page) {
  return page.locator('.jnotify-container .jnotify-notification-error, .jnotify-container .jnotify-message:visible');
}

module.exports = {
  USERS, WAREHOUSE_ID, apiCall, newProduct, apiReceive, apiStock, apiMovements,
  login, openStockTab, openCorrection, fillCorrection, save, stockCell, errorMessage,
};
