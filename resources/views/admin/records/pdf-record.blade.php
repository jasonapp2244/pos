<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
@php($x = $record->results)
@php($in = $record->inputs)
@php($isCloser = ($x['volume_unit'] ?? '') === 'USD')
@php($pastCount = count($in['past'] ?? []))
@php($date = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d M Y') : '')
<title>{{ $record->user_name }} · {{ $record->label() }}</title>
<style>
  @page { margin: 34px 38px 44px; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1f2430; }
  h1 { font-size: 17px; margin: 0; }
  h2 { font-size: 11.5px; margin: 16px 0 6px; color: {{ $brand['light_teal'] }}; }
  .muted { color: #6b7280; }
  .bar { border-bottom: 3px solid {{ $brand['light_teal'] }}; padding-bottom: 8px; margin-bottom: 10px; }
  .total { font-size: 22px; font-weight: bold; margin: 6px 0 2px; }
  table { width: 100%; border-collapse: collapse; }
  td { padding: 5px 4px; border-bottom: 1px solid #eceef2; vertical-align: top; }
  td.r { text-align: right; white-space: nowrap; font-weight: bold; }
  .cols td.col { width: 50%; border: 0; padding: 0 10px 0 0; }
  .pill { padding: 2px 6px; border-radius: 3px; font-size: 9px; }
  .up { background: #dcfce7; color: #166534; } .stay { background: #e0f2fe; color: #075985; } .down { background: #fee2e2; color: #991b1b; }
  .neg { color: #b91c1c; }
  footer { position: fixed; bottom: -28px; left: 0; right: 0; font-size: 8px; color: #6b7280; }
</style>
</head>
<body>
<footer>{{ $brand['brand_name'] }} · {{ $record->user_name }} · {{ $record->label() }} · figures calculated by the server from the saved inputs · printed {{ now()->format('d M Y H:i') }}</footer>

<div class="bar">
  <h1>{{ $record->user_name }} · {{ $record->label() }}</h1>
  <div class="muted">{{ $record->user_email }} · {{ $record->calculator?->title }} · {{ $record->designation_name }}@unless ($record->user_id) · deleted user @endunless</div>
</div>

<div class="muted">Total for the month</div>
<div class="total">{{ $record->money('total') }}</div>
<div><span class="pill {{ $x['growth'] ?? '' }}">Growth path: {{ $x['growth_label'] ?? '' }}</span> <span class="muted">· {{ $x['tier_label'] ?? '' }}, {{ $isCloser ? ($x['tier_rate'] ?? '') : ($x['currency'] ?? 'PKR').' '.($x['tier_rate'] ?? '') }}</span></div>

<table class="cols"><tr>
<td class="col">
  <h2>Earnings</h2>
  <table>
    <tr><td>Lease commission{{ ($x['clawback'] ?? 0) ? ' (after clawback)' : '' }}</td><td class="r">{{ $record->money('lease_commission') }}</td></tr>
    @if ($x['clawback'] ?? 0)<tr><td>Clawback for cancelled clients</td><td class="r neg">− {{ $record->money('clawback') }}</td></tr>@endif
    <tr><td>Small buyouts</td><td class="r">{{ $record->money('buyouts') }}</td></tr>
    <tr><td>Rentals</td><td class="r">{{ $record->money('rentals') }}</td></tr>
    @if ($isCloser)<tr><td>Retention bonus ({{ $x['deals_kept'] ?? 0 }} of {{ $x['deals'] ?? 0 }} kept, {{ $x['retention_share'] ?? 0 }}%)</td><td class="r">{{ $record->money('retention') }}</td></tr>@endif
    <tr><td><b>Total</b></td><td class="r">{{ $record->money('total') }}</td></tr>
  </table>
  <h2>Paydays</h2>
  <table>
    <tr><td>First payment {{ $date($x['first_pay_date'] ?? null) }}</td><td class="r">{{ $record->money('first_payment') }}</td></tr>
    <tr><td>Second payment {{ $date($x['second_pay_date'] ?? null) }}</td><td class="r">{{ $record->money('second_payment') }}</td></tr>
    @if ($isCloser)<tr><td>Retention bonus {{ $date($x['second_pay_date'] ?? null) }}</td><td class="r">{{ $record->money('retention') }}</td></tr>@endif
    @if ($x['carried'] ?? 0)<tr><td>Carried to the next payment</td><td class="r neg">{{ $record->money('carried') }}</td></tr>@endif
  </table>
</td>
<td class="col">
  <h2>What was entered</h2>
  <table>
    <tr><td>Designation</td><td class="r">{{ $record->designation_name }}</td></tr>
    @unless ($isCloser)<tr><td>APL this month</td><td class="r">{{ number_format($in['apl'] ?? 0) }}</td></tr>@endunless
    @foreach (($in['past'] ?? []) as $i => $v)
      @php($ym = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $record->month)->subMonths($pastCount - $i)->format('Y-m'))
      <tr><td>{{ \App\Models\MonthlyRecord::monthLabel($ym) }} ({{ $isCloser ? 'lease' : 'APL' }})</td><td class="r">{{ $isCloser ? '$'.number_format($v, 2) : number_format($v) }}</td></tr>
    @endforeach
    @if ($isCloser)
      @foreach (array_values(array_filter($in['deals'] ?? [], fn ($d) => ($d['v'] ?? 0) > 0)) as $n => $d)
        <tr><td>Client {{ $n + 1 }} · {{ ($d['kept'] ?? true) ? 'still with us' : 'cancelled' }}</td><td class="r">${{ number_format($d['v'], 2) }}</td></tr>
      @endforeach
      <tr><td>Rentals (shared / own lead)</td><td class="r">{{ (int) ($in['rental'] ?? 0) }} / {{ (int) ($in['rentalOwn'] ?? 0) }}</td></tr>
      <tr><td>Small buyouts (shared / own lead)</td><td class="r">{{ (int) ($in['buyouts'] ?? 0) }} / {{ (int) ($in['buyoutsOwn'] ?? 0) }}</td></tr>
    @else
      @foreach (array_values(array_filter($in['leases'] ?? [], fn ($v) => $v > 0)) as $n => $v)
        <tr><td>Lease {{ $n + 1 }}</td><td class="r">${{ number_format($v, 2) }}</td></tr>
      @endforeach
      <tr><td>Rentals</td><td class="r">{{ (int) ($in['rental'] ?? 0) }}</td></tr>
      <tr><td>Small buyouts</td><td class="r">{{ (int) ($in['buyouts'] ?? 0) }}</td></tr>
    @endif
  </table>
  <h2>Record</h2>
  <table>
    <tr><td>First saved</td><td class="r">{{ $record->created_at?->format('d M Y H:i') }}</td></tr>
    <tr><td>Last saved</td><td class="r">{{ $record->updated_at?->format('d M Y H:i') }} ({{ $record->save_count }}×)</td></tr>
    <tr><td>Calculator rules</td><td class="r">{{ $record->calculator_version_id ? 'Version #'.$record->calculator_version_id : '—' }}</td></tr>
  </table>
</td>
</tr></table>
</body>
</html>
