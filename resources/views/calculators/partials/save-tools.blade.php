{{-- "Save this month" and "Saved months" — only on the user's own portal page, never in admin preview/view. --}}
@if (! empty($records))
  <button type="button" class="tool-btn tool-save" id="tool-save" data-url="{{ $records['save_url'] }}" data-csrf="{{ csrf_token() }}"><i class="ti ti-device-floppy"></i>Save this month</button>
  <label class="tool-btn tool-select" for="saved-months" @if (empty($records['items'])) hidden @endif>
    <i class="ti ti-calendar-search"></i><span class="visually-hidden">Open a saved month</span>
    <select id="saved-months"><option value="">Saved months…</option></select>
  </label>
@endif
