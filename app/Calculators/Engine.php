<?php

namespace App\Calculators;

use Carbon\CarbonImmutable;

/**
 * Server-side copy of the calculator money maths in resources/js/calculators/{leadgen,closer}.js.
 * Saved monthly records are always computed here from the raw inputs, so a figure the
 * browser sends can never end up in a record. tests/js/engine-parity.test.mjs runs both
 * implementations over the same inputs and fails if they ever disagree.
 */
class Engine
{
    private const EPS = 1e-9;

    /**
     * Normalise raw inputs the way the page does (blanks, negatives and junk count as 0).
     *
     * @return array<string,mixed>
     */
    public static function normalise(string $key, array $config, array $raw): array
    {
        $pastCount = max(0, (int) ($config['growth_window_months'] ?? 1) - 1);
        $past = array_map([self::class, 'num'], array_values(array_slice((array) ($raw['past'] ?? []), 0, $pastCount)));
        $past = array_pad($past, $pastCount, 0);
        $keys = array_column($config['designations'], 'key');
        $designation = in_array($raw['designation'] ?? null, $keys, true) ? $raw['designation'] : $keys[0];

        $base = ['designation' => $designation, 'month' => (string) ($raw['month'] ?? ''), 'past' => $past];

        if ($key === 'leadgen') {
            return $base + [
                'apl' => self::num($raw['apl'] ?? 0),
                'leases' => array_map([self::class, 'num'], array_values((array) ($raw['leases'] ?? []))),
                'rental' => self::num($raw['rental'] ?? 0),
                'buyouts' => self::num($raw['buyouts'] ?? 0),
            ];
        }

        return $base + [
            'deals' => array_map(fn ($d) => ['v' => self::num($d['v'] ?? 0), 'kept' => filter_var($d['kept'] ?? true, FILTER_VALIDATE_BOOLEAN)], array_values((array) ($raw['deals'] ?? []))),
            'rental' => self::num($raw['rental'] ?? 0),
            'rentalOwn' => self::num($raw['rentalOwn'] ?? 0),
            'buyouts' => self::num($raw['buyouts'] ?? 0),
            'buyoutsOwn' => self::num($raw['buyoutsOwn'] ?? 0),
        ];
    }

    /** @return array<string,mixed> figures stored with a monthly record */
    public static function compute(string $key, array $config, array $input): array
    {
        return $key === 'leadgen' ? self::leadgen($config, $input) : self::closer($config, $input);
    }

    public static function leadgen(array $cfg, array $in): array
    {
        $R = self::designation($cfg, $in['designation']);
        $target = (float) $R['target'];
        $tiers = $cfg['tiers'];
        $apl = $in['apl'];

        $ti = self::tierIndex($tiers, $target > 0 ? $apl / $target : 0);
        $rate = (float) $tiers[$ti]['rate_pkr'];
        $lease = array_sum($in['leases']);
        $cLease = $lease * $rate;
        $cBuy = $in['buyouts'] * $cfg['small_buyout_pkr'];
        $cRent = $in['rental'] * $cfg['rental_pkr'];

        $N = (int) $cfg['growth_window_months'];
        $avg = (array_sum($in['past']) + $apl) / max(1, $N);
        $pill = $avg >= $R['up_avg'] - self::EPS ? 'up' : ($avg >= $R['stay_avg'] - self::EPS ? 'stay' : 'down');

        return self::result($cfg, $in, [
            'designation_name' => $R['name'],
            'volume' => $apl,
            'volume_unit' => 'APL',
            'target' => $target,
            'lease_usd' => $lease,
            'deals' => count(array_filter($in['leases'], fn ($v) => $v > 0)),
            'tier_label' => $tiers[$ti]['label'],
            'tier_rate' => $rate.' per $1',
            'lease_commission' => $cLease,
            'clawback' => 0,
            'buyouts' => $cBuy,
            'rentals' => $cRent,
            'retention' => 0,
            'first_payment' => $cLease / 2 + $cBuy + $cRent,
            'second_payment' => $cLease / 2,
            'carried' => 0,
            'total' => $cLease + $cBuy + $cRent,
            'growth' => $pill,
            'growth_avg' => round($avg, 1),
        ]);
    }

    public static function closer(array $cfg, array $in): array
    {
        $D = array_values($cfg['designations']);
        $idx = max(0, (int) array_search($in['designation'], array_column($D, 'key'), true));
        $d = $D[$idx];
        $target = (float) $d['target'];
        $RATE = (float) $cfg['rate'];
        $tiers = $cfg['tiers'];
        $isPre = ! empty($d['is_pre']);

        $deals = array_values(array_filter($in['deals'], fn ($x) => $x['v'] > 0));
        $lease = array_sum(array_column($deals, 'v'));
        $k = self::tierIndex($tiers, $target > 0 ? $lease / $target : 0);
        $m = $k === 0
            ? ($isPre && $lease > 0 ? max((float) $cfg['pre_floor_multiplier'], (float) $tiers[0]['multiplier']) : (float) $tiers[0]['multiplier'])
            : (float) $tiers[$k]['multiplier'];

        $cLease = $lease * $m * $RATE;
        $cancelled = array_sum(array_column(array_filter($deals, fn ($x) => ! $x['kept']), 'v'));
        $first = $cLease / 2;
        $second = $cLease / 2 - $cancelled * $m * $RATE;
        $secondPaid = max(0, $second);
        $carried = $second < 0 ? -$second : 0;
        $cBuy = $in['buyouts'] * $cfg['small_buyout_pkr'] + $in['buyoutsOwn'] * $cfg['small_buyout_own_pkr'];
        $cRent = $in['rental'] * $cfg['rental_pkr'] + $in['rentalOwn'] * $cfg['rental_own_pkr'];

        $n = count($deals);
        $kept = array_values(array_filter($deals, fn ($x) => $x['kept']));
        $share = $n ? count($kept) / $n : 0;
        $keptLease = array_sum(array_column($kept, 'v'));
        $rr = 0;
        if ($n) {
            foreach ($cfg['retention'] as $row) {
                if ($share >= $row['min_share_pct'] / 100 - self::EPS) {
                    $rr = (float) $row['pkr_per_usd'];
                    break;
                }
            }
        }
        $bonus = $keptLease * $rr;

        // Growth path over the window (earlier months + this month).
        $N = max(1, (int) $cfg['growth_window_months']);
        $vals = [...$in['past'], $lease];
        $avg = array_sum($vals) / $N;
        $ap = $target > 0 ? $avg / $target : 0;
        $upFrac = $cfg['up_avg_pct'] / 100;
        $each = count(array_filter($vals, fn ($x) => $x < $target * $cfg['up_each_pct'] / 100 - self::EPS)) === 0;
        $isTop = ! empty($d['is_top']) || ! isset($D[$idx + 1]);
        if ($isPre) {
            $onTarget = count(array_filter($vals, fn ($x) => $x >= $target - self::EPS)) >= $cfg['pre_stay_months_on_target'];
            if ($ap >= $upFrac - self::EPS) {
                $pill = 'up';
            } elseif ($ap >= $cfg['pre_stay_pct'] / 100 - self::EPS || $onTarget || $ap >= $cfg['red_month_pct'] / 100 - self::EPS) {
                $pill = 'stay';
            } else {
                $pill = 'down';
            }
        } elseif ($isTop) {
            $pill = $ap >= $cfg['stay_pct'] / 100 - self::EPS ? 'stay' : 'down';
        } elseif ($each || $ap >= $upFrac - self::EPS) {
            $pill = 'up';
        } else {
            $pill = $ap >= $cfg['stay_pct'] / 100 - self::EPS ? 'stay' : 'down';
        }

        return self::result($cfg, $in, [
            'designation_name' => $d['name'],
            'volume' => $lease,
            'volume_unit' => 'USD',
            'target' => $target,
            'lease_usd' => $lease,
            'deals' => $n,
            'deals_kept' => count($kept),
            'tier_label' => $tiers[$k]['label'],
            'tier_rate' => $m.'x',
            'lease_commission' => $first + $second,
            'clawback' => $cancelled * $m * $RATE,
            'buyouts' => $cBuy,
            'rentals' => $cRent,
            'retention' => $bonus,
            'retention_share' => (int) round($share * 100),
            'first_payment' => $first + $cBuy + $cRent,
            'second_payment' => $secondPaid,
            'carried' => $carried,
            'total' => $first + $second + $bonus + $cBuy + $cRent,
            'growth' => $pill,
            'growth_avg' => round($avg, 1),
        ]);
    }

    /** Same rule as the page's num(): blanks, negatives and junk count as 0. */
    public static function num(mixed $v): float
    {
        $x = is_numeric($v) ? (float) $v : (is_string($v) ? (float) $v : 0.0);

        return is_finite($x) && $x > 0 ? $x : 0.0;
    }

    /** Payday of a month offset, e.g. ('2027-01', 2, 25) → 2027-03-25. */
    public static function payday(string $ym, int $offset, int $day): ?string
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $ym)->addMonthsNoOverflow($offset)->day($day)->toDateString();
    }

    private static function result(array $cfg, array $in, array $r): array
    {
        $money = ['lease_commission', 'clawback', 'buyouts', 'rentals', 'retention', 'first_payment', 'second_payment', 'carried', 'total'];
        foreach ($money as $k) {
            // Whole currency units, rounded exactly like the page's Math.round (PHP's round()
            // pre-rounds float noise such as 175254.49999999 up to .5 on older PHP versions).
            $r[$k] = (int) floor((float) $r[$k] + 0.5);
        }
        $texts = $cfg['texts'] ?? [];
        $r['growth_label'] = $texts['pill_'.$r['growth']] ?? ucfirst($r['growth']);
        $r['currency'] = $cfg['currency'] ?? 'PKR';
        $r['first_pay_date'] = self::payday($in['month'], (int) $cfg['first_offset_months'], (int) $cfg['payday_day']);
        $r['second_pay_date'] = self::payday($in['month'], (int) $cfg['second_offset_months'], (int) $cfg['payday_day']);

        return $r;
    }

    private static function designation(array $cfg, string $key): array
    {
        foreach ($cfg['designations'] as $d) {
            if ($d['key'] === $key) {
                return $d;
            }
        }

        return $cfg['designations'][0];
    }

    private static function tierIndex(array $tiers, float $ratio): int
    {
        $k = 0;
        foreach (array_values($tiers) as $i => $t) {
            if ($ratio >= $t['min_pct'] / 100 - self::EPS) {
                $k = $i;
            }
        }

        return $k;
    }
}
