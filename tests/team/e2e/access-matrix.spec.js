// Security — access matrix for the two roles (BR-4, FR-8), checked through the browser.
// Owner: 24i-3029 (security, area 3a). First version drafted by 24i-3073; see docs/security/security-report.md §7.
// Each row: role, action, expected, observed, evidence (screenshot attached to the report).
// The full table is also written to build/logs/access-matrix.json for the report.
const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const d = require('./helpers/dolibarr');

const results = [];

/** Denied pages in Dolibarr show "Access denied" (accessforbidden()). */
async function isDenied(page) {
  return (await page.getByText(/Access denied|not enough permissions/i).count()) > 0;
}

const MATRIX = [
  { id: 'ACC-01', role: 'clerk', action: 'View stock tab of a product', url: (p) => `/product/stock/product.php?id=${p}`, expected: 'allowed' },
  { id: 'ACC-02', role: 'clerk', action: 'Receive stock with Correct stock (UC1)', expected: 'allowed', receive: true },
  { id: 'ACC-03', role: 'clerk', action: 'Create a warehouse', url: () => '/product/stock/card.php?action=create', expected: 'denied' },
  { id: 'ACC-04', role: 'clerk', action: 'Open Setup > Modules', url: () => '/admin/modules.php', expected: 'denied' },
  { id: 'ACC-05', role: 'clerk', action: 'Open user management (create user)', url: () => '/user/card.php?action=create', expected: 'denied' },
  { id: 'ACC-06', role: 'manager', action: 'Create a warehouse', url: () => '/product/stock/card.php?action=create', expected: 'allowed' },
  { id: 'ACC-07', role: 'manager', action: 'Open Setup > Modules', url: () => '/admin/modules.php', expected: 'allowed' },
  { id: 'ACC-08', role: 'manager', action: 'Receive stock with Correct stock (UC1)', expected: 'allowed', receive: true },
];

test.describe('Access matrix (2 roles)', () => {
  for (const row of MATRIX) {
    test(`${row.id} ${row.role}: ${row.action} -> ${row.expected}`, async ({ page, request }, testInfo) => {
      const product = await d.newProduct(request);
      await d.login(page, row.role);
      let observed;

      if (row.receive) {
        await d.openStockTab(page, product.id);
        const button = page.locator('a.butAction', { hasText: 'Correct stock' });
        if ((await button.count()) === 0) {
          observed = 'denied';                     // button missing or shown as butActionRefused
        } else {
          await d.openCorrection(page, product.id);
          await d.fillCorrection(page, { direction: 'add', qty: 2 });
          await d.save(page);
          observed = (await d.apiStock(request, product.id)) === 2 ? 'allowed' : 'denied';
        }
      } else {
        await page.goto(row.url(product.id));
        observed = (await isDenied(page)) ? 'denied' : 'allowed';
      }

      const shot = await page.screenshot({ fullPage: false });
      await testInfo.attach(`${row.id}-evidence`, { body: shot, contentType: 'image/png' });
      results.push({ ...row, url: undefined, observed, evidence: `Playwright report: ${row.id}-evidence`, page: page.url() });

      expect(observed, `${row.role} / ${row.action}`).toBe(row.expected);
    });
  }

  test.afterAll(() => {
    const out = path.resolve(__dirname, '../../../build/logs/access-matrix.json');
    fs.mkdirSync(path.dirname(out), { recursive: true });
    fs.writeFileSync(out, JSON.stringify(results, null, 2));
  });
});
