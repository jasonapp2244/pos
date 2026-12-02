@extends('layouts.admin')
@section('title', 'Edit '.$calculator->title)

@php($cfg = old('config') ?? $config)
@php($titleValue = old('title', $calculator->title))
@php($activeValue = old('is_active', $calculator->is_active))
@php($sectionIcons = ['page' => 'ti-file-text', 'money' => 'ti-currency-dollar', 'payday' => 'ti-calendar-dollar', 'payouts' => 'ti-cash', 'growth' => 'ti-trending-up', 'designations' => 'ti-id-badge-2', 'tiers' => 'ti-stairs-up', 'retention' => 'ti-heart-handshake', 'example' => 'ti-flask', 'texts' => 'ti-typography'])
@php($groupOf = fn ($k) => match (true) {
    str_starts_with($k, 'h_') => 'Headings',
    str_starts_with($k, 'growth_') || str_starts_with($k, 'pill_') => 'Growth path',
    str_starts_with($k, 'nudge_') => 'Tips',
    (bool) preg_match('/^(line_|pay_|tier_|rate_|retention_|after_)/', $k) => 'Results',
    default => 'Labels & hints',
})

@section('content')
<x-page-head :title="$calculator->title" :crumbs="['Calculators' => route('admin.calculators.index'), 'Edit' => null]" subtitle="Every rule, number and word of this calculator. Users can't change any of it.">
  <a class="btn btn-light d-inline-flex align-items-center gap-1" href="{{ route('admin.calculators.show', $calculator) }}" target="_blank" rel="noopener"><i class="ti ti-eye"></i>Open live calculator</a>
</x-page-head>

<div class="row g-3">
  <div class="col-lg-3 d-none d-lg-block">
    <nav class="editor-nav card" aria-label="Sections">
      <div class="card-body p-2">
        <a class="side-link" href="#sec-general"><i class="ti ti-settings"></i>General</a>
        @foreach ($schema as $section)
          <a class="side-link" href="#sec-{{ $section['id'] }}"><i class="ti {{ $sectionIcons[$section['id']] ?? 'ti-point' }}"></i>{{ $section['title'] }}</a>
        @endforeach
        <a class="side-link" href="#sec-history"><i class="ti ti-history"></i>History</a>
      </div>
    </nav>
  </div>

  <div class="col-lg-9">
    <form method="POST" action="{{ route('admin.calculators.update', $calculator) }}" id="calc-form" novalidate data-dirty-watch>
      @csrf @method('PUT')

      <section class="card mb-3 editor-section" id="sec-general">
        <div class="card-header"><h2 class="card-title"><i class="ti ti-settings text-brand"></i>General</h2></div>
        <div class="card-body row g-3">
          <div class="col-md-8">
            <label for="title" class="form-label">Calculator title</label>
            <input id="title" name="title" class="form-control @error('title') is-invalid @enderror" value="{{ $titleValue }}" maxlength="150" required>
          </div>
          <div class="col-md-4 d-flex align-items-end">
            <input type="hidden" name="is_active" value="0">
            <div class="form-check form-switch mb-2">
              <input class="form-check-input" type="checkbox" role="switch" name="is_active" value="1" id="is_active" @checked(filter_var($activeValue, FILTER_VALIDATE_BOOLEAN))>
              <label class="form-check-label" for="is_active">Live for users</label>
            </div>
          </div>
        </div>
      </section>

      @foreach ($schema as $section)
        <section class="card mb-3 editor-section" id="sec-{{ $section['id'] }}">
          <div class="card-header"><h2 class="card-title"><i class="ti {{ $sectionIcons[$section['id']] ?? 'ti-point' }} text-brand"></i>{{ $section['title'] }}</h2></div>
          <div class="card-body">
            @if (!empty($section['help']))<p class="small text-body-secondary"><i class="ti ti-info-circle"></i> {{ $section['help'] }}</p>@endif

            @if (!empty($section['texts']))
              <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                <div class="input-group input-group-sm" style="max-width:320px">
                  <span class="input-group-text"><i class="ti ti-search"></i></span>
                  <input type="search" class="form-control" placeholder="Find a label or message…" data-filter="#texts-list" aria-label="Filter labels and messages">
                </div>
                <div class="filter-chips" data-group-chips="#texts-list">
                  <a href="#" class="active" data-group="">All</a>
                  @foreach (['Headings', 'Labels & hints', 'Results', 'Tips', 'Growth path'] as $g)<a href="#" data-group="{{ $g }}">{{ $g }}</a>@endforeach
                </div>
              </div>
              <div id="texts-list" class="row g-2">
                @foreach ($defaults['texts'] as $tKey => $tDefault)
                  @php($tVal = $cfg['texts'][$tKey] ?? '')
                  @php($ph = \App\Calculators\Definitions::placeholders($tDefault))
                  <div class="col-12 text-row-wrap">
                  <div class="text-row" data-group="{{ $groupOf($tKey) }}" data-search="{{ strtolower($tKey.' '.$tDefault.' '.$tVal) }}">
                    <label for="t-{{ $tKey }}" class="form-label mb-1 d-flex flex-wrap gap-1 align-items-center small">
                      <span class="fw-semibold">{{ ucfirst(str_replace('_', ' ', preg_replace('/^(h|label|line|pay|tier|rate|pill|nudge|growth)_/', '', $tKey))) }}</span>
                      <code class="ms-1">{{ $tKey }}</code>
                      @foreach ($ph as $p)<span class="ph">{{ '{'.$p.'}' }}</span>@endforeach
                    </label>
                    @if (mb_strlen($tDefault) > 70)
                      <textarea class="form-control form-control-sm @error('config.texts.'.$tKey) is-invalid @enderror" rows="2" name="config[texts][{{ $tKey }}]" id="t-{{ $tKey }}" maxlength="2000">{{ $tVal }}</textarea>
                    @else
                      <input class="form-control form-control-sm @error('config.texts.'.$tKey) is-invalid @enderror" name="config[texts][{{ $tKey }}]" id="t-{{ $tKey }}" value="{{ $tVal }}" maxlength="2000">
                    @endif
                    <div class="form-text d-flex gap-2 align-items-start">
                      <span class="flex-grow-1">Original: “{{ $tDefault }}”</span>
                      <button type="button" class="btn btn-link btn-sm p-0 text-nowrap" data-restore="#t-{{ $tKey }}" data-value="{{ $tDefault }}">Use original</button>
                    </div>
                  </div>
                  </div>
                @endforeach
              </div>

            @elseif (!empty($section['repeater']))
              @php($rep = $section['repeater'])
              @php($rows = array_values($cfg[$rep] ?? []))
              <div class="table-responsive border rounded">
                <table class="table table-sm align-middle mb-0 repeater" data-repeater="{{ $rep }}" data-min="{{ $section['min'] }}" data-max="{{ $section['max'] }}">
                  <thead><tr>
                    @foreach ($section['columns'] as $col)<th>{{ $col['label'] }}</th>@endforeach
                    <th class="text-end">Order</th>
                  </tr></thead>
                  <tbody>
                    @foreach ($rows as $i => $row)
                      @include('admin.calculators.partials.repeater-row', ['rep' => $rep, 'columns' => $section['columns'], 'index' => $i, 'row' => $row])
                    @endforeach
                  </tbody>
                </table>
              </div>
              <template id="tpl-{{ $rep }}">
                @include('admin.calculators.partials.repeater-row', ['rep' => $rep, 'columns' => $section['columns'], 'index' => '__INDEX__', 'row' => []])
              </template>
              <button type="button" class="btn btn-sm btn-soft mt-2 d-inline-flex align-items-center gap-1" data-add-row="{{ $rep }}"><i class="ti ti-plus"></i>Add row</button>
              @error('config.'.$rep)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

            @else
              @php($isExample = !empty($section['example']))
              <div class="row g-3">
                @foreach ($section['fields'] as $field)
                  @php($k = $field['key'])
                  <div class="{{ $field['type'] === 'textarea' ? 'col-12' : 'col-md-6' }}">
                    @include('admin.calculators.partials.field', [
                      'field' => $field,
                      'name' => $isExample ? "config[example][$k]" : "config[$k]",
                      'dot' => $isExample ? "config.example.$k" : "config.$k",
                      'value' => $isExample ? ($cfg['example'][$k] ?? '') : ($cfg[$k] ?? ''),
                      'id' => ($isExample ? 'ex-' : 'f-').$k,
                    ])
                  </div>
                @endforeach
              </div>
            @endif
          </div>
        </section>
      @endforeach

      <div class="action-bar">
        <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1"><i class="ti ti-device-floppy"></i>Save &amp; publish</button>
        <button type="submit" class="btn btn-light d-inline-flex align-items-center gap-1" formaction="{{ route('admin.calculators.preview', $calculator) }}" formtarget="_blank" formmethod="POST" data-preview><i class="ti ti-eye"></i>Preview without saving</button>
        <a href="{{ route('admin.calculators.edit', $calculator) }}" class="btn btn-link text-body-secondary" data-discard>Discard changes</a>
        <span class="badge-soft warning dirty-badge ms-auto"><i class="ti ti-pencil"></i>Unsaved changes</span>
      </div>
    </form>

    <section class="card mt-3 editor-section" id="sec-history">
      <div class="card-header">
        <h2 class="card-title"><i class="ti ti-history text-brand"></i>History</h2>
        <form method="POST" action="{{ route('admin.calculators.reset', $calculator) }}" data-confirm="Reset every value to the original calculator? The current state stays in the history.">@csrf
          <button class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1" type="submit"><i class="ti ti-rotate"></i>Reset to original values</button>
        </form>
      </div>
      <div class="card-body pt-2">
        @forelse ($versions as $v)
          <div class="d-flex align-items-center gap-3 py-2 @unless($loop->last) border-bottom @endunless">
            <span class="tl-icon badge-soft {{ $loop->first ? 'success' : 'dark' }}"><i class="ti {{ $loop->first ? 'ti-circle-check' : 'ti-clock' }}"></i></span>
            <div class="flex-grow-1 min-w-0">
              <div class="small"><strong style="color:var(--ink)">Version #{{ $v->id }}</strong> · {{ $v->note }}</div>
              <div class="small text-body-secondary">{{ $v->created_at?->format('d M Y, H:i') }} · {{ $v->author?->name ?? 'System' }}</div>
            </div>
            @if ($loop->first)
              <span class="badge-soft success">Current</span>
            @else
              <form method="POST" action="{{ route('admin.calculators.restore', [$calculator, $v]) }}" data-confirm="Restore version #{{ $v->id }}? It goes live for users immediately.">@csrf
                <button class="btn btn-sm btn-light" type="submit">Restore</button>
              </form>
            @endif
          </div>
        @empty
          <div class="empty-state"><i class="ti ti-history"></i>No history yet.</div>
        @endforelse
      </div>
    </section>
  </div>
</div>
@endsection
