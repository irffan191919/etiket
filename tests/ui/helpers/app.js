// Small helpers that know eTiket's screens: sign in, submit a ticket, open a ticket, work the pickers.
const { expect } = require('@playwright/test');

const PASSWORD = 'password';   // the development accounts

async function login(page, who) {
  page.on('dialog', d => d.accept());          // forms with data-confirm ask "are you sure?"; always yes in tests
  await page.goto('/login.php?lang=ms');
  await page.fill('#login-user', who);
  await page.fill('#login-pass', PASSWORD);
  await page.click('button[type=submit]');
  await expect(page).toHaveURL(/dashboard\.php/);
}

async function logout(page) {
  // Sign-out is a POST behind a CSRF token; for tests, dropping the session cookie is the same thing.
  await page.context().clearCookies();
}

/** Choose an option in one of the boxed pickers (.pick) by typing in its search box, then clicking the option. */
async function pick(page, dataFor, search, optionText) {
  const box = page.locator(`.pick[data-for="${dataFor}"]`);
  await box.locator('.pick-btn').click();
  const searchBox = box.locator('.pick-search');
  if (await searchBox.count()) await searchBox.fill(search);
  await box.locator('.pick-opt', { hasText: optionText }).first().click();
}

/** Submit a ticket as the signed-in user; returns the ticket reference from the success message. */
async function submitTicket(page, { system, module, description }) {
  await page.goto('/submit-ticket.php?lang=ms');
  await pick(page, 'f-system', system.slice(0, 5), system);
  await page.fill('#f-module', module);
  await page.fill('#f-desc', description);
  await page.click('#ticket-form button[type=submit].btn-primary');
  // A "might already be reported" panel appears when similar open tickets exist: confirm it is different.
  const different = page.locator('button[form="ticket-form"]');
  if (await different.count()) await different.click();
  const flash = page.locator('.flash-success');
  await expect(flash).toBeVisible();
  const text = await flash.textContent();
  const m = text.match(/([A-Z]+-[A-Z]+-\d{4})/);
  expect(m, 'ticket reference in the success message').toBeTruthy();
  return m[1];
}

/** Open the ticket with this reference from whichever list the signed-in role has; returns its numeric id. */
async function openTicket(page, reference) {
  for (const list of ['dashboard.php', 'manage-tickets.php', 'unit-queue.php', 'my-queue.php', 'vendor-tickets.php', 'my-tickets.php']) {
    const r = await page.goto(`/${list}?lang=ms`).catch(() => null);
    if (!r || r.status() !== 200) continue;
    const link = page.locator('a[href*="ticket.php?id="]', { hasText: reference }).first();
    if (await link.count()) {
      const href = await link.getAttribute('href');
      const id = Number(href.match(/id=(\d+)/)[1]);
      await page.goto(`/ticket.php?id=${id}&lang=ms`);
      await expect(page.locator('h1')).toContainText(reference);
      return id;
    }
  }
  throw new Error(`no list shows a link to ${reference} for this role`);
}

/** Forms with data-confirm open eTiket's own confirm box instead of the browser's: press its OK if it appeared. */
async function confirmIfAsked(page) {
  const ok = page.locator('#confirm-modal:not([hidden]) #confirm-ok');
  if (await ok.count()) await ok.click();
}

/** The status badge in the "Ticket details" panel head. */
async function expectStatus(page, label) {
  await expect(page.locator('.panel-head .badge').filter({ hasText: label }).first()).toBeVisible();
}

module.exports = { PASSWORD, login, logout, pick, submitTicket, openTicket, expectStatus, confirmIfAsked };
