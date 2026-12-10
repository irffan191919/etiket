const { test, expect } = require('@playwright/test');
const { login, logout, pick, submitTicket, openTicket, expectStatus, confirmIfAsked } = require('../helpers/app');

test('a vendor-system ticket travels user -> Admin -> Ketua Unit -> vendor -> Ketua Unit finishes', async ({ page }) => {
  await login(page, 'zulkifli.omar');
  const reference = await submitTicket(page, { system: 'SISTEM EPBT', module: 'Lesen', description: 'Senarai lesen perniagaan tidak dapat dieksport ke Excel. (ujian UI)' });
  await logout(page);

  await login(page, 'admin');
  const id = await openTicket(page, reference);
  const referForm = page.locator('form:has(input[name="action"][value="refer"])');
  await referForm.locator('label.ku-tile', { hasText: 'Azani Hafizi' }).click();   // the tiles hide the radio input
  await referForm.locator('button[type=submit]').click();
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await expectStatus(page, 'Dengan Ketua Unit');
  await logout(page);

  // The Ketua Unit hands it to the vendor with a reference and an expected date
  await login(page, 'ketuaunit');
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await page.check('#kind-vendor');
  await pick(page, 'assign-vendor', 'epbt', 'ePBT');
  await page.fill('input[name="vendor_ref"]', 'UI-2610');
  const expected = new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10);
  await page.fill('input[name="vendor_expected"]', expected);
  await page.click('#m-send');
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await expectStatus(page, 'Di Pihak Pembekal');
  await expect(page.locator('.panel-head .badge').filter({ hasText: 'Tinggi' }).first()).toBeVisible();   // priority is raised automatically
  await logout(page);

  // The vendor sees only its own ticket, never the submitter's e-mail, and sends it back as fixed
  await login(page, 'vendor');
  await page.goto('/vendor-tickets.php?lang=ms');
  await expect(page.locator('tr', { hasText: reference })).toHaveCount(1);
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await expect(page.locator('body')).not.toContainText('zulkifli.omar@mbas.gov.my');
  await page.fill('#v-note', 'Patch 4.2.1 dipasang, eksport berfungsi.');
  await page.locator('form:has(input[name="action"][value="vendor_return"]) button[type=submit]').click();
  await confirmIfAsked(page);
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await expectStatus(page, 'Selesai');
  await logout(page);

  await login(page, 'ketuaunit');
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await page.locator('form:has(input[name="action"][value="finalise"]) button[type=submit]').click();
  await confirmIfAsked(page);
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await expectStatus(page, 'Ditutup');
});
