@props(['title', 'crumbs' => [], 'subtitle' => null])
<div class="page-head">
  <div>
    <h1>{{ $title }}</h1>
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="ti ti-smart-home"></i></a></li>
        @foreach ($crumbs as $label => $url)
          @if ($url)
            <li class="breadcrumb-item"><a href="{{ $url }}">{{ $label }}</a></li>
          @else
            <li class="breadcrumb-item active" aria-current="page">{{ $label }}</li>
          @endif
        @endforeach
      </ol>
    </nav>
    @if ($subtitle)<p class="text-body-secondary small mb-0 mt-1">{{ $subtitle }}</p>@endif
  </div>
  @if (trim($slot) !== '')
    <div class="d-flex flex-wrap gap-2">{{ $slot }}</div>
  @endif
</div>
