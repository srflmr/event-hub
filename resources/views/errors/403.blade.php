@extends('layout.default')

@section('title', 'Akses ditolak - Event Hub')
@section('main_class', 'eh-main-center eh-main-error')

@section('content')
    <div class="text-center">
        <p class="display-1 eh-error-code mb-2">403</p>
        <h1 class="h3 mb-3">Akses ditolak</h1>
        <p class="text-body-secondary mb-4">Anda tidak memiliki izin untuk membuka halaman ini.</p>
        <a href="{{ route('home') }}" class="btn btn-primary eh-error-action">
            Kembali ke Beranda
        </a>
    </div>
@endsection
