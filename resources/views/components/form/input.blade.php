@props(['name', 'type' => 'text', 'value' => null, 'bag' => 'default'])

<input type="{{ $type }}" name="{{ $name }}"
    @unless ($type === 'password') value="{{ old($name, $value) }}" @endunless
    {{ $attributes->class(['form-control', 'is-invalid' => $errors->getBag($bag)->has($name)])->merge(['id' => $name]) }}>
