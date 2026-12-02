@extends('layouts.admin')
@section('title', 'Branding')

@section('content')
<x-page-head title="Branding" :crumbs="['Branding' => null]" subtitle="Company name and colours used on the sign-in page, admin panel and every calculator." />

<form method="POST" action="{{ route('admin.branding.update') }}" novalidate>
  @csrf @method('PUT')
  <div class="row g-3">
    <div class="col-xl-7">
      <div class="card mb-3">
        <div class="card-header"><h2 class="card-title"><i class="ti ti-building text-brand"></i>Name</h2></div>
        <div class="card-body">
          <label for="brand_name" class="form-label">Company / brand name</label>
          <input id="brand_name" name="brand_name" class="form-control @error('brand_name') is-invalid @enderror" value="{{ old('brand_name', $branding['brand_name']) }}" maxlength="60" required data-preview-text=".pv-name">
          <div class="form-text">The small line above each calculator title (e.g. "PSO · Sales") is set per calculator.</div>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><h2 class="card-title"><i class="ti ti-palette text-brand"></i>Colours</h2></div>
        <div class="card-body row g-3">
          @foreach ([
            'light_teal' => ['Main colour', 'Buttons, links, active menu (light mode)'],
            'light_gold' => ['Second colour', 'Hover, gradients and big totals (light mode)'],
            'dark_teal' => ['Main colour, dark mode', 'Used when a user picks dark mode'],
            'dark_gold' => ['Second colour, dark mode', 'Hover and totals in dark mode'],
          ] as $key => [$label, $help])
            <div class="col-sm-6">
              <label for="{{ $key }}" class="form-label">{{ $label }}</label>
              <div class="input-group">
                <input type="color" class="form-control form-control-color" data-sync="#{{ $key }}" value="{{ old($key, $branding[$key]) }}" aria-label="{{ $label }} picker">
                <input id="{{ $key }}" name="{{ $key }}" class="form-control font-monospace @error($key) is-invalid @enderror" value="{{ old($key, $branding[$key]) }}" pattern="#[0-9A-Fa-f]{6}" required data-preview-var="{{ $key }}">
              </div>
              <div class="form-text">{{ $help }}</div>
            </div>
          @endforeach
          <div class="col-12 d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1"><i class="ti ti-device-floppy"></i>Save branding</button>
            <button type="button" class="btn btn-light" data-branding-defaults='@json(\App\Models\Setting::BRANDING_DEFAULTS)'>Use default orange</button>
          </div>
        </div>
      </div>
    </div>
    <div class="col-xl-5">
      <div class="card" id="brand-preview">
        <div class="card-header"><h2 class="card-title"><i class="ti ti-eye text-brand"></i>Live preview</h2></div>
        <div class="card-body d-grid gap-3">
          <div class="mini-calc">
            <div class="mini-eyebrow pv-gold"><span class="pv-name">{{ $branding['brand_name'] }}</span> · Sales</div>
            <div class="fw-bold fs-5" style="color:var(--ink)">Closer Earnings Calculator</div>
            <div class="mini-total pv-gold">PKR 248,000</div>
            <div class="d-flex gap-2 align-items-center mt-2"><span class="mini-pill pv-main-bg">Stay</span><button type="button" class="btn btn-sm pv-main-btn text-white">Button</button></div>
          </div>
          <div class="mini-calc" style="background:#0F1115;border-color:#262A31">
            <div class="mini-eyebrow pv-gold-dark">Dark mode</div>
            <div class="mini-total pv-gold-dark">PKR 248,000</div>
            <div class="d-flex gap-2 align-items-center mt-2"><span class="mini-pill pv-main-dark-bg" style="color:#0F1115">Stay</span></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>
@endsection
