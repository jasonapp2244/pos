// Parity: the PHP engine (app/Calculators/Engine.php, used for saved monthly records) must give
// the same money figures and growth result as the page's JS maths for the same inputs.
// Run: `npm run test:js`
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { compute as leadgen } from '../../resources/js/calculators/leadgen.js';
import { compute as closer } from '../../resources/js/calculators/closer.js';

const php = (code, stdin) => execFileSync('php', ['-r', `require 'vendor/autoload.php'; ${code}`], { encoding: 'utf8', input: stdin, maxBuffer: 64 * 1024 * 1024 });
const defaults = (key) => JSON.parse(php(`echo json_encode(App\\Calculators\\Definitions::defaults('${key}'));`));
const LG = defaults('leadgen');
const CL = defaults('closer');

// Deterministic pseudo-random numbers so a failure can be reproduced.
let seed = 20261203;
const rnd = () => { seed = (seed * 1103515245 + 12345) % 2147483648; return seed / 2147483648; };
const pick = (arr) => arr[Math.floor(rnd() * arr.length)];
const int = (max) => Math.floor(rnd() * (max + 1));
const amount = () => pick([0, 0, int(50), int(300), int(1200), int(4000), Math.round(rnd() * 900 * 100) / 100]);

function configs(base) {
  const wide = JSON.parse(JSON.stringify(base));
  wide.growth_window_months = 4;
  const narrow = JSON.parse(JSON.stringify(base));
  narrow.growth_window_months = 1;
  narrow.rate = 280;
  return [base, wide, narrow];
}

function scenarios() {
  const list = [];
  for (const cfg of configs(LG)) {
    for (let i = 0; i < 150; i++) {
      list.push({ key: 'leadgen', cfg, input: {
        designation: pick(cfg.designations).key,
        month: pick(['', '2027-01', '2026-11', '2027-12']),
        apl: pick([0, int(5), int(12), int(25), int(60)]),
        past: Array.from({ length: cfg.growth_window_months - 1 }, () => pick([0, int(8), int(20), int(40)])),
        leases: Array.from({ length: int(6) }, amount),
        rental: int(4),
        buyouts: int(3),
      } });
    }
  }
  for (const cfg of configs(CL)) {
    for (let i = 0; i < 200; i++) {
      list.push({ key: 'closer', cfg, input: {
        designation: pick(cfg.designations).key,
        month: pick(['', '2027-01', '2026-11']),
        past: Array.from({ length: cfg.growth_window_months - 1 }, () => pick([0, int(200), int(900), int(2500)])),
        deals: Array.from({ length: int(7) }, () => ({ v: amount(), kept: rnd() > 0.25 })),
        rental: int(3), rentalOwn: int(2), buyouts: int(2), buyoutsOwn: int(2),
      } });
    }
  }
  return list;
}

const money = (s) => Number(String(s).match(/-?[\d,]+/)[0].replace(/,/g, ''));

test('PHP engine matches the JS maths on 1,050 generated months', () => {
  const list = scenarios();
  const phpOut = JSON.parse(php(
    '$in = json_decode(stream_get_contents(STDIN), true); $out = [];'
    + 'foreach ($in as $s) { $out[] = App\\Calculators\\Engine::compute($s["key"], $s["cfg"], App\\Calculators\\Engine::normalise($s["key"], $s["cfg"], $s["input"])); }'
    + 'echo json_encode($out);',
    JSON.stringify(list),
  ));
  assert.equal(phpOut.length, list.length);
  list.forEach((s, i) => {
    const js = (s.key === 'leadgen' ? leadgen : closer)(s.cfg, s.input);
    const p = phpOut[i];
    const where = `${s.key} #${i} ${JSON.stringify(s.input)}`;
    assert.equal(Math.round(p.total), Math.round(js.total), 'total ' + where);
    assert.equal(Math.round(p.first_payment), money(js.p1), 'first payment ' + where);
    assert.equal(Math.round(p.second_payment), money(js.p2), 'second payment ' + where);
    assert.equal(Math.round(p.buyouts), money(js.lines.buy), 'buyouts ' + where);
    assert.equal(Math.round(p.rentals), money(js.lines.rent), 'rentals ' + where);
    assert.equal(Math.round(p.lease_commission), money(js.lines.lease), 'lease commission ' + where);
    assert.equal(p.growth, js.status.pill, 'growth ' + where);
    if (s.key === 'closer') {
      assert.equal(Math.round(p.retention), money(js.lines.ret), 'retention ' + where);
      assert.equal(Math.round(p.carried), Math.round(js.carried), 'carried ' + where);
    }
    const tierOn = js.tierCards.findIndex((t) => t.on);
    assert.equal(p.tier_label, s.cfg.tiers[tierOn].label, 'tier ' + where);
  });
});

test('pay dates follow the payday and month offsets', () => {
  const out = JSON.parse(php('echo json_encode([App\\Calculators\\Engine::payday("2027-01", 2, 25), App\\Calculators\\Engine::payday("2026-11", 3, 25), App\\Calculators\\Engine::payday("", 2, 25)]);'));
  assert.deepEqual(out, ['2027-03-25', '2027-02-25', null]);
});
