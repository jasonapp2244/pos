@php($brand = \App\Models\Setting::branding())
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
<title>Sign in · {{ $brand['brand_name'] }}</title>
@vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body>
<div class="auth-wrap">
  <aside class="auth-art">
    <div class="art-inner">
      <div class="d-flex align-items-center gap-2 mb-4"><span class="brand-mark" style="background:rgba(255,255,255,.2)"><i class="ti ti-calculator"></i></span><span class="fw-bold fs-5">{{ $brand['brand_name'] }}</span></div>
      <h1>Know exactly what you earn, before payday.</h1>
      <p class="opacity-75 mb-4">Enter your funded deals and see your commission, payment dates and growth path in one place.</p>
      <div class="art-card">
        <div class="art-row"><span class="opacity-75">Lease commission</span><strong>PKR 208,000</strong></div>
        <div class="art-row"><span class="opacity-75">Retention bonus</span><strong>PKR 40,000</strong></div>
        <div class="art-row border-top border-light border-opacity-25 pt-2 mt-1"><span>Example total</span><strong class="fs-5">PKR 248,000</strong></div>
      </div>
    </div>
  </aside>

  <main class="auth-form">
    <div class="auth-card">
      <div class="text-center mb-4">
        <span class="brand-mark mb-3" style="width:48px;height:48px;font-size:1.5rem"><i class="ti ti-calculator"></i></span>
        <h2 class="mb-1">Sign in</h2>
        <p class="text-body-secondary mb-0">Use the email and password your admin gave you.</p>
      </div>

      <div class="card"><div class="card-body p-4">
        @if ($errors->any())
          <div class="alert alert-danger d-flex gap-2 py-2 small" role="alert"><i class="ti ti-alert-circle fs-5"></i><span>{{ $errors->first() }}</span></div>
        @endif
        <form method="POST" action="{{ route('login.attempt') }}" novalidate>
          @csrf
          <div class="mb-3">
            <label for="email" class="form-label">Email address</label>
            <div class="input-group">
              <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control border-end-0 @error('email') is-invalid @enderror" required autofocus autocomplete="username" placeholder="name@company.com">
              <span class="input-group-text"><i class="ti ti-mail"></i></span>
            </div>
          </div>
          <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <div class="input-group">
              <input id="password" type="password" name="password" class="form-control border-end-0 @error('password') is-invalid @enderror" required autocomplete="current-password" placeholder="Your password">
              <button class="input-group-text pass-toggle" type="button" data-toggle-password="#password" aria-label="Show password"><i class="ti ti-eye-off"></i></button>
            </div>
          </div>
          <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="form-check m-0">
              <input class="form-check-input" type="checkbox" name="remember" value="1" id="remember">
              <label class="form-check-label" for="remember">Keep me signed in</label>
            </div>
            <span class="small text-body-secondary">Forgot it? Ask your admin.</span>
          </div>
          <button type="submit" class="btn btn-primary w-100 py-2 d-inline-flex justify-content-center align-items-center gap-1"><i class="ti ti-login"></i>Sign in</button>
        </form>

        @if ($demoLogins)
          <div class="demo-box mt-4" data-demo-logins>
            <div class="small fw-semibold mb-2" style="color:var(--ink)"><i class="ti ti-flask text-brand"></i> Demo accounts (local testing only)</div>
            @foreach ($demoLogins as $d)
              <div class="d-flex align-items-center justify-content-between gap-2 py-1 @unless($loop->last) border-bottom @endunless">
                <div class="small min-w-0"><div class="fw-semibold"><i class="ti {{ $d['icon'] }}"></i> {{ $d['label'] }}</div><div class="text-body-secondary text-truncate">{{ $d['email'] }}</div></div>
                <button type="button" class="btn btn-sm btn-soft text-nowrap" data-fill-login data-email="{{ $d['email'] }}" data-password="{{ $d['password'] }}">Use this</button>
              </div>
            @endforeach
          </div>
        @endif
      </div></div>
      <p class="text-center small text-body-secondary mt-3 mb-0"><i class="ti ti-lock"></i> Private portal. Access is by invitation only.</p>
    </div>
  </main>
</div>
</body>
</html>
