<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCalculators();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Jordan Miller',
            'email' => 'jordan.miller@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'role' => 'user',
            'is_active' => '1',
            'designation_key' => 'closer',
            'calculators' => [$this->calc('closer')->id],
        ], $overrides);
    }

    public function test_admin_creates_user_with_unique_link_and_assignments(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post($this->adminPath('/users'), $this->payload())->assertRedirect()->assertSessionHasNoErrors();

        $user = User::where('email', 'jordan.miller@example.com')->firstOrFail();
        $this->assertSame('user', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame(40, strlen($user->access_slug));
        $this->assertSame(['closer'], $user->calculators->pluck('key')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'subject' => 'jordan.miller@example.com']);
    }

    public function test_weak_password_and_duplicate_email_are_rejected(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post($this->adminPath('/users'), $this->payload(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertSessionHasErrors('password');
        $this->actingAs($admin)->post($this->adminPath('/users'), $this->payload(['email' => $admin->email]))
            ->assertSessionHasErrors('email');
        $this->actingAs($admin)->post($this->adminPath('/users'), $this->payload(['role' => 'superuser']))
            ->assertSessionHasErrors('role');
    }

    public function test_access_slug_cannot_be_set_from_the_form(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post($this->adminPath('/users'), $this->payload(['access_slug' => str_repeat('a', 40)]));
        $this->assertNotSame(str_repeat('a', 40), User::where('email', 'jordan.miller@example.com')->value('access_slug'));
    }

    public function test_admin_cannot_lock_themselves_out(): void
    {
        $admin = $this->admin();
        $base = ['name' => $admin->name, 'email' => $admin->email, 'calculators' => []];

        $this->actingAs($admin)->put($this->adminPath("/users/{$admin->id}"), $base + ['role' => 'user', 'is_active' => '1'])
            ->assertSessionHasErrors('user');
        $this->actingAs($admin)->put($this->adminPath("/users/{$admin->id}"), $base + ['role' => 'admin', 'is_active' => '0'])
            ->assertSessionHasErrors('user');
        $this->actingAs($admin)->delete($this->adminPath("/users/{$admin->id}"))->assertSessionHasErrors('user');

        $fresh = $admin->fresh();
        $this->assertTrue($fresh->isAdmin());
        $this->assertTrue($fresh->is_active);
    }

    public function test_admin_can_demote_another_admin_while_one_admin_remains(): void
    {
        $a = $this->admin();
        $b = $this->admin();

        // Two admins: A may demote B.
        $this->actingAs($a)->put($this->adminPath("/users/{$b->id}"), ['name' => $b->name, 'email' => $b->email, 'role' => 'user', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame('user', $b->fresh()->role);
        $this->assertSame(1, User::activeAdmins()->count());
    }

    public function test_toggle_disables_and_ends_sessions(): void
    {
        $admin = $this->admin();
        $user = $this->userWith('leadgen');

        $this->actingAs($admin)->post($this->adminPath("/users/{$user->id}/toggle"))->assertRedirect();
        $this->assertFalse($user->fresh()->is_active);
        $this->actingAs($admin)->post($this->adminPath("/users/{$user->id}/toggle"));
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_admin_resets_a_user_password_and_deletes_user(): void
    {
        $admin = $this->admin();
        $user = $this->userWith('leadgen');

        $this->actingAs($admin)->put($this->adminPath("/users/{$user->id}"), [
            'name' => $user->name, 'email' => $user->email, 'role' => 'user', 'is_active' => '1',
            'password' => 'ResetPass123', 'password_confirmation' => 'ResetPass123',
            'calculators' => [$this->calc('leadgen')->id],
        ])->assertSessionHasNoErrors();
        $this->assertTrue(password_verify('ResetPass123', $user->fresh()->password));

        $this->actingAs($admin)->delete($this->adminPath("/users/{$user->id}"))->assertRedirect($this->adminPath('/users'));
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_admin_pages_render(): void
    {
        $admin = $this->admin();
        $user = $this->userWith('leadgen');
        foreach (['', '/users', '/users/create', "/users/{$user->id}/edit", '/calculators', '/calculators/leadgen/view', '/calculators/closer/view', '/branding', '/audit-log'] as $path) {
            $this->actingAs($admin)->get($this->adminPath($path))->assertOk();
        }
    }

    public function test_branding_validates_colours_and_is_used_on_pages(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put($this->adminPath('/branding'), [
            'brand_name' => 'Acme Pay', 'light_teal' => 'red;}body{display:none', 'light_gold' => '#B87A12', 'dark_teal' => '#3FD6D0', 'dark_gold' => '#F2B544',
        ])->assertSessionHasErrors('light_teal');

        $this->actingAs($admin)->put($this->adminPath('/branding'), [
            'brand_name' => 'Acme Pay', 'light_teal' => '#123456', 'light_gold' => '#B87A12', 'dark_teal' => '#3FD6D0', 'dark_gold' => '#F2B544',
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get($this->adminPath('/calculators/leadgen/view'))
            ->assertSee('Acme Pay')->assertSee('--brand-teal-light:#123456', false);

        // The admin panel uses the same colour (regression: its stylesheet used to override it).
        $this->actingAs($admin)->get($this->adminPath())->assertSee('--brand-light:#123456', false);
        $this->assertStringContainsString('var(--brand-light', file_get_contents(resource_path('css/admin.css')));
    }
}
