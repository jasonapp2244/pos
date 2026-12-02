@extends('layouts.admin')
@section('title', 'Calculators')

@section('content')
<x-page-head title="Calculators" :crumbs="['Calculators' => null]" subtitle="Every rate, rule and word users see is set here. Changes go live as soon as you save." />

<div class="row g-3">
  @foreach ($calculators as $calc)
    <div class="col-lg-6">
      <div class="card h-100 calc-card">
        <div class="card-body">
          <div class="d-flex align-items-start gap-3 mb-3">
            <span class="calc-icon"><i class="ti {{ $calc->key === 'closer' ? 'ti-briefcase' : 'ti-target-arrow' }}"></i></span>
            <div class="flex-grow-1 min-w-0">
              <div class="d-flex justify-content-between gap-2 flex-wrap">
                <h2 class="h5 mb-0">{{ $calc->title }}</h2>
                <span class="badge-soft {{ $calc->is_active ? 'success' : 'dark' }}"><i class="ti ti-point-filled"></i>{{ $calc->is_active ? 'Live for users' : 'Switched off' }}</span>
              </div>
              <div class="small text-body-secondary">{{ $calc->config['eyebrow'] ?? '' }}</div>
            </div>
          </div>
          <div class="stat-line"><span>Designations</span><strong>{{ count($calc->config['designations'] ?? []) }}</strong></div>
          <div class="stat-line"><span>Commission tiers</span><strong>{{ count($calc->config['tiers'] ?? []) }}</strong></div>
          <div class="stat-line"><span>Exchange rate</span><strong>{{ $calc->config['currency'] ?? '' }} {{ $calc->config['rate'] ?? '' }} per $1</strong></div>
          <div class="stat-line"><span>Assigned users</span><strong>{{ $calc->users_count }}</strong></div>
          <div class="stat-line"><span>Last change</span><strong>{{ $calc->updated_at?->diffForHumans() }}@if($calc->editor) · {{ $calc->editor->name }}@endif</strong></div>
          <div class="d-flex gap-2 mt-3">
            <a class="btn btn-primary d-inline-flex align-items-center gap-1" href="{{ route('admin.calculators.edit', $calc) }}"><i class="ti ti-adjustments"></i>Edit rules &amp; text</a>
            <a class="btn btn-light d-inline-flex align-items-center gap-1" href="{{ route('admin.calculators.show', $calc) }}" target="_blank" rel="noopener"><i class="ti ti-eye"></i>Open</a>
          </div>
        </div>
      </div>
    </div>
  @endforeach
</div>
@endsection
