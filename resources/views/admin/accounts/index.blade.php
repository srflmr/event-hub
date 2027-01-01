@extends('layout.default')

@section('title', 'Kelola akun - Event Hub')

@section('content')
    <x-page-header title="Kelola akun" subtitle="Buat akun penyelenggara atau admin, dan kelola akun yang ada." />

    <section class="card mb-4" aria-labelledby="create-account-title">
        <div class="card-body p-4">
            <h2 id="create-account-title" class="h5 mb-3">Buat akun</h2>

            <form method="POST" action="{{ route('admin.accounts.store') }}">
                @csrf

                <div class="eh-form-row eh-form-row-lg">
                    <div>
                        <x-form.label for="name">Nama</x-form.label>
                        <x-form.input name="name" bag="createAccount" maxlength="100" required autocomplete="off"
                            placeholder="Nama unit atau nama admin" />
                        <x-form.error name="name" bag="createAccount" />
                    </div>

                    <div>
                        <x-form.label for="email">Email</x-form.label>
                        <x-form.input name="email" type="email" bag="createAccount" maxlength="255" required
                            autocomplete="off" placeholder="contoh@dummyuniversity.ac.id" />
                        <x-form.error name="email" bag="createAccount" />
                    </div>

                    <fieldset>
                        <legend class="form-label">Peran</legend>
                        <div class="eh-radio-row">
                            @foreach (['organizer' => 'Penyelenggara', 'admin' => 'Admin'] as $value => $label)
                                <div class="form-check mb-0">
                                    <input type="radio" id="create_role_{{ $value }}" name="role" value="{{ $value }}"
                                        @class(['form-check-input', 'is-invalid' => $errors->createAccount->has('role')])
                                        @checked(old('role', 'organizer') === $value)>
                                    <label class="form-check-label" for="create_role_{{ $value }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                        <x-form.error name="role" bag="createAccount" class="d-block" />
                    </fieldset>

                    <div class="eh-form-row-action">
                        <span class="form-label d-none d-lg-block" aria-hidden="true">&nbsp;</span>
                        <button type="submit" class="btn btn-primary w-100">Buat dan kirim tautan</button>
                    </div>
                </div>

                <p class="form-text mt-3 mb-0">
                    Pemilik akun menerima tautan untuk membuat kata sandi. Tautan berlaku 60 menit.
                </p>
            </form>
        </div>
    </section>

    <form method="GET" action="{{ route('admin.accounts.index') }}" class="card mb-4" role="search" aria-label="Cari akun">
        <details class="eh-filter" @if ($activeFilterCount > 0) open @endif>
            <summary>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                <span>Cari dan filter</span>
                @if ($activeFilterCount > 0)
                    <span class="ms-auto small fw-normal text-body-secondary">{{ $activeFilterCount }} aktif</span>
                @endif
            </summary>

            <div class="eh-filter-body">
                <div class="eh-form-row">
                    <div class="eh-filter-search">
                        <x-form.label for="search">Cari</x-form.label>
                        <x-form.input name="search" type="search" :value="$filters['search'] ?? ''" maxlength="100"
                            placeholder="Nama atau email" />
                        <x-form.error name="search" />
                    </div>

                    <div class="eh-filter-select">
                        <x-form.label for="role">Peran</x-form.label>
                        <select id="role" name="role" @class(['form-select', 'is-invalid' => $errors->has('role')])>
                            <option value="">Semua peran</option>
                            @foreach (['admin' => 'Admin', 'organizer' => 'Penyelenggara', 'participant' => 'Peserta'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['role'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-form.error name="role" />
                    </div>

                    <div class="eh-filter-select">
                        <x-form.label for="participant_type">Jenis peserta</x-form.label>
                        <select id="participant_type" name="participant_type"
                            @class(['form-select', 'is-invalid' => $errors->has('participant_type')])>
                            <option value="">Semua jenis</option>
                            @foreach (['student' => 'Mahasiswa', 'staff' => 'Dosen/Staf', 'public' => 'Umum'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['participant_type'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-form.error name="participant_type" />
                    </div>

                    <div class="eh-filter-submit">
                        <div class="eh-filter-buttons">
                            <button type="submit" class="btn btn-primary">Terapkan</button>
                            <a class="btn btn-outline-primary d-sm-none" href="{{ route('admin.accounts.index') }}">Hapus filter</a>
                            @if ($activeFilterCount > 0)
                                <a class="btn btn-link d-none d-sm-inline-block" href="{{ route('admin.accounts.index') }}">Hapus filter</a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </details>
    </form>

    @if ($users->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-search fs-2 text-body-secondary" aria-hidden="true"></i>
                <h2 class="h5 mt-3 mb-2">Tidak ada akun yang cocok</h2>
                <p class="text-body-secondary mb-3">Coba kata kunci lain atau hapus sebagian filter.</p>
                <a class="btn btn-outline-primary" href="{{ route('admin.accounts.index') }}">Hapus filter</a>
            </div>
        </div>
    @else
        <div class="eh-table-card">
            <table class="table eh-table">
                <caption class="visually-hidden">Daftar akun</caption>
                <thead>
                    <tr>
                        <th scope="col">Nama</th>
                        <th scope="col">Email</th>
                        <th scope="col">Peran</th>
                        <th scope="col">Jenis peserta</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $account)
                        <tr>
                            <td class="eh-table-title">{{ $account->name }}@if ($account->is(auth()->user())) (Anda)@endif</td>
                            <td class="eh-table-subtitle small"><x-email-address :address="$account->email" /></td>
                            <td data-label="Peran">{{ $account->role_label }}</td>
                            <td data-label="Jenis peserta"><x-optional-value :value="$account->participant_type_label" /></td>
                            <td data-label="Status">
                                <x-status-label :tone="match ($account->account_status) {
                                    'active' => 'success',
                                    'inactive' => 'neutral',
                                    default => 'warning',
                                }">{{ $account->account_status_label }}</x-status-label>
                            </td>
                            <td class="eh-col-actions">
                                @canany(['update', 'sendSetupLink', 'deactivate', 'reactivate'], $account)
                                    <div class="eh-table-actions">
                                        @can('update', $account)
                                            <a class="btn btn-sm btn-outline-primary"
                                                href="{{ route('admin.accounts.edit', $account) }}">Ubah nama</a>
                                        @endcan
                                        @can('sendSetupLink', $account)
                                            <form method="POST" action="{{ route('admin.accounts.setup-link', $account) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-primary">Kirim ulang tautan</button>
                                            </form>
                                        @endcan
                                        @can('deactivate', $account)
                                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                                data-bs-target="#deactivate-account-{{ $account->id }}"
                                                aria-label="Nonaktifkan {{ $account->name }}">Nonaktifkan</button>
                                        @endcan
                                        @can('reactivate', $account)
                                            <form method="POST" action="{{ route('admin.accounts.reactivate', $account) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-primary"
                                                    aria-label="Aktifkan {{ $account->name }}">Aktifkan</button>
                                            </form>
                                        @endcan
                                    </div>
                                @else
                                    <x-optional-value class="eh-table-empty" />
                                @endcanany
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @foreach ($users as $account)
            @can('deactivate', $account)
                @include('admin.accounts.partials.deactivate-modal')
            @endcan
        @endforeach

        <div class="mt-4">
            {{ $users->onEachSide(1)->links() }}
        </div>
    @endif
@endsection
