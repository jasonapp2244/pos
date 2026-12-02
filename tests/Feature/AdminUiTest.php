<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCalculators();
    }

    public function test_credentials_card_is_shown_once_after_creating_a_user(): void
    {
        $admin = $this->admin();
        $res = $this->actingAs($admin)->followingRedirects()->post($this->adminPath('/users'), [
            'name' => 'Jordan Miller', 'email' => 'jordan.miller@example.com',
            'password' => 'StrongPass123', 'password_confirmation' => 'StrongPass123',
            'role' => 'user', 'is_active' => '1', 'calculators' => [$this->calc('leadgen')->id],
        ]);
        $user = User::where('email', 'jordan.miller@example.com')->firstOrFail();

        $res->assertOk()
            ->assertSee('Login details ready to share')
            ->assertSee('StrongPass123')
            ->assertSee($user->accessUrl())
            ->assertSee('https://wa.me/?text=', false);

        // The password is never stored readable and the card does not come back.
        $this->assertNotSame('StrongPass123', $user->password);
        $this->actingAs($admin)->get($this->adminPath("/users/{$user->id}/edit"))
            ->assertOk()->assertDontSee('StrongPass123')->assertDontSee('Login details ready to share');
    }

    public function test_credentials_card_after_password_reset_but_not_after_plain_edit(): void
    {
        $admin = $this->admin();
        $user = $this->userWith('leadgen');
        $base = ['name' => $user->name, 'email' => $user->email, 'role' => 'user', 'is_active' => '1', 'calculators' => [$this->calc('leadgen')->id]];

        $this->actingAs($admin)->followingRedirects()->put($this->adminPath("/users/{$user->id}"), $base)
            ->assertOk()->assertDontSee('ready to share');

        $this->actingAs($admin)->followingRedirects()->put($this->adminPath("/users/{$user->id}"), $base + ['password' => 'ResetPass456', 'password_confirmation' => 'ResetPass456'])
            ->assertOk()->assertSee('New password ready to share')->assertSee('ResetPass456');
    }

    public function test_demo_logins_only_show_in_local_with_the_flag(): void
    {
        config(['portal.show_demo_logins' => true, 'portal.admin_email' => 'boss@example.com', 'portal.admin_password' => 'AdminPass123',
            'portal.demo_user_email' => 'viewer@example.com', 'portal.demo_user_password' => 'ViewerPass123']);

        // Test environment (not local): hidden even with the flag on.
        $this->get('/login')->assertOk()->assertDontSee('Demo accounts')->assertDontSee('AdminPass123');

        $this->app['env'] = 'production';
        $this->get('/login')->assertDontSee('Demo accounts');

        $this->app['env'] = 'local';
        $this->get('/login')->assertSee('Demo accounts')->assertSee('viewer@example.com');

        config(['portal.show_demo_logins' => false]);
        $this->get('/login')->assertDontSee('Demo accounts');
    }

    public function test_dashboard_shows_kpis_and_sign_in_series(): void
    {
        $admin = $this->admin();
        $user = $this->userWith('leadgen');
        foreach ([0, 0, 3] as $daysAgo) {
            $log = AuditLog::create(['user_id' => $user->id, 'action' => 'login', 'subject' => $user->email]);
            $log->created_at = now()->subDays($daysAgo);
            $log->save();
        }

        $this->actingAs($admin)->get($this->adminPath())
            ->assertOk()
            ->assertSee('Sign-ins, last 14 days')
            ->assertSee('3 total')
            ->assertSee(now()->format('d M').': 2 sign-ins')
            ->assertSee('Quick actions')
            ->assertSee($user->name);
    }

    public function test_user_list_filters(): void
    {
        $admin = $this->admin();
        $active = $this->userWith('leadgen');
        $off = User::factory()->inactive()->create(['name' => 'Disabled Person']);

        $this->actingAs($admin)->get($this->adminPath('/users?filter=disabled'))
            ->assertOk()->assertSee('Disabled Person')->assertDontSee($active->email);
        $this->actingAs($admin)->get($this->adminPath('/users?filter=admins'))
            ->assertOk()->assertSee($admin->email)->assertDontSee($off->email);
        $this->actingAs($admin)->get($this->adminPath('/users?q='.urlencode($active->email)))
            ->assertOk()->assertSee($active->email)->assertDontSee($off->email);
    }

    public function test_audit_log_filters_by_action_person_and_date(): void
    {
        $admin = $this->admin();
        $user = $this->userWith('leadgen');
        AuditLog::create(['user_id' => $user->id, 'action' => 'login', 'subject' => 'login-subject']);
        AuditLog::create(['user_id' => $admin->id, 'action' => 'branding.updated', 'subject' => 'branding-subject']);

        $this->actingAs($admin)->get($this->adminPath('/audit-log?action=login'))
            ->assertOk()->assertSee('login-subject')->assertDontSee('branding-subject');
        $this->actingAs($admin)->get($this->adminPath('/audit-log?user='.$admin->id))
            ->assertOk()->assertSee('branding-subject')->assertDontSee('login-subject');
        $this->actingAs($admin)->get($this->adminPath('/audit-log?from='.now()->addDay()->toDateString()))
            ->assertOk()->assertSee('Nothing matches these filters');
        $this->actingAs($admin)->get($this->adminPath('/audit-log?from=not-a-date'))->assertSessionHasErrors('from');
    }

    public function test_user_portal_has_toolbar_and_no_admin_controls(): void
    {
        $user = $this->userWith('leadgen', 'closer');
        $this->actingAs($user)->get("/c/{$user->access_slug}")
            ->assertOk()->assertSee('which calculator do you need today?', false)->assertSee('Open calculator');
        $this->actingAs($user)->get("/c/{$user->access_slug}/closer")
            ->assertOk()->assertSee('id="tool-reset"', false)->assertSee('id="m-total"', false)
            ->assertDontSee('Admin panel')->assertDontSee(config('portal.admin_path'));
    }
}
