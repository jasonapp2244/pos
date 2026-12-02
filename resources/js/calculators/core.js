// Shared helpers for both calculators. No DOM access here so the maths can be
// unit-tested with `node --test`.

export const EPS = 1e-9;

/** Same rule as the original `num()`: blanks, negatives and junk count as 0. */
export function num(v) {
  const x = parseFloat(v);
  return isFinite(x) && x > 0 ? x : 0;
}

/** Removes float noise from derived thresholds (e.g. 100 * 0.7 * 4). */
export function clean(x) {
  return Math.round(x * 1e9) / 1e9;
}

export function makeFormat(cfg) {
  const locale = cfg.number_locale || 'en-US';
  const whole = (n) => Math.round(n).toLocaleString(locale);
  return {
    whole,
    money: (n) => `${cfg.currency} ${whole(n)}`,
    usd: (n) => `${cfg.usd_symbol}${whole(n)}`,
    usdRaw: (n) => `${cfg.usd_symbol}${n.toLocaleString(locale)}`,
    usdOne: `${cfg.usd_symbol}1`,
    payday(ym, offsetMonths) {
      const [y, m] = ym.split('-').map(Number);
      return new Date(y, m - 1 + offsetMonths, cfg.payday_day).toLocaleDateString(cfg.date_locale || 'en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
      });
    },
  };
}

/** Replace {placeholders}. Unknown placeholders stay as typed. */
export function fill(template, vars = {}) {
  return String(template ?? '').replace(/\{([a-z_]+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m));
}

export function escapeHtml(s) {
  return String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

/** Template → safe HTML. Everything is escaped; only **bold** becomes <b>. */
export function rich(template, vars = {}) {
  return escapeHtml(fill(template, vars)).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');
}

/** Plain-text version of rich(), used by tests. */
export function plain(template, vars = {}) {
  return fill(template, vars).replace(/\*\*(.+?)\*\*/g, '$1');
}

/** Index of the highest tier whose threshold `ratio` reaches. */
export function tierIndex(tiers, ratio) {
  let k = 0;
  tiers.forEach((x, i) => {
    if (ratio >= x.min_pct / 100 - EPS) k = i;
  });
  return k;
}

/** Sum of the most recent `count` values (in order), subtracted one by one like the original. */
export function subtractRecent(start, values, count) {
  let x = start;
  if (count > 0) values.slice(-count).forEach((v) => { x -= v; });
  return x;
}

/** "First 50%" + " + rentals, buyouts" etc. */
export function extrasSuffix(t, buy, rent) {
  return buy && rent ? t.pay_extra_both : buy ? t.pay_extra_buyouts : rent ? t.pay_extra_rentals : '';
}

/** Parse "160, 200*, 240" → [{v:160,kept:true},{v:200,kept:false},…]. */
export function parseList(str) {
  return String(str ?? '')
    .split(',')
    .map((s) => s.trim())
    .filter(Boolean)
    .map((s) => ({ v: parseFloat(s), kept: !s.endsWith('*') }))
    .filter((x) => isFinite(x.v));
}

/** Variables available to every static label/hint. */
export function staticVars(cfg, f) {
  return {
    currency: cfg.currency,
    rate_money: f.money(cfg.rate),
    usd_one: f.usdOne,
    threshold: f.usd(cfg.buyout_threshold_usd),
    rental: f.money(cfg.rental_pkr),
    rental_own: f.money(cfg.rental_own_pkr ?? 0),
    buyout: f.money(cfg.small_buyout_pkr),
    buyout_own: f.money(cfg.small_buyout_own_pkr ?? 0),
    clawback_months: cfg.clawback_months ?? '',
    window: cfg.growth_window_months,
  };
}
