// Playwright config — Member 2 (24i-3073)
// Run from tests/team/e2e:  npx playwright test
const { defineConfig } = require('@playwright/test');
const { loadEnv } = require('./helpers/env');

const env = loadEnv();

module.exports = defineConfig({
  testDir: '.',
  testMatch: /.*\.spec\.js/,
  // Tests change shared data (stock); each test makes its own product, but keep one
  // worker so the run is easy to follow in the report and in ZAP.
  workers: 1,
  timeout: 60_000,
  retries: 0,
  use: {
    baseURL: env.DOLI_BASE_URL || 'http://localhost:8080',
    browserName: 'chromium',
    headless: true,
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
    // Lets the ZAP passive scan see the traffic: set ZAP_PROXY=http://localhost:8090
    proxy: process.env.ZAP_PROXY ? { server: process.env.ZAP_PROXY } : undefined,
  },
  reporter: [
    ['list'],
    ['html', { outputFolder: '../../../build/playwright-report', open: 'never' }],
    ['junit', { outputFile: '../../../build/logs/e2e-junit.xml' }],
  ],
});
