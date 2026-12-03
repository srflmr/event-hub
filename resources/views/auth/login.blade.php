@extends('layout.default')

@section('title', 'Masuk - Event Hub')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-4">Masuk</h1>

                    <form method="POST" action="{{ route('login') }}">
                        @csrf

                        <x-form.group>
                            <x-form.label for="email">Email</x-form.label>
                            <x-form.input name="email" type="email" autocomplete="email" required autofocus />
                            <x-form.error name="email" />
                        </x-form.group>

                        <x-form.group>
                            <x-form.label for="password">Kata sandi</x-form.label>
                            <x-form.input name="password" type="password" autocomplete="current-password" required />
                            <x-form.error name="password" />
                        </x-form.group>

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1"
                                    @checked(old('remember'))>
                                <label class="form-check-label" for="remember">Ingat saya</label>
                            </div>

                            @if (Route::has('password.request'))
                                <a href="{{ route('password.request') }}">Lupa kata sandi?</a>
                            @endif
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Masuk</button>
                    </form>

                    <p class="text-center text-body-secondary mt-4 mb-0">
                        Belum punya akun? <a href="{{ route('register') }}">Daftar</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
