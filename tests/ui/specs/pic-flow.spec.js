const { test, expect } = require('@playwright/test');
const { login, logout, pick, submitTicket, openTicket, expectStatus, confirmIfAsked } = require('../helpers/app');

test('a ticket travels user -> Admin -> Ketua Unit -> PIC -> Ketua Unit finishes', async ({ page }) => {
  // 1. The user reports a problem
  await login(page, 'user');
  const reference = await submitTicket(page, { system: 'IHADIR', module: 'Rekod Kehadiran', description: 'Rekod kehadiran tidak muncul walaupun sudah thumbprint. (ujian UI)' });
  await logout(page);

  // 2. The Admin refers it to a Ketua Unit
  await login(page, 'admin');
  const id = await openTicket(page, reference);
  const referForm = page.locator('form:has(input[name="action"][value="refer"])');
  await referForm.locator('label.ku-tile', { hasText: 'Azani Hafizi' }).click();   // the tiles hide the radio input
  await referForm.locator('button[type=submit]').click();
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await expectStatus(page, 'Dengan Ketua Unit');
  await logout(page);

  // 3. The Ketua Unit decides it is internal and assigns a PIC
  await login(page, 'ketuaunit');
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await page.check('#kind-pic');
  await pick(page, 'assign-pic', 'syakir', 'Muhammad Syakir');
  await page.fill('#m-resolution', 'Sila semak sinkronisasi iHadir.');
  await page.click('#m-send');
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await expectStatus(page, 'Dalam Tindakan');
  await expect(page.locator('body')).toContainText('Muhammad Syakir');
  await logout(page);

  // 4. The PIC fixes it and sends it back for checking
  await login(page, 'pic');
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await page.click('.seg-btn[data-value="Resolved"]');
  await page.fill('#m-resolution', 'Sinkronisasi dijalankan semula; rekod sudah muncul.');
  await page.click('#m-send');
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await expectStatus(page, 'Selesai');
  await logout(page);

  // 5. The Ketua Unit checks and finishes in one step; the submitter is told
  await login(page, 'ketuaunit');
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await page.locator('form:has(input[name="action"][value="finalise"]) button[type=submit]').click();
  await confirmIfAsked(page);
  await page.goto(`/ticket.php?id=${id}&lang=ms`);
  await expectStatus(page, 'Ditutup');
  await expect(page.locator('body')).toContainText('Tiket ditamatkan');
  await logout(page);

  // 6. The user sees it closed
  await login(page, 'user');
  await page.goto('/my-tickets.php?lang=ms');
  await expect(page.locator('tr', { hasText: reference })).toContainText('Ditutup');
});
