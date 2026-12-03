@extends('layouts.admin')
@section('title', 'Monthly records')

@section('content')
@php($query = request()->except('page'))
<x-page-head title="Monthly records" :crumbs="['Monthly records' => null]" subtitle="Every month your team saved from the calculators. Figures are worked out by the server from what they entered.">
  <a class="btn btn-light d-inline-flex align-items-center gap-1" href="{{ route('admin.records.export', ['format' => 'xlsx'] + $query) }}"><i class="ti ti-file-spreadsheet text-success"></i>Excel</a>
  <a class="btn btn-light d-inline-flex align-items-center gap-1" href="{{ route('admin.records.export', ['format' => 'pdf'] + $query) }}"><i class="ti ti-file-type-pdf text-danger"></i>PDF</a>
</x-page-head>

<div class="card mb-3">
  <div class="card-header flex-wrap gap-2">
    <div class="filter-chips" aria-label="Period">
      @foreach ($chips as $chip)
        <a href="{{ $chip['url'] }}" class="{{ $chip['active'] ? 'active' : '' }}" @if($chip['active']) aria-current="true" @endif>{{ $chip['label'] }}</a>
      @endforeach
    </div>
    <span class="badge-soft brand" data-period><i class="ti ti-calendar"></i>{{ $period }}</span>
  </div>
  <div class="card-body">
    <form method="GET" class="row g-2 align-items-end" data-records-filter>
      <div class="col-6 col-md-3 col-xl-2"><label for="from" class="form-label small">From month</label><input type="month" id="from" name="from" value="{{ $filters['from'] }}" class="form-control form-control-sm"></div>
      <div class="col-6 col-md-3 col-xl-2"><label for="to" class="form-label small">To month</label><input type="month" id="to" name="to" value="{{ $filters['to'] }}" class="form-control form-control-sm"></div>
      <div class="col-6 col-md-3 col-xl-2">
        <label for="calculator" class="form-label small">Calculator</label>
        <select id="calculator" name="calculator" class="form-select form-select-sm">
          <option value="">Both</option>
          @foreach ($calculators as $c)<option value="{{ $c->key }}" @selected($filters['calculator'] === $c->key)>{{ str_replace(' Earnings Calculator', '', $c->title) }}</option>@endforeach
        </select>
      </div>
      <div class="col-6 col-md-3 col-xl-2">
        <label for="user" class="form-label small">Person</label>
        <select id="user" name="user" class="form-select form-select-sm">
          <option value="">Everyone</option>
          @foreach ($people as $p)<option value="{{ $p->id }}" @selected($filters['user'] === $p->id)>{{ $p->name }}</option>@endforeach
        </select>
      </div>
      <div class="col-6 col-md-3 col-xl-1">
        <label for="growth" class="form-label small">Growth</label>
        <select id="growth" name="growth" class="form-select form-select-sm">
          <option value="">Any</option>
          @foreach (['up' => 'Move up', 'stay' => 'Stay', 'down' => 'Below / down'] as $k => $l)<option value="{{ $k }}" @selected($filters['growth'] === $k)>{{ $l }}</option>@endforeach
        </select>
      </div>
      <div class="col-6 col-md-5 col-xl-2"><label for="q" class="form-label small">Search</label><input id="q" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="Name or email"></div>
      <div class="col-md-4 col-xl-1 d-flex gap-2">
        <button class="btn btn-sm btn-primary flex-grow-1" type="submit"><i class="ti ti-filter"></i> Show</button>
        <a class="btn btn-sm btn-light" href="{{ route('admin.records.index') }}" title="Back to last month"><i class="ti ti-x"></i></a>
      </div>
    </form>
  </div>
</div>

<div class="row g-3 mb-3">
  @php($kpis = [
    ['label' => 'Saved months', 'value' => number_format($totals->records), 'note' => $period, 'icon' => 'ti-device-floppy', 'tone' => 'brand'],
    ['label' => 'People who saved', 'value' => number_format($totals->people), 'note' => $missing->isNotEmpty() ? $missing->count().' not saved yet' : ($filters['from'] === $filters['to'] && ! $filters['all'] ? 'Everyone with access saved' : 'In this period'), 'icon' => 'ti-users', 'tone' => 'info'],
    ['label' => 'Total earnings', 'value' => \App\Models\MonthlyRecord::format((int) $totals->total, $currency), 'note' => 'Sum of every saved total', 'icon' => 'ti-cash', 'tone' => 'success'],
    ['label' => 'Top earner', 'value' => $top ? \App\Models\MonthlyRecord::format((int) $top->total, $currency) : '—', 'note' => $top?->user_name ?? 'Nobody saved yet', 'icon' => 'ti-trophy', 'tone' => 'warning'],
  ])
  @foreach ($kpis as $k)
    <div class="col-sm-6 col-xl-3">
      <div class="card h-100"><div class="card-body kpi" data-kpi="{{ \Illuminate\Support\Str::slug($k['label']) }}">
        <span class="kpi-icon {{ $k['tone'] }}"><i class="ti {{ $k['icon'] }}"></i></span>
        <div class="min-w-0">
          <div class="kpi-label">{{ $k['label'] }}</div>
          <div class="kpi-value text-truncate">{{ $k['value'] }}</div>
          <div class="kpi-note text-truncate">{{ $k['note'] }}</div>
        </div>
      </div></div>
    </div>
  @endforeach
</div>

@if ($missing->isNotEmpty())
  <div class="card mb-3 border-warning-subtle" data-missing>
    <div class="card-header">
      <h2 class="card-title"><i class="ti ti-alert-circle text-warning"></i>Not saved yet for {{ $period }}</h2>
      <span class="badge-soft warning">{{ $missing->count() }} {{ \Illuminate\Support\Str::plural('person', $missing->count()) }}</span>
    </div>
    <div class="card-body">
      <div class="d-flex flex-wrap gap-2">
        @foreach ($missing as $m)
          <a href="{{ route('admin.users.edit', $m['user']) }}" class="missing-chip" title="{{ $m['user']->email }}">
            <span class="avatar sm {{ $m['user']->avatarTone() }}">{{ $m['user']->initials() }}</span>
            <span><span class="d-block fw-semibold" style="color:var(--ink)">{{ $m['user']->name }}</span><small class="text-body-secondary">{{ $m['calculators'] }}</small></span>
          </a>
        @endforeach
      </div>
    </div>
  </div>
@endif

<div class="card">
  <div class="table-responsive">
    <table class="table align-middle mb-0" data-records-table>
      <thead><tr><th>Month</th><th>Person</th><th>Calculator</th><th class="d-none d-lg-table-cell">Designation</th><th class="text-end">Volume</th><th class="text-end d-none d-xxl-table-cell">1st payment</th><th class="text-end d-none d-xxl-table-cell">2nd payment</th><th class="text-end">Total</th><th>Growth</th><th>Saved</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
        @forelse ($records as $r)
          <tr>
            <td class="text-nowrap fw-semibold" style="color:var(--ink)">{{ $r->label() }}</td>
            <td>
              <div class="d-flex align-items-center gap-2">
                @if ($r->user)
                  <span class="avatar sm {{ $r->user->avatarTone() }}">{{ $r->user->initials() }}</span>
                @else
                  <span class="avatar sm" title="User deleted"><i class="ti ti-user-x"></i></span>
                @endif
                <div class="min-w-0">
                  <a href="{{ route('admin.records.index', ['all' => 1, 'user' => $r->user_id] + ($r->user_id ? [] : ['q' => $r->user_email])) }}" class="fw-semibold text-decoration-none" style="color:var(--ink)" title="All months of this person">{{ $r->user_name }}</a>
                  @if (! $r->user_id)<span class="badge-soft danger ms-1">Deleted user</span>@elseif ($r->is_demo)<span class="badge-soft warning ms-1"><i class="ti ti-flask"></i>Demo</span>@endif
                  <div class="small text-body-secondary text-truncate">{{ $r->user_email }}</div>
                </div>
              </div>
            </td>
            <td class="small">{{ str_replace(' Earnings Calculator', '', $r->calculator?->title ?? '') }}</td>
            <td class="small d-none d-lg-table-cell">{{ $r->designation_name }}</td>
            <td class="text-end small text-nowrap">{{ $r->volumeText() }}</td>
            <td class="text-end small text-nowrap d-none d-xxl-table-cell">{{ $r->money('first_payment') }}</td>
            <td class="text-end small text-nowrap d-none d-xxl-table-cell">{{ $r->money('second_payment') }}</td>
            <td class="text-end text-nowrap fw-semibold" style="color:var(--ink)" data-total>{{ $r->money('total') }}</td>
            <td><span class="badge-soft {{ $r->growthTone() }}">{{ $r->results['growth_label'] ?? '' }}</span></td>
            <td class="small text-nowrap">
              <div>{{ $r->updated_at?->format('d M Y') }}</div>
              <div class="text-body-secondary">{{ $r->updated_at?->format('H:i') }}@if ($r->wasEdited()) · <span title="Saved {{ $r->save_count }} times; first on {{ $r->created_at?->format('d M Y H:i') }}">edited</span>@endif</div>
            </td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-soft" href="{{ route('admin.records.show', $r) }}">View</a>
              <a class="btn btn-sm btn-light btn-icon" href="{{ route('admin.records.pdf', $r) }}" title="Download PDF" aria-label="Download PDF of {{ $r->user_name }}, {{ $r->label() }}"><i class="ti ti-file-type-pdf"></i></a>
            </td>
          </tr>
        @empty
          <tr><td colspan="11"><div class="empty-state"><i class="ti ti-file-search"></i>No saved months for {{ $period }}.<div class="small mt-1">Staff save a month with <strong>Save this month</strong> on their calculator page.</div></div></td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @if ($records->hasPages())<div class="card-body border-top">{{ $records->links('pagination::bootstrap-5') }}</div>@endif
</div>
@endsection
