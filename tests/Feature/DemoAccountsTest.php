<?php

namespace Tests\Feature;

use App\Calculators\Definitions;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCalculators();
    }

    private function demoAdmin(): User
    {
        return User::where('email', 'demo.admin@example.com')->firstOrFail();
    }

    public function test_command_creates_one_demo_admin_and_one_view_only_demo_user(): void
    {
        $this->artisan('pso:demo', ['--domain' => 'example.com'])
            ->expectsOutputToContain('demo.admin@example.com')
            ->expectsOutputToContain('demo.user@example.com')
            ->assertSuccessful();

        $admin = $this->demoAdmin();
        $user = User::where('email', 'demo.user@example.com')->firstOrFail();
        $this->assertTrue($admin->isAdmin() && $admin->is_demo && $admin->is_active);
        $this->assertFalse($user->isAdmin());
        $this->assertTrue($user->is_demo);
        $this->assertEqualsCanonicalizing(['leadgen', 'closer'], $user->calculators->pluck('key')->all());

        // Running it again refreshes the passwords instead of failing or duplicating.
        $oldHash = $admin->password;
        $this->artisan('pso:demo', ['--domain' => 'example.com'])->assertSuccessful();
        $this->assertSame(2, User::where('is_demo', true)->count());
        $this->assertNotSame($oldHash, $admin->fresh()->password);
    }

    public function test_command_refuses_to_take_over_a_real_account(): void
    {
        User::factory()->create(['email' => 'demo.user@example.com']);
        $this->artisan('pso:demo', ['--domain' => 'example.com'])->assertFailed();
        $this->assertFalse(User::where('email', 'demo.user@example.com')->first()->is_demo);
    }

    public function test_users_created_by_a_demo_admin_are_demo_too(): void
    {
        $this->artisan('pso:demo', ['--domain' => 'example.com']);
        $this->actingAs($this->demoAdmin())->post($this->adminPath('/users'), [
            'name' => 'Client Test', 'email' => 'client.test@example.com',
            'password' => 'StrongPass123', 'password_confirmation' => 'StrongPass123',
            'role' => 'user', 'is_active' => '1', 'calculators' => [$this->calc('closer')->id],
        ])->assertSessionHasNoErrors();

        $this->assertTrue(User::where('email', 'client.test@example.com')->first()->is_demo);
    }

    public function test_demo_admin_cannot_change_or_remove_real_admins(): void
    {
        $real = $this->admin();
        $this->artisan('pso:demo', ['--domain' => 'example.com']);
        $demo = $this->demoAdmin();

        $this->actingAs($demo)->delete($this->adminPath("/users/{$real->id}"))->assertSessionHasErrors('user');
        $this->actingAs($demo)->post($this->adminPath("/users/{$real->id}/toggle"))->assertSessionHasErrors('user');
        $this->actingAs($demo)->post($this->adminPath("/users/{$real->id}/link"))->assertSessionHasErrors('user');
        $this->actingAs($demo)->put($this->adminPath("/users/{$real->id}"), [
            'name' => 'Hacked', 'email' => $real->email, 'password' => 'StrongPass123', 'password_confirmation' => 'StrongPass123', 'role' => 'admin', 'is_active' => '1',
        ])->assertSessionHasErrors('user');

        $fresh = $real->fresh();
        $this->assertTrue($fresh->is_active);
        $this->assertNotSame('Hacked', $fresh->name);
        $this->assertSame($real->access_slug, $fresh->access_slug);

        $this->actingAs($demo)->delete($this->adminPath('/demo-accounts'))->assertForbidden();
        $this->assertSame(2, User::where('is_demo', true)->count());
    }

    public function test_real_admin_sees_notice_and_removes_only_demo_accounts(): void
    {
        $real = $this->admin();
        $staff = $this->userWith('closer');
        $this->artisan('pso:demo', ['--domain' => 'example.com']);

        $this->actingAs($real)->get($this->adminPath())->assertOk()->assertSee('Remove demo accounts');
        $this->actingAs($real)->get($this->adminPath('/users?filter=demo'))->assertOk()->assertSee('demo.user@example.com')->assertDontSee($staff->email);

        $this->actingAs($real)->delete($this->adminPath('/demo-accounts'))->assertRedirect($this->adminPath());

        $this->assertSame(0, User::where('is_demo', true)->count());
        $this->assertNotNull($real->fresh());
        $this->assertNotNull($staff->fresh());
        $this->assertDatabaseHas('audit_logs', ['action' => 'demo.removed']);
        $this->actingAs($real)->get($this->adminPath())->assertDontSee('Remove demo accounts');
    }

    public function test_reset_data_puts_calculators_and_branding_back_to_original(): void
    {
        $real = $this->admin();
        $this->artisan('pso:demo', ['--domain' => 'example.com']);
        $calc = $this->calc('closer');
        $calc->config = array_replace($calc->config, ['rate' => 999]);
        $calc->is_active = false;
        $calc->save();
        Setting::putBranding(array_replace(Setting::BRANDING_DEFAULTS, ['brand_name' => 'Client Test']));

        $this->actingAs($real)->delete($this->adminPath('/demo-accounts'), ['reset_data' => '1'])->assertSessionHasNoErrors();

        $calc->refresh();
        $this->assertSame(Definitions::defaults('closer'), $calc->config);
        $this->assertTrue($calc->is_active);
        $this->assertSame('PSO', Setting::branding()['brand_name']);
        $this->assertDatabaseHas('calculator_versions', ['calculator_id' => $calc->id, 'note' => 'Reset to original values after demo testing']);
    }

    public function test_remove_command_needs_a_real_admin_first(): void
    {
        $this->artisan('pso:demo', ['--domain' => 'example.com']);
        $this->artisan('pso:demo-remove', ['--force' => true])->assertFailed();
        $this->assertSame(2, User::where('is_demo', true)->count());

        $this->artisan('pso:admin', ['email' => 'owner@example.com', '--name' => 'Owner'])
            ->expectsOutputToContain('Live admin created')->assertSuccessful();
        $this->artisan('pso:demo-remove', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, User::where('is_demo', true)->count());
        $owner = User::where('email', 'owner@example.com')->first();
        $this->assertTrue($owner->isAdmin() && $owner->is_active && ! $owner->is_demo);
    }
}
