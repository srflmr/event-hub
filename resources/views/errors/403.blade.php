@extends('layout.default')

@section('title', 'Akses ditolak - Event Hub')

@section('content')
    <div class="text-center py-5">
        <p class="display-1 fw-bold text-body-secondary mb-2">403</p>
        <h1 class="h3 mb-3">Akses ditolak</h1>
        <p class="text-body-secondary mb-4">Anda tidak memiliki izin untuk membuka halaman ini.</p>
        <a href="{{ route('home') }}" class="btn btn-primary">
            <i class="bi bi-house me-1" aria-hidden="true"></i>Kembali ke Beranda
        </a>
    </div>
@endsection
