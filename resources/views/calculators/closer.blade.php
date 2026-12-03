@extends('layouts.calculator')

@section('content')
@include('calculators.partials.preview-banner')
<header>
  <p class="eyebrow" data-c="eyebrow"></p>
  <h1>{{ $calculator->title }}</h1>
  <p class="sub" data-c="subtitle"></p>
  <p class="note" id="example-note" data-c="example_note"></p>
</header>
<noscript><p class="nudge">This calculator needs JavaScript. Please enable it and reload the page.</p></noscript>
<div class="toolbar" role="toolbar" aria-label="Calculator tools">
  <button type="button" class="tool-btn" id="tool-reset"><i class="ti ti-eraser"></i>Start over</button>
  <button type="button" class="tool-btn" id="tool-example"><i class="ti ti-flask"></i>Load example</button>
  <button type="button" class="tool-btn" id="tool-print"><i class="ti ti-printer"></i>Print / save PDF</button>
  @include('calculators.partials.save-tools')
</div>
<p class="save-status" id="save-status" role="status" aria-live="polite" hidden></p>

<div class="grid">
<div class="col">
  <section class="panel" aria-labelledby="h-you">
    <div class="panel-head"><span class="panel-icon"><i class="ti ti-user-circle"></i></span><h2 id="h-you" data-t="h_you"></h2></div>
    <div class="row">
      <div class="field"><label for="desig" data-t="label_designation"></label><select id="desig"></select></div>
      <div class="field"><label for="month" data-t="label_month"></label><input type="month" id="month"></div>
    </div>
    <div class="tiers" id="tiers"></div>
  </section>

  <section class="panel" aria-labelledby="h-lease">
    <div class="panel-head"><span class="panel-icon"><i class="ti ti-file-dollar"></i></span><h2 id="h-lease" data-t="h_lease"></h2></div>
    <p class="hint" data-t="hint_lease"></p>
    <div class="list" id="leases"></div>
    <button type="button" class="add" id="add-lease" data-t="add_deal"></button>
  </section>

  <section class="panel" aria-labelledby="h-other">
    <div class="panel-head"><span class="panel-icon"><i class="ti ti-receipt"></i></span><h2 id="h-other" data-t="h_other"></h2></div>
    <div class="row">
      <div class="field"><label for="rental" data-t="label_rental"></label><input type="number" id="rental" min="0" step="1" inputmode="numeric"></div>
      <div class="field"><label for="rentalOwn" data-t="label_rental_own"></label><input type="number" id="rentalOwn" min="0" step="1" inputmode="numeric"></div>
    </div>
    <div class="row">
      <div class="field"><label for="buyouts" data-t="label_buyouts"></label><input type="number" id="buyouts" min="0" step="1" inputmode="numeric"></div>
      <div class="field"><label for="buyoutsOwn" data-t="label_buyouts_own"></label><input type="number" id="buyoutsOwn" min="0" step="1" inputmode="numeric"></div>
    </div>
    <p class="hint" data-t="hint_other"></p>
  </section>

  <section class="panel" aria-labelledby="h-path">
    <div class="panel-head"><span class="panel-icon"><i class="ti ti-trending-up"></i></span><h2 id="h-path" data-t="h_path"></h2></div>
    <p class="hint" data-t="hint_path"></p>
    <div class="row" id="past-row"></div>
    <div class="status" id="status"></div>
  </section>
</div>

<aside class="panel result" aria-labelledby="h-res">
  <div class="panel-head"><span class="panel-icon"><i class="ti ti-wallet"></i></span><h2 id="h-res" data-t="h_result"></h2></div>
  <div class="big" id="total"></div>
  <p class="hint" id="rateline"></p>
  <div class="lines">
    <div class="line"><span data-t="line_lease"></span><span id="r-lease"></span></div>
    <div class="line"><span data-t="line_buyouts"></span><span id="r-buy"></span></div>
    <div class="line"><span data-t="line_retention"></span><span id="r-ret"></span></div>
    <div class="line"><span data-t="line_rentals"></span><span id="r-rent"></span></div>
  </div>
  <div class="pay">
    <div class="payc"><small id="p1d"></small><b id="p1"></b></div>
    <div class="payc"><small id="p2d"></small><b id="p2"></b></div>
    <div class="payc gold"><small id="p3d"></small><b id="p3"></b></div>
  </div>
  <div class="nudge" id="nudge"></div>
  <p class="note" id="retline"></p>
  <p class="note" data-c="footnote"></p>
</aside>
</div>

<div class="mobile-total" aria-hidden="true">
  <span class="mt-label" data-t="h_result"></span>
  <b id="m-total"></b>
  <a href="#h-res" tabindex="-1">Breakdown <i class="ti ti-chevron-up"></i></a>
</div>

@php($calcData = ['key' => 'closer', 'config' => $config, 'designation' => $designation, 'records' => $records['items'] ?? null])
<script type="application/json" id="calc-config">@json($calcData)</script>
@endsection
