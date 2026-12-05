@extends('layout.default')

@section('title', 'Ubah nama unit - Event Hub')

@section('content')
    <div class="eh-column-narrow">
        <nav aria-label="Jejak halaman" class="mb-4">
            <ol class="breadcrumb justify-content-center mb-0">
                <li class="breadcrumb-item"><a href="{{ route('admin.accounts.index') }}">Kelola akun</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $account->name }}</li>
            </ol>
        </nav>

        <div class="card">
            <div class="card-body">
                <h1 class="h4 mb-1">Ubah nama unit</h1>
                <p class="text-body-secondary mb-3">Nama unit tampil sebagai penyelenggara di semua kegiatannya.</p>

                <form method="POST" action="{{ route('admin.accounts.update', $account) }}">
                    @csrf
                    @method('PUT')

                    <x-form.group>
                        <x-form.label for="name">Nama unit</x-form.label>
                        <x-form.input name="name" :value="$account->name" maxlength="100" required autofocus />
                        <x-form.error name="name" />
                    </x-form.group>

                    <x-form.group>
                        {{-- A disabled input has no name, so it is never submitted. --}}
                        <label for="email" class="form-label">Email (tidak bisa diubah)</label>
                        <input type="email" id="email" class="form-control" value="{{ $account->email }}" disabled>
                    </x-form.group>

                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary">Simpan nama</button>
                        <a class="btn btn-outline-primary" href="{{ route('admin.accounts.index') }}">Kembali</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
