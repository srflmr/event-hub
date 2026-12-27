@php
    [$label, $tone] = match ($event->waitlist_status) {
        'open' => ['Aktif', 'success'],
        'closed' => ['Ditutup', 'warning'],
        default => ['Nonaktif', 'neutral'],
    };
    $people = (int) $event->waitlisted_count;
@endphp

<section class="card" aria-labelledby="event-waitlist-title">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <h2 id="event-waitlist-title" class="h5 mb-0">Antrean</h2>
            <x-status-label :tone="$tone">{{ $label }}</x-status-label>
        </div>
        <p class="small text-body-secondary mb-0">
            @if ($people > 0)
                {{ $people }} peserta dalam antrean.
            @elseif ($event->waitlist_status === 'open')
                Peserta bisa ikut antrean saat kuota penuh.
            @else
                Peserta tidak bisa ikut antrean saat kuota penuh.
            @endif
        </p>
        @can('manageWaitlist', $event)
            @if ($event->waitlist_status !== 'open')
                <form method="POST" action="{{ route('manage.events.waitlist.store', $event) }}" class="mt-2">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-primary">Aktifkan antrean</button>
                </form>
            @elseif ($people > 0)
                <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-bs-toggle="modal" data-bs-target="#stop-waitlist-modal">Nonaktifkan antrean</button>
            @else
                <form method="POST" action="{{ route('manage.events.waitlist.destroy', $event) }}" class="mt-2">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-primary">Nonaktifkan antrean</button>
                </form>
            @endif
            <x-form.error name="people" class="d-block" />
        @endcan
    </div>
</section>
