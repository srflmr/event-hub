@props(['margin' => 'mb-3'])

{{-- A margin passed here replaces mb-3. Passing "mb-0" as a class would not work,
     because mb-3 comes later in Bootstrap's utilities and wins. --}}
<div {{ $attributes->class([$margin]) }}>
    {{ $slot }}
</div>
