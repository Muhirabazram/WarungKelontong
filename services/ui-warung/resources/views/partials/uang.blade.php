@php
    // Kotak isian uang: tampilan berformat ribuan, nilai asli dikirim lewat hidden input.
    $id = $id ?? 'uang-'.str_replace(['[', ']'], '-', $name);
    $nilai = (int) ($value ?? old($name, 0));
@endphp
<input id="{{ $id }}" type="text" inputmode="numeric" class="input-uang" data-raw="{{ $id }}-raw"
       value="{{ number_format($nilai, 0, ',', '.') }}" placeholder="{{ $placeholder ?? '0' }}" autocomplete="off"
       @isset($required) required @endisset>
<input id="{{ $id }}-raw" type="hidden" name="{{ $name }}" value="{{ $nilai }}">
