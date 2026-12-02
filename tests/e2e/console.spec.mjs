// Every page loads without JS errors or Content-Security-Policy violations.
import { test, expect } from '@playwright/test';
import { ADMIN_PATH, ADMIN_EMAIL, ADMIN_PASSWORD, login } from './helpers.mjs';

test('no console errors or CSP violations on any page', async ({ page }) => {
  const problems = [];
  page.on('console', (m) => { if (m.type() === 'error') problems.push(`${page.url()} → ${m.text()}`); });
  page.on('pageerror', (e) => problems.push(`${page.url()} → ${e.message}`));

  await page.goto('/login');
  await login(page, ADMIN_EMAIL, ADMIN_PASSWORD);
  const paths = ['', '/users', '/users/create', '/calculators', '/calculators/leadgen', '/calculators/closer',
    '/calculators/leadgen/view', '/calculators/closer/view', '/branding', '/audit-log'];
  for (const p of paths) {
    const res = await page.goto(ADMIN_PATH + p);
    expect(res.status(), ADMIN_PATH + p).toBe(200);
  }
  await page.goto('/account/password');

  // The calculator pages really rendered (JS ran under the CSP).
  await page.goto(ADMIN_PATH + '/calculators/closer/view');
  await expect(page.locator('#total')).toHaveText('PKR 248,000');
  await expect(page.locator('#tiers .tier')).toHaveCount(4);

  // Editor JS works: add and remove a repeater row.
  await page.goto(ADMIN_PATH + '/calculators/closer');
  const rows = page.locator('table[data-repeater="tiers"] tbody tr');
  await expect(rows).toHaveCount(4);
  await page.click('[data-add-row="tiers"]');
  await expect(rows).toHaveCount(5);
  await rows.last().locator('[data-remove-row]').click();
  await expect(rows).toHaveCount(4);

  expect(problems, problems.join('\n')).toEqual([]);
});
