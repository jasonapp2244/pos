<tr data-row>
  @foreach ($columns as $col)
    @php($k = $col['key'])
    <td class="{{ $col['type'] === 'checkbox' ? 'text-center' : '' }}" @if($col['type'] === 'number') style="min-width:110px" @elseif($col['type'] === 'text') style="min-width:140px" @endif>
      @include('admin.calculators.partials.field', [
        'field' => $col,
        'name' => "config[$rep][$index][$k]",
        'dot' => "config.$rep.$index.$k",
        'value' => $row[$k] ?? '',
        'id' => "r-$rep-$index-$k",
        'compact' => true,
      ])
    </td>
  @endforeach
  <td class="text-end text-nowrap">
    <button type="button" class="btn btn-sm btn-outline-secondary" data-move="up" aria-label="Move row up">↑</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-move="down" aria-label="Move row down">↓</button>
    <button type="button" class="btn btn-sm btn-outline-danger" data-remove-row aria-label="Remove row">×</button>
  </td>
</tr>
