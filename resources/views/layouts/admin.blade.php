@php($brand = \App\Models\Setting::branding())
@php($me = auth()->user())
<!doctype html>
<html lang="en">
<head>
@include('partials.head')
<title>@yield('title', 'Admin') · {{ $brand['brand_name'] }} admin</title>
@vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body>
<aside class="app-sidebar" id="sidebar" aria-label="Main navigation">
  <a class="brand" href="{{ route('admin.dashboard') }}">
    <span class="brand-mark"><i class="ti ti-calculator"></i></span>
    <span class="brand-name">{{ $brand['brand_name'] }}<small>Earnings admin</small></span>
  </a>
  <nav class="side-nav">
    <div class="side-label">Main</div>
    <a class="side-link @if(request()->routeIs('admin.dashboard')) active @endif" href="{{ route('admin.dashboard') }}"><i class="ti ti-layout-dashboard"></i>Dashboard</a>
    <div class="side-label">Manage</div>
    <a class="side-link @if(request()->routeIs('admin.users.*')) active @endif" href="{{ route('admin.users.index') }}"><i class="ti ti-users"></i>Users &amp; logins</a>
    <a class="side-link @if(request()->routeIs('admin.records.*')) active @endif" href="{{ route('admin.records.index') }}"><i class="ti ti-report-money"></i>Monthly records</a>
    <a class="side-link @if(request()->routeIs('admin.calculators.*')) active @endif" href="{{ route('admin.calculators.index') }}"><i class="ti ti-calculator"></i>Calculators</a>
    <div class="side-label">Settings</div>
    <a class="side-link @if(request()->routeIs('admin.branding.*')) active @endif" href="{{ route('admin.branding.edit') }}"><i class="ti ti-palette"></i>Branding</a>
    <a class="side-link @if(request()->routeIs('admin.audit.*')) active @endif" href="{{ route('admin.audit.index') }}"><i class="ti ti-history"></i>Audit log</a>
    <div class="side-label">Portal</div>
    <a class="side-link" href="{{ $me->accessUrl() }}" target="_blank" rel="noopener"><i class="ti ti-external-link"></i>Open user portal</a>
    <a class="side-link @if(request()->routeIs('account.*')) active @endif" href="{{ route('account.password') }}"><i class="ti ti-key"></i>My password</a>
  </nav>
  <div class="side-foot">
    <div class="side-profile">
      <span class="avatar sm">{{ $me->initials() }}</span>
      <div class="small lh-sm text-truncate"><div class="fw-semibold text-truncate" style="color:var(--ink)">{{ $me->name }}</div><div class="text-body-secondary text-truncate">Administrator</div></div>
    </div>
  </div>
</aside>
<div class="sidebar-backdrop" data-sidebar-close></div>

<header class="app-header">
  <div class="d-flex align-items-center gap-2">
    <button class="btn btn-light btn-icon d-lg-none" type="button" data-sidebar-toggle aria-label="Open menu"><i class="ti ti-menu-2"></i></button>
    <span class="fw-semibold d-none d-sm-inline" style="color:var(--ink)">@yield('title', 'Admin')</span>
  </div>
  <div class="d-flex align-items-center gap-2">
    <a class="btn btn-light btn-sm d-none d-md-inline-flex align-items-center gap-1" href="{{ route('admin.users.create') }}"><i class="ti ti-user-plus"></i>New user</a>
    <button class="btn btn-light btn-icon" type="button" data-theme-toggle aria-label="Switch theme" title="Theme: auto"><i class="ti ti-sun-moon"></i></button>
    <div class="dropdown">
      <button class="btn btn-light d-flex align-items-center gap-2 py-1 ps-1 pe-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
        <span class="avatar sm">{{ $me->initials() }}</span>
        <span class="d-none d-md-inline small fw-semibold">{{ $me->name }}</span><i class="ti ti-chevron-down small"></i>
      </button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li class="px-3 py-2 small text-body-secondary">{{ $me->email }}</li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="{{ route('account.password') }}"><i class="ti ti-key"></i>Change password</a></li>
        <li><a class="dropdown-item" href="{{ $me->accessUrl() }}" target="_blank" rel="noopener"><i class="ti ti-external-link"></i>Open user portal</a></li>
        <li><hr class="dropdown-divider"></li>
        <li><form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item text-danger" type="submit"><i class="ti ti-logout"></i>Log out</button></form></li>
      </ul>
    </div>
  </div>
</header>

<main class="app-main">
  @if ($errors->any())
    <div class="alert alert-danger d-flex gap-2" role="alert">
      <i class="ti ti-alert-triangle fs-5"></i>
      <div><strong>Please fix the following:</strong>
        <ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
      </div>
    </div>
  @endif
  @yield('content')
</main>

<div class="toast-stack">
  @if (session('status'))
    <div class="toast align-items-center text-bg-dark" role="status" aria-live="polite" data-autoshow>
      <div class="d-flex">
        <div class="toast-body d-flex align-items-center gap-2"><i class="ti ti-circle-check text-success fs-5"></i><span data-status>{{ session('status') }}</span></div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
  @endif
</div>
</body>
</html>
