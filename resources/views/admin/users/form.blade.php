@extends('layouts.admin')
@section('title', $user->exists ? 'Edit user' : 'Add user')

@php($assigned = array_map('intval', (array) old('calculators', $user->exists ? $user->calculators->pluck('id')->all() : $calculators->pluck('id')->all())))

@section('content')
<x-page-head :title="$user->exists ? $user->name : 'Add user'" :crumbs="['Users' => route('admin.users.index'), ($user->exists ? 'Edit' : 'Add') => null]"
  :subtitle="$user->exists ? 'Change details, reset the password or manage access.' : 'Create a login. You will get the details to share right after saving.'">
  <a href="{{ route('admin.users.index') }}" class="btn btn-light d-inline-flex align-items-center gap-1"><i class="ti ti-arrow-left"></i>All users</a>
</x-page-head>

@if (session('credentials'))
  @include('admin.partials.credentials-card', ['c' => session('credentials')])
@endif

<div class="row g-3">
  <div class="col-xl-8">
    <form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" novalidate>
      @csrf
      @if ($user->exists) @method('PUT') @endif

      <div class="card mb-3">
        <div class="card-header"><h2 class="card-title"><i class="ti ti-user text-brand"></i>Profile</h2></div>
        <div class="card-body row g-3">
          <div class="col-md-6">
            <label for="name" class="form-label">Full name</label>
            <input id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $user->name) }}" maxlength="120" required placeholder="e.g. Jordan Miller">
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>
          <div class="col-md-6">
            <label for="email" class="form-label">Email (used to sign in)</label>
            <div class="input-group">
              <span class="input-group-text"><i class="ti ti-mail"></i></span>
              <input id="email" type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user->email) }}" maxlength="190" required placeholder="name@company.com">
              @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
          </div>
          <div class="col-md-6">
            <label for="role" class="form-label">Role</label>
            <select id="role" name="role" class="form-select @error('role') is-invalid @enderror">
              <option value="user" @selected(old('role', $user->role ?? 'user') === 'user')>User: view and use calculators only</option>
              <option value="admin" @selected(old('role', $user->role) === 'admin')>Admin: can change everything</option>
            </select>
          </div>
          <div class="col-md-6">
            <label for="designation_key" class="form-label">Default designation</label>
            <select id="designation_key" name="designation_key" class="form-select @error('designation_key') is-invalid @enderror">
              <option value="">None</option>
              @foreach ($designations as $key => $label)
                <option value="{{ $key }}" @selected(old('designation_key', $user->designation_key) === $key)>{{ $label }}</option>
              @endforeach
            </select>
            <div class="form-text">Pre-selected when the calculator opens without the example.</div>
          </div>
        </div>
      </div>

      <div class="card mb-3" id="password-card">
        <div class="card-header">
          <h2 class="card-title"><i class="ti ti-key text-brand"></i>{{ $user->exists ? 'Reset password' : 'Password' }}</h2>
          <button type="button" class="btn btn-sm btn-soft d-inline-flex align-items-center gap-1" data-generate-password="#password" data-confirm-target="#password_confirmation"><i class="ti ti-wand"></i>Generate strong password</button>
        </div>
        <div class="card-body row g-3">
          <div class="col-md-6">
            <label for="password" class="form-label">{{ $user->exists ? 'New password' : 'Password' }}</label>
            <div class="input-group">
              <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" @unless($user->exists) required @endunless data-strength="#pw-strength" placeholder="{{ $user->exists ? 'Leave blank to keep the current one' : 'At least 10 characters' }}">
              <button class="btn btn-light pass-toggle" type="button" data-toggle-password="#password" aria-label="Show password"><i class="ti ti-eye"></i></button>
              @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="form-text" id="pw-strength">At least 10 characters with letters and numbers.</div>
          </div>
          <div class="col-md-6">
            <label for="password_confirmation" class="form-label">Repeat password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password">
          </div>
          @if ($user->exists)
            <div class="col-12"><div class="small text-body-secondary"><i class="ti ti-info-circle"></i> Saving a new password signs {{ $user->name }} out on every device. You'll get the new details to share.</div></div>
          @endif
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-header"><h2 class="card-title"><i class="ti ti-calculator text-brand"></i>Calculator access</h2></div>
        <div class="card-body">
          <div class="row g-2">
            @foreach ($calculators as $calc)
              <div class="col-md-6">
                <label class="choice" for="calc-{{ $calc->id }}">
                  <input class="form-check-input" type="checkbox" name="calculators[]" value="{{ $calc->id }}" id="calc-{{ $calc->id }}" @checked(in_array($calc->id, $assigned, true))>
                  <span><span class="fw-semibold d-block" style="color:var(--ink)">{{ $calc->title }}</span>
                  <span class="small text-body-secondary">{{ $calc->config['eyebrow'] ?? '' }}@unless($calc->is_active) · <span class="text-danger">switched off</span>@endunless</span></span>
                </label>
              </div>
            @endforeach
          </div>
          <div class="form-text mt-2">Admins can always open every calculator.</div>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
          <div>
            <input type="hidden" name="is_active" value="0">
            <div class="form-check form-switch m-0">
              <input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="is_active" @checked(old('is_active', $user->exists ? $user->is_active : true))>
              <label class="form-check-label fw-semibold" for="is_active" style="color:var(--ink)">Account active</label>
            </div>
            <div class="small text-body-secondary">When off, the person can't sign in and is signed out right away.</div>
          </div>
          <button class="btn btn-primary px-4 d-inline-flex align-items-center gap-1" type="submit"><i class="ti ti-device-floppy"></i>{{ $user->exists ? 'Save user' : 'Create user' }}</button>
        </div>
      </div>
    </form>
  </div>

  <div class="col-xl-4">
    @if ($user->exists)
      <div class="card mb-3">
        <div class="card-body text-center">
          <span class="avatar lg {{ $user->avatarTone() }} mb-2">{{ $user->initials() }}</span>
          <div class="fw-semibold" style="color:var(--ink)">{{ $user->name }}</div>
          <div class="small text-body-secondary mb-2">{{ $user->email }}</div>
          <span class="badge-soft {{ $user->isAdmin() ? 'purple' : 'info' }}">{{ $user->isAdmin() ? 'Admin' : 'User (view only)' }}</span>
          <span class="badge-soft {{ $user->is_active ? 'success' : 'danger' }}">{{ $user->is_active ? 'Active' : 'Disabled' }}</span>
          <div class="stat-line mt-3"><span>Last sign-in</span><strong>{{ $user->last_login_at?->diffForHumans() ?? 'Never' }}</strong></div>
          <div class="stat-line"><span>Created</span><strong>{{ $user->created_at?->format('d M Y') }}</strong></div>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-header"><h2 class="card-title"><i class="ti ti-link text-brand"></i>Private link</h2></div>
        <div class="card-body">
          <p class="small text-body-secondary">Only works for {{ $user->name }} after they sign in, so a forwarded link is useless to anyone else.</p>
          <div class="input-group input-group-sm mb-2">
            <input class="form-control font-monospace" value="{{ $user->accessUrl() }}" readonly aria-label="Private link">
            <button type="button" class="btn btn-light" data-copy="{{ $user->accessUrl() }}" aria-label="Copy private link"><i class="ti ti-copy"></i></button>
          </div>
          <form method="POST" action="{{ route('admin.users.link', $user) }}" data-confirm="Create a new link? The current link stops working immediately.">@csrf
            <button class="btn btn-sm btn-light d-inline-flex align-items-center gap-1" type="submit"><i class="ti ti-refresh"></i>Create new link</button>
          </form>
        </div>
      </div>

      @if ($user->id !== auth()->id())
        <div class="card border-danger-subtle">
          <div class="card-header"><h2 class="card-title text-danger"><i class="ti ti-alert-triangle"></i>Danger zone</h2></div>
          <div class="card-body">
            <p class="small text-body-secondary">Deleting removes the account and signs it out. This cannot be undone. To block access for now, switch the account off instead.</p>
            <form method="POST" action="{{ route('admin.users.destroy', $user) }}" data-confirm="Delete {{ $user->name }} permanently?">@csrf @method('DELETE')
              <button class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1" type="submit"><i class="ti ti-trash"></i>Delete user</button>
            </form>
          </div>
        </div>
      @endif
    @else
      <div class="card">
        <div class="card-header"><h2 class="card-title"><i class="ti ti-info-circle text-brand"></i>How it works</h2></div>
        <div class="card-body small">
          <ol class="ps-3 mb-0 d-grid gap-2">
            <li>Enter the name and email, then click <strong>Generate strong password</strong>.</li>
            <li>Choose which calculators they can open.</li>
            <li>Click <strong>Create user</strong>. You get a card with the private link, email and password.</li>
            <li>Use <strong>Copy all</strong>, <strong>WhatsApp</strong> or <strong>Email</strong> to send it.</li>
          </ol>
        </div>
      </div>
    @endif
  </div>
</div>
@endsection
