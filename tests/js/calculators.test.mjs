// Unit tests for the calculator maths: `node --test tests/js`
// Config comes straight from app/Calculators/Definitions.php so PHP and JS stay in sync.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { compute as leadgen } from '../../resources/js/calculators/leadgen.js';
import { compute as closer } from '../../resources/js/calculators/closer.js';
import { rich, fill, parseList } from '../../resources/js/calculators/core.js';

const defaults = (key) => JSON.parse(execFileSync('php', ['-r',
  `require 'vendor/autoload.php'; echo json_encode(App\\Calculators\\Definitions::defaults('${key}'));`,
], { encoding: 'utf8' }));

const LG = defaults('leadgen');
const CL = defaults('closer');
const clone = (x) => JSON.parse(JSON.stringify(x));

const lgInput = (o = {}) => ({ designation: 'lg', month: '', apl: 0, past: [0, 0], leases: [], rental: 0, buyouts: 0, ...o });
const clInput = (o = {}) => ({ designation: 'closer', month: '', past: [0, 0], deals: [], rental: 0, rentalOwn: 0, buyouts: 0, buyoutsOwn: 0, ...o });
const deals = (...vs) => vs.map((v) => (typeof v === 'string' ? { v: parseFloat(v), kept: false } : { v, kept: true }));

test('lead gen: Sara example (13 APL, $600 lease) pays PKR 140 per $1', () => {
  const r = leadgen(LG, lgInput({ apl: 13, past: [14, 16], leases: [160, 80, 200, 160], month: '2027-01' }));
  assert.equal(r.totalText, 'PKR 84,000');
  assert.equal(r.p1, 'PKR 42,000');
  assert.equal(r.p1d, 'First 50% · 25 Mar 2027');
  assert.equal(r.p2d, 'Second 50% · 25 Apr 2027');
  assert.equal(r.rateline, '13 APL = 130% of your 10 APL target → PKR 140 for every $1 of lease. $600 of funded lease.');
  assert.equal(r.status.pill, 'stay');
  assert.match(r.status.text, /you need 16 APL/);
  assert.equal(r.tierCards.map((t) => t.range).join(' | '), '0 – 6 APL | 7 – 9 APL | 10 – 12 APL | 13+ APL');
});

test('lead gen: rentals and buyouts go into the first payment', () => {
  const r = leadgen(LG, lgInput({ apl: 7, leases: [100], rental: 2, buyouts: 1 }));
  assert.equal(r.lines.lease, 'PKR 8,500');
  assert.equal(r.lines.rent, 'PKR 5,000');
  assert.equal(r.lines.buy, 'PKR 5,000');
  assert.equal(r.p1, 'PKR 14,250');
  assert.equal(r.p1d, 'First 50% + rentals, buyouts');
});

test('closer: Ali example ($800 at $800 target) → 1.3× and full retention bonus', () => {
  const r = closer(CL, clInput({ designation: 'asst_manager', past: [700, 900], deals: deals(160, 200, 240, 200), month: '2027-01' }));
  assert.equal(r.lines.lease, 'PKR 208,000');
  assert.equal(r.lines.ret, 'PKR 40,000');
  assert.equal(r.totalText, 'PKR 248,000');
  assert.equal(r.p3d, 'Retention bonus · 25 Apr 2027');
  assert.equal(r.status.pill, 'stay');
  assert.match(r.status.text, /\$1,900 next month makes a 150% average/);
});

test('closer: Pre Closer below 70% still earns the 0.8× floor', () => {
  const r = closer(CL, clInput({ designation: 'pre_closer', deals: deals(50) }));
  assert.equal(r.lines.lease, 'PKR 8,000');
  assert.equal(r.tierCards[0].value, '0.8×');
});

test('closer: Red Month recovery uses the derived $280 goal', () => {
  const r = closer(CL, clInput({ designation: 'pre_closer', past: [50, 60], deals: deals(40) }));
  assert.equal(r.status.pill, 'stay');
  assert.equal(r.status.text, 'Red Month: your average is $50. You have one more month to recover: $130 next month brings your 4-month average to $70.');
});

test('closer: a clawback bigger than the second half is carried, never negative', () => {
  const r = closer(CL, clInput({ deals: deals(200, '300') }));
  assert.equal(r.p2, 'PKR 0');
  assert.ok(r.carried > 0);
  assert.match(r.p2d, /PKR 15,000 carried to your next payment/);
  // Net earnings still reflect the clawback, as in the original.
  assert.equal(r.lines.lease, 'PKR 60,000 (after clawback)');
});

test('closer: retention table thresholds', () => {
  const share = (kept, gone) => closer(CL, clInput({ deals: [...deals(...Array(kept).fill(100)), ...deals(...Array(gone).fill('100'))] }));
  assert.match(share(4, 0).retline, /PKR 50 for every/);
  assert.match(share(3, 1).retline, /PKR 35 for every/);
  assert.match(share(2, 2).retline, /PKR 20 for every/);
  assert.match(share(1, 3).retline, /PKR 10 for every/);
  assert.match(share(0, 4).retline, /PKR 0 for every/);
});

test('dynamic: exchange rate, tiers and texts all come from config', () => {
  const cfg = clone(LG);
  cfg.rate = 250;
  cfg.currency = 'Rs';
  cfg.tiers = [
    { min_pct: 0, rate_pkr: 50, label: 'Low' },
    { min_pct: 80, rate_pkr: 100, label: 'Mid' },
    { min_pct: 120, rate_pkr: 200, label: 'High' },
  ];
  cfg.texts.pill_stay = 'Holding';
  const r = leadgen(cfg, lgInput({ apl: 8, past: [8, 8], leases: [100] }));
  assert.equal(r.tierCards.length, 3);
  assert.equal(r.totalText, 'Rs 10,000');
  assert.equal(r.status.label, 'Holding');
  assert.match(r.nudgeHtml, /<b>4 more APL<\/b> moves you to Rs 200/);
});

test('dynamic: growth window of 4 months averages 3 earlier months + this one', () => {
  const cfg = clone(CL);
  cfg.growth_window_months = 4;
  const r = closer(cfg, clInput({ designation: 'closer', past: [250, 250, 250], deals: deals(250) }));
  assert.match(r.status.text, /^4-month average \$250 \(100%\)/);
});

test('dynamic: a closer designation added at the end without Top acts as top level', () => {
  const cfg = clone(CL);
  cfg.designations[5].is_top = false;
  cfg.designations.push({ key: 'director', name: 'Director', target: 2000, is_pre: false, is_top: false, down: 'Manager Sales' });
  const r = closer(cfg, clInput({ designation: 'manager', past: [3000, 3000], deals: deals(3000) }));
  assert.match(r.status.text, /You move up to Director/);
  const top = closer(cfg, clInput({ designation: 'director', past: [2000, 2000], deals: deals(2000) }));
  assert.match(top.status.text, /You are at the top level/);
});

test('security: admin text is escaped, only **bold** becomes markup', () => {
  assert.equal(rich('**{x}** <img src=x onerror=alert(1)>', { x: '<b>' }), '<b>&lt;b&gt;</b> &lt;img src=x onerror=alert(1)&gt;');
  assert.equal(fill('{a} {missing}', { a: 1 }), '1 {missing}');
});

test('example lists parse amounts and * for cancelled clients', () => {
  assert.deepEqual(parseList('160, 200*, x, 40'), [{ v: 160, kept: true }, { v: 200, kept: false }, { v: 40, kept: true }]);
  assert.deepEqual(parseList(''), []);
});
