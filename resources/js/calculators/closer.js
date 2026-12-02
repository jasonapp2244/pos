// Closer calculator maths. Mirrors docs/original/closer-calculator.html,
// with every constant read from the admin config.
import { EPS, clean, makeFormat, fill, rich, tierIndex, subtractRecent, extrasSuffix } from './core.js';

/**
 * @param cfg   calculator config (see app/Calculators/Definitions.php)
 * @param input {designation, month, past:number[] oldest→newest, deals:{v,kept}[], rental, rentalOwn, buyouts, buyoutsOwn}
 */
export function compute(cfg, input) {
  const t = cfg.texts;
  const f = makeFormat(cfg);
  const D = cfg.designations;
  const idx = Math.max(0, D.findIndex((d) => d.key === input.designation));
  const d = D[idx];
  const target = d.target;
  const RATE = cfg.rate;
  const tiers = cfg.tiers;
  const last = tiers.length - 1;
  const frac = (pct) => pct / 100;

  const deals = input.deals.filter((x) => x.v > 0);
  const lease = deals.reduce((a, b) => a + b.v, 0);
  const p = lease / target;
  const k = tierIndex(tiers, p);
  const m = k === 0
    ? (d.is_pre && lease > 0 ? Math.max(cfg.pre_floor_multiplier, tiers[0].multiplier) : tiers[0].multiplier)
    : tiers[k].multiplier;

  const multipleText = (x) => fill(t.tier_multiple, { m: x });
  const tierCards = tiers.map((x, i) => {
    let value;
    if (i === 0) value = d.is_pre ? multipleText(Math.max(cfg.pre_floor_multiplier, x.multiplier)) : x.multiplier ? multipleText(x.multiplier) : t.tier_none;
    else value = multipleText(x.multiplier);
    let range;
    if (i === 0 && last > 0) range = fill(t.tier_range_first, { to: f.usd(target * frac(tiers[1].min_pct)) });
    else if (i === last) range = fill(t.tier_range_last, { from: f.usd(target * frac(x.min_pct)) });
    else range = fill(t.tier_range_middle, { from: f.usd(target * frac(x.min_pct)), to: f.usd(target * frac(tiers[i + 1].min_pct) - 1) });
    return { value, label: x.label, range, on: i === k };
  });

  const cLease = lease * m * RATE;
  const cancelled = deals.filter((x) => !x.kept).reduce((a, b) => a + b.v, 0);
  const first = cLease / 2;
  const second = cLease / 2 - cancelled * m * RATE;
  // A clawback bigger than the second half cannot be paid as a negative amount:
  // the second payment is 0 and the rest is carried to the next payment.
  const secondPaid = Math.max(0, second);
  const carried = second < 0 ? -second : 0;
  const cBuy = input.buyouts * cfg.small_buyout_pkr + input.buyoutsOwn * cfg.small_buyout_own_pkr;
  const cRent = input.rental * cfg.rental_pkr + input.rentalOwn * cfg.rental_own_pkr;

  const n = deals.length;
  const kept = deals.filter((x) => x.kept);
  const share = n ? kept.length / n : 0;
  const keptLease = kept.reduce((a, b) => a + b.v, 0);
  const row = n ? cfg.retention.find((r) => share >= frac(r.min_share_pct) - EPS) : null;
  const rr = row ? row.pkr_per_usd : 0;
  const bonus = keptLease * rr;
  const total = first + second + bonus + cBuy + cRent;

  const rateline = lease
    ? fill(t.rate_line, {
        lease: f.usd(lease),
        pct: Math.round(p * 100),
        target: f.usd(target),
        result: m ? fill(t.rate_multiple, { m }) : fill(t.rate_none, { min_pct: tiers[1] ? tiers[1].min_pct : 0 }),
      })
    : t.rate_empty;

  const ym = input.month;
  const date = (mo) => (ym ? fill(t.pay_date, { date: f.payday(ym, mo) }) : '');
  const p1d = t.pay_first + extrasSuffix(t, cBuy, cRent) + date(cfg.first_offset_months);
  const p2d = t.pay_second + (cancelled ? t.pay_second_cancelled : '') + date(cfg.second_offset_months)
    + (carried ? fill(t.pay_carried, { amount: f.money(carried) }) : '');
  const p3d = t.pay_retention + date(cfg.second_offset_months);

  const retline = n
    ? fill(t.retention_line, {
        kept: kept.length,
        count: n,
        share: Math.round(share * 100),
        rate: f.money(rr),
        usd_one: f.usdOne,
        kept_lease: f.usd(keptLease),
      })
    : '';

  let nudgeHtml;
  if (k < last && lease) {
    const next = tiers[k + 1];
    const goal = target * frac(next.min_pct);
    const more = goal * next.multiplier * RATE - cLease;
    nudgeHtml = rich(t.nudge_next, {
      need: f.usd(Math.ceil(goal - lease)),
      pct: Math.round(frac(next.min_pct) * 100),
      m: next.multiplier,
      more: f.money(more),
    });
  } else if (k === last) {
    nudgeHtml = rich(t.nudge_top, { m: tiers[last].multiplier });
  } else {
    nudgeHtml = rich(t.nudge_unlock, { amount: f.usd(target * frac(tiers[1] ? tiers[1].min_pct : 0)) });
  }

  // Growth path over the window (earlier months + this month).
  const N = cfg.growth_window_months;
  const vals = [...input.past, lease];
  const avg = vals.reduce((a, b) => a + b, 0) / N;
  const ap = avg / target;
  const pct = Math.round(ap * 100);
  const upFrac = frac(cfg.up_avg_pct);
  const each = vals.every((x) => x >= target * frac(cfg.up_each_pct) - EPS);
  const nextD = D[idx + 1];
  const isTop = d.is_top || !nextD;
  const needForUp = () => f.usd(Math.max(0, Math.ceil(clean(subtractRecent(target * upFrac * N, vals, N - 1)))));
  let pill, text;
  if (d.is_pre) {
    const onTarget = vals.filter((x) => x >= target - EPS).length >= cfg.pre_stay_months_on_target;
    if (ap >= upFrac - EPS) {
      pill = 'up';
      text = fill(t.growth_pre_up, { window: N, avg: f.usd(avg), pct, up_pct: cfg.up_avg_pct, next: nextD ? nextD.name : '' });
    } else if (ap >= frac(cfg.pre_stay_pct) - EPS || onTarget) {
      pill = 'stay';
      text = fill(t.growth_pre_stay, { window: N, avg: f.usd(avg), pct, need: needForUp(), up_amount: f.usd(target * upFrac) });
    } else if (ap >= frac(cfg.red_month_pct) - EPS) {
      pill = 'stay';
      const goal = clean((target * cfg.red_recovery_pct * cfg.red_recovery_months) / 100);
      const need = Math.max(0, Math.ceil(clean(subtractRecent(goal, vals, cfg.red_recovery_months - 1))));
      text = fill(t.growth_pre_red, {
        avg: f.usd(avg),
        need: f.usd(need),
        recovery_months: cfg.red_recovery_months,
        recovery_amount: f.usd(target * frac(cfg.red_recovery_pct)),
      });
    } else {
      pill = 'down';
      text = fill(t.growth_pre_down, { window: N, avg: f.usd(avg), stay_amount: f.usd(target * frac(cfg.red_month_pct)), down: d.down });
    }
  } else if (isTop) {
    pill = ap >= frac(cfg.stay_pct) - EPS ? 'stay' : 'down';
    text = pill === 'stay'
      ? fill(t.growth_top_stay, { window: N, pct })
      : fill(t.growth_top_down, { window: N, stay_pct: cfg.stay_pct, down: d.down });
  } else if (each || ap >= upFrac - EPS) {
    pill = 'up';
    text = each
      ? fill(t.growth_up_each, { each_pct: cfg.up_each_pct, window: N, next: nextD.name })
      : fill(t.growth_up_avg, { window: N, pct, up_pct: cfg.up_avg_pct, next: nextD.name });
  } else if (ap >= frac(cfg.stay_pct) - EPS) {
    pill = 'stay';
    text = fill(t.growth_stay, { window: N, avg: f.usd(avg), pct, need: needForUp(), up_pct: cfg.up_avg_pct, next: nextD.name });
  } else {
    pill = 'down';
    text = fill(t.growth_down, { window: N, stay_pct: cfg.stay_pct, down: d.down });
  }
  const pillLabel = { up: t.pill_up, stay: t.pill_stay, down: t.pill_down }[pill];

  return {
    designation: d.key,
    tierCards,
    total,
    totalText: f.money(total),
    rateline,
    lines: {
      lease: f.money(first + second) + (cancelled ? t.after_clawback : ''),
      buy: f.money(cBuy),
      ret: f.money(bonus),
      rent: f.money(cRent),
    },
    p1: f.money(first + cBuy + cRent),
    p1d,
    p2: f.money(secondPaid),
    p2d,
    p3: f.money(bonus),
    p3d,
    carried,
    retline,
    nudgeHtml,
    status: { pill, label: pillLabel, text },
  };
}
