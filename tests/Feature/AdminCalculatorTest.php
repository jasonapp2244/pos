<?php

namespace Tests\Feature;

use App\Calculators\Definitions;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminCalculatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCalculators();
    }

    public function test_editor_renders_every_section_and_text(): void
    {
        $admin = $this->admin();
        foreach (['leadgen', 'closer'] as $key) {
            $res = $this->actingAs($admin)->get($this->adminPath("/calculators/$key"))->assertOk();
            foreach (Definitions::schema($key) as $section) {
                $res->assertSee($section['title']);
            }
            foreach (array_keys(Definitions::defaults($key)['texts']) as $t) {
                $res->assertSee("config[texts][$t]", false);
            }
        }
    }

    public function test_saving_unchanged_config_round_trips_exactly(): void
    {
        $admin = $this->admin();
        foreach (['leadgen', 'closer'] as $key) {
            $calc = $this->calc($key);
            $before = $calc->config;
            $this->actingAs($admin)->put($this->adminPath("/calculators/$key"), $this->editorPayload($calc))
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($before, $calc->fresh()->config, "$key config changed on an unchanged save");
        }
    }

    public function test_text_leading_spaces_are_preserved(): void
    {
        $admin = $this->admin();
        $calc = $this->calc('leadgen');
        $this->actingAs($admin)->put($this->adminPath('/calculators/leadgen'), $this->editorPayload($calc, [
            'config' => ['texts' => ['pay_extra_both' => ' + both extras']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(' + both extras', $calc->fresh()->config['texts']['pay_extra_both']);
    }

    public function test_valid_change_is_saved_versioned_and_audited(): void
    {
        $admin = $this->admin();
        $calc = $this->calc('closer');
        $payload = $this->editorPayload($calc);
        $payload['config']['rate'] = '210';
        $payload['config']['tiers'][3]['multiplier'] = '1.75';
        $payload['config']['designations'][] = ['key' => 'director', 'name' => 'Director', 'target' => '1500', 'is_pre' => '0', 'is_top' => '0', 'down' => 'Manager Sales'];

        $this->actingAs($admin)->put($this->adminPath('/calculators/closer'), $payload)->assertSessionHasNoErrors();

        $config = $calc->fresh()->config;
        $this->assertSame(210, $config['rate']);
        $this->assertSame(1.75, $config['tiers'][3]['multiplier']);
        $this->assertSame('director', $config['designations'][6]['key']);
        $this->assertFalse($config['designations'][6]['is_top']);
        $this->assertSame(1, $calc->versions()->count());
        $log = AuditLog::where('action', 'calculator.updated')->latest('id')->first();
        $this->assertContains('rate', $log->meta['changed']);
    }

    public function test_unknown_keys_are_dropped(): void
    {
        $admin = $this->admin();
        $calc = $this->calc('leadgen');
        $payload = $this->editorPayload($calc);
        $payload['config']['evil'] = '<script>alert(1)</script>';
        $payload['config']['texts']['not_a_text'] = 'x';

        $this->actingAs($admin)->put($this->adminPath('/calculators/leadgen'), $payload)->assertSessionHasNoErrors();
        $config = $calc->fresh()->config;
        $this->assertArrayNotHasKey('evil', $config);
        $this->assertArrayNotHasKey('not_a_text', $config['texts']);
    }

    #[DataProvider('invalidConfigs')]
    public function test_invalid_config_is_rejected(string $key, callable $mutate, string $errorKey): void
    {
        $admin = $this->admin();
        $calc = $this->calc($key);
        $before = $calc->config;
        $payload = $this->editorPayload($calc);
        $mutate($payload);

        $this->actingAs($admin)->put($this->adminPath("/calculators/$key"), $payload)->assertSessionHasErrors($errorKey);
        $this->assertSame($before, $calc->fresh()->config);
    }

    public static function invalidConfigs(): array
    {
        return [
            'tiers not ascending' => ['leadgen', function (&$p) { $p['config']['tiers'][2]['min_pct'] = 50; }, 'config.tiers'],
            'first tier not zero' => ['closer', function (&$p) { $p['config']['tiers'][0]['min_pct'] = 10; }, 'config.tiers'],
            'negative rate' => ['leadgen', function (&$p) { $p['config']['rate'] = -5; }, 'config.rate'],
            'zero target' => ['closer', function (&$p) { $p['config']['designations'][0]['target'] = 0; }, 'config.designations.0.target'],
            'duplicate designation key' => ['closer', function (&$p) { $p['config']['designations'][1]['key'] = 'pre_closer'; }, 'config.designations'],
            'bad designation key' => ['leadgen', function (&$p) { $p['config']['designations'][0]['key'] = 'Lead Gen!'; }, 'config.designations.0.key'],
            'no designations' => ['leadgen', function (&$p) { $p['config']['designations'] = []; }, 'config.designations'],
            'retention without 0% row' => ['closer', function (&$p) { array_pop($p['config']['retention']); }, 'config.retention'],
            'two top designations' => ['closer', function (&$p) { $p['config']['designations'][4]['is_top'] = '1'; }, 'config.designations'],
            'payday out of range' => ['leadgen', function (&$p) { $p['config']['payday_day'] = 31; }, 'config.payday_day'],
            'unknown locale' => ['closer', function (&$p) { $p['config']['number_locale'] = 'xx-YY'; }, 'config.number_locale'],
            'bad example list' => ['closer', function (&$p) { $p['config']['example']['leases'] = '160, abc'; }, 'config.example.leases'],
            'example designation missing' => ['leadgen', function (&$p) { $p['config']['example']['designation'] = 'ghost'; }, 'config.example.designation'],
            'up below stay' => ['leadgen', function (&$p) { $p['config']['designations'][0]['up_avg'] = 1; }, 'config.designations.0.up_avg'],
        ];
    }

    public function test_preview_renders_without_saving(): void
    {
        $admin = $this->admin();
        $calc = $this->calc('leadgen');
        $payload = $this->editorPayload($calc);
        $payload['config']['rate'] = '333';

        $this->actingAs($admin)->put($this->adminPath('/calculators/leadgen/preview'), $payload)
            ->assertOk()->assertSee('Preview of unsaved changes')->assertSee('"rate":333', false);
        $this->assertSame(200, $calc->fresh()->config['rate']);
    }

    public function test_restore_and_reset(): void
    {
        $admin = $this->admin();
        $calc = $this->calc('leadgen');
        $calc->snapshot($admin, 'baseline');
        $baseline = $calc->versions()->first();

        $payload = $this->editorPayload($calc);
        $payload['config']['rate'] = '250';
        $this->actingAs($admin)->put($this->adminPath('/calculators/leadgen'), $payload);
        $this->assertSame(250, $calc->fresh()->config['rate']);

        $this->actingAs($admin)->post($this->adminPath("/calculators/leadgen/versions/{$baseline->id}/restore"))->assertRedirect();
        $this->assertSame(200, $calc->fresh()->config['rate']);

        $payload['config']['texts']['h_you'] = 'Changed';
        $this->actingAs($admin)->put($this->adminPath('/calculators/leadgen'), $payload);
        $this->actingAs($admin)->post($this->adminPath('/calculators/leadgen/reset'))->assertRedirect();
        $this->assertSame(Definitions::defaults('leadgen'), $calc->fresh()->config);

        // A version from another calculator cannot be restored here.
        $other = $this->calc('closer')->snapshot($admin);
        $this->actingAs($admin)->post($this->adminPath("/calculators/leadgen/versions/{$other->id}/restore"))->assertNotFound();
    }

    public function test_seeded_defaults_pass_validation(): void
    {
        foreach (['leadgen', 'closer'] as $key) {
            $calc = $this->calc($key);
            $out = \App\Calculators\ConfigValidator::validate($key, $this->editorPayload($calc));
            $this->assertSame(Definitions::defaults($key), $out['config']);
        }
    }
}
