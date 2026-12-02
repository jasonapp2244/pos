<?php

namespace App\Calculators;

use InvalidArgumentException;

/**
 * Single source of truth for both calculators:
 *  - defaults(): the exact values hard-coded in the original HTML files
 *    (docs/original/*.html). The seeder loads these, so day-one output is identical.
 *  - schema():   the admin form layout. The editor, the validation rules and
 *    the type casting are all generated from it.
 */
class Definitions
{
    public const LOCALES = ['en-US', 'en-GB', 'en-IN', 'en-PK', 'de-DE', 'fr-FR'];

    public static function titles(): array
    {
        return [
            'leadgen' => 'Lead Gen Earnings Calculator',
            'closer' => 'Closer Earnings Calculator',
        ];
    }

    public static function defaults(string $key): array
    {
        return match ($key) {
            'leadgen' => self::leadgenDefaults(),
            'closer' => self::closerDefaults(),
            default => throw new InvalidArgumentException("Unknown calculator [$key]"),
        };
    }

    /* ------------------------------------------------------------------ */
    /* Defaults copied from docs/original/leadgen-calculator.html          */
    /* ------------------------------------------------------------------ */

    private static function leadgenDefaults(): array
    {
        return [
            'eyebrow' => 'POS · Lead Gen',
            'subtitle' => 'Enter your month and see your commission, when it is paid, and where you stand on the growth path. All amounts in {currency} at the fixed rate of {rate_money} per {usd_one}.',
            'example_note' => 'Opens with an example (Sara’s month, 13 APL). Replace it with your own numbers.',
            'footnote' => 'If a client cancels in the first 3 months, the second 50% for that client is not paid. Only deals and APLs recorded by QA and Operations count.',
            'show_example' => true,

            'rate' => 200,
            'currency' => 'PKR',
            'usd_symbol' => '$',
            'number_locale' => 'en-US',
            'date_locale' => 'en-GB',

            'payday_day' => 25,
            'first_offset_months' => 2,
            'second_offset_months' => 3,

            'rental_pkr' => 2500,
            'small_buyout_pkr' => 5000,
            'buyout_threshold_usd' => 1000,

            'growth_window_months' => 3,

            'designations' => [
                ['key' => 'lg', 'name' => 'Lead Gen', 'target' => 10, 'stay_avg' => 5, 'up_avg' => 15, 'next' => 'Sr. Lead Gen', 'below_text' => 'Move to another department if a position is open, or separation'],
                ['key' => 'slg', 'name' => 'Sr. Lead Gen', 'target' => 15, 'stay_avg' => 7.5, 'up_avg' => 20, 'next' => 'Pre Closer', 'below_text' => 'One step down to Lead Gen'],
            ],
            'tiers' => [
                ['min_pct' => 0, 'rate_pkr' => 65, 'label' => 'Below 70%'],
                ['min_pct' => 70, 'rate_pkr' => 85, 'label' => '70% – 99%'],
                ['min_pct' => 100, 'rate_pkr' => 110, 'label' => '100% – 129%'],
                ['min_pct' => 130, 'rate_pkr' => 140, 'label' => '130% +'],
            ],

            'example' => [
                'designation' => 'lg',
                'month' => '2027-01',
                'primary' => 13,
                'past' => '14, 16',
                'leases' => '160, 80, 200, 160',
                'rental' => null,
                'buyouts' => null,
            ],

            'texts' => [
                'h_you' => 'You and your month',
                'designation_group' => 'Designation',
                'designation_button' => '{name} · {target} APL',
                'label_month' => 'Month the deals were funded',
                'label_apl' => 'Your APL this month',
                'h_lease' => 'Funded lease deals from your leads',
                'hint_lease' => 'Monthly lease of each funded deal, in US dollars. A buyout of {threshold} or more counts here too, at the lease amount Ops gives you.',
                'deal_aria' => 'Monthly lease of deal {n}',
                'remove_aria' => 'Remove deal {n}',
                'add_deal' => '+ Add deal',
                'h_other' => 'Rental and small buyout deals',
                'label_rental' => 'Rental deals this month',
                'label_buyouts' => 'Buyouts under {threshold} (count)',
                'hint_other' => 'Each funded rental deal pays {rental} once. Each small buyout pays {buyout}. Free rentals pay nothing.',
                'h_path' => 'Your growth path',
                'hint_path' => "APL for the two months before this one. This month's APL comes from above.",
                'label_last_month' => 'Last month',
                'label_months_ago' => '{k} months ago',
                'h_result' => 'Your commission this month',
                'line_lease' => 'Lease deals',
                'line_buyouts' => 'Small buyouts',
                'line_rentals' => 'Rental deals',
                'pay_first' => 'First 50%',
                'pay_second' => 'Second 50%',
                'pay_extra_both' => ' + rentals, buyouts',
                'pay_extra_buyouts' => ' + buyouts',
                'pay_extra_rentals' => ' + rentals',
                'pay_date' => ' · {date}',
                'tier_range_first' => '0 – {to} APL',
                'tier_range_middle' => '{from} – {to} APL',
                'tier_range_last' => '{from}+ APL',
                'rate_line' => '{apl} APL = {pct}% of your {target} APL target → {rate} for every {usd_one} of lease. {lease} of funded lease.',
                'nudge_next' => '**{need} more APL** moves you to {next_rate} per {usd_one}',
                'nudge_next_lease' => ' and adds **{more}** on the same deals.',
                'nudge_next_no_lease' => '.',
                'nudge_top' => '**Top rate.** Every dollar of lease from your leads pays {rate}.',
                'pill_up' => 'Move up',
                'pill_stay' => 'Stay',
                'pill_down' => 'Below the line',
                'growth_up' => '{window}-month average {avg} APL meets {up}. Next step: pass the interview for {next}.',
                'growth_stay' => '{window}-month average {avg} APL. To reach a {up} average next month you need {need} APL, then the interview for {next}.',
                'growth_down' => '{window}-month average {avg} APL is under {stay}. {below}. {need} APL next month brings your average back to {stay}.',
                'growth_note' => 'Lead conversion is also checked, and good conversion earns a higher salary in your next slab.',
            ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Defaults copied from docs/original/closer-calculator.html           */
    /* ------------------------------------------------------------------ */

    private static function closerDefaults(): array
    {
        return [
            'eyebrow' => 'POS · Sales',
            'subtitle' => 'Enter your funded deals and see your commission, your paydays including the retention bonus, and where you stand on the growth path. All amounts in {currency} at the fixed rate of {rate_money} per {usd_one}.',
            'example_note' => 'Opens with an example (Ali’s January, 4 clients, $800 target). Replace it with your own numbers.',
            'footnote' => 'Only deals recorded by QA and Operations count. Below 70% of target there is no lease commission, except for Pre Closers.',
            'show_example' => true,

            'rate' => 200,
            'currency' => 'PKR',
            'usd_symbol' => '$',
            'number_locale' => 'en-US',
            'date_locale' => 'en-GB',

            'payday_day' => 25,
            'first_offset_months' => 2,
            'second_offset_months' => 3,
            'clawback_months' => 3,

            'rental_pkr' => 2500,
            'rental_own_pkr' => 5000,
            'small_buyout_pkr' => 5000,
            'small_buyout_own_pkr' => 10000,
            'buyout_threshold_usd' => 1000,

            'pre_floor_multiplier' => 0.8,

            'growth_window_months' => 3,
            'up_avg_pct' => 150,
            'up_each_pct' => 120,
            'stay_pct' => 50,
            'pre_stay_pct' => 70,
            'pre_stay_months_on_target' => 2,
            'red_month_pct' => 50,
            'red_recovery_months' => 4,
            'red_recovery_pct' => 70,

            'designations' => [
                ['key' => 'pre_closer', 'name' => 'Pre Closer', 'target' => 100, 'is_pre' => true, 'is_top' => false, 'down' => 'Back to Sr. Lead Gen'],
                ['key' => 'closer', 'name' => 'Closer', 'target' => 250, 'is_pre' => false, 'is_top' => false, 'down' => 'Pre Closer'],
                ['key' => 'sr_closer', 'name' => 'Sr. Closer', 'target' => 400, 'is_pre' => false, 'is_top' => false, 'down' => 'Closer'],
                ['key' => 'team_lead', 'name' => 'Team Lead – Sales', 'target' => 600, 'is_pre' => false, 'is_top' => false, 'down' => 'Sr. Closer'],
                ['key' => 'asst_manager', 'name' => 'Assistant Manager Sales', 'target' => 800, 'is_pre' => false, 'is_top' => false, 'down' => 'Team Lead – Sales'],
                ['key' => 'manager', 'name' => 'Manager Sales', 'target' => 1000, 'is_pre' => false, 'is_top' => true, 'down' => 'Assistant Manager Sales'],
            ],
            'tiers' => [
                ['min_pct' => 0, 'multiplier' => 0, 'label' => 'Below 70%'],
                ['min_pct' => 70, 'multiplier' => 0.8, 'label' => '70% – 99%'],
                ['min_pct' => 100, 'multiplier' => 1.3, 'label' => '100% – 129%'],
                ['min_pct' => 130, 'multiplier' => 1.5, 'label' => '130% +'],
            ],
            'retention' => [
                ['min_share_pct' => 100, 'pkr_per_usd' => 50],
                ['min_share_pct' => 75, 'pkr_per_usd' => 35],
                ['min_share_pct' => 50, 'pkr_per_usd' => 20],
                ['min_share_pct' => 25, 'pkr_per_usd' => 10],
                ['min_share_pct' => 0, 'pkr_per_usd' => 0],
            ],

            'example' => [
                'designation' => 'asst_manager',
                'month' => '2027-01',
                'past' => '700, 900',
                'leases' => '160, 200, 240, 200',
                'rental' => null,
                'rental_own' => null,
                'buyouts' => null,
                'buyouts_own' => null,
            ],

            'texts' => [
                'h_you' => 'You and your month',
                'label_designation' => 'Designation',
                'designation_option' => '{name} · {target} target',
                'label_month' => 'Month the deals were funded',
                'h_lease' => 'Funded lease deals',
                'hint_lease' => 'Monthly lease of each funded deal, in US dollars. A buyout of {threshold} or more counts here too, at the lease amount Ops gives you. Untick a client who cancelled in the first {clawback_months} months: you earn no commission on that client, and the first 50% already paid is taken from your next payment.',
                'deal_aria' => 'Monthly lease',
                'deal_kept' => 'Still active',
                'remove_aria' => 'Remove deal',
                'add_deal' => '+ Add deal',
                'h_other' => 'Rental and small buyout deals',
                'label_rental' => 'Rental deals, shared leads',
                'label_rental_own' => 'Rental deals, your own leads',
                'label_buyouts' => 'Buyouts under {threshold}, shared leads',
                'label_buyouts_own' => 'Buyouts under {threshold}, your own leads',
                'hint_other' => 'Each funded rental deal pays {rental} once ({rental_own} on your own lead). A small buyout pays {buyout} ({buyout_own} on your own lead) and does not count toward your target. Free rentals pay nothing.',
                'h_path' => 'Your growth path',
                'hint_path' => 'Funded lease for the two months before this one. This month comes from your deals above.',
                'label_last_month' => 'Last month ($)',
                'label_months_ago' => '{k} months ago ($)',
                'h_result' => 'Your earnings from this month',
                'line_lease' => 'Lease commission',
                'line_buyouts' => 'Small buyouts',
                'line_retention' => 'Retention bonus',
                'line_rentals' => 'Rental deals',
                'after_clawback' => ' (after clawback)',
                'pay_first' => 'First 50%',
                'pay_second' => 'Second 50%',
                'pay_retention' => 'Retention bonus',
                'pay_extra_both' => ' + rentals, buyouts',
                'pay_extra_buyouts' => ' + buyouts',
                'pay_extra_rentals' => ' + rentals',
                'pay_second_cancelled' => ' − cancelled clients',
                'pay_carried' => ' · {amount} carried to your next payment',
                'pay_date' => ' · {date}',
                'tier_none' => '—',
                'tier_multiple' => '{m}×',
                'tier_range_first' => 'under {to}',
                'tier_range_middle' => '{from} – {to}',
                'tier_range_last' => '{from}+',
                'rate_line' => '{lease} funded = {pct}% of your {target} target → {result}.',
                'rate_multiple' => '{m}× multiple',
                'rate_none' => 'no lease commission below {min_pct}%',
                'rate_empty' => 'Add your funded deals to see your commission.',
                'retention_line' => '{kept} of {count} clients still active ({share}%) → {rate} for every {usd_one} of active lease ({kept_lease}).',
                'nudge_next' => '**{need} more** funded lease reaches {pct}% and a {m}× multiple: at least **{more}** more commission.',
                'nudge_top' => '**Top multiple.** Every dollar you sold this month pays {m}×.',
                'nudge_unlock' => 'Reach {amount} of funded lease to unlock lease commission.',
                'pill_up' => 'Move up',
                'pill_stay' => 'Stay',
                'pill_down' => 'Move down',
                'growth_pre_up' => '{window}-month average {avg} ({pct}%) meets {up_pct}%. You move up to {next}.',
                'growth_pre_stay' => '{window}-month average {avg} ({pct}%). You stay. {need} next month takes your average to {up_amount} and moves you up.',
                'growth_pre_red' => 'Red Month: your average is {avg}. You have one more month to recover: {need} next month brings your {recovery_months}-month average to {recovery_amount}.',
                'growth_pre_down' => '{window}-month average {avg} is under {stay_amount}. {down}.',
                'growth_top_stay' => '{window}-month average {pct}% of target. You are at the top level.',
                'growth_top_down' => '{window}-month average under {stay_pct}%. One step down to {down}.',
                'growth_up_each' => '{each_pct}% or more in each of the {window} months. You move up to {next}.',
                'growth_up_avg' => '{window}-month average {pct}% meets {up_pct}%. You move up to {next}.',
                'growth_stay' => '{window}-month average {avg} ({pct}%). You stay. {need} next month makes a {up_pct}% average and moves you up to {next}.',
                'growth_down' => '{window}-month average under {stay_pct}% of target. One step down to {down}.',
            ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Admin form schema                                                   */
    /* ------------------------------------------------------------------ */

    private static function num(string $key, string $label, float $min, float $max, string $help = '', bool $integer = false): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'number', 'min' => $min, 'max' => $max, 'integer' => $integer, 'help' => $help];
    }

    private static function text(string $key, string $label, int $max = 255, string $help = '', bool $required = true): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'text', 'max' => $max, 'help' => $help, 'required' => $required];
    }

    private static function area(string $key, string $label, string $help = ''): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'textarea', 'max' => 2000, 'help' => $help, 'required' => false];
    }

    private static function bool(string $key, string $label, string $help = ''): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'checkbox', 'help' => $help];
    }

    private static function select(string $key, string $label, array $options): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'select', 'options' => $options];
    }

    /**
     * Sections in display order. Each section has either `fields` (scalar
     * config keys), a `repeater` (list of rows), `example` fields or `texts`.
     */
    public static function schema(string $key): array
    {
        $isCloser = $key === 'closer';
        $tplHelp = 'Placeholders such as {currency}, {rate_money} and {usd_one} are replaced automatically.';

        $sections = [];

        $sections[] = ['id' => 'page', 'title' => 'Page header & notes', 'fields' => [
            self::text('eyebrow', 'Eyebrow (small line above the title)', 120),
            self::area('subtitle', 'Subtitle', $tplHelp),
            self::area('example_note', 'Example note (shown when the example is on)'),
            self::area('footnote', 'Footnote under the result panel'),
            self::bool('show_example', 'Open the calculator pre-filled with the example below'),
        ]];

        $sections[] = ['id' => 'money', 'title' => 'Currency & formats', 'fields' => [
            self::num('rate', 'Exchange rate (local currency per 1 USD)', 0.0001, 1000000),
            self::text('currency', 'Local currency label', 10),
            self::text('usd_symbol', 'USD symbol', 5),
            self::select('number_locale', 'Number format', self::LOCALES),
            self::select('date_locale', 'Date format', self::LOCALES),
        ]];

        $payday = [
            self::num('payday_day', 'Payday (day of month)', 1, 28, '', true),
            self::num('first_offset_months', 'First 50% paid … months after the funded month', 0, 24, '', true),
            self::num('second_offset_months', 'Second 50% paid … months after the funded month', 0, 24, $isCloser ? 'The retention bonus is paid on the same day.' : '', true),
        ];
        if ($isCloser) {
            $payday[] = self::num('clawback_months', 'Clawback window (months, shown in the deal hint)', 0, 24, '', true);
        }
        $sections[] = ['id' => 'payday', 'title' => 'Paydays', 'fields' => $payday];

        $sections[] = ['id' => 'payouts', 'title' => 'Fixed payouts', 'fields' => $isCloser ? [
            self::num('rental_pkr', 'Rental deal, shared lead', 0, 10000000),
            self::num('rental_own_pkr', 'Rental deal, own lead', 0, 10000000),
            self::num('small_buyout_pkr', 'Small buyout, shared lead', 0, 10000000),
            self::num('small_buyout_own_pkr', 'Small buyout, own lead', 0, 10000000),
            self::num('buyout_threshold_usd', 'Small buyout threshold (USD)', 0, 10000000),
            self::num('pre_floor_multiplier', 'Pre Closer multiple below the first tier', 0, 100, 'Applies only to designations marked "Pre" when they have funded lease.'),
        ] : [
            self::num('rental_pkr', 'Rental deal', 0, 10000000),
            self::num('small_buyout_pkr', 'Small buyout', 0, 10000000),
            self::num('buyout_threshold_usd', 'Small buyout threshold (USD)', 0, 10000000),
        ]];

        $growth = [self::num('growth_window_months', 'Growth window (months averaged, incl. this month)', 1, 12, 'The page shows one input per earlier month.', true)];
        if ($isCloser) {
            $growth = array_merge($growth, [
                self::num('up_avg_pct', 'Move up: average at least (% of target)', 0, 1000),
                self::num('up_each_pct', 'Move up: every month at least (% of target)', 0, 1000),
                self::num('stay_pct', 'Stay: average at least (% of target)', 0, 1000),
                self::num('pre_stay_pct', 'Pre Closer stay: average at least (%)', 0, 1000),
                self::num('pre_stay_months_on_target', 'Pre Closer stay: or this many months at 100%', 0, 12, '', true),
                self::num('red_month_pct', 'Pre Closer Red Month: average at least (%)', 0, 1000),
                self::num('red_recovery_months', 'Red Month recovery window (months)', 1, 12, '', true),
                self::num('red_recovery_pct', 'Red Month recovery average (% of target)', 0, 1000),
            ]);
        }
        $sections[] = ['id' => 'growth', 'title' => 'Growth path rules', 'fields' => $growth];

        $sections[] = ['id' => 'designations', 'title' => 'Designations', 'repeater' => 'designations', 'min' => 1, 'max' => 30,
            'help' => $isCloser
                ? 'Listed lowest to highest. "Next" for a designation is the row below it. Mark exactly the entry level as Pre and the highest as Top.'
                : 'Each designation becomes a button on the calculator.',
            'columns' => $isCloser ? [
                self::text('key', 'Key', 40, 'a-z, 0-9, _'),
                self::text('name', 'Name', 80),
                self::num('target', 'Target (USD lease)', 0.01, 100000000),
                self::bool('is_pre', 'Pre'),
                self::bool('is_top', 'Top'),
                self::text('down', 'Step-down text', 120),
            ] : [
                self::text('key', 'Key', 40, 'a-z, 0-9, _'),
                self::text('name', 'Name', 80),
                self::num('target', 'Target APL', 0.01, 100000),
                self::num('stay_avg', 'Stay avg', 0, 100000),
                self::num('up_avg', 'Move-up avg', 0, 100000),
                self::text('next', 'Next role', 80),
                self::text('below_text', 'Below-the-line text', 255),
            ],
        ];

        $sections[] = ['id' => 'tiers', 'title' => $isCloser ? 'Commission multiples' : 'Commission rates', 'repeater' => 'tiers', 'min' => 1, 'max' => 12,
            'help' => 'First row must start at 0%. Rows must go up in %.',
            'columns' => [
                self::num('min_pct', 'From (% of target)', 0, 10000),
                $isCloser ? self::num('multiplier', 'Multiple (×)', 0, 100) : self::num('rate_pkr', 'Rate per $1', 0, 1000000),
                self::text('label', 'Label', 60),
            ],
        ];

        if ($isCloser) {
            $sections[] = ['id' => 'retention', 'title' => 'Retention bonus', 'repeater' => 'retention', 'min' => 1, 'max' => 12,
                'help' => 'Share of clients still active → bonus per $1 of active lease. Include a 0% row.',
                'columns' => [
                    self::num('min_share_pct', 'Active clients at least (%)', 0, 100),
                    self::num('pkr_per_usd', 'Bonus per $1', 0, 1000000),
                ],
            ];
        }

        $example = [
            self::text('designation', 'Designation key', 40, '', false),
            ['key' => 'month', 'label' => 'Month', 'type' => 'month'],
        ];
        if (! $isCloser) {
            $example[] = self::num('primary', 'APL this month', 0, 100000);
        }
        $example[] = self::text('past', 'Earlier months (oldest first, comma separated)', 255, '', false);
        $example[] = self::text('leases', 'Lease deals (comma separated)', 1000, $isCloser ? 'Add * after an amount to mark that client cancelled, e.g. 160, 200*' : '', false);
        $example[] = self::num('rental', $isCloser ? 'Rentals, shared' : 'Rentals', 0, 100000, '', true);
        if ($isCloser) {
            $example[] = self::num('rental_own', 'Rentals, own', 0, 100000, '', true);
        }
        $example[] = self::num('buyouts', $isCloser ? 'Small buyouts, shared' : 'Small buyouts', 0, 100000, '', true);
        if ($isCloser) {
            $example[] = self::num('buyouts_own', 'Small buyouts, own', 0, 100000, '', true);
        }
        $sections[] = ['id' => 'example', 'title' => 'Example data', 'example' => true, 'fields' => $example];

        $sections[] = ['id' => 'texts', 'title' => 'All labels & messages', 'texts' => true,
            'help' => 'Words in {braces} are filled in automatically. Wrap words in **double stars** to make them bold.'];

        return $sections;
    }

    /** Placeholders a text template accepts, taken from its default text. */
    public static function placeholders(string $template): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $template, $m);

        return array_values(array_unique($m[1]));
    }
}
