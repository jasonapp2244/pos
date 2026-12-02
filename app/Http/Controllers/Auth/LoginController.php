<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View
    {
        return view('auth.login', ['demoLogins' => $this->demoLogins()]);
    }

    /** One-click logins for local testing. Never available outside APP_ENV=local. */
    private function demoLogins(): array
    {
        if (! app()->isLocal() || ! config('portal.show_demo_logins')) {
            return [];
        }

        return array_values(array_filter([
            ['label' => 'Admin', 'icon' => 'ti-shield-check', 'email' => config('portal.admin_email'), 'password' => config('portal.admin_password')],
            ['label' => 'User (view only)', 'icon' => 'ti-eye', 'email' => config('portal.demo_user_email'), 'password' => config('portal.demo_user_password')],
        ], fn ($d) => $d['email'] && $d['password']));
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $throttleKey = Str::transliterate(Str::lower($credentials['email']).'|'.$request->ip());
        $max = (int) config('portal.login_attempts_per_minute', 5);
        if (RateLimiter::tooManyAttempts($throttleKey, $max)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            AuditLog::record('login.throttled', $credentials['email']);
            throw ValidationException::withMessages([
                'email' => "Too many attempts. Try again in {$seconds} seconds.",
            ]);
        }

        // Inactive accounts are rejected with the same message as a wrong password.
        $ok = Auth::attempt([...$credentials, 'is_active' => true], $request->boolean('remember'));
        if (! $ok) {
            RateLimiter::hit($throttleKey, 60);
            AuditLog::record('login.failed', $credentials['email']);
            throw ValidationException::withMessages([
                'email' => 'These details do not match an active account.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::user();
        $user->forceFill(['last_login_at' => now()])->save();
        AuditLog::record('login', $user->email, [], $user);

        $fallback = $user->isAdmin() ? route('admin.dashboard') : $user->accessUrl();

        return redirect()->intended($fallback);
    }

    public function logout(Request $request): RedirectResponse
    {
        AuditLog::record('logout', $request->user()?->email);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
