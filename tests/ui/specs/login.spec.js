const { test, expect } = require('@playwright/test');
const { login, PASSWORD } = require('../helpers/app');

test.describe('Sign-in', () => {
  test('wrong password shows an error and stays on the sign-in page', async ({ page }) => {
    await page.goto('/login.php?lang=ms');
    await page.fill('#login-user', 'user');
    await page.fill('#login-pass', 'salah-' + PASSWORD);
    await page.click('button[type=submit]');
    await expect(page).toHaveURL(/login\.php/);
    await expect(page.locator('.flash-error')).toContainText('tidak betul');
  });

  test('a user signs in and sees their dashboard in Malay', async ({ page }) => {
    await login(page, 'user');
    await expect(page).toHaveTitle(/Halaman Utama/);
    await expect(page.locator('h1').first()).toContainText('Selamat datang');
    await expect(page.locator('.sidebar')).toContainText('Hantar tiket');
  });

  test('language switch changes the interface to English and back', async ({ page }) => {
    await login(page, 'user');
    await page.locator('.lang-switch a[hreflang="en"]').click();
    await expect(page).toHaveTitle(/Dashboard/);
    await expect(page.locator('h1').first()).toContainText('Welcome');
    await page.locator('.lang-switch a[hreflang="ms"]').click();
    await expect(page).toHaveTitle(/Halaman Utama/);
  });

  test('pages that need a sign-in redirect anonymous visitors', async ({ page }) => {
    await page.goto('/dashboard.php');
    await expect(page).toHaveURL(/login\.php/);
  });
});
