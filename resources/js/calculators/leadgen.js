// Lead Gen calculator maths. Mirrors docs/original/leadgen-calculator.html,
// with every constant read from the admin config.
import { EPS, makeFormat, fill, rich, tierIndex, subtractRecent, extrasSuffix } from './core.js';

/**
 * @param cfg   calculator config (see app/Calculators/Definitions.php)
 * @param input {designation, month, apl, past:number[] oldest→newest, leases:number[], rental, buyouts}
 */
export function compute(cfg, input) {
  const t = cfg.texts;
  const f = makeFormat(cfg);
  const R = cfg.designations.find((d) => d.key === input.designation) || cfg.designations[0];
  const target = R.target;
  const apl = input.apl;
  const tiers = cfg.tiers;
  const last = tiers.length - 1;

  const ti = tierIndex(tiers, apl / target);
  const rate = tiers[ti].rate_pkr;
  const minApl = (i) => Math.ceil((tiers[i].min_pct / 100) * target - EPS);

  const tierCards = tiers.map((x, i) => {
    let range;
    if (i === 0 && last > 0) range = fill(t.tier_range_first, { to: minApl(1) - 1 });
    else if (i === last) range = fill(t.tier_range_last, { from: i === 0 ? 0 : minApl(i) });
    else range = fill(t.tier_range_middle, { from: minApl(i), to: minApl(i + 1) - 1 });
    return { value: String(x.rate_pkr), label: x.label, range, on: i === ti };
  });

  const lease = input.leases.reduce((a, b) => a + b, 0);
  const cLease = lease * rate;
  const cBuy = input.buyouts * cfg.small_buyout_pkr;
  const cRent = input.rental * cfg.rental_pkr;
  const total = cLease + cBuy + cRent;

  const rateline = fill(t.rate_line, {
    apl,
    pct: Math.round((apl / target) * 100),
    target,
    rate: f.money(rate),
    usd_one: f.usdOne,
    lease: f.usdRaw(lease),
  });

  const ym = input.month;
  const date = (k) => (ym ? fill(t.pay_date, { date: f.payday(ym, k) }) : '');
  const p1d = t.pay_first + extrasSuffix(t, cBuy, cRent) + date(cfg.first_offset_months);
  const p2d = t.pay_second + date(cfg.second_offset_months);

  let nudgeHtml;
  if (ti < last) {
    const need = minApl(ti + 1) - apl;
    const more = lease * (tiers[ti + 1].rate_pkr - rate);
    nudgeHtml =
      rich(t.nudge_next, { need, next_rate: f.money(tiers[ti + 1].rate_pkr), usd_one: f.usdOne }) +
      (lease ? rich(t.nudge_next_lease, { more: f.money(more) }) : rich(t.nudge_next_no_lease));
  } else {
    nudgeHtml = rich(t.nudge_top, { rate: f.money(tiers[last].rate_pkr) });
  }

  // Growth path: average of the window (earlier months + this month).
  const N = cfg.growth_window_months;
  const vals = [...input.past, apl];
  const avg = vals.reduce((a, b) => a + b, 0) / N;
  const avgT = Math.round(avg * 10) / 10;
  const recent = vals.slice(1);
  let pill, text;
  if (avg >= R.up_avg - EPS) {
    pill = 'up';
    text = fill(t.growth_up, { window: N, avg: avgT, up: R.up_avg, next: R.next });
  } else if (avg >= R.stay_avg - EPS) {
    pill = 'stay';
    const need = Math.max(0, Math.ceil(subtractRecent(R.up_avg * N, recent, N - 1)));
    text = fill(t.growth_stay, { window: N, avg: avgT, up: R.up_avg, need, next: R.next });
  } else {
    pill = 'down';
    const need = Math.max(0, Math.ceil(subtractRecent(R.stay_avg * N, recent, N - 1)));
    text = fill(t.growth_down, { window: N, avg: avgT, stay: R.stay_avg, below: R.below_text, need });
  }
  if (t.growth_note) text += ' ' + t.growth_note;
  const pillLabel = { up: t.pill_up, stay: t.pill_stay, down: t.pill_down }[pill];

  return {
    designation: R.key,
    tierCards,
    total,
    totalText: f.money(total),
    rateline,
    lines: { lease: f.money(cLease), buy: f.money(cBuy), rent: f.money(cRent) },
    p1: f.money(cLease / 2 + cBuy + cRent),
    p1d,
    p2: f.money(cLease / 2),
    p2d,
    nudgeHtml,
    status: { pill, label: pillLabel, text },
  };
}
