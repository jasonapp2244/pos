@extends('layouts.admin')
@section('title', 'Dashboard')

@section('content')
<x-page-head title="Welcome back, {{ strtok(auth()->user()->name, ' ') }}" :crumbs="['Dashboard' => null]" subtitle="Here is what is happening in your earnings portal.">
  <a href="{{ route('admin.users.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-1"><i class="ti ti-user-plus"></i>Add user</a>
  <a href="{{ route('admin.calculators.index') }}" class="btn btn-light d-inline-flex align-items-center gap-1"><i class="ti ti-adjustments"></i>Edit calculators</a>
</x-page-head>

@if ($demoCount)
  <div class="card mb-3 border-warning-subtle" data-demo-notice>
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
      <span class="kpi-icon warning"><i class="ti ti-flask"></i></span>
      <div class="flex-grow-1 min-w-0">
        <div class="fw-semibold">Demo mode: {{ $demoCount }} test {{ \Illuminate\Support\Str::plural('account', $demoCount) }} active</div>
        @if (auth()->user()->is_demo)
          <div class="small text-body-secondary">You are signed in with a demo account. Everything you create while testing is removed together with the demo accounts.</div>
        @else
          <div class="small text-body-secondary">When client testing is finished, remove the demo accounts and every user they created. Real accounts are not touched.</div>
        @endif
      </div>
      @unless (auth()->user()->is_demo)
        <form method="POST" action="{{ route('admin.demo.destroy') }}" class="d-flex flex-wrap align-items-center gap-2" data-confirm="Delete all demo accounts now? This cannot be undone.">
          @csrf @method('DELETE')
          <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" name="reset_data" value="1" id="demo-reset-data">
            <label class="form-check-label small" for="demo-reset-data">Also reset calculators &amp; branding to the original values</label>
          </div>
          <button type="submit" class="btn btn-danger btn-sm d-inline-flex align-items-center gap-1"><i class="ti ti-trash"></i>Remove demo accounts</button>
        </form>
      @endunless
    </div>
  </div>
@endif

<div class="row g-3 mb-3">
  @foreach ($kpis as $k)
    <div class="col-sm-6 col-xl-3">
      <div class="card h-100"><div class="card-body kpi">
        <span class="kpi-icon {{ $k['tone'] }}"><i class="ti {{ $k['icon'] }}"></i></span>
        <div class="min-w-0">
          <div class="kpi-label">{{ $k['label'] }}</div>
          <div class="kpi-value">{{ $k['value'] }}</div>
          <div class="kpi-note">{{ $k['note'] }}</div>
        </div>
      </div></div>
    </div>
  @endforeach
</div>

<div class="row g-3 mb-3">
  <div class="col-xl-8">
    <div class="card h-100">
      <div class="card-header">
        <h2 class="card-title"><i class="ti ti-chart-bar text-brand"></i>Sign-ins, last 14 days</h2>
        <span class="badge-soft brand">{{ array_sum(array_column($signins, 'count')) }} total</span>
      </div>
      <div class="card-body">
        <div class="bars" role="img" aria-label="Sign-ins per day for the last 14 days">
          @foreach ($signins as $d)
            <div class="bar" title="{{ $d['label'] }}: {{ $d['count'] }} sign-ins">
              <span class="bar-num">{{ $d['count'] ?: '' }}</span>
              <span class="bar-fill {{ $d['count'] ? '' : 'zero' }}" style="height: {{ max(2, $d['pct']) }}%"></span>
              <small>{{ $d['short'] }}</small>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="card h-100">
      <div class="card-header"><h2 class="card-title"><i class="ti ti-bolt text-brand"></i>Quick actions</h2></div>
      <div class="card-body d-grid gap-2">
        <a href="{{ route('admin.users.create') }}" class="btn btn-soft text-start d-flex align-items-center gap-2"><i class="ti ti-user-plus fs-5"></i>Create a login for a staff member</a>
        <a href="{{ route('admin.records.index') }}" class="btn btn-light text-start d-flex align-items-center gap-2"><i class="ti ti-report-money fs-5 text-brand"></i>Last month’s saved earnings</a>
        @foreach ($calculators as $calc)
          <a href="{{ route('admin.calculators.edit', $calc) }}" class="btn btn-light text-start d-flex align-items-center gap-2"><i class="ti ti-adjustments fs-5 text-brand"></i>Edit {{ $calc->title }}</a>
        @endforeach
        <a href="{{ route('admin.branding.edit') }}" class="btn btn-light text-start d-flex align-items-center gap-2"><i class="ti ti-palette fs-5 text-brand"></i>Change colours &amp; name</a>
        <div class="stat-line mt-2"><span>Admins</span><strong>{{ $admins }}</strong></div>
        <div class="stat-line"><span>Users who never signed in</span><strong>{{ $neverSignedIn }}</strong></div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-xl-4">
    <div class="card h-100">
      <div class="card-header"><h2 class="card-title"><i class="ti ti-calculator text-brand"></i>Calculators</h2><a href="{{ route('admin.calculators.index') }}" class="small">Manage</a></div>
      <div class="card-body">
        @foreach ($calculators as $calc)
          <div class="d-flex align-items-start gap-3 @unless($loop->last) pb-3 mb-3 border-bottom @endunless calc-card">
            <span class="calc-icon"><i class="ti {{ $calc->key === 'closer' ? 'ti-briefcase' : 'ti-target-arrow' }}"></i></span>
            <div class="flex-grow-1 min-w-0">
              <div class="d-flex justify-content-between gap-2">
                <a href="{{ route('admin.calculators.edit', $calc) }}" class="fw-semibold text-decoration-none" style="color:var(--ink)">{{ $calc->title }}</a>
                <span class="badge-soft {{ $calc->is_active ? 'success' : 'dark' }}">{{ $calc->is_active ? 'Live' : 'Off' }}</span>
              </div>
              <div class="small text-body-secondary">{{ $calc->users_count }} users · updated {{ $calc->updated_at?->diffForHumans() }}@if($calc->editor) by {{ $calc->editor->name }}@endif</div>
              <div class="mt-2 d-flex gap-2">
                <a class="btn btn-sm btn-light" href="{{ route('admin.calculators.show', $calc) }}" target="_blank" rel="noopener"><i class="ti ti-eye"></i> Open</a>
                <a class="btn btn-sm btn-soft" href="{{ route('admin.calculators.edit', $calc) }}"><i class="ti ti-edit"></i> Edit</a>
              </div>
            </div>
          </div>
        @endforeach
      </div>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="card h-100">
      <div class="card-header"><h2 class="card-title"><i class="ti ti-users text-brand"></i>Newest users</h2><a href="{{ route('admin.users.index') }}" class="small">View all</a></div>
      <div class="card-body">
        @forelse ($newest as $u)
          <div class="d-flex align-items-center gap-2 @unless($loop->last) pb-2 mb-2 border-bottom @endunless">
            <span class="avatar sm {{ $u->avatarTone() }}">{{ $u->initials() }}</span>
            <div class="flex-grow-1 min-w-0">
              <a href="{{ route('admin.users.edit', $u) }}" class="fw-semibold text-decoration-none d-block text-truncate" style="color:var(--ink)">{{ $u->name }}</a>
              <div class="small text-body-secondary text-truncate">{{ $u->last_login_at ? 'Last seen '.$u->last_login_at->diffForHumans() : 'Never signed in' }}</div>
            </div>
            <span class="badge-soft {{ $u->is_active ? 'success' : 'dark' }}">{{ $u->is_active ? 'Active' : 'Disabled' }}</span>
          </div>
        @empty
          <div class="empty-state"><i class="ti ti-user-plus"></i>No users yet.<div class="mt-2"><a class="btn btn-sm btn-primary" href="{{ route('admin.users.create') }}">Create the first one</a></div></div>
        @endforelse
      </div>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="card h-100">
      <div class="card-header"><h2 class="card-title"><i class="ti ti-activity text-brand"></i>Recent activity</h2><a href="{{ route('admin.audit.index') }}" class="small">Audit log</a></div>
      <div class="card-body pt-2">
        @include('admin.partials.timeline', ['logs' => $recent])
      </div>
    </div>
  </div>
</div>
@endsection
