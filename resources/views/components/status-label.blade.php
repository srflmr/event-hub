@props(['tone' => 'neutral'])

<span {{ $attributes->class(['eh-status', 'eh-status-'.$tone]) }}>{{ $slot }}</span>
