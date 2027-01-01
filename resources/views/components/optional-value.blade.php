@props(['value' => null])

{{-- Shows the value, or a dash that screen readers read as text --}}
@if ($value !== null)
{{ $value }}
@else
<span {{ $attributes }}><span aria-hidden="true">–</span><span class="visually-hidden">Tidak ada data</span></span>
@endif
