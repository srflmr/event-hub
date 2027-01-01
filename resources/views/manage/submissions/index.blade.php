@extends('layout.default')

@section('title', 'Pengajuan '.$event->title.' - Kelola kegiatan - Event Hub')

@section('content')
    @include('manage.events.partials.header')
    @include('manage.events.partials.tabs', ['active' => 'pengajuan'])

    <h2 class="h5 mb-3">Riwayat pengajuan ({{ $submissions->total() }})</h2>

    @if ($submissions->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-inbox fs-2 text-body-secondary" aria-hidden="true"></i>
                <h3 class="h5 mt-3 mb-0">Belum ada pengajuan</h3>
            </div>
        </div>
    @else
        <div class="eh-table-card">
            <table class="table eh-table eh-table-wide-labels">
                <caption class="visually-hidden">Riwayat pengajuan</caption>
                <thead>
                    <tr>
                        <th scope="col" class="eh-col-fit">Jenis</th>
                        <th scope="col">Isian yang diubah</th>
                        <th scope="col">Diajukan oleh</th>
                        <th scope="col" class="eh-col-fit">Diajukan pada</th>
                        <th scope="col" class="eh-col-fit">Status</th>
                        <th scope="col">Keterangan</th>
                        <th scope="col" class="eh-col-fit">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($submissions as $submission)
                        @php($status = \App\Models\EventSubmission::statusLabel($submission->status))
                        <tr>
                            <td class="eh-table-title eh-col-fit">{{ $submission->type_label }}</td>
                            <td data-label="Isian yang diubah">
                                {{-- One element, so the lines stay beside the label on phones --}}
                                <div class="eh-text-lines">
                                    @forelse (\App\Support\EventChange::lines($submission->changes ?? []) as $line)
                                        <div>{{ $line }}</div>
                                    @empty
                                        <x-optional-value />
                                    @endforelse
                                </div>
                            </td>
                            <td data-label="Diajukan oleh"><x-optional-value :value="$submission->submitter?->name" /></td>
                            <td data-label="Diajukan pada" class="eh-col-fit">
                                <time datetime="{{ $submission->created_at->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($submission->created_at) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($submission->created_at) }}</span></time>
                            </td>
                            <td data-label="Status" class="eh-col-fit"><x-status-label :tone="$status['tone']">{{ $status['text'] }}</x-status-label></td>
                            <td data-label="Keterangan" class="small text-body-secondary"><x-optional-value :value="$submission->explanation()" /></td>
                            <td data-label="Aksi" class="eh-col-fit">
                                @can('withdraw', $submission)
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                        data-bs-target="#withdraw-submission-{{ $submission->id }}">Tarik pengajuan</button>
                                @else
                                    <x-optional-value />
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $submissions->onEachSide(1)->links() }}</div>

        @foreach ($submissions as $submission)
            @can('withdraw', $submission)
                @include('manage.submissions.partials.withdraw-modal')
            @endcan
        @endforeach

        @if ($event->approved_at !== null && auth()->user()->role !== 'admin')
            <p class="small text-body-secondary mt-3 mb-0">Perubahan tampil ke peserta setelah disetujui admin.</p>
        @endif
    @endif

    @include('manage.events.partials.modals')
@endsection

@section('scripts')
    <script src="{{ asset('js/tabs.js') }}" defer></script>
@endsection
