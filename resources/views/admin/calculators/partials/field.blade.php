{{-- One schema field. Expects: $field, $name (input name), $dot (error key), $value, $id, $compact (bool) --}}
@php($invalid = $errors->has($dot) ? ' is-invalid' : '')
@php($label = $field['label'])
@if ($field['type'] === 'checkbox')
  <input type="hidden" name="{{ $name }}" value="0">
  <div class="form-check {{ empty($compact) ? 'mt-2' : 'mt-1' }}">
    <input class="form-check-input{{ $invalid }}" type="checkbox" name="{{ $name }}" value="1" id="{{ $id }}" @checked(filter_var($value, FILTER_VALIDATE_BOOLEAN))>
    <label class="form-check-label @if(!empty($compact)) visually-hidden @endif" for="{{ $id }}">{{ $label }}</label>
  </div>
@else
  @if (empty($compact))<label for="{{ $id }}" class="form-label">{{ $label }}</label>@endif
  @if ($field['type'] === 'textarea')
    <textarea class="form-control{{ $invalid }}" name="{{ $name }}" id="{{ $id }}" rows="3" maxlength="{{ $field['max'] ?? 2000 }}">{{ $value }}</textarea>
  @elseif ($field['type'] === 'select')
    <select class="form-select{{ $invalid }}" name="{{ $name }}" id="{{ $id }}" @if(!empty($compact)) aria-label="{{ $label }}" @endif>
      @foreach ($field['options'] as $opt)<option value="{{ $opt }}" @selected((string) $value === (string) $opt)>{{ $opt }}</option>@endforeach
    </select>
  @elseif ($field['type'] === 'number')
    <input type="number" class="form-control{{ $invalid }}" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}" min="{{ $field['min'] }}" max="{{ $field['max'] }}" step="{{ !empty($field['integer']) ? 1 : 'any' }}" @if(!empty($compact)) aria-label="{{ $label }}" @endif>
  @elseif ($field['type'] === 'month')
    <input type="month" class="form-control{{ $invalid }}" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}">
  @else
    <input type="text" class="form-control{{ $invalid }}" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}" maxlength="{{ $field['max'] ?? 255 }}" @if(!empty($compact)) aria-label="{{ $label }}" @endif>
  @endif
  @if (!empty($field['help']) && empty($compact))<div class="form-text">{{ $field['help'] }}</div>@endif
@endif
@error($dot)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
