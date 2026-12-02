// End-to-end: admin edits rules and text → users see them; users are view-only and
// locked to their own private link. Leaves the data as it found it (reset + delete).
import { test, expect } from '@playwright/test';
import { ADMIN_PATH, ADMIN_EMAIL, ADMIN_PASSWORD, login, alias } from './helpers.mjs';

const stamp = Date.now();
const USER_EMAIL = alias(`e2e${stamp}`);
const USER_PASSWORD = `E2eUser${stamp}x`;

test.describe.serial('admin edits, user views', () => {
  let admin;
  let userLink;

  test.beforeAll(async ({ browser }) => {
    admin = await browser.newPage();
    admin.on('dialog', (d) => d.accept());
    await login(admin, ADMIN_EMAIL, ADMIN_PASSWORD);
    await expect(admin).toHaveURL(new RegExp(`${ADMIN_PATH}$`));
  });
  test.afterAll(async () => { await admin.close(); });

  test('saving the editor unchanged keeps the calculator identical', async () => {
    for (const key of ['leadgen', 'closer']) {
      await admin.goto(`${ADMIN_PATH}/calculators/${key}/view`);
      const before = await admin.locator('#total').textContent();
      await admin.goto(`${ADMIN_PATH}/calculators/${key}`);
      await admin.getByRole('button', { name: 'Save & publish' }).click();
      await expect(admin.locator('[data-status]')).toContainText('Saved (no changes).');
      await admin.goto(`${ADMIN_PATH}/calculators/${key}/view`);
      await expect(admin.locator('#total')).toHaveText(before);
    }
  });

  test('invalid rules are rejected and nothing is saved', async () => {
    await admin.goto(`${ADMIN_PATH}/calculators/leadgen`);
    await admin.fill('input[name="config[tiers][2][min_pct]"]', '50');
    await admin.getByRole('button', { name: 'Save & publish' }).click();
    await expect(admin.locator('.alert-danger')).toContainText('must go up in %');
    await admin.goto(`${ADMIN_PATH}/calculators/leadgen/view`);
    await expect(admin.locator('#total')).toHaveText('PKR 84,000');
  });

  test('preview shows unsaved changes without saving them', async () => {
    await admin.goto(`${ADMIN_PATH}/calculators/leadgen`);
    await admin.fill('input[name="config[rate]"]', '250');
    const [preview] = await Promise.all([
      admin.context().waitForEvent('page'),
      admin.getByRole('button', { name: 'Preview without saving' }).click(),
    ]);
    await preview.waitForLoadState();
    await expect(preview.locator('.preview-banner')).toBeVisible();
    await expect(preview.locator('.sub')).toContainText('PKR 250 per $1');
    await preview.close();
    await admin.goto(`${ADMIN_PATH}/calculators/leadgen/view`);
    await expect(admin.locator('.sub')).toContainText('PKR 200 per $1');
  });

  test('admin changes a rate, a message and adds a designation', async () => {
    await admin.goto(`${ADMIN_PATH}/calculators/leadgen`);
    await admin.fill('input[name="config[tiers][2][rate_pkr]"]', '120');
    await admin.fill('#t-pill_stay', 'Holding');
    await admin.click('[data-add-row="designations"]');
    const row = admin.locator('table[data-repeater="designations"] tbody tr').last();
    await row.locator('input[name$="[key]"]').fill('trainee');
    await row.locator('input[name$="[name]"]').fill('Trainee');
    await row.locator('input[name$="[target]"]').fill('5');
    await row.locator('input[name$="[stay_avg]"]').fill('2');
    await row.locator('input[name$="[up_avg]"]').fill('6');
    await row.locator('input[name$="[next]"]').fill('Lead Gen');
    await row.locator('input[name$="[below_text]"]').fill('Extra coaching');
    await admin.getByRole('button', { name: 'Save & publish' }).click();
    await expect(admin.locator('[data-status]')).toContainText('Saved. Users see the new rules');

    await admin.goto(`${ADMIN_PATH}/calculators/leadgen/view`);
    // Sara: 13 APL = 130% → tier 4 (140) unchanged; set 12 APL to land on the edited 100% tier.
    await admin.fill('#apl', '12');
    await expect(admin.locator('#total')).toHaveText('PKR 72,000');
    await expect(admin.locator('#designations button[data-key="trainee"]')).toHaveText('Trainee · 5 APL');
    await expect(admin.locator('#status .pill')).toHaveText('Holding');
  });

  test('admin creates a view-only user with one calculator', async () => {
    await admin.goto(`${ADMIN_PATH}/users/create`);
    await admin.fill('#name', 'E2E Viewer');
    await admin.fill('#email', USER_EMAIL);
    await admin.fill('#password', USER_PASSWORD);
    await admin.fill('#password_confirmation', USER_PASSWORD);
    await admin.selectOption('#role', 'user');
    await admin.locator('label.choice:has-text("Closer Earnings Calculator") input').uncheck();
    await admin.getByRole('button', { name: 'Create user' }).click();
    await expect(admin.locator('[data-status]')).toContainText('User created');
    userLink = await admin.locator('input[aria-label="Private link"]').inputValue();
    expect(userLink).toMatch(/\/c\/[A-Za-z0-9]{40}$/);
  });

  test('user: private link needs login, then shows only their calculator, read-only', async ({ browser }) => {
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    await page.goto(userLink);
    await expect(page).toHaveURL(/\/login$/);
    await page.fill('#email', USER_EMAIL);
    await page.fill('#password', USER_PASSWORD);
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
    await expect(page).toHaveURL(/\/c\/[A-Za-z0-9]{40}\/leadgen$/);
    // Sara example: 13 APL = 130% → PKR 140 per $1 on $600 (that tier was not edited).
    await expect(page.locator('#total')).toHaveText('PKR 84,000');
    await expect(page.locator('#tiers .tier').nth(2).locator('b')).toHaveText('120');

    // No admin links, no settings forms.
    await expect(page.getByText('Admin panel')).toHaveCount(0);
    await expect(page.locator('form[action*="calculators"]')).toHaveCount(0);

    // Admin area, unassigned calculator and someone else's slug are all 404.
    expect((await page.goto(`${ADMIN_PATH}`)).status()).toBe(404);
    expect((await page.goto(`${ADMIN_PATH}/calculators/leadgen`)).status()).toBe(404);
    expect((await page.goto(userLink + '/closer')).status()).toBe(404);
    expect((await page.goto('/c/' + 'x'.repeat(40) + '/leadgen')).status()).toBe(404);
    await ctx.close();
  });

  test('regenerating the link kills the old one', async ({ browser }) => {
    await admin.goto(`${ADMIN_PATH}/users?q=${encodeURIComponent(USER_EMAIL)}`);
    await admin.getByRole('link', { name: 'Edit' }).first().click();
    await admin.getByRole('button', { name: 'Create new link' }).click();
    await expect(admin.locator('[data-status]')).toContainText('old link no longer works');
    const newLink = await admin.locator('input[aria-label="Private link"]').inputValue();
    expect(newLink).not.toBe(userLink);

    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    await login(page, USER_EMAIL, USER_PASSWORD);
    expect((await page.goto(userLink + '/leadgen')).status()).toBe(404);
    expect((await page.goto(newLink + '/leadgen')).status()).toBe(200);
    await ctx.close();
  });

  test('cleanup: reset the calculator and delete the test user', async () => {
    await admin.goto(`${ADMIN_PATH}/calculators/leadgen`);
    await admin.getByRole('button', { name: 'Reset to original values' }).click();
    await expect(admin.locator('[data-status]')).toContainText('reset to the original');
    await admin.goto(`${ADMIN_PATH}/calculators/leadgen/view`);
    await expect(admin.locator('#total')).toHaveText('PKR 84,000');
    await expect(admin.locator('#designations button')).toHaveCount(2);

    await admin.goto(`${ADMIN_PATH}/users?q=${encodeURIComponent(USER_EMAIL)}`);
    await admin.getByRole('link', { name: 'Edit' }).first().click();
    await admin.getByRole('button', { name: 'Delete user' }).click();
    await expect(admin.locator('[data-status]')).toContainText('User deleted');
  });
});
