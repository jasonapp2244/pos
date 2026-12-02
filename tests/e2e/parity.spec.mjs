// Feature-parity test: the original static HTML calculators (docs/original) and the
// new Laravel pages get the same inputs; every visible result must be identical.
// The only allowed difference: a negative "Second 50%" is shown as 0 + "carried" note.
import { test, expect } from '@playwright/test';
import { ADMIN_PATH, ADMIN_EMAIL, ADMIN_PASSWORD, originalUrl, login } from './helpers.mjs';

const LEADGEN_OUT = ['total', 'rateline', 'r-lease', 'r-buy', 'r-rent', 'p1', 'p1d', 'p2', 'p2d', 'nudge', 'status', 'tiers'];
const CLOSER_OUT = ['total', 'rateline', 'r-lease', 'r-buy', 'r-ret', 'r-rent', 'p1', 'p1d', 'p2', 'p2d', 'p3', 'p3d', 'retline', 'nudge', 'status', 'tiers'];

async function read(page, ids) {
  return page.evaluate((ids) => {
    const out = {};
    ids.forEach((id) => { out[id] = document.getElementById(id).textContent.trim(); });
    out.__header = document.querySelector('header h1').textContent.trim() + ' | ' + document.querySelector('header .sub').textContent.trim();
    out.__labels = [...document.querySelectorAll('.grid label, .grid h2, .grid .hint, .grid .add, .grid .seg button, .grid option, .lines span:first-child')]
      .map((el) => el.textContent.trim());
    return out;
  }, ids);
}

async function setDeals(page, closer, deals) {
  while ((await page.locator(closer ? '.deal' : '#leases .item').count()) > 0) {
    await page.locator(closer ? '.deal .icon-btn' : '#leases .item .icon-btn').first().click();
  }
  for (const d of deals) {
    await page.click('#add-lease');
    const row = page.locator(closer ? '.deal' : '#leases .item').last();
    await row.locator('input[type=number]').fill(String(d.v ?? d));
    if (closer) await row.locator('input[type=checkbox]').setChecked(d.kept !== false);
  }
}

async function applyLeadgen(page, isNew, s) {
  if (isNew) await page.click(`#designations button[data-key="${s.role}"]`);
  else await page.click(s.role === 'lg' ? '#d-lg' : '#d-slg');
  await page.fill('#month', s.month ?? '');
  await page.fill('#apl', String(s.apl ?? ''));
  await page.fill(isNew ? '#past-0' : '#apl2', String(s.past?.[0] ?? ''));
  await page.fill(isNew ? '#past-1' : '#apl1', String(s.past?.[1] ?? ''));
  await page.fill('#rental', String(s.rental ?? ''));
  await page.fill('#buyouts', String(s.buyouts ?? ''));
  await setDeals(page, false, s.leases ?? []);
}

async function applyCloser(page, isNew, s) {
  await page.selectOption('#desig', { index: s.d });
  await page.fill('#month', s.month ?? '');
  await page.fill(isNew ? '#past-0' : '#m2', String(s.past?.[0] ?? ''));
  await page.fill(isNew ? '#past-1' : '#m1', String(s.past?.[1] ?? ''));
  for (const id of ['rental', 'rentalOwn', 'buyouts', 'buyoutsOwn']) await page.fill('#' + id, String(s[id] ?? ''));
  await setDeals(page, true, s.deals ?? []);
}

const LEADGEN = [
  { role: 'lg', apl: 0, past: [0, 0], leases: [] },
  { role: 'lg', apl: 6, past: [4, 5], leases: [100], month: '2027-01' },
  { role: 'lg', apl: 7, past: [6, 7], leases: [160, 80], rental: 1 },
  { role: 'lg', apl: 9, past: [10, 12], leases: [200], buyouts: 2 },
  { role: 'lg', apl: 10, past: [15, 15], leases: [160, 80, 200], rental: 2, buyouts: 1, month: '2027-03' },
  { role: 'lg', apl: 12.5, past: [14, 16], leases: [160, 80, 200, 160] },
  { role: 'lg', apl: 13, past: [20, 20], leases: [300], month: '2026-12' },
  { role: 'lg', apl: 15, past: [1, 2], leases: [] },
  { role: 'lg', apl: 20, past: [20, 25], leases: [500, 250], rental: 3 },
  { role: 'lg', apl: 4, past: [3, 2], leases: [75.5] },
  { role: 'slg', apl: 0, past: [0, 0], leases: [] },
  { role: 'slg', apl: 10, past: [5, 6], leases: [100, 100] },
  { role: 'slg', apl: 11, past: [7, 8], leases: [160], buyouts: 3 },
  { role: 'slg', apl: 14, past: [15, 16], leases: [240, 120], month: '2027-06' },
  { role: 'slg', apl: 15, past: [20, 21], leases: [600] },
  { role: 'slg', apl: 19, past: [22, 25], leases: [150, 150, 150], rental: 5, buyouts: 5 },
  { role: 'slg', apl: 20, past: [18, 19], leases: [1000], month: '2027-11' },
  { role: 'slg', apl: 25, past: [30, 30], leases: [90] },
  { role: 'slg', apl: 3, past: [2, 1], leases: [], rental: 1 },
  { role: 'slg', apl: 7.5, past: [7.5, 7.5], leases: [33] },
  { role: 'lg', apl: 1, past: [], leases: [10, 20, 30, 40, 50] },
];

const CLOSER = [
  // Pre Closer (target $100): up / stay / two-on-target / red month / down / below-70% floor
  { d: 0, past: [200, 150], deals: [{ v: 120 }], month: '2027-01' },
  { d: 0, past: [80, 90], deals: [{ v: 60 }] },
  { d: 0, past: [100, 100], deals: [{ v: 10 }] },
  { d: 0, past: [50, 60], deals: [{ v: 40 }] },
  { d: 0, past: [10, 20], deals: [{ v: 30 }] },
  { d: 0, past: [], deals: [] },
  // Closer ($250): tiers, cancellations, retention levels
  { d: 1, past: [300, 300], deals: [{ v: 100 }, { v: 75 }], rental: 1 },
  { d: 1, past: [400, 350], deals: [{ v: 100 }, { v: 100, kept: false }, { v: 60 }, { v: 40 }], month: '2027-02' },
  { d: 1, past: [100, 50], deals: [{ v: 50 }], buyouts: 1, buyoutsOwn: 1 },
  { d: 1, past: [], deals: [{ v: 200 }, { v: 300, kept: false }] },
  // Sr. Closer ($400)
  { d: 2, past: [480, 500], deals: [{ v: 250 }, { v: 250 }], rentalOwn: 2 },
  { d: 2, past: [700, 650], deals: [{ v: 400 }, { v: 80, kept: false }, { v: 100, kept: false }, { v: 20 }] },
  { d: 2, past: [100, 100], deals: [{ v: 279 }] },
  // Team Lead ($600)
  { d: 3, past: [600, 600], deals: [{ v: 420 }], month: '2027-12' },
  { d: 3, past: [900, 950], deals: [{ v: 600 }, { v: 300 }] },
  { d: 3, past: [0, 0], deals: [{ v: 100, kept: false }, { v: 100, kept: false }, { v: 100, kept: false }, { v: 100 }] },
  // Assistant Manager ($800), the Ali example and variations
  { d: 4, past: [700, 900], deals: [{ v: 160 }, { v: 200 }, { v: 240 }, { v: 200 }], month: '2027-01' },
  { d: 4, past: [1000, 1100], deals: [{ v: 1040 }], rental: 2, rentalOwn: 1, buyouts: 1, buyoutsOwn: 2 },
  { d: 4, past: [300, 200], deals: [{ v: 559 }] },
  // Manager ($1000, top)
  { d: 5, past: [600, 700], deals: [{ v: 1300 }], month: '2027-05' },
  { d: 5, past: [100, 100], deals: [{ v: 200 }] },
  { d: 5, past: [], deals: [{ v: 999.5 }, { v: 0.5, kept: false }] },
];

let negativeSeen = 0;

test.describe.serial('parity with the original HTML calculators', () => {
  let orig, live;

  test.beforeAll(async ({ browser }) => {
    orig = await browser.newPage();
    live = await browser.newPage();
    await login(live, ADMIN_EMAIL, ADMIN_PASSWORD);
  });
  test.afterAll(async () => { await orig.close(); await live.close(); });

  test('lead gen: example on open is identical', async () => {
    await orig.goto(originalUrl('leadgen-calculator.html'));
    await live.goto(`${ADMIN_PATH}/calculators/leadgen/view`);
    const a = await read(orig, LEADGEN_OUT);
    const b = await read(live, LEADGEN_OUT);
    expect(b).toEqual(a);
  });

  LEADGEN.forEach((s, i) => {
    test(`lead gen scenario ${i + 1}: ${s.role} ${s.apl} APL`, async () => {
      await applyLeadgen(orig, false, s);
      await applyLeadgen(live, true, s);
      expect(await read(live, LEADGEN_OUT)).toEqual(await read(orig, LEADGEN_OUT));
    });
  });

  test('closer: example on open is identical', async () => {
    await orig.goto(originalUrl('closer-calculator.html'));
    await live.goto(`${ADMIN_PATH}/calculators/closer/view`);
    expect(await read(live, CLOSER_OUT)).toEqual(await read(orig, CLOSER_OUT));
  });

  CLOSER.forEach((s, i) => {
    test(`closer scenario ${i + 1}: designation #${s.d}`, async () => {
      await applyCloser(orig, false, s);
      await applyCloser(live, true, s);
      const a = await read(orig, CLOSER_OUT);
      const b = await read(live, CLOSER_OUT);
      // The original shows a negative second payment when the clawback is bigger than it.
      if (a.p2.startsWith('PKR -')) {
        negativeSeen += 1;
        expect(b.p2).toBe('PKR 0');
        expect(b.p2d).toContain('carried to your next payment');
        expect(b.p2d.startsWith(a.p2d)).toBe(true);
        delete a.p2; delete b.p2; delete a.p2d; delete b.p2d;
      }
      expect(b).toEqual(a);
    });
  });

  test('the negative-second-payment case was exercised', () => {
    expect(negativeSeen).toBeGreaterThan(0);
  });
});
