@extends('layout.default')

@section('title', 'Halaman tidak ditemukan - Event Hub')
@section('main_class', 'eh-main-center eh-main-error')

@section('content')
    <div class="text-center">
        <p class="display-1 eh-error-code mb-2">404</p>
        <h1 class="h3 mb-3">Halaman tidak ditemukan</h1>
        <p class="text-body-secondary mb-4">Halaman yang Anda cari tidak ada atau sudah dipindahkan.</p>
        <a href="{{ route('home') }}" class="btn btn-primary eh-error-action">
            Kembali ke Beranda
        </a>
    </div>
@endsection
