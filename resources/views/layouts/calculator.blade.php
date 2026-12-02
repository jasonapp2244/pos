@php($brand = \App\Models\Setting::branding())
@php($me = auth()->user())
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
<title>{{ $pageTitle }} · {{ $brand['brand_name'] }}</title>
@vite(['resources/js/calculator.js'])
</head>
<body>
<header class="app-top">
  <div class="top-inner">
    <a class="top-brand" href="{{ $me->accessUrl() }}">
      <span class="top-mark"><i class="ti ti-calculator"></i></span>
      <span class="top-name">{{ $brand['brand_name'] }}<small>Earnings portal</small></span>
    </a>
    @isset($navCalculators)
      @if ($navCalculators->count() > 1)
        <nav class="calc-tabs" aria-label="Calculators">
          @foreach ($navCalculators as $nav)
            <a href="{{ route('portal.calculator', [$me->access_slug, $nav->key]) }}" @if(isset($calculator) && $calculator->key === $nav->key) aria-current="page" @endif>
              <i class="ti {{ $nav->key === 'closer' ? 'ti-briefcase' : 'ti-target-arrow' }}"></i>{{ str_replace(' Earnings Calculator', '', $nav->title) }}
            </a>
          @endforeach
        </nav>
      @endif
    @endisset
    <div class="top-actions">
      <button type="button" class="top-btn" data-theme-toggle aria-label="Switch theme" title="Theme"><i class="ti ti-sun-moon"></i></button>
      <details class="user-menu">
        <summary aria-label="Account menu"><span class="top-avatar">{{ $me->initials() }}</span><span class="user-name">{{ $me->name }}</span><i class="ti ti-chevron-down"></i></summary>
        <div class="menu">
          <div class="menu-head"><strong>{{ $me->name }}</strong><span>{{ $me->email }}</span></div>
          <a href="{{ $me->accessUrl() }}"><i class="ti ti-layout-grid"></i>My calculators</a>
          @if ($me->isAdmin())<a href="{{ route('admin.dashboard') }}"><i class="ti ti-shield-check"></i>Admin panel</a>@endif
          <a href="{{ route('account.password') }}"><i class="ti ti-key"></i>Change password</a>
          <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit"><i class="ti ti-logout"></i>Log out</button></form>
        </div>
      </details>
    </div>
  </div>
</header>
<div class="wrap">
  @yield('content')
</div>
</body>
</html>
