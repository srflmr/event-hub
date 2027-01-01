@extends('layout.default')

@section('title', $event->title.' - Pendaftar - Kelola kegiatan - Event Hub')

@section('content')
    @include('manage.events.partials.header')
    @include('manage.events.partials.tabs', ['active' => 'pendaftar'])

    <div class="eh-list-toolbar mb-3">
        <form method="GET" action="{{ route('manage.events.registrations', $event) }}" class="eh-list-search" role="search"
            aria-label="Cari pendaftar">
            <label for="registrant-search" class="visually-hidden">Cari nama, NIM, atau email</label>
            <input id="registrant-search" class="form-control @error('search') is-invalid @enderror" type="search" name="search"
                maxlength="100" placeholder="Nama, NIM, atau email" value="{{ old('search', $filters['search'] ?? '') }}">
            <button type="submit" class="btn btn-primary">Cari</button>
        </form>
        @if ($registrations->isNotEmpty())
            <p class="small text-body-secondary mb-0">Menampilkan {{ $registrations->firstItem() }}–{{ $registrations->lastItem() }} dari {{ $registrations->total() }} {{ $event->waitlisted_count > 0 ? 'pendaftar dan antrean' : 'pendaftar' }}</p>
        @endif
    </div>
    {{-- Outside the flex row, so d-block replaces the sibling rule that normally shows it --}}
    <x-form.error name="search" class="d-block text-sm-end mb-3" />

    @if ($event->registered_count > 0)
        <div class="d-flex flex-wrap align-items-center column-gap-3 row-gap-1 mb-3">
            <a class="btn btn-outline-primary" href="{{ route('manage.events.registrations.export', $event) }}" aria-describedby="export-help">
                <i class="bi bi-download" aria-hidden="true"></i> Unduh CSV
            </a>
            <span id="export-help" class="small text-body-secondary">Berisi semua peserta terdaftar, tanpa antrean.</span>
        </div>
    @endif

    @if ($registrations->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                @if ($filters['search'] ?? null)
                    <i class="bi bi-search fs-2 text-body-secondary" aria-hidden="true"></i>
                    <h2 class="h5 mt-3 mb-2">Tidak ada pendaftar yang cocok</h2>
                    <p class="text-body-secondary mb-3">Coba kata kunci lain.</p>
                    <a class="btn btn-outline-primary" href="{{ route('manage.events.registrations', $event) }}">Hapus filter</a>
                @else
                    <i class="bi bi-people fs-2 text-body-secondary" aria-hidden="true"></i>
                    <h2 class="h5 mt-3 mb-2">Belum ada pendaftar</h2>
                    <p class="text-body-secondary mb-0">Peserta yang mendaftar akan tampil di sini.</p>
                @endif
            </div>
        </div>
    @else
        <div class="eh-table-card">
            <table class="table eh-table eh-table-wide-labels">
                <caption class="visually-hidden">Daftar pendaftar</caption>
                <thead>
                    <tr>
                        <th scope="col" class="eh-num eh-col-fit d-none d-lg-table-cell">No</th>
                        <th scope="col">Pendaftar</th>
                        <th scope="col" class="eh-col-fit">NIM atau jenis</th>
                        <th scope="col" class="eh-col-fit">Status</th>
                        <th scope="col" class="eh-col-fit">Terdaftar pada</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($registrations as $registration)
                        @php
                            $user = $registration->user;
                        @endphp
                        <tr>
                            <td class="eh-num eh-col-fit d-none d-lg-table-cell">{{ $registrations->firstItem() + $loop->index }}</td>
                            <td class="eh-table-title">
                                {{ $user->name }}
                                <div class="small fw-normal text-body-secondary"><x-email-address :address="$user->email" /></div>
                            </td>
                            <td data-label="NIM atau jenis" class="eh-col-fit">{{ $user->participant_type === 'student' ? $user->nim : $user->participant_type_label }}</td>
                            <td data-label="Status" class="eh-col-fit">
                                @if ($registration->status === 'waitlisted')
                                    <x-status-label tone="warning">Antrean nomor {{ $registration->waitlist_number }}</x-status-label>
                                @else
                                    <x-status-label tone="success">Terdaftar</x-status-label>
                                @endif
                            </td>
                            <td data-label="Terdaftar pada" class="eh-col-fit">
                                @if ($registration->status === 'waitlisted')
                                    <x-optional-value />
                                @else
                                    <time datetime="{{ $registration->created_at->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($registration->created_at) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($registration->created_at) }}</span></time>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $registrations->onEachSide(1)->links() }}</div>
    @endif

    @include('manage.events.partials.modals')
@endsection

@section('scripts')
    <script src="{{ asset('js/tabs.js') }}" defer></script>
@endsection
