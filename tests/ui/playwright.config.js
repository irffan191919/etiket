// Playwright configuration for the eTiket UI tests.
//   cd tests/ui && npx playwright test            (headless, uses the installed Microsoft Edge)
//   npx playwright test --headed                   (watch it)
//   ETIKET_BASE_URL=http://eticket.test npx playwright test
// The database is snapshotted before the run and restored after it (see global-setup.js / global-teardown.js).
const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
  testDir: './specs',
  timeout: 60_000,
  expect: { timeout: 10_000 },
  workers: 1,                 // the flows share one database; run them one after another
  retries: 0,
  reporter: [['list'], ['html', { open: 'never', outputFolder: 'report' }]],
  globalSetup: require.resolve('./global-setup.js'),
  globalTeardown: require.resolve('./global-teardown.js'),
  use: {
    baseURL: process.env.ETIKET_BASE_URL || 'http://localhost',
    channel: 'msedge',        // the Edge already on the machine; no browser download needed
    headless: true,
    locale: 'ms-MY',
    viewport: { width: 1366, height: 850 },
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
});
