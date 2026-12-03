@props(['name', 'type' => 'text', 'value' => null])

<input type="{{ $type }}" name="{{ $name }}"
    @unless ($type === 'password') value="{{ old($name, $value) }}" @endunless
    {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)])->merge(['id' => $name]) }}>
