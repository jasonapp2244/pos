import '@tabler/icons-webfont/dist/tabler-icons.min.css';
import '@fontsource/roboto/400.css';
import '@fontsource/roboto/500.css';
import '@fontsource/roboto/700.css';
import '@fontsource/space-grotesk/500.css';
import '@fontsource/space-grotesk/700.css';
import '../css/calculator.css';
import { num, fill, escapeHtml, makeFormat, parseList, staticVars } from './calculators/core.js';
import { compute as computeLeadgen } from './calculators/leadgen.js';
import { compute as computeCloser } from './calculators/closer.js';

const $ = (id) => document.getElementById(id);

function boot() {
  const holder = $('calc-config');
  if (!holder) return;
  const data = JSON.parse(holder.textContent);
  const cfg = data.config;
  const f = makeFormat(cfg);
  const vars = staticVars(cfg, f);
  const t = cfg.texts;

  // Static labels: data-t → config.texts, data-c → top-level config text.
  document.querySelectorAll('[data-t]').forEach((el) => { el.textContent = fill(t[el.dataset.t], vars); });
  document.querySelectorAll('[data-c]').forEach((el) => { el.textContent = fill(cfg[el.dataset.c], vars); });
  document.querySelectorAll('[data-t-aria]').forEach((el) => { el.setAttribute('aria-label', fill(t[el.dataset.tAria], vars)); });

  const showExample = !!cfg.show_example;
  const note = $('example-note');
  if (note) note.hidden = !showExample || !cfg.example_note;
  const ex = cfg.example || {};
  const startDesignation = showExample && ex.designation ? ex.designation : data.designation;

  // Earlier-month inputs for the growth window (oldest first).
  const pastRow = $('past-row');
  const pastCount = Math.max(0, cfg.growth_window_months - 1);
  for (let i = 0; i < pastCount; i++) {
    const monthsAgo = pastCount - i;
    const label = monthsAgo === 1 ? t.label_last_month : fill(t.label_months_ago, { k: monthsAgo });
    const field = document.createElement('div');
    field.className = 'field';
    field.innerHTML = `<label for="past-${i}">${escapeHtml(label)}</label><input type="number" id="past-${i}" min="0" step="1" inputmode="decimal">`;
    pastRow.appendChild(field);
  }
  const pastInputs = () => [...pastRow.querySelectorAll('input')];
  const pastValues = () => pastInputs().map((el) => num(el.value));

  const renderTiers = (cards) => {
    const box = $('tiers');
    box.style.gridTemplateColumns = `repeat(${cards.length},minmax(0,1fr))`;
    box.innerHTML = cards
      .map((c) => `<div class="tier${c.on ? ' on' : ''}"><b>${escapeHtml(c.value)}</b><small>${escapeHtml(c.label)}</small><small>${escapeHtml(c.range)}</small></div>`)
      .join('');
  };
  const renderStatus = (s) => {
    $('status').innerHTML = `<span class="pill ${s.pill}">${escapeHtml(s.label)}</span><span>${escapeHtml(s.text)}</span>`;
  };

  const ui = { pastValues, pastInputs, renderTiers, renderStatus };
  const controls = data.key === 'leadgen'
    ? bootLeadgen(cfg, t, ex, showExample, startDesignation, ui)
    : bootCloser(cfg, t, ex, showExample, startDesignation, f, ui);
  wireToolbar(controls, ex, data.designation);
}

/** Start over / Load example / Print, plus the phone total bar and theme switch. */
function wireToolbar(controls, ex, userDesignation) {
  const hasExample = !!(parseList(ex.leases).length || ex.primary || parseList(ex.past).length);
  const exampleBtn = $('tool-example');
  if (exampleBtn) {
    exampleBtn.hidden = !hasExample;
    exampleBtn.addEventListener('click', () => controls.loadExample());
  }
  $('tool-reset')?.addEventListener('click', () => controls.reset(userDesignation));
  $('tool-print')?.addEventListener('click', () => window.print());

  const total = $('total');
  const mirror = $('m-total');
  if (total && mirror) {
    const sync = () => { mirror.textContent = total.textContent; };
    new MutationObserver(sync).observe(total, { childList: true, characterData: true, subtree: true });
    sync();
  }

  const icons = { auto: 'ti-sun-moon', light: 'ti-sun', dark: 'ti-moon' };
  const labels = { auto: 'Theme: automatic', light: 'Theme: light', dark: 'Theme: dark' };
  document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
    const paint = () => {
      const pref = window.cpTheme ? window.cpTheme.get() : 'auto';
      btn.querySelector('i').className = `ti ${icons[pref]}`;
      btn.title = labels[pref];
      btn.setAttribute('aria-label', labels[pref]);
    };
    btn.addEventListener('click', () => { window.cpTheme?.next(); paint(); });
    paint();
  });
}

/** Clear every input on the page (used by Start over / Load example). */
function clearInputs(pastInputs, ids) {
  ['month', ...ids].forEach((id) => { const el = $(id); if (el) el.value = ''; });
  pastInputs().forEach((el) => { el.value = ''; });
  $('leases').innerHTML = '';
}

function prefill(showExample, ex, pastInputs) {
  if (!showExample) return;
  if (ex.month) $('month').value = ex.month;
  parseList(ex.past).forEach((x, i) => { const el = pastInputs()[i]; if (el) el.value = x.v; });
}

function bootLeadgen(cfg, t, ex, showExample, startDesignation, ui) {
  let role = (cfg.designations.find((d) => d.key === startDesignation) || cfg.designations[0]).key;
  const seg = $('designations');
  seg.innerHTML = cfg.designations
    .map((d) => `<button type="button" data-key="${escapeHtml(d.key)}" aria-pressed="false">${escapeHtml(fill(t.designation_button, { name: d.name, target: d.target }))}</button>`)
    .join('');

  const calc = () => {
    const r = computeLeadgen(cfg, {
      designation: role,
      month: $('month').value,
      apl: num($('apl').value),
      past: ui.pastValues(),
      leases: [...document.querySelectorAll('#leases input')].map((el) => num(el.value)),
      rental: num($('rental').value),
      buyouts: num($('buyouts').value),
    });
    ui.renderTiers(r.tierCards);
    $('total').textContent = r.totalText;
    $('rateline').textContent = r.rateline;
    $('r-lease').textContent = r.lines.lease;
    $('r-buy').textContent = r.lines.buy;
    $('r-rent').textContent = r.lines.rent;
    $('p1').textContent = r.p1;
    $('p1d').textContent = r.p1d;
    $('p2').textContent = r.p2;
    $('p2d').textContent = r.p2d;
    $('nudge').innerHTML = r.nudgeHtml;
    ui.renderStatus(r.status);
  };

  const setRole = (key) => {
    role = key;
    seg.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.key === key)));
    calc();
  };
  seg.querySelectorAll('button').forEach((b) => b.addEventListener('click', () => setRole(b.dataset.key)));

  let counter = 0;
  const addLease = (v) => {
    const n = document.querySelectorAll('#leases .item').length + 1;
    counter += 1;
    const row = document.createElement('div');
    row.className = 'item';
    row.innerHTML = `<div class="money"><span>${escapeHtml(cfg.usd_symbol)}</span><input type="number" min="0" step="1" inputmode="decimal" id="lease-${counter}" value="${v ?? ''}"></div><button type="button" class="icon-btn">×</button>`;
    row.querySelector('input').setAttribute('aria-label', fill(t.deal_aria, { n }));
    row.querySelector('button').setAttribute('aria-label', fill(t.remove_aria, { n }));
    row.querySelector('input').addEventListener('input', calc);
    row.querySelector('button').addEventListener('click', () => { row.remove(); calc(); });
    $('leases').appendChild(row);
  };

  ['month', 'apl', 'rental', 'buyouts'].forEach((id) => $(id).addEventListener('input', calc));
  ui.pastInputs().forEach((el) => el.addEventListener('input', calc));
  $('add-lease').addEventListener('click', () => { addLease(); calc(); });

  const applyExample = () => {
    prefill(true, ex, ui.pastInputs);
    if (ex.primary !== null && ex.primary !== undefined) $('apl').value = ex.primary;
    if (ex.rental) $('rental').value = ex.rental;
    if (ex.buyouts) $('buyouts').value = ex.buyouts;
    parseList(ex.leases).forEach((x) => addLease(x.v));
  };
  const known = (key) => cfg.designations.some((d) => d.key === key);

  if (showExample) applyExample();
  else addLease();
  setRole(role);

  return {
    reset(userDesignation) {
      clearInputs(ui.pastInputs, ['apl', 'rental', 'buyouts']);
      addLease();
      setRole(known(userDesignation) ? userDesignation : role);
    },
    loadExample() {
      clearInputs(ui.pastInputs, ['apl', 'rental', 'buyouts']);
      applyExample();
      setRole(known(ex.designation) ? ex.designation : role);
    },
  };
}

function bootCloser(cfg, t, ex, showExample, startDesignation, f, ui) {
  const sel = $('desig');
  sel.innerHTML = cfg.designations
    .map((d) => `<option value="${escapeHtml(d.key)}">${escapeHtml(fill(t.designation_option, { name: d.name, target: f.usd(d.target) }))}</option>`)
    .join('');
  const start = cfg.designations.find((d) => d.key === startDesignation) || cfg.designations[0];
  sel.value = start.key;

  const calc = () => {
    const r = computeCloser(cfg, {
      designation: sel.value,
      month: $('month').value,
      past: ui.pastValues(),
      deals: [...document.querySelectorAll('.deal')].map((x) => ({
        v: num(x.querySelector('input[type=number]').value),
        kept: x.querySelector('input[type=checkbox]').checked,
      })),
      rental: num($('rental').value),
      rentalOwn: num($('rentalOwn').value),
      buyouts: num($('buyouts').value),
      buyoutsOwn: num($('buyoutsOwn').value),
    });
    ui.renderTiers(r.tierCards);
    $('total').textContent = r.totalText;
    $('rateline').textContent = r.rateline;
    $('r-lease').textContent = r.lines.lease;
    $('r-buy').textContent = r.lines.buy;
    $('r-ret').textContent = r.lines.ret;
    $('r-rent').textContent = r.lines.rent;
    $('p1').textContent = r.p1;
    $('p1d').textContent = r.p1d;
    $('p2').textContent = r.p2;
    $('p2d').textContent = r.p2d;
    $('p3').textContent = r.p3;
    $('p3d').textContent = r.p3d;
    $('retline').textContent = r.retline;
    $('nudge').innerHTML = r.nudgeHtml;
    ui.renderStatus(r.status);
  };

  let counter = 0;
  const addLease = (v, kept = true) => {
    counter += 1;
    const row = document.createElement('div');
    row.className = 'deal';
    row.innerHTML = `<div class="money"><span>${escapeHtml(cfg.usd_symbol)}</span><input type="number" min="0" step="1" inputmode="decimal" id="lease-${counter}" value="${v ?? ''}"></div><label class="kept"><input type="checkbox" id="kept-${counter}"${kept ? ' checked' : ''}><span></span></label><button type="button" class="icon-btn">×</button>`;
    row.querySelector('input[type=number]').setAttribute('aria-label', t.deal_aria);
    row.querySelector('.kept span').textContent = t.deal_kept;
    row.querySelector('button').setAttribute('aria-label', t.remove_aria);
    row.querySelectorAll('input').forEach((el) => el.addEventListener('input', calc));
    row.querySelector('button').addEventListener('click', () => { row.remove(); calc(); });
    $('leases').appendChild(row);
  };

  ['desig', 'month', 'rental', 'rentalOwn', 'buyouts', 'buyoutsOwn'].forEach((id) => $(id).addEventListener('input', calc));
  ui.pastInputs().forEach((el) => el.addEventListener('input', calc));
  $('add-lease').addEventListener('click', () => { addLease(); calc(); });

  const applyExample = () => {
    prefill(true, ex, ui.pastInputs);
    ['rental', 'rental_own', 'buyouts', 'buyouts_own'].forEach((k) => {
      const id = { rental: 'rental', rental_own: 'rentalOwn', buyouts: 'buyouts', buyouts_own: 'buyoutsOwn' }[k];
      if (ex[k]) $(id).value = ex[k];
    });
    parseList(ex.leases).forEach((x) => addLease(x.v, x.kept));
  };
  const known = (key) => cfg.designations.some((d) => d.key === key);
  const others = ['rental', 'rentalOwn', 'buyouts', 'buyoutsOwn'];

  if (showExample) applyExample();
  else addLease();
  calc();

  return {
    reset(userDesignation) {
      clearInputs(ui.pastInputs, others);
      addLease();
      if (known(userDesignation)) sel.value = userDesignation;
      calc();
    },
    loadExample() {
      clearInputs(ui.pastInputs, others);
      applyExample();
      if (known(ex.designation)) sel.value = ex.designation;
      calc();
    },
  };
}

boot();
