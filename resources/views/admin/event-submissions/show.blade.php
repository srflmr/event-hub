@extends('layout.default')

@section('title', $event->title.' - Pengajuan kegiatan - Event Hub')

@section('content')
    <nav aria-label="Jejak halaman" class="mb-3">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('admin.event-submissions.index') }}">Pengajuan kegiatan</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $event->title }}</li>
        </ol>
    </nav>

    <div class="eh-event-head mb-4">
        <div class="eh-event-identity">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <span class="eh-label-category">{{ $event->category_label }}</span>
                @if ($creation)
                    <x-status-label tone="warning">Menunggu persetujuan</x-status-label>
                @endif
                @foreach ($event->pendingSubmissionLabels() as $label)
                    <x-status-label tone="warning">{{ $label }}</x-status-label>
                @endforeach
            </div>
            <h1 class="h2 mb-2">{{ $event->title }}</h1>
            <ul class="eh-meta">
                <li><i class="bi bi-calendar3" aria-hidden="true"></i><time datetime="{{ $event->starts_at->toAtomString() }}">{{ $event->schedule_label }}</time></li>
                <li><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ $event->format === 'online' ? 'Online' : $event->location }}</li>
                <li><i class="bi bi-people" aria-hidden="true"></i>{{ $event->organizer->name }}@if ($event->organizer->deactivated_at !== null) <x-status-label>Akun nonaktif</x-status-label>@endif</li>
            </ul>
            @if ($creation)
                <p class="small text-body-secondary mt-2 mb-0">Diajukan oleh {{ $creation->submitter?->name ?? 'akun yang sudah dihapus' }}, {{ \App\Support\IndonesianDate::shortWithTime($creation->created_at) }}</p>
            @endif
        </div>
        <div class="eh-event-actions d-flex flex-wrap gap-2">
            @if ($creation)
                <form method="POST" action="{{ route('admin.event-submissions.approve', $event) }}">
                    @csrf
                    <input type="hidden" name="submissions[{{ $creation->id }}]" value="{{ $creation->version() }}">
                    <button type="submit" class="btn btn-primary">Setujui kegiatan</button>
                </form>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#reject-submission-{{ $creation->id }}">Tolak</button>
            @else
                <a class="btn btn-outline-primary" href="{{ route('manage.events.show', $event) }}">Lihat kegiatan</a>
            @endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger d-flex gap-2 mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    @foreach ($endings as $submission)
        <section class="card border-danger-subtle mb-4" aria-labelledby="submission-{{ $submission->id }}-title">
            <div class="card-body p-4 eh-submission-head">
                <div>
                    <h2 id="submission-{{ $submission->id }}-title" class="h5 mb-1">{{ $submission->type_label }}</h2>
                    <p class="small text-body-secondary mb-0">Diajukan oleh {{ $submission->submitter?->name ?? 'akun yang sudah dihapus' }}, {{ \App\Support\IndonesianDate::shortWithTime($submission->created_at) }}</p>
                </div>
                <div class="d-flex flex-shrink-0 gap-2">
                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal"
                        data-bs-target="#approve-submission-{{ $submission->id }}">Setujui {{ Str::lower($submission->type_label) }}</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                        data-bs-target="#reject-submission-{{ $submission->id }}">Tolak</button>
                </div>
            </div>
        </section>
    @endforeach

    @if ($updates->isNotEmpty())
        <h2 class="h5 mb-3">Perubahan yang diajukan ({{ $updates->count() }})</h2>

        <div class="d-flex flex-column gap-4">
            @foreach ($updates as $submission)
                <section class="card" aria-labelledby="submission-{{ $submission->id }}-title">
                    <div class="card-body p-4">
                        <div class="eh-submission-head mb-3">
                            <div>
                                <h3 id="submission-{{ $submission->id }}-title" class="h6 fw-semibold mb-1">{{ $submission->submitter?->name ?? 'Akun yang sudah dihapus' }}</h3>
                                <p class="small text-body-secondary mb-0">Diajukan {{ \App\Support\IndonesianDate::shortWithTime($submission->created_at) }}</p>
                            </div>
                            <div class="d-flex flex-shrink-0 gap-2">
                                <form method="POST" action="{{ route('admin.event-submissions.approve', $event) }}">
                                    @csrf
                                    <input type="hidden" name="submissions[{{ $submission->id }}]" value="{{ $submission->version() }}">
                                    <button type="submit" class="btn btn-sm btn-outline-primary">Setujui</button>
                                </form>
                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                    data-bs-target="#reject-submission-{{ $submission->id }}">Tolak</button>
                            </div>
                        </div>

                        <div class="eh-table-card">
                            <table class="table eh-table eh-table-changes">
                                <caption class="visually-hidden">Perubahan dari {{ $submission->submitter?->name ?? 'akun yang sudah dihapus' }}</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Isian</th>
                                        <th scope="col">Nilai saat ini</th>
                                        <th scope="col">Nilai baru</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach (\App\Support\EventChange::rows($submission->changes) as $row)
                                        <tr>
                                            <td class="eh-table-title">{{ $row['label'] }}</td>
                                            @foreach (['old' => 'Nilai saat ini', 'new' => 'Nilai baru'] as $key => $label)
                                                <td data-label="{{ $label }}" @class(['fw-semibold' => $key === 'new'])>
                                                    @if ($row['field'] === 'poster' && $submission->changes['poster'][$key] !== null)
                                                        <img src="{{ Storage::url($submission->changes['poster'][$key]) }}" alt="{{ $key === 'new' ? 'Poster baru' : 'Poster saat ini' }}" width="120" height="150" class="eh-poster-thumb">
                                                    @else
                                                        <div class="eh-text-lines">{!! nl2br(e($row[$key])) !!}</div>
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            @endforeach
        </div>

        @if ($updates->count() > 1)
            <form method="POST" action="{{ route('admin.event-submissions.approve', $event) }}" class="mt-4">
                @csrf
                @foreach ($updates as $submission)
                    <input type="hidden" name="submissions[{{ $submission->id }}]" value="{{ $submission->version() }}">
                @endforeach
                <button type="submit" class="btn btn-primary">Setujui semua perubahan</button>
            </form>
        @endif
    @endif

    @if ($creation)
        @include('manage.events.partials.details', ['showQuota' => true])
    @endif

    @foreach ($endings as $submission)
        @include('admin.event-submissions.partials.approve-modal')
    @endforeach
    @foreach ($submissions as $submission)
        @include('admin.event-submissions.partials.reject-modal')
    @endforeach
@endsection

@if ($creation)
    @section('scripts')
        <script src="{{ asset('js/long-text.js') }}" defer></script>
    @endsection
@endif
