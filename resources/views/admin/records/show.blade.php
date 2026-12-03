@extends('layouts.admin')
@section('title', $record->user_name.' · '.$record->label())

@section('content')
@php($x = $record->results)
@php($in = $record->inputs)
@php($isCloser = ($x['volume_unit'] ?? '') === 'USD')
@php($pastCount = count($in['past'] ?? []))
<x-page-head :title="$record->user_name.' · '.$record->label()" :crumbs="['Monthly records' => route('admin.records.index', ['from' => $record->month, 'to' => $record->month]), $record->label() => null]" :subtitle="($record->calculator?->title ?? '').' · '.$record->designation_name">
  <a class="btn btn-light d-inline-flex align-items-center gap-1" href="{{ route('admin.records.pdf', $record) }}"><i class="ti ti-file-type-pdf text-danger"></i>PDF</a>
  <a class="btn btn-light d-inline-flex align-items-center gap-1" href="{{ route('admin.records.index', ['all' => 1] + ($record->user_id ? ['user' => $record->user_id] : ['q' => $record->user_email])) }}"><i class="ti ti-list-details"></i>All months of {{ \Illuminate\Support\Str::before($record->user_name, ' ') ?: $record->user_name }}</a>
</x-page-head>

<div class="row g-3">
  <div class="col-xl-5">
    <div class="card h-100 record-figures">
      <div class="card-header"><h2 class="card-title"><i class="ti ti-wallet text-brand"></i>Earnings</h2><span class="badge-soft {{ $record->growthTone() }}">{{ $x['growth_label'] ?? '' }}</span></div>
      <div class="card-body">
        <div class="kpi-value mb-1" data-total>{{ $record->money('total') }}</div>
        <p class="small text-body-secondary">
          @if ($isCloser)
            {{ '$'.number_format($x['lease_usd'] ?? 0, 2) }} funded lease against a {{ '$'.number_format($x['target'] ?? 0) }} target → {{ $x['tier_label'] ?? '' }}, {{ $x['tier_rate'] ?? '' }}.
          @else
            {{ number_format($x['volume'] ?? 0) }} APL against a {{ number_format($x['target'] ?? 0) }} APL target → {{ $x['tier_label'] ?? '' }}, {{ $record->results['currency'] ?? 'PKR' }} {{ $x['tier_rate'] ?? '' }}. {{ '$'.number_format($x['lease_usd'] ?? 0, 2) }} funded lease.
          @endif
        </p>
        <div class="stat-line"><span>Lease commission{{ ($x['clawback'] ?? 0) ? ' (after clawback)' : '' }}</span><strong>{{ $record->money('lease_commission') }}</strong></div>
        @if ($x['clawback'] ?? 0)<div class="stat-line"><span>Clawback for cancelled clients</span><strong class="text-danger">− {{ $record->money('clawback') }}</strong></div>@endif
        <div class="stat-line"><span>Small buyouts</span><strong>{{ $record->money('buyouts') }}</strong></div>
        <div class="stat-line"><span>Rentals</span><strong>{{ $record->money('rentals') }}</strong></div>
        @if ($isCloser)<div class="stat-line"><span>Retention bonus ({{ $x['deals_kept'] ?? 0 }} of {{ $x['deals'] ?? 0 }} clients kept, {{ $x['retention_share'] ?? 0 }}%)</span><strong>{{ $record->money('retention') }}</strong></div>@endif
        <h3 class="h6 mt-4 mb-2">Paydays</h3>
        <div class="stat-line"><span>First payment @if ($x['first_pay_date'] ?? null)· {{ \Carbon\Carbon::parse($x['first_pay_date'])->format('d M Y') }}@endif</span><strong>{{ $record->money('first_payment') }}</strong></div>
        <div class="stat-line"><span>Second payment{{ $isCloser ? ' + retention' : '' }} @if ($x['second_pay_date'] ?? null)· {{ \Carbon\Carbon::parse($x['second_pay_date'])->format('d M Y') }}@endif</span><strong>{{ \App\Models\MonthlyRecord::format(($x['second_payment'] ?? 0) + ($isCloser ? ($x['retention'] ?? 0) : 0), $x['currency'] ?? 'PKR') }}</strong></div>
        @if ($x['carried'] ?? 0)<div class="stat-line"><span>Carried to the next payment</span><strong class="text-danger">{{ $record->money('carried') }}</strong></div>@endif
        <h3 class="h6 mt-4 mb-2">Growth path</h3>
        <p class="small mb-0">Average over the last {{ $pastCount + 1 }} {{ \Illuminate\Support\Str::plural('month', $pastCount + 1) }}: <strong>{{ $isCloser ? '$'.number_format($x['growth_avg'] ?? 0, 1) : number_format($x['growth_avg'] ?? 0, 1).' APL' }}</strong> → <span class="badge-soft {{ $record->growthTone() }}">{{ $x['growth_label'] ?? '' }}</span></p>
      </div>
    </div>
  </div>

  <div class="col-xl-4">
    <div class="card h-100">
      <div class="card-header"><h2 class="card-title"><i class="ti ti-forms text-brand"></i>What they entered</h2></div>
      <div class="card-body">
        <div class="stat-line"><span>Designation</span><strong>{{ $record->designation_name }}</strong></div>
        <div class="stat-line"><span>Month</span><strong>{{ $record->label() }}</strong></div>
        @unless ($isCloser)<div class="stat-line"><span>APL this month</span><strong>{{ number_format($in['apl'] ?? 0) }}</strong></div>@endunless
        @foreach (($in['past'] ?? []) as $i => $v)
          @php($ym = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $record->month)->subMonths($pastCount - $i)->format('Y-m'))
          <div class="stat-line"><span>{{ \App\Models\MonthlyRecord::monthLabel($ym) }} ({{ $isCloser ? 'lease' : 'APL' }})</span><strong>{{ $isCloser ? '$'.number_format($v, 2) : number_format($v) }}</strong></div>
        @endforeach
        <h3 class="h6 mt-4 mb-2">{{ $isCloser ? 'Funded deals' : 'Funded leases' }}</h3>
        @php($deals = $isCloser ? array_values(array_filter($in['deals'] ?? [], fn ($d) => ($d['v'] ?? 0) > 0)) : array_values(array_filter($in['leases'] ?? [], fn ($v) => $v > 0)))
        @forelse ($deals as $n => $d)
          <div class="stat-line">
            <span>{{ $isCloser ? 'Client' : 'Lease' }} {{ $n + 1 }}@if ($isCloser) <span class="badge-soft {{ ($d['kept'] ?? true) ? 'success' : 'danger' }} ms-1">{{ ($d['kept'] ?? true) ? 'Still with us' : 'Cancelled' }}</span>@endif</span>
            <strong>${{ number_format($isCloser ? $d['v'] : $d, 2) }}</strong>
          </div>
        @empty
          <p class="small text-body-secondary mb-0">None entered.</p>
        @endforelse
        <h3 class="h6 mt-4 mb-2">Other deals</h3>
        @if ($isCloser)
          <div class="stat-line"><span>Rentals (shared / own lead)</span><strong>{{ (int) ($in['rental'] ?? 0) }} / {{ (int) ($in['rentalOwn'] ?? 0) }}</strong></div>
          <div class="stat-line"><span>Small buyouts (shared / own lead)</span><strong>{{ (int) ($in['buyouts'] ?? 0) }} / {{ (int) ($in['buyoutsOwn'] ?? 0) }}</strong></div>
        @else
          <div class="stat-line"><span>Rentals</span><strong>{{ (int) ($in['rental'] ?? 0) }}</strong></div>
          <div class="stat-line"><span>Small buyouts</span><strong>{{ (int) ($in['buyouts'] ?? 0) }}</strong></div>
        @endif
      </div>
    </div>
  </div>

  <div class="col-xl-3">
    <div class="card mb-3">
      <div class="card-header"><h2 class="card-title"><i class="ti ti-info-circle text-brand"></i>Record</h2></div>
      <div class="card-body">
        <div class="stat-line"><span>Person</span><strong class="text-truncate ms-2">@if ($record->user)<a href="{{ route('admin.users.edit', $record->user) }}">{{ $record->user_name }}</a>@else{{ $record->user_name }}@endif</strong></div>
        <div class="stat-line"><span>Email</span><strong class="text-truncate ms-2">{{ $record->user_email }}</strong></div>
        <div class="stat-line"><span>Account</span><strong>@if (! $record->user_id)<span class="badge-soft danger">Deleted user</span>@elseif ($record->is_demo)<span class="badge-soft warning">Demo</span>@else<span class="badge-soft success">Active</span>@endif</strong></div>
        <div class="stat-line"><span>First saved</span><strong>{{ $record->created_at?->format('d M Y H:i') }}</strong></div>
        <div class="stat-line"><span>Last saved</span><strong>{{ $record->updated_at?->format('d M Y H:i') }}</strong></div>
        <div class="stat-line"><span>Times saved</span><strong>{{ $record->save_count }}</strong></div>
        <div class="stat-line"><span>Calculator rules</span><strong>@if ($record->calculator_version_id)<a href="{{ route('admin.calculators.edit', $record->calculator) }}#sec-history" title="The calculator settings in force when this month was saved">Version #{{ $record->calculator_version_id }}</a>@else—@endif</strong></div>
        <p class="small text-body-secondary mt-3 mb-0"><i class="ti ti-shield-check"></i> Every figure here was calculated by the server from the inputs. Changes are listed in the <a href="{{ route('admin.audit.index', ['action' => 'record.saved']) }}">audit log</a>.</p>
      </div>
    </div>
    <div class="card">
      <div class="card-body">
        <form method="POST" action="{{ route('admin.records.destroy', $record) }}" data-confirm="Delete {{ $record->user_name }}’s {{ $record->label() }}? This cannot be undone.">
          @csrf @method('DELETE')
          <button class="btn btn-sm btn-outline-danger w-100 d-inline-flex align-items-center justify-content-center gap-1" type="submit"><i class="ti ti-trash"></i>Delete this saved month</button>
        </form>
        <p class="small text-body-secondary mt-2 mb-0">Only admins can delete. Staff can save the month again to correct it.</p>
      </div>
    </div>
  </div>
</div>
@endsection
