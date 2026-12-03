<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Monthly records · {{ $period }}</title>
<style>
  @page { margin: 22px 24px 34px; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5px; color: #1f2430; }
  h1 { font-size: 15px; margin: 0 0 2px; }
  h2 { font-size: 11px; margin: 14px 0 6px; }
  .muted { color: #6b7280; }
  .bar { border-bottom: 3px solid {{ $brand['light_teal'] }}; padding-bottom: 6px; margin-bottom: 8px; }
  .kpis { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 4px; }
  .kpis td { border: 1px solid #e5e7eb; border-radius: 4px; padding: 6px 8px; width: 25%; }
  .kpis b { display: block; font-size: 12px; margin-top: 2px; }
  table.grid { width: 100%; border-collapse: collapse; }
  .grid th { background: {{ $brand['light_teal'] }}; color: #fff; text-align: left; padding: 4px 5px; font-weight: bold; }
  .grid td { padding: 3.5px 5px; border-bottom: 1px solid #eceef2; vertical-align: top; }
  .grid tr:nth-child(even) td { background: #fafafa; }
  .r, .grid th.r { text-align: right; white-space: nowrap; }
  .tot td { font-weight: bold; border-top: 2px solid #1f2430; background: #fff !important; }
  .pill { padding: 1px 5px; border-radius: 3px; font-size: 7.5px; }
  .up { background: #dcfce7; color: #166534; } .stay { background: #e0f2fe; color: #075985; } .down { background: #fee2e2; color: #991b1b; }
  .note { margin-top: 8px; padding: 6px 8px; background: #fff7ed; border: 1px solid #fdba74; }
  footer { position: fixed; bottom: -22px; left: 0; right: 0; font-size: 7.5px; color: #6b7280; }
</style>
</head>
<body>
<footer>{{ $brand['brand_name'] }} · Monthly records · {{ $period }} · exported {{ now()->format('d M Y H:i') }} by {{ $by->name }} · confidential</footer>

<div class="bar">
  <h1>{{ $brand['brand_name'] }} · Monthly records</h1>
  <div class="muted">
    {{ $period }}
    @if ($calculator) · {{ $calculator }} @endif
    @if ($person) · {{ $person }} @endif
    @if ($filters['growth']) · growth: {{ ['up' => 'Move up', 'stay' => 'Stay', 'down' => 'Below / down'][$filters['growth']] }} @endif
    @if ($filters['q']) · search “{{ $filters['q'] }}” @endif
  </div>
</div>

@php($currency = $records->first()?->results['currency'] ?? 'PKR')
<table class="kpis"><tr>
  <td><span class="muted">Saved months</span><b>{{ number_format($records->count()) }}{{ $truncated ? '+' : '' }}</b></td>
  <td><span class="muted">People who saved</span><b>{{ $summary->count() }}</b></td>
  <td><span class="muted">Total earnings</span><b>{{ \App\Models\MonthlyRecord::format($summary->sum('total'), $currency) }}</b></td>
  <td><span class="muted">Not saved yet</span><b>{{ $missing->count() ?: '—' }}</b></td>
</tr></table>

@if ($truncated)
  <div class="note">This PDF shows the first {{ number_format($limit) }} saved months. Download Excel for the full list.</div>
@endif

<h2>Saved months</h2>
<table class="grid">
  <thead><tr>
    <th>Month</th><th>Person</th><th>Calculator</th><th>Designation</th><th class="r">Volume</th><th class="r">Lease comm.</th><th class="r">Buyouts + rentals</th><th class="r">Retention</th><th class="r">1st payment</th><th class="r">2nd payment</th><th class="r">Total</th><th>Growth</th>
  </tr></thead>
  <tbody>
  @forelse ($records as $r)
    @php($x = $r->results)
    <tr>
      <td>{{ $r->label() }}</td>
      <td>{{ $r->user_name }}@unless ($r->user_id) <span class="muted">(deleted)</span>@endunless<br><span class="muted">{{ $r->user_email }}</span></td>
      <td>{{ str_replace(' Earnings Calculator', '', $r->calculator?->title ?? '') }}</td>
      <td>{{ $r->designation_name }}</td>
      <td class="r">{{ $r->volumeText() }}</td>
      <td class="r">{{ number_format($x['lease_commission'] ?? 0) }}</td>
      <td class="r">{{ number_format(($x['buyouts'] ?? 0) + ($x['rentals'] ?? 0)) }}</td>
      <td class="r">{{ number_format($x['retention'] ?? 0) }}</td>
      <td class="r">{{ number_format($x['first_payment'] ?? 0) }}</td>
      <td class="r">{{ number_format($x['second_payment'] ?? 0) }}</td>
      <td class="r"><b>{{ $r->money('total') }}</b></td>
      <td><span class="pill {{ $x['growth'] ?? '' }}">{{ $x['growth_label'] ?? '' }}</span></td>
    </tr>
  @empty
    <tr><td colspan="12" class="muted">No saved months for this selection.</td></tr>
  @endforelse
  @if ($records->isNotEmpty())
    <tr class="tot"><td colspan="10">Total ({{ $records->count() }} saved months)</td><td class="r">{{ \App\Models\MonthlyRecord::format($records->sum('total'), $currency) }}</td><td></td></tr>
  @endif
  </tbody>
</table>

@if ($summary->count() > 1)
  <h2>Totals per person</h2>
  <table class="grid" style="width:70%">
    <thead><tr><th>Person</th><th class="r">Months saved</th><th class="r">Total earnings</th><th class="r">Average per month</th><th>Latest month</th></tr></thead>
    <tbody>
    @foreach ($summary as $p)
      <tr><td>{{ $p['name'] }}@if ($p['deleted']) <span class="muted">(deleted)</span>@endif</td><td class="r">{{ $p['months'] }}</td><td class="r">{{ \App\Models\MonthlyRecord::format($p['total'], $currency) }}</td><td class="r">{{ \App\Models\MonthlyRecord::format($p['average'], $currency) }}</td><td>{{ $p['last'] }}</td></tr>
    @endforeach
    </tbody>
  </table>
@endif

@if ($missing->isNotEmpty())
  <h2>Not saved yet for {{ $period }}</h2>
  <table class="grid" style="width:70%">
    <thead><tr><th>Person</th><th>Email</th><th>Calculators not saved</th></tr></thead>
    <tbody>
    @foreach ($missing as $m)
      <tr><td>{{ $m['user']->name }}</td><td>{{ $m['user']->email }}</td><td>{{ $m['calculators'] }}</td></tr>
    @endforeach
    </tbody>
  </table>
@endif
</body>
</html>
