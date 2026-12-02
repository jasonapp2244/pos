@extends('layouts.calculator')

@section('content')
<section class="hero">
  <div>
    <p class="eyebrow">Welcome back</p>
    <h1>Hi {{ strtok(auth()->user()->name, ' ') }}, which calculator do you need today?</h1>
    <p class="sub">Work out your commission, payment dates and growth path. Rates and rules are kept up to date by your admin.</p>
  </div>
  <span class="hero-art" aria-hidden="true"><i class="ti ti-chart-arrows-vertical"></i></span>
</section>

@if ($calculators->isEmpty())
  <div class="panel empty">
    <i class="ti ti-lock"></i>
    <h2>No calculator assigned yet</h2>
    <p class="hint">Your admin hasn't given you access to a calculator. Please contact them.</p>
  </div>
@else
  <div class="cards">
    @foreach ($calculators as $calc)
      <a class="panel card-link" href="{{ route('portal.calculator', [$slug, $calc->key]) }}">
        <span class="card-icon"><i class="ti {{ $calc->key === 'closer' ? 'ti-briefcase' : 'ti-target-arrow' }}"></i></span>
        <span class="eyebrow">{{ $calc->config['eyebrow'] ?? '' }}</span>
        <h2>{{ $calc->title }}</h2>
        <span class="hint">{{ \Illuminate\Support\Str::limit(strtr($calc->config['subtitle'] ?? '', ['{currency}' => $calc->config['currency'] ?? '', '{rate_money}' => ($calc->config['currency'] ?? '').' '.($calc->config['rate'] ?? ''), '{usd_one}' => ($calc->config['usd_symbol'] ?? '$').'1']), 150) }}</span>
        <span class="card-cta">Open calculator <i class="ti ti-arrow-right"></i></span>
      </a>
    @endforeach
  </div>
@endif
@endsection
