<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCalculators();
    }

    public function test_guest_is_sent_to_login_from_portal_pages(): void
    {
        $user = $this->userWith('leadgen');

        $this->get('/')->assertRedirect('/login');
        $this->get("/c/{$user->access_slug}")->assertRedirect('/login');
        $this->get("/c/{$user->access_slug}/leadgen")->assertRedirect('/login');
        $this->get('/account/password')->assertRedirect('/login');
    }

    public function test_admin_area_is_hidden_from_guests_and_users(): void
    {
        $this->get($this->adminPath())->assertNotFound();
        $this->get($this->adminPath('/users'))->assertNotFound();

        $user = $this->userWith('leadgen');
        $this->actingAs($user)->get($this->adminPath())->assertNotFound();
        $this->actingAs($user)->get($this->adminPath('/calculators/leadgen'))->assertNotFound();
        $this->actingAs($user)->put($this->adminPath('/calculators/leadgen'), $this->editorPayload($this->calc('leadgen')))->assertNotFound();
        $this->actingAs($user)->post($this->adminPath('/users'), ['name' => 'x'])->assertNotFound();
    }

    public function test_public_signup_reset_and_health_routes_do_not_exist(): void
    {
        $this->get('/register')->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
        $this->get('/up')->assertNotFound();
    }

    public function test_user_sees_only_their_own_slug(): void
    {
        $a = $this->userWith('leadgen');
        $b = $this->userWith('leadgen');

        $this->actingAs($a)->get("/c/{$a->access_slug}/leadgen")->assertOk();
        $this->actingAs($a)->get("/c/{$b->access_slug}/leadgen")->assertNotFound();
        $this->actingAs($a)->get("/c/{$b->access_slug}")->assertNotFound();
    }

    public function test_unassigned_or_disabled_calculator_is_not_found(): void
    {
        $user = $this->userWith('leadgen');

        $this->actingAs($user)->get("/c/{$user->access_slug}/closer")->assertNotFound();
        $this->actingAs($user)->get("/c/{$user->access_slug}/nope")->assertNotFound();

        $calc = $this->calc('leadgen');
        $calc->is_active = false;
        $calc->save();
        $this->actingAs($user)->get("/c/{$user->access_slug}/leadgen")->assertNotFound();
    }

    public function test_single_calculator_user_lands_directly_on_it_and_gets_config(): void
    {
        $user = $this->userWith('closer');

        $this->actingAs($user)->get("/c/{$user->access_slug}")
            ->assertRedirect("/c/{$user->access_slug}/closer");

        $this->actingAs($user)->get("/c/{$user->access_slug}/closer")
            ->assertOk()
            ->assertSee('id="calc-config"', false)
            ->assertSee('Assistant Manager Sales')
            ->assertDontSee('Admin panel');
    }

    public function test_login_redirects_to_private_link_and_rejects_inactive_accounts(): void
    {
        $user = $this->userWith('leadgen');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect($user->accessUrl());
        $this->assertNotNull($user->fresh()->last_login_at);

        Auth::logout();
        $off = User::factory()->inactive()->create();
        $this->post('/login', ['email' => $off->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_user_is_signed_out_on_next_request(): void
    {
        $user = $this->userWith('leadgen');
        $this->actingAs($user)->get("/c/{$user->access_slug}/leadgen")->assertOk();

        $user->is_active = false;
        $user->save();

        $this->actingAs($user->fresh())->get("/c/{$user->access_slug}/leadgen")->assertRedirect('/login');
    }

    public function test_login_is_throttled_after_repeated_failures(): void
    {
        $user = $this->userWith('leadgen');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many attempts', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_regenerating_the_link_kills_the_old_one(): void
    {
        $user = $this->userWith('leadgen');
        $old = $user->access_slug;
        $admin = $this->admin();

        $this->actingAs($admin)->post($this->adminPath("/users/{$user->id}/link"))->assertRedirect();
        $new = $user->fresh()->access_slug;

        $this->assertNotSame($old, $new);
        $this->assertSame(40, strlen($new));
        $this->actingAs($user->fresh())->get("/c/{$old}/leadgen")->assertNotFound();
        $this->actingAs($user->fresh())->get("/c/{$new}/leadgen")->assertOk();
    }

    public function test_privacy_and_security_headers_are_sent(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertSee('noindex, nofollow', false);

        $csp = $this->get('/login')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
    }

    public function test_user_can_change_own_password_only_with_current_password(): void
    {
        $user = $this->userWith('leadgen');

        $this->actingAs($user)->put('/account/password', [
            'current_password' => 'nope', 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123',
        ])->assertSessionHasErrors('current_password');

        $this->actingAs($user)->put('/account/password', [
            'current_password' => 'password', 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123',
            'role' => 'admin',
        ])->assertSessionHasNoErrors();

        $this->assertSame('user', $user->fresh()->role);
        $this->assertTrue(password_verify('NewPassword123', $user->fresh()->password));
    }
}
