// Full both-roles feature test in the INSTALLED Firefox (visible window, throwaway profile).
// Usage: start the dev server (start-dev.bat), then `npm run test:firefox`.
// Prints PASS/FAIL lines; writes tests/firefox/output/results.json and output/shots/*.png.
// Cleans up after itself: deletes its +ff test user, resets the Lead Gen calculator and removes demo accounts.
// Env overrides: FIREFOX_PATH, E2E_BASE_URL.
import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HERE, '..', '..');
const BASE = process.env.E2E_BASE_URL || 'http://127.0.0.1:8110';
const FIREFOX = process.env.FIREFOX_PATH || 'C:/Program Files/Mozilla Firefox/firefox.exe';
const OUT = path.join(HERE, 'output');
const SHOTS = path.join(OUT, 'shots');
fs.rmSync(SHOTS, { recursive: true, force: true });
fs.mkdirSync(SHOTS, { recursive: true });

const envText = fs.readFileSync(path.join(ROOT, '.env'), 'utf8');
const env = (k) => (envText.match(new RegExp(`^${k}=(.*)$`, 'm')) || [, ''])[1].trim().replace(/^"|"$/g, '');
const ADMIN = '/' + env('ADMIN_PATH');
const ADMIN_EMAIL = env('ADMIN_EMAIL');
const ADMIN_PW = env('ADMIN_PASSWORD');
const DEMO_EMAIL = env('DEMO_USER_EMAIL');
const DEMO_PW = env('DEMO_USER_PASSWORD');
const STAMP = Date.now();
const FF_EMAIL = ADMIN_EMAIL.replace('@', `+ff${STAMP}@`);

/* ---------------- harness ---------------- */
const results = [];
let section = '';
let shotNo = 0;
const log = (s) => console.log(s);
function assert(cond, msg) { if (!cond) throw new Error(msg); }
async function shot(page, name) {
  shotNo += 1;
  const file = path.join(SHOTS, `${String(shotNo).padStart(3, '0')}-${name.replace(/[^a-z0-9]+/gi, '-').slice(0, 60)}.png`);
  try { await page.screenshot({ path: file }); } catch { /* page closed */ }
  return file;
}
async function check(page, name, fn) {
  try {
    await fn();
    results.push({ section, name, ok: true });
    log(`PASS [${section}] ${name}`);
    await shot(page, `${section}-${name}`);
  } catch (e) {
    const err = String(e && e.message ? e.message : e).split('\n')[0].slice(0, 300);
    results.push({ section, name, ok: false, err });
    log(`FAIL [${section}] ${name} :: ${err}`);
    await shot(page, `FAIL-${section}-${name}`);
  }
}

const txt = (p, sel) => p.$eval(sel, (e) => e.textContent.trim());
const val = (p, sel) => p.$eval(sel, (e) => e.value);
const exists = async (p, sel) => !!(await p.$(sel));
const count = (p, sel) => p.$$eval(sel, (els) => els.length);
async function setVal(p, sel, v) {
  await p.$eval(sel, (e, v) => { e.value = v; e.dispatchEvent(new Event('input', { bubbles: true })); e.dispatchEvent(new Event('change', { bubbles: true })); }, String(v));
}
async function go(p, url) { return p.goto(BASE + url, { waitUntil: 'load' }); }
async function clickNav(p, sel) {
  // DOM click: a mouse click on an element inside the sticky top bar can miss after scrolling.
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.$eval(sel, (el) => el.click())]);
}
async function submitForm(p, buttonSel) {
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.$eval(buttonSel, (b) => b.click())]);
}
async function waitFor(fn, ms = 5000, step = 100) {
  const end = Date.now() + ms;
  let last;
  while (Date.now() < end) { try { last = await fn(); if (last) return last; } catch { /* retry */ } await new Promise((r) => setTimeout(r, step)); }
  throw new Error('timed out waiting');
}
async function login(p, email, pw) {
  await go(p, '/login');
  await setVal(p, '#email', email);
  await setVal(p, '#password', pw);
  await clickNav(p, 'form button[type=submit]');
}
async function newPage(ctx) {
  const p = await ctx.newPage();
  await p.setViewport({ width: 1366, height: 860 });
  p.setDefaultNavigationTimeout(45000);
  p.setDefaultTimeout(20000);
  await p.evaluateOnNewDocument(() => {
    document.addEventListener('DOMContentLoaded', () => {
      const s = document.createElement('style');
      s.textContent = 'html{scroll-behavior:auto!important}';
      document.head.appendChild(s);
    });
  });
  p.on('dialog', (d) => d.accept().catch(() => {}));
  return p;
}
/** Make the calculator editor forget unsaved edits so navigation isn't blocked. */
async function cleanEditor() {
  // No-op on purpose: a synthetic 'submit' event really submits the form in Firefox.
  // The editor's leave-page prompt is accepted by the page's dialog handler instead.
}
async function toast(p) { return waitFor(() => txt(p, '[data-status]')); }

/* ---------------- run ---------------- */
const browser = await puppeteer.launch({
  browser: 'firefox',
  executablePath: FIREFOX,
  headless: false,
  defaultViewport: null,
});
const adminCtx = await browser.createBrowserContext();
const userCtx = await browser.createBrowserContext();
const a = await newPage(adminCtx);
const u = await newPage(userCtx);
let ffPassword = '';
let ffLink = '';
let demoLink = '';

try {
  /* ======================= ADMIN ======================= */
  section = 'admin';

  await check(a, 'sign-in page renders (split layout, demo box)', async () => {
    const r = await go(a, '/login');
    assert(r.status() === 200, 'status ' + r.status());
    assert(await exists(a, '.auth-art'), 'no brand panel');
    assert(await exists(a, '[data-demo-logins]'), 'no demo box');
  });

  await check(a, 'wrong password shows a friendly error', async () => {
    await setVal(a, '#email', ADMIN_EMAIL);
    await setVal(a, '#password', 'wrong-password-123');
    await clickNav(a, 'form button[type=submit]');
    assert((await txt(a, '.alert-danger')).includes('do not match'), 'no error');
  });

  await check(a, 'show/hide password toggle', async () => {
    await setVal(a, '#password', 'abc');
    await a.click('[data-toggle-password="#password"]');
    assert((await a.$eval('#password', (e) => e.type)) === 'text', 'not shown');
    await a.click('[data-toggle-password="#password"]');
    assert((await a.$eval('#password', (e) => e.type)) === 'password', 'not hidden');
  });

  await check(a, 'demo "Use this" fills admin login and signs in to dashboard', async () => {
    await a.click('[data-fill-login]');
    assert((await val(a, '#email')) === ADMIN_EMAIL, 'email not filled');
    await clickNav(a, 'form button[type=submit]');
    assert(a.url().endsWith(ADMIN), 'landed on ' + a.url());
  });

  await check(a, 'dashboard: 4 KPI cards, 14-day chart, calculators, users, activity', async () => {
    assert((await count(a, '.kpi')) === 4, 'kpi count');
    assert((await count(a, '.bar')) === 14, 'bar count');
    assert((await count(a, '.calc-card')) >= 2, 'calc cards');
    assert((await count(a, '.timeline li')) >= 1, 'timeline');
    assert((await txt(a, 'h1')).startsWith('Welcome back'), 'heading');
  });

  await check(a, 'dashboard quick-action links all open', async () => {
    const hrefs = await a.$$eval('.card-body.d-grid a', (els) => els.map((e) => e.getAttribute('href')));
    assert(hrefs.length >= 4, 'only ' + hrefs.length + ' actions');
    for (const h of hrefs) { const r = await a.goto(h, { waitUntil: 'load' }); assert(r.status() === 200, h + ' → ' + r.status()); }
    await go(a, ADMIN);
  });

  await check(a, 'sidebar links open every admin page', async () => {
    const links = await a.$$eval('.side-nav a.side-link:not([target])', (els) => els.map((e) => [e.textContent.trim(), e.getAttribute('href')]));
    assert(links.length >= 6, 'links ' + links.length);
    for (const [label, h] of links) {
      const r = await a.goto(h, { waitUntil: 'load' });
      assert(r.status() === 200, `${label} → ${r.status()}`);
    }
    await go(a, ADMIN);
  });

  await check(a, 'theme button cycles auto → light → dark and survives reload', async () => {
    await a.evaluate(() => localStorage.setItem('cp-theme', 'auto'));
    await a.reload({ waitUntil: 'load' });
    await a.click('[data-theme-toggle]');
    assert((await a.$eval('html', (h) => h.getAttribute('data-theme-pref'))) === 'light', 'not light');
    await a.click('[data-theme-toggle]');
    assert((await a.$eval('html', (h) => h.getAttribute('data-bs-theme'))) === 'dark', 'not dark');
    await a.reload({ waitUntil: 'load' });
    assert((await a.$eval('html', (h) => h.getAttribute('data-bs-theme'))) === 'dark', 'dark lost on reload');
    await shot(a, 'admin-dark-dashboard');
    await a.evaluate(() => localStorage.setItem('cp-theme', 'auto'));
    await a.reload({ waitUntil: 'load' });
  });

  await check(a, 'profile dropdown opens', async () => {
    await a.click('.app-header .dropdown > button');
    await waitFor(() => exists(a, '.app-header .dropdown-menu.show'));
    await a.click('.app-header .dropdown > button');
  });

  await check(a, 'phone width: hamburger opens and closes the sidebar', async () => {
    await a.setViewport({ width: 390, height: 844 });
    await a.$eval('[data-sidebar-toggle]', (b) => b.click());
    assert(await a.$eval('body', (b) => b.classList.contains('sidebar-open')), 'not opened');
    await shot(a, 'admin-mobile-menu');
    await a.$eval('.sidebar-backdrop', (b) => b.click());
    assert(!(await a.$eval('body', (b) => b.classList.contains('sidebar-open'))), 'not closed');
    await a.setViewport({ width: 1366, height: 860 });
  });

  await check(a, 'users: filter chips and search', async () => {
    await go(a, ADMIN + '/users?filter=admins');
    let body = await txt(a, 'tbody');
    assert(body.includes(ADMIN_EMAIL) && !body.includes(DEMO_EMAIL), 'admins filter');
    await go(a, ADMIN + '/users?filter=users');
    body = await txt(a, 'tbody');
    assert(body.includes(DEMO_EMAIL) && !body.includes(ADMIN_EMAIL), 'users filter');
    await go(a, ADMIN + '/users?q=' + encodeURIComponent(DEMO_EMAIL));
    body = await txt(a, 'tbody');
    assert(body.includes(DEMO_EMAIL), 'search');
    demoLink = await a.$eval('tbody [data-copy]', (e) => e.dataset.copy);
    assert(/\/c\/[A-Za-z0-9]{40}$/.test(demoLink), 'copy-link value ' + demoLink);
  });

  await check(a, 'create user with generated password → one-time credentials card', async () => {
    await go(a, ADMIN + '/users/create');
    await setVal(a, '#name', 'Firefox Tester');
    await setVal(a, '#email', FF_EMAIL);
    await a.click('[data-generate-password]');
    ffPassword = await val(a, '#password');
    assert(/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{14}$/.test(ffPassword), 'generated ' + ffPassword);
    assert((await val(a, '#password_confirmation')) === ffPassword, 'confirm not filled');
    assert((await txt(a, '#pw-strength')) === 'Strong password.', 'strength hint');
    // Give this user only the Lead Gen calculator.
    await a.$$eval('label.choice', (labels) => labels.forEach((l) => {
      const input = l.querySelector('input');
      input.checked = l.textContent.includes('Lead Gen');
    }));
    await submitForm(a, 'main form[novalidate] button[type=submit]');
    const card = await txt(a, '[data-credentials]');
    assert(card.includes(FF_EMAIL) && card.includes(ffPassword), 'card missing details');
    ffLink = await txt(a, '[data-cred="link"]');
    assert(/\/c\/[A-Za-z0-9]{40}$/.test(ffLink), 'link ' + ffLink);
    const copyAll = await a.$eval('[data-copy-label]', (e) => e.dataset.copy);
    assert(copyAll.includes(FF_EMAIL) && copyAll.includes(ffPassword) && copyAll.includes(ffLink), 'copy-all text');
    const wa = await a.$eval('a[href^="https://wa.me/"]', (e) => decodeURIComponent(e.href));
    assert(wa.includes(ffPassword) && wa.includes(ffLink), 'whatsapp link');
    const mail = await a.$eval('a[href^="mailto:"]', (e) => decodeURIComponent(e.href));
    assert(mail.includes(FF_EMAIL), 'mailto link');
  });

  await check(a, 'credentials card is gone after reload (shown once)', async () => {
    await a.reload({ waitUntil: 'load' });
    assert(!(await exists(a, '[data-credentials]')), 'card still shown');
    assert(!(await a.content()).includes(ffPassword), 'password still in page');
  });

  await check(a, 'edit user name (no credentials card on plain edit)', async () => {
    await setVal(a, '#name', 'Firefox Tester Edited');
    await submitForm(a, 'main form[novalidate] button[type=submit]');
    assert((await toast(a)).includes('User saved'), 'toast');
    assert(!(await exists(a, '[data-credentials]')), 'card shown on plain edit');
    assert((await val(a, '#name')) === 'Firefox Tester Edited', 'name not saved');
  });

  await check(a, 'reset password → "New password ready to share" card', async () => {
    await a.click('[data-generate-password]');
    ffPassword = await val(a, '#password');
    await submitForm(a, 'main form[novalidate] button[type=submit]');
    const card = await txt(a, '[data-credentials]');
    assert(card.includes('New password ready to share') && card.includes(ffPassword), 'reset card');
  });

  await check(a, 'create new private link → old link replaced', async () => {
    const before = await val(a, 'input[aria-label="Private link"]');
    await submitForm(a, 'form[action$="/link"] button');
    const after = await val(a, 'input[aria-label="Private link"]');
    assert(before !== after && /\/c\/[A-Za-z0-9]{40}$/.test(after), 'link unchanged');
    ffLink = after;
  });

  await check(a, 'disable and enable from the users list row menu', async () => {
    await go(a, ADMIN + '/users?q=' + encodeURIComponent(FF_EMAIL));
    await a.click('tbody .dropdown > button');
    await waitFor(() => exists(a, 'tbody .dropdown-menu.show'));
    await submitForm(a, 'tbody .dropdown-menu.show form button');
    assert((await toast(a)).includes('deactivated'), 'not disabled');
    assert((await txt(a, 'tbody')).includes('Disabled'), 'badge');
    await a.click('tbody .dropdown > button');
    await waitFor(() => exists(a, 'tbody .dropdown-menu.show'));
    await submitForm(a, 'tbody .dropdown-menu.show form button');
    assert((await toast(a)).includes('activated'), 'not enabled');
  });

  await check(a, 'admin cannot demote or disable their own account', async () => {
    await go(a, ADMIN + '/users?filter=admins');
    await clickNav(a, 'tbody a.btn-soft');
    await a.select('#role', 'user');
    await submitForm(a, 'main form[novalidate] button[type=submit]');
    assert((await txt(a, '.alert-danger')).includes('cannot remove your own admin'), 'no guard');
  });

  /* ---- calculator editor ---- */
  await check(a, 'editor: section menu and text filter / group chips', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    assert((await count(a, '.editor-nav a')) >= 10, 'nav');
    const total = await count(a, '.text-row');
    await setVal(a, '[data-filter]', 'nudge');
    const visible = await a.$$eval('.text-row', (rs) => rs.filter((r) => !r.hidden).length);
    assert(visible > 0 && visible < total, `filter visible ${visible}/${total}`);
    await setVal(a, '[data-filter]', '');
    await a.click('[data-group-chips] a[data-group="Growth path"]');
    const groups = await a.$$eval('.text-row', (rs) => [...new Set(rs.filter((r) => !r.hidden).map((r) => r.dataset.group))]);
    assert(groups.length === 1 && groups[0] === 'Growth path', 'groups ' + groups.join(','));
    await a.click('[data-group-chips] a[data-group=""]');
  });

  await check(a, 'editor: "Use original" and unsaved-changes badge', async () => {
    await setVal(a, '#t-pill_stay', 'Changed');
    assert(await a.$eval('#calc-form', (f) => f.classList.contains('is-dirty')), 'no dirty badge');
    await a.click('[data-restore="#t-pill_stay"]');
    assert((await val(a, '#t-pill_stay')) === 'Stay', 'not restored');
  });

  await check(a, 'editor: add, move and remove repeater rows (tiers + designations)', async () => {
    for (const rep of ['tiers', 'designations']) {
      const rows = `table[data-repeater="${rep}"] tbody tr`;
      const n = await count(a, rows);
      await a.click(`[data-add-row="${rep}"]`);
      assert((await count(a, rows)) === n + 1, rep + ' add');
      const firstKey = await a.$eval(`${rows}:first-child input:not([type=hidden])`, (e) => e.name);
      await a.click(`${rows}:first-child [data-move="down"]`);
      const nowFirst = await a.$eval(`${rows}:first-child input:not([type=hidden])`, (e) => e.name);
      assert(firstKey !== nowFirst, rep + ' move');
      await a.click(`${rows}:last-child [data-remove-row]`);
      assert((await count(a, rows)) === n, rep + ' remove');
    }
    await cleanEditor(a);
  });

  await check(a, 'editor: invalid tier order is rejected, nothing saved', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    await setVal(a, 'input[name="config[tiers][2][min_pct]"]', '50');
    await cleanEditor(a);
    await submitForm(a, '.action-bar button[type=submit]:not([data-preview])');
    assert((await txt(a, '.alert-danger')).includes('must go up'), 'no error');
    await go(a, ADMIN + '/calculators/leadgen/view');
    assert((await txt(a, '#total')) === 'PKR 84,000', 'config changed');
  });

  await check(a, 'editor: Preview without saving opens a new tab with the change', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    await setVal(a, 'input[name="config[rate]"]', '250');
    const target = new Promise((r) => adminCtx.once('targetcreated', (t) => r(t.page())));
    await a.click('[data-preview]');
    const pv = await target;
    await pv.waitForSelector('.preview-banner', { timeout: 15000 });
    await waitFor(async () => (await txt(pv, '.sub')).includes('PKR 250 per $1'));
    await shot(pv, 'admin-preview-tab');
    await pv.close();
    await cleanEditor(a);
    await go(a, ADMIN + '/calculators/leadgen/view');
    assert((await txt(a, '.sub')).includes('PKR 200 per $1'), 'preview was saved');
  });

  await check(a, 'editor: save rate + message + new designation → visible on calculator', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    await setVal(a, 'input[name="config[tiers][2][rate_pkr]"]', '120');
    await setVal(a, '#t-pill_stay', 'Holding');
    await a.click('[data-add-row="designations"]');
    const row = 'table[data-repeater="designations"] tbody tr:last-child';
    for (const [k, v] of [['key', 'trainee'], ['name', 'Trainee'], ['target', '5'], ['stay_avg', '2'], ['up_avg', '6'], ['next', 'Lead Gen'], ['below_text', 'Extra coaching']]) {
      await setVal(a, `${row} input[name$="[${k}]"]`, v);
    }
    await cleanEditor(a);
    await submitForm(a, '.action-bar button[type=submit]:not([data-preview])');
    assert((await toast(a)).includes('Saved. Users see'), 'not saved');
    await go(a, ADMIN + '/calculators/leadgen/view');
    await setVal(a, '#apl', '12');
    await waitFor(async () => (await txt(a, '#total')) === 'PKR 72,000');
    assert((await txt(a, '#designations button[data-key="trainee"]')) === 'Trainee · 5 APL', 'designation');
    assert((await txt(a, '#status .pill')) === 'Holding', 'message');
  });

  await check(a, 'editor: history Restore brings the previous version back', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    assert((await count(a, '#sec-history form[action*="/restore"]')) >= 1, 'no older versions');
    await cleanEditor(a);
    await submitForm(a, '#sec-history form[action*="/restore"] button');
    assert((await toast(a)).includes('restored'), 'toast');
    await go(a, ADMIN + '/calculators/leadgen/view');
    assert((await txt(a, '#total')) === 'PKR 84,000', 'not restored: ' + (await txt(a, '#total')));
    assert(!(await exists(a, '#designations button[data-key="trainee"]')), 'trainee still there');
  });

  await check(a, 'editor: Reset to original values', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    await cleanEditor(a);
    await submitForm(a, 'form[action$="/reset"] button');
    assert((await toast(a)).includes('reset to the original'), 'toast');
  });

  await check(a, 'calculators list: Open link and cards', async () => {
    await go(a, ADMIN + '/calculators');
    assert((await count(a, '.calc-card')) === 2, 'cards');
    const href = await a.$eval('.calc-card a[target="_blank"]', (e) => e.getAttribute('href'));
    const r = await a.goto(href, { waitUntil: 'load' });
    assert(r.status() === 200 && (await exists(a, '#total')), 'open failed');
  });

  /* ---- branding ---- */
  await check(a, 'branding: live preview follows the colour inputs', async () => {
    await go(a, ADMIN + '/branding');
    await setVal(a, '#light_teal', '#1D4ED8');
    const bg = await a.$eval('.pv-main-btn', (e) => e.style.background);
    assert(bg.includes('29, 78, 216'), 'preview bg ' + bg);
    await setVal(a, '#brand_name', 'POS FF');
    assert((await txt(a, '.pv-name')) === 'POS FF', 'preview name');
  });

  await check(a, 'branding: invalid colour is rejected', async () => {
    await setVal(a, '#light_teal', '#12');
    await a.$eval('#light_teal', (e) => e.removeAttribute('pattern'));
    await submitForm(a, 'main form button[type=submit]');
    assert((await txt(a, '.alert-danger')).length > 0, 'no error');
  });

  await check(a, 'branding: saved colour + name show in admin and calculators', async () => {
    await go(a, ADMIN + '/branding');
    await setVal(a, '#light_teal', '#1D4ED8');
    await setVal(a, '#brand_name', 'POS FF');
    await submitForm(a, 'main form button[type=submit]');
    assert((await toast(a)).includes('Branding saved'), 'toast');
    const adminBrand = await a.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--brand').trim());
    assert(adminBrand.toUpperCase() === '#1D4ED8', 'admin --brand ' + adminBrand);
    await go(a, ADMIN + '/calculators/closer/view');
    const calcBrand = await a.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--teal').trim());
    assert(calcBrand.toUpperCase() === '#1D4ED8', 'calculator --teal ' + calcBrand);
    assert((await txt(a, '.top-name')).startsWith('POS FF'), 'brand name');
    await shot(a, 'branding-blue-calculator');
  });

  await check(a, 'branding: "Use default orange" restores defaults', async () => {
    await go(a, ADMIN + '/branding');
    await a.click('[data-branding-defaults]');
    await setVal(a, '#brand_name', 'POS');
    await submitForm(a, 'main form button[type=submit]');
    assert((await val(a, '#light_teal')).toUpperCase() === '#F26522', 'not orange');
  });

  await check(a, 'audit log: filters by action, person and date', async () => {
    await go(a, ADMIN + '/audit-log?action=user.created');
    assert((await txt(a, 'tbody')).includes(FF_EMAIL), 'created user not logged');
    await go(a, ADMIN + '/audit-log?action=branding.updated');
    assert((await count(a, 'tbody tr')) >= 1, 'branding not logged');
    const tomorrow = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
    await go(a, ADMIN + '/audit-log?from=' + tomorrow);
    assert((await txt(a, 'tbody')).includes('Nothing matches'), 'date filter');
  });

  await check(a, 'my password: wrong current password rejected; generator + strength', async () => {
    await go(a, '/account/password');
    await setVal(a, '#current_password', 'definitely-wrong');
    await a.click('[data-generate-password]');
    assert((await val(a, '#password')).length === 14, 'generator');
    assert((await txt(a, '#pw-strength')) === 'Strong password.', 'strength');
    await submitForm(a, 'main form button[type=submit]');
    assert((await txt(a, '.invalid-feedback')).length > 0, 'no error');
  });

  /* ======================= USER (view only) ======================= */
  section = 'user';

  await check(u, 'private link while signed out → sign-in → back to the link', async () => {
    await u.goto(demoLink, { waitUntil: 'load' });
    assert(u.url().endsWith('/login'), 'not redirected: ' + u.url());
    await setVal(u, '#email', DEMO_EMAIL);
    await setVal(u, '#password', DEMO_PW);
    await clickNav(u, 'form button[type=submit]');
    assert(u.url() === demoLink, 'landed on ' + u.url());
  });

  await check(u, 'welcome page: greeting, two calculator cards, top tabs', async () => {
    assert((await txt(u, '.hero h1')).startsWith('Hi Demo'), 'greeting');
    assert((await count(u, '.card-link')) === 2, 'cards');
    assert((await count(u, '.calc-tabs a')) === 2, 'tabs');
    assert(!(await u.content()).includes('Admin panel'), 'admin link visible');
  });

  await check(u, 'lead gen: Sara example = PKR 84,000', async () => {
    await clickNav(u, '.card-link[href$="/leadgen"]');
    assert((await txt(u, '#total')) === 'PKR 84,000', await txt(u, '#total'));
    assert((await count(u, '#tiers .tier')) === 4 && (await count(u, '#tiers .tier.on')) === 1, 'tiers');
  });

  await check(u, 'lead gen: designation switch recalculates', async () => {
    await u.click('#designations button[data-key="slg"]');
    assert((await txt(u, '#total')) === 'PKR 51,000', await txt(u, '#total'));
    await u.click('#designations button[data-key="lg"]');
    assert((await txt(u, '#total')) === 'PKR 84,000', 'back');
  });

  await check(u, 'lead gen: month sets payday dates', async () => {
    await setVal(u, '#month', '2027-03');
    assert((await txt(u, '#p1d')).includes('25 May 2027'), await txt(u, '#p1d'));
    assert((await txt(u, '#p2d')).includes('25 Jun 2027'), await txt(u, '#p2d'));
  });

  await check(u, 'lead gen: add and remove a deal', async () => {
    await u.click('#add-lease');
    await setVal(u, '#leases .item:last-child input', '100');
    assert((await txt(u, '#total')) === 'PKR 98,000', await txt(u, '#total'));
    await u.click('#leases .item:last-child .icon-btn');
    assert((await txt(u, '#total')) === 'PKR 84,000', 'remove');
  });

  await check(u, 'lead gen: rentals and buyouts', async () => {
    await setVal(u, '#rental', '2');
    await setVal(u, '#buyouts', '1');
    assert((await txt(u, '#r-rent')) === 'PKR 5,000' && (await txt(u, '#r-buy')) === 'PKR 5,000', 'lines');
    assert((await txt(u, '#p1d')).includes('+ rentals, buyouts'), 'first payment label');
    await setVal(u, '#rental', '');
    await setVal(u, '#buyouts', '');
  });

  await check(u, 'lead gen: tier highlight + nudge follow APL', async () => {
    await setVal(u, '#apl', '8');
    const on = await u.$$eval('#tiers .tier', (ts) => ts.findIndex((t) => t.classList.contains('on')));
    assert(on === 1, 'tier index ' + on);
    assert((await txt(u, '#nudge')).includes('2 more APL'), await txt(u, '#nudge'));
  });

  await check(u, 'lead gen: growth path up / stay / below', async () => {
    const setPath = async (p0, p1, apl) => { await setVal(u, '#past-0', p0); await setVal(u, '#past-1', p1); await setVal(u, '#apl', apl); return txt(u, '#status .pill'); };
    assert((await setPath(15, 15, 15)) === 'Move up', 'up');
    assert((await setPath(6, 6, 6)) === 'Stay', 'stay');
    assert((await setPath(1, 1, 1)) === 'Below the line', 'down');
  });

  await check(u, 'toolbar: Start over clears, Load example restores', async () => {
    await u.click('#tool-reset');
    assert((await txt(u, '#total')) === 'PKR 0', 'not cleared');
    assert((await val(u, '#apl')) === '' && (await count(u, '#leases .item')) === 1, 'inputs');
    await u.click('#tool-example');
    assert((await txt(u, '#total')) === 'PKR 84,000', 'example');
  });

  await check(u, 'toolbar: Print button calls print', async () => {
    await u.evaluate(() => { window.__printed = false; window.print = () => { window.__printed = true; }; });
    await u.click('#tool-print');
    assert(await u.evaluate(() => window.__printed), 'print not called');
  });

  await check(u, 'closer: Ali example = PKR 248,000 with full retention', async () => {
    await clickNav(u, '.calc-tabs a[href$="/closer"]');
    assert((await txt(u, '#total')) === 'PKR 248,000', await txt(u, '#total'));
    assert((await txt(u, '#retline')).startsWith('4 of 4'), 'retline');
  });

  await check(u, 'closer: unticking a client → clawback + retention change', async () => {
    await u.click('.deal:first-child input[type=checkbox]');
    assert((await txt(u, '#r-lease')).includes('after clawback'), await txt(u, '#r-lease'));
    assert((await txt(u, '#retline')).startsWith('3 of 4'), await txt(u, '#retline'));
    assert((await txt(u, '#p2d')).includes('cancelled clients'), 'p2d');
    await u.click('.deal:first-child input[type=checkbox]');
  });

  await check(u, 'closer: shared vs own-lead rentals and buyouts', async () => {
    await setVal(u, '#rentalOwn', '1');
    await setVal(u, '#buyoutsOwn', '1');
    assert((await txt(u, '#r-rent')) === 'PKR 5,000' && (await txt(u, '#r-buy')) === 'PKR 10,000', 'own lines');
    await setVal(u, '#rental', '1');
    assert((await txt(u, '#r-rent')) === 'PKR 7,500', 'shared + own');
    for (const id of ['#rental', '#rentalOwn', '#buyoutsOwn']) await setVal(u, id, '');
  });

  await check(u, 'closer: designation change + Pre Closer floor + growth pills', async () => {
    await u.select('#desig', 'pre_closer');
    await setVal(u, '#past-0', '10');
    await setVal(u, '#past-1', '10');
    assert((await txt(u, '#status .pill')) === 'Move up', 'pre up (avg high)');
    await u.select('#desig', 'manager');
    assert((await txt(u, '#status .pill')) === 'Move down', await txt(u, '#status'));
    await u.click('#tool-example');
    assert((await txt(u, '#total')) === 'PKR 248,000', 'example back');
  });

  await check(u, 'phone width: sticky total bar mirrors result, Breakdown scrolls', async () => {
    await u.setViewport({ width: 390, height: 844 });
    await waitFor(() => u.$eval('.mobile-total', (e) => getComputedStyle(e).display !== 'none'));
    assert((await txt(u, '#m-total')) === (await txt(u, '#total')), 'mirror');
    await u.click('.mobile-total a');
    await waitFor(() => u.evaluate(() => window.scrollY > 300));
    await shot(u, 'user-phone-calculator');
    await u.setViewport({ width: 1366, height: 860 });
  });

  await check(u, 'theme button and account menu', async () => {
    await u.evaluate(() => localStorage.setItem('cp-theme', 'auto'));
    await u.click('[data-theme-toggle]');
    await u.click('[data-theme-toggle]');
    assert((await u.$eval('html', (h) => h.getAttribute('data-theme'))) === 'dark', 'dark');
    await shot(u, 'user-dark-calculator');
    await u.evaluate(() => window.cpTheme.set('auto'));
    await u.click('.user-menu summary');
    const items = await u.$$eval('.user-menu .menu a, .user-menu .menu button', (es) => es.map((e) => e.textContent.trim()));
    assert(items.includes('My calculators') && items.includes('Change password') && items.includes('Log out'), items.join('|'));
    assert(!items.includes('Admin panel'), 'admin link');
    await u.click('.user-menu summary');
  });

  await check(u, 'view-only: admin pages, other slugs and admin POSTs are all 404', async () => {
    for (const p of [ADMIN, ADMIN + '/users', ADMIN + '/calculators/leadgen', ADMIN + '/branding']) {
      const r = await go(u, p);
      assert(r.status() === 404, p + ' → ' + r.status());
    }
    const r = await go(u, '/c/' + 'x'.repeat(40) + '/leadgen');
    assert(r.status() === 404, 'other slug ' + r.status());
    await u.goto(demoLink, { waitUntil: 'load' });
    const status = await u.evaluate(async (adminPath) => {
      const token = document.querySelector('input[name=_token]').value;
      const fd = new FormData();
      fd.append('_token', token); fd.append('_method', 'PUT');
      fd.append('brand_name', 'Hacked'); fd.append('light_teal', '#000000');
      const res = await fetch(adminPath + '/branding', { method: 'POST', body: fd });
      return res.status;
    }, ADMIN);
    assert(status === 404, 'admin POST → ' + status);
  });

  /* ======================= CROSS-ROLE ======================= */
  section = 'cross-role';
  const ffCtx = await browser.createBrowserContext();
  const f = await newPage(ffCtx);

  await check(f, 'new user: link + login → lands on their only calculator', async () => {
    await f.goto(ffLink, { waitUntil: 'load' });
    assert(f.url().endsWith('/login'), 'no login redirect');
    await setVal(f, '#email', FF_EMAIL);
    await setVal(f, '#password', ffPassword);
    await clickNav(f, 'form button[type=submit]');
    assert(f.url() === ffLink + '/leadgen', 'landed on ' + f.url());
  });

  await check(f, 'unassigned calculator is 404', async () => {
    const r = await f.goto(ffLink + '/closer', { waitUntil: 'load' });
    assert(r.status() === 404, 'status ' + r.status());
  });

  await check(f, 'admin switches calculator off → user gets 404 → back on', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    await a.$eval('#is_active', (e) => { e.checked = false; });
    await cleanEditor(a);
    await submitForm(a, '.action-bar button[type=submit]:not([data-preview])');
    let r = await f.goto(ffLink + '/leadgen', { waitUntil: 'load' });
    assert(r.status() === 404, 'still open: ' + r.status());
    r = await go(a, ADMIN + '/calculators/leadgen/view');
    assert(r.status() === 200, 'admin cannot open switched-off calculator');
    await go(a, ADMIN + '/calculators/leadgen');
    await a.$eval('#is_active', (e) => { e.checked = true; });
    await cleanEditor(a);
    await submitForm(a, '.action-bar button[type=submit]:not([data-preview])');
    r = await f.goto(ffLink + '/leadgen', { waitUntil: 'load' });
    assert(r.status() === 200, 'not back on: ' + r.status());
  });

  await check(f, 'admin disables user mid-session → signed out → re-enabled', async () => {
    await go(a, ADMIN + '/users?q=' + encodeURIComponent(FF_EMAIL));
    await a.click('tbody .dropdown > button');
    await waitFor(() => exists(a, 'tbody .dropdown-menu.show'));
    await submitForm(a, 'tbody .dropdown-menu.show form button');
    await f.reload({ waitUntil: 'load' });
    assert(f.url().endsWith('/login'), 'still signed in: ' + f.url());
    await setVal(f, '#email', FF_EMAIL);
    await setVal(f, '#password', ffPassword);
    await clickNav(f, 'form button[type=submit]');
    assert(f.url().endsWith('/login') && (await txt(f, '.alert-danger')).length > 0, 'disabled user could sign in');
    await a.click('tbody .dropdown > button');
    await waitFor(() => exists(a, 'tbody .dropdown-menu.show'));
    await submitForm(a, 'tbody .dropdown-menu.show form button');
  });

  await check(f, 'admin resets password → old session out, new password works', async () => {
    await login(f, FF_EMAIL, ffPassword);
    assert(f.url().includes('/c/'), 'login failed after enable');
    await go(a, ADMIN + '/users?q=' + encodeURIComponent(FF_EMAIL));
    await clickNav(a, 'tbody a.btn-soft');
    await a.click('[data-generate-password]');
    const newPw = await val(a, '#password');
    await submitForm(a, 'main form[novalidate] button[type=submit]');
    assert((await txt(a, '[data-credentials]')).includes(newPw), 'no card');
    await f.reload({ waitUntil: 'load' });
    assert(f.url().endsWith('/login'), 'old session still alive: ' + f.url());
    await login(f, FF_EMAIL, ffPassword);
    assert(f.url().endsWith('/login'), 'old password still works');
    await login(f, FF_EMAIL, newPw);
    assert(f.url().includes('/c/'), 'new password failed');
    ffPassword = newPw;
  });

  /* ======================= SECURITY ======================= */
  section = 'security';
  const gCtx = await browser.createBrowserContext();
  const g = await newPage(gCtx);

  await check(g, 'no register / forgot-password / up routes; robots blocks all', async () => {
    for (const p of ['/register', '/forgot-password', '/up']) {
      const r = await go(g, p);
      assert(r.status() === 404, p + ' → ' + r.status());
    }
    await go(g, '/robots.txt');
    assert((await g.evaluate(() => document.body.innerText)).includes('Disallow: /'), 'robots');
  });

  await check(g, 'admin area hidden from guests (404, not a login redirect)', async () => {
    const r = await go(g, ADMIN);
    assert(r.status() === 404, 'status ' + r.status());
  });

  await check(g, 'privacy/security headers on login and calculator pages', async () => {
    for (const [pg, url] of [[g, '/login'], [u, null]]) {
      const r = url ? await go(pg, url) : await pg.goto(demoLink + '/closer', { waitUntil: 'load' });
      const h = r.headers();
      assert((h['x-robots-tag'] || '').includes('noindex'), 'x-robots-tag');
      assert(h['x-frame-options'] === 'DENY', 'x-frame-options');
      assert(h['referrer-policy'] === 'no-referrer', 'referrer-policy');
      const csp = h['content-security-policy'] || '';
      assert(csp.includes("script-src 'self'") && !csp.includes('googleapis'), 'csp ' + csp);
    }
  });

  await check(g, 'login throttle after repeated wrong passwords', async () => {
    let msg = '';
    for (let i = 0; i < 6; i++) {
      await go(g, '/login');
      await setVal(g, '#email', FF_EMAIL);
      await setVal(g, '#password', 'wrong-' + i);
      await clickNav(g, 'form button[type=submit]');
      msg = await txt(g, '.alert-danger').catch(() => '');
    }
    assert(msg.includes('Too many attempts'), 'last message: ' + msg);
  });

  await check(u, 'admin HTML in a label is shown as text, never run', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    await setVal(a, '#t-h_you', '<img src=x onerror="window.__xss=1">Hi');
    await cleanEditor(a);
    await submitForm(a, '.action-bar button[type=submit]:not([data-preview])');
    await u.goto(demoLink + '/leadgen', { waitUntil: 'load' });
    assert((await txt(u, '#h-you')).startsWith('<img'), 'not shown as text');
    assert(!(await exists(u, '#h-you img')), 'img element created');
    assert(!(await u.evaluate(() => window.__xss)), 'script ran');
  });
  /* ======================= MONTHLY RECORDS ======================= */
  section = 'records';
  const status = () => txt(u, '#save-status');
  const savedOptions = () => u.$$eval('#saved-months option', (os) => os.filter((o) => o.value).map((o) => o.textContent.trim()));
  const inPage = (pg, url) => pg.evaluate(async (url) => {
    const r = await fetch(url, { credentials: 'same-origin' });
    const b = new Uint8Array(await r.arrayBuffer());
    return { status: r.status, type: r.headers.get('content-type') || '', head: String.fromCharCode(...b.slice(0, 4)), size: b.length };
  }, url);

  await check(u, 'save without a month → asks for the month, nothing saved', async () => {
    await u.goto(demoLink + '/leadgen', { waitUntil: 'load' });
    await u.click('#tool-reset');
    await u.click('#tool-save');
    await waitFor(async () => (await status()).includes('Pick the month first'));
    assert((await savedOptions()).length === 0, 'something was saved');
  });

  await check(u, 'lead gen: Save this month → server total, appears in Saved months', async () => {
    await u.click('#tool-example');
    await u.click('#tool-save');
    await waitFor(async () => (await status()).includes('Saved for January 2027 · PKR 84,000'));
    const opts = await savedOptions();
    assert(opts.length === 1 && opts[0].includes('January 2027') && opts[0].includes('PKR 84,000'), opts.join('|'));
  });

  await check(u, 'saving the same month again replaces it (confirm) → one entry, new total', async () => {
    await setVal(u, '#apl', '8');
    await u.click('#tool-save');
    await waitFor(async () => (await status()).includes('PKR 51,000'));
    const opts = await savedOptions();
    assert(opts.length === 1 && opts[0].includes('PKR 51,000'), opts.join('|'));
  });

  await check(u, 'Saved months: picking January loads the saved numbers back', async () => {
    await u.click('#tool-reset');
    assert((await txt(u, '#total')) === 'PKR 0', 'not reset');
    await u.select('#saved-months', '2027-01');
    await waitFor(async () => (await txt(u, '#total')) === 'PKR 51,000');
    assert((await val(u, '#apl')) === '8' && (await val(u, '#month')) === '2027-01', 'inputs not restored');
    assert((await count(u, '#leases .item')) === 4, 'leases not restored');
    assert((await status()).includes('Showing your saved January 2027'), 'status');
  });

  await check(u, 'growth path: a saved month fills "last month" for the next month', async () => {
    await u.click('#tool-reset');
    await setVal(u, '#month', '2027-02');
    await waitFor(async () => (await val(u, '#past-1')) === '8');
    assert((await val(u, '#past-0')) === '', 'two months ago should stay empty');
  });

  await check(u, 'closer: Ali example saved = PKR 248,000', async () => {
    await u.goto(demoLink + '/closer', { waitUntil: 'load' });
    await u.click('#tool-save');
    await waitFor(async () => (await status()).includes('Saved for January 2027 · PKR 248,000'));
  });

  await check(a, 'admin: Monthly records opens on last month with "Not saved yet"', async () => {
    await go(a, ADMIN);
    await clickNav(a, '.side-nav a[href$="/records"]');
    const now = new Date();
    const last = new Date(now.getFullYear(), now.getMonth() - 1, 1).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
    assert((await txt(a, '[data-period]')) === last, 'period ' + (await txt(a, '[data-period]')));
    assert((await txt(a, '.filter-chips a.active')) === 'Last month', 'active chip');
    const missing = await a.$$eval('[data-missing] .missing-chip', (cs) => cs.map((c) => c.title));
    assert(missing.includes(DEMO_EMAIL), 'demo user not in "Not saved yet": ' + missing.join('|'));
  });

  await check(a, 'admin: All months shows both saved months with totals', async () => {
    await clickNav(a, '.filter-chips a[href*="all=1"]');
    const body = await txt(a, '[data-records-table] tbody');
    assert(body.includes('PKR 51,000') && body.includes('PKR 248,000'), 'rows');
    assert((await txt(a, '[data-kpi="total-earnings"] .kpi-value')) === 'PKR 299,000', 'kpi ' + (await txt(a, '[data-kpi="total-earnings"] .kpi-value')));
  });

  await check(a, 'admin: filter by calculator and from/to months', async () => {
    await go(a, ADMIN + '/records?from=2027-01&to=2027-01&calculator=closer');
    const rows = await count(a, '[data-records-table] tbody tr');
    assert(rows >= 1 && (await txt(a, '[data-records-table] tbody')).includes('PKR 248,000') && !(await txt(a, '[data-records-table] tbody')).includes('PKR 51,000'), 'closer filter');
    assert((await txt(a, '[data-period]')) === 'January 2027', 'period');
  });

  await check(a, 'admin: record detail shows inputs, payments and retention', async () => {
    await clickNav(a, '[data-records-table] tbody a.btn-soft');
    assert((await txt(a, '[data-total]')) === 'PKR 248,000', 'total');
    const page = await txt(a, 'main');
    assert(page.includes('Retention bonus') && page.includes('Still with us') && page.includes('First payment'), 'details');
  });

  await check(a, 'admin: record PDF, list PDF and Excel downloads', async () => {
    const pdfHref = await a.$eval('a[href$="/pdf"]', (e) => e.href);
    let r = await inPage(a, pdfHref);
    assert(r.status === 200 && r.type.includes('pdf') && r.head === '%PDF', 'record pdf ' + JSON.stringify(r));
    r = await inPage(a, BASE + ADMIN + '/records/export/pdf?all=1');
    assert(r.status === 200 && r.head === '%PDF' && r.size > 2000, 'list pdf ' + JSON.stringify(r));
    r = await inPage(a, BASE + ADMIN + '/records/export/xlsx?all=1');
    assert(r.status === 200 && r.type.includes('spreadsheet') && r.head.startsWith('PK'), 'xlsx ' + JSON.stringify(r));
  });

  await check(u, 'view-only user cannot open or delete records in the admin area', async () => {
    const r = await go(u, ADMIN + '/records');
    assert(r.status() === 404, 'records page ' + r.status());
  });

  await check(a, 'admin deletes saved months (confirm) → gone, audit logged', async () => {
    for (let i = 0; i < 2; i++) {
      await go(a, ADMIN + '/records?all=1&q=' + encodeURIComponent(DEMO_EMAIL));
      if (!(await exists(a, '[data-records-table] tbody a.btn-soft'))) break;
      await clickNav(a, '[data-records-table] tbody a.btn-soft');
      await submitForm(a, 'form[action*="/records/"] button.btn-outline-danger');
      assert((await toast(a)).startsWith('Deleted'), 'toast');
    }
    await go(a, ADMIN + '/records?all=1&q=' + encodeURIComponent(DEMO_EMAIL));
    assert((await txt(a, '[data-records-table] tbody')).includes('No saved months'), 'still listed');
    await go(a, ADMIN + '/audit-log?action=record.deleted');
    assert((await count(a, 'tbody tr')) >= 2, 'not audited');
  });

  /* ======================= DEMO ACCOUNTS ======================= */
  section = 'demo';
  const artisan = (...args) => execFileSync('php', ['artisan', ...args, '--no-ansi'], { cwd: ROOT, encoding: 'utf8' });
  const demoOut = artisan('pos:demo', '--domain=example.com');
  const pwOf = (i) => [...demoOut.matchAll(/Password:\s+(\S+)/g)][i][1];
  const demoUserLink = (demoOut.match(/Private link:\s+(\S+)/) || [])[1];
  const DEMO_CREATED = `demo.created.${STAMP}@example.com`;
  const dCtx = await browser.createBrowserContext();
  const duCtx = await browser.createBrowserContext();
  const d = await newPage(dCtx);
  const du = await newPage(duCtx);

  await check(d, 'pos:demo logins work; demo admin sees the Demo mode bar without Remove', async () => {
    assert(demoUserLink && /\/c\/[A-Za-z0-9]{40}$/.test(demoUserLink), 'no private link in command output');
    await login(d, 'demo.admin@example.com', pwOf(0));
    assert(d.url().endsWith(ADMIN), 'landed on ' + d.url());
    assert((await txt(d, '[data-demo-notice]')).includes('Demo mode: 2 test accounts'), 'notice text');
    assert(!(await exists(d, 'form[action$="/demo-accounts"]')), 'demo admin sees Remove button');
  });

  await check(d, 'user created by the demo admin is marked Demo', async () => {
    await go(d, ADMIN + '/users/create');
    await setVal(d, '#name', 'Client Created');
    await setVal(d, '#email', DEMO_CREATED);
    await d.click('[data-generate-password]');
    await submitForm(d, 'main form[novalidate] button[type=submit]');
    assert(await exists(d, '[data-credentials]'), 'no credentials card');
    await go(d, ADMIN + '/users?filter=demo');
    const rows = await d.$$eval('tbody tr', (trs) => trs.map((t) => t.innerText));
    assert(rows.length === 3 && rows.every((r) => r.includes('Demo')), 'demo rows: ' + rows.length);
    assert(rows.some((r) => r.includes(DEMO_CREATED)), 'created user not in Demo filter');
  });

  await check(d, 'demo admin cannot delete or disable the real admin', async () => {
    await go(d, ADMIN + '/users?q=' + encodeURIComponent(ADMIN_EMAIL));
    await clickNav(d, 'tbody a.btn-soft');
    await submitForm(d, 'form[action*="/users/"] button.btn-outline-danger');
    assert((await txt(d, '.alert-danger')).includes('Demo accounts cannot change the real admin'), 'no guard message');
    await go(d, ADMIN + '/users?q=' + encodeURIComponent(ADMIN_EMAIL));
    assert((await txt(d, 'tbody')).includes('Active'), 'real admin not active any more');
  });

  await check(du, 'demo user: private link opens the calculators, admin is 404', async () => {
    await du.goto(demoUserLink, { waitUntil: 'load' });
    await setVal(du, '#email', 'demo.user@example.com');
    await setVal(du, '#password', pwOf(1));
    await clickNav(du, 'form button[type=submit]');
    assert(du.url() === demoUserLink, 'landed on ' + du.url());
    const r = await du.goto(demoUserLink + '/closer', { waitUntil: 'load' });
    assert(r.status() === 200 && (await txt(du, '#total')).startsWith('PKR'), 'closer not shown');
    const adm = await du.goto(BASE + ADMIN, { waitUntil: 'load' });
    assert(adm.status() === 404, 'admin status ' + adm.status());
  });

  await check(a, 'real admin: Demo bar with Remove, then removes all demo accounts', async () => {
    await go(a, ADMIN);
    assert((await txt(a, '[data-demo-notice]')).includes('3 test accounts'), 'notice count');
    await submitForm(a, 'form[action$="/demo-accounts"] button[type=submit]');
    assert((await toast(a)).includes('Removed 3 demo account(s)'), 'toast');
    assert(!(await exists(a, '[data-demo-notice]')), 'notice still shown');
    await go(a, ADMIN + '/users?q=example.com');
    const body = await txt(a, 'tbody');
    assert(!body.includes('demo.admin@') && !body.includes(DEMO_CREATED), 'demo users still listed');
  });

  await check(du, 'removed demo user is signed out immediately', async () => {
    await du.goto(demoUserLink + '/closer', { waitUntil: 'load' });
    assert(du.url().endsWith('/login'), 'still in: ' + du.url());
  });

  await check(d, 'removed demo admin is signed out immediately', async () => {
    const r = await go(d, ADMIN + '/users');
    assert(r.status() === 404, 'admin users status ' + r.status());
    await go(d, '/login');
    assert(await exists(d, '#email'), 'not on the sign-in form');
  });
  await dCtx.close();
  await duCtx.close();
} finally {
  /* ======================= CLEAN-UP ======================= */
  section = 'cleanup';
  try {
    await go(a, ADMIN + '/calculators/leadgen');
    await cleanEditor(a);
    await submitForm(a, 'form[action$="/reset"] button');
    log('cleanup: lead gen reset to original');
  } catch (e) { log('cleanup: lead gen reset failed ' + e.message); }
  try {
    for (let i = 0; i < 3; i++) {
      await go(a, ADMIN + '/records?all=1&q=' + encodeURIComponent(DEMO_EMAIL));
      if (!(await exists(a, '[data-records-table] tbody a.btn-soft'))) break;
      await clickNav(a, '[data-records-table] tbody a.btn-soft');
      await submitForm(a, 'form[action*="/records/"] button.btn-outline-danger');
      log('cleanup: saved month deleted');
    }
  } catch (e) { log('cleanup: saved months delete failed ' + e.message); }
  try {
    await go(a, ADMIN + '/users?q=' + encodeURIComponent(FF_EMAIL));
    if (await exists(a, 'tbody a.btn-soft')) {
      await clickNav(a, 'tbody a.btn-soft');
      await submitForm(a, 'form[action*="/users/"] button.btn-outline-danger');
      log('cleanup: test user deleted');
    }
  } catch (e) { log('cleanup: test user delete failed ' + e.message); }
  try {
    const left = execFileSync('php', ['artisan', 'pos:demo-remove', '--force', '--no-ansi'], { cwd: ROOT, encoding: 'utf8' }).trim();
    if (!left.startsWith('No demo')) log('cleanup: ' + left);
  } catch (e) { log('cleanup: demo removal failed ' + e.message); }
  fs.writeFileSync(path.join(OUT, 'results.json'), JSON.stringify({ ffEmail: FF_EMAIL, results }, null, 2));
  const fails = results.filter((r) => !r.ok);
  log(`\nTOTAL ${results.length} checks — ${results.length - fails.length} PASS, ${fails.length} FAIL`);
  for (const r of fails) log(`  FAIL [${r.section}] ${r.name} :: ${r.err}`);
  await browser.close();
}
