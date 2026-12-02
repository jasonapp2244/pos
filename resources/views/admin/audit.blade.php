@extends('layouts.admin')
@section('title', 'Audit log')

@section('content')
<x-page-head title="Audit log" :crumbs="['Audit log' => null]" subtitle="Every sign-in, user change and calculator change, with who did it and when." />

<div class="card">
  <div class="card-header">
    <form method="GET" class="row g-2 align-items-end w-100">
      <div class="col-sm-6 col-lg-3">
        <label for="action" class="form-label small">Action</label>
        <select id="action" name="action" class="form-select form-select-sm">
          <option value="">All actions</option>
          @foreach ($actions as $a)<option value="{{ $a }}" @selected($a === ($filters['action'] ?? null))>{{ \App\Models\AuditLog::ACTIONS[$a][0] ?? $a }}</option>@endforeach
        </select>
      </div>
      <div class="col-sm-6 col-lg-3">
        <label for="user" class="form-label small">Person</label>
        <select id="user" name="user" class="form-select form-select-sm">
          <option value="">Everyone</option>
          @foreach ($people as $p)<option value="{{ $p->id }}" @selected((int) ($filters['user'] ?? 0) === $p->id)>{{ $p->name }}</option>@endforeach
        </select>
      </div>
      <div class="col-6 col-lg-2"><label for="from" class="form-label small">From</label><input type="date" id="from" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control form-control-sm"></div>
      <div class="col-6 col-lg-2"><label for="to" class="form-label small">To</label><input type="date" id="to" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control form-control-sm"></div>
      <div class="col-lg-2 d-flex gap-2">
        <button class="btn btn-sm btn-primary flex-grow-1" type="submit"><i class="ti ti-filter"></i> Filter</button>
        <a class="btn btn-sm btn-light" href="{{ route('admin.audit.index') }}" title="Clear filters"><i class="ti ti-x"></i></a>
      </div>
    </form>
  </div>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>When</th><th>Who</th><th>What</th><th>Subject</th><th>Details</th><th>IP</th></tr></thead>
      <tbody>
        @forelse ($logs as $log)
          @php([$label, $icon, $tone] = $log->presentation())
          <tr>
            <td class="small text-nowrap"><div style="color:var(--ink)">{{ $log->created_at?->format('d M Y') }}</div><div class="text-body-secondary">{{ $log->created_at?->format('H:i') }} · {{ $log->created_at?->diffForHumans() }}</div></td>
            <td class="small">
              @if ($log->user)
                <div class="d-flex align-items-center gap-2"><span class="avatar sm {{ $log->user->avatarTone() }}">{{ $log->user->initials() }}</span>{{ $log->user->name }}</div>
              @else
                <span class="text-body-secondary">—</span>
              @endif
            </td>
            <td><span class="badge-soft {{ $tone }}"><i class="ti {{ $icon }}"></i>{{ $label }}</span></td>
            <td class="small text-break">{{ $log->subject }}</td>
            <td class="small text-break">
              @foreach (($log->meta ?? []) as $k => $v)
                <div><span class="text-body-secondary">{{ str_replace('_', ' ', $k) }}:</span> {{ is_array($v) ? \Illuminate\Support\Str::limit(implode(', ', array_map('strval', $v)), 140) : (is_bool($v) ? ($v ? 'yes' : 'no') : $v) }}</div>
              @endforeach
            </td>
            <td class="small text-nowrap text-body-secondary">{{ $log->ip_address }}</td>
          </tr>
        @empty
          <tr><td colspan="6"><div class="empty-state"><i class="ti ti-history"></i>Nothing matches these filters.</div></td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @if ($logs->hasPages())<div class="card-body border-top">{{ $logs->links('pagination::bootstrap-5') }}</div>@endif
</div>
@endsection
