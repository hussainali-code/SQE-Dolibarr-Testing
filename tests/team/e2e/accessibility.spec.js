// Accessibility — full axe-core scan of the key screen of each use case.
//   UC1/UC2 key screen: Correct stock form   (/product/stock/product.php?id=X&action=correction)
//   Result screen:      product Stock tab    (/product/stock/product.php?id=X)
// Every violation is written to build/logs/axe-<screen>.json for the findings table
// (element, impact, help). The test fails only on CRITICAL violations (exit criterion EC-6).
const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const d = require('./helpers/dolibarr');

const LABEL = process.env.AXE_LABEL || 'before';     // run again with AXE_LABEL=after once fixed

async function scan(page, name, testInfo) {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice'])
    .analyze();

  const summary = results.violations.map((v) => ({
    id: v.id, impact: v.impact, help: v.help, helpUrl: v.helpUrl,
    count: v.nodes.length, elements: v.nodes.map((n) => n.target.join(' ')).slice(0, 10),
  }));
  const out = path.resolve(__dirname, `../../../build/logs/axe-${name}-${LABEL}.json`);
  fs.mkdirSync(path.dirname(out), { recursive: true });
  fs.writeFileSync(out, JSON.stringify(summary, null, 2));
  await testInfo.attach(`axe-${name}-${LABEL}.json`, { path: out, contentType: 'application/json' });

  console.log(`\naxe ${name} (${LABEL}): ${results.violations.length} rule(s) violated`);
  for (const v of summary) console.log(`  [${v.impact}] ${v.id} x${v.count}: ${v.help}`);
  return results.violations;
}

test.describe('axe-core scans', () => {
  let product;
  test.beforeEach(async ({ page, request }) => {
    product = await d.newProduct(request);
    await d.apiReceive(request, product.id, 10);
    await d.login(page, 'manager');
  });

  test('AXE-01 Correct stock form (UC1 + UC2 task screen)', async ({ page }, testInfo) => {
    await d.openCorrection(page, product.id);
    const violations = await scan(page, 'correct-stock-form', testInfo);
    expect(violations.filter((v) => v.impact === 'critical').map((v) => v.id)).toEqual([]);
  });

  test('AXE-02 Product stock tab (result / postcondition screen)', async ({ page }, testInfo) => {
    await d.openStockTab(page, product.id);
    const violations = await scan(page, 'stock-tab', testInfo);
    expect(violations.filter((v) => v.impact === 'critical').map((v) => v.id)).toEqual([]);
  });
});
