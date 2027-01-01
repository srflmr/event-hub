@extends('layout.default')

@section('title', 'Anggota tim - Event Hub')

@section('content')
    <x-page-header title="Anggota tim" :subtitle="'Anggota tim ikut mengelola kegiatan '.auth()->user()->name.'.'" />

    <section class="card mb-4" aria-labelledby="invite-member-title">
        <div class="card-body p-4">
            <h2 id="invite-member-title" class="h5 mb-3">Undang anggota</h2>

            <form method="POST" action="{{ route('team.store') }}">
                @csrf
                <x-form.label for="email">Email peserta</x-form.label>
                <div class="eh-invite-row">
                    <div class="eh-invite-email">
                        <x-form.input name="email" type="email" maxlength="255" required autocomplete="off"
                            placeholder="nama@student.dummyuniversity.ac.id" aria-describedby="invite-help" />
                        <x-form.error name="email" />
                    </div>
                    <button type="submit" class="btn btn-primary">Kirim undangan</button>
                </div>
                <p id="invite-help" class="form-text mt-3 mb-0">Peserta menjadi Anggota tim setelah menerima undangan.</p>
            </form>
        </div>
    </section>

    <h2 class="h5 mb-3">Daftar anggota ({{ $members->count() }})</h2>

    @if ($members->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-people fs-2 text-body-secondary" aria-hidden="true"></i>
                <h3 class="h5 mt-3 mb-2">Belum ada Anggota tim</h3>
                <p class="text-body-secondary mb-0">Undang peserta dengan emailnya.</p>
            </div>
        </div>
    @else
        <div class="eh-table-card">
            <table class="table eh-table">
                <caption class="visually-hidden">Daftar anggota</caption>
                <thead>
                    <tr>
                        <th scope="col">Nama</th>
                        <th scope="col" class="eh-col-fit">Jenis</th>
                        <th scope="col" class="eh-col-fit">Status</th>
                        <th scope="col" class="eh-col-fit">Diundang pada</th>
                        <th scope="col" class="eh-col-fit">Bergabung pada</th>
                        <th scope="col" class="eh-col-fit">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($members as $teamMember)
                        <tr>
                            <td class="eh-table-title">
                                {{ $teamMember->member->name }}
                                <div class="small fw-normal text-body-secondary"><x-email-address :address="$teamMember->member->email" /></div>
                            </td>
                            <td data-label="Jenis" class="eh-col-fit">{{ $teamMember->member->participant_type_label }}</td>
                            <td data-label="Status" class="eh-col-fit">
                                @if ($teamMember->member->deactivated_at !== null)
                                    <x-status-label>Akun nonaktif</x-status-label>
                                @elseif ($teamMember->accepted_at !== null)
                                    <x-status-label tone="success">Aktif</x-status-label>
                                @else
                                    <x-status-label tone="warning">Diundang</x-status-label>
                                @endif
                            </td>
                            @foreach (['Diundang pada' => $teamMember->created_at, 'Bergabung pada' => $teamMember->accepted_at] as $label => $date)
                                <td data-label="{{ $label }}" class="eh-col-fit">
                                    @if ($date !== null)
                                        <time datetime="{{ $date->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($date) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($date) }}</span></time>
                                    @else
                                        <x-optional-value />
                                    @endif
                                </td>
                            @endforeach
                            <td data-label="Aksi" class="eh-col-fit">
                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                    data-bs-target="#remove-member-{{ $teamMember->id }}"
                                    aria-label="{{ $teamMember->accepted_at !== null ? 'Keluarkan' : 'Batalkan undangan' }} {{ $teamMember->member->name }}">{{ $teamMember->accepted_at !== null ? 'Keluarkan' : 'Batalkan undangan' }}</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @foreach ($members as $teamMember)
            @include('team.partials.remove-modal')
        @endforeach
    @endif
@endsection
