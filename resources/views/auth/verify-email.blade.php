@extends('layout.default')

@section('title', 'Verifikasi Email - Event Hub')

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Verifikasi email Anda</h1>

                    <p>
                        Kami telah mengirim tautan verifikasi ke
                        <strong>{{ auth()->user()->email }}</strong>.
                        Klik tautan tersebut untuk mengaktifkan akun Anda.
                    </p>

                    <p class="text-body-secondary">
                        Tautan berlaku selama {{ config('auth.verification.expire', 60) }} menit.
                        Jika email tidak masuk, periksa folder spam atau kirim ulang tautan.
                    </p>

                    <form method="POST" action="{{ route('verification.send') }}">
                        @csrf

                        <button type="submit" class="btn btn-primary w-100">Kirim ulang tautan</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
