@can('viewAny', \App\Models\Event::class)
    <nav aria-label="Jejak halaman" class="mb-3">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('manage.events.index', auth()->user()->eventListParameters($event)) }}">{{ auth()->user()->eventListTitle() }}</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $event->title }}</li>
        </ol>
    </nav>
@endcan

<div class="eh-event-head mb-4">
    <div class="eh-event-identity">
        <div class="d-flex flex-wrap gap-2 mb-2">
            <span class="eh-label-category">{{ $event->category_label }}</span>
            <x-status-label :tone="$event->listStatus()['tone']">{{ $event->listStatus()['text'] }}</x-status-label>
            @if ($event->approved_at !== null && $event->cancelled_at === null)
                <x-status-label tone="success">Disetujui</x-status-label>
            @endif
            @foreach ($event->pendingSubmissionLabels() as $label)
                <x-status-label tone="warning">{{ $label }}</x-status-label>
            @endforeach
        </div>
        <h1 class="h2 mb-2">{{ $event->title }}</h1>
        <ul class="eh-meta">
            <li>
                <i class="bi bi-calendar3" aria-hidden="true"></i><time datetime="{{ $event->starts_at->toAtomString() }}">{{ $event->schedule_label }}</time>
            </li>
            <li><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ $event->format === 'online' ? 'Online' : $event->location }}</li>
            <li><i class="bi bi-people" aria-hidden="true"></i>{{ $event->organizer->name }}</li>
        </ul>
    </div>
    @canany(['update', 'cancel', 'delete', 'requestCancellation', 'requestDeletion'], $event)
        <div class="eh-event-actions d-flex flex-wrap gap-2">
            @can('update', $event)
                <a class="btn btn-outline-primary" href="{{ route('manage.events.edit', $event) }}"><i class="bi bi-pencil" aria-hidden="true"></i> Ubah</a>
            @endcan
            @can('cancel', $event)
                <button type="button" class="btn btn-outline-danger d-none d-md-inline-block" data-bs-toggle="modal" data-bs-target="#cancel-event-modal">Batalkan kegiatan</button>
            @endcan
            @can('requestCancellation', $event)
                <button type="button" class="btn btn-outline-danger d-none d-md-inline-block" data-bs-toggle="modal" data-bs-target="#request-cancel-modal">Ajukan pembatalan</button>
            @endcan
            @can('requestDeletion', $event)
                <button type="button" class="btn btn-danger d-none d-md-inline-block" data-bs-toggle="modal" data-bs-target="#request-delete-modal"><i class="bi bi-trash" aria-hidden="true"></i> Ajukan penghapusan</button>
            @endcan
            @can('delete', $event)
                <button type="button" class="btn btn-danger d-none d-md-inline-block" data-bs-toggle="modal" data-bs-target="#delete-event-modal"><i class="bi bi-trash" aria-hidden="true"></i> Hapus</button>
            @endcan
            @canany(['cancel', 'delete', 'requestCancellation', 'requestDeletion'], $event)
                <div class="dropdown d-md-none">
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-three-dots" aria-hidden="true"></i> Lainnya</button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        @can('cancel', $event)
                            <li><button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#cancel-event-modal">Batalkan kegiatan</button></li>
                        @endcan
                        @can('requestCancellation', $event)
                            <li><button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#request-cancel-modal">Ajukan pembatalan</button></li>
                        @endcan
                        @can('requestDeletion', $event)
                            <li><button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#request-delete-modal">Ajukan penghapusan</button></li>
                        @endcan
                        @can('delete', $event)
                            <li><button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#delete-event-modal">Hapus</button></li>
                        @endcan
                    </ul>
                </div>
            @endcanany
        </div>
    @endcanany
</div>

@if ($notice)
    <div class="alert alert-{{ $notice['tone'] }} d-flex gap-2 mb-4" role="status">
        <i class="bi {{ $notice['tone'] === 'info' ? 'bi-info-circle-fill' : 'bi-exclamation-triangle-fill' }}" aria-hidden="true"></i>
        <div>{{ $notice['text'] }}</div>
    </div>
@endif
