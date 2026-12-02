@php($brand = \App\Models\Setting::branding())
@php($user = auth()->user())
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
<title>Change password · {{ $brand['brand_name'] }}</title>
@vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body>
<main class="auth-form" style="min-height:100vh">
  <div class="auth-card">
    <a class="small d-inline-flex align-items-center gap-1 mb-3 text-decoration-none" href="{{ $user->isAdmin() ? route('admin.dashboard') : $user->accessUrl() }}"><i class="ti ti-arrow-left"></i>Back to {{ $user->isAdmin() ? 'admin panel' : 'my calculators' }}</a>
    <div class="card"><div class="card-body p-4">
      <div class="d-flex align-items-center gap-3 mb-4">
        <span class="avatar lg {{ $user->avatarTone() }}">{{ $user->initials() }}</span>
        <div><h1 class="h5 mb-0">Change your password</h1><div class="small text-body-secondary">{{ $user->email }}</div></div>
      </div>
      @if (session('status'))<div class="alert alert-success d-flex gap-2 py-2 small" role="status" data-status><i class="ti ti-circle-check fs-5"></i>{{ session('status') }}</div>@endif
      <form method="POST" action="{{ route('account.password.update') }}" novalidate>
        @csrf @method('PUT')
        <div class="mb-3">
          <label for="current_password" class="form-label">Current password</label>
          <div class="input-group">
            <input id="current_password" type="password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" required autocomplete="current-password">
            <button class="btn btn-light pass-toggle" type="button" data-toggle-password="#current_password" aria-label="Show password"><i class="ti ti-eye"></i></button>
            @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>
        </div>
        <div class="mb-3">
          <div class="d-flex justify-content-between align-items-center">
            <label for="password" class="form-label">New password</label>
            <button type="button" class="btn btn-link btn-sm p-0" data-generate-password="#password" data-confirm-target="#password_confirmation"><i class="ti ti-wand"></i> Suggest one</button>
          </div>
          <div class="input-group">
            <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" required autocomplete="new-password" data-strength="#pw-strength">
            <button class="btn btn-light pass-toggle" type="button" data-toggle-password="#password" aria-label="Show password"><i class="ti ti-eye"></i></button>
            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
          </div>
          <div id="pw-strength" class="form-text">At least 10 characters, with letters and numbers.</div>
        </div>
        <div class="mb-4">
          <label for="password_confirmation" class="form-label">Repeat new password</label>
          <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" required autocomplete="new-password">
        </div>
        <button type="submit" class="btn btn-primary w-100 d-inline-flex justify-content-center align-items-center gap-1"><i class="ti ti-device-floppy"></i>Change password</button>
        <p class="small text-body-secondary mt-3 mb-0"><i class="ti ti-info-circle"></i> Other devices signed in to your account are signed out after the change.</p>
      </form>
    </div></div>
  </div>
</main>
</body>
</html>
