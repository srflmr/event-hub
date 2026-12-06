@props(['address'])

{{-- A <wbr> after every "@" and "." lets a long address wrap there instead of mid-word. --}}
<span {{ $attributes }}>@foreach (preg_split('/(?<=[@.])/', $address) as $part){{ $part }}<wbr>@endforeach</span>
