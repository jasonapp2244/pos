// New UI behaviour: calculator toolbar, credentials helpers, theme switch, demo logins.
import { test, expect } from '@playwright/test';
import { ADMIN_PATH, ADMIN_EMAIL, ADMIN_PASSWORD, login, env, alias } from './helpers.mjs';

test.describe.serial('UI helpers', () => {
  let page;
  test.beforeAll(async ({ browser }) => {
    page = await browser.newPage();
    page.on('dialog', (d) => d.accept());
    await login(page, ADMIN_EMAIL, ADMIN_PASSWORD);
  });
  test.afterAll(async () => { await page.close(); });

  test('calculator toolbar: Start over clears, Load example restores', async () => {
    await page.goto(`${ADMIN_PATH}/calculators/closer/view`);
    await expect(page.locator('#total')).toHaveText('PKR 248,000');
    await page.click('#tool-reset');
    await expect(page.locator('#total')).toHaveText('PKR 0');
    await expect(page.locator('.deal')).toHaveCount(1);
    await expect(page.locator('#month')).toHaveValue('');
    await page.click('#tool-example');
    await expect(page.locator('#total')).toHaveText('PKR 248,000');
    await expect(page.locator('.deal')).toHaveCount(4);
    await expect(page.locator('#desig')).toHaveValue('asst_manager');
  });

  test('lead gen toolbar works too and the phone total mirrors the result', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`${ADMIN_PATH}/calculators/leadgen/view`);
    await expect(page.locator('.mobile-total')).toBeVisible();
    await expect(page.locator('#m-total')).toHaveText('PKR 84,000');
    await page.click('#tool-reset');
    await expect(page.locator('#m-total')).toHaveText('PKR 0');
    await page.click('#tool-example');
    await expect(page.locator('#m-total')).toHaveText('PKR 84,000');
    await page.setViewportSize({ width: 1280, height: 800 });
    await expect(page.locator('.mobile-total')).toBeHidden();
  });

  test('theme switch cycles and is remembered', async () => {
    await page.goto(`${ADMIN_PATH}`);
    const html = page.locator('html');
    await page.evaluate(() => localStorage.setItem('cp-theme', 'auto'));
    await page.reload();
    await page.click('[data-theme-toggle]');
    await expect(html).toHaveAttribute('data-theme-pref', 'light');
    await page.click('[data-theme-toggle]');
    await expect(html).toHaveAttribute('data-bs-theme', 'dark');
    await page.goto(`${ADMIN_PATH}/calculators/closer/view`);
    await expect(html).toHaveAttribute('data-theme', 'dark');
    await page.evaluate(() => localStorage.setItem('cp-theme', 'auto'));
  });

  test('generate password fills both fields and passes the rules', async () => {
    await page.goto(`${ADMIN_PATH}/users/create`);
    await page.click('[data-generate-password]');
    const pw = await page.inputValue('#password');
    expect(pw).toMatch(/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)[A-Za-z0-9]{14}$/);
    expect(await page.inputValue('#password_confirmation')).toBe(pw);
    await expect(page.locator('#pw-strength')).toHaveText('Strong password.');
  });
});

test('copy all puts the full login message on the clipboard', async ({ browser, browserName }) => {
  test.skip(browserName !== 'chromium', 'Clipboard permission is Chromium-only in Playwright');
  const ctx = await browser.newContext({ permissions: ['clipboard-read', 'clipboard-write'] });
  const page = await ctx.newPage();
  page.on('dialog', (d) => d.accept());
  await login(page, ADMIN_EMAIL, ADMIN_PASSWORD);
  const email = alias(`ui${Date.now()}`);
  await page.goto(`${ADMIN_PATH}/users/create`);
  await page.fill('#name', 'UI Copy Test');
  await page.fill('#email', email);
  await page.click('[data-generate-password]');
  const pw = await page.inputValue('#password');
  await page.getByRole('button', { name: 'Create user' }).click();
  await expect(page.locator('[data-credentials]')).toBeVisible();
  await page.getByRole('button', { name: 'Copy all as a message' }).click();
  const clip = await page.evaluate(() => navigator.clipboard.readText());
  expect(clip).toContain(email);
  expect(clip).toContain(pw);
  expect(clip).toMatch(/\/c\/[A-Za-z0-9]{40}/);
  await page.getByRole('button', { name: 'Delete user' }).click();
  await expect(page.locator('[data-status]')).toContainText('User deleted');
  await ctx.close();
});

test('local demo accounts fill the sign-in form', async ({ page }) => {
  test.skip(env('SHOW_DEMO_LOGINS') !== 'true', 'Demo logins switched off in .env');
  await page.goto('/login');
  await page.locator('[data-fill-login]').first().click();
  await expect(page.locator('#email')).toHaveValue(ADMIN_EMAIL);
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
  await expect(page).toHaveURL(new RegExp(`${ADMIN_PATH}$`));
});
