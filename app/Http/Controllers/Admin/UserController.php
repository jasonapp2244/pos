<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Calculator;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $filter = in_array($request->query('filter'), ['admins', 'users', 'disabled', 'demo'], true) ? $request->query('filter') : 'all';

        $users = User::with('calculators')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")))
            ->when($filter === 'admins', fn ($query) => $query->where('role', User::ROLE_ADMIN))
            ->when($filter === 'users', fn ($query) => $query->where('role', User::ROLE_USER))
            ->when($filter === 'disabled', fn ($query) => $query->where('is_active', false))
            ->when($filter === 'demo', fn ($query) => $query->where('is_demo', true))
            ->orderBy('role')->orderBy('name')
            ->paginate(20)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'q' => $q,
            'filter' => $filter,
            'counts' => [
                'all' => User::count(),
                'admins' => User::where('role', User::ROLE_ADMIN)->count(),
                'users' => User::where('role', User::ROLE_USER)->count(),
                'disabled' => User::where('is_active', false)->count(),
                'demo' => User::where('is_demo', true)->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.users.form', ['user' => new User, 'calculators' => Calculator::orderBy('id')->get(), 'designations' => $this->designationOptions()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);

        $user = new User;
        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'designation_key' => $data['designation_key'] ?? null,
        ]);
        $user->role = $data['role'];
        $user->is_active = $request->boolean('is_active');
        // Anything a demo admin creates is test data and goes away with the demo accounts.
        $user->is_demo = (bool) $request->user()->is_demo;
        $user->save();
        $user->calculators()->sync($data['calculators'] ?? []);

        AuditLog::record('user.created', $user->email, ['role' => $user->role]);

        return redirect()->route('admin.users.edit', $user)
            ->with('status', 'User created. Share the login details below.')
            ->with('credentials', $this->credentials($user, $data['password'], 'created'));
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', ['user' => $user->load('calculators'), 'calculators' => Calculator::orderBy('id')->get(), 'designations' => $this->designationOptions()]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->guardRealAccount($request, $user);
        $data = $this->validated($request, $user);
        $active = $request->boolean('is_active');

        $this->guardAdminChange($request, $user, $data['role'], $active);

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'designation_key' => $data['designation_key'] ?? null,
        ]);
        $passwordChanged = ! empty($data['password']);
        if ($passwordChanged) {
            $user->password = $data['password'];
        }
        $roleChanged = $user->role !== $data['role'];
        $user->role = $data['role'];
        $deactivated = $user->is_active && ! $active;
        $user->is_active = $active;
        $user->save();
        $user->calculators()->sync($data['calculators'] ?? []);

        if (($passwordChanged || $roleChanged || $deactivated) && $user->id !== $request->user()->id) {
            $this->endSessions($user);
        }

        AuditLog::record('user.updated', $user->email, array_filter([
            'password_reset' => $passwordChanged ?: null,
            'role' => $roleChanged ? $user->role : null,
            'active' => $active,
        ], fn ($v) => $v !== null));

        $redirect = redirect()->route('admin.users.edit', $user)->with('status', 'User saved.');

        return $passwordChanged
            ? $redirect->with('credentials', $this->credentials($user, $data['password'], 'reset'))
            : $redirect;
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        $this->guardRealAccount($request, $user);
        $this->guardAdminChange($request, $user, $user->role, ! $user->is_active);
        $user->is_active = ! $user->is_active;
        $user->save();
        if (! $user->is_active) {
            $this->endSessions($user);
        }
        AuditLog::record($user->is_active ? 'user.activated' : 'user.deactivated', $user->email);

        return back()->with('status', $user->is_active ? 'User activated.' : 'User deactivated and signed out.');
    }

    public function regenerateLink(Request $request, User $user): RedirectResponse
    {
        $this->guardRealAccount($request, $user);
        $user->regenerateAccessSlug();
        AuditLog::record('user.link_regenerated', $user->email);

        return back()->with('status', 'New private link created. The old link no longer works.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->guardRealAccount($request, $user);
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['user' => 'You cannot delete your own account.']);
        }
        if ($user->isAdmin() && $user->is_active && User::activeAdmins()->count() <= 1) {
            return back()->withErrors(['user' => 'You cannot delete the last active admin.']);
        }
        $email = $user->email;
        $this->endSessions($user);
        $user->delete();
        AuditLog::record('user.deleted', $email);

        return redirect()->route('admin.users.index')->with('status', 'User deleted.');
    }

    /**
     * One-time login details for the admin to hand over. Flashed to the (encrypted)
     * session only, never stored: the password cannot be shown again later.
     */
    private function credentials(User $user, string $password, string $reason): array
    {
        return [
            'reason' => $reason,
            'name' => $user->name,
            'email' => $user->email,
            'password' => $password,
            'link' => $user->accessUrl(),
            'login' => route('login'),
        ];
    }

    private function validated(Request $request, ?User $user): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(10)->letters()->numbers()],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_USER])],
            'is_active' => ['nullable', 'boolean'],
            'designation_key' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'calculators' => ['nullable', 'array'],
            'calculators.*' => ['integer', Rule::exists('calculators', 'id')],
        ]);
    }

    /** Admins cannot lock themselves out, and the last active admin cannot be removed. */
    private function guardAdminChange(Request $request, User $user, string $newRole, bool $newActive): void
    {
        $self = $user->id === $request->user()->id;
        if ($self && ($newRole !== User::ROLE_ADMIN || ! $newActive)) {
            abort(redirect()->back()->withErrors(['user' => 'You cannot remove your own admin access or disable your own account.']));
        }
        $losesAdmin = $user->isAdmin() && $user->is_active && ($newRole !== User::ROLE_ADMIN || ! $newActive);
        if ($losesAdmin && User::activeAdmins()->count() <= 1) {
            abort(redirect()->back()->withErrors(['user' => 'At least one active admin is required.']));
        }
    }

    /** A demo admin can test everything, but cannot change or remove the real admin accounts. */
    private function guardRealAccount(Request $request, User $user): void
    {
        if ($request->user()->is_demo && $user->isAdmin() && ! $user->is_demo) {
            abort(redirect()->back()->withErrors(['user' => 'Demo accounts cannot change the real admin accounts.']));
        }
    }

    private function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
        $user->forceFill(['remember_token' => null])->save();
    }

    /** Designation keys from every calculator, for the "default designation" picker. */
    private function designationOptions(): array
    {
        $options = [];
        foreach (Calculator::orderBy('id')->get() as $calc) {
            foreach ($calc->config['designations'] ?? [] as $d) {
                $options[$d['key']] = $d['name'].' ('.$calc->title.')';
            }
        }

        return $options;
    }
}
