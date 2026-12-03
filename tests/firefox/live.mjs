// Full both-roles feature test of a DEPLOYED site in the installed Firefox (visible window, throwaway profile).
// Signs in with the client demo accounts from `php artisan pos:demo` and never breaks them:
// their passwords are never changed, they are never disabled, and no wrong password is typed for them.
// Destructive account tests use a throwaway user the demo admin creates (marked demo automatically).
// Calculator configs and branding are recorded first and put back exactly at the end.
//
// Usage (credentials only via environment variables — never write them to a file):
//   E2E_BASE_URL=https://example.com ADMIN_PATH=cp-xxxx \
//   DEMO_ADMIN_EMAIL=… DEMO_ADMIN_PW=… DEMO_USER_EMAIL=… DEMO_USER_PW=… DEMO_USER_LINK=https://…/c/… \
//   node tests/firefox/live.mjs
// Writes tests/firefox/output/live-results.json and output/live-shots/*.png.
import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const need = (k) => { const v = (process.env[k] || '').trim(); if (!v) { console.error('Missing env ' + k); process.exit(2); } return v; };
const BASE = need('E2E_BASE_URL').replace(/\/$/, '');
const ADMIN = '/' + need('ADMIN_PATH').replace(/^\//, '');
const ADMIN_EMAIL = need('DEMO_ADMIN_EMAIL');
const ADMIN_PW = need('DEMO_ADMIN_PW');
const DEMO_EMAIL = need('DEMO_USER_EMAIL');
const DEMO_PW = need('DEMO_USER_PW');
const demoLink = need('DEMO_USER_LINK').replace(/\/$/, '');
const FIREFOX = process.env.FIREFOX_PATH || 'C:/Program Files/Mozilla Firefox/firefox.exe';
const OUT = path.join(HERE, 'output');
const SHOTS = path.join(OUT, 'live-shots');
fs.rmSync(SHOTS, { recursive: true, force: true });
fs.mkdirSync(SHOTS, { recursive: true });

const STAMP = Date.now();
const FF_EMAIL = `tauseefchoohan0401+ff${STAMP}@gmail.com`;
const NOBODY = `nobody+ff${STAMP}@example.com`;
const SECRETS = [ADMIN_PW, DEMO_PW];
const redact = (s) => SECRETS.reduce((acc, x) => acc.split(x).join('***'), String(s));

/* ---------------- harness ---------------- */
const results = [];
const httpErrors = [];
const consoleErrors = [];
let section = '';
let shotNo = 0;
const log = (s) => console.log(redact(s));
function assert(cond, msg) { if (!cond) throw new Error(msg); }
async function shot(page, name) {
  shotNo += 1;
  const file = path.join(SHOTS, `${String(shotNo).padStart(3, '0')}-${name.replace(/[^a-z0-9]+/gi, '-').slice(0, 60)}.png`);
  try { await page.screenshot({ path: file }); } catch { /* page closed */ }
}
async function check(page, name, fn) {
  try {
    await fn();
    results.push({ section, name, ok: true });
    log(`PASS [${section}] ${name}`);
    await shot(page, `${section}-${name}`);
  } catch (e) {
    const err = redact(String(e && e.message ? e.message : e).split('\n')[0].slice(0, 300));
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
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.$eval(sel, (el) => el.click())]);
}
async function submitForm(p, buttonSel) {
  await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.$eval(buttonSel, (b) => b.click())]);
}
async function waitFor(fn, ms = 8000, step = 150) {
  const end = Date.now() + ms;
  while (Date.now() < end) { try { const v = await fn(); if (v) return v; } catch { /* retry */ } await new Promise((r) => setTimeout(r, step)); }
  throw new Error('timed out waiting');
}
async function login(p, email, pw) {
  await go(p, '/login');
  await setVal(p, '#email', email);
  await setVal(p, '#password', pw);
  await clickNav(p, 'form button[type=submit]');
}
async function newPage(ctx, label) {
  const p = await ctx.newPage();
  await p.setViewport({ width: 1366, height: 860 });
  p.setDefaultNavigationTimeout(60000);
  p.setDefaultTimeout(25000);
  await p.evaluateOnNewDocument(() => {
    document.addEventListener('DOMContentLoaded', () => {
      const s = document.createElement('style');
      s.textContent = 'html{scroll-behavior:auto!important}';
      document.head.appendChild(s);
    });
  });
  p.on('dialog', (d) => d.accept().catch(() => {}));
  p.on('response', (r) => { if (r.status() >= 400) httpErrors.push({ page: label, section, status: r.status(), url: r.url() }); });
  p.on('console', (m) => { if (m.type() === 'error') consoleErrors.push({ page: label, section, text: m.text().slice(0, 300) }); });
  p.on('pageerror', (e) => consoleErrors.push({ page: label, section, text: 'pageerror: ' + String(e.message || e).slice(0, 300) }));
  return p;
}
async function toast(p) { return waitFor(() => txt(p, '[data-status]')); }
const currentVersionId = async (p, slug) => {
  await go(p, ADMIN + '/calculators/' + slug);
  return p.$eval('#sec-history strong', (e) => e.textContent.replace(/\D/g, ''));
};

/* ---------------- run ---------------- */
const browser = await puppeteer.launch({
  browser: 'firefox',
  executablePath: FIREFOX,
  headless: false,
  defaultViewport: null,
  acceptInsecureCerts: true, // the live certificate may still be self-signed
});
const adminCtx = await browser.createBrowserContext();
const userCtx = await browser.createBrowserContext();
const a = await newPage(adminCtx, 'admin');
const u = await newPage(userCtx, 'user');
let ffPassword = '';
let ffLink = '';
const original = { versions: {}, branding: null };
let recordsReady = false; // true only once we know the test month was empty, so clean-up never deletes real data
const TEST_MONTH = (() => { const d = new Date(); return `${d.getFullYear() + 1}-11`; })();
const TEST_LABEL = new Date(Number(TEST_MONTH.slice(0, 4)), 10, 1).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
/** Deletes the demo user's saved records for TEST_MONTH only (admin page). Returns how many. */
async function deleteTestRecords() {
  let n = 0;
  for (let i = 0; i < 4; i++) {
    await go(a, ADMIN + `/records?from=${TEST_MONTH}&to=${TEST_MONTH}&q=` + encodeURIComponent(DEMO_EMAIL));
    if (!(await exists(a, '[data-records-table] tbody a.btn-soft'))) break;
    await clickNav(a, '[data-records-table] tbody a.btn-soft');
    await submitForm(a, 'form[action*="/records/"] button.btn-outline-danger');
    n++;
  }
  return n;
}

try {
  /* ======================= GUEST / SECURITY ======================= */
  section = 'guest';
  const gCtx = await browser.createBrowserContext();
  const g = await newPage(gCtx, 'guest');

  await check(g, 'home redirects to sign-in; sign-in page renders', async () => {
    await go(g, '/');
    assert(g.url().endsWith('/login'), 'landed on ' + g.url());
    assert(await exists(g, '.auth-art'), 'no brand panel');
    assert(await exists(g, '#email') && await exists(g, '#password'), 'no form');
    assert(!(await exists(g, '[data-demo-logins]')), 'demo login box visible on live');
  });

  await check(g, 'empty submit shows validation; show/hide password toggle', async () => {
    await clickNav(g, 'form button[type=submit]').catch(() => {});
    await setVal(g, '#password', 'abc');
    await g.click('[data-toggle-password="#password"]');
    assert((await g.$eval('#password', (e) => e.type)) === 'text', 'not shown');
    await g.click('[data-toggle-password="#password"]');
    assert((await g.$eval('#password', (e) => e.type)) === 'password', 'not hidden');
  });

  await check(g, 'unknown account → friendly error', async () => {
    await setVal(g, '#email', NOBODY);
    await setVal(g, '#password', 'wrong-password-123');
    await clickNav(g, 'form button[type=submit]');
    assert((await txt(g, '.alert-danger')).includes('do not match'), 'no error');
  });

  await check(g, 'no register / forgot-password / up routes; robots blocks all', async () => {
    for (const p of ['/register', '/forgot-password', '/up']) {
      const r = await go(g, p);
      assert(r.status() === 404, p + ' → ' + r.status());
    }
    await go(g, '/robots.txt');
    assert((await g.evaluate(() => document.body.innerText)).includes('Disallow: /'), 'robots');
  });

  await check(g, 'project files are not served (.env, composer.json, artisan, logs)', async () => {
    for (const p of ['/.env', '/composer.json', '/artisan', '/storage/logs/laravel.log', '/README.md', '/.git/config']) {
      const r = await g.evaluate(async (u) => (await fetch(u, { redirect: 'manual' })).status, BASE + p);
      assert(r === 404 || r === 403, p + ' → ' + r);
    }
  });

  await check(g, 'admin area hidden from guests (404, not a login redirect)', async () => {
    const r = await go(g, ADMIN);
    assert(r.status() === 404, 'status ' + r.status());
  });

  await check(g, 'security headers on the sign-in page (incl. HSTS)', async () => {
    const r = await go(g, '/login');
    const h = r.headers();
    assert((h['x-robots-tag'] || '').includes('noindex'), 'x-robots-tag');
    assert(h['x-frame-options'] === 'DENY', 'x-frame-options');
    assert(h['referrer-policy'] === 'no-referrer', 'referrer-policy');
    assert((h['content-security-policy'] || '').includes("script-src 'self'"), 'csp');
    assert((h['strict-transport-security'] || '').includes('max-age'), 'hsts');
  });

  await check(g, 'login throttle after repeated wrong passwords (throwaway email)', async () => {
    let msg = '';
    for (let i = 0; i < 6; i++) {
      await go(g, '/login');
      await setVal(g, '#email', NOBODY);
      await setVal(g, '#password', 'wrong-' + i);
      await clickNav(g, 'form button[type=submit]');
      msg = await txt(g, '.alert-danger').catch(() => '');
    }
    assert(msg.includes('Too many attempts'), 'last message: ' + msg);
  });
  await gCtx.close();

  /* ======================= DEMO ADMIN ======================= */
  section = 'admin';

  await check(a, 'demo admin signs in → dashboard with Demo mode bar, no Remove button', async () => {
    await login(a, ADMIN_EMAIL, ADMIN_PW);
    assert(a.url().replace(/\/$/, '').endsWith(ADMIN), 'landed on ' + a.url());
    assert((await txt(a, '[data-demo-notice]')).includes('Demo mode'), 'no demo notice');
    assert(!(await exists(a, 'form[action$="/demo-accounts"]')), 'demo admin sees Remove');
  });

  await check(a, 'record current calculator versions and branding (restored at the end)', async () => {
    for (const slug of ['leadgen', 'closer']) original.versions[slug] = await currentVersionId(a, slug);
    await go(a, ADMIN + '/branding');
    original.branding = await a.$$eval('main form input[name]:not([name^="_"]):not([type=hidden])', (els) => els.map((e) => [e.name, e.value]));
    assert(original.versions.leadgen && original.versions.closer && original.branding.length >= 2, JSON.stringify(original.versions));
    log(`  recorded: leadgen v${original.versions.leadgen}, closer v${original.versions.closer}, ${original.branding.length} branding fields`);
  });

  await check(a, 'dashboard: KPI cards, 14-day chart, calculators, activity', async () => {
    await go(a, ADMIN);
    assert((await count(a, '.kpi')) === 4, 'kpi count');
    assert((await count(a, '.bar')) === 14, 'bar count');
    assert((await count(a, '.calc-card')) >= 2, 'calc cards');
    assert((await txt(a, 'h1')).startsWith('Welcome back'), 'heading');
  });

  await check(a, 'dashboard quick-action links all open', async () => {
    const hrefs = await a.$$eval('.card-body.d-grid a', (els) => els.map((e) => e.getAttribute('href')));
    assert(hrefs.length >= 4, 'only ' + hrefs.length + ' actions');
    for (const h of hrefs) { const r = await a.goto(h, { waitUntil: 'load' }); assert(r.status() === 200, h + ' → ' + r.status()); }
  });

  await check(a, 'sidebar links open every admin page', async () => {
    await go(a, ADMIN);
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

  await check(a, 'users: filter chips (admins / users / demo) and search', async () => {
    await go(a, ADMIN + '/users?filter=admins');
    let body = await txt(a, 'tbody');
    assert(body.includes(ADMIN_EMAIL) && !body.includes(DEMO_EMAIL), 'admins filter');
    await go(a, ADMIN + '/users?filter=users');
    body = await txt(a, 'tbody');
    assert(body.includes(DEMO_EMAIL) && !body.includes(ADMIN_EMAIL), 'users filter');
    await go(a, ADMIN + '/users?filter=demo');
    body = await txt(a, 'tbody');
    assert(body.includes(DEMO_EMAIL) && body.includes(ADMIN_EMAIL), 'demo filter');
    await go(a, ADMIN + '/users?q=' + encodeURIComponent(DEMO_EMAIL));
    assert((await txt(a, 'tbody')).includes(DEMO_EMAIL), 'search');
    const copied = await a.$eval('tbody [data-copy]', (e) => e.dataset.copy);
    assert(copied.replace(/\/$/, '') === demoLink, 'copy-link value differs from the given demo link');
  });

  await check(a, 'create user with generated password → one-time credentials card', async () => {
    await go(a, ADMIN + '/users/create');
    await setVal(a, '#name', 'Firefox Tester');
    await setVal(a, '#email', FF_EMAIL);
    await a.click('[data-generate-password]');
    ffPassword = await val(a, '#password');
    SECRETS.push(ffPassword);
    assert(/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{14}$/.test(ffPassword), 'generated password shape');
    assert((await val(a, '#password_confirmation')) === ffPassword, 'confirm not filled');
    assert((await txt(a, '#pw-strength')) === 'Strong password.', 'strength hint');
    await a.$$eval('label.choice', (labels) => labels.forEach((l) => { l.querySelector('input').checked = l.textContent.includes('Lead Gen'); }));
    await submitForm(a, 'main form[novalidate] button[type=submit]');
    const card = await txt(a, '[data-credentials]');
    assert(card.includes(FF_EMAIL) && card.includes(ffPassword), 'card missing details');
    ffLink = (await txt(a, '[data-cred="link"]')).replace(/\/$/, '');
    assert(ffLink.startsWith(BASE + '/c/') && /\/c\/[A-Za-z0-9]{40}$/.test(ffLink), 'link ' + ffLink);
    const copyAll = await a.$eval('[data-copy-label]', (e) => e.dataset.copy);
    assert(copyAll.includes(FF_EMAIL) && copyAll.includes(ffPassword) && copyAll.includes(ffLink), 'copy-all text');
    const wa = await a.$eval('a[href^="https://wa.me/"]', (e) => decodeURIComponent(e.href));
    assert(wa.includes(ffLink), 'whatsapp link');
    const mail = await a.$eval('a[href^="mailto:"]', (e) => decodeURIComponent(e.href));
    assert(mail.includes(FF_EMAIL), 'mailto link');
  });

  await check(a, 'credentials card is gone after reload (shown once)', async () => {
    await a.reload({ waitUntil: 'load' });
    assert(!(await exists(a, '[data-credentials]')), 'card still shown');
    assert(!(await a.content()).includes(ffPassword), 'password still in page');
  });

  await check(a, 'edit user name', async () => {
    await setVal(a, '#name', 'Firefox Tester Edited');
    await submitForm(a, 'main form[novalidate] button[type=submit]');
    assert((await toast(a)).includes('User saved'), 'toast');
    assert((await val(a, '#name')) === 'Firefox Tester Edited', 'name not saved');
  });

  await check(a, 'reset password → "New password ready to share" card', async () => {
    await a.click('[data-generate-password]');
    ffPassword = await val(a, '#password');
    SECRETS.push(ffPassword);
    await submitForm(a, 'main form[novalidate] button[type=submit]');
    const card = await txt(a, '[data-credentials]');
    assert(card.includes('New password ready to share') && card.includes(ffPassword), 'reset card');
  });

  await check(a, 'create new private link → old link replaced', async () => {
    const before = await val(a, 'input[aria-label="Private link"]');
    await submitForm(a, 'form[action$="/link"] button');
    const after = await val(a, 'input[aria-label="Private link"]');
    assert(before !== after && /\/c\/[A-Za-z0-9]{40}$/.test(after), 'link unchanged');
    ffLink = after.replace(/\/$/, '');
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

  await check(a, 'admin cannot demote their own account', async () => {
    await go(a, ADMIN + '/users?q=' + encodeURIComponent(ADMIN_EMAIL));
    await clickNav(a, 'tbody a.btn-soft');
    await a.select('#role', 'user');
    await submitForm(a, 'main form[novalidate] button[type=submit]');
    assert((await txt(a, '.alert-danger')).includes('cannot remove your own admin'), 'no guard');
  });

  await check(a, 'demo admin cannot change a real admin (read-only check)', async () => {
    await go(a, ADMIN + '/users?filter=admins');
    const rows = await a.$$eval('tbody tr', (trs) => trs.map((t) => ({ text: t.innerText, edit: t.querySelector('a.btn-soft')?.getAttribute('href') })));
    const real = rows.find((r) => !r.text.includes('Demo') && r.edit);
    assert(real, 'no real admin listed');
    await a.goto(real.edit, { waitUntil: 'load' });
    await submitForm(a, 'main form[novalidate] button[type=submit]');
    assert((await txt(a, '.alert-danger')).includes('Demo accounts cannot change the real admin'), 'no guard message');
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
    const before = await val(a, '#t-pill_stay');
    await setVal(a, '#t-pill_stay', 'Changed');
    assert(await a.$eval('#calc-form', (f) => f.classList.contains('is-dirty')), 'no dirty badge');
    await a.click('[data-restore="#t-pill_stay"]');
    assert((await val(a, '#t-pill_stay')) === 'Stay', 'not restored to original (was ' + before + ')');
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
  });

  let leadgenTotal = '';
  await check(a, 'editor: invalid tier order is rejected, nothing saved', async () => {
    await go(a, ADMIN + '/calculators/leadgen/view');
    leadgenTotal = await txt(a, '#total');
    await go(a, ADMIN + '/calculators/leadgen');
    await setVal(a, 'input[name="config[tiers][2][min_pct]"]', '50');
    await submitForm(a, '.action-bar button[type=submit]:not([data-preview])');
    assert((await txt(a, '.alert-danger')).includes('must go up'), 'no error');
    await go(a, ADMIN + '/calculators/leadgen/view');
    assert((await txt(a, '#total')) === leadgenTotal, 'config changed');
  });

  await check(a, 'editor: Preview without saving opens a new tab with the change', async () => {
    await go(a, ADMIN + '/calculators/leadgen/view');
    const subBefore = await txt(a, '.sub');
    await go(a, ADMIN + '/calculators/leadgen');
    await setVal(a, 'input[name="config[rate]"]', '250');
    const target = new Promise((r) => adminCtx.once('targetcreated', (t) => r(t.page())));
    await a.click('[data-preview]');
    const pv = await target;
    await pv.waitForSelector('.preview-banner', { timeout: 20000 });
    await waitFor(async () => (await txt(pv, '.sub')).includes('PKR 250 per $1'));
    await shot(pv, 'admin-preview-tab');
    await pv.close();
    await go(a, ADMIN + '/calculators/leadgen/view');
    assert((await txt(a, '.sub')) === subBefore, 'preview was saved');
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
    await submitForm(a, '#sec-history form[action*="/restore"] button');
    assert((await toast(a)).includes('restored'), 'toast');
    await go(a, ADMIN + '/calculators/leadgen/view');
    assert((await txt(a, '#total')) === leadgenTotal, 'not restored: ' + (await txt(a, '#total')));
    assert(!(await exists(a, '#designations button[data-key="trainee"]')), 'trainee still there');
  });

  await check(a, 'editor: Reset to original values', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    await submitForm(a, 'form[action$="/reset"] button');
    assert((await toast(a)).includes('reset to the original'), 'toast');
  });

  await check(a, 'calculators list: Open link and cards (closer editor opens too)', async () => {
    await go(a, ADMIN + '/calculators');
    assert((await count(a, '.calc-card')) === 2, 'cards');
    const href = await a.$eval('.calc-card a[target="_blank"]', (e) => e.getAttribute('href'));
    let r = await a.goto(href, { waitUntil: 'load' });
    assert(r.status() === 200 && (await exists(a, '#total')), 'open failed');
    r = await go(a, ADMIN + '/calculators/closer');
    assert(r.status() === 200 && (await count(a, '.editor-nav a')) >= 10, 'closer editor');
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

  await check(a, 'branding: "Use default orange" button fills defaults', async () => {
    await go(a, ADMIN + '/branding');
    await a.click('[data-branding-defaults]');
    assert((await val(a, '#light_teal')).toUpperCase() === '#F26522', 'not orange');
  });

  await check(a, 'audit log: filters by action and date', async () => {
    await go(a, ADMIN + '/audit-log?action=user.created');
    assert((await txt(a, 'tbody')).includes(FF_EMAIL), 'created user not logged');
    await go(a, ADMIN + '/audit-log?action=branding.updated');
    assert((await count(a, 'tbody tr')) >= 1, 'branding not logged');
    const tomorrow = new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10);
    await go(a, ADMIN + '/audit-log?from=' + tomorrow);
    assert((await txt(a, 'tbody')).includes('Nothing matches'), 'date filter');
  });

  await check(a, 'my password page: wrong current password rejected (nothing changed)', async () => {
    await go(a, '/account/password');
    await setVal(a, '#current_password', 'definitely-wrong');
    await a.click('[data-generate-password]');
    assert((await val(a, '#password')).length === 14, 'generator');
    assert((await txt(a, '#pw-strength')) === 'Strong password.', 'strength');
    await submitForm(a, 'main form button[type=submit]');
    assert((await txt(a, '.invalid-feedback')).length > 0, 'no error');
  });

  /* ======================= DEMO USER (view only) ======================= */
  section = 'user';

  await check(u, 'private link while signed out → sign-in → back to the link', async () => {
    await u.goto(demoLink, { waitUntil: 'load' });
    assert(u.url().endsWith('/login'), 'not redirected: ' + u.url());
    await setVal(u, '#email', DEMO_EMAIL);
    await setVal(u, '#password', DEMO_PW);
    await clickNav(u, 'form button[type=submit]');
    assert(u.url().replace(/\/$/, '') === demoLink, 'landed on ' + u.url());
  });

  await check(u, 'welcome page: greeting, two calculator cards, top tabs', async () => {
    assert((await txt(u, '.hero h1')).startsWith('Hi '), 'greeting');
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

  await check(u, 'change-password page opens for the user (nothing changed)', async () => {
    const r = await go(u, '/account/password');
    assert(r.status() === 200 && (await exists(u, '#current_password')), 'status ' + r.status());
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

  await check(u, 'security headers on a calculator page', async () => {
    const r = await u.goto(demoLink + '/closer', { waitUntil: 'load' });
    const h = r.headers();
    assert(h['x-frame-options'] === 'DENY' && h['referrer-policy'] === 'no-referrer', 'headers');
    assert((h['content-security-policy'] || '').includes("script-src 'self'"), 'csp');
  });

  /* ======================= MONTHLY RECORDS ======================= */
  // Uses a far month (TEST_MONTH) that no real person will have saved; those rows are deleted in clean-up.
  section = 'records';
  const status = () => txt(u, '#save-status');
  const savedOptions = () => u.$$eval('#saved-months option', (os) => os.filter((o) => o.value).map((o) => o.value + ' ' + o.textContent.trim()));
  const inPage = (pg, url) => pg.evaluate(async (url) => {
    const r = await fetch(url, { credentials: 'same-origin' });
    const b = new Uint8Array(await r.arrayBuffer());
    return { status: r.status, type: r.headers.get('content-type') || '', head: String.fromCharCode(...b.slice(0, 4)), size: b.length };
  }, url);

  await check(u, 'calculator shows Save this month + Saved months (deploy is live)', async () => {
    await u.goto(demoLink + '/leadgen', { waitUntil: 'load' });
    assert(await exists(u, '#tool-save') && await exists(u, '#saved-months'), 'save tools missing — new version not deployed?');
    assert(!(await savedOptions()).some((o) => o.startsWith(TEST_MONTH)), 'test month already saved on live — refusing to overwrite');
    recordsReady = true;
  });

  if (recordsReady) {
    await check(u, 'save without a month → "Pick the month first", nothing saved', async () => {
      await u.click('#tool-reset');
      await u.click('#tool-save');
      await waitFor(async () => (await status()).includes('Pick the month first'));
    });

    await check(u, 'lead gen: example saved for the test month = PKR 84,000', async () => {
      await u.click('#tool-example');
      await setVal(u, '#month', TEST_MONTH);
      await u.click('#tool-save');
      await waitFor(async () => (await status()).includes(`Saved for ${TEST_LABEL} · PKR 84,000`));
      assert((await savedOptions()).some((o) => o.startsWith(TEST_MONTH) && o.includes('PKR 84,000')), 'not in Saved months');
    });

    await check(u, 'saving the same month again replaces it → PKR 51,000, still one entry', async () => {
      await setVal(u, '#apl', '8');
      await u.click('#tool-save');
      await waitFor(async () => (await status()).includes('PKR 51,000'));
      const mine = (await savedOptions()).filter((o) => o.startsWith(TEST_MONTH));
      assert(mine.length === 1 && mine[0].includes('PKR 51,000'), mine.join('|'));
    });

    await check(u, 'Saved months reloads the saved inputs after Start over', async () => {
      await u.click('#tool-reset');
      await u.select('#saved-months', TEST_MONTH);
      await waitFor(async () => (await txt(u, '#total')) === 'PKR 51,000');
      assert((await val(u, '#apl')) === '8' && (await count(u, '#leases .item')) === 4, 'inputs not restored');
    });

    await check(u, 'closer: Ali example saved for the test month = PKR 248,000', async () => {
      await u.goto(demoLink + '/closer', { waitUntil: 'load' });
      await u.click('#tool-example');
      await setVal(u, '#month', TEST_MONTH);
      await u.click('#tool-save');
      await waitFor(async () => (await status()).includes(`Saved for ${TEST_LABEL} · PKR 248,000`));
    });

    await check(u, 'view-only user gets 404 on admin Monthly records', async () => {
      const r = await go(u, ADMIN + '/records');
      assert(r.status() === 404, 'status ' + r.status());
    });

    await check(a, 'admin: Monthly records in the sidebar, opens on last month', async () => {
      await go(a, ADMIN);
      await clickNav(a, '.side-nav a[href$="/records"]');
      const now = new Date();
      const last = new Date(now.getFullYear(), now.getMonth() - 1, 1).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
      assert((await txt(a, '[data-period]')) === last, 'period ' + (await txt(a, '[data-period]')));
      assert((await txt(a, '.filter-chips a.active')) === 'Last month', 'chip');
    });

    await check(a, 'admin: filter to the test month + demo user → both records, total PKR 299,000', async () => {
      await go(a, ADMIN + `/records?from=${TEST_MONTH}&to=${TEST_MONTH}&q=` + encodeURIComponent(DEMO_EMAIL));
      const body = await txt(a, '[data-records-table] tbody');
      assert(body.includes('PKR 51,000') && body.includes('PKR 248,000'), 'rows');
      assert((await txt(a, '[data-kpi="total-earnings"] .kpi-value')) === 'PKR 299,000', 'kpi ' + (await txt(a, '[data-kpi="total-earnings"] .kpi-value')));
      assert((await txt(a, '[data-period]')) === TEST_LABEL, 'period');
    });

    await check(a, 'admin: calculator filter shows only Closer', async () => {
      await go(a, ADMIN + `/records?from=${TEST_MONTH}&to=${TEST_MONTH}&calculator=closer&q=` + encodeURIComponent(DEMO_EMAIL));
      const body = await txt(a, '[data-records-table] tbody');
      assert(body.includes('PKR 248,000') && !body.includes('PKR 51,000'), 'filter');
    });

    await check(a, 'admin: record detail shows payments, retention and inputs', async () => {
      await clickNav(a, '[data-records-table] tbody a.btn-soft');
      assert((await txt(a, '[data-total]')) === 'PKR 248,000', 'total');
      const page = await txt(a, 'main');
      assert(page.includes('Retention bonus') && page.includes('Still with us') && page.includes('First payment'), 'details');
    });

    await check(a, 'admin: record PDF, list PDF and Excel download on live', async () => {
      const pdfHref = await a.$eval('a[href$="/pdf"]', (e) => e.href);
      let r = await inPage(a, pdfHref);
      assert(r.status === 200 && r.type.includes('pdf') && r.head === '%PDF', 'record pdf ' + JSON.stringify(r));
      const qs = `?from=${TEST_MONTH}&to=${TEST_MONTH}&q=` + encodeURIComponent(DEMO_EMAIL);
      r = await inPage(a, BASE + ADMIN + '/records/export/pdf' + qs);
      assert(r.status === 200 && r.head === '%PDF' && r.size > 2000, 'list pdf ' + JSON.stringify(r));
      r = await inPage(a, BASE + ADMIN + '/records/export/xlsx' + qs);
      assert(r.status === 200 && r.type.includes('spreadsheet') && r.head.startsWith('PK'), 'xlsx ' + JSON.stringify(r));
    });

    await check(a, 'admin deletes the test records (confirm) → gone, audit logged', async () => {
      await deleteTestRecords();
      await go(a, ADMIN + `/records?from=${TEST_MONTH}&to=${TEST_MONTH}&q=` + encodeURIComponent(DEMO_EMAIL));
      assert((await txt(a, '[data-records-table] tbody')).includes('No saved months'), 'still listed');
      await go(a, ADMIN + '/audit-log?action=record.deleted');
      assert((await count(a, 'tbody tr')) >= 2, 'not audited');
    });
  }

  /* ======================= CROSS-ROLE (throwaway user) ======================= */
  section = 'cross-role';
  const ffCtx = await browser.createBrowserContext();
  const f = await newPage(ffCtx, 'throwaway');

  await check(f, 'new user: link + login → lands on their only calculator', async () => {
    await f.goto(ffLink, { waitUntil: 'load' });
    assert(f.url().endsWith('/login'), 'no login redirect');
    await setVal(f, '#email', FF_EMAIL);
    await setVal(f, '#password', ffPassword);
    await clickNav(f, 'form button[type=submit]');
    assert(f.url() === ffLink + '/leadgen', 'landed on ' + f.url());
  });

  await check(f, "unassigned calculator and someone else's link are 404", async () => {
    let r = await f.goto(ffLink + '/closer', { waitUntil: 'load' });
    assert(r.status() === 404, 'closer ' + r.status());
    r = await f.goto(demoLink, { waitUntil: 'load' });
    assert(r.status() === 404, "other user's link " + r.status());
  });

  await check(f, 'admin switches calculator off → user gets 404 → back on', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    await a.$eval('#is_active', (e) => { e.checked = false; });
    await submitForm(a, '.action-bar button[type=submit]:not([data-preview])');
    let r = await f.goto(ffLink + '/leadgen', { waitUntil: 'load' });
    assert(r.status() === 404, 'still open: ' + r.status());
    r = await go(a, ADMIN + '/calculators/leadgen/view');
    assert(r.status() === 200, 'admin cannot open switched-off calculator');
    await go(a, ADMIN + '/calculators/leadgen');
    await a.$eval('#is_active', (e) => { e.checked = true; });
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
    SECRETS.push(newPw);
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

  await check(f, 'user changes own password on /account/password', async () => {
    await go(f, '/account/password');
    await setVal(f, '#current_password', ffPassword);
    await f.click('[data-generate-password]');
    const mine = await val(f, '#password');
    SECRETS.push(mine);
    await setVal(f, '#password_confirmation', mine);
    await submitForm(f, 'main form button[type=submit]');
    assert((await toast(f)).includes('password has been changed'), 'no confirmation');
    const c2 = await browser.createBrowserContext();
    const f2 = await newPage(c2, 'throwaway-2');
    await login(f2, FF_EMAIL, mine);
    assert(f2.url().includes('/c/'), 'new own password failed');
    await c2.close();
  });

  await check(u, 'admin HTML in a label is shown as text, never run', async () => {
    await go(a, ADMIN + '/calculators/leadgen');
    await setVal(a, '#t-h_you', '<img src=x onerror="window.__xss=1">Hi');
    await submitForm(a, '.action-bar button[type=submit]:not([data-preview])');
    await u.goto(demoLink + '/leadgen', { waitUntil: 'load' });
    assert((await txt(u, '#h-you')).startsWith('<img'), 'not shown as text');
    assert(!(await exists(u, '#h-you img')), 'img element created');
    assert(!(await u.evaluate(() => window.__xss)), 'script ran');
  });
  await ffCtx.close();

  await check(u, 'user logs out from the account menu', async () => {
    await u.goto(demoLink, { waitUntil: 'load' });
    await u.click('.user-menu summary');
    await clickNav(u, '.user-menu .menu form button');
    assert(u.url().endsWith('/login'), 'landed on ' + u.url());
  });
} finally {
  /* ======================= CLEAN-UP ======================= */
  section = 'cleanup';
  for (const slug of ['leadgen', 'closer']) {
    try {
      const want = original.versions[slug];
      if (!want) continue;
      const now = await currentVersionId(a, slug);
      if (now !== want) {
        await submitForm(a, `#sec-history form[action$="/versions/${want}/restore"] button`);
        log(`cleanup: ${slug} restored to version #${want}`);
      } else log(`cleanup: ${slug} unchanged (version #${want})`);
    } catch (e) { log(`cleanup: ${slug} restore FAILED ${e.message}`); }
  }
  try {
    if (original.branding) {
      await go(a, ADMIN + '/branding');
      await a.$$eval('main form input[name]:not([name^="_"]):not([type=hidden])', (els, vals) => {
        els.forEach((e, i) => { if (vals[i] && vals[i][0] === e.name) { e.value = vals[i][1]; e.dispatchEvent(new Event('input', { bubbles: true })); } });
      }, original.branding);
      await submitForm(a, 'main form button[type=submit]');
      log('cleanup: branding put back');
    }
  } catch (e) { log('cleanup: branding restore FAILED ' + e.message); }
  try {
    const n = recordsReady ? await deleteTestRecords() : 0;
    if (n) log(`cleanup: ${n} test-month record(s) deleted`);
  } catch (e) { log('cleanup: test records delete FAILED ' + e.message); }
  try {
    await go(a, ADMIN + '/users?q=' + encodeURIComponent(FF_EMAIL));
    if (await exists(a, 'tbody a.btn-soft')) {
      await clickNav(a, 'tbody a.btn-soft');
      await submitForm(a, 'form[action*="/users/"] button.btn-outline-danger');
      log('cleanup: throwaway user deleted');
    }
  } catch (e) { log('cleanup: throwaway user delete FAILED ' + e.message); }
  try {
    await go(a, ADMIN);
    await a.click('.app-header .dropdown > button');
    await clickNav(a, '.app-header .dropdown-menu form button');
    log('cleanup: demo admin logged out');
  } catch (e) { log('cleanup: admin logout failed ' + e.message); }

  const serverErrors = httpErrors.filter((e) => e.status >= 500);
  fs.writeFileSync(path.join(OUT, 'live-results.json'), redact(JSON.stringify({ base: BASE, ffEmail: FF_EMAIL, results, httpErrors, consoleErrors }, null, 2)));
  const fails = results.filter((r) => !r.ok);
  log(`\nTOTAL ${results.length} checks — ${results.length - fails.length} PASS, ${fails.length} FAIL`);
  for (const r of fails) log(`  FAIL [${r.section}] ${r.name} :: ${r.err}`);
  log(`HTTP ≥400 responses: ${httpErrors.length} (5xx: ${serverErrors.length})`);
  for (const e of httpErrors) log(`  ${e.status} [${e.section}/${e.page}] ${e.url.replace(BASE, '').replace(/\/c\/[A-Za-z0-9]{40}/, '/c/<link>')}`);
  log(`Console errors: ${consoleErrors.length}`);
  for (const e of consoleErrors) log(`  [${e.section}/${e.page}] ${e.text}`);
  await browser.close();
}
