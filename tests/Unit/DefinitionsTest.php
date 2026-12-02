<?php

namespace Tests\Unit;

use App\Calculators\Definitions;
use PHPUnit\Framework\TestCase;

class DefinitionsTest extends TestCase
{
    public function test_placeholders_are_extracted_from_templates(): void
    {
        $this->assertSame(['need', 'next_rate', 'usd_one'], Definitions::placeholders('**{need} more APL** moves you to {next_rate} per {usd_one}'));
        $this->assertSame([], Definitions::placeholders('Plain text'));
    }

    public function test_defaults_match_the_original_constants(): void
    {
        $lg = Definitions::defaults('leadgen');
        $this->assertSame(200, $lg['rate']);
        $this->assertSame([65, 85, 110, 140], array_column($lg['tiers'], 'rate_pkr'));
        $this->assertSame([10, 15], array_column($lg['designations'], 'target'));

        $cl = Definitions::defaults('closer');
        $this->assertSame([100, 250, 400, 600, 800, 1000], array_column($cl['designations'], 'target'));
        $this->assertSame([0, 0.8, 1.3, 1.5], array_column($cl['tiers'], 'multiplier'));
        $this->assertSame([50, 35, 20, 10, 0], array_column($cl['retention'], 'pkr_per_usd'));
        // Red Month recovery target of the original ($280 = 4 months x 70% of $100).
        $this->assertSame(280, 100 * $cl['red_recovery_pct'] * $cl['red_recovery_months'] / 100);
    }

    public function test_every_schema_field_has_a_default(): void
    {
        foreach (array_keys(Definitions::titles()) as $key) {
            $defaults = Definitions::defaults($key);
            foreach (Definitions::schema($key) as $section) {
                if (! empty($section['repeater'])) {
                    $this->assertArrayHasKey($section['repeater'], $defaults);
                    foreach ($defaults[$section['repeater']] as $row) {
                        foreach ($section['columns'] as $col) {
                            $this->assertArrayHasKey($col['key'], $row, "$key.{$section['repeater']}.{$col['key']}");
                        }
                    }
                } elseif (! empty($section['example'])) {
                    foreach ($section['fields'] as $f) {
                        $this->assertArrayHasKey($f['key'], $defaults['example'], "$key.example.{$f['key']}");
                    }
                } elseif (empty($section['texts'])) {
                    foreach ($section['fields'] as $f) {
                        $this->assertArrayHasKey($f['key'], $defaults, "$key.{$f['key']}");
                    }
                }
            }
        }
    }
}
