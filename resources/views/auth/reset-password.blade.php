@extends('layout.default')

@section('title', 'Atur kata sandi - Event Hub')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-1">Atur kata sandi</h1>
                    <p class="text-body-secondary mb-4">Buat kata sandi baru untuk akun Anda.</p>

                    <form method="POST" action="{{ route('password.update') }}">
                        @csrf

                        <input type="hidden" name="token" value="{{ $token }}">
                        <input type="hidden" name="email" value="{{ $email }}">

                        <x-form.group>
                            <x-form.label for="email_display">Email</x-form.label>
                            <input type="email" id="email_display" value="{{ $email }}" disabled
                                @class(['form-control', 'is-invalid' => $errors->has('email')])>
                            <x-form.error name="email" />
                        </x-form.group>

                        <x-form.group>
                            <x-form.label for="password">Kata sandi baru</x-form.label>
                            <x-form.input name="password" type="password" autocomplete="new-password" required autofocus
                                placeholder="15–64 karakter" aria-describedby="passwordHelp" />
                            <x-form.error name="password" />
                            <div id="passwordHelp" class="form-text">15 sampai 64 karakter.</div>
                        </x-form.group>

                        <x-form.group>
                            <x-form.label for="password_confirmation">Konfirmasi kata sandi baru</x-form.label>
                            <x-form.input name="password_confirmation" type="password" autocomplete="new-password"
                                required placeholder="Ulangi kata sandi" />
                        </x-form.group>

                        <button type="submit" class="btn btn-primary w-100">Simpan kata sandi</button>
                    </form>

                    <p class="text-body-secondary small mt-3 mb-0">
                        Kata sandi yang pernah bocor di internet akan ditolak.
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
