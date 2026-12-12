@can('viewAny', \App\Models\Event::class)
    <nav aria-label="Jejak halaman" class="mb-3">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('manage.events.index') }}">{{ auth()->user()->eventListTitle() }}</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $event->title }}</li>
        </ol>
    </nav>
@endcan

<div class="eh-event-head mb-4">
    <div class="eh-event-identity">
        <div class="d-flex flex-wrap gap-2 mb-2">
            <span class="eh-label-category">{{ $event->category_label }}</span>
            <x-status-label :tone="$event->status_tone">{{ $event->status_label }}</x-status-label>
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
    <div class="d-flex flex-wrap gap-2">
        @can('update', $event)
            <a class="btn btn-outline-primary" href="{{ route('manage.events.edit', $event) }}"><i class="bi bi-pencil" aria-hidden="true"></i> Ubah</a>
        @else
            <button type="button" class="btn btn-outline-primary" disabled><i class="bi bi-pencil" aria-hidden="true"></i> Ubah</button>
        @endcan
        @can('cancel', $event)
            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancel-event-modal">Batalkan kegiatan</button>
        @else
            <button type="button" class="btn btn-outline-danger" disabled>Batalkan kegiatan</button>
        @endcan
        @can('delete', $event)
            <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#delete-event-modal"><i class="bi bi-trash" aria-hidden="true"></i> Hapus</button>
        @else
            <button type="button" class="btn btn-danger" disabled><i class="bi bi-trash" aria-hidden="true"></i> Hapus</button>
        @endcan
    </div>
</div>

@if ($notice)
    <div class="alert alert-warning d-flex gap-2 mb-4" role="status">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        <div>{{ $notice }}</div>
    </div>
@endif
