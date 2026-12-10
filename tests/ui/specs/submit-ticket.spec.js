const { test, expect } = require('@playwright/test');
const { login, pick, submitTicket } = require('../helpers/app');

test.describe('Submit a ticket', () => {
  test('the system picker filters as you type and the form validates', async ({ page }) => {
    await login(page, 'user');
    await page.goto('/submit-ticket.php?lang=ms');

    // Picker: typing narrows the list
    const box = page.locator('.pick[data-for="f-system"]');
    await box.locator('.pick-btn').click();
    await box.locator('.pick-search').fill('ihadir');
    await expect(box.locator('.pick-opt:visible')).toHaveCount(1);
    await box.locator('.pick-opt:visible').first().click();
    await expect(box.locator('.pick-label')).toHaveText('IHADIR');

    // External-agency systems carry a tag, vendor and internal ones do not
    await box.locator('.pick-btn').click();
    await box.locator('.pick-search').fill('pbtpay');
    await expect(box.locator('.pick-opt:visible .sys-tag')).toHaveText('Agensi luar');
    await box.locator('.pick-search').fill('epbt');
    await expect(box.locator('.pick-opt:visible .sys-tag')).toHaveCount(0);
    await page.keyboard.press('Escape');

    // Submitting without the required fields is refused by the browser (required attributes), so nothing is created
    await page.fill('#f-module', '');
    await page.click('#ticket-form button[type=submit].btn-primary');
    await expect(page).toHaveURL(/submit-ticket\.php/);
    await expect(page.locator('.flash-success')).toHaveCount(0);
  });

  test('a ticket with a screenshot is created and shows up in My tickets', async ({ page }) => {
    await login(page, 'user');
    await page.goto('/submit-ticket.php?lang=ms');
    await pick(page, 'f-system', 'isedar', 'ISEDAR');
    await page.fill('#f-module', 'Aduan Baru');
    await page.fill('#f-desc', 'Borang aduan memaparkan ralat apabila gambar dilampirkan. (ujian UI)');
    await page.setInputFiles('#dropzone input[type=file]', {
      name: 'ralat.png', mimeType: 'image/png',
      buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64'),
    });
    await page.click('#ticket-form button[type=submit].btn-primary');
    const different = page.locator('button[form="ticket-form"]');
    if (await different.count()) await different.click();
    const flash = page.locator('.flash-success');
    await expect(flash).toContainText('telah dihantar');
    const reference = (await flash.textContent()).match(/([A-Z]+-[A-Z]+-\d{4})/)[1];

    await page.goto('/my-tickets.php?lang=ms');
    const row = page.locator('tr', { hasText: reference });
    await expect(row).toContainText('Terbuka');
    await row.locator('a[href*="ticket.php"]').first().click();
    await expect(page.locator('h1')).toContainText(reference);
    await expect(page.locator('img.screenshot-thumb').first()).toBeVisible();
  });
});
