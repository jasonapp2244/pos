<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\MonthlyRecord;
use App\Models\User;
use App\Support\DemoAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyRecordsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCalculators();
    }

    private function saveUrl(User $user, string $calc): string
    {
        return "/c/{$user->access_slug}/{$calc}/records";
    }

    /** Sara's example month from the Lead Gen calculator: PKR 84,000. */
    private function sara(array $o = []): array
    {
        return array_replace(['designation' => 'lg', 'month' => '2027-01', 'apl' => 13, 'past' => [14, 16], 'leases' => [160, 80, 200, 160], 'rental' => 0, 'buyouts' => 0], $o);
    }

    /** Ali's example month from the Closer calculator: PKR 248,000. */
    private function ali(array $o = []): array
    {
        return array_replace([
            'designation' => 'asst_manager', 'month' => '2027-01', 'past' => [700, 900],
            'deals' => [['v' => 160, 'kept' => true], ['v' => 200, 'kept' => true], ['v' => 240, 'kept' => true], ['v' => 200, 'kept' => true]],
            'rental' => 0, 'rentalOwn' => 0, 'buyouts' => 0, 'buyoutsOwn' => 0,
        ], $o);
    }

    private function record(User $user, string $calc, array $input): MonthlyRecord
    {
        // A fresh session per person, like separate browsers (auth.session pins a session to one password).
        $this->flushSession();
        $this->actingAs($user)->postJson($this->saveUrl($user, $calc), $input)->assertOk();

        return MonthlyRecord::where('user_id', $user->id)->where('month', $input['month'])->firstOrFail();
    }

    /* ---------------- user side ---------------- */

    public function test_user_saves_a_month_and_the_server_computes_every_figure(): void
    {
        $user = $this->userWith('leadgen');

        $this->actingAs($user)->postJson($this->saveUrl($user, 'leadgen'), $this->sara(['total' => 999999, 'results' => ['total' => 1]]))
            ->assertOk()
            ->assertJsonPath('message', 'Saved for January 2027 · PKR 84,000')
            ->assertJsonPath('record.month', '2027-01')
            ->assertJsonPath('updated', false);

        $r = MonthlyRecord::sole();
        $this->assertSame(84000, $r->total);
        $this->assertSame(42000, $r->results['first_payment']);
        $this->assertSame(42000, $r->results['second_payment']);
        $this->assertSame('130% +', $r->results['tier_label']);
        $this->assertSame('stay', $r->results['growth']);
        $this->assertSame('2027-03-25', $r->results['first_pay_date']);
        $this->assertSame([$user->name, $user->email, 'Lead Gen'], [$r->user_name, $r->user_email, $r->designation_name]);
        $this->assertArrayNotHasKey('total', $r->inputs);
        $this->assertSame(1, AuditLog::where('action', 'record.saved')->count());
    }

    public function test_closer_month_includes_retention_and_clawback(): void
    {
        $user = $this->userWith('closer');
        $r = $this->record($user, 'closer', $this->ali());
        $this->assertSame(248000, $r->total);
        $this->assertSame(40000, $r->results['retention']);
        $this->assertSame(104000, $r->results['first_payment']);

        // One client cancelled: clawback on the second half and a smaller retention bonus.
        $deals = $this->ali()['deals'];
        $deals[0]['kept'] = false;
        $r = $this->record($user, 'closer', $this->ali(['deals' => $deals]));
        $this->assertSame(41600, $r->results['clawback']);
        $this->assertSame(166400, $r->results['lease_commission']);
        $this->assertSame(22400, $r->results['retention']);
        $this->assertSame(3, $r->results['deals_kept']);
    }

    public function test_saving_the_same_month_again_updates_it_and_keeps_one_row(): void
    {
        $user = $this->userWith('leadgen');
        $this->record($user, 'leadgen', $this->sara());
        $this->actingAs($user)->postJson($this->saveUrl($user, 'leadgen'), $this->sara(['apl' => 8]))
            ->assertOk()->assertJsonPath('updated', true);

        $r = MonthlyRecord::sole();
        $this->assertSame(2, $r->save_count);
        $this->assertSame(51000, $r->total);
        $this->assertSame('PKR 84,000', AuditLog::where('action', 'record.saved')->latest('id')->first()->meta['previous_total']);
    }

    public function test_months_are_kept_separately_per_month_and_calculator(): void
    {
        $user = $this->userWith('leadgen', 'closer');
        $this->record($user, 'leadgen', $this->sara());
        $this->record($user, 'leadgen', $this->sara(['month' => '2026-12']));
        $this->record($user, 'closer', $this->ali());
        $this->assertSame(3, MonthlyRecord::count());
    }

    public function test_missing_month_and_bad_numbers_are_rejected(): void
    {
        $user = $this->userWith('leadgen', 'closer');
        $this->actingAs($user)->postJson($this->saveUrl($user, 'leadgen'), $this->sara(['month' => '']))
            ->assertStatus(422)->assertJsonPath('errors.month.0', 'Pick the month first.');
        $this->actingAs($user)->postJson($this->saveUrl($user, 'leadgen'), $this->sara(['apl' => -3]))->assertStatus(422);
        $this->actingAs($user)->postJson($this->saveUrl($user, 'leadgen'), $this->sara(['month' => now()->addYears(3)->format('Y-m')]))->assertStatus(422);
        $this->actingAs($user)->postJson($this->saveUrl($user, 'closer'), $this->ali(['deals' => [['v' => 'abc', 'kept' => true]]]))->assertStatus(422);
        $this->assertSame(0, MonthlyRecord::count());
    }

    public function test_only_the_owner_can_save_and_only_to_their_calculators(): void
    {
        $user = $this->userWith('leadgen');
        $other = $this->userWith('leadgen');

        $this->actingAs($other)->postJson($this->saveUrl($user, 'leadgen'), $this->sara())->assertNotFound();
        $this->actingAs($user)->postJson($this->saveUrl($user, 'closer'), $this->ali())->assertNotFound();

        $calc = $this->calc('leadgen');
        $calc->is_active = false;
        $calc->save();
        $this->actingAs($user)->postJson($this->saveUrl($user, 'leadgen'), $this->sara())->assertNotFound();

        auth()->logout();
        $this->postJson($this->saveUrl($user, 'leadgen'), $this->sara())->assertUnauthorized();
        $this->assertSame(0, MonthlyRecord::count());
    }

    public function test_calculator_page_lists_saved_months_and_admin_preview_has_no_save_button(): void
    {
        $user = $this->userWith('leadgen');
        $this->record($user, 'leadgen', $this->sara());

        $this->actingAs($user)->get("/c/{$user->access_slug}/leadgen")
            ->assertOk()
            ->assertSee('id="tool-save"', false)
            ->assertSee('January 2027')
            ->assertSee('PKR 84,000');

        $this->actingAs($this->admin())->get($this->adminPath('/calculators/leadgen/view'))
            ->assertOk()
            ->assertDontSee('id="tool-save"', false);
    }

    /* ---------------- admin side ---------------- */

    public function test_records_page_opens_on_last_month_with_totals_and_who_has_not_saved(): void
    {
        $last = CarbonImmutable::now()->startOfMonth()->subMonth()->format('Y-m');
        $sara = $this->userWith('leadgen');
        $ali = $this->userWith('closer');
        $lazy = $this->userWith('leadgen');
        $this->record($sara, 'leadgen', $this->sara(['month' => $last]));
        $this->record($ali, 'closer', $this->ali(['month' => $last]));
        $this->record($sara, 'leadgen', $this->sara(['month' => '2026-01']));

        $this->actingAs($this->admin())->get($this->adminPath('/records'))
            ->assertOk()
            ->assertSee(MonthlyRecord::monthLabel($last))
            ->assertSee('PKR 332,000')            // 84,000 + 248,000
            ->assertSee($sara->name)->assertSee($ali->name)
            ->assertSee('Not saved yet')
            ->assertSee($lazy->name)
            ->assertDontSee('January 2026');

        // Filters: calculator, person, all months.
        $this->actingAs($this->admin())->get($this->adminPath('/records?calculator=closer'))
            ->assertSee('PKR 248,000')->assertDontSee('PKR 332,000');
        $this->actingAs($this->admin())->get($this->adminPath('/records?all=1&user='.$sara->id))
            ->assertSee('January 2026')->assertSee('PKR 168,000');
    }

    public function test_admin_views_a_record_and_downloads_pdf_and_excel(): void
    {
        $user = $this->userWith('closer');
        $r = $this->record($user, 'closer', $this->ali());
        $admin = $this->admin();

        $this->actingAs($admin)->get($this->adminPath('/records/'.$r->id))
            ->assertOk()->assertSee('PKR 248,000')->assertSee('Retention bonus')->assertSee('Still with us');

        $pdf = $this->actingAs($admin)->get($this->adminPath('/records/'.$r->id.'/pdf'));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $list = $this->actingAs($admin)->get($this->adminPath('/records/export/pdf?all=1'));
        $list->assertOk()->assertHeader('content-type', 'application/pdf');

        $xlsx = $this->actingAs($admin)->get($this->adminPath('/records/export/xlsx?all=1'));
        $xlsx->assertOk();
        $file = $xlsx->baseResponse->getFile()->getPathname();
        $this->assertStringStartsWith('PK', file_get_contents($file));
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file) === true);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString($user->email, $sheet);
        $this->assertStringContainsString('248000', $sheet);
        $this->assertNotFalse($zip->getFromName('xl/worksheets/sheet2.xml'));
        $zip->close();

        $this->assertSame(2, AuditLog::where('action', 'records.exported')->count());
    }

    public function test_only_admins_reach_records_and_only_admins_delete(): void
    {
        $user = $this->userWith('leadgen');
        $r = $this->record($user, 'leadgen', $this->sara());

        $this->actingAs($user)->get($this->adminPath('/records'))->assertNotFound();
        $this->actingAs($user)->delete($this->adminPath('/records/'.$r->id))->assertNotFound();
        $this->assertSame(1, MonthlyRecord::count());

        $this->actingAs($this->admin())->delete($this->adminPath('/records/'.$r->id))->assertRedirect();
        $this->assertSame(0, MonthlyRecord::count());
        $this->assertSame(1, AuditLog::where('action', 'record.deleted')->count());
    }

    public function test_deleting_a_user_keeps_their_saved_months(): void
    {
        $user = $this->userWith('leadgen');
        $r = $this->record($user, 'leadgen', $this->sara());
        $admin = $this->admin();

        $this->actingAs($admin)->delete($this->adminPath('/users/'.$user->id))->assertRedirect();
        $r->refresh();
        $this->assertNull($r->user_id);
        $this->assertSame($user->email, $r->user_email);
        $this->actingAs($admin)->get($this->adminPath('/records?all=1'))->assertSee('Deleted user')->assertSee($user->name);
        $this->actingAs($admin)->get($this->adminPath('/records/'.$r->id))->assertOk();
    }

    public function test_removing_demo_accounts_removes_only_their_saved_months(): void
    {
        $this->artisan('pos:demo', ['--domain' => 'example.com']);
        $demo = User::where('email', 'demo.user@example.com')->firstOrFail();
        $real = $this->userWith('leadgen');
        $this->admin();
        $this->record($demo, 'leadgen', $this->sara());
        $this->record($real, 'leadgen', $this->sara());
        $this->assertTrue(MonthlyRecord::where('user_id', $demo->id)->first()->is_demo);

        DemoAccounts::remove();
        $this->assertSame([$real->id], MonthlyRecord::pluck('user_id')->all());
    }
}
