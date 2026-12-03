@extends('layout.default')

@section('title', 'Atur Ulang Kata Sandi - Event Hub')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-4">Atur ulang kata sandi</h1>

                    <form method="POST" action="{{ route('password.update') }}">
                        @csrf

                        <input type="hidden" name="token" value="{{ $token }}">

                        <x-form.group>
                            <x-form.label for="email">Email</x-form.label>
                            <x-form.input name="email" type="email" :value="$email" autocomplete="email" required />
                            <x-form.error name="email" />
                        </x-form.group>

                        <x-form.group>
                            <x-form.label for="password">Kata sandi baru</x-form.label>
                            <x-form.input name="password" type="password" autocomplete="new-password" required autofocus
                                aria-describedby="passwordHelp" />
                            <x-form.error name="password" />
                            <div id="passwordHelp" class="form-text">15 sampai 64 karakter.</div>
                        </x-form.group>

                        <x-form.group>
                            <x-form.label for="password_confirmation">Konfirmasi kata sandi baru</x-form.label>
                            <x-form.input name="password_confirmation" type="password" autocomplete="new-password"
                                required />
                        </x-form.group>

                        <button type="submit" class="btn btn-primary w-100">Simpan kata sandi</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
