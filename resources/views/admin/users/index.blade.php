@extends('layouts.admin')
@section('title', 'Users & logins')

@section('content')
<x-page-head title="Users & logins" :crumbs="['Users' => null]" subtitle="Create logins, copy private links and control who can open which calculator.">
  <a class="btn btn-primary d-inline-flex align-items-center gap-1" href="{{ route('admin.users.create') }}"><i class="ti ti-user-plus"></i>Add user</a>
</x-page-head>

<div class="card">
  <div class="card-header">
    <div class="filter-chips" role="tablist" aria-label="Filter users">
      @foreach (array_filter(['all' => 'All', 'users' => 'Users', 'admins' => 'Admins', 'disabled' => 'Disabled', 'demo' => ($counts['demo'] || $filter === 'demo') ? 'Demo' : null]) as $key => $label)
        <a href="{{ route('admin.users.index', array_filter(['filter' => $key === 'all' ? null : $key, 'q' => $q ?: null])) }}" class="{{ $filter === $key ? 'active' : '' }}" @if($filter === $key) aria-current="true" @endif>{{ $label }}<span class="count">{{ $counts[$key] }}</span></a>
      @endforeach
    </div>
    <form method="GET" class="d-flex gap-2" role="search">
      @if ($filter !== 'all')<input type="hidden" name="filter" value="{{ $filter }}">@endif
      <div class="input-group input-group-sm">
        <span class="input-group-text"><i class="ti ti-search"></i></span>
        <input id="q" name="q" value="{{ $q }}" class="form-control" placeholder="Search name or email" aria-label="Search users">
      </div>
    </form>
  </div>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Name</th><th>Role</th><th>Calculators</th><th>Status</th><th>Last sign-in</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
        @forelse ($users as $user)
          <tr>
            <td>
              <div class="d-flex align-items-center gap-2">
                <span class="avatar {{ $user->avatarTone() }}">{{ $user->initials() }}</span>
                <div class="min-w-0">
                  <a href="{{ route('admin.users.edit', $user) }}" class="fw-semibold text-decoration-none" style="color:var(--ink)">{{ $user->name }}</a>
                  @if ($user->is_demo)<span class="badge-soft warning ms-1" title="Test account: removed with the demo accounts"><i class="ti ti-flask"></i>Demo</span>@endif
                  <div class="small text-body-secondary">{{ $user->email }}</div>
                </div>
              </div>
            </td>
            <td><span class="badge-soft {{ $user->isAdmin() ? 'purple' : 'info' }}"><i class="ti {{ $user->isAdmin() ? 'ti-shield-check' : 'ti-eye' }}"></i>{{ $user->isAdmin() ? 'Admin' : 'User (view only)' }}</span></td>
            <td class="small">{{ $user->isAdmin() ? 'All calculators' : ($user->calculators->pluck('title')->map(fn ($t) => str_replace(' Earnings Calculator', '', $t))->join(', ') ?: '—') }}</td>
            <td><span class="badge-soft {{ $user->is_active ? 'success' : 'danger' }}"><i class="ti ti-point-filled"></i>{{ $user->is_active ? 'Active' : 'Disabled' }}</span></td>
            <td class="small text-nowrap">{{ $user->last_login_at?->diffForHumans() ?? 'Never' }}</td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-light" data-copy="{{ $user->accessUrl() }}" title="Copy private link"><i class="ti ti-link"></i> Copy link</button>
              <a class="btn btn-sm btn-soft" href="{{ route('admin.users.edit', $user) }}">Edit</a>
              <div class="dropdown d-inline-block">
                <button class="btn btn-sm btn-light btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions for {{ $user->name }}"><i class="ti ti-dots-vertical"></i></button>
                <ul class="dropdown-menu dropdown-menu-end">
                  <li><a class="dropdown-item" href="{{ route('admin.users.edit', $user) }}#password-card"><i class="ti ti-key"></i>Reset password</a></li>
                  <li><a class="dropdown-item" href="{{ route('admin.records.index', ['all' => 1, 'user' => $user->id]) }}"><i class="ti ti-report-money"></i>Monthly records</a></li>
                  @if ($user->id !== auth()->id())
                    <li><form method="POST" action="{{ route('admin.users.toggle', $user) }}">@csrf
                      <button class="dropdown-item" type="submit"><i class="ti {{ $user->is_active ? 'ti-user-off' : 'ti-user-check' }}"></i>{{ $user->is_active ? 'Disable' : 'Enable' }}</button></form></li>
                  @endif
                </ul>
              </div>
            </td>
          </tr>
        @empty
          <tr><td colspan="6"><div class="empty-state"><i class="ti ti-users"></i>No users match this view.<div class="mt-2"><a class="btn btn-sm btn-primary" href="{{ route('admin.users.create') }}">Add user</a></div></div></td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @if ($users->hasPages())<div class="card-body border-top">{{ $users->links('pagination::bootstrap-5') }}</div>@endif
</div>
@endsection
