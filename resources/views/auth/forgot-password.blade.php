@extends('layout.default')

@section('title', 'Lupa kata sandi - Event Hub')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Lupa kata sandi</h1>

                    <p class="text-body-secondary">
                        Masukkan email akun Anda. Kami akan mengirim tautan untuk membuat kata sandi baru.
                    </p>

                    <form method="POST" action="{{ route('password.email') }}">
                        @csrf

                        <x-form.group>
                            <x-form.label for="email">Email</x-form.label>
                            <x-form.input name="email" type="email" autocomplete="email" required autofocus
                                placeholder="nama@student.dummyuniversity.ac.id" />
                            <x-form.error name="email" />
                        </x-form.group>

                        <button type="submit" class="btn btn-primary w-100">Kirim tautan atur ulang</button>
                    </form>

                    <p class="text-body-secondary small mt-3 mb-0">
                        Jika email terdaftar, tautan akan dikirim. Permintaan dibatasi untuk mencegah penyalahgunaan.
                    </p>

                    <p class="text-center text-body-secondary mt-4 mb-0">
                        Ingat kata sandi? <a href="{{ route('login') }}">Masuk</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
