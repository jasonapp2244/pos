@if ($logs->isEmpty())
  <div class="empty-state"><i class="ti ti-activity"></i>No activity yet.</div>
@else
  <ul class="timeline">
    @foreach ($logs as $log)
      @php([$label, $icon, $tone] = $log->presentation())
      <li>
        <span class="tl-icon badge-soft {{ $tone }}"><i class="ti {{ $icon }}"></i></span>
        <div class="min-w-0">
          <div class="small"><strong style="color:var(--ink)">{{ $log->user?->name ?? 'Someone' }}</strong> · {{ $label }}</div>
          <div class="small text-body-secondary text-truncate">@if($log->subject){{ $log->subject }} · @endif<span title="{{ $log->created_at }}">{{ $log->created_at?->diffForHumans() }}</span></div>
        </div>
      </li>
    @endforeach
  </ul>
@endif
