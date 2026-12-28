@extends('layout.default')

@section('title', 'Token API - Event Hub')

@section('content')
    <x-page-header title="Token API" subtitle="Token untuk mengakses REST API Event Hub dari aplikasi lain, misalnya Postman." />

    <section class="card mb-4" aria-labelledby="new-token-title">
        <div class="card-body p-4">
            <h2 id="new-token-title" class="h5 mb-3">Buat token baru</h2>

            <form method="POST" action="{{ route('api-tokens.store') }}" class="row g-3">
                @csrf
                <div class="col-md-6 col-lg">
                    <x-form.label for="name">Nama token</x-form.label>
                    <x-form.input name="name" maxlength="50" required autocomplete="off" placeholder="Contoh: Postman demo" />
                    <x-form.error name="name" />
                </div>
                @foreach (['scope' => ['Cakupan', $scopes], 'lifetime' => ['Masa berlaku', $lifetimes]] as $field => [$label, $options])
                    <div class="col-md-6 col-lg">
                        <x-form.label :for="$field">{{ $label }}</x-form.label>
                        <select id="{{ $field }}" name="{{ $field }}" required @class(['form-select', 'is-invalid' => $errors->has($field)])>
                            @foreach ($options as $value => $option)
                                <option value="{{ $value }}" @selected(old($field) === (string) $value)>{{ $option }}</option>
                            @endforeach
                        </select>
                        <x-form.error :name="$field" />
                    </div>
                @endforeach
                <div class="col-md-6 col-lg">
                    <x-form.label for="password">Kata sandi</x-form.label>
                    <x-form.input name="password" type="password" autocomplete="current-password" required placeholder="Masukkan kata sandi Anda" />
                    <x-form.error name="password" />
                </div>
                <div class="col-12 col-lg-auto">
                    {{-- Keeps the button level with the fields, also when an error is shown below one of them. --}}
                    <div class="form-label d-none d-lg-block" aria-hidden="true">&nbsp;</div>
                    <button type="submit" class="btn btn-primary">Buat token</button>
                </div>
            </form>

            @if ($newToken !== null)
                <div class="alert alert-success mt-3 mb-0" role="alert">
                    <p class="fw-semibold mb-2">Token dibuat. Salin sekarang, token ini tidak akan ditampilkan lagi.</p>
                    <x-form.label for="new-token" class="text-body">Token</x-form.label>
                    <div class="eh-token-row">
                        <input id="new-token" class="form-control" type="text" value="{{ $newToken }}" readonly autocomplete="off" spellcheck="false">
                        <button type="button" class="btn btn-outline-primary" data-copy="#new-token" hidden>
                            <i class="bi bi-copy me-1" aria-hidden="true"></i><span aria-live="polite">Salin</span>
                        </button>
                    </div>
                </div>
            @endif

            <p class="form-text mt-3 mb-0">Token bisa dicabut kapan saja. Paling banyak 5 token aktif.</p>
        </div>
    </section>

    <h2 class="h5 mb-3">Token aktif</h2>

    @if ($tokens->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-key fs-2 text-body-secondary" aria-hidden="true"></i>
                <h3 class="h5 mt-3 mb-0">Belum ada token</h3>
            </div>
        </div>
    @else
        <div class="eh-table-card">
            <table class="table eh-table">
                <caption class="visually-hidden">Token aktif</caption>
                <thead>
                    <tr>
                        <th scope="col">Nama</th>
                        <th scope="col">Cakupan</th>
                        <th scope="col">Dibuat</th>
                        <th scope="col">Kedaluwarsa</th>
                        <th scope="col">Terakhir dipakai</th>
                        <th scope="col" class="eh-col-fit">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tokens as $token)
                        <tr>
                            <td class="eh-table-title">{{ $token->name }}</td>
                            <td data-label="Cakupan">{{ \App\Models\User::TOKEN_SCOPES[$token->abilities[0]] ?? $token->abilities[0] }}</td>
                            @foreach (['Dibuat' => $token->created_at, 'Kedaluwarsa' => $token->expires_at, 'Terakhir dipakai' => $token->last_used_at] as $label => $date)
                                <td data-label="{{ $label }}">
                                    @if ($date !== null)
                                        <time datetime="{{ $date->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($date) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($date) }}</span></time>
                                    @else
                                        Belum pernah
                                    @endif
                                </td>
                            @endforeach
                            <td data-label="Aksi" class="eh-col-fit">
                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                    data-bs-target="#revoke-token-{{ $token->id }}" aria-label="Cabut token {{ $token->name }}">Cabut</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @foreach ($tokens as $token)
            @include('api-tokens.partials.revoke-modal')
        @endforeach
    @endif
@endsection

@section('scripts')
    <script src="{{ asset('js/copy.js') }}" defer></script>
@endsection
